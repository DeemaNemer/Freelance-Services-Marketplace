<?php

require_once 'includes/db.php.inc';
require_once 'includes/functions.php';

requireFreelancer();

if (!isset($_SESSION['create_service'])) {
    $_SESSION['create_service'] = [
        'step' => 1,
        'data' => []
    ];
}

if (isset($_GET['step'])) {
    $requestedStep = (int)$_GET['step'];
    if ($requestedStep >= 1 && $requestedStep <= 3) {
        if ($requestedStep == 1) {
            $_SESSION['create_service']['step'] = 1;
        }
        elseif ($requestedStep == 2 && !empty($_SESSION['create_service']['data']['title'])) {
            $_SESSION['create_service']['step'] = 2;
        }
        elseif ($requestedStep == 3 && !empty($_SESSION['create_service']['data']['images'])) {
            $_SESSION['create_service']['step'] = 3;
        }
    }
}

$currentStep = $_SESSION['create_service']['step'];
$errors = [];
$success = '';
$serviceCreated = false;
$createdServiceId = '';

$categories = [
    'Web Development' => [
        'Frontend Development',
        'Backend Development',
        'Full Stack Development',
        'WordPress Development',
        'E-commerce Development'
    ],
    'Graphic Design' => [
        'Logo Design',
        'Brand Identity',
        'Print Design',
        'Illustration',
        'UI/UX Design'
    ],
    'Writing & Translation' => [
        'Article Writing',
        'Copywriting',
        'Proofreading',
        'Translation',
        'Technical Writing'
    ],
    'Digital Marketing' => [
        'SEO',
        'Social Media Marketing',
        'Email Marketing',
        'Content Marketing',
        'PPC Advertising'
    ],
    'Video & Animation' => [
        'Video Editing',
        'Animation',
        'Whiteboard Animation',
        'Video Production'
    ],
    'Music & Audio' => [
        'Voice Over',
        'Music Production',
        'Audio Editing',
        'Sound Design'
    ],
    'Business Consulting' => [
        'Business Planning',
        'Financial Consulting',
        'Legal Consulting',
        'HR Consulting'
    ],
    'Programming & Tech' => [
        'Mobile App Development',
        'Desktop Applications',
        'Bug Fixes',
        'Database Design'
    ]
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Step 1: Basic Information
    if (isset($_POST['step1_submit'])) {
        $title = $_POST['title'] ?? '';
        $category = $_POST['category'] ?? '';
        $subcategory = $_POST['subcategory'] ?? '';
        $description =$_POST['description'] ?? '';
        $deliveryTime = $_POST['delivery_time'] ?? '';
        $revisions = $_POST['revisions'] ?? '';
        $price = $_POST['price'] ?? '';
        
        if (empty($title)) {
            $errors[] = "Service title is required";
        } elseif (strlen($title) < 10 || strlen($title) > 100) {
            $errors[] = "Service title must be between 10 and 100 characters";
        } else {
            $stmt = $pdo->prepare("SELECT service_id FROM services WHERE title = :title AND freelancer_id = :freelancer_id");
            $stmt->execute([':title' => $title, ':freelancer_id' => $_SESSION['user_id']]);
            if ($stmt->fetch()) {
                $errors[] = "You already have a service with this title";
            }
        }
        
        if (empty($category)) {
            $errors[] = "Category is required";
        } elseif (!array_key_exists($category, $categories)) {
            $errors[] = "Invalid category selected";
        }
        
        if (empty($subcategory)) {
            $errors[] = "Subcategory is required";
        } elseif (!empty($category) && !in_array($subcategory, $categories[$category])) {
            $errors[] = "Invalid subcategory for selected category";
        }
        
        if (empty($description)) {
            $errors[] = "Description is required";
        } elseif (strlen($description) < 100 || strlen($description) > 2000) {
            $errors[] = "Description must be between 100 and 2000 characters";
        }
        
        if (empty($deliveryTime)) {
            $errors[] = "Delivery time is required";
        } elseif (!is_numeric($deliveryTime) || $deliveryTime < 1 || $deliveryTime > 90) {
            $errors[] = "Delivery time must be between 1 and 90 days";
        }
        
        if ($revisions === '') {
            $errors[] = "Number of revisions is required";
        } elseif (!is_numeric($revisions) || $revisions < 0 || $revisions > 999) {
            $errors[] = "Revisions must be between 0 and 999";
        }
        
        if (empty($price)) {
            $errors[] = "Price is required";
        } elseif (!is_numeric($price) || $price < 5 || $price > 10000) {
            $errors[] = "Price must be between $5 and $10,000";
        }
        
        if (empty($errors)) {
            $_SESSION['create_service']['data']['title'] = $title;
            $_SESSION['create_service']['data']['category'] = $category;
            $_SESSION['create_service']['data']['subcategory'] = $subcategory;
            $_SESSION['create_service']['data']['description'] = $description;
            $_SESSION['create_service']['data']['delivery_time'] = $deliveryTime;
            $_SESSION['create_service']['data']['revisions'] = $revisions;
            $_SESSION['create_service']['data']['price'] = $price;
            $_SESSION['create_service']['step'] = 2;
            redirect('create-service.php?step=2');
            exit;
        }
    }
    
    // Step 2: Upload Images
    elseif (isset($_POST['step2_submit'])) {
        $uploadedImages = [];
        $tempImagePaths = [];
        $mainImage = $_POST['main_image'] ?? '1';
        
        $tempDir = 'uploads/temp/' . $_SESSION['user_id'] . '_' . time() . '/';
        if (!file_exists($tempDir)) {
            mkdir($tempDir, 0755, true);
        }
        
        // Process up to 3 images
        for ($i = 1; $i <= 3; $i++) {
            if (isset($_FILES['image_' . $i]) && $_FILES['image_' . $i]['error'] !== UPLOAD_ERR_NO_FILE) {
                $allowedTypes = ['jpg', 'jpeg', 'png'];
                $maxSize = 5242880; // 5MB
                
                $uploadResult = uploadFile($_FILES['image_' . $i], $tempDir, $allowedTypes, $maxSize);
                
                if (!$uploadResult['success']) {
                    $errors[] = "Image {$i}: " . $uploadResult['error'];
                } else {
                    if (!validateImageDimensions($uploadResult['path'], 800, 600)) {
                        deleteFile($uploadResult['path']);
                        $errors[] = "Image {$i} must be at least 800x600 pixels";
                    } else {
                        $uploadedImages[$i] = $uploadResult['path'];
                    }
                }
            }
        }
        
        if (empty($uploadedImages)) {
            $errors[] = "At least one service image is required";
        }
        
        if (!isset($uploadedImages[$mainImage])) {
            $errors[] = "Invalid main image selection";
        }
        
        if (empty($errors)) {
            $_SESSION['create_service']['data']['images'] = $uploadedImages;
            $_SESSION['create_service']['data']['main_image'] = $mainImage;
            $_SESSION['create_service']['step'] = 3;
            redirect('create-service.php?step=3');
            exit;
        } else {
            foreach ($uploadedImages as $path) {
                deleteFile($path);
            }
            if (file_exists($tempDir)) {
                rmdir($tempDir);
            }
        }
    }
    
    // Step 3: Review and Confirm
    elseif (isset($_POST['step3_confirm'])) {
        if (empty($_SESSION['create_service']['data'])) {
            $errors[] = "Session expired. Please start over.";
            $_SESSION['create_service']['step'] = 1;
            $currentStep = 1;
        } else {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM services WHERE freelancer_id = :freelancer_id AND status = 'Active'");
            $stmt->execute([':freelancer_id' => $_SESSION['user_id']]);
            $activeServicesCount = $stmt->fetchColumn();
            
            if ($activeServicesCount >= 50) {
                $errors[] = "You have reached the maximum limit of 50 active services";
            } else {
                try {
                    $serviceId = generateUniqueId($pdo, 'services', 'service_id');
                    
                    $serviceDir = 'uploads/services/' . $serviceId . '/';
                    if (!file_exists($serviceDir)) {
                        mkdir($serviceDir, 0755, true);
                    }
                    
                    $imagePaths = [];
                    $imageCounter = 1;
                    $mainImageIndex = $_SESSION['create_service']['data']['main_image'];
                    
                    foreach ($_SESSION['create_service']['data']['images'] as $key => $tempPath) {
                        $extension = pathinfo($tempPath, PATHINFO_EXTENSION);
                        
                        if ($key == $mainImageIndex) {
                            $newPath = $serviceDir . 'image_01.' . $extension;
                            $imagePaths[1] = $newPath;
                        } else {
                            while (isset($imagePaths[$imageCounter])) {
                                $imageCounter++;
                            }
                            $newPath = $serviceDir . 'image_0' . $imageCounter . '.' . $extension;
                            $imagePaths[$imageCounter] = $newPath;
                            $imageCounter++;
                        }
                        
                        rename($tempPath, $newPath);
                    }
                    
                    $tempDir = dirname($_SESSION['create_service']['data']['images'][array_key_first($_SESSION['create_service']['data']['images'])]);
                    if (file_exists($tempDir)) {
                        rmdir($tempDir);
                    }
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO services (
                            service_id, freelancer_id, title, category, subcategory, 
                            description, price, delivery_time, revisions_included, 
                            image_1, image_2, image_3, status, featured_status, created_date
                        ) VALUES (
                            :service_id, :freelancer_id, :title, :category, :subcategory, 
                            :description, :price, :delivery_time, :revisions_included, 
                            :image_1, :image_2, :image_3, 'Active', 'No', NOW()
                        )
                    ");
                    
                    $stmt->execute([
                        ':service_id' => $serviceId,
                        ':freelancer_id' => $_SESSION['user_id'],
                        ':title' => $_SESSION['create_service']['data']['title'],
                        ':category' => $_SESSION['create_service']['data']['category'],
                        ':subcategory' => $_SESSION['create_service']['data']['subcategory'],
                        ':description' => $_SESSION['create_service']['data']['description'],
                        ':price' => $_SESSION['create_service']['data']['price'],
                        ':delivery_time' => $_SESSION['create_service']['data']['delivery_time'],
                        ':revisions_included' => $_SESSION['create_service']['data']['revisions'],
                        ':image_1' => $imagePaths[1] ?? null,
                        ':image_2' => $imagePaths[2] ?? null,
                        ':image_3' => $imagePaths[3] ?? null
                    ]);
                    
                    $serviceCreated = true;
                    $createdServiceId = $serviceId;
                    $success = "Service created successfully!";
                    
                    unset($_SESSION['create_service']);
                    
                } catch (PDOException $e) {
                    $errors[] = "Database error: " . $e->getMessage();
                }
            }

        }
    }
    
    elseif (isset($_POST['back_to_step1'])) {
        redirect('create-service.php?step=1');
        exit;
    }
    elseif (isset($_POST['back_to_step2'])) {
        redirect('create-service.php?step=2');
        exit;
    }
}

