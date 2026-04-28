<?php
require_once 'includes/db.php.inc';
require_once 'includes/functions.php';
require_once 'classes/Service.php';

initSession();
requireClient();

if (empty($_SESSION['cart'])) {
    $_SESSION['error'] = "Your cart is empty.";
    redirect('browse-services.php');
}
$_SESSION['step']
$cart = $_SESSION['cart'];

$invalid = [];
foreach ($cart as $k => $svc) {
    $q = $pdo->prepare("SELECT status FROM services WHERE service_id = :id");
    $q->execute([':id' => $svc->getServiceId()]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row || $row['status'] !== 'Active') {
        $invalid[] = $svc->getTitle();
        unset($_SESSION['cart'][$k]);
    }
}

if ($invalid) {
    $_SESSION['cart'] = array_values($_SESSION['cart']);
    $_SESSION['error'] = "Some services are no longer available and have been removed: " . implode(', ', $invalid);
    redirect('cart.php');
}

$step = isset($_GET['step']) ? max(1, min(3, (int)$_GET['step'])) : 1;
$_SESSION['checkout'] = $_SESSION['checkout'] ?? ['requirements' => [], 'payment' => []];
$errors = [];

// Step 1: Service Requirements
if ($step === 1 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $ok = true;

    foreach ($cart as $svc) {
        $sid = $svc->getServiceId();
        $req = trim($_POST["requirements_$sid"] ?? $_SESSION['checkout']['requirements'][$sid]['requirements'] ?? '');
        $inst = trim($_POST["special_instructions_$sid"] ?? $_SESSION['checkout']['requirements'][$sid]['special_instructions'] ?? '');
        $ddl  = trim($_POST["deadline_$sid"] ?? $_SESSION['checkout']['requirements'][$sid]['deadline'] ?? '');

        if (strlen($req) < 50 || strlen($req) > 1000) {
            $errors[] = "Service requirements must be 50-1000 characters for: " . $svc->getTitle();
            $ok = false;
        }
        if ($inst && strlen($inst) > 500) {
            $errors[] = "Special instructions too long for: " . $svc->getTitle();
            $ok = false;
        }
        if ($ddl) {
            $minDate = date('Y-m-d', strtotime("+{$svc->getDeliveryTime()} days"));
            if ($ddl < $minDate) {
                $errors[] = "Deadline must be at least {$svc->getDeliveryTime()} days from today for: " . $svc->getTitle();
                $ok = false;
            }
        }

        $files = [];
        for ($i = 1; $i <= 3; $i++) {
            $key = "file_{$sid}_{$i}";
            if (isset($_FILES[$key]) && $_FILES[$key]['error'] !== UPLOAD_ERR_NO_FILE) {
                $allowed = ['pdf','doc','docx','txt','zip','jpg','jpeg','png'];
                $up = uploadFile($_FILES[$key], 'uploads/temp/', $allowed, 10 * 1024 * 1024);
                if ($up['success']) {
                    $files[] = [
                        'path' => $up['path'],
                        'name' => $_FILES[$key]['name'],
                        'size' => $_FILES[$key]['size'],
                        'mime' => mime_content_type($up['path']) ?: ''
                    ];
                } else {
                    $errors[] = "File upload error for {$svc->getTitle()}: {$up['error']}";
                    $ok = false;
                }
            }
        }

        $_SESSION['checkout']['requirements'][$sid] = [
            'requirements' => $req,
            'special_instructions' => $inst,
            'deadline' => $ddl ?: null,
            'files' => $files
        ];
        $_SESSION['step']=1 ;   }

    if ($ok && !$errors) {
        redirect('checkout.php?step=2');
    }
}

