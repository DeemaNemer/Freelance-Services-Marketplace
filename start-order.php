<?php
require_once 'includes/db.php.inc';
require_once 'includes/functions.php';
initSession();
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('my-orders.php');

$order_id = $_POST['order_id'] ?? '';
if (!$order_id) redirect('my-orders.php');

$stmt = $pdo->prepare("UPDATE orders SET status = 'In Progress' WHERE order_id = :oid AND freelancer_id = :fid AND status = 'Pending'");
$stmt->execute([':oid' => $order_id, ':fid' => $_SESSION['user_id']]);

$_SESSION['success'] = $stmt->rowCount() > 0 ? "Order started. Good luck!" : "Unable to start this order.";
redirect('order-details.php?id=' . $order_id);
