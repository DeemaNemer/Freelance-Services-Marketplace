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
if (!$order) { $_SESSION['error']="Order not eligible for revision."; redirect('my-orders.php'); }

$cnt = $pdo->prepare("SELECT COUNT(*) FROM revision_requests WHERE order_id = :oid AND request_status IN ('Accepted','Rejected')");
$cnt->execute([':oid' => $order_id]);
$used = (int)$cnt->fetchColumn();

$limit = (int)$order['revisions_included'];
$unlimited = ($limit === 999);
$remaining = $unlimited ? PHP_INT_MAX : max(0, $limit - $used);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $notes = trim($_POST['revision_notes'] ?? '');
    $confirm = isset($_POST['confirm']);

    if (strlen($notes) < 50 || strlen($notes) > 500) $errors[] = "Description must be 50–500 characters";
    if (!$confirm) $errors[] = "Please confirm this counts toward your revision limit";
    if (!$unlimited && $remaining <= 0) $errors[] = "You have used all revision requests for this order.";

    $revisionFilePath = null;
    $uploadedAttachment = null;
    if (isset($_FILES['revision_file']) && $_FILES['revision_file']['error'] !== UPLOAD_ERR_NO_FILE) {
        $up = uploadFile($_FILES['revision_file'], "uploads/orders/{$order_id}/revisions/", [], 10 * 1024 * 1024);
        if ($up['success']) {
            $revisionFilePath = $up['path'];
            $uploadedAttachment = [
                'path' => $up['path'],
                'name' => $_FILES['revision_file']['name'],
                'size' => $_FILES['revision_file']['size']
            ];
        } else {
            $errors[] = "Revision file upload failed: " . $up['error'];
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $ins = $pdo->prepare("
                INSERT INTO revision_requests (order_id, revision_notes, revision_file, request_status, request_date)
                VALUES (:oid, :notes, :file, 'New', NOW())
            ");
            $ins->execute([
                ':oid' => $order_id,
                ':notes' => $notes,
                ':file' => $revisionFilePath
            ]);

            if ($uploadedAttachment) {
                $fa = $pdo->prepare("
                    INSERT INTO file_attachments (order_id, file_path, original_filename, file_size, file_type, upload_timestamp)
                    VALUES (:oid, :path, :name, :size, 'revision', NOW())
                ");
                $fa->execute([
                    ':oid' => $order_id,
                    ':path' => $uploadedAttachment['path'],
                    ':name' => $uploadedAttachment['name'],
                    ':size' => (int)$uploadedAttachment['size']
                ]);
            }

            $u = $pdo->prepare("UPDATE orders SET status = 'Revision Requested' WHERE order_id = :oid");
            $u->execute([':oid' => $order_id]);

            $pdo->commit();
            $_SESSION['success'] = "Revision request submitted.";
            redirect('order-details.php?id=' . $order_id);

        } catch (Exception $e) {
            $pdo->rollBack();
            $_SESSION['error'] = "Failed to submit revision.";
        }
    }
}
$page_title = "Request Revision";
include 'includes/header.php';
?>
<div class="request-revision-page">
    <?php displayErrors($errors); ?>
    <h1>Request Revision</h1>
    <p>Revisions remaining: <?php echo $unlimited ? 'Unlimited' : $remaining; ?></p>
    <form method="post">
        <div class="form-group">
            <label>Description (50–500 chars) *</label>
            <textarea name="revision_notes" rows="6" minlength="50" maxlength="500" required></textarea>
        </div>
        <label class="checkbox-label">
            <input type="checkbox" name="confirm" value="1" required> I understand this counts toward my revision limit.
        </label>
        <div class="form-actions">
            <button type="submit" class="btn btn-warning">Submit Request</button>
            <a class="btn btn-secondary" href="order-details.php?id=<?php echo htmlspecialchars($order_id); ?>">Back</a>
        </div>
    </form>
</div>
<?php include 'includes/footer.php'; ?>
