<?php 
require_once 'includes/db.php.inc';
require_once 'includes/functions.php';
initSession();
requireLogin();

$order_id = $_GET['id'] ?? '';
if (!$order_id) redirect('my-orders.php');

$st = $pdo->prepare("SELECT * FROM orders WHERE order_id = :oid AND client_id = :cid AND status = 'Pending'");
$st->execute([':oid' => $order_id, ':cid' => $_SESSION['user_id']]);
$order = $st->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    $_SESSION['error'] = "Order not found or not eligible for cancellation.";
    redirect('my-orders.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $up = $pdo->prepare("UPDATE orders SET status = 'Cancelled' WHERE order_id = :oid AND client_id = :cid AND status = 'Pending'");
    $up->execute([':oid' => $order_id, ':cid' => $_SESSION['user_id']]);

    if ($up->rowCount() > 0) {
        $_SESSION['success'] = "Order cancelled successfully.";
        redirect('my-orders.php');
    } else {
        $_SESSION['error'] = "Failed to cancel order.";
    }
}

$page_title = "Cancel Order";
require_once 'includes/header.php';
?>
<div class="cancel-order-page">
    <h1>Cancel Order</h1>
    <div class="message-warning">
        <p>Are you sure you want to cancel this order? This action cannot be undone.</p>
        <p>Order ID: <?php echo htmlspecialchars($order['order_id']); ?></p>
        <p>Service: <?php echo htmlspecialchars($order['service_title']); ?></p>
        <p>Price: <?php echo formatPrice($order['price']); ?></p>
    </div>
    <form method="post">
        <label>
            <input type="checkbox" name="confirm_cancel" value="1" required>
            I confirm that I want to cancel this order
        </label>
        <button type="submit" class="btn btn-danger">Confirm Cancellation</button>
        <a href="order-details.php?id=<?php echo htmlspecialchars($order_id); ?>" class="btn btn-secondary">Go Back</a>
    </form>
</div>
<?php require_once 'includes/footer.php'; ?>
