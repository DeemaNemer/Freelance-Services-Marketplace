<?php


require_once 'includes/db.php.inc';
require_once 'includes/functions.php';

requireLogin();


$errors = [];
$success = '';

$stmt = $pdo->prepare("
    SELECT user_id, first_name, last_name, email, phone, country, city, 
           role, profile_photo, registration_date, password,
           professional_title, skills, years_of_experience
    FROM users 
    WHERE user_id = :user_id
");

$stmt->execute([':user_id' => $_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

$statistics = null;
if (isFreelancer()) {
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM services WHERE freelancer_id = :freelancer_id");
    $stmt->execute([':freelancer_id' => $_SESSION['user_id']]);
    $totalServices = $stmt->fetchColumn();
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as active FROM services WHERE freelancer_id = :freelancer_id AND status = 'Active'");
    $stmt->execute([':freelancer_id' => $_SESSION['user_id']]);
    $activeServices = $stmt->fetchColumn();
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as featured FROM services WHERE freelancer_id = :freelancer_id AND featured_status = 'Yes'");
    $stmt->execute([':freelancer_id' => $_SESSION['user_id']]);
    $featuredServices = $stmt->fetchColumn();
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as completed FROM orders WHERE freelancer_id = :freelancer_id AND status = 'Completed'");
    $stmt->execute([':freelancer_id' => $_SESSION['user_id']]);
    $completedOrders = $stmt->fetchColumn();
    
    $statistics = [
        'total' => $totalServices,
        'active' => $activeServices,
        'featured' => $featuredServices,
        'orders' => $completedOrders
    ];
}

$professionalInfo = null;
if (isFreelancer()) {
    $stmt = $pdo->prepare("
        SELECT professional_title, skills, years_of_experience 
        FROM users 
        WHERE user_id = :user_id
    ");
    $stmt->execute([':user_id' => $_SESSION['user_id']]);
    $professionalInfo = $stmt->fetch(PDO::FETCH_ASSOC);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $country = trim($_POST['country'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $currentPassword = trim($_POST['current_password'] ?? '');
    $newPassword = trim($_POST['new_password'] ?? '');
    $confirmPassword = trim($_POST['confirm_password'] ?? '');
    
    $professionalTitle = trim($_POST['professional_title'] ?? '');
    $skills = trim($_POST['skills'] ?? '');
    $yearsExperience = trim($_POST['years_experience'] ?? '');
    
    $passwordUpdate = false;
    
    if (empty($firstName) || strlen($firstName) < 2 || strlen($firstName) > 50) {
        $errors[] = "First name must be between 2 and 50 characters";
    }
    if (empty($lastName) || strlen($lastName) < 2 || strlen($lastName) > 50) {
        $errors[] = "Last name must be between 2 and 50 characters";
    }
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Valid email is required";
    }
    if (empty($phone) || !preg_match('/^\d{10}$/', $phone)) {
        $errors[] = "Phone number must be 10 digits";
    }
    if (empty($country)) {
        $errors[] = "Country is required";
    }
    if (empty($city) || strlen($city) < 2 || strlen($city) > 50) {
        $errors[] = "City must be between 2 and 50 characters";
    }
    
    if (isFreelancer()) {
        if (empty($professionalTitle) || strlen($professionalTitle) < 10 || strlen($professionalTitle) > 100) {
            $errors[] = "Professional title must be between 10 and 100 characters";
        }
        if (!empty($skills) && strlen($skills) > 200) {
            $errors[] = "Skills must not exceed 200 characters";
        }
        if (!empty($yearsExperience) && (!is_numeric($yearsExperience) || $yearsExperience < 0 || $yearsExperience > 50)) {
            $errors[] = "Years of experience must be between 0 and 50";
        }
    }
    
    if (empty($errors) && $email !== $user['email']) {
        $stmt = $pdo->prepare("SELECT user_id FROM users WHERE email = :email AND user_id != :user_id");
        $stmt->execute([':email' => $email, ':user_id' => $_SESSION['user_id']]);
        if ($stmt->fetch()) {
            $errors[] = "Email is already in use by another account";
        }
    }
    
    if (!empty($newPassword) || !empty($confirmPassword)) {
        if (empty($currentPassword)) {
            $errors[] = "Current password is required to change password";
        } elseif (!password_verify($currentPassword, $user['password'])) {
            $errors[] = "Current password is incorrect";
        } elseif (empty($newPassword)) {
            $errors[] = "New password is required";
        } elseif (strlen($newPassword) < 8) {
            $errors[] = "New password must be at least 8 characters";
        } elseif ($newPassword !== $confirmPassword) {
            $errors[] = "New passwords do not match";
        } else {
            $passwordUpdate = true;
        }
    }
    
    $photoPath = $user['profile_photo'];

    if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
        $targetDir = "uploads/profiles/{$_SESSION['user_id']}/";
        $uploadResult = uploadFile(
            $_FILES['profile_photo'], 
            $targetDir, 
            ['jpg', 'jpeg', 'png'], 
            2097152 // 2MB
        );
        
        if ($uploadResult['success']) {
            if (validateImageDimensions($uploadResult['path'], 300, 300)) {
                if (!empty($user['profile_photo']) && file_exists($user['profile_photo'])) {
                    deleteFile($user['profile_photo']);
                }
                $photoPath = $uploadResult['path'];
            } else {
                deleteFile($uploadResult['path']);
                $errors[] = "Profile photo must be at least 300x300 pixels";
            }
        } else {
            $errors[] = $uploadResult['error'];
        }
    }
    
    if (empty($errors)) {
        try {
            $sql = "UPDATE users SET 
                first_name = :first_name,
                last_name = :last_name,
                email = :email,
                phone = :phone,
                country = :country,
                city = :city,
                profile_photo = :profile_photo";

            $params = [
                ':first_name' => $firstName,
                ':last_name' => $lastName,
                ':email' => $email,
                ':phone' => $phone,
                ':country' => $country,
                ':city' => $city,
                ':profile_photo' => $photoPath,
                ':user_id' => $_SESSION['user_id']
            ];

            if ($passwordUpdate) {
                $sql .= ", password = :password";
                $params[':password'] = password_hash($newPassword, PASSWORD_DEFAULT);
            }

            if (isFreelancer()) {
                $sql .= ",
                    professional_title = :professional_title,
                    
                    skills = :skills,
                    years_of_experience = :years_experience";
                $params[':professional_title'] = $professionalTitle;
               
                $params[':skills'] = ($skills === '') ? null : $skills;
                $params[':years_experience'] = ($yearsExperience === '' ? null : (int)$yearsExperience);
            }

            $sql .= " WHERE user_id = :user_id";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            $_SESSION['first_name'] = $firstName;
            $_SESSION['last_name'] = $lastName;
            $_SESSION['profile_photo'] = $photoPath;
            
            $success = "Profile updated successfully!";
            
            header("Location: profile.php?success=1");
            exit();
            
        } catch (PDOException $e) {
            $errors[] = "Database error: " . $e->getMessage();
        }
    }
}

if (isset($_GET['success']) && $_GET['success'] == '1') {
    $success = "Profile updated successfully!";
}
require_once 'includes/header.php';

?>
<div class="profile-page">
    <div class="profile-container">
        <div class="profile-left-column">
            <div class="profile-card">
                <div class="profile-photo-container">
                    <div class="profile-photo-wrapper">
                        <img src="<?php echo htmlspecialchars(getUserPhoto($user['profile_photo'])); ?>" 
                             alt="Profile Photo" 
                             class="profile-photo"
                             id="profile-photo-preview">
                        <label class="photo-upload-overlay" for="quick-photo-upload">
                             Change Photo
                            <input type="file" 
                                   id="quick-photo-upload" 
                                   accept=".jpg,.jpeg,.png"
                                   onchange="handleQuickPhotoUpload(this)">
                        </label>
                    </div>
                </div>
                <div class="profile-info">
                    <h2 class="profile-name">
                        <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>
                    </h2>
                    <p class="profile-email"><?php echo htmlspecialchars($user['email']); ?></p>
                    <span class="role-badge role-badge-<?php echo strtolower($user['role']); ?>">
                        <?php echo htmlspecialchars($user['role']); ?>
                    </span>
                    <p class="member-since">
                        Member since <?php echo formatDate($user['registration_date'], 'F Y'); ?>
                    </p>
                </div>
            </div>
            
            <?php if (isFreelancer() && $statistics): ?>
            <div class="statistics-card">
                <h3>Statistics</h3>
                <div class="stats-grid">
                    <div class="stat-item">
                        <div class="stat-icon total">
                      <img src="icons/bar.svg" alt="Total Stats Icon" class="stat-icon-img">
                                </div>

                        <div class="stat-value"><?php echo $statistics['total']; ?></div>
                        <div class="stat-label">Total Services</div>
                    </div>
                    <div class="stat-item stat-active">
                       <div class="stat-icon active">
    <img src="icons/active.svg" alt="Active Icon" class="stat-icon-img">
</div>

                        <div class="stat-value"><?php echo $statistics['active']; ?></div>
                        <div class="stat-label">Active Services</div>
                    </div>
                    <div class="stat-item stat-featured">
<div class="stat-icon featured">
    <img src="icons/fetared.svg" alt="Featured Icon" class="stat-icon-img">
</div>
                        <div class="stat-value"><?php echo $statistics['featured']; ?>/3</div>
                        <div class="stat-label">Featured Services</div>
                    </div>
                    <div class="stat-item">
<div class="stat-icon orders">
    <img src="icons/order.svg" alt="Orders Icon" class="stat-icon-img">
</div>
                        <div class="stat-value"><?php echo $statistics['orders']; ?></div>
                        <div class="stat-label">Total Orders</div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
        
        <div class="profile-right-column">
            <h1>Edit Profile</h1>
            <?php displayErrors($errors); ?>
            <?php if ($success) displaySuccess($success); ?>
            <form method="POST" enctype="multipart/form-data" class="profile-form" id="profile-form">
                <div class="form-section">
                    <h2>Account Information</h2>
                    <div class="form-group">
                        <label for="email" class="form-label">Email *</label>
                        <input type="email" 
                               id="email" 
                               name="email" 
                               class="form-input" 
                               value="<?php echo htmlspecialchars($user['email']); ?>" 
                               required>
                    </div>
                    <div class="form-group">
                        <label for="current_password" class="form-label">Current Password</label>
                        <input type="password" 
                               id="current_password" 
                               name="current_password" 
                               class="form-input" 
                               placeholder="Required to change password">
                    </div>
                    <div class="form-group">
                        <label for="new_password" class="form-label">New Password</label>
                        <input type="password" 
                               id="new_password" 
                               name="new_password" 
                               class="form-input" 
                               placeholder="Leave blank to keep current password">
                    </div>
                    <div class="form-group">
                        <label for="confirm_password" class="form-label">Confirm New Password</label>
                        <input type="password" 
                               id="confirm_password" 
                               name="confirm_password" 
                               class="form-input" 
                               placeholder="Confirm new password">
                    </div>
                </div>
                
                <div class="form-section">
                    <h2>Personal Information</h2>
                    <div class="form-group">
                        <label for="first_name" class="form-label">First Name *</label>
                        <input type="text" 
                               id="first_name" 
                               name="first_name" 
                               class="form-input" 
                               value="<?php echo htmlspecialchars($user['first_name']); ?>" 
                               required>
                    </div>
                    <div class="form-group">
                        <label for="last_name" class="form-label">Last Name *</label>
                        <input type="text" 
                               id="last_name" 
                               name="last_name" 
                               class="form-input" 
                               value="<?php echo htmlspecialchars($user['last_name']); ?>" 
                               required>
                    </div>
                    <div class="form-group">
                        <label for="phone" class="form-label">Phone Number *</label>
                        <input type="tel" 
                               id="phone" 
                               name="phone" 
                               class="form-input" 
                               value="<?php echo htmlspecialchars($user['phone']); ?>" 
                               required>
                    </div>
                    <div class="form-group">
                        <label for="country" class="form-label">Country *</label>
                        <select id="country" name="country" class="form-select" required>
                            <option value="">Select Country</option>
                            <option value="United States" <?php echo $user['country'] === 'United States' ? 'selected' : ''; ?>>United States</option>
                            <option value="United Kingdom" <?php echo $user['country'] === 'United Kingdom' ? 'selected' : ''; ?>>United Kingdom</option>
                            <option value="Canada" <?php echo $user['country'] === 'Canada' ? 'selected' : ''; ?>>Canada</option>
                            <option value="Australia" <?php echo $user['country'] === 'Australia' ? 'selected' : ''; ?>>Australia</option>
                            <option value="Germany" <?php echo $user['country'] === 'Germany' ? 'selected' : ''; ?>>Germany</option>
                            <option value="France" <?php echo $user['country'] === 'France' ? 'selected' : ''; ?>>France</option>
                            <option value="Palestine" <?php echo $user['country'] === 'Palestine' ? 'selected' : ''; ?>>Palestine</option>
                            <option value="Jordan" <?php echo $user['country'] === 'Jordan' ? 'selected' : ''; ?>>Jordan</option>
                            <option value="Egypt" <?php echo $user['country'] === 'Egypt' ? 'selected' : ''; ?>>Egypt</option>
                            <option value="Saudi Arabia" <?php echo $user['country'] === 'Saudi Arabia' ? 'selected' : ''; ?>>Saudi Arabia</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="city" class="form-label">City *</label>
                        <input type="text" 
                               id="city" 
                               name="city" 
                               class="form-input" 
                               value="<?php echo htmlspecialchars($user['city']); ?>" 
                               required>
                    </div>
                    <div class="form-group">
                        <label for="profile_photo" class="form-label">Profile Photo (optional)</label>
                        <input type="file" 
                               id="profile_photo" 
                               name="profile_photo" 
                               class="form-input" 
                               accept=".jpg,.jpeg,.png">
                        <small>JPG, JPEG, or PNG. Max 2MB. Min 300x300px.</small>
                    </div>
                    
                </div>
                
                <?php if (isFreelancer()): ?>
                <div class="form-section">
                    <h2>Professional Information</h2>

                    <div class="form-group">
                        <label for="professional_title" class="form-label">Professional Title *</label>
                        <input type="text" 
                               id="professional_title" 
                               name="professional_title" 
                               class="form-input"
                               value="<?php echo htmlspecialchars($professionalInfo['professional_title'] ?? ''); ?>"
                               minlength="10" 
                               maxlength="100" 
                               required>
                    </div>

                    

                    <div class="form-group">
                        <label for="skills" class="form-label">Skills (optional, comma-separated)</label>
                        <input type="text" 
                               id="skills" 
                               name="skills" 
                               class="form-input"
                               value="<?php echo htmlspecialchars($professionalInfo['skills'] ?? ''); ?>"
                               maxlength="200" 
                               placeholder="e.g., PHP, MySQL, CSS, HTML">
                    </div>

                    <div class="form-group">
                        <label for="years_experience" class="form-label">Years of Experience (optional)</label>
                        <input type="number" 
                               id="years_experience" 
                               name="years_experience" 
                               class="form-input"
                               value="<?php echo htmlspecialchars($professionalInfo['years_of_experience'] ?? ''); ?>"
                               min="0" 
                               max="50">
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="window.location.href='index.php'">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>


<?php require_once 'includes/footer.php'; ?>