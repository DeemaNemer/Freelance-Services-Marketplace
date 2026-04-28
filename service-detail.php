<?php

require_once 'includes/db.php.inc';
require_once 'includes/functions.php';

initSession();
$serviceId = $_GET['id'] ?? '';

if (empty($serviceId)) {
    $_SESSION['error'] = "Service not found";
    redirect('browse-services.php');
}

$stmt = $pdo->prepare("
    SELECT s.*, u.first_name, u.last_name, u.profile_photo, u.registration_date, u.user_id as freelancer_user_id
    FROM services s 
    JOIN users u ON s.freelancer_id = u.user_id 
    WHERE s.service_id = :service_id
");
$stmt->execute([':service_id' => $serviceId]);
$service = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$service) {
    $_SESSION['error'] = "Service not found";
    redirect('browse-services.php');
}


$isOwner = isLoggedIn() && $_SESSION['user_id'] === $service['freelancer_id'];

$status = strtolower(trim($service['status']));
if ($status !== 'active' && !$isOwner) {
    $_SESSION['error'] = "Service no longer available";
    redirect('browse-services.php');
}

$recentlyViewed = isset($_COOKIE['recently_viewed']) ? explode(',', $_COOKIE['recently_viewed']) : [];
$recentlyViewed = array_values(array_filter($recentlyViewed, fn($id) => $id !== $serviceId));
$recentlyViewed[] = $serviceId;
if (count($recentlyViewed) > 4) $recentlyViewed = array_slice($recentlyViewed, -4);
setcookie('recently_viewed', implode(',', $recentlyViewed), time() + (30 * 24 * 60 * 60), '/');

