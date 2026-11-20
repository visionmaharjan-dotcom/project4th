<?php
require_once __DIR__ . '/admin_auth.php';

$allowedRoles = ['Customer', 'Seller', 'Admin'];

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf()) {
        admin_set_flash('error', 'Invalid security token. Please try again.');
        header('Location: admin_users.php');
        exit();
    }

    if (isset($_POST['create_user'])) {
        $firstname = trim($_POST['firstname'] ?? '');
        $middlename = trim($_POST['middlename'] ?? '');
        $lastname = trim($_POST['lastname'] ?? '');
        $contact = trim($_POST['contact'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = $_POST['role'] ?? 'Customer';

        if ($firstname === '' || $lastname === '' || $contact === '' || $email === '' || $username === '' || $password === '') {
            admin_set_flash('error', 'Please fill in all required user fields.');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            admin_set_flash('error', 'Please enter a valid email address.');
        } elseif (!in_array($role, $allowedRoles, true)) {
            admin_set_flash('error', 'Invalid role selected.');
        } else {
            $stmtCheck = $conn->prepare('SELECT userid FROM users WHERE username = ? OR email = ? LIMIT 1');
            $stmtCheck->bind_param('ss', $username, $email);
            $stmtCheck->execute();
            $exists = $stmtCheck->get_result()->num_rows > 0;
            $stmtCheck->close();

            if ($exists) {
                admin_set_flash('error', 'A user with that username or email already exists.');
            } else {
                $token = (string) random_int(100000, 999999);
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare('INSERT INTO users (role, firstname, middlename, lastname, contact, email, username, password, token) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->bind_param('sssssssss', $role, $firstname, $middlename, $lastname, $contact, $email, $username, $passwordHash, $token);
                if ($stmt->execute()) {
                    admin_set_flash('success', "User '$username' ($role) created.");
                } else {
                    admin_set_flash('error', 'Could not create user.');
                }
                $stmt->close();
            }
        }
        header('Location: admin_users.php');
        exit();
    }

    if (isset($_POST['update_role'], $_POST['user_id'], $_POST['role'])) {
        $targetUserId = (int) $_POST['user_id'];
        $newRole = $_POST['role'];

        if (!in_array($newRole, $allowedRoles, true)) {
            admin_set_flash('error', 'Invalid role.');
        } elseif ($targetUserId === $admin_id && strtolower($newRole) !== 'admin') {
            admin_set_flash('error', 'You cannot remove Admin access from your own account.');
        } else {
            $stmt = $conn->prepare('UPDATE users SET role = ? WHERE userid = ?');
            $stmt->bind_param('si', $newRole, $targetUserId);
            if ($stmt->execute()) {
                admin_set_flash('success', "User #$targetUserId role updated to $newRole.");
            } else {
                admin_set_flash('error', 'Could not update user role.');
            }
            $stmt->close();
        }
        header('Location: admin_users.php');
        exit();
    }

    if (isset($_POST['delete_user'], $_POST['user_id'])) {
        $targetUserId = (int) $_POST['user_id'];
        if ($targetUserId === $admin_id) {
            admin_set_flash('error', 'You cannot delete your own active admin account.');
        } else {
            $stmt = $conn->prepare('DELETE FROM users WHERE userid = ?');
            $stmt->bind_param('i', $targetUserId);
            if ($stmt->execute() && $stmt->affected_rows > 0) {
                admin_set_flash('success', "User #$targetUserId deleted.");
            } else {
                admin_set_flash('error', 'Could not delete user.');
            }
            $stmt->close();
        }
        header('Location: admin_users.php');
        exit();
    }
}

// Role counts
$roleCounts = ['all' => 0, 'admin' => 0, 'seller' => 0, 'customer' => 0];
$res = $conn->query('SELECT LOWER(role) AS role_key, COUNT(*) AS cnt FROM users GROUP BY LOWER(role)');
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $cnt = (int) $row['cnt'];
        $roleCounts['all'] += $cnt;
        if (isset($roleCounts[$row['role_key']])) {
            $roleCounts[$row['role_key']] = $cnt;
        }
    }
}

// Filters
$filterRole = strtolower(trim($_GET['role'] ?? ''));
$search = trim($_GET['search'] ?? '');

$sql = "
    SELECT U.userid, U.role, U.firstname, U.middlename, U.lastname, U.contact, U.email, U.username,
           (SELECT COUNT(*) FROM product P WHERE P.seller_id = U.userid) AS product_count,
           (SELECT COUNT(*) FROM orders O WHERE O.user_id = U.userid) AS order_count
    FROM users U
    WHERE 1=1
";
$types = '';
$params = [];

if (in_array($filterRole, ['admin', 'seller', 'customer'], true)) {
    $sql .= ' AND LOWER(U.role) = ?';
    $types .= 's';
    $params[] = $filterRole;
}

