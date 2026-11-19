<?php
require_once __DIR__ . '/admin_auth.php';

$allowedStatuses = ['Pending', 'Approved', 'Shipped', 'Completed', 'Rejected'];

// Forward-only status workflow
$statusTransitions = [
    'Pending'   => ['Approved', 'Rejected'],
    'Approved'  => ['Shipped', 'Completed'],
    'Shipped'   => ['Completed'],
    'Completed' => [],
    'Rejected'  => [],
];

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf()) {
        admin_set_flash('error', 'Invalid security token. Please try again.');
        header('Location: admin_orders.php');
        exit();
    }

    if (isset($_POST['update_status'], $_POST['order_id'], $_POST['status'])) {
        $orderId = (int) $_POST['order_id'];
        $newStatus = $_POST['status'];

        if (!in_array($newStatus, $allowedStatuses, true)) {
            admin_set_flash('error', 'Invalid order status.');
        } else {
            // Fetch current status from DB to enforce forward-only transitions
            $stmtCur = $conn->prepare('SELECT status FROM orders WHERE order_id = ? LIMIT 1');
            $stmtCur->bind_param('i', $orderId);
            $stmtCur->execute();
            $currentRow = $stmtCur->get_result()->fetch_assoc();
            $stmtCur->close();

            if (!$currentRow) {
                admin_set_flash('error', "Order #$orderId was not found.");
            } else {
                $currentStatus = $currentRow['status'];
                $nextAllowed = $statusTransitions[$currentStatus] ?? [];

                if (!in_array($newStatus, $nextAllowed, true)) {
                    $allowedText = empty($nextAllowed)
                        ? "no further changes allowed (final status)"
                        : "allowed next: " . implode(', ', $nextAllowed);
                    admin_set_flash('error', "Cannot change order #$orderId from $currentStatus to $newStatus ($allowedText).");
                } else {
                    $stmt = $conn->prepare('UPDATE orders SET status = ? WHERE order_id = ? AND status = ?');
                    $stmt->bind_param('sis', $newStatus, $orderId, $currentStatus);
                    $stmt->execute();
                    if ($stmt->affected_rows > 0) {
                        admin_set_flash('success', "Order #$orderId status updated from $currentStatus to $newStatus.");
                    } else {
                        admin_set_flash('error', "Order #$orderId status was already changed by someone else. Please refresh.");
                    }
                    $stmt->close();
                }
            }
        }
        header('Location: admin_orders.php');
        exit();
    }

    if (isset($_POST['delete_order'], $_POST['order_id'])) {
        $orderId = (int) $_POST['order_id'];
        $stmt = $conn->prepare('DELETE FROM orders WHERE order_id = ?');
        $stmt->bind_param('i', $orderId);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            admin_set_flash('success', "Order #$orderId deleted.");
        } else {
            admin_set_flash('error', 'Could not delete order.');
        }
        $stmt->close();
        header('Location: admin_orders.php');
        exit();
    }
}

// Summary stats
$stats = ['total' => 0, 'Pending' => 0, 'Approved' => 0, 'Shipped' => 0, 'Completed' => 0, 'Rejected' => 0];
$revenue = 0.0;
$res = $conn->query('SELECT status, COUNT(*) AS cnt, COALESCE(SUM(total_price), 0) AS sum_total FROM orders GROUP BY status');
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $st = $row['status'];
        $cnt = (int) $row['cnt'];
        $stats['total'] += $cnt;
        if (isset($stats[$st])) {
            $stats[$st] = $cnt;
        }
        if ($st !== 'Rejected') {
            $revenue += (float) $row['sum_total'];
        }
    }
}

// Filters
$filterStatus = $_GET['status'] ?? '';
$search = trim($_GET['search'] ?? '');

$hasPaymentCols = admin_column_exists($conn, 'orders', 'payment_status');
$paymentSelect = $hasPaymentCols
    ? 'O.payment_method, O.payment_status, O.transaction_id, O.paid_at,'
    : "'COD' AS payment_method, 'Unpaid' AS payment_status, NULL AS transaction_id, NULL AS paid_at,";

$sql = "
    SELECT O.order_id, O.total_price, O.order_date, O.status,
           $paymentSelect
           U.username, U.email, U.contact
    FROM orders O
    JOIN users U ON O.user_id = U.userid
    WHERE 1=1
";
$types = '';
$params = [];

if (in_array($filterStatus, $allowedStatuses, true)) {
    $sql .= ' AND O.status = ?';
    $types .= 's';
    $params[] = $filterStatus;
}

