<?php

function initSession() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    initSession();
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Check if user is a client
 */
function isClient() {
    initSession();
    return isLoggedIn() && $_SESSION['role'] === 'Client';
}

/**
 * Check if user is a freelancer
 */
function isFreelancer() {
    initSession();
    return isLoggedIn() && $_SESSION['role'] === 'Freelancer';
}

/**
 * Redirect to another page
 */
function redirect($url) {
    header("Location: " . $url);
    exit();
}

/**
 * Redirect if not logged in
 */
function requireLogin() {
    if (!isLoggedIn()) {
        $_SESSION['error'] = "Please login to access this page.";
        redirect('login.php');
    }
}

/**
 * Redirect if not client
 */
function requireClient() {
    requireLogin();
    if (!isClient()) {
        $_SESSION['error'] = "Access denied. Clients only.";
        redirect('index.php');
    }
}

/**
 * Redirect if not freelancer
 */
function requireFreelancer() {
    requireLogin();
    if (!isFreelancer()) {
        $_SESSION['error'] = "Access denied. Freelancers only.";
        redirect('index.php');
    }
}

function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}


function isStrongPassword($password) {
    $pattern = '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&#])[A-Za-z\d@$!%*?&#]{8,}$/';
    return preg_match($pattern, $password);
}


function generateUniqueId($pdo, $table, $column) {
    do {
        $id = str_pad(mt_rand(0, 9999999999), 10, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE {$column} = :id");
        $stmt->execute([':id' => $id]);
        $exists = $stmt->fetchColumn() > 0;
    } while ($exists);
    
    return $id;
}

function formatPrice($price) {
    return '$' . number_format($price, 2);
}

function formatDate($date, $format = 'M d, Y') {
    return date($format, strtotime($date));
}

function uploadFile($file, $targetDir, $allowedTypes = [], $maxSize = 5242880) {
    // Check if file was uploaded
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['success' => false, 'error' => 'No file uploaded'];
    }
    
    //Check for upload errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'File upload error'];
    }
    
    // Check file size
    if ($file['size'] > $maxSize) {
        $maxMB = $maxSize / 1048576;
        return ['success' => false, 'error' => "File size exceeds {$maxMB}MB"];
    }
    
    // Check file type
    $fileExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!empty($allowedTypes) && !in_array($fileExt, $allowedTypes)) {
        return ['success' => false, 'error' => 'Invalid file type'];
    }
    
    // Create directory if it doesn't exist
    if (!file_exists($targetDir)) {
        mkdir($targetDir, 0755, true);
    }
    
    // Generate unique filename
    $fileName = uniqid() . '_' . time() . '.' . $fileExt;
    $targetPath = $targetDir . $fileName;
    
    // Move uploaded file
    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
        return ['success' => true, 'path' => $targetPath, 'filename' => $fileName];
    }
    
    return ['success' => false, 'error' => 'Failed to move uploaded file'];
}


function deleteFile($filePath) {
    if (file_exists($filePath)) {
        return unlink($filePath);
    }
    return false;
}

function getCartCount() {
    initSession();
    if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        return 0;
    }
    return count($_SESSION['cart']);
}


function calculateServiceFee($price) {
    return $price * 0.05;
}


function calculateTotalWithFee($price) {
    return $price + calculateServiceFee($price);
}

function getStatusBadgeClass($status) {
    $classes = [
        'Pending' => 'status-pending',
        'In Progress' => 'status-in-progress',
        'Delivered' => 'status-completed',
        'Completed' => 'status-completed',
        'Revision Requested' => 'status-revision-requested',
        'Cancelled' => 'status-cancelled',
        'Active' => 'status-active',
        'Inactive' => 'status-inactive'
    ];
    
    return $classes[$status] ?? 'status-inactive';
}

function displayErrors($errors) {
    if (!empty($errors)) {
        echo '<div class="alert alert-error">';
        foreach ($errors as $error) {
            echo '<p>' . htmlspecialchars($error) . '</p>';
        }
        echo '</div>';
    }
}


function displaySuccess($message) {
    if (!empty($message)) {
        echo '<div class="alert alert-success">';
        echo '<p>' . htmlspecialchars($message) . '</p>';
        echo '</div>';
    }
}

function displaySessionMessages() {
    initSession();
    
    if (isset($_SESSION['error'])) {
        echo '<div class="alert alert-error">';
        echo '<p>' . htmlspecialchars($_SESSION['error']) . '</p>';
        echo '</div>';
        unset($_SESSION['error']);
    }
    
    if (isset($_SESSION['success'])) {
        echo '<div class="alert alert-success">';
        echo '<p>' . htmlspecialchars($_SESSION['success']) . '</p>';
        echo '</div>';
        unset($_SESSION['success']);
    }
}

function validateImageDimensions($filePath, $minWidth, $minHeight) {
    $imageInfo = getimagesize($filePath);
    if ($imageInfo === false) {
        return false;
    }
    
    return $imageInfo[0] >= $minWidth && $imageInfo[1] >= $minHeight;
}

function formatFileSize($bytes) {
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    } elseif ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    } else {
        return $bytes . ' bytes';
    }
}

function getUserPhoto($photo) {
    if (!empty($photo) && file_exists($photo)) {
        return $photo;
    }
    return 'uploads/profiles/default-avatar.png';
}
?>