$savedData = $_SESSION['create_service']['data'] ?? [];
require_once 'includes/header.php';

?>

<div class="create-service-page">
    <div class="container">
        
        <?php if ($serviceCreated): ?>
        <div class="success-page">
            <div class="success-icon">✓</div>
            <h1>Service Created Successfully!</h1>
            <p class="success-message"><?php echo htmlspecialchars($success); ?></p>
            
            <div class="service-id-box">
                <span class="label">Service ID:</span>
                <span class="service-id"><?php echo htmlspecialchars($createdServiceId); ?></span>
            </div>
            
            <div class="success-actions">
                <a href="service-detail.php?id=<?php echo urlencode($createdServiceId); ?>" class="btn btn-primary">View Service</a>
                <a href="create-service.php" class="btn btn-secondary">Create Another Service</a>
            </div>
        </div>
        
        <?php else: ?>
        
        <h1>Create New Service</h1>
        
        <div class="step-indicator">
            <?php if ($currentStep > 1 && !empty($savedData['title'])): ?>

                <a href="create-service.php?step=1" class="step step-completed">
                    <div class="step-icon">✓</div>
                    <div class="step-label">Basic Information</div>
                </a>
            <?php elseif ($currentStep == 1): ?>
                <div class="step step-active">
                    <div class="step-icon">1</div>
                    <div class="step-label">Basic Information</div>
                </div>
            <?php else: ?>
                <div class="step step-inactive">
                    <div class="step-icon">1</div>
                    <div class="step-label">Basic Information</div>
                </div>
            <?php endif; ?>
            
            <div class="step-connector <?php echo $currentStep > 1 ? 'connector-completed' : 'connector-pending'; ?>"></div>
            
            <?php if ($currentStep > 2 && !empty($savedData['images'])): ?>
                

                <a href="create-service.php?step=2" class="step step-completed">
                    <div class="step-icon">✓</div>
                    <div class="step-label">Upload Images</div>
                </a>
            <?php elseif ($currentStep == 2): ?>
                <div class="step step-active">
                    <div class="step-icon">2</div>
                    <div class="step-label">Upload Images</div>
                </div>
            <?php else: ?>
                <div class="step step-inactive">
                    <div class="step-icon">2</div>
                    <div class="step-label">Upload Images</div>
                </div>
            <?php endif; ?>
            
            <div class="step-connector <?php echo $currentStep > 2 ? 'connector-completed' : 'connector-pending'; ?>"></div>
            
            <?php if ($currentStep == 3): ?>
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
        
        <?php if ($currentStep == 1): ?>
        <div class="step-content">
            <h2>Step 1: Basic Information</h2>
            
            <form method="POST" class="service-form">
                <div class="form-section">
                    <div class="form-group">
                        <label for="title" class="form-label">Service Title *</label>
                        <input type="text" 
                               id="title" 
                               name="title" 
                               class="form-input" 
                               value="<?php echo htmlspecialchars($savedData['title'] ?? ''); ?>" 
                               placeholder="I will create a professional WordPress website"
                               required>
                    </div>
                    
                    <div class="form-group">
                        <label for="category" class="form-label">Category *</label>
                        <select id="category" name="category" class="form-select" required>
                            <option value="">Select Category</option>
                            <?php foreach ($categories as $cat => $subs): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>" 
                                        <?php echo ($savedData['category'] ?? '') === $cat ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="subcategory" class="form-label">Subcategory *</label>
                        <select id="subcategory" name="subcategory" class="form-select" required>
                            <option value="">Select Category First</option>
                            <?php foreach ($categories as $cat => $subs): ?>
                                <optgroup label="<?php echo htmlspecialchars($cat); ?>">
                                    <?php foreach ($subs as $sub): ?>
                                        <option value="<?php echo htmlspecialchars($sub); ?>" 
                                                <?php echo ($savedData['subcategory'] ?? '') === $sub ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($sub); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="description" class="form-label">Description *</label>
                        <textarea id="description" 
                                  name="description" 
                                  class="form-input" 
                                  rows="8" 
                                  placeholder="Describe your service in detail (100-2000 characters)"
                                  required><?php echo htmlspecialchars($savedData['description'] ?? ''); ?></textarea>
                        <small>100-2000 characters</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="delivery_time" class="form-label">Delivery Time (days) *</label>
                        <input type="number" 
                               id="delivery_time" 
                               name="delivery_time" 
                               class="form-input" 
                               value="<?php echo htmlspecialchars($savedData['delivery_time'] ?? ''); ?>" 
                               min="1" 
                               max="90" 
                               required>
                        <small>1-90 days</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="revisions" class="form-label">Revisions Included *</label>
                        <input type="number" 
                               id="revisions" 
                               name="revisions" 
                               class="form-input" 
                               value="<?php echo htmlspecialchars($savedData['revisions'] ?? ''); ?>" 
                               min="0" 
                               max="999" 
                               required>
                        <small>0-999 (use 999 for unlimited)</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="price" class="form-label">Price ($) *</label>
                        <input type="number" 
                               id="price" 
                               name="price" 
                               class="form-input" 
                               value="<?php echo htmlspecialchars($savedData['price'] ?? ''); ?>" 
                               min="5" 
                               max="10000" 
                               step="0.01" 
                               required>
                        <small>$5 - $10,000</small>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="window.location.href='my-services.php'">Save as Draft</button>
                    <button type="submit" name="step1_submit" class="btn btn-primary">Continue to Images</button>
                </div>
            </form>
        </div>
        <?php endif; ?>
        
        <?php if ($currentStep == 2): ?>
        <div class="step-content">
            <h2>Step 2: Upload Service Images</h2>
            <p>Upload 1-3 high-quality images of your service. Select one as the main image.</p>
            
            <form method="POST" enctype="multipart/form-data" class="service-form">
                <div class="form-section">
                    <div class="image-upload-container">
                        <div class="form-group">
                            <label for="image_1" class="form-label">Service Image 1 (required) *</label>
                            <input type="file" 
                                   id="image_1" 
                                   name="image_1" 
                                   class="form-input" 
                                   accept=".jpg,.jpeg,.png"
                                   required>
                            <div class="radio-group">
                                <input type="radio" 
                                       id="main_1" 
                                       name="main_image" 
                                       value="1" 
                                       <?php echo ($savedData['main_image'] ?? '1') == '1' ? 'checked' : ''; ?>>
                                <label for="main_1">Set as main image</label>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="image_2" class="form-label">Service Image 2 (optional)</label>
                            <input type="file" 
                                   id="image_2" 
                                   name="image_2" 
                                   class="form-input" 
                                   accept=".jpg,.jpeg,.png">
                            <div class="radio-group">
                                <input type="radio" 
                                       id="main_2" 
                                       name="main_image" 
                                       value="2"
                                       <?php echo ($savedData['main_image'] ?? '') == '2' ? 'checked' : ''; ?>>
                                <label for="main_2">Set as main image</label>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="image_3" class="form-label">Service Image 3 (optional)</label>
                            <input type="file" 
                                   id="image_3" 
                                   name="image_3" 
                                   class="form-input" 
                                   accept=".jpg,.jpeg,.png">
                            <div class="radio-group">
                                <input type="radio" 
                                       id="main_3" 
                                       name="main_image" 
                                       value="3"
                                       <?php echo ($savedData['main_image'] ?? '') == '3' ? 'checked' : ''; ?>>
                                <label for="main_3">Set as main image</label>
                            </div>
                        </div>
                    </div>
                    
                    <div class="upload-requirements">
                        <h4>Image Requirements:</h4>
                        <ul>
                            <li>File formats: JPG, JPEG, PNG</li>
                            <li>Maximum file size: 5MB per image</li>
                            <li>Minimum dimensions: 800x600 pixels</li>
                            <li>At least 1 image required, up to 3 images</li>
                        </ul>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="back_to_step1" class="btn btn-secondary">Back</button>
                    <button type="submit" name="step2_submit" class="btn btn-primary">Continue to Review</button>
                </div>
            </form>
        </div>
        <?php endif; ?>
        
        <?php if ($currentStep == 3): ?>
        <div class="step-content">
            <h2>Step 3: Review & Confirm</h2>
            <p>Please review your service details before publishing.</p>
            
            <div class="service-preview">
                <div class="preview-section">
                    <h3>Basic Information</h3>
                    <div class="preview-item">
                        <span class="preview-label">Title:</span>
                        <span class="preview-value"><?php echo htmlspecialchars($savedData['title'] ?? ''); ?></span>
                    </div>
                    <div class="preview-item">
                        <span class="preview-label">Category:</span>
                        <span class="preview-value"><?php echo htmlspecialchars($savedData['category'] ?? ''); ?></span>
                    </div>
                    <div class="preview-item">
                        <span class="preview-label">Subcategory:</span>
                        <span class="preview-value"><?php echo htmlspecialchars($savedData['subcategory'] ?? ''); ?></span>
                    </div>
                    <div class="preview-item">
                        <span class="preview-label">Description:</span>
                        <span class="preview-value"><?php echo nl2br(htmlspecialchars($savedData['description'] ?? '')); ?></span>
                    </div>
                </div>
                
                <div class="preview-section">
                    <h3>Pricing & Delivery</h3>
                    <div class="preview-item">
                        <span class="preview-label">Price:</span>
                        <span class="preview-value">$<?php echo number_format($savedData['price'] ?? 0, 2); ?></span>
                    </div>
                    <div class="preview-item">
                        <span class="preview-label">Delivery Time:</span>
                        <span class="preview-value"><?php echo htmlspecialchars($savedData['delivery_time'] ?? ''); ?> days</span>
                    </div>
                    <div class="preview-item">
                        <span class="preview-label">Revisions:</span>
                        <span class="preview-value">
                            <?php 
                            $revisions = $savedData['revisions'] ?? 0;
                            echo $revisions == 999 ? 'Unlimited' : htmlspecialchars($revisions);
                            ?>
                        </span>
                    </div>
                </div>
                
                <div class="preview-section">
                    <h3>Service Images</h3>
                    <div class="preview-images">
                        <?php if (!empty($savedData['images'])): ?>
                            <?php foreach ($savedData['images'] as $key => $imagePath): ?>
                                <div class="preview-image-item">
                                    <img src="<?php echo htmlspecialchars($imagePath); ?>" alt="Service Image <?php echo $key; ?>">
                                    <?php if ($key == $savedData['main_image']): ?>
                                        <span class="main-image-badge">★ Main Image</span>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <form method="POST" class="service-form">
                <div class="form-actions">
                    <button type="submit" name="back_to_step2" class="btn btn-secondary">Back</button>
                    <button type="submit" name="step3_confirm" class="btn btn-primary">Publish Service</button>
                </div>
            </form>
        </div>
        <?php endif; ?>
        
        <?php endif; ?>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>