if ($search !== '') {
    $sql .= ' AND (U.firstname LIKE ? OR U.lastname LIKE ? OR U.username LIKE ? OR U.email LIKE ?)';
    $like = '%' . $search . '%';
    $types .= 'ssss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql .= ' ORDER BY U.userid DESC';
$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'Manage Users';
$activePage = 'users';
include __DIR__ . '/admin_header.php';
?>

<div class="page-header">
    <div>
        <h1><i class="fas fa-users"></i> User Management</h1>
        <p>Manage customer, seller, and administrator accounts across AgroMart.</p>
    </div>
</div>

<div class="mini-stats">
    <div class="mini-stat">Total Users: <strong><?php echo $roleCounts['all']; ?></strong></div>
    <div class="mini-stat">Admins: <strong><?php echo $roleCounts['admin']; ?></strong></div>
    <div class="mini-stat">Sellers: <strong><?php echo $roleCounts['seller']; ?></strong></div>
    <div class="mini-stat">Customers: <strong><?php echo $roleCounts['customer']; ?></strong></div>
</div>

<!-- Add New User Panel -->
<section class="panel">
    <div class="panel-header">
        <h2><i class="fas fa-user-plus"></i> Add New User</h2>
    </div>
    <div class="panel-body">
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo admin_h(admin_csrf_token()); ?>">
            <div class="form-grid">
                <div class="form-group">
                    <label for="firstname">First Name *</label>
                    <input type="text" id="firstname" name="firstname" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="lastname">Last Name *</label>
                    <input type="text" id="lastname" name="lastname" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="middlename">Middle Name</label>
                    <input type="text" id="middlename" name="middlename" class="form-control">
                </div>
                <div class="form-group">
                    <label for="contact">Contact Number *</label>
                    <input type="text" id="contact" name="contact" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="email">Email *</label>
                    <input type="email" id="email" name="email" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="username">Username *</label>
                    <input type="text" id="username" name="username" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="password">Password *</label>
                    <input type="password" id="password" name="password" class="form-control" minlength="6" required>
                </div>
                <div class="form-group">
                    <label for="role">Role *</label>
                    <select id="role" name="role" class="form-control" required>
                        <option value="Customer">Customer</option>
                        <option value="Seller">Seller</option>
                        <option value="Admin">Admin</option>
                    </select>
                </div>
            </div>
            <div style="margin-top: 1rem;">
                <button type="submit" name="create_user" class="btn btn-primary"><i class="fas fa-plus"></i> Create User</button>
            </div>
        </form>
    </div>
</section>

<!-- Filter Bar -->
<section class="panel">
    <div class="panel-body">
        <form method="GET" class="filter-bar">
            <div class="filter-group grow">
                <label for="search">Search</label>
                <input type="text" id="search" name="search" class="form-control" placeholder="Name, username, or email..." value="<?php echo admin_h($search); ?>">
            </div>
            <div class="filter-group">
                <label for="filter_role">Role</label>
                <select id="filter_role" name="role" class="form-control">
                    <option value="">All Roles</option>
                    <option value="admin" <?php echo $filterRole === 'admin' ? 'selected' : ''; ?>>Admin</option>
                    <option value="seller" <?php echo $filterRole === 'seller' ? 'selected' : ''; ?>>Seller</option>
                    <option value="customer" <?php echo $filterRole === 'customer' ? 'selected' : ''; ?>>Customer</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> Filter</button>
            <a href="admin_users.php" class="btn btn-secondary">Reset</a>
        </form>
    </div>
</section>

<!-- Users Table -->
<section class="panel">
    <div class="panel-header">
        <h2><i class="fas fa-address-book"></i> Registered Users (<?php echo count($users); ?>)</h2>
    </div>
    <div class="table-wrap">
        <?php if (empty($users)): ?>
            <div class="empty-state">
                <i class="fas fa-users"></i>
                No users match your filters.
            </div>
        <?php else: ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Contact</th>
                        <th>Activity</th>
                        <th>Role</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $usr):
                        $uid = (int) $usr['userid'];
                        $fullName = trim($usr['firstname'] . ' ' . $usr['middlename'] . ' ' . $usr['lastname']);
                        $isSelf = $uid === $admin_id;
                    ?>
                        <tr>
                            <td>#<?php echo $uid; ?></td>
                            <td>
                                <strong><?php echo admin_h($fullName); ?></strong>
                                <?php if ($isSelf): ?>
                                    <span class="badge badge-approved">You</span>
                                <?php endif; ?>
                                <div class="text-muted">@<?php echo admin_h($usr['username']); ?></div>
                            </td>
                            <td>
                                <div><?php echo admin_h($usr['email']); ?></div>
                                <div class="text-muted"><?php echo admin_h($usr['contact']); ?></div>
                            </td>
                            <td class="text-muted">
                                <?php echo (int) $usr['order_count']; ?> order<?php echo (int) $usr['order_count'] === 1 ? '' : 's'; ?><br>
                                <?php echo (int) $usr['product_count']; ?> product<?php echo (int) $usr['product_count'] === 1 ? '' : 's'; ?>
                            </td>
                            <td>
                                <span class="badge badge-<?php echo strtolower(admin_h($usr['role'])); ?>">
                                    <?php echo admin_h($usr['role']); ?>
                                </span>
                            </td>
                            <td>
                                <div class="action-stack">
                                    <form method="POST" class="inline-form">
                                        <input type="hidden" name="csrf_token" value="<?php echo admin_h(admin_csrf_token()); ?>">
                                        <input type="hidden" name="user_id" value="<?php echo $uid; ?>">
                                        <select name="role" class="form-control form-control-sm">
                                            <?php foreach ($allowedRoles as $r): ?>
                                                <option value="<?php echo admin_h($r); ?>" <?php echo strtolower($usr['role']) === strtolower($r) ? 'selected' : ''; ?>>
                                                    <?php echo admin_h($r); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" name="update_role" class="btn btn-outline btn-sm">Update</button>
                                    </form>
                                    <?php if (!$isSelf): ?>
                                        <form method="POST" class="inline-form" onsubmit="return confirm('Delete user @<?php echo admin_h($usr['username']); ?>?');">
                                            <input type="hidden" name="csrf_token" value="<?php echo admin_h(admin_csrf_token()); ?>">
                                            <input type="hidden" name="user_id" value="<?php echo $uid; ?>">
                                            <button type="submit" name="delete_user" class="btn btn-danger btn-sm" title="Delete User"><i class="fas fa-trash-alt"></i></button>
                                        </form>
                                    <?php endif; ?>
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
