<?php


require_once 'includes/db.php.inc';
require_once 'includes/functions.php';

requireFreelancer();

$sortBy = $_GET['sort'] ?? 'created_date';
$sortOrder = $_GET['order'] ?? 'DESC';

$allowedSortColumns = ['title', 'category', 'price', 'status', 'featured_status', 'created_date'];
if (!in_array($sortBy, $allowedSortColumns)) {
    $sortBy = 'created_date';
}

if (!in_array(strtoupper($sortOrder), ['ASC', 'DESC'])) {
    $sortOrder = 'DESC';
}

$nextOrder = ($sortOrder === 'ASC') ? 'DESC' : 'ASC';

$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM services WHERE freelancer_id = :freelancer_id");
$stmt->execute([':freelancer_id' => $_SESSION['user_id']]);
$totalServices = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) as active FROM services WHERE freelancer_id = :freelancer_id AND status = 'Active'");
$stmt->execute([':freelancer_id' => $_SESSION['user_id']]);
$activeServices = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) as featured FROM services WHERE freelancer_id = :freelancer_id AND featured_status = 'Yes'");
$stmt->execute([':freelancer_id' => $_SESSION['user_id']]);
$featuredServices = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) as completed FROM orders WHERE freelancer_id = :freelancer_id AND status = 'Completed'");
$stmt->execute([':freelancer_id' => $_SESSION['user_id']]);
$completedOrders = $stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT service_id, title, category, price, status, featured_status, 
           created_date, image_1
    FROM services 
    WHERE freelancer_id = :freelancer_id 
    ORDER BY $sortBy $sortOrder
");
$stmt->execute([':freelancer_id' => $_SESSION['user_id']]);
$services = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_status'])) {
    $serviceId = $_POST['service_id'] ?? '';
    $newStatus = $_POST['new_status'] ?? '';
    
    if ($newStatus === 'Active' || $newStatus === 'Inactive') {
        if ($newStatus === 'Inactive') {
            $stmt = $pdo->prepare("UPDATE services SET status = :status, featured_status = 'No' WHERE service_id = :service_id AND freelancer_id = :freelancer_id");
        } else {
            $stmt = $pdo->prepare("UPDATE services SET status = :status WHERE service_id = :service_id AND freelancer_id = :freelancer_id");
        }
        
        $stmt->execute([
            ':status' => $newStatus,
            ':service_id' => $serviceId,
            ':freelancer_id' => $_SESSION['user_id']
        ]);
        
        $_SESSION['success'] = "Service updated successfully";
        redirect('my-services.php');
    }
}

function getSortUrl($column, $currentSort, $currentOrder) {
    $newOrder = 'ASC';
    
    if ($column === $currentSort) {
        $newOrder = ($currentOrder === 'ASC') ? 'DESC' : 'ASC';
    }
    
    return 'my-services.php?sort=' . urlencode($column) . '&order=' . urlencode($newOrder);
}

function getSortClass($column, $currentSort, $currentOrder) {
    if ($column === $currentSort) {
        return $currentOrder === 'ASC' ? 'sort-asc' : 'sort-desc';
    }
    return '';
}

require_once 'includes/header.php';
?>

