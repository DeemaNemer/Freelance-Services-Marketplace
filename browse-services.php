<?php
require_once 'includes/db.php.inc';
require_once 'includes/functions.php';

initSession();

$searchQuery = $_GET['search']?? '' ;
$categoryFilter = $_GET['category']?? '' ;
$sortBy = $_GET['sort'] ?? 'newest';

$servicesPerPage = 12;
$currentPage = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($currentPage - 1) * $servicesPerPage;

$sql = "SELECT s.*, u.first_name, u.last_name, u.profile_photo 
        FROM services s 
        JOIN users u ON s.freelancer_id = u.user_id 
        WHERE s.status = 'Active'";

$params = [];

if (!empty($searchQuery)) {
    $sql .= " AND (s.title LIKE :search OR s.description LIKE :search)";
    $params[':search'] = '%' . $searchQuery . '%';
}

if (!empty($categoryFilter)) {
    $sql .= " AND s.category = :category";
    $params[':category'] = $categoryFilter;
}

switch ($sortBy) {
    case 'oldest':
        $sql .= " ORDER BY s.created_date ASC";
        break;
    case 'price_low':
        $sql .= " ORDER BY s.price ASC";
        break;
    case 'price_high':
        $sql .= " ORDER BY s.price DESC";
        break;
    case 'newest':
    default:
        $sql .= " ORDER BY s.created_date DESC";
        break;
}

$countSql = "SELECT COUNT(*) FROM services s WHERE s.status = 'Active'";
if (!empty($searchQuery)) {
    $countSql .= " AND (s.title LIKE :search OR s.description LIKE :search)";
}
if (!empty($categoryFilter)) {
    $countSql .= " AND s.category = :category";
}

$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalServices = $countStmt->fetchColumn();
$totalPages = ceil($totalServices / $servicesPerPage);

$sql .= " LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $servicesPerPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$services = $stmt->fetchAll(PDO::FETCH_ASSOC);

