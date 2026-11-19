<?php
$pageTitle = $pageTitle ?? 'Admin Panel';
$activePage = $activePage ?? 'dashboard';
$flash = admin_get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo admin_h($pageTitle); ?> - AgroMart Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.2/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">
</head>
<body>

<header class="admin-header">
    <a href="admin.php" class="admin-logo">
        <i class="fas fa-seedling"></i> AgroMart <span>Admin</span>
    </a>

    <button type="button" class="admin-menu-toggle" id="adminMenuToggle" aria-label="Toggle navigation">
        <i class="fas fa-bars"></i>
    </button>

    <nav class="admin-nav" id="adminNav">
        <ul>
            <li><a href="admin.php" class="<?php echo $activePage === 'dashboard' ? 'active' : ''; ?>"><i class="fas fa-chart-line"></i> Dashboard</a></li>
            <li><a href="admin_products.php" class="<?php echo $activePage === 'products' ? 'active' : ''; ?>"><i class="fas fa-box-open"></i> Products</a></li>
            <li><a href="admin_categories.php" class="<?php echo $activePage === 'categories' ? 'active' : ''; ?>"><i class="fas fa-tags"></i> Categories</a></li>
            <li><a href="admin_orders.php" class="<?php echo $activePage === 'orders' ? 'active' : ''; ?>"><i class="fas fa-shopping-bag"></i> Orders</a></li>
            <li><a href="admin_users.php" class="<?php echo $activePage === 'users' ? 'active' : ''; ?>"><i class="fas fa-users"></i> Users</a></li>
            <li><a href="../index.php"><i class="fas fa-globe"></i> View Site</a></li>
            <li><a href="logout.php" class="logout-link"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
        </ul>
    </nav>
</header>

<main class="admin-main">
    <?php if ($flash): ?>
        <div class="alert alert-<?php echo admin_h($flash['type']); ?>">
            <i class="fas <?php echo $flash['type'] === 'success' ? 'fa-check-circle' : ($flash['type'] === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle'); ?>"></i>
            <div><?php echo admin_h($flash['message']); ?></div>
        </div>
    <?php endif; ?>

    <?php if (!$adminSchemaReady): ?>
        <div class="alert alert-warning">
            <i class="fas fa-database"></i>
            <div>
                Database update needed for product categories and verification. Please run
                <code>admin/admin_migration.sql</code> in phpMyAdmin (or re-import <code>nature.sql</code>) on the <code>nature</code> database.
            </div>
        </div>
    <?php endif; ?>
