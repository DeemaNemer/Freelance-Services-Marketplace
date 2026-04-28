<?php
require_once 'includes/db.php.inc';
require_once 'includes/functions.php';

initSession();

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $first_name = $_POST['first_name'] ?? '';
    $last_name = $_POST['last_name'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $phone = $_POST['phone'] ?? '';
    $country = $_POST['country'] ?? '';
    $city = $_POST['city'] ?? '';
    $role = $_POST['role'] ?? '';
   
    $age_verify = isset($_POST['age_verify']);
    
    if (empty($first_name) || strlen($first_name) < 2 || strlen($first_name) > 50) {
        $errors['first_name'] = "First name must be 2-50 characters";
    }
    if (!preg_match('/^[a-zA-Z\s]+$/', $first_name)) {
        $errors['first_name'] = "First name can only contain letters and spaces";
    }
    
    if (empty($last_name) || strlen($last_name) < 2 || strlen($last_name) > 50) {
        $errors['last_name'] = "Last name must be 2-50 characters";
    }
    if (!preg_match('/^[a-zA-Z\s]+$/', $last_name)) {
        $errors['last_name'] = "Last name can only contain letters and spaces";
    }
    
    if (empty($email) || !isValidEmail($email)) {
        $errors['email'] = "Valid email is required";
    }
    
    if (empty($password) || !isStrongPassword($password)) {
        $errors['password'] = "Password must be at least 8 characters with uppercase, lowercase, number, and special character";
    }
    
    if ($password !== $confirm_password) {
        $errors["password"] = "Passwords do not match";
    }
    
    if (empty($phone) || !preg_match('/^\d{10}$/', $phone)) {
        $errors['phone'] = "Phone must be exactly 10 digits";
    }
    
    if (empty($country)) {
        $errors['country'] = "Country is required";
    }
    
    if (empty($city) || strlen($city) < 2 || strlen($city) > 50) {
        $errors['city'] = "City is required (2-50 characters)";
    }
    
    if (empty($role) || !in_array($role, ['Client', 'Freelancer'])) {
        $errors['role'] = "Please select account type";
    }
    
    
    
    if (!$age_verify) {
        $errors['age_verify'] = "You must be 18+ years old to register";
    }
    $rating = null;
    if ($role === 'Freelancer') {
    $rating = 0.0;
    }
    if (empty($errors)) {
        $stmt = $pdo->prepare("SELECT user_id FROM users WHERE email = :email");
        $stmt->execute([':email' => $email]);
        if ($stmt->fetch()) {
            $errors['email'] = "Email already registered";
        }
    }
    

if (empty($errors)) {
    try {
        $user_id = generateUniqueId($pdo, 'users', 'user_id');
        
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        
        $photoPath = null;
        if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
            $targetDir = "uploads/profiles/{$user_id}/";
            $uploadResult = uploadFile(
                $_FILES['profile_photo'], 
                $targetDir, 
                ['jpg', 'jpeg', 'png'], 
                2097152 // 2MB
            );
            
            if ($uploadResult['success']) {
                if (validateImageDimensions($uploadResult['path'], 300, 300)) {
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
            $stmt = $pdo->prepare("
                INSERT INTO users (
                    user_id, first_name, last_name, email, password, 
                    phone, country, city, role, rating,profile_photo, status, registration_date
                ) VALUES (
                    :user_id, :first_name, :last_name, :email, :password,
                    :phone, :country, :city, :role,:rating, :profile_photo, 'Active', NOW()
                )
            ");
            
            $stmt->execute([
                ':user_id' => $user_id,
                ':first_name' => $first_name,
                ':last_name' => $last_name,
                ':email' => $email,
                ':password' => $password_hash,
                ':phone' => $phone,
                ':country' => $country,
                ':city' => $city,
                ':role' => $role,
                ':profile_photo' => $photoPath,
                ':rating' => $rating

            ]);
            
            $_SESSION['success'] = "Account created successfully! Please login.";
            
            header("refresh:2;url=login.php");
            $success = "Registration successful! Redirecting to login...";
        }
        
    } catch (PDOException $e) {
        $errors[] = "Registration failed. Please try again.";
        error_log("Registration error: " . $e->getMessage());
    }
}
}

$page_title = "Register - Freelance Marketplace";
include 'includes/header.php';
?>



<div class="register-page">
    <div class="form-container">
        <h1>Create Your Account</h1>
        <p class="subtitle">Join our freelance marketplace today</p>
        
        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <?php foreach ($errors as $error): ?>
                    <p><?php echo htmlspecialchars($error); ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success">
                <p><?php echo htmlspecialchars($success); ?></p>
            </div>
        <?php endif; ?>
        
        <form method="POST" action="" enctype="multipart/form-data">
            <section class="form-section">
                <h2>Personal Information</h2>

                <div class="form-row">
                    <div class="form-group">
                        <label for="first_name">First Name <span class="required">*</span></label>
                        <input type="text" id="first_name" name="first_name"
                               value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>"
                               placeholder="John"
                               maxlength="50"
                               class="<?php echo isset($errors['first_name']) ? 'error' : ''; ?>" required>
                        <?php if (isset($errors['first_name'])): ?>
                            <span class="error-message"><?php echo $errors['first_name']; ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="last_name">Last Name <span class="required">*</span></label>
                        <input type="text" id="last_name" name="last_name"
                               value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>"
                               placeholder="Doe"
                               maxlength="50"
                               class="<?php echo isset($errors['last_name']) ? 'error' : ''; ?>" required>
                        <?php if (isset($errors['last_name'])): ?>
                            <span class="error-message"><?php echo $errors['last_name']; ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="email">Email Address <span class="required">*</span></label>
                    <input type="email" id="email" name="email"
                           value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                           placeholder="example@email.com"
                           maxlength="100"
                           class="<?php echo isset($errors['email']) ? 'error' : ''; ?>" required>
                    <?php if (isset($errors['email'])): ?>
                        <span class="error-message"><?php echo $errors['email']; ?></span>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="phone">Phone Number <span class="required">*</span></label>
                    <input type="tel" id="phone" name="phone"
                           value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>"
                           pattern="\d{10}" 
                           placeholder="1234567890"
                           class="<?php echo isset($errors['phone']) ? 'error' : ''; ?>" required>
                    <?php if (isset($errors['phone'])): ?>
                        <span class="error-message"><?php echo $errors['phone']; ?></span>
                    <?php endif; ?>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="country">Country <span class="required">*</span></label>
                        <select id="country" name="country"
                                class="<?php echo isset($errors['country']) ? 'error' : ''; ?>" required>
                            <option value="">Select Country</option>
                            <?php 
                            $countries = ['United States','United Kingdom','Canada','Australia','Germany','France','Palestine','Jordan','Egypt'];
                            foreach ($countries as $c): ?>
                                <option value="<?= $c ?>" <?= (($_POST['country'] ?? '') == $c) ? 'selected' : ''; ?>><?= $c ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['country'])): ?>
                            <span class="error-message"><?php echo $errors['country']; ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="city">City <span class="required">*</span></label>
                        <input type="text" id="city" name="city"
                               value="<?php echo htmlspecialchars($_POST['city'] ?? ''); ?>"
                               placeholder="Enter your city"
                               maxlength="50"
                               class="<?php echo isset($errors['city']) ? 'error' : ''; ?>" required>
                        <?php if (isset($errors['city'])): ?>
                            <span class="error-message"><?php echo $errors['city']; ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="profile_photo">Profile Photo <span class="optional">(Optional)</span></label>
                    <input type="file" id="profile_photo" name="profile_photo" accept=".jpg,.jpeg,.png">
                    <small>JPG, JPEG, or PNG. Max 2MB. Min 300x300px.</small>
                </div>
            </section>

            <section class="form-section">
                <h2>Account Security</h2>

                <div class="form-group">
                    <label for="password">Password <span class="required">*</span></label>
                    <input type="password" id="password" name="password"
                           placeholder="Min 8 chars with uppercase, lowercase, number & special char"
                           class="<?php echo isset($errors['password']) ? 'error' : ''; ?>" required>
                    <?php if (isset($errors['password'])): ?>
                        <span class="error-message"><?php echo $errors['password']; ?></span>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm Password <span class="required">*</span></label>
                    <input type="password" id="confirm_password" name="confirm_password"
                           placeholder="Re-enter your password"
                           class="<?php echo isset($errors['password']) ? 'error' : ''; ?>" required>
                </div>
            </section>

            <section class="form-section">
                <h2>Account Type</h2>

                <div class="form-group radio-group <?php echo isset($errors['role']) ? 'error' : ''; ?>">
                    <label>
                        <input type="radio" id="role-client" name="role" value="Client"
                               <?php echo (($_POST['role'] ?? '') == 'Client') ? 'checked' : ''; ?> required>
                        <strong>Client</strong> - I want to hire freelancers
                    </label>

                    <label>
                        <input type="radio" id="role-freelancer" name="role" value="Freelancer"
                               <?php echo (($_POST['role'] ?? '') == 'Freelancer') ? 'checked' : ''; ?>>
                        <strong>Freelancer</strong> - I want to offer services
                    </label>
                    <?php if (isset($errors['role'])): ?>
                        <span class="error-message"><?php echo $errors['role']; ?></span>
                    <?php endif; ?>
                </div>
            </section>

            <div class="form-group checkbox-group <?php echo isset($errors['age_verify']) ? 'error' : ''; ?>">
                <label>
                    <input type="checkbox" name="age_verify" value="1"
                           <?php echo isset($_POST['age_verify']) ? 'checked' : ''; ?> required>
                    I am 18+ years old
                </label>
                <?php if (isset($errors['age_verify'])): ?>
                    <span class="error-message"><?php echo $errors['age_verify']; ?></span>
                <?php endif; ?>
            </div>

            <div class="form-actions">
                <a href="login.php" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Create Account</button>
            </div>
        </form>

        <p class="form-footer">
            Already have an account? <a href="login.php">Login here</a>
        </p>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
