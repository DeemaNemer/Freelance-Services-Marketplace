<?php
require_once 'includes/db.php.inc';
require_once 'includes/functions.php';

initSession();
requireLogin();

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];

$filter = ($_GET['filter'] ?? 'All');
$valid_filters = ['All', 'Pending', 'In Progress', 'Delivered', 'Completed', 'Revision Requested', 'Cancelled'];
if (!in_array($filter, $valid_filters)) $filter = 'All';

if ($role === 'Client') {
    $query = "
        SELECT o.*, CONCAT(u.first_name, ' ', u.last_name) AS other_party_name, u.profile_photo AS other_party_photo
        FROM orders o
        JOIN users u ON o.freelancer_id = u.user_id
        WHERE o.client_id = :uid
    ";
} else {
    $query = "
        SELECT o.*, CONCAT(u.first_name, ' ', u.last_name) AS other_party_name, u.profile_photo AS other_party_photo
        FROM orders o
        JOIN users u ON o.client_id = u.user_id
        WHERE o.freelancer_id = :uid
    ";
}

if ($filter !== 'All') $query .= " AND o.status = :status";
$query .= " ORDER BY o.order_date DESC";

$stmt = $pdo->prepare($query);
$stmt->bindParam(':uid', $user_id);
if ($filter !== 'All') $stmt->bindParam(':status', $filter);
$stmt->execute();
$orders = $stmt->fetchAll();

$page_title = "My Orders - Freelance Marketplace";
include 'includes/header.php';
?>
<div class="my-orders-page">
    <div class="page-header">
        <h1>My Orders</h1>
        <p><?php echo $role === 'Client' ? 'Orders you have placed' : 'Orders assigned to you'; ?></p>
    </div>

    <div class="orders-filter">
    <label for="status-filter">Filter by Status:</label>
    <form method="GET" action="my-orders.php" class="filter-form">
        <select name="filter" id="status-filter" class="filter-select">
            <?php foreach ($valid_filters as $s): ?>
                <option value="<?php echo $s; ?>" <?php echo $filter === $s ? 'selected' : ''; ?>>
                    <?php echo $s === 'All' ? 'All Orders' : $s; ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-apply-filter">Apply Filter</button>
    </form>
</div>
</div>

    <?php if (empty($orders)): ?>
        <div class="no-orders">
            <p>No orders found.</p>
            <?php if ($role === 'Client'): ?>
                <a href="browse-services.php" class="btn btn-primary">Browse Services</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="orders-table-container">
            <table class="orders-table">
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Service</th>
                        <th><?php echo $role === 'Client' ? 'Freelancer' : 'Client'; ?></th>
                        <th>Price</th>
                        <th>Status</th>
                        <th>Order Date</th>
                        <th>Expected Delivery</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($orders as $o): ?>
                    <tr>
                        <td class="order-id"><a href="order-details.php?id=<?php echo $o['order_id']; ?>">#<?php echo htmlspecialchars($o['order_id']); ?></a></td>
                        <td class="service-title"><?php echo htmlspecialchars($o['service_title']); ?></td>
                        <td class="other-party">
                            <div class="party-info">
                                <img src="<?php echo getUserPhoto($o['other_party_photo']); ?>" class="party-avatar" alt="">
                                <span><?php echo htmlspecialchars($o['other_party_name']); ?></span>
                            </div>
                        </td>
                        <td class="order-price"><?php echo formatPrice($o['price']); ?></td>
                        <td><span class="badge <?php echo getStatusBadgeClass($o['status']); ?>"><?php echo htmlspecialchars($o['status']); ?></span></td>
                        <td><?php echo formatDate($o['order_date']); ?></td>
                        <td><?php echo formatDate($o['expected_delivery']); ?></td>
                        <td><a href="order-details.php?id=<?php echo $o['order_id']; ?>" class="btn btn-sm btn-primary">View Details</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php include 'includes/footer.php'; ?>
