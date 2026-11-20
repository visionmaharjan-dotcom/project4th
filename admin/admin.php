<?php
require_once __DIR__ . '/admin_auth.php';

// Handle quick product verification directly from the dashboard
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_action'], $_POST['product_id'])) {
    if (!admin_verify_csrf()) {
        admin_set_flash('error', 'Invalid security token. Please try again.');
    } elseif (!$hasProductStatusCol) {
        admin_set_flash('error', 'Run admin/admin_migration.sql first to enable product verification.');
    } else {
        $productId = (int) $_POST['product_id'];
        $status = $_POST['verify_action'] === 'approve' ? 'Approved' : 'Rejected';
        $stmt = $conn->prepare('UPDATE product SET status = ? WHERE id = ?');
        $stmt->bind_param('si', $status, $productId);
        if ($stmt->execute()) {
            admin_set_flash('success', "Product #$productId marked as $status.");
        } else {
            admin_set_flash('error', 'Could not update product status.');
        }
        $stmt->close();
    }
    header('Location: admin.php');
    exit();
}

// Gather platform KPI metrics
$userStats = ['total' => 0, 'admin' => 0, 'seller' => 0, 'customer' => 0];
$res = $conn->query('SELECT LOWER(role) AS role_key, COUNT(*) AS cnt FROM users GROUP BY LOWER(role)');
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $key = $row['role_key'];
        $count = (int) $row['cnt'];
        $userStats['total'] += $count;
        if (isset($userStats[$key])) {
            $userStats[$key] = $count;
        }
    }
}

$productTotal = 0;
$pendingProductsCount = 0;
$approvedProductsCount = 0;
$res = $conn->query('SELECT COUNT(*) AS cnt FROM product');
if ($res) {
    $productTotal = (int) ($res->fetch_assoc()['cnt'] ?? 0);
}
if ($hasProductStatusCol) {
    $res = $conn->query("SELECT status, COUNT(*) AS cnt FROM product GROUP BY status");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            if ($row['status'] === 'Pending') {
                $pendingProductsCount = (int) $row['cnt'];
            } elseif ($row['status'] === 'Approved') {
                $approvedProductsCount = (int) $row['cnt'];
            }
        }
    }
} else {
    $approvedProductsCount = $productTotal;
}

$categoryTotal = 0;
if ($hasCategoriesTable) {
    $res = $conn->query('SELECT COUNT(*) AS cnt FROM categories');
    if ($res) {
        $categoryTotal = (int) ($res->fetch_assoc()['cnt'] ?? 0);
    }
}

$orderStats = ['total' => 0, 'Pending' => 0, 'Approved' => 0, 'Shipped' => 0, 'Completed' => 0, 'Rejected' => 0];
$totalRevenue = 0.0;
$completedRevenue = 0.0;
$res = $conn->query('SELECT status, COUNT(*) AS cnt, COALESCE(SUM(total_price), 0) AS sum_total FROM orders GROUP BY status');
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $st = $row['status'];
        $cnt = (int) $row['cnt'];
        $sum = (float) $row['sum_total'];
        $orderStats['total'] += $cnt;
        if ($st !== 'Rejected') {
            $totalRevenue += $sum;
        }
        if ($st === 'Completed') {
            $completedRevenue += $sum;
        }
        if (isset($orderStats[$st])) {
            $orderStats[$st] = $cnt;
        }
    }
}

// Pending products queue
$pendingProducts = [];
if ($hasProductStatusCol) {
    $catSelect = ($hasCategoriesTable && $hasProductCategoryCol) ? 'C.name AS category_name' : "NULL AS category_name";
    $catJoin = ($hasCategoriesTable && $hasProductCategoryCol) ? 'LEFT JOIN categories C ON P.category_id = C.category_id' : '';
    $sqlPending = "
        SELECT P.id, P.name, P.price, P.image, P.status, U.username AS seller_name, $catSelect
        FROM product P
        LEFT JOIN users U ON P.seller_id = U.userid
        $catJoin
        WHERE P.status = 'Pending'
        ORDER BY P.id DESC
        LIMIT 5
    ";
    $res = $conn->query($sqlPending);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $pendingProducts[] = $row;
        }
    }
}

