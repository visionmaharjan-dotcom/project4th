<?php
require_once __DIR__ . '/admin_auth.php';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf()) {
        admin_set_flash('error', 'Invalid security token. Please try again.');
        header('Location: admin_products.php');
        exit();
    }

    if (isset($_POST['update_status'], $_POST['product_id'], $_POST['status'])) {
        if (!$hasProductStatusCol) {
            admin_set_flash('error', 'Run admin/admin_migration.sql first to enable product verification.');
        } else {
            $productId = (int) $_POST['product_id'];
            $status = $_POST['status'];
            $allowedStatuses = ['Pending', 'Approved', 'Rejected'];
            if (!in_array($status, $allowedStatuses, true)) {
                admin_set_flash('error', 'Invalid verification status.');
            } else {
                $stmt = $conn->prepare('UPDATE product SET status = ? WHERE id = ?');
                $stmt->bind_param('si', $status, $productId);
                if ($stmt->execute()) {
                    admin_set_flash('success', "Product #$productId status updated to $status.");
                } else {
                    admin_set_flash('error', 'Failed to update product status.');
                }
                $stmt->close();
            }
        }
        header('Location: admin_products.php');
        exit();
    }

    if (isset($_POST['update_category'], $_POST['product_id'])) {
        if (!$hasCategoriesTable || !$hasProductCategoryCol) {
            admin_set_flash('error', 'Run admin/admin_migration.sql first to enable product categories.');
        } else {
            $productId = (int) $_POST['product_id'];
            $rawCat = $_POST['category_id'] ?? '';
            if ($rawCat === '') {
                $stmt = $conn->prepare('UPDATE product SET category_id = NULL WHERE id = ?');
                $stmt->bind_param('i', $productId);
            } else {
                $categoryId = (int) $rawCat;
                $stmt = $conn->prepare('UPDATE product SET category_id = ? WHERE id = ?');
                $stmt->bind_param('ii', $categoryId, $productId);
            }
            if ($stmt->execute()) {
                admin_set_flash('success', "Product #$productId category updated.");
            } else {
                admin_set_flash('error', 'Failed to update product category.');
            }
            $stmt->close();
        }
        header('Location: admin_products.php');
        exit();
    }

    if (isset($_POST['delete_product'], $_POST['product_id'])) {
        $productId = (int) $_POST['product_id'];
        $stmt = $conn->prepare('DELETE FROM product WHERE id = ?');
        $stmt->bind_param('i', $productId);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            admin_set_flash('success', "Product #$productId deleted.");
        } else {
            admin_set_flash('error', 'Could not delete product.');
        }
        $stmt->close();
        header('Location: admin_products.php');
        exit();
    }
}

// Fetch categories for dropdown & filter
$categories = [];
if ($hasCategoriesTable) {
    $res = $conn->query('SELECT category_id, name FROM categories ORDER BY name ASC');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $categories[] = $row;
        }
    }
}

// Filters
$filterStatus = $_GET['status'] ?? '';
$filterCategory = $_GET['category'] ?? '';
$search = trim($_GET['search'] ?? '');

// Counts
$counts = ['all' => 0, 'Pending' => 0, 'Approved' => 0, 'Rejected' => 0];
if ($hasProductStatusCol) {
    $res = $conn->query('SELECT status, COUNT(*) AS cnt FROM product GROUP BY status');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $c = (int) $row['cnt'];
            $counts['all'] += $c;
            if (isset($counts[$row['status']])) {
                $counts[$row['status']] = $c;
            }
        }
    }
} else {
    $res = $conn->query('SELECT COUNT(*) AS cnt FROM product');
    if ($res) {
        $counts['all'] = (int) ($res->fetch_assoc()['cnt'] ?? 0);
        $counts['Approved'] = $counts['all'];
    }
}

