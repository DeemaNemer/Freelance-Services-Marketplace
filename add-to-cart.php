<?php
require_once 'includes/db.php.inc';
require_once 'includes/functions.php';
require_once 'classes/Service.php';

initSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['add_to_cart'])) {
    redirect('browse-services.php');
}

$serviceId = $_POST['service_id'] ?? '';
if (empty($serviceId)) {
    $_SESSION['error'] = "Invalid service";
    redirect('browse-services.php');
}

if (!isLoggedIn()) {
    $_SESSION['error'] = "Please login to add services to cart";
    redirect('login.php');
}

$stmt = $pdo->prepare("
    SELECT s.*, CONCAT(u.first_name, ' ', u.last_name) AS freelancer_name
    FROM services s
    JOIN users u ON s.freelancer_id = u.user_id
    WHERE s.service_id = :sid
");
$stmt->execute([':sid' => $serviceId]);
$s = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$s) {
    $_SESSION['error'] = "Service not found";
    redirect('browse-services.php');
}

if ($s['status'] !== 'Active') {
    $_SESSION['error'] = "This service is no longer available";
    redirect('browse-services.php');
}

if ($_SESSION['user_id'] === $s['freelancer_id']) {
    $_SESSION['error'] = "You cannot purchase your own service";
    redirect('service-detail.php?id=' . $serviceId);
}

$_SESSION['cart'] = $_SESSION['cart'] ?? [];
foreach ($_SESSION['cart'] as $item) {
    if ($item->getServiceId() === $serviceId) {
        $_SESSION['error'] = "Service already in cart";
        redirect('service-detail.php?id=' . $serviceId);
    }
}

$service = new Service(
    $s['service_id'],
    $s['freelancer_id'],
    $s['title'],
    $s['category'],
    $s['subcategory'],
    $s['description'],
    (float)$s['price'],
    (int)$s['delivery_time'],
    (int)$s['revisions_included'],
    $s['image_1'],
    $s['image_2'],
    $s['image_3'],
    date('Y-m-d H:i:s')
);
$service->setFreelancerName($s['freelancer_name']);

$_SESSION['cart'][] = $service;
$_SESSION['success'] = "Service added to cart successfully!";

if (isset($_POST['order_now']) && $_POST['order_now'] === '1') {
    redirect('checkout.php');
}
redirect('service-detail.php?id=' . $serviceId);
