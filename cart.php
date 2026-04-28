<?php
require_once 'includes/db.php.inc';
require_once 'includes/functions.php';
require_once 'classes/Service.php';

initSession();
requireClient();
$serviceId = $_GET['id'] ?? '';

if (isset($_GET['remove'])) {
    $rid = $_GET['remove'];
    if (!empty($_SESSION['cart'])) {
        foreach ($_SESSION['cart'] as $k => $svc) {
            if ($svc->getServiceId() === $rid) {
                unset($_SESSION['cart'][$k]);
                $_SESSION['cart'] = array_values($_SESSION['cart']);
                $_SESSION['success'] = "Service removed from cart.";
                break;
            }
        }
    }
    redirect('cart.php');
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
$items = $_SESSION['cart'] ?? [];
$subtotal = 0; $fee = 0;
foreach ($items as $svc) {
    $subtotal += $svc->getPrice();
    $fee += $svc->calculateServiceFee();
}
$total = $subtotal + $fee;

$page_title = "Shopping Cart - Freelance Marketplace";
include 'includes/header.php';
?>
<div class="cart-page">
    <h1>Shopping Cart</h1>

    <?php if (empty($items)): ?>
        <div class="empty-cart">
            <div class="empty-cart-icon">🛒</div>
            <h2>Your cart is empty</h2>
            <p>Browse our services and add items to your cart</p>
            <a href="browse-services.php" class="btn btn-primary">Browse Services</a>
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
    <?php else: ?>
        <div class="cart-content">
            <div class="cart-items">
                <table class="cart-table">
                    <thead>
                        <tr>
                            <th>Service</th>
                            <th>Category</th>
                            <th>Delivery</th>
                            <th>Revisions</th>
                            <th>Price</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $svc): ?>
                        <tr>
                            <td class="cart-service-info">
                                <a href="service-detail.php?id=<?php echo $svc->getServiceId(); ?>">
                                    <img src="<?php echo htmlspecialchars($svc->getImage()); ?>" class="cart-service-image" alt="">
                                </a>
                                <div class="cart-service-details">
                                    <h4><a href="service-detail.php?id=<?php echo $svc->getServiceId(); ?>">
                                        <?php echo htmlspecialchars($svc->getTitle()); ?></a></h4>
                                    <p class="cart-freelancer">By <?php echo htmlspecialchars($svc->getFreelancerName()); ?></p>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($svc->getCategory()); ?></td>
                            <td><?php echo $svc->getFormattedDelivery(); ?></td>
                            <td><?php echo htmlspecialchars($svc->getFormattedRevisions()); ?></td>
                            <td class="cart-price"><?php echo $svc->getFormattedPrice(); ?></td>
                            <td>
                                <a class="btn btn-remove" href="cart.php?remove=<?php echo $svc->getServiceId(); ?>" onclick="return confirm('Remove this service from cart?')">Remove</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="cart-summary">
                <div class="summary-card">
                    <h3>Order Summary</h3>
                    <div class="summary-row"><span>Subtotal:</span><span><?php echo formatPrice($subtotal); ?></span></div>
                    <div class="summary-row"><span>Service Fee (5%):</span><span><?php echo formatPrice($fee); ?></span></div>
                    <div class="summary-divider"></div>
                    <div class="summary-row summary-total"><span>Total:</span><span><?php echo formatPrice($total); ?></span></div>
                    <a href="checkout.php" class="btn btn-primary btn-block">Proceed to Checkout</a>
                    <a href="browse-services.php" class="btn btn-secondary btn-block">Continue Shopping</a>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php include 'includes/footer.php'; ?>
