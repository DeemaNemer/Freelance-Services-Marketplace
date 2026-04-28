<?php

require_once 'includes/db.php.inc';
require_once 'includes/functions.php';

initSession();

$totalServicesStmt = $pdo->query("SELECT COUNT(*) FROM services WHERE status = 'Active'");
$totalServices = $totalServicesStmt->fetchColumn();

$totalFreelancersStmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'Freelancer'");
$totalFreelancers = $totalFreelancersStmt->fetchColumn();

$totalOrdersStmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'Completed'");
$totalOrders = $totalOrdersStmt->fetchColumn();

$categoriesStmt = $pdo->query("
    SELECT category, COUNT(*) as service_count 
    FROM services 
    WHERE status = 'Active' 
    GROUP BY category 
    ORDER BY service_count DESC
");
$categories = $categoriesStmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Home - Freelance Services Marketplace";
require_once 'includes/header.php';
?>

<div class="homepage">
    
    <section class="hero-section">
        <div class="container">
            <div class="hero-content">
                <h1 class="hero-title">Find the Perfect Freelance Services for Your Business</h1>
                <p class="hero-subtitle">Connect with talented freelancers across multiple categories</p>
                
                <form method="GET" action="browse-services.php" class="hero-search-form">
                    <input type="text" 
                           name="search" 
                           placeholder="Search for services..." 
                           class="hero-search-input">
                    <button type="submit" class="btn btn-primary btn-search">Search</button>
                </form>
            </div>
        </div>
    </section>
    
    <section class="statistics-section">
        <div class="container">
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-value"><?php echo number_format($totalServices); ?></div>
                    <div class="stat-label">Active Services</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-value"><?php echo number_format($totalFreelancers); ?></div>
                    <div class="stat-label">Freelancers</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-value"><?php echo number_format($totalOrders); ?></div>
                    <div class="stat-label">Completed Orders</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-value"><?php echo count($categories); ?></div>
                    <div class="stat-label">Categories</div>
                </div>
            </div>
        </div>
    </section>
    
    <section class="cta-section">
        <div class="container">
            <div class="cta-content">
                <?php if (!isLoggedIn()): ?>
                    <h2>Ready to Get Started?</h2>
                    <p>Join thousands of businesses and freelancers already using our platform</p>
                    <div class="cta-buttons">
                        <a href="register.php" class="btn btn-primary btn-large">Sign Up Now</a>
                        <a href="browse-services.php" class="btn btn-secondary btn-large">Browse Services</a>
                    </div>
                <?php elseif (isClient()): ?>
                    <h2>Find Your Next Freelancer</h2>
                    <p>Browse thousands of services and find the perfect match for your project</p>
                    <div class="cta-buttons">
                        <a href="browse-services.php" class="btn btn-primary btn-large">Browse Services</a>
                    </div>
                <?php else: ?>
                    <h2>Start Earning Today</h2>
                    <p>Create your service listing and connect with clients worldwide</p>
                    <div class="cta-buttons">
                        <a href="create-service.php" class="btn btn-primary btn-large">Create Service</a>
                        <a href="my-services.php" class="btn btn-secondary btn-large">My Services</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    
</div>

<?php require_once 'includes/footer.php'; ?>