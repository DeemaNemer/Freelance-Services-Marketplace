<?php

require_once 'includes/db.php.inc';
require_once 'includes/functions.php';

requireFreelancer();

$serviceId = $_GET['id'] ?? '';

if (empty($serviceId)) {
    $_SESSION['error'] = "Service not found";
    redirect('my-services.php');
}

$stmt = $pdo->prepare("
    SELECT * FROM services 
    WHERE service_id = :service_id AND freelancer_id = :freelancer_id
");
$stmt->execute([
    ':service_id' => $serviceId,
    ':freelancer_id' => $_SESSION['user_id']
]);
$service = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$service) {
    $_SESSION['error'] = "Service not found or you don't have permission to edit it";
    redirect('my-services.php');
}

$errors = [];

if (isset($_GET['delete_image'])) {
    $imageSlot = (int)$_GET['delete_image'];
    $imageKey = "image_$imageSlot";
    
    if ($imageSlot >= 1 && $imageSlot <= 3 && isset($service[$imageKey]) && !empty($service[$imageKey])) {
        $imageCount = 0;
        for ($i = 1; $i <= 3; $i++) {
            if (!empty($service["image_$i"])) {
                $imageCount++;
            }
        }
        
        if ($imageCount <= 1) {
            $errors[] = "You must keep at least one image";
        } else {
            if (file_exists($service[$imageKey])) {
                deleteFile($service[$imageKey]);
            }
            
            $stmt = $pdo->prepare("UPDATE services SET $imageKey = NULL WHERE service_id = :service_id");
            $stmt->execute([':service_id' => $serviceId]);
            
            $stmt = $pdo->prepare("
                SELECT * FROM services 
                WHERE service_id = :service_id AND freelancer_id = :freelancer_id
            ");
            $stmt->execute([
                ':service_id' => $serviceId,
                ':freelancer_id' => $_SESSION['user_id']
            ]);
            $service = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $_SESSION['success'] = "Image deleted successfully";
            redirect("edit-service.php?id=" . urlencode($serviceId));
            exit;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = $_POST['title'] ?? '';
    $category =$_POST['category'] ?? '';
    $subcategory = $_POST['subcategory'] ?? '';
    $description = $_POST['description'] ?? '';
    $price = $_POST['price'] ?? '';
    $deliveryTime = $_POST['delivery_time'] ?? '';
    $revisions = $_POST['revisions_included'] ?? '';
    $status = $_POST['status'] ?? 'Active';
    $featuredStatus = isset($_POST['featured_status']) ? 'Yes' : 'No';
    
    if (empty($title) || strlen($title) < 10 || strlen($title) > 100) {
        $errors[] = "Service title must be between 10 and 100 characters";
    }
    
    if (empty($category)) {
        $errors[] = "Category is required";
    }
    
    if (empty($subcategory)) {
        $errors[] = "Subcategory is required";
    }
    
    if (empty($description) || strlen($description) < 100 || strlen($description) > 2000) {
        $errors[] = "Description must be between 100 and 2000 characters";
    }
    
    if (empty($deliveryTime) || !is_numeric($deliveryTime) || $deliveryTime < 1 || $deliveryTime > 90) {
        $errors[] = "Delivery time must be between 1 and 90 days";
    }
    
    if (!is_numeric($revisions) || $revisions < 0 || $revisions > 999) {
        $errors[] = "Revisions must be between 0 and 999";
    }
    
    if (empty($price) || !is_numeric($price) || $price < 5 || $price > 10000) {
        $errors[] = "Price must be between $5 and $10,000";
    }
    
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM services 
        WHERE title = :title AND freelancer_id = :freelancer_id AND service_id != :service_id
    ");
    $stmt->execute([
        ':title' => $title,
        ':freelancer_id' => $_SESSION['user_id'],
        ':service_id' => $serviceId
    ]);
    if ($stmt->fetchColumn() > 0) {
        $errors[] = "You already have a service with this title";
    }
    
    if ($featuredStatus === 'Yes') {
        if ($status === 'Inactive') {
            $errors[] = "Only Active services can be featured";
            $featuredStatus = 'No';
        } else {
            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM services 
                WHERE freelancer_id = :freelancer_id 
                AND featured_status = 'Yes' 
                AND service_id != :service_id
            ");
            $stmt->execute([
                ':freelancer_id' => $_SESSION['user_id'],
                ':service_id' => $serviceId
            ]);
            $featuredCount = $stmt->fetchColumn();
            
            if ($featuredCount >= 3) {
                $errors[] = "You can only have maximum 3 featured services";
                $featuredStatus = 'No';
            }
        }
    }
    
    if ($status === 'Inactive') {
        $featuredStatus = 'No';
    }
    
    $imagePaths = [
        'image_1' => $service['image_1'],
        'image_2' => $service['image_2'],
        'image_3' => $service['image_3']
    ];
    
    $allowedImageTypes = ['jpg', 'jpeg', 'png'];
    $maxImageSize = 5242880; // 5MB
    
    for ($i = 1; $i <= 3; $i++) {
        $fileKey = "image_$i";
        
        if (isset($_FILES[$fileKey]) && $_FILES[$fileKey]['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES[$fileKey]['error'] === UPLOAD_ERR_OK) {
                $fileExt = strtolower(pathinfo($_FILES[$fileKey]['name'], PATHINFO_EXTENSION));
                
                if (!in_array($fileExt, $allowedImageTypes)) {
                    $errors[] = "Image $i must be JPG, JPEG, or PNG";
                    continue;
                }
                
                if ($_FILES[$fileKey]['size'] > $maxImageSize) {
                    $errors[] = "Image $i must be less than 5MB";
                    continue;
                }
                
                $tmpPath = $_FILES[$fileKey]['tmp_name'];
                if (!validateImageDimensions($tmpPath, 800, 600)) {
                    $errors[] = "Image $i must be at least 800x600 pixels";
                    continue;
                }
                
                $targetDir = "uploads/services/$serviceId/";
                $result = uploadFile($_FILES[$fileKey], $targetDir, $allowedImageTypes, $maxImageSize);
                
                if ($result['success']) {
                    if (!empty($imagePaths[$fileKey]) && file_exists($imagePaths[$fileKey])) {
                        deleteFile($imagePaths[$fileKey]);
                    }
                    
                    $imagePaths[$fileKey] = $result['path'];
                } else {
                    $errors[] = "Failed to upload Image $i: " . $result['error'];
                }
            }
        }
    }
    
    $hasImage = false;
    foreach ($imagePaths as $path) {
        if (!empty($path)) {
            $hasImage = true;
            break;
        }
    }
    
    if (!$hasImage) {
        $errors[] = "At least one image is required";
    }
    
    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("
                UPDATE services SET
                    title = :title,
                    category = :category,
                    subcategory = :subcategory,
                    description = :description,
                    price = :price,
                    delivery_time = :delivery_time,
                    revisions_included = :revisions_included,
                    image_1 = :image_1,
                    image_2 = :image_2,
                    image_3 = :image_3,
                    status = :status,
                    featured_status = :featured_status
                WHERE service_id = :service_id AND freelancer_id = :freelancer_id
            ");
            
            $stmt->execute([
                ':title' => $title,
                ':category' => $category,
                ':subcategory' => $subcategory,
                ':description' => $description,
                ':price' => $price,
                ':delivery_time' => $deliveryTime,
                ':revisions_included' => $revisions,
                ':image_1' => $imagePaths['image_1'],
                ':image_2' => $imagePaths['image_2'],
                ':image_3' => $imagePaths['image_3'],
                ':status' => $status,
                ':featured_status' => $featuredStatus,
                ':service_id' => $serviceId,
                ':freelancer_id' => $_SESSION['user_id']
            ]);
            
            $_SESSION['success'] = "Service updated successfully";
            redirect('my-services.php');
            
        } catch (PDOException $e) {
            $errors[] = "Database error: Failed to update service";
        }
    }
}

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
    'Tutoring & Education' => [
        'Online Tutoring',
        'Course Creation',
        'Educational Content',
        'Test Preparation'
    ]
];

$page_title = "Edit Service - Freelance Marketplace";
require_once 'includes/header.php';
?>

<div class="edit-service-page">
    <div class="container">
        <div class="page-header">
            <h1>Edit Service</h1>
            <a href="my-services.php" class="btn btn-secondary">Back to My Services</a>
        </div>
        
        <?php if (!empty($errors)): ?>
            <div class="message-error">
                <?php foreach ($errors as $error): ?>
                    <p><?php echo htmlspecialchars($error); ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['success'])): ?>
            <div class="message-success">
                <p><?php echo htmlspecialchars($_SESSION['success']); ?></p>
            </div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>
        
        <form method="POST" enctype="multipart/form-data" class="service-form">
            <div class="form-container">
                <div class="form-section">
                    <h2 class="heading-secondary">Basic Information</h2>
                    
                    <div class="form-group">
                        <label for="title" class="form-label">Service Title <span class="required">*</span></label>
                        <input type="text" 
                               id="title" 
                               name="title" 
                               class="form-input"
                               value="<?php echo htmlspecialchars($service['title']); ?>"
                               placeholder="I will create a professional WordPress website"
                               required
                               minlength="10"
                               maxlength="100">
                        <small class="form-help-text">10-100 characters</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="category" class="form-label">Category <span class="required">*</span></label>
                        <select id="category" name="category" class="form-select" required>
                            <option value="">Select a category</option>
                            <?php foreach ($categories as $cat => $subs): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>"
                                        <?php echo $service['category'] === $cat ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="subcategory" class="form-label">Subcategory <span class="required">*</span></label>
                        <select id="subcategory" name="subcategory" class="form-select" required>
                            <option value="">Select a subcategory</option>
                            <?php foreach ($categories as $cat => $subs): ?>
                                <optgroup label="<?php echo htmlspecialchars($cat); ?>">
                                    <?php foreach ($subs as $sub): ?>
                                        <option value="<?php echo htmlspecialchars($sub); ?>"
                                                <?php echo $service['subcategory'] === $sub ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($sub); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="description" class="form-label">Service Description <span class="required">*</span></label>
                        <textarea id="description" 
                                  name="description" 
                                  class="form-input"
                                  rows="8"
                                  placeholder="Describe your service in detail..."
                                  required
                                  minlength="100"
                                  maxlength="2000"><?php echo htmlspecialchars($service['description']); ?></textarea>
                        <small class="form-help-text">100-2000 characters</small>
                    </div>
                </div>
                
                <div class="form-section">
                    <h2 class="heading-secondary">Pricing & Delivery</h2>
                    
                    <div class="form-group">
                        <label for="price" class="form-label">Price (USD) <span class="required">*</span></label>
                        <input type="number" 
                               id="price" 
                               name="price" 
                               class="form-input"
                               value="<?php echo htmlspecialchars($service['price']); ?>"
                               placeholder="50.00"
                               required
                               min="5"
                               max="10000"
                               step="0.01">
                        <small class="form-help-text">$5 - $10,000</small>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="delivery_time" class="form-label">Delivery Time (Days) <span class="required">*</span></label>
                            <input type="number" 
                                   id="delivery_time" 
                                   name="delivery_time" 
                                   class="form-input"
                                   value="<?php echo htmlspecialchars($service['delivery_time']); ?>"
                                   placeholder="7"
                                   required
                                   min="1"
                                   max="90">
                            <small class="form-help-text">1-90 days</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="revisions_included" class="form-label">Revisions <span class="required">*</span></label>
                            <input type="number" 
                                   id="revisions_included" 
                                   name="revisions_included" 
                                   class="form-input"
                                   value="<?php echo htmlspecialchars($service['revisions_included']); ?>"
                                   placeholder="3"
                                   required
                                   min="0"
                                   max="999">
                            <small class="form-help-text">0-999 (999 = unlimited)</small>
                        </div>
                    </div>
                </div>
                
                <div class="form-section">
                    <h2 class="heading-secondary">Service Images</h2>
                    
                    <div class="image-upload-container">
                        <p class="image-upload-instructions">
                             At least one image is required. Upload new images to replace existing ones.
                                    </p>
                        
                        <?php 
                        $hasImages = false;
                        for ($i = 1; $i <= 3; $i++) {
                            if (!empty($service["image_$i"])) {
                                $hasImages = true;
                                break;
                            }
                        }
                        ?>
                        
                        <?php if ($hasImages): ?>
                        <div class="image-thumbnails-display">
                            <?php for ($i = 1; $i <= 3; $i++): ?>
                                <?php $imageKey = "image_$i"; ?>
                                <?php if (!empty($service[$imageKey])): ?>
                                    <div class="thumbnail-item">
                                        <img src="<?php echo htmlspecialchars($service[$imageKey]); ?>" alt="Service Image <?php echo $i; ?>">
                                        
                                        <?php if ($i === 1): ?>
                                            <span class="main-image-indicator">Main</span>
                                        <?php endif; ?>
                                        
                                        <a href="edit-service.php?id=<?php echo urlencode($serviceId); ?>&delete_image=<?php echo $i; ?>" 
                                           class="remove-image-btn" 
                                           title="Remove this image"
                                           onclick="return confirm('Are you sure you want to delete this image?');"></a>
                                    </div>
                                <?php endif; ?>
                            <?php endfor; ?>
                        </div>
                        <?php endif; ?>
                        
                        <div class="form-group">
                            <label for="image_1" class="form-label">
                                <?php echo !empty($service['image_1']) ? 'Replace' : 'Upload'; ?> Image 1 (Main) 
                                <?php if (empty($service['image_1'])): ?><span class="required">*</span><?php else: ?><span class="optional">(optional)</span><?php endif; ?>
                            </label>
                            <input type="file" 
                                   id="image_1" 
                                   name="image_1" 
                                   class="form-input"
                                   accept=".jpg,.jpeg,.png">
                        </div>
                        
                        <div class="form-group">
                            <label for="image_2" class="form-label">
                                <?php echo !empty($service['image_2']) ? 'Replace' : 'Upload'; ?> Image 2 
                                <span class="optional">(optional)</span>
                            </label>
                            <input type="file" 
                                   id="image_2" 
                                   name="image_2" 
                                   class="form-input"
                                   accept=".jpg,.jpeg,.png">
                        </div>
                        
                        <div class="form-group">
                            <label for="image_3" class="form-label">
                                <?php echo !empty($service['image_3']) ? 'Replace' : 'Upload'; ?> Image 3 
                                <span class="optional">(optional)</span>
                            </label>
                            <input type="file" 
                                   id="image_3" 
                                   name="image_3" 
                                   class="form-input"
                                   accept=".jpg,.jpeg,.png">
                        </div>
                        
                        <div class="upload-requirements">
                            <h4>Image Requirements:</h4>
                            <ul>
                                <li>File formats: JPG, JPEG, PNG</li>
                                <li>Maximum file size: 5MB per image</li>
                                <li>Minimum dimensions: 800x600 pixels</li>
                                <li>At least 1 image required</li>
                            </ul>
                        </div>
                    </div>
                </div>
                
                <div class="form-section">
                    <h2 class="heading-secondary">Service Status</h2>
                    
                    <div class="form-group">
                        <label class="form-label">Visibility <span class="required">*</span></label>
                        <div class="radio-group">
                            <label>
                                <input type="radio" 
                                       name="status" 
                                       value="Active"
                                       <?php echo $service['status'] === 'Active' ? 'checked' : ''; ?>>
                                <span class="radio-label">Active (Visible to clients)</span>
                            </label>
                            <label>
                                <input type="radio" 
                                       name="status" 
                                       value="Inactive"
                                       <?php echo $service['status'] === 'Inactive' ? 'checked' : ''; ?>>
                                <span class="radio-label">Inactive (Hidden from clients)</span>
                            </label>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <div class="checkbox-group">
                            <input type="checkbox" 
                                   id="featured_status"
                                   name="featured_status" 
                                   value="Yes"
                                   <?php echo $service['featured_status'] === 'Yes' ? 'checked' : ''; ?>>
                            <label for="featured_status">
                                Mark as Featured <span class="optional">(Maximum 3 featured services)</span>
                            </label>
                        </div>
                        <small class="form-help-text">Only Active services can be featured</small>
                    </div>
                </div>
                
                <div class="form-actions">
                    <a href="my-services.php" class="btn btn-secondary">Cancel</a>
                    <button type="submit" class="btn btn-primary">Update Service</button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>