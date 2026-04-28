<?php
require_once 'includes/db.php.inc';
require_once 'includes/functions.php';
initSession();
requireLogin();

$order_id = $_GET['id'] ?? '';
$revision_id = $_GET['revision_id'] ?? '';
if (!$order_id || !$revision_id) redirect('my-orders.php');

$st = $pdo->prepare("SELECT * FROM orders WHERE order_id = :oid AND freelancer_id = :fid AND status = 'Revision Requested'");
$st->execute([':oid' => $order_id, ':fid' => $_SESSION['user_id']]);
$order = $st->fetch(PDO::FETCH_ASSOC);
if (!$order) { $_SESSION['error']="Order not eligible."; redirect('my-orders.php'); }

$rv = $pdo->prepare("SELECT * FROM revision_requests WHERE revision_id = :rid AND order_id = :oid AND request_status = 'New'");
$rv->execute([':rid' => $revision_id, ':oid' => $order_id]);
$revision = $rv->fetch(PDO::FETCH_ASSOC);
if (!$revision) { $_SESSION['error']="Revision not found or already handled."; redirect('order-details.php?id='.$order_id); }

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reason = trim($_POST['reject_reason'] ?? '');
    if (strlen($reason) < 50 || strlen($reason) > 500) $errors[] = "Rejection reason must be 50–500 characters";

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $upR = $pdo->prepare("
                UPDATE revision_requests
                SET request_status = 'Rejected', freelancer_response = :reason, response_date = NOW()
                WHERE revision_id = :rid
            ");
            $upR->execute([':rid' => $revision_id, ':reason' => $reason]);

            $upO = $pdo->prepare("UPDATE orders SET status = 'Delivered' WHERE order_id = :oid");
            $upO->execute([':oid' => $order_id]);

            $pdo->commit();
            $_SESSION['success'] = "Revision was rejected with reason.";
            redirect('order-details.php?id=' . $order_id);

        } catch (Exception $e) {
            $pdo->rollBack();
            $_SESSION['error'] = "Failed to reject revision.";
        }
    }
}



$page_title = "Reject Revision";
include 'includes/header.php';
?>
<div class="reject-revision-page">
    <?php displayErrors($errors); ?>
    <h1>Reject Revision Request</h1>
    <form method="post">
        <div class="form-group">
            <label>Rejection reason (50–500 chars) *</label>
            <textarea name="reject_reason" rows="6" minlength="50" maxlength="500" required></textarea>
        </div>
        <button class="btn btn-danger" type="submit">Reject</button>
        <a class="btn btn-secondary" href="order-details.php?id=<?php echo htmlspecialchars($order_id); ?>">Back</a>
    </form>
</div>
<?php include 'includes/footer.php'; ?>
