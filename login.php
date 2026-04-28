<?php
require_once 'includes/db.php.inc';
require_once 'includes/functions.php';

initSession();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'];
    $password = $_POST['password'];

    $failed_attempts = $_SESSION['failed_attempts'][$email] ?? 0;
    $last_attempt_time = $_SESSION['last_attempt_time'][$email] ?? 0;

    if ($failed_attempts >= 5 && (time() - $last_attempt_time) < 900) {
        $remaining = ceil((900 - (time() - $last_attempt_time)) / 60);
        $errors[] = "Account temporarily locked. Try again in {$remaining} minutes.";
    } else {
        if ((time() - $last_attempt_time) >= 900) {
            $failed_attempts = 0;
        }

        if (empty($email) || !isValidEmail($email)) {
            $errors[] = "Valid email is required";
        }

        if (empty($password)) {
            $errors[] = "Password is required";
        }

        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    SELECT user_id, first_name, last_name, email, password, role, status, profile_photo
                    FROM users
                    WHERE email = :email
                ");
                $stmt->execute([':email' => $email]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password'])) {
                    if ($user['status'] !== 'Active') {
                        $errors[] = "Account is not active. Please contact support.";
                    } else {
                        // Successful login
                        $_SESSION['user_id'] = $user['user_id'];
                        $_SESSION['first_name'] = $user['first_name'];
                        $_SESSION['last_name'] = $user['last_name'];
                        $_SESSION['email'] = $user['email'];
                        $_SESSION['role'] = $user['role'];
                        $_SESSION['profile_photo'] = $user['profile_photo'];

                        unset($_SESSION['failed_attempts'][$email]);
                        unset($_SESSION['last_attempt_time'][$email]);

                        if ($user['role'] === 'Client') {
                            redirect('browse-services.php');
                        } else {
                            redirect('my-services.php');
                        }
                    }
                } else {
                    $_SESSION['failed_attempts'][$email] = $failed_attempts + 1;
                    $_SESSION['last_attempt_time'][$email] = time();

                    $errors[] = "Invalid email or password";

                    if ($_SESSION['failed_attempts'][$email] >= 3 && $_SESSION['failed_attempts'][$email] < 5) {
                        $remaining = 5 - $_SESSION['failed_attempts'][$email];
                        $errors[] = "Warning: {$remaining} attempts remaining before account lock";
                    }
                }
            } catch (PDOException $e) {
                $errors[] = "Login failed. Please try again.";
                error_log("Login error: " . $e->getMessage());
            }
        }
    }
}

$page_title = "Login - Freelance Marketplace";
include 'includes/header.php';
?>

<div class="login-page">
    <div class="form-container">
        <h1>Login to Your Account</h1>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <?php foreach ($errors as $error): ?>
                    <p><?= htmlspecialchars($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="" class="login-form">
            <div class="form-group">
                <label for="email">Email Address <span class="required">*</span></label>
                <input type="email" name="email" id="email"
                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
            </div>

            <div class="form-group">
                <label for="password">Password <span class="required">*</span></label>
                <input type="password" name="password" id="password" required>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Login</button>
        </form>

        <p class="form-footer">
            Don't have an account? <a href="register.php">Sign up</a>
            <br>
            <a href="#">Forgot password?</a>
        </p>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