// Recent orders
$recentOrders = [];
$res = $conn->query("
    SELECT O.order_id, O.total_price, O.order_date, O.status, U.username
    FROM orders O
    JOIN users U ON O.user_id = U.userid
    ORDER BY O.order_date DESC
    LIMIT 6
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $recentOrders[] = $row;
    }
}

// Recent users
$recentUsers = [];
$res = $conn->query('SELECT userid, firstname, lastname, username, email, role FROM users ORDER BY userid DESC LIMIT 6');
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $recentUsers[] = $row;
    }
}

$pageTitle = 'Dashboard';
$activePage = 'dashboard';
include __DIR__ . '/admin_header.php';
?>

<div class="page-header">
    <div>
        <h1><i class="fas fa-tachometer-alt"></i> Platform Overview</h1>
        <p>Welcome back, <?php echo admin_h($admin_username); ?>. Manage products, categories, orders, and users from one place.</p>
    </div>
    <div class="quick-actions">
        <a href="admin_products.php?status=Pending" class="btn btn-primary btn-sm"><i class="fas fa-check-double"></i> Verify Products</a>
        <a href="admin_categories.php" class="btn btn-outline btn-sm"><i class="fas fa-plus"></i> Add Category</a>
        <a href="admin_users.php" class="btn btn-outline btn-sm"><i class="fas fa-user-cog"></i> Manage Users</a>
    </div>
</div>

<!-- KPI Cards -->
<section class="stats-grid">
    <div class="stat-card accent">
        <div class="stat-info">
            <div class="stat-label">Platform Revenue</div>
            <div class="stat-value">NRs <?php echo number_format($totalRevenue, 2); ?></div>
            <div class="stat-sub">Completed: NRs <?php echo number_format($completedRevenue, 2); ?></div>
        </div>
        <div class="stat-icon"><i class="fas fa-coins"></i></div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Orders</div>
            <div class="stat-value"><?php echo $orderStats['total']; ?></div>
            <div class="stat-sub"><?php echo $orderStats['Pending']; ?> pending review</div>
        </div>
        <div class="stat-icon info"><i class="fas fa-shopping-bag"></i></div>
    </div>

    <div class="stat-card <?php echo $pendingProductsCount > 0 ? 'highlight' : ''; ?>">
        <div class="stat-info">
            <div class="stat-label">Pending Verification</div>
            <div class="stat-value"><?php echo $pendingProductsCount; ?></div>
            <div class="stat-sub"><?php echo $approvedProductsCount; ?> of <?php echo $productTotal; ?> approved</div>
        </div>
        <div class="stat-icon warn"><i class="fas fa-clipboard-check"></i></div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Users</div>
            <div class="stat-value"><?php echo $userStats['total']; ?></div>
            <div class="stat-sub"><?php echo $userStats['customer']; ?> customers &middot; <?php echo $userStats['seller']; ?> sellers</div>
        </div>
        <div class="stat-icon"><i class="fas fa-users"></i></div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Categories</div>
            <div class="stat-value"><?php echo $categoryTotal; ?></div>
            <div class="stat-sub"><?php echo $hasCategoriesTable ? 'Active catalog groups' : 'Migration required'; ?></div>
        </div>
        <div class="stat-icon info"><i class="fas fa-tags"></i></div>
    </div>
</section>

