<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


$current_page = basename($_SERVER['PHP_SELF']);

$first = htmlspecialchars($_SESSION['first_name'] ?? 'User');
$last  = htmlspecialchars($_SESSION['last_name'] ?? '');
$full_name = trim("$first $last");

$role = $_SESSION['role'] ?? null;

$cart_count = isset($_SESSION['cart']) ? count($_SESSION['cart']) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo $page_title ?? 'Freelance Marketplace'; ?></title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="navigation.css">
     <link rel="stylesheet" href="forms.css">
    <link rel="stylesheet" href="profile.css">


</head>
<body>
    <header class="site-header" role="banner">
        <div class="container">
            <div class="header-content">
                <div class="logo">
                    <a href="index.php" class="brand-link" aria-label="Go to homepage">
                        <h1 class="brand-name">Freelance Marketplace</h1>
                    </a>
                </div>

                <form method="GET" action="browse-services.php" class="hero-search-form">
                    <label for="global-search" class="sr-only">Search services</label>
                    <input
                        id="global-search"
                        type="text"
                        name="search"
                        placeholder="Search services..."
                        class="hero-search-input"
                        minlength="1"
                    >
                    <button type="submit" class="btn btn-primary btn-search">Search</button>
                </form>

                <div class="auth-controls">
                    <?php if (!isset($_SESSION['user_id'])): ?>
                        <a href="login.php" class="btn btn-login">Login</a>
                        <a href="register.php" class="btn btn-signup">Sign Up</a>
                    <?php else: ?>
                        <div class="user-controls">
                            <?php if ($role === 'Client'): ?>
                                <div class="cart-container">
                                    <a href="cart.php" class="cart-link">
                                        <img src="icons/shopping_cart.svg" alt="Shopping cart" class="cart-icon">
                                        <?php if ($cart_count > 0): ?>
                                            <span class="cart-badge"><?php echo $cart_count; ?></span>
                                        <?php endif; ?>
                                    </a>
                                </div>
                            <?php endif; ?>

                            
                            <a href="profile.php" class="profile-card <?php echo strtolower($role ?? ''); ?>-card">
                                <img
                                    src="<?php echo getUserPhoto($_SESSION['profile_photo'] ?? ''); ?>"
                                    alt="<?php echo $full_name; ?>"
                                    class="user-photo"
                                    width="60"
                                    height="60"
                                >
                                <span class="user-name"><?php echo $full_name; ?></span>
                            </a>

                            <a href="logout.php" class="logout-link">Logout</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </header>

<nav>
    <ul>
        <li><a href="index.php" class="<?php echo ($current_page === 'index.php') ? 'active' : ''; ?>">Home</a></li>
        <li><a href="browse-services.php" class="<?php echo ($current_page === 'browse-services.php') ? 'active' : ''; ?>">Browse Services</a></li>
        <?php if (!isset($_SESSION['user_id'])): ?>
            <li><a href="login.php" class="<?php echo ($current_page === 'login.php') ? 'active' : ''; ?>">Login</a></li>
            <li><a href="register.php" class="<?php echo ($current_page === 'register.php') ? 'active' : ''; ?>">Sign Up</a></li>
        <?php else: ?>
            <?php if ($role === 'Client'): ?>
                <li><a href="cart.php" class="<?php echo ($current_page === 'cart.php') ? 'active' : ''; ?>">Shopping Cart</a></li>
                <li><a href="my-orders.php" class="<?php echo ($current_page === 'my-orders.php') ? 'active' : ''; ?>">My Orders</a></li>
                <li><a href="profile.php" class="<?php echo ($current_page === 'profile.php') ? 'active' : ''; ?>">My Profile</a></li>
                <li><a href="logout.php" class="<?php echo ($current_page === 'logout.php') ? 'active' : ''; ?>">Logout</a></li>
            <?php elseif ($role === 'Freelancer'): ?>
                <li><a href="my-services.php" class="<?php echo ($current_page === 'my-services.php') ? 'active' : ''; ?>">My Services</a></li>
                <li><a href="my-orders.php" class="<?php echo ($current_page === 'my-orders.php') ? 'active' : ''; ?>">My Orders</a></li>
                <li><a href="profile.php" class="<?php echo ($current_page === 'profile.php') ? 'active' : ''; ?>">My Profile</a></li>
                <li><a href="logout.php" class="<?php echo ($current_page === 'logout.php') ? 'active' : ''; ?>">Logout</a></li>
            <?php endif; ?>
        <?php endif; ?>
    </ul>
</nav>


    <main class="main-content">
        <div class="container">
            <?php
            if (isset($_SESSION['error'])) {
                echo '<div class="alert alert-error">' . htmlspecialchars($_SESSION['error']) . '</div>';
                unset($_SESSION['error']);
            }

            if (isset($_SESSION['success'])) {
                echo '<div class="alert alert-success">' . htmlspecialchars($_SESSION['success']) . '</div>';
                unset($_SESSION['success']);
            }
            ?>
