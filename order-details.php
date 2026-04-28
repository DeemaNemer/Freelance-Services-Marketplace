<?php
require_once 'includes/db.php.inc';
require_once 'includes/functions.php';

requireLogin();

$orderId = $_GET['id'] ?? '';
if (!$orderId) { $_SESSION['error'] = "Order not found"; redirect('my-orders.php'); }

$stmt = $pdo->prepare("
    SELECT o.*,
           c.first_name AS client_first_name, c.last_name AS client_last_name, c.profile_photo AS client_photo, c.user_id AS client_user_id,
           f.first_name AS freelancer_first_name, f.last_name AS freelancer_last_name, f.profile_photo AS freelancer_photo, f.user_id AS freelancer_user_id,
           s.category, s.subcategory
    FROM orders o
    JOIN users c ON o.client_id = c.user_id
    JOIN users f ON o.freelancer_id = f.user_id
    LEFT JOIN services s ON o.service_id = s.service_id
    WHERE o.order_id = :oid
");
$stmt->execute([':oid' => $orderId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) { $_SESSION['error'] = "Order not found"; redirect('my-orders.php'); }
$isClient = ($_SESSION['user_id'] === $order['client_id']);
$isFreelancer = ($_SESSION['user_id'] === $order['freelancer_id']);
if (!$isClient && !$isFreelancer) { $_SESSION['error'] = "Access denied"; redirect('my-orders.php'); }

$reqFiles = $pdo->prepare("SELECT * FROM file_attachments WHERE order_id = :oid AND file_type = 'requirement' ORDER BY upload_timestamp ASC");
$reqFiles->execute([':oid' => $orderId]);
$requirementFiles = $reqFiles->fetchAll(PDO::FETCH_ASSOC);

$delFiles = $pdo->prepare("SELECT * FROM file_attachments WHERE order_id = :oid AND file_type = 'deliverable' ORDER BY upload_timestamp DESC");
$delFiles->execute([':oid' => $orderId]);
$deliverableFiles = $delFiles->fetchAll(PDO::FETCH_ASSOC);

$revStmt = $pdo->prepare("SELECT * FROM revision_requests WHERE order_id = :oid ORDER BY request_date DESC");
$revStmt->execute([':oid' => $orderId]);
$revisionHistory = $revStmt->fetchAll(PDO::FETCH_ASSOC);

$totalRequests = count($revisionHistory);
$acceptedRequests = count(array_filter($revisionHistory, fn($r) => $r['request_status'] === 'Accepted'));
$rejectedRequests = count(array_filter($revisionHistory, fn($r) => $r['request_status'] === 'Rejected'));
$pendingRequests  = count(array_filter($revisionHistory, fn($r) => $r['request_status'] === 'New'));
$usedRevisions = $acceptedRequests + $rejectedRequests;
$remainingRevisions = ($order['revisions_included'] == 999) ? 'Unlimited' : max(0, $order['revisions_included'] - $usedRevisions);

$pendingRevision = null;
foreach ($revisionHistory as $rev) {
    if ($rev['request_status'] === 'New') { $pendingRevision = $rev; break; }
}


$page_title = "Order #" . $orderId . " - Freelance Marketplace";
require_once 'includes/header.php';
?>

<div class="order-details-page">
    <div class="container">
        
        <div class="page-header">
            <h1>Order Details</h1>
            <a href="my-orders.php" class="btn btn-secondary">Back to My Orders</a>
        </div>
        
        <?php displaySessionMessages(); ?>
        
        <?php if ($order['status'] === 'Cancelled'): ?>
            <div class="message-error">
                <p><strong>This order has been cancelled.</strong></p>
                <?php if (!empty($order['cancellation_reason'])): ?>
                    <p>Reason: <?php echo htmlspecialchars($order['cancellation_reason']); ?></p>
                <?php endif; ?>
            </div>
        <?php elseif ($order['status'] === 'Delivered' && $isClient): ?>
            <div class="message-info">
                <p>The freelancer has delivered the work. Please review and mark as completed or request a revision.</p>
            </div>
        <?php elseif ($order['status'] === 'Revision Requested' && $isFreelancer): ?>
            <div class="message-warning">
                <p>The client has requested a revision. Please review and respond.</p>
            </div>
        <?php endif; ?>
        
        <div class="card">
            <div class="card-header">
                <h2>Order Information</h2>
            </div>
            <div class="card-body">
                <div class="order-info-grid">
                    <div class="info-item">
                        <label>Order ID:</label>
                        <span class="text-bold"><?php echo htmlspecialchars($order['order_id']); ?></span>
                    </div>
                    
                    <div class="info-item">
                        <label>Order Date:</label>
                        <span><?php echo formatDate($order['order_date']); ?></span>
                    </div>
                    
                    <div class="info-item">
                        <label>Status:</label>
                        <span class="badge <?php echo getStatusBadgeClass($order['status']); ?>">
                            <?php echo htmlspecialchars($order['status']); ?>
                        </span>
                    </div>
                    
                    <div class="info-item">
                        <label>Expected Delivery:</label>
                        <span><?php echo formatDate($order['expected_delivery']); ?></span>
                    </div>
                    
                    <?php if ($order['completion_date']): ?>
                    <div class="info-item">
                        <label>Completion Date:</label>
                        <span><?php echo formatDate($order['completion_date']); ?></span>
                    </div>
                    <?php endif; ?>
                    
                    <div class="info-item">
                        <label>Payment Method:</label>
                        <span><?php echo htmlspecialchars($order['payment_method']); ?></span>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h2>Service Details</h2>
            </div>
            <div class="card-body">
                <h3 class="service-title"><?php echo htmlspecialchars($order['service_title']); ?></h3>
                <p class="text-muted">
                    <?php echo htmlspecialchars($order['category']); ?> &gt; <?php echo htmlspecialchars($order['subcategory']); ?>
                </p>
                
                <div class="order-info-grid">
                    <div class="info-item">
                        <label>Price:</label>
                        <span class="text-bold"><?php echo formatPrice($order['price']); ?></span>
                    </div>
                    
                    <div class="info-item">
                        <label>Service Fee (5%):</label>
                        <span><?php echo formatPrice(calculateServiceFee($order['price'])); ?></span>
                    </div>
                    
                    <div class="info-item">
                        <label>Total:</label>
                        <span class="text-bold text-success"><?php echo formatPrice(calculateTotalWithFee($order['price'])); ?></span>
                    </div>
                    
                    <div class="info-item">
                        <label>Delivery Time:</label>
                        <span><?php echo $order['delivery_time']; ?> days</span>
                    </div>
                    
                    <div class="info-item">
                        <label>Revisions Included:</label>
                        <span><?php echo $order['revisions_included'] == 999 ? 'Unlimited' : $order['revisions_included']; ?></span>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h2><?php echo $isClient ? 'Freelancer' : 'Client'; ?> Information</h2>
            </div>
            <div class="card-body">
                <div class="user-info-display">
                    <?php if ($isClient): ?>
                        <img src="<?php echo getUserPhoto($order['freelancer_photo']); ?>" 
                             alt="<?php echo htmlspecialchars($order['freelancer_first_name']); ?>"
                             class="user-avatar-large">
                        <div>
                            <h3><?php echo htmlspecialchars($order['freelancer_first_name'] . ' ' . $order['freelancer_last_name']); ?></h3>
                            <a href="profile.php?id=<?php echo $order['freelancer_user_id']; ?>" class="btn btn-sm btn-primary">View Profile</a>
                        </div>
                    <?php else: ?>
                        <img src="<?php echo getUserPhoto($order['client_photo']); ?>" 
                             alt="<?php echo htmlspecialchars($order['client_first_name']); ?>"
                             class="user-avatar-large">
                        <div>
                            <h3><?php echo htmlspecialchars($order['client_first_name'] . ' ' . $order['client_last_name']); ?></h3>
                            <a href="profile.php?id=<?php echo $order['client_user_id']; ?>" class="btn btn-sm btn-primary">View Profile</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h2>Service Requirements</h2>
            </div>
            <div class="card-body">
                <div class="requirements-section">
                    <h4>Requirements:</h4>
                    <p><?php echo nl2br(htmlspecialchars($order['requirements'])); ?></p>
                </div>
                
                <?php if (!empty($order['special_instructions'])): ?>
                <div class="requirements-section">
                    <h4>Special Instructions:</h4>
                    <p><?php echo nl2br(htmlspecialchars($order['special_instructions'])); ?></p>
                </div>
                <?php endif; ?>
                
                <?php if (!empty($order['preferred_deadline'])): ?>
                <div class="requirements-section">
                    <h4>Preferred Deadline:</h4>
                    <p><?php echo formatDate($order['preferred_deadline']); ?></p>
                </div>
                <?php endif; ?>
                
                <?php if (!empty($requirementFiles)): ?>
                <div class="requirements-section">
                    <h4>Attached Files:</h4>
                    <?php foreach ($requirementFiles as $file): ?>
                        <div class="file-item">
                            <div class="file-icon file-icon-<?php echo strtolower(pathinfo($file['original_filename'], PATHINFO_EXTENSION)); ?>">
                                <?php 
                                $ext = strtolower(pathinfo($file['original_filename'], PATHINFO_EXTENSION));
                                if (in_array($ext, ['pdf'])) echo 'PDF';
                                elseif (in_array($ext, ['doc', 'docx'])) echo 'DOC';
                                elseif (in_array($ext, ['jpg', 'jpeg', 'png', 'gif'])) echo 'IMG';
                                elseif (in_array($ext, ['zip', 'rar'])) echo 'ZIP';
                                else echo 'FILE';
                                ?>
                            </div>
                            <div class="file-info">
                                <a href="<?php echo htmlspecialchars($file['file_path']); ?>" 
                                   download 
                                   class="file-name">
                                    <?php echo htmlspecialchars($file['original_filename']); ?>
                                </a>
                                <div class="file-size"><?php echo formatFileSize($file['file_size']); ?></div>
                                <div class="file-date"><?php echo formatDate($file['upload_timestamp'], 'M d, Y'); ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                    <div class="empty-state">No files uploaded</div>
                <?php endif; ?>
            </div>
        </div>
        
        <?php if (in_array($order['status'], ['Delivered', 'Completed']) && !empty($deliverableFiles)): ?>
        <div class="card">
            <div class="card-header">
                <h2>Delivery</h2>
            </div>
            <div class="card-body">
                <?php if (!empty($order['deliverable_notes'])): ?>
                <div class="delivery-notes">
                    <h4>Delivery Message:</h4>
                    <p><?php echo nl2br(htmlspecialchars($order['deliverable_notes'])); ?></p>
                </div>
                <?php endif; ?>
                
                <div class="delivery-files">
                    <h4>Delivered Files:</h4>
                    <?php foreach ($deliverableFiles as $file): ?>
                        <div class="file-item">
                            <div class="file-icon file-icon-<?php echo strtolower(pathinfo($file['original_filename'], PATHINFO_EXTENSION)); ?>">
                                <?php 
                                $ext = strtolower(pathinfo($file['original_filename'], PATHINFO_EXTENSION));
                                if (in_array($ext, ['pdf'])) echo 'PDF';
                                elseif (in_array($ext, ['doc', 'docx'])) echo 'DOC';
                                elseif (in_array($ext, ['jpg', 'jpeg', 'png', 'gif'])) echo 'IMG';
                                elseif (in_array($ext, ['zip', 'rar'])) echo 'ZIP';
                                else echo 'FILE';
                                ?>
                            </div>
                            <div class="file-info">
                                <a href="<?php echo htmlspecialchars($file['file_path']); ?>" 
                                   download 
                                   class="file-name">
                                    <?php echo htmlspecialchars($file['original_filename']); ?>
                                </a>
                                <div class="file-size"><?php echo formatFileSize($file['file_size']); ?></div>
                                <div class="file-date"><?php echo formatDate($file['upload_timestamp'], 'M d, Y'); ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <?php if (!empty($revisionHistory)): ?>
        <div class="card revision-history-card">
            <div class="card-header">
                <h2>Revision History</h2>
            </div>
            <div class="card-body">
                <div class="revision-summary">
                    <div class="summary-item">
                        <div class="summary-value"><?php echo $totalRequests; ?></div>
                        <div class="summary-label">Total Requests</div>
                    </div>
                    <div class="summary-item summary-success">
                        <div class="summary-value"><?php echo $acceptedRequests; ?></div>
                        <div class="summary-label">Accepted</div>
                    </div>
                    <div class="summary-item summary-error">
                        <div class="summary-value"><?php echo $rejectedRequests; ?></div>
                        <div class="summary-label">Rejected</div>
                    </div>
                    <div class="summary-item summary-warning">
                        <div class="summary-value"><?php echo $pendingRequests; ?></div>
                        <div class="summary-label">New</div>
                    </div>
                    <div class="summary-item">
                        <div class="summary-value"><?php echo $remainingRevisions; ?></div>
                        <div class="summary-label">Remaining</div>
                    </div>
                </div>
                
                <table class="revision-table">
                    <thead>
                        <tr>
                            <th>Request #</th>
                            <th>Date</th>
                            <th>Description</th>
                            <th>Status</th>
                            <th>Response</th>
                            <th>Response Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($revisionHistory as $index => $revision): ?>
                        <tr>
                            <td><?php echo count($revisionHistory) - $index; ?></td>
                            <td><?php echo formatDate($revision['request_date']); ?></td>
                            <td><?php echo htmlspecialchars(substr($revision['revision_notes'], 0, 50)) . (strlen($revision['revision_notes']) > 50 ? '...' : ''); ?></td>
                            <td>
                                <span class="badge <?php echo getStatusBadgeClass($revision['request_status']); ?>">
                                    <?php echo htmlspecialchars($revision['request_status']); ?>
                                </span>
                            </td>
                            <td><?php echo $revision['freelancer_response'] ? htmlspecialchars(substr($revision['freelancer_response'], 0, 50)) : '-'; ?></td>
                            <td><?php echo $revision['response_date'] ? formatDate($revision['response_date']) : '-'; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
        
        <div class="card">
            <div class="card-header">
                <h2>Actions</h2>
            </div>
            <div class="card-body">
                <div class="order-actions">
                    
                    <?php if ($order['status'] === 'Pending' && $isClient): ?>
                        <a href="cancel-order.php?id=<?php echo $order['order_id']; ?>" 
                           class="btn btn-danger">Cancel Order</a>
                    
                    <?php elseif ($order['status'] === 'Pending' && $isFreelancer): ?>
                        <form method="POST" action="start-order.php" class="inline-form">
    <input type="hidden" name="order_id" value="<?php echo $order['order_id']; ?>">
    <button type="submit" class="btn btn-primary">Start Working</button>
</form>
                        
                    
                    <?php elseif ($order['status'] === 'In Progress' && $isFreelancer): ?>
                        <a href="upload-delivery.php?id=<?php echo $order['order_id']; ?>" 
                           class="btn btn-success">Upload Delivery</a>
                    
                    <?php elseif ($order['status'] === 'Delivered' && $isClient): ?>
                        <a href="complete-order.php?id=<?php echo $order['order_id']; ?>" 
                           class="btn btn-success">Mark as Completed</a>
                        
                        <?php if ($remainingRevisions === 'Unlimited' || $remainingRevisions > 0): ?>
                            <a href="request-revision.php?id=<?php echo $order['order_id']; ?>" 
                               class="btn btn-warning">Request Revision</a>
                        <?php else: ?>
                            <button class="btn btn-secondary" disabled>No Revisions Remaining</button>
                        <?php endif; ?>
                    
                    <?php elseif ($order['status'] === 'Revision Requested' && $isFreelancer && $pendingRevision): ?>
                        <a href="accept-revision.php?id=<?php echo $order['order_id']; ?>&revision_id=<?php echo $pendingRevision['revision_id']; ?>" 
                           class="btn btn-success">Accept & Upload Revision</a>
                        <a href="reject-revision.php?id=<?php echo $order['order_id']; ?>&revision_id=<?php echo $pendingRevision['revision_id']; ?>" 
                           class="btn btn-danger">Reject Revision</a>
                    
                    <?php endif; ?>
                    
                </div>
            </div>
        </div>
        
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>