// Step 2: Payment
if ($step === 2 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $method = $_POST['payment_method'] ?? '';
    $card_number = $_POST['card_number'] ?? '';
    $card_name   = $_POST['card_name'] ?? '';
    $card_expiry = $_POST['card_expiry'] ?? '';
    $card_cvv    = $_POST['card_cvv'] ?? '';
    $address_1   = $_POST['address_1'] ?? '';
    $address_2   = $_POST['address_2'] ?? '';
    $city        = $_POST['city'] ?? '';
    $state       = $_POST['state'] ?? '';
    $postal_code = $_POST['postal_code'] ?? '';
    $country     = $_POST['country'] ?? '';

    if (!in_array($method, ['Credit Card', 'PayPal', 'Bank Transfer'])) $errors[] = "Please select a payment method";
    if ($method === 'Credit Card') {
        if (!preg_match('/^\d{16}$/', $card_number)) $errors[] = "Card number must be 16 digits";
        if (strlen($card_name) < 2 || strlen($card_name) > 100) $errors[] = "Valid cardholder name is required";
        if (!preg_match('/^\d{2}\/\d{2}$/', $card_expiry)) $errors[] = "Card expiry must be MM/YY format";
        else {
            [$mm, $yy] = explode('/', $card_expiry);
            $exp = strtotime("20$yy-$mm-01 +1 month -1 day");
            if ($exp < time()) $errors[] = "Card has expired";
        }
        if (!preg_match('/^\d{3}$/', $card_cvv)) $errors[] = "CVV must be 3 digits";
    }
    if (strlen($address_1) < 5) $errors[] = "Valid address is required";
    if (strlen($city) < 2) $errors[] = "City is required";
    if (strlen($state) < 2) $errors[] = "State/Province is required";
    if (!$postal_code) $errors[] = "Postal code is required";
    if (!$country) $errors[] = "Country is required";

    if (!$errors) {
        $_SESSION['checkout']['payment'] = [
            'method' => $method,
            'card_last4' => $method === 'Credit Card' ? substr($card_number, -4) : null,
            'address_1' => $address_1,
            'address_2' => $address_2,
            'city' => $city,
            'state' => $state,
            'postal_code' => $postal_code,
            'country' => $country
        ];
         $_SESSION['step']=2 ; 
        redirect('checkout.php?step=3');
    }
}

// Step 3: Place Order
if ($step === 3 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['terms_accepted'])) {
        $errors[] = "You must accept the terms and conditions";
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $created = [];

            foreach ($cart as $svc) {
                $sid = $svc->getServiceId();
                $order_id = generateUniqueId($pdo, 'orders', 'order_id');
                $reqData = $_SESSION['checkout']['requirements'][$sid] ?? [];
                $pay = $_SESSION['checkout']['payment'];
                $expected = date('Y-m-d', strtotime("+{$svc->getDeliveryTime()} days"));

                $requirementsText = $reqData['requirements'] ?? '';
                if (!empty($reqData['special_instructions'])) {
                    $requirementsText .= "\n\nSpecial Instructions: " . $reqData['special_instructions'];
                }
                if (!empty($reqData['deadline'])) {
                    $requirementsText .= "\nPreferred Deadline: " . $reqData['deadline'];
                }

                $ins = $pdo->prepare("
                    INSERT INTO orders (
                        order_id, client_id, freelancer_id, service_id, service_title,
                        price, delivery_time, revisions_included, requirements,
                        status, payment_method, order_date, expected_delivery
                    ) VALUES (
                        :order_id, :client_id, :freelancer_id, :service_id, :service_title,
                        :price, :delivery_time, :revisions_included, :requirements,
                        'Pending', :payment_method, NOW(), :expected_delivery
                    )
                ");
                $ins->execute([
                    ':order_id' => $order_id,
                    ':client_id' => $_SESSION['user_id'],
                    ':freelancer_id' => $svc->getFreelancerId(),
                    ':service_id' => $sid,
                    ':service_title' => $svc->getTitle(),
                    ':price' => $svc->getPrice(),
                    ':delivery_time' => $svc->getDeliveryTime(),
                    ':revisions_included' => $svc->getRevisionsIncluded(),
                    ':requirements' => $requirementsText,
                    ':payment_method' => $pay['method'],
                    ':expected_delivery' => $expected
                ]);

                if (!empty($reqData['files'])) {
                    $orderDir = "uploads/orders/{$order_id}/requirements/";
                    if (!file_exists($orderDir)) mkdir($orderDir, 0755, true);

                    foreach ($reqData['files'] as $f) {
                        $newPath = $orderDir . basename($f['path']);
                        rename($f['path'], $newPath);

                        $fa = $pdo->prepare("
                            INSERT INTO file_attachments (order_id, file_path, original_filename, file_size, file_type, upload_timestamp)
                            VALUES (:oid, :path, :name, :size, 'requirement', NOW())
                        ");
                        $fa->execute([
                            ':oid' => $order_id,
                            ':path' => $newPath,
                            ':name' => $f['name'],
                            ':size' => $f['size']
                        ]);
                    }
                }

                $created[] = $order_id;
            }

            $pdo->commit();
            unset($_SESSION['cart'], $_SESSION['checkout']);
            $_SESSION['created_orders'] = $created;
             $_SESSION['step']=3 ; 
            redirect('order-success.php');

        } catch (Exception $e) {
            $pdo->rollBack();
            error_log("Checkout error: " . $e->getMessage());
            $errors[] = "Order placement failed. Please try again.";
        }
    }
}