if ($search !== '') {
    $sql .= ' AND (CAST(O.order_id AS CHAR) LIKE ? OR U.username LIKE ? OR U.email LIKE ?)';
    $like = '%' . $search . '%';
    $types .= 'sss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql .= ' ORDER BY O.order_date DESC';
$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Preload order items in one query
$orderItemsMap = [];
if (!empty($orders)) {
    $ids = array_map(fn($o) => (int) $o['order_id'], $orders);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $itemTypes = str_repeat('i', count($ids));
    $stmtItems = $conn->prepare("
        SELECT OI.order_id, OI.product_quantity, OI.price, P.name AS product_name
        FROM order_item OI
        JOIN product P ON OI.product_id = P.id
        WHERE OI.order_id IN ($placeholders)
        ORDER BY OI.order_item_id ASC
    ");
    $stmtItems->bind_param($itemTypes, ...$ids);
    $stmtItems->execute();
    $resItems = $stmtItems->get_result();
    while ($item = $resItems->fetch_assoc()) {
        $orderItemsMap[(int) $item['order_id']][] = $item;
    }
    $stmtItems->close();
}

$pageTitle = 'Monitor Orders';
$activePage = 'orders';
include __DIR__ . '/admin_header.php';
?>

<div class="page-header">
    <div>
        <h1><i class="fas fa-shopping-bag"></i> Order Monitoring</h1>
        <p>Track all customer orders, inspect line items, and update fulfillment statuses.</p>
    </div>
</div>

<div class="mini-stats">
    <div class="mini-stat">Total Orders: <strong><?php echo $stats['total']; ?></strong></div>
    <div class="mini-stat">Pending: <strong><?php echo $stats['Pending']; ?></strong></div>
    <div class="mini-stat">Approved: <strong><?php echo $stats['Approved']; ?></strong></div>
    <div class="mini-stat">Shipped: <strong><?php echo $stats['Shipped']; ?></strong></div>
    <div class="mini-stat">Completed: <strong><?php echo $stats['Completed']; ?></strong></div>
    <div class="mini-stat">Active Revenue: <strong>NRs <?php echo number_format($revenue, 2); ?></strong></div>
</div>

<!-- Filter Bar -->
<section class="panel">
    <div class="panel-body">
        <form method="GET" class="filter-bar">
            <div class="filter-group grow">
                <label for="search">Search</label>
                <input type="text" id="search" name="search" class="form-control" placeholder="Order ID, customer username, or email..." value="<?php echo admin_h($search); ?>">
            </div>
            <div class="filter-group">
                <label for="status">Order Status</label>
                <select id="status" name="status" class="form-control">
                    <option value="">All Statuses</option>
                    <?php foreach ($allowedStatuses as $st): ?>
                        <option value="<?php echo admin_h($st); ?>" <?php echo $filterStatus === $st ? 'selected' : ''; ?>>
                            <?php echo admin_h($st); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> Filter</button>
            <a href="admin_orders.php" class="btn btn-secondary">Reset</a>
        </form>
    </div>
</section>

<!-- Orders Table -->
<section class="panel">
    <div class="panel-header">
        <h2><i class="fas fa-list-alt"></i> Orders (<?php echo count($orders); ?>)</h2>
    </div>
    <div class="table-wrap">
        <?php if (empty($orders)): ?>
            <div class="empty-state">
                <i class="fas fa-shopping-bag"></i>
                No orders match your filters.
            </div>
        <?php else: ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Customer</th>
                        <th>Items</th>
                        <th>Total</th>
                        <th>Payment</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Manage</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $ord):
                        $oid = (int) $ord['order_id'];
                        $items = $orderItemsMap[$oid] ?? [];
                    ?>
                        <tr>
                            <td><strong>#<?php echo $oid; ?></strong></td>
                            <td>
                                <strong><?php echo admin_h($ord['username']); ?></strong>
                                <div class="text-muted"><?php echo admin_h($ord['email']); ?></div>
                                <div class="text-muted"><?php echo admin_h($ord['contact']); ?></div>
                            </td>
                            <td>
                                <?php if (empty($items)): ?>
                                    <span class="text-muted">No line items recorded</span>
                                <?php else: ?>
                                    <?php foreach ($items as $item): ?>
                                        <div>
                                            <?php echo admin_h($item['product_name']); ?>
                                            <span class="text-muted">&times;<?php echo (int) $item['product_quantity']; ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </td>
                            <td style="white-space: nowrap;"><strong>NRs <?php echo number_format((float) $ord['total_price'], 2); ?></strong></td>
                            <td>
                                <?php
                                $payStatus = $ord['payment_status'] ?? 'Unpaid';
                                $payMethod = $ord['payment_method'] ?? 'COD';
                                $txnId = $ord['transaction_id'] ?? '';
                                $isPaid = strcasecmp($payStatus, 'Paid') === 0;
                                ?>
                                <span class="badge <?php echo $isPaid ? 'badge-approved' : 'badge-pending'; ?>">
                                    <?php echo admin_h($payStatus); ?>
                                </span>
                                <div class="text-muted"><?php echo admin_h($payMethod); ?></div>
                                <?php if ($txnId !== ''): ?>
                                    <div class="text-muted">Ref: <?php echo admin_h($txnId); ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-muted" style="white-space: nowrap;"><?php echo admin_h($ord['order_date']); ?></td>
                            <td>
                                <span class="badge badge-<?php echo strtolower(admin_h($ord['status'])); ?>">
                                    <?php echo admin_h($ord['status']); ?>
                                </span>
                            </td>
                            <td>
                                <?php $nextOptions = $statusTransitions[$ord['status']] ?? []; ?>
                                <div class="action-stack">
                                    <?php if (!empty($nextOptions)): ?>
                                        <form method="POST" class="inline-form">
                                            <input type="hidden" name="csrf_token" value="<?php echo admin_h(admin_csrf_token()); ?>">
                                            <input type="hidden" name="order_id" value="<?php echo $oid; ?>">
                                            <select name="status" class="form-control form-control-sm" required>
                                                <?php foreach ($nextOptions as $st): ?>
                                                    <option value="<?php echo admin_h($st); ?>">
                                                        <?php echo admin_h($st); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" name="update_status" class="btn btn-primary btn-sm">Update</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted">Locked (final)</span>
                                    <?php endif; ?>
                                    <form method="POST" class="inline-form" onsubmit="return confirm('Delete order #<?php echo $oid; ?> permanently?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo admin_h(admin_csrf_token()); ?>">
                                        <input type="hidden" name="order_id" value="<?php echo $oid; ?>">
                                        <button type="submit" name="delete_order" class="btn btn-danger btn-sm" title="Delete Order"><i class="fas fa-trash-alt"></i></button>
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
