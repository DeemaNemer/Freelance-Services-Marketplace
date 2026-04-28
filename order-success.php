<?php
require_once 'includes/db.php.inc';
require_once 'includes/functions.php';

initSession();
requireLogin();

if (empty($_SESSION['created_orders'])) redirect('index.php');
$ids = $_SESSION['created_orders'];
$ph = implode(',', array_fill(0, count($ids), '?'));

$stmt = $pdo->prepare("
    SELECT o.*, CONCAT(u.first_name, ' ', u.last_name) AS freelancer_name
    FROM orders o
    JOIN users u ON o.freelancer_id = u.user_id
    WHERE o.order_id IN ($ph)
    ORDER BY o.order_date DESC
");
$stmt->execute($ids);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
unset($_SESSION['created_orders']);

$page_title = "Order Success";
include 'includes/header.php';
?>
<div class="order-success-page">
    <div class="success-header">
        <div class="success-icon">✓</div>
        <h1>Order Placed Successfully!</h1>
    </div>

    <div class="orders-list">
        <?php foreach ($orders as $o):
            $fee = calculateServiceFee($o['price']);
            $total = $o['price'] + $fee;
        ?>
            <div class="order-success-card">
                <div class="order-card-header">
                    <div>
                        <h3>Order #<?php echo htmlspecialchars($o['order_id']); ?></h3>
                        <span class="badge badge-warning">Pending</span>
                    </div>
                    <div class="order-date"><?php echo formatDate($o['order_date'], 'M d, Y g:i A'); ?></div>
                </div>
                <div class="order-card-body">
                    <h4><?php echo htmlspecialchars($o['service_title']); ?></h4>
                    <p>Freelancer:
                        <a href="profile.php?id=<?php echo $o['freelancer_id']; ?>">
                            <?php echo htmlspecialchars($o['freelancer_name']); ?>
                        </a>
                    </p>
                    <div class="order-details-grid">
                        <div class="detail-item"><span class="detail-label">Total Amount:</span> <span class="detail-value"><?php echo formatPrice($total); ?></span></div>
                        <div class="detail-item"><span class="detail-label">Expected Delivery:</span> <span class="detail-value"><?php echo formatDate($o['expected_delivery']); ?></span></div>
                    </div>
                </div>
                <div class="order-card-footer">
                    <a href="order-details.php?id=<?php echo $o['order_id']; ?>" class="btn btn-primary">View Order Details</a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="success-actions">
        <a href="my-orders.php" class="btn btn-primary btn-large">View All Orders</a>
        <a href="browse-services.php" class="btn btn-secondary btn-large">Browse More Services</a>
    </div>
</div>
<?php include 'includes/footer.php'; ?>
