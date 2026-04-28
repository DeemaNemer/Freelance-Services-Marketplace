<?php 
require_once 'includes/db.php.inc';
require_once 'includes/functions.php';
initSession();
requireLogin();

$order_id = $_GET['id'] ?? '';
if (!$order_id) redirect('my-orders.php');

$st = $pdo->prepare("SELECT * FROM orders WHERE order_id = :oid AND client_id = :cid AND status = 'Delivered'");
$st->execute([':oid' => $order_id, ':cid' => $_SESSION['user_id']]);
$order = $st->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    $_SESSION['error'] = "Order not eligible for completion.";
    redirect('my-orders.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $st = $pdo->prepare("UPDATE orders SET status = 'Completed', completion_date = NOW() WHERE order_id = :oid");
    $st->execute([':oid' => $order_id]);

    $_SESSION['success'] = "Order marked as completed.";
    redirect('order-details.php?id=' . $order_id);
}

$page_title = "Complete Order Confirmation";
include 'includes/header.php';
?>
<div class="complete-order-page">
    <h1>Complete Order</h1>
    <p>Are you sure you want to mark this order as completed? This action cannot be undone.</p>
    <form method="post">
        <button type="submit" class="btn btn-success">Confirm Completion</button>
        <a href="order-details.php?id=<?php echo htmlspecialchars($order_id); ?>" class="btn btn-secondary">Go Back</a>
    </form>
</div>
<?php include 'includes/footer.php'; ?>