<div class="dashboard-grid">
    <!-- Order Status Breakdown -->
    <section class="panel">
        <div class="panel-header">
            <h2><i class="fas fa-chart-bar"></i> Order Status Breakdown</h2>
            <a href="admin_orders.php" class="btn btn-outline btn-sm">View All Orders</a>
        </div>
        <div class="panel-body">
            <?php
            $statuses = ['Pending', 'Approved', 'Shipped', 'Completed', 'Rejected'];
            $denom = max(1, $orderStats['total']);
            ?>
            <div class="breakdown-list">
                <?php foreach ($statuses as $st):
                    $cnt = $orderStats[$st];
                    $pct = round(($cnt / $denom) * 100);
                ?>
                    <div class="breakdown-item">
                        <div class="breakdown-meta">
                            <span><?php echo admin_h($st); ?></span>
                            <span><?php echo $cnt; ?> (<?php echo $pct; ?>%)</span>
                        </div>
                        <div class="progress-track">
                            <div class="progress-fill <?php echo strtolower($st); ?>" style="width: <?php echo $pct; ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Pending Product Verification Queue -->
    <section class="panel">
        <div class="panel-header">
            <h2><i class="fas fa-check-circle"></i> Product Verification Queue</h2>
            <a href="admin_products.php" class="btn btn-outline btn-sm">Manage Products</a>
        </div>
        <div class="panel-body">
            <?php if (!$hasProductStatusCol): ?>
                <div class="empty-state">
                    <i class="fas fa-database"></i>
                    Run <code>admin/admin_migration.sql</code> to enable product verification.
                </div>
            <?php elseif (empty($pendingProducts)): ?>
                <div class="empty-state">
                    <i class="fas fa-check-double"></i>
                    All products have been reviewed. No pending items right now.
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Seller</th>
                                <th>Price</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingProducts as $prod): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo admin_h($prod['name']); ?></strong>
                                        <?php if (!empty($prod['category_name'])): ?>
                                            <div class="text-muted"><?php echo admin_h($prod['category_name']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo admin_h($prod['seller_name'] ?? 'Admin / Store'); ?></td>
                                    <td>NRs <?php echo number_format((float) $prod['price'], 2); ?></td>
                                    <td>
                                        <div class="action-stack">
                                            <form method="POST" class="inline-form">
                                                <input type="hidden" name="csrf_token" value="<?php echo admin_h(admin_csrf_token()); ?>">
                                                <input type="hidden" name="product_id" value="<?php echo (int) $prod['id']; ?>">
                                                <button type="submit" name="verify_action" value="approve" class="btn btn-success btn-sm">Approve</button>
                                            </form>
                                            <form method="POST" class="inline-form">
                                                <input type="hidden" name="csrf_token" value="<?php echo admin_h(admin_csrf_token()); ?>">
                                                <input type="hidden" name="product_id" value="<?php echo (int) $prod['id']; ?>">
                                                <button type="submit" name="verify_action" value="reject" class="btn btn-danger btn-sm">Reject</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<div class="dashboard-grid">
    <!-- Recent Orders -->
    <section class="panel">
        <div class="panel-header">
            <h2><i class="fas fa-receipt"></i> Recent Orders</h2>
            <a href="admin_orders.php" class="btn btn-outline btn-sm">Monitor All</a>
        </div>
        <div class="table-wrap">
            <?php if (empty($recentOrders)): ?>
                <div class="empty-state">No orders placed yet.</div>
            <?php else: ?>
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Customer</th>
                            <th>Total</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentOrders as $ord): ?>
                            <tr>
                                <td>
                                    <strong>#<?php echo (int) $ord['order_id']; ?></strong>
                                    <div class="text-muted"><?php echo admin_h($ord['order_date']); ?></div>
                                </td>
                                <td><?php echo admin_h($ord['username']); ?></td>
                                <td>NRs <?php echo number_format((float) $ord['total_price'], 2); ?></td>
                                <td>
                                    <span class="badge badge-<?php echo strtolower(admin_h($ord['status'])); ?>">
                                        <?php echo admin_h($ord['status']); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </section>

    <!-- Recent Users -->
    <section class="panel">
        <div class="panel-header">
            <h2><i class="fas fa-user-plus"></i> Recent Users</h2>
            <a href="admin_users.php" class="btn btn-outline btn-sm">Manage All</a>
        </div>
        <div class="table-wrap">
            <?php if (empty($recentUsers)): ?>
                <div class="empty-state">No users found.</div>
            <?php else: ?>
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Email</th>
                            <th>Role</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentUsers as $usr): ?>
                            <tr>
                                <td>
                                    <strong><?php echo admin_h(trim($usr['firstname'] . ' ' . $usr['lastname'])); ?></strong>
                                    <div class="text-muted">@<?php echo admin_h($usr['username']); ?></div>
                                </td>
                                <td><?php echo admin_h($usr['email']); ?></td>
                                <td>
                                    <span class="badge badge-<?php echo strtolower(admin_h($usr['role'])); ?>">
                                        <?php echo admin_h($usr['role']); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php include __DIR__ . '/admin_footer.php'; ?>
