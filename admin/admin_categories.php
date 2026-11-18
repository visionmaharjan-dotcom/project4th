<?php
require_once __DIR__ . '/admin_auth.php';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf()) {
        admin_set_flash('error', 'Invalid security token. Please try again.');
        header('Location: admin_categories.php');
        exit();
    }

    if (!$hasCategoriesTable) {
        admin_set_flash('error', 'Please run admin/admin_migration.sql first to create the categories table.');
        header('Location: admin_categories.php');
        exit();
    }

    if (isset($_POST['save_category'])) {
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if ($name === '') {
            admin_set_flash('error', 'Category name is required.');
        } elseif ($categoryId > 0) {
            try {
                $stmt = $conn->prepare('UPDATE categories SET name = ?, description = ? WHERE category_id = ?');
                $stmt->bind_param('ssi', $name, $description, $categoryId);
                $stmt->execute();
                $stmt->close();
                admin_set_flash('success', "Category '$name' updated.");
            } catch (mysqli_sql_exception $e) {
                admin_set_flash('error', $e->getCode() === 1062 ? 'A category with that name already exists.' : 'Failed to update category.');
            }
        } else {
            try {
                $stmt = $conn->prepare('INSERT INTO categories (name, description) VALUES (?, ?)');
                $stmt->bind_param('ss', $name, $description);
                $stmt->execute();
                $stmt->close();
                admin_set_flash('success', "Category '$name' created.");
            } catch (mysqli_sql_exception $e) {
                admin_set_flash('error', $e->getCode() === 1062 ? 'A category with that name already exists.' : 'Failed to create category.');
            }
        }
        header('Location: admin_categories.php');
        exit();
    }

    if (isset($_POST['delete_category'], $_POST['category_id'])) {
        $categoryId = (int) $_POST['category_id'];
        $stmt = $conn->prepare('DELETE FROM categories WHERE category_id = ?');
        $stmt->bind_param('i', $categoryId);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            admin_set_flash('success', 'Category deleted. Any assigned products are now uncategorized.');
        } else {
            admin_set_flash('error', 'Could not delete category.');
        }
        $stmt->close();
        header('Location: admin_categories.php');
        exit();
    }
}

$categories = [];
$editCategory = null;

if ($hasCategoriesTable) {
    if ($hasProductCategoryCol) {
        $sql = '
            SELECT C.category_id, C.name, C.description, C.created_at, COUNT(P.id) AS product_count
            FROM categories C
            LEFT JOIN product P ON P.category_id = C.category_id
            GROUP BY C.category_id
            ORDER BY C.name ASC
        ';
    } else {
        $sql = 'SELECT category_id, name, description, created_at, 0 AS product_count FROM categories ORDER BY name ASC';
    }
    $res = $conn->query($sql);
    if ($res) {
        $categories = $res->fetch_all(MYSQLI_ASSOC);
    }

    if (isset($_GET['edit_id'])) {
        $editId = (int) $_GET['edit_id'];
        foreach ($categories as $cat) {
            if ((int) $cat['category_id'] === $editId) {
                $editCategory = $cat;
                break;
            }
        }
    }
}

$pageTitle = 'Manage Categories';
$activePage = 'categories';
include __DIR__ . '/admin_header.php';
?>

<div class="page-header">
    <div>
        <h1><i class="fas fa-tags"></i> Product Categories</h1>
        <p>Create, edit, and organize product categories across the AgroMart catalog.</p>
    </div>
    <a href="admin_products.php" class="btn btn-outline btn-sm"><i class="fas fa-box-open"></i> Assign to Products</a>
</div>

<div class="two-col-layout">
    <!-- Add / Edit Form -->
    <section class="panel">
        <div class="panel-header">
            <h2>
                <i class="fas <?php echo $editCategory ? 'fa-edit' : 'fa-plus-circle'; ?>"></i>
                <?php echo $editCategory ? 'Edit Category' : 'Add New Category'; ?>
            </h2>
        </div>
        <div class="panel-body">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo admin_h(admin_csrf_token()); ?>">
                <input type="hidden" name="category_id" value="<?php echo (int) ($editCategory['category_id'] ?? 0); ?>">

                <div class="form-group">
                    <label for="name">Category Name *</label>
                    <input type="text" id="name" name="name" class="form-control" maxlength="100" required
                           placeholder="e.g. Smart Irrigation"
                           value="<?php echo admin_h($editCategory['name'] ?? ''); ?>">
                </div>

                <div class="form-group">
                    <label for="description">Description</label>
                    <textarea id="description" name="description" class="form-control" maxlength="255"
                              placeholder="Short description of products in this category..."><?php echo admin_h($editCategory['description'] ?? ''); ?></textarea>
                </div>

                <div class="action-stack">
                    <button type="submit" name="save_category" class="btn btn-primary" <?php echo !$hasCategoriesTable ? 'disabled' : ''; ?>>
                        <i class="fas fa-save"></i> <?php echo $editCategory ? 'Update Category' : 'Create Category'; ?>
                    </button>
                    <?php if ($editCategory): ?>
                        <a href="admin_categories.php" class="btn btn-secondary">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </section>

    <!-- Category List -->
    <section class="panel">
        <div class="panel-header">
            <h2><i class="fas fa-layer-group"></i> All Categories (<?php echo count($categories); ?>)</h2>
        </div>
        <div class="table-wrap">
            <?php if (!$hasCategoriesTable): ?>
                <div class="empty-state">
                    <i class="fas fa-database"></i>
                    Run <code>admin/admin_migration.sql</code> to create the categories table.
                </div>
            <?php elseif (empty($categories)): ?>
                <div class="empty-state">
                    <i class="fas fa-tags"></i>
                    No categories yet. Add your first category using the form.
                </div>
            <?php else: ?>
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Category</th>
                            <th>Products</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $cat): ?>
                            <tr>
                                <td>
                                    <strong><?php echo admin_h($cat['name']); ?></strong>
                                    <?php if (!empty($cat['description'])): ?>
                                        <div class="text-muted"><?php echo admin_h($cat['description']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($hasProductCategoryCol): ?>
                                        <a href="admin_products.php?category=<?php echo (int) $cat['category_id']; ?>" class="badge badge-approved">
                                            <?php echo (int) $cat['product_count']; ?> item<?php echo (int) $cat['product_count'] === 1 ? '' : 's'; ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="badge badge-none">0</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-muted"><?php echo admin_h(substr((string) $cat['created_at'], 0, 10)); ?></td>
                                <td>
                                    <div class="action-stack">
                                        <a href="admin_categories.php?edit_id=<?php echo (int) $cat['category_id']; ?>" class="btn btn-outline btn-sm">
                                            <i class="fas fa-edit"></i> Edit
                                        </a>
                                        <form method="POST" class="inline-form" onsubmit="return confirm('Delete this category? Products in it will become uncategorized.');">
                                            <input type="hidden" name="csrf_token" value="<?php echo admin_h(admin_csrf_token()); ?>">
                                            <input type="hidden" name="category_id" value="<?php echo (int) $cat['category_id']; ?>">
                                            <button type="submit" name="delete_category" class="btn btn-danger btn-sm">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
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
</div>

<?php include __DIR__ . '/admin_footer.php'; ?>
