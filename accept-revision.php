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
if (!$order) { $_SESSION['error'] = "Order not eligible."; redirect('my-orders.php'); }

$rv = $pdo->prepare("SELECT * FROM revision_requests WHERE revision_id = :rid AND order_id = :oid AND request_status = 'New'");
$rv->execute([':rid' => $revision_id, ':oid' => $order_id]);
$revision = $rv->fetch(PDO::FETCH_ASSOC);
if (!$revision) { $_SESSION['error'] = "Revision not found or already handled."; redirect('order-details.php?id='.$order_id); }

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $message = trim($_POST['delivery_message'] ?? '');
    if (strlen($message) < 50 || strlen($message) > 500) $errors[] = "Delivery message must be 50–500 characters";

    $count = 0; foreach ($_FILES as $f) if ($f['error'] !== UPLOAD_ERR_NO_FILE) $count++;
    if ($count < 1 || $count > 5) $errors[] = "Please upload 1–5 files";

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $upR = $pdo->prepare("
                UPDATE revision_requests
                SET request_status = 'Accepted', freelancer_response = :msg, response_date = NOW()
                WHERE revision_id = :rid
            ");
            $upR->execute([':rid' => $revision_id, ':msg' => $message]);

            $upO = $pdo->prepare("UPDATE orders SET status = 'Delivered', deliverable_notes = :msg WHERE order_id = :oid");
            $upO->execute([':msg' => $message, ':oid' => $order_id]);

            $dir = "uploads/orders/{$order_id}/deliverables/";
            if (!file_exists($dir)) mkdir($dir, 0755, true);

            foreach ($_FILES as $file) {
                if ($file['error'] === UPLOAD_ERR_NO_FILE) continue;
                $up = uploadFile($file, $dir, [], 50 * 1024 * 1024);
                if (!$up['success']) throw new Exception($up['error']);

                $fa = $pdo->prepare("
                    INSERT INTO file_attachments (order_id, file_path, original_filename, file_size, file_type, upload_timestamp)
                    VALUES (:oid, :path, :name, :size, 'deliverable', NOW())
                ");
                $fa->execute([
                    ':oid' => $order_id,
                    ':path' => $up['path'],
                    ':name' => $file['name'],
                    ':size' => $file['size']
                ]);
            }

            $pdo->commit();
            $_SESSION['success'] = "Revision accepted and files uploaded.";
            redirect('order-details.php?id=' . $order_id);

        } catch (Exception $e) {
            $pdo->rollBack();
            $_SESSION['error'] = "Failed to process revision: " . $e->getMessage();
        }
    }
}


$page_title = "Accept Revision & Upload";
include 'includes/header.php';
?>
<div class="accept-revision-page">
    <?php displayErrors($errors); ?>
    <h1>Accept Revision & Upload Revised Work</h1>
    <form method="post" enctype="multipart/form-data">
        <div class="form-group">
            <label>Delivery message (50–500 chars) *</label>
            <textarea name="delivery_message" rows="5" minlength="50" maxlength="500" required></textarea>
        </div>
        <div class="form-group">
            <label>Files (1–5)</label>
            <input type="file" name="file_1">
            <input type="file" name="file_2">
            <input type="file" name="file_3">
            <input type="file" name="file_4">
            <input type="file" name="file_5">
        </div>
        <button class="btn btn-success" type="submit">Upload</button>
        <a class="btn btn-secondary" href="order-details.php?id=<?php echo htmlspecialchars($order_id); ?>">Back</a>
    </form>
</div>
<?php include 'includes/footer.php'; ?>