// Build filtered query safely
$statusSelect = $hasProductStatusCol ? 'P.status' : "'Approved' AS status";
$catSelect = ($hasCategoriesTable && $hasProductCategoryCol) ? 'P.category_id, C.name AS category_name' : 'NULL AS category_id, NULL AS category_name';
$catJoin = ($hasCategoriesTable && $hasProductCategoryCol) ? 'LEFT JOIN categories C ON P.category_id = C.category_id' : '';

$sql = "
    SELECT P.id, P.name, P.price, P.image, P.description, P.seller_id,
           U.username AS seller_name, $catSelect, $statusSelect
    FROM product P
    LEFT JOIN users U ON P.seller_id = U.userid
    $catJoin
    WHERE 1=1
";

$types = '';
$params = [];

if ($hasProductStatusCol && in_array($filterStatus, ['Pending', 'Approved', 'Rejected'], true)) {
    $sql .= ' AND P.status = ?';
    $types .= 's';
    $params[] = $filterStatus;
}

if ($hasCategoriesTable && $hasProductCategoryCol && $filterCategory !== '') {
    if ($filterCategory === 'none') {
        $sql .= ' AND P.category_id IS NULL';
    } else {
        $sql .= ' AND P.category_id = ?';
        $types .= 'i';
        $params[] = (int) $filterCategory;
    }
}