<div class="my-services-page">
    <div class="container">
        <div class="page-header">
            <h1>My Services</h1>
            <a href="create-service.php" class="btn btn-primary">Create New Service</a>
        </div>
        
        <?php displaySessionMessages(); ?>
        
        <div class="statistics-card">
            <h3>Statistics</h3>
            <div class="stats-grid">
                <div class="stat-item">
                    <div class="stat-value"><?php echo $totalServices; ?></div>
                    <div class="stat-label">Total Services</div>
                </div>
                
                <div class="stat-item stat-active">
                    <div class="stat-value"><?php echo $activeServices; ?></div>
                    <div class="stat-label">Active Services</div>
                </div>
                
                <div class="stat-item stat-featured">
                    <div class="stat-value"><?php echo $featuredServices; ?>/3</div>
                    <div class="stat-label">Featured Services</div>
                </div>
                
                <div class="stat-item">
                    <div class="stat-value"><?php echo $completedOrders; ?></div>
                    <div class="stat-label">Total Orders</div>
                </div>
            </div>
        </div>
        
        <?php if (empty($services)): ?>
            <div class="empty-state">
                <p>You haven't created any services yet.</p>
                <a href="create-service.php" class="btn btn-primary">Create Your First Service</a>
            </div>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="services-table">
                    <thead>
                        <tr>
                            <th>Image</th>
                            
                            <th class="sortable <?php echo getSortClass('title', $sortBy, $sortOrder); ?>">
                     <a href="<?php echo getSortUrl('title', $sortBy, $sortOrder); ?>">
                                                     Service Title
                                                 </a>
                                            </th>
                            
                            <th class="sortable <?php echo getSortClass('category', $sortBy, $sortOrder); ?>">
    <a href="<?php echo getSortUrl('category', $sortBy, $sortOrder); ?>">
        Category
    </a>
</th>
                            
                            <th class="sortable <?php echo getSortClass('price', $sortBy, $sortOrder); ?>">
    <a href="<?php echo getSortUrl('price', $sortBy, $sortOrder); ?>">
        Price
    </a>
</th>
                            <th class="sortable <?php echo getSortClass('status', $sortBy, $sortOrder); ?>">
    <a href="<?php echo getSortUrl('status', $sortBy, $sortOrder); ?>">
        Status
    </a>
</th>
                            
                            <th class="sortable <?php echo getSortClass('featured_status', $sortBy, $sortOrder); ?>">
    <a href="<?php echo getSortUrl('featured_status', $sortBy, $sortOrder); ?>">
        Featured
    </a>
</th>
                            
                           <th class="sortable <?php echo getSortClass('created_date', $sortBy, $sortOrder); ?>">
    <a href="<?php echo getSortUrl('created_date', $sortBy, $sortOrder); ?>">
        Created Date
    </a>
</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($services as $service): ?>
                            <tr>
                                <td>
                                    <img src="<?php echo htmlspecialchars($service['image_1']); ?>" 
                                         alt="<?php echo htmlspecialchars($service['title']); ?>" 
                                         class="service-thumbnail">
                                </td>
                                <td>
                                    <a href="service-detail.php?id=<?php echo $service['service_id']; ?>" 
                                       class="service-title-link">
                                        <?php echo htmlspecialchars($service['title']); ?>
                                    </a>
                                </td>
                                <td><?php echo htmlspecialchars($service['category']); ?></td>
                                <td><?php echo formatPrice($service['price']); ?></td>
                                <td>
                                    <span class="badge <?php echo getStatusBadgeClass($service['status']); ?>">
                                        <?php echo htmlspecialchars($service['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($service['featured_status'] === 'Yes'): ?>
                                        <span class="featured-indicator">Featured</span>
                                    <?php else: ?>
                                        <span class="text-muted">No</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo formatDate($service['created_date']); ?></td>
                                <td class="actions-cell">
                                    <a href="edit-service.php?id=<?php echo $service['service_id']; ?>" 
                                       class="btn btn-sm btn-primary">Edit</a>
                                    <form method="POST" class="inline-form">
                                    
                                        <input type="hidden" name="service_id" value="<?php echo $service['service_id']; ?>">
                                        <input type="hidden" name="new_status" value="<?php echo $service['status'] === 'Active' ? 'Inactive' : 'Active'; ?>">
                                        <button type="submit" 
                                                name="change_status" 
                                                class="btn btn-sm <?php echo $service['status'] === 'Active' ? 'btn-secondary' : 'btn-success'; ?>">
                                            <?php echo $service['status'] === 'Active' ? 'Deactivate' : 'Activate'; ?>
                                        </button>
                                    </form>
                                </td>
                                
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>