$page_title = "Checkout - Freelance Marketplace";
include 'includes/header.php';
?>

<div class="checkout-page">
    <div class="container">
        
        <h1>Checkout</h1>
        
        <div class="step-indicator">
            <?php if ($step > 1): ?>
                        <a href="checkout.php?step=1" class="step step-completed">        
                                        <div class="step-icon">✓</div>
                    <div class="step-label">Service Requirements</div>
                </a>
            <?php else: ?>
                <div class="step step-active">
                    <div class="step-icon">1</div>
                    <div class="step-label">Service Requirements</div>
                </div>
            <?php endif; ?>
            
            <div class="step-connector <?php echo $step > 1 ? 'connector-completed' : 'connector-pending'; ?>"></div>
            
            <?php if ($step > 2): ?>
                <a href="checkout.php?step=2" class="step step-completed">
                    <div class="step-icon">✓</div>
                    <div class="step-label">Payment Information</div>
                </a>
            <?php elseif ($step == 2): ?>
                <div class="step step-active">
                    <div class="step-icon">2</div>
                    <div class="step-label">Payment Information</div>
                </div>
            <?php else: ?>
                <div class="step step-inactive">
                    <div class="step-icon">2</div>
                    <div class="step-label">Payment Information</div>
                </div>
            <?php endif; ?>
            
            <div class="step-connector <?php echo $step > 2 ? 'connector-completed' : 'connector-pending'; ?>"></div>
            
            <?php if ($step == 3): ?>
                <div class="step step-active">
                    <div class="step-icon">3</div>
                    <div class="step-label">Review & Confirm</div>
                </div>
            <?php else: ?>
                <div class="step step-inactive">
                    <div class="step-icon">3</div>
                    <div class="step-label">Review & Confirm</div>
                </div>
            <?php endif; ?>
        </div>

        <?php displayErrors($errors); ?>

        <?php if ($step === 1): ?>
        <div class="step-content">
            <h2>Step 1: Service Requirements</h2>
            <p>Provide detailed requirements for each service you're ordering.</p>
            
            <form method="POST" enctype="multipart/form-data" class="checkout-form">
                <?php foreach ($cart as $svc): 
                    $reqData = $_SESSION['checkout']['requirements'][$svc->getServiceId()] ?? [];
                ?>
                    <div class="service-requirements-card card">
                        <div class="card-header service-header">
                            <img src="<?php echo htmlspecialchars($svc->getImage()); ?>" alt="" class="service-thumb">
                            <div>
                                <h3><?php echo htmlspecialchars($svc->getTitle()); ?></h3>
                                <p>By <?php echo htmlspecialchars($svc->getFreelancerName()); ?> |
                                   <?php echo $svc->getFormattedPrice(); ?> |
                                   Delivery: <?php echo $svc->getFormattedDelivery(); ?></p>
                            </div>
                        </div>
                        
                        <div class="card-body">
                            <div class="form-group">
                                <label class="form-label">Service Requirements *</label>
                                <textarea name="requirements_<?php echo $svc->getServiceId(); ?>" 
                                          class="form-input" 
                                          rows="6" 
                                          minlength="50" 
                                          maxlength="1000" 
                                          required><?php echo htmlspecialchars($reqData['requirements'] ?? ''); ?></textarea>
                                <small>50-1000 characters</small>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Special Instructions (Optional)</label>
                                <textarea name="special_instructions_<?php echo $svc->getServiceId(); ?>" 
                                          class="form-input" 
                                          rows="3" 
                                          maxlength="500"><?php echo htmlspecialchars($reqData['special_instructions'] ?? ''); ?></textarea>
                                <small>Maximum 500 characters</small>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Preferred Deadline (Optional)</label>
                                <input type="date" 
                                       name="deadline_<?php echo $svc->getServiceId(); ?>" 
                                       class="form-input"
                                       value="<?php echo htmlspecialchars($reqData['deadline'] ?? ''); ?>" 
                                       min="<?php echo date('Y-m-d', strtotime("+{$svc->getDeliveryTime()} days")); ?>">
                                <small>Minimum: <?php echo $svc->getDeliveryTime(); ?> days from today</small>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Requirement Files (Optional)</label>
                                <input type="file" 
                                       name="file_<?php echo $svc->getServiceId(); ?>_1" 
                                       class="form-input"
                                       accept=".pdf,.doc,.docx,.txt,.zip,.jpg,.jpeg,.png">
                                <input type="file" 
                                       name="file_<?php echo $svc->getServiceId(); ?>_2" 
                                       class="form-input"
                                       accept=".pdf,.doc,.docx,.txt,.zip,.jpg,.jpeg,.png">
                                <input type="file" 
                                       name="file_<?php echo $svc->getServiceId(); ?>_3" 
                                       class="form-input"
                                       accept=".pdf,.doc,.docx,.txt,.zip,.jpg,.jpeg,.png">
                                <small>Up to 3 files, 10MB each. Allowed: PDF, DOC, DOCX, TXT, ZIP, JPG, PNG</small>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
                
                <div class="form-actions">
                    <a href="cart.php" class="btn btn-secondary">Back to Cart</a>
                    <button type="submit" class="btn btn-primary">Continue to Payment</button>
                </div>
            </form>
        </div>
        
        <?php elseif ($step === 2): ?>
        <div class="step-content">
            <h2>Step 2: Payment Information</h2>
            <p>Enter your payment and billing details.</p>
            
            <form method="POST" class="checkout-form">
                <div class="form-section">
                    <div class="form-group">
                        <label class="form-label">Payment Method *</label>
                        <select name="payment_method" class="form-select" required>
                            <option value="">Select payment method</option>
                            <option value="Credit Card" <?php echo (($_SESSION['checkout']['payment']['method'] ?? '') === 'Credit Card') ? 'selected' : ''; ?>>Credit Card</option>
                            <option value="PayPal" <?php echo (($_SESSION['checkout']['payment']['method'] ?? '') === 'PayPal') ? 'selected' : ''; ?>>PayPal</option>
                            <option value="Bank Transfer" <?php echo (($_SESSION['checkout']['payment']['method'] ?? '') === 'Bank Transfer') ? 'selected' : ''; ?>>Bank Transfer</option>
                        </select>
                    </div>
                    
                    <div id="credit-card-fields">
                        <h3>Card Details</h3>
                        <div class="form-group">
                            <label class="form-label">Card Number *</label>
                            <input type="text" 
                                   name="card_number" 
                                   class="form-input"
                                   pattern="\d{16}" 
                                   maxlength="16" 
                                   placeholder="1234567812345678"
                                   required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Cardholder Name *</label>
                            <input type="text" 
                                   name="card_name" 
                                   class="form-input"
                                   value="<?php echo htmlspecialchars($_SESSION['checkout']['payment']['card_name'] ?? ''); ?>" 
                                   maxlength="100" 
                                   required>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Expiration (MM/YY) *</label>
                                <input type="text" 
                                       name="card_expiry" 
                                       class="form-input"
                                       pattern="\d{2}/\d{2}" 
                                       maxlength="5" 
                                       placeholder="12/25"
                                       required>
                            </div>
                            <div class="form-group">
                                <label class="form-label">CVV *</label>
                                <input type="text" 
                                       name="card_cvv" 
                                       class="form-input"
                                       pattern="\d{3}" 
                                       maxlength="3" 
                                       placeholder="123"
                                       required>
                            </div>
                        </div>
                    </div>
                    
                    <h3>Billing Address</h3>
                    <div class="form-group">
                        <label class="form-label">Address Line 1 *</label>
                        <input type="text" 
                               name="address_1" 
                               class="form-input"
                               value="<?php echo htmlspecialchars($_SESSION['checkout']['payment']['address_1'] ?? ''); ?>" 
                               required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Address Line 2</label>
                        <input type="text" 
                               name="address_2" 
                               class="form-input"
                               value="<?php echo htmlspecialchars($_SESSION['checkout']['payment']['address_2'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">City *</label>
                            <input type="text" 
                                   name="city" 
                                   class="form-input"
                                   value="<?php echo htmlspecialchars($_SESSION['checkout']['payment']['city'] ?? ''); ?>" 
                                   required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">State/Province *</label>
                            <input type="text" 
                                   name="state" 
                                   class="form-input"
                                   value="<?php echo htmlspecialchars($_SESSION['checkout']['payment']['state'] ?? ''); ?>" 
                                   required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Postal Code *</label>
                            <input type="text" 
                                   name="postal_code" 
                                   class="form-input"
                                   value="<?php echo htmlspecialchars($_SESSION['checkout']['payment']['postal_code'] ?? ''); ?>" 
                                   required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Country *</label>
                            <select name="country" class="form-select" required>
                                <option value="">Select Country</option>
                                <option value="United States" <?php echo (($_SESSION['checkout']['payment']['country'] ?? '') === 'United States') ? 'selected' : ''; ?>>United States</option>
                                <option value="United Kingdom" <?php echo (($_SESSION['checkout']['payment']['country'] ?? '') === 'United Kingdom') ? 'selected' : ''; ?>>United Kingdom</option>
                                <option value="Canada" <?php echo (($_SESSION['checkout']['payment']['country'] ?? '') === 'Canada') ? 'selected' : ''; ?>>Canada</option>
                                <option value="Palestine" <?php echo (($_SESSION['checkout']['payment']['country'] ?? '') === 'Palestine') ? 'selected' : ''; ?>>Palestine</option>
                            </select>
                        </div>
                    </div>
                </div>
                
                <div class="form-actions">
                    <a href="checkout.php?step=1" class="btn btn-secondary">Back</a>
                    <button type="submit" class="btn btn-primary">Continue to Review</button>
                </div>
            </form>
        </div>
        <?php elseif ($step === 3): ?>