if ($search !== '') {
    $sql .= ' AND (P.name LIKE ? OR P.description LIKE ? OR U.username LIKE ?)';
    $like = '%' . $search . '%';
    $types .= 'sss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql .= ' ORDER BY P.id DESC';

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'Verify Products';
$activePage = 'products';
include __DIR__ . '/admin_header.php';
?>

<div class="page-header">
    <div>
        <h1><i class="fas fa-box-open"></i> Product Verification &amp; Management</h1>
        <p>Review seller listings, approve or reject products, assign categories, or remove invalid items.</p>
    </div>
    <a href="admin_categories.php" class="btn btn-outline btn-sm"><i class="fas fa-tags"></i> Manage Categories</a>
</div>

<div class="mini-stats">
    <div class="mini-stat">Total: <strong><?php echo $counts['all']; ?></strong></div>
    <div class="mini-stat">Pending: <strong><?php echo $counts['Pending']; ?></strong></div>
    <div class="mini-stat">Approved: <strong><?php echo $counts['Approved']; ?></strong></div>
    <div class="mini-stat">Rejected: <strong><?php echo $counts['Rejected']; ?></strong></div>
</div>

<!-- Filter Bar -->
<section class="panel">
    <div class="panel-body">
        <form method="GET" class="filter-bar">
            <div class="filter-group grow">
                <label for="search">Search</label>
                <input type="text" id="search" name="search" class="form-control" placeholder="Product name, description, or seller..." value="<?php echo admin_h($search); ?>">
            </div>
            <?php if ($hasProductStatusCol): ?>
                <div class="filter-group">
                    <label for="status">Verification Status</label>
                    <select id="status" name="status" class="form-control">
                        <option value="">All Statuses</option>
                        <option value="Pending" <?php echo $filterStatus === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                        <option value="Approved" <?php echo $filterStatus === 'Approved' ? 'selected' : ''; ?>>Approved</option>
                        <option value="Rejected" <?php echo $filterStatus === 'Rejected' ? 'selected' : ''; ?>>Rejected</option>
                    </select>
                </div>
            <?php endif; ?>
            <?php if ($hasCategoriesTable && $hasProductCategoryCol): ?>
                <div class="filter-group">
                    <label for="category">Category</label>
                    <select id="category" name="category" class="form-control">
                        <option value="">All Categories</option>
                        <option value="none" <?php echo $filterCategory === 'none' ? 'selected' : ''; ?>>Uncategorized</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo (int) $cat['category_id']; ?>" <?php echo $filterCategory === (string) $cat['category_id'] ? 'selected' : ''; ?>>
                                <?php echo admin_h($cat['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> Filter</button>
            <a href="admin_products.php" class="btn btn-secondary">Reset</a>
        </form>
    </div>
</section>

<!-- Products Table -->
<section class="panel">
    <div class="panel-header">
        <h2><i class="fas fa-list"></i> Products (<?php echo count($products); ?>)</h2>
    </div>
    <div class="table-wrap">
        <?php if (empty($products)): ?>
            <div class="empty-state">
                <i class="fas fa-box"></i>
                No products match your filters.
            </div>
        <?php else: ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Image</th>
                        <th>Product</th>
                        <th>Seller</th>
                        <th>Price</th>
                        <th>Category</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $prod): ?>
                        <tr>
                            <td>
                                <img src="<?php echo admin_h($prod['image']); ?>" alt="<?php echo admin_h($prod['name']); ?>" class="product-thumb">
                            </td>
                            <td style="max-width: 260px;">
                                <strong><?php echo admin_h($prod['name']); ?></strong>
                                <div class="text-muted">
                                    <?php
                                    $desc = (string) $prod['description'];
                                    echo admin_h(strlen($desc) > 85 ? substr($desc, 0, 85) . '...' : $desc);
                                    ?>
                                </div>
                            </td>
                            <td><?php echo admin_h($prod['seller_name'] ?? 'Admin / Store'); ?></td>
                            <td style="white-space: nowrap;">NRs <?php echo number_format((float) $prod['price'], 2); ?></td>
                            <td>
                                <?php if ($hasCategoriesTable && $hasProductCategoryCol): ?>
                                    <form method="POST" class="inline-form">
                                        <input type="hidden" name="csrf_token" value="<?php echo admin_h(admin_csrf_token()); ?>">
                                        <input type="hidden" name="product_id" value="<?php echo (int) $prod['id']; ?>">
                                        <select name="category_id" class="form-control form-control-sm">
                                            <option value="">Uncategorized</option>
                                            <?php foreach ($categories as $cat): ?>
                                                <option value="<?php echo (int) $cat['category_id']; ?>" <?php echo (int) ($prod['category_id'] ?? 0) === (int) $cat['category_id'] ? 'selected' : ''; ?>>
                                                    <?php echo admin_h($cat['name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" name="update_category" class="btn btn-outline btn-sm">Save</button>
                                    </form>
                                <?php else: ?>
                                    <span class="badge badge-none">N/A</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-<?php echo strtolower(admin_h($prod['status'])); ?>">
                                    <?php echo admin_h($prod['status']); ?>
                                </span>
                            </td>
                            <td>
                                <div class="action-stack">
                                    <?php if ($hasProductStatusCol): ?>
                                        <?php if ($prod['status'] !== 'Approved'): ?>
                                            <form method="POST" class="inline-form">
                                                <input type="hidden" name="csrf_token" value="<?php echo admin_h(admin_csrf_token()); ?>">
                                                <input type="hidden" name="product_id" value="<?php echo (int) $prod['id']; ?>">
                                                <input type="hidden" name="status" value="Approved">
                                                <button type="submit" name="update_status" class="btn btn-success btn-sm" title="Approve">Approve</button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($prod['status'] !== 'Rejected'): ?>
                                            <form method="POST" class="inline-form">
                                                <input type="hidden" name="csrf_token" value="<?php echo admin_h(admin_csrf_token()); ?>">
                                                <input type="hidden" name="product_id" value="<?php echo (int) $prod['id']; ?>">
                                                <input type="hidden" name="status" value="Rejected">
                                                <button type="submit" name="update_status" class="btn btn-warning btn-sm" title="Reject">Reject</button>
                                            </form>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <form method="POST" class="inline-form" onsubmit="return confirm('Delete this product permanently?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo admin_h(admin_csrf_token()); ?>">
                                        <input type="hidden" name="product_id" value="<?php echo (int) $prod['id']; ?>">
                                        <button type="submit" name="delete_product" class="btn btn-danger btn-sm" title="Delete"><i class="fas fa-trash-alt"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</section>

<?php include __DIR__ . '/admin_footer.php'; ?>