$featuredStmt = $pdo->prepare("
    SELECT s.*, u.first_name, u.last_name, u.profile_photo 
    FROM services s 
    JOIN users u ON s.freelancer_id = u.user_id 
    WHERE s.status = 'Active' AND s.featured_status = 'Yes' 
    ORDER BY RAND() 
    LIMIT 4
");
$featuredStmt->execute();
$featuredServices = $featuredStmt->fetchAll(PDO::FETCH_ASSOC);

$categoriesStmt = $pdo->query("SELECT DISTINCT category FROM services WHERE status = 'Active' ORDER BY category");
$categories = $categoriesStmt->fetchAll(PDO::FETCH_COLUMN);

$page_title = "Browse Services - Freelance Marketplace";
require_once 'includes/header.php';
?>

<div class="browse-services-page">
    <div class="container">
        
        <div class="page-header">
            <h1>Browse Services</h1>
        </div>
        
        <div class="search-filter-bar">
            <form method="GET" action="browse-services.php" class="filter-form">
                
                <div class="search-input-wrapper">
                    <input type="text" 
                           name="search" 
                           placeholder="Search services..." 
                           value="<?php echo htmlspecialchars($searchQuery); ?>"
                           class="search-input">
                    <button type="submit" class="search-button">Search</button>
                </div>
                
                <div class="filter-group">
                    <label for="category">Category:</label>
                    <select name="category" id="category" class="filter-select">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat); ?>"
                                    <?php echo $categoryFilter === $cat ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label for="sort">Sort by:</label>
                    <select name="sort" id="sort" class="filter-select">
                        <option value="newest" <?php echo $sortBy === 'newest' ? 'selected' : ''; ?>>Newest First</option>
                        <option value="oldest" <?php echo $sortBy === 'oldest' ? 'selected' : ''; ?>>Oldest First</option>
                        <option value="price_low" <?php echo $sortBy === 'price_low' ? 'selected' : ''; ?>>Price: Low to High</option>
                        <option value="price_high" <?php echo $sortBy === 'price_high' ? 'selected' : ''; ?>>Price: High to Low</option>
                    </select>
                </div>
                
                <button type="submit" class="btn btn-primary">Apply Filters</button>
                
                <?php if (!empty($searchQuery) || !empty($categoryFilter)): ?>
                    <a href="browse-services.php" class="btn btn-secondary">Clear Filters</a>
                <?php endif; ?>
            </form>
        </div>
        
        <?php if (!empty($searchQuery) || !empty($categoryFilter)): ?>
            <div class="results-info">
                <?php if (!empty($searchQuery)): ?>
                    <p>Search results for "<?php echo htmlspecialchars($searchQuery); ?>" 
                       (<?php echo $totalServices; ?> result<?php echo $totalServices != 1 ? 's' : ''; ?>)</p>
                <?php endif; ?>
                
                <?php if (!empty($categoryFilter)): ?>
                    <p>Category: <?php echo htmlspecialchars($categoryFilter); ?> 
                       (<?php echo $totalServices; ?> service<?php echo $totalServices != 1 ? 's' : ''; ?>)</p>
                <?php endif; ?>
                
                <a href="browse-services.php" class="clear-filter-link">Show All Services</a>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($featuredServices) && empty($searchQuery) && empty($categoryFilter)): ?>
            <div class="featured-services-section">
                <h2>Featured Services</h2>
                
                <div class="services-grid">
                    <?php foreach ($featuredServices as $service): ?>
                        <div class="service-card service-card-featured">
                            <a href="service-detail.php?id=<?php echo $service['service_id']; ?>" class="service-card-link">
                                
                                <span class="badge-featured">Featured</span>
                                
                                <div class="service-card-image">
                                    <img src="<?php echo htmlspecialchars($service['image_1']); ?>" 
                                         alt="<?php echo htmlspecialchars($service['title']); ?>">
                                </div>
                                
                                <div class="service-card-content">
                                    
                                    <h3 class="service-card-title">
                                        <?php echo htmlspecialchars($service['title']); ?>
                                    </h3>
                                    
                                    <div class="service-card-freelancer">
                                        <img src="<?php echo getUserPhoto($service['profile_photo']); ?>" 
                                             alt="<?php echo htmlspecialchars($service['first_name']); ?>"
                                             class="freelancer-avatar">
                                        <span class="freelancer-name">
                                            <?php echo htmlspecialchars($service['first_name'] . ' ' . $service['last_name']); ?>
                                        </span>
                                    </div>
                                    
                                    <div class="service-card-category">
                                        <?php echo htmlspecialchars($service['category']); ?>
                                    </div>
                                    
                                    <div class="service-card-price">
                                        Starting at <?php echo formatPrice($service['price']); ?>
                                    </div>
                                </div>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
        
        <div class="main-services-section">
            <?php if (empty($searchQuery) && empty($categoryFilter)): ?>
                <h2>All Services</h2>
            <?php endif; ?>
            
            <?php if (empty($services)): ?>
                <div class="no-results">
                    <p>No services found.</p>
                    <?php if (!empty($searchQuery) || !empty($categoryFilter)): ?>
                        <a href="browse-services.php" class="btn btn-primary">Show All Services</a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="services-grid">
                    <?php foreach ($services as $service): ?>
                        <div class="service-card">
                            <a href="service-detail.php?id=<?php echo $service['service_id']; ?>" class="service-card-link">
                                
                                <?php if ($service['featured_status'] === 'Yes'): ?>
                                    <span class="badge-featured">Featured</span>
                                <?php endif; ?>
                                
                                <div class="service-card-image">
                                    <img src="<?php echo htmlspecialchars($service['image_1']); ?>" 
                                         alt="<?php echo htmlspecialchars($service['title']); ?>">
                                </div>
                                
                                <div class="service-card-content">
                                    
                                    <h3 class="service-card-title">
                                        <?php echo htmlspecialchars($service['title']); ?>
                                    </h3>
                                    
                                    <div class="service-card-freelancer">
                                        <img src="<?php echo getUserPhoto($service['profile_photo']); ?>" 
                                             alt="<?php echo htmlspecialchars($service['first_name']); ?>"
                                             class="freelancer-avatar">
                                        <span class="freelancer-name">
                                            <?php echo htmlspecialchars($service['first_name'] . ' ' . $service['last_name']); ?>
                                        </span>
                                    </div>
                                    
                                    <div class="service-card-category">
                                        <?php echo htmlspecialchars($service['category']); ?>
                                    </div>
                                    
                                    <div class="service-card-price">
                                        Starting at <?php echo formatPrice($service['price']); ?>
                                    </div>
                                </div>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <?php if ($totalPages > 1): ?>
                    <div class="pagination">
                        
                        <?php if ($currentPage > 1): ?>
                            <a href="?page=<?php echo $currentPage - 1; ?><?php echo !empty($searchQuery) ? '&search=' . urlencode($searchQuery) : ''; ?><?php echo !empty($categoryFilter) ? '&category=' . urlencode($categoryFilter) : ''; ?>&sort=<?php echo $sortBy; ?>" 
                               class="pagination-btn">
                                Previous
                            </a>
                        <?php else: ?>
                            <span class="pagination-btn pagination-disabled">Previous</span>
                        <?php endif; ?>
                        
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <?php if ($i == $currentPage): ?>
                                <span class="pagination-btn pagination-active"><?php echo $i; ?></span>
                            <?php else: ?>
                                <a href="?page=<?php echo $i; ?><?php echo !empty($searchQuery) ? '&search=' . urlencode($searchQuery) : ''; ?><?php echo !empty($categoryFilter) ? '&category=' . urlencode($categoryFilter) : ''; ?>&sort=<?php echo $sortBy; ?>" 
                                   class="pagination-btn">
                                    <?php echo $i; ?>
                                </a>
                            <?php endif; ?>
                        <?php endfor; ?>
                        
                        <?php if ($currentPage < $totalPages): ?>
                            <a href="?page=<?php echo $currentPage + 1; ?><?php echo !empty($searchQuery) ? '&search=' . urlencode($searchQuery) : ''; ?><?php echo !empty($categoryFilter) ? '&category=' . urlencode($categoryFilter) : ''; ?>&sort=<?php echo $sortBy; ?>" 
                               class="pagination-btn">
                                Next
                            </a>
                        <?php else: ?>
                            <span class="pagination-btn pagination-disabled">Next</span>
                        <?php endif; ?>
                        
                    </div>
                <?php endif; ?>
                
            <?php endif; ?>
        </div>
        
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>