<?php
$subtotal = 0; 
$fee = 0;
foreach ($cart as $svc) { 
    $subtotal += $svc->getPrice(); 
    $fee += $svc->calculateServiceFee(); 
}
$grand = $subtotal + $fee;
$pay = $_SESSION['checkout']['payment'];
?>

<div class="checkout-review">
    <div class="review-main">
        <div class="step-content">
            <h2>Step 3: Review & Confirm</h2>
            <p>Please review your order details before placing your order.</p>
        </div>
        
        <?php foreach ($cart as $svc): 
            $req = $_SESSION['checkout']['requirements'][$svc->getServiceId()] ?? []; 
        ?>
            <div class="review-service">
                <div class="card-header">
                    <h3><?php echo htmlspecialchars($svc->getTitle()); ?></h3>
                    <div class="service-checkmark">✓</div>
                </div>
                <div class="card-body">
                    <a href="profile.php?id=<?php echo $svc->getFreelancerId(); ?>" class="freelancer-profile-link">
                    <p><strong>Freelancer:</strong>                    <a href="profile.php?id=<?php echo $svc->getFreelancerId(); ?>" class="freelancer-profile-link">
                         <?php echo htmlspecialchars($svc->getFreelancerName()); ?></a></p>               

                    <p><strong>Price:</strong> <?php echo $svc->getFormattedPrice(); ?> + <?php echo $svc->getFormattedServiceFee(); ?> fee =<strong class="price-total-highlight"> <?php echo $svc->getFormattedTotal(); ?></strong></p>
                    
                    <details>
                        <summary>View Requirements & Files</summary>
                        <div class="requirements-content">
                            <strong>Requirements:</strong>
                            <p><?php echo nl2br(htmlspecialchars($req['requirements'] ?? '')); ?></p>
                            
                            <?php if (!empty($req['special_instructions'])): ?>
                                <strong>Special Instructions:</strong>
                                <p><?php echo nl2br(htmlspecialchars($req['special_instructions'])); ?></p>
                            <?php endif; ?>
                            
                            <?php if (!empty($req['deadline'])): ?>
                                <strong>Preferred Deadline:</strong>
                                <p><?php echo htmlspecialchars($req['deadline']); ?></p>
                            <?php endif; ?>
                            
                            <strong>Uploaded Files:</strong>
                            <?php if (!empty($req['files'])): ?>
                                <div class="files-list">
                                    <?php foreach ($req['files'] as $f): 
                                        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
                                    ?>
                                        <div class="file-item">
                                            <div class="file-icon file-icon-<?php echo htmlspecialchars($ext); ?>">
                                                <?php echo strtoupper($ext); ?>
                                            </div>
                                            <div class="file-info">
                                                <div class="file-name"><?php echo htmlspecialchars($f['name']); ?></div>
                                                <div class="file-size"><?php echo formatFileSize($f['size']); ?></div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="empty-state">No files uploaded</div>
                            <?php endif; ?>
                        </div>
                    </details>
                </div>
            </div>
        <?php endforeach; ?>

        <div class="review-payment">
            <div class="card-header">
                <h3>Payment Information</h3>
            </div>
            <div class="card-body">
                <p><strong>Payment Method:</strong> <?php echo htmlspecialchars($pay['method']); ?></p>
                <?php if (!empty($pay['card_last4'])): ?>
                    <p><strong>Card Number:</strong> **** **** **** <?php echo htmlspecialchars($pay['card_last4']); ?></p>
                <?php endif; ?>
                <p><strong>Billing Address:</strong><br>
                    <?php echo htmlspecialchars($pay['address_1']); ?><br>
                    <?php if (!empty($pay['address_2'])) echo htmlspecialchars($pay['address_2']) . '<br>'; ?>
                    <?php echo htmlspecialchars($pay['city'] . ', ' . $pay['state'] . ' ' . $pay['postal_code']); ?><br>
                    <?php echo htmlspecialchars($pay['country']); ?>
                </p>
            </div>
        </div>

        <form method="POST" class="checkout-final-form">
            <div class="checkbox-group">
                <input type="checkbox" name="terms_accepted" id="terms_accepted" required>
                <label for="terms_accepted">
                    I agree to the <a href="terms.php" target="_blank">Terms and Conditions</a> and <a href="privacy.php" target="_blank">Privacy Policy</a>
                </label>
            </div>

            <div class="form-actions">
                <a href="checkout.php?step=1" class="btn btn-secondary">Edit Requirements</a>
                <a href="checkout.php?step=2" class="btn btn-secondary">Edit Payment</a>
                <button type="submit" class="btn btn-success btn-large btn-full">
                    Place Order (<?php echo formatPrice($grand); ?>)
                </button>
            </div>
        </form>
    </div>

    <div class="review-sidebar">
        <div class="summary-card">
            <h3>Order Summary</h3>
            <p class="order-count">You will place <?php echo count($cart); ?> order<?php echo count($cart) > 1 ? 's' : ''; ?></p>
            
            <?php foreach ($cart as $svc): ?>
                <div class="summary-service-card">
                    <h4><?php echo htmlspecialchars($svc->getTitle()); ?></h4>
                    <p><a href="profile.php?id=<?php echo $svc->getFreelancerId(); ?>" class="freelancer-profile-link"><?php echo htmlspecialchars($svc->getFreelancerName()); ?></a></p>
                    <p class="summary-price">
                        <?php echo $svc->getFormattedPrice(); ?> + <?php echo $svc->getFormattedServiceFee(); ?> = <strong><?php echo $svc->getFormattedTotal(); ?></strong>
                    </p>
                </div>
            <?php endforeach; ?>
            
            <div class="summary-totals">
                <div class="summary-row">
                    <span>Subtotal:</span>
                    <span><?php echo formatPrice($subtotal); ?></span>
                </div>
                <div class="summary-row">
                    <span>Service Fee (5%):</span>
                    <span><?php echo formatPrice($fee); ?></span>
                </div>
                <div class="summary-divider"></div>
                <div class="summary-row summary-total">
                    <span>Grand Total:</span>
                    <span><?php echo formatPrice($grand); ?></span>
                </div>
            </div>
        </div>
    </div>
</div>

<?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>