$recentlyViewedServices = [];
$recentIds = array_filter($recentlyViewed, fn($id) => $id !== $serviceId);
if (!empty($recentIds)) {
    $placeholders = implode(',', array_fill(0, count($recentIds), '?'));
    $stmt = $pdo->prepare("
        SELECT s.*, u.first_name, u.last_name, u.profile_photo 
        FROM services s 
        JOIN users u ON s.freelancer_id = u.user_id 
        WHERE s.service_id IN ($placeholders) AND s.status = 'Active'
        LIMIT 4
    ");
    $stmt->execute($recentIds);
    $recentlyViewedServices = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$page_title = htmlspecialchars($service['title']) . " - Freelance Marketplace";
require_once 'includes/header.php';
?>

<div class="service-detail-page">
    <?php if ($service['status'] === 'Inactive' && $isOwner): ?>
        <div class="message-warning">
            <p>This service is currently inactive and not visible to clients.</p>
        </div>
    <?php endif; ?>

    <div class="service-detail-layout">
        <div class="service-detail-main">
            <div class="image-gallery">
                <div class="main-image-container">
                    <?php
                    $images = array_values(array_filter([
                        $service['image_1'] ?? null,
                        $service['image_2'] ?? null,
                        $service['image_3'] ?? null
                    ]));
                    if (empty($images)) $images = ['assets/placeholder-800x600.png'];
                    ?>
                    <?php foreach ($images as $idx => $imgPath): 
                        $anchor = 'img' . ($idx+1);
                        $defaultClass = $idx === 0 ? 'gallery-image active' : 'gallery-image';
                    ?>
                        <div id="<?php echo $anchor; ?>" class="<?php echo $defaultClass; ?>">
                            <img src="<?php echo htmlspecialchars($imgPath); ?>" alt="<?php echo htmlspecialchars($service['title']); ?>">
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="thumbnails-container">
                    <?php foreach ($images as $idx => $imgPath): 
                        $anchor = '#img' . ($idx+1);
                    ?>
                        <a href="<?php echo $anchor; ?>" class="thumbnail-link">
                            <img src="<?php echo htmlspecialchars($imgPath); ?>" alt="thumb <?php echo $idx+1; ?>" class="thumbnail">
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <h1 class="service-title"><?php echo htmlspecialchars($service['title']); ?></h1>

            <div class="category-breadcrumb">
                <?php echo htmlspecialchars($service['category']); ?> &gt; <?php echo htmlspecialchars($service['subcategory']); ?>
            </div>

            <div class="freelancer-info-card">
    <img src="<?php echo getUserPhoto($service['profile_photo']); ?>" alt="<?php echo htmlspecialchars($service['first_name']); ?>" class="freelancer-photo">
    <div class="freelancer-details">
        <div class="freelancer-name">
            <a href="profile.php?id=<?php echo $service['freelancer_user_id']; ?>">
                <?php echo htmlspecialchars($service['first_name'] . ' ' . $service['last_name']); ?>
            </a>
        </div>
        <div class="freelancer-member-since">
            Member since <?php echo formatDate($service['registration_date'], 'M Y'); ?>
        </div>
        <a href="profile.php?id=<?php echo $service['freelancer_user_id']; ?>" class="view-profile-btn">
            View Full Profile
        </a>
    </div>
</div>

            <div class="service-description-section">
                <h3>About This Service</h3>
                <div class="service-description">
                    <?php echo nl2br(htmlspecialchars($service['description'])); ?>
                </div>
            </div>
        </div>

        <div class="service-detail-sidebar">
            <div class="booking-card">
                <div class="booking-price-section">
                    <div class="price-label">Starting at</div>
                    <div class="price-amount"><?php echo formatPrice($service['price']); ?></div>
                </div>

                <div class="booking-info">
                    <div class="booking-info-item">
                        <img src="icons/clock.svg" alt="Time Icon" class="info-icon">
                        <span><?php echo (int)$service['delivery_time']; ?> days delivery</span>
                    </div>
                    <div class="booking-info-item">
                       <img src="icons/rev.svg" alt="Refresh Icon" class="info-icon">

                        <span>
                            <?php
                            $rev = (int)$service['revisions_included'];
                            echo $rev === 999 ? 'Unlimited revisions' : ($rev . ' revision' . ($rev != 1 ? 's' : '') . ' included');
                            ?>
                        </span>
                    </div>
                </div>

                <div class="booking-actions">
                    <?php if (!isLoggedIn()): ?>
                        <a href="login.php" class="btn btn-primary btn-full">Login to Order</a>
                    <?php elseif ($isOwner): ?>
                        <a href="edit-service.php?id=<?php echo $service['service_id']; ?>" class="btn btn-primary btn-full">Edit Service</a>
                    <?php else: ?>
                        <form method="POST" action="add-to-cart.php" style="margin-bottom:10px;">
                            <input type="hidden" name="service_id" value="<?php echo $service['service_id']; ?>">
                            <button type="submit" name="add_to_cart" class="btn btn-primary btn-full">Add to Cart</button>
                        </form>
                        <form method="POST" action="add-to-cart.php">
                            <input type="hidden" name="service_id" value="<?php echo $service['service_id']; ?>">
                            <input type="hidden" name="order_now" value="1">
                            <button type="submit" name="add_to_cart" class="btn btn-success btn-full">Order Now</button>
                        </form>
                          <a href="#" class="btn btn-secondary btn-full">Contact Freelancer</a>

                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($recentlyViewedServices)): ?>
        <div class="recently-viewed-section">
            <h2>Recently Viewed Services</h2>
            <div class="services-grid">
                <?php foreach ($recentlyViewedServices as $rs): ?>
                    <div class="service-card">
                        <a href="service-detail.php?id=<?php echo $rs['service_id']; ?>" class="service-card-link">
                            <?php if (($rs['featured_status'] ?? 'No') === 'Yes'): ?>
                                <span class="badge-featured">Featured</span>
                            <?php endif; ?>
                            <div class="service-card-image">
                                <img src="<?php echo htmlspecialchars($rs['image_1']); ?>" alt="<?php echo htmlspecialchars($rs['title']); ?>">
                            </div>
                            <div class="service-card-content">
                                <h3 class="service-card-title"><?php echo htmlspecialchars($rs['title']); ?></h3>
                                <div class="service-card-freelancer">
                                    <img src="<?php echo getUserPhoto($rs['profile_photo']); ?>" class="freelancer-avatar" alt="">
                                    <span class="freelancer-name"><?php echo htmlspecialchars($rs['first_name'] . ' ' . $rs['last_name']); ?></span>
                                </div>
                                <div class="service-card-category"><?php echo htmlspecialchars($rs['category']); ?></div>
                                <div class="service-card-price">Starting at <?php echo formatPrice($rs['price']); ?></div>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once 'includes/footer.php'; ?>
