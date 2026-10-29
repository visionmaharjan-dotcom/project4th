<?php
include("../admin/connection.php");
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['username']) || !isset($_SESSION['customer_id'])) {
    header("Location: ../admin/signin_up.php");
    exit();
}

$user_id = (int) $_SESSION['customer_id'];

$hasPaymentCols = false;
$resCol = $conn->query("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'orders' AND column_name = 'payment_status' LIMIT 1");
if ($resCol && $resCol->num_rows > 0) {
    $hasPaymentCols = true;
}

if ($hasPaymentCols) {
    $sql = "
        SELECT order_id, total_price, status, order_date, payment_method, payment_status, transaction_id, paid_at
        FROM orders
        WHERE user_id = ?
        ORDER BY order_date DESC
    ";
} else {
    $sql = "
        SELECT order_id, total_price, status, order_date
        FROM orders
        WHERE user_id = ?
        ORDER BY order_date DESC
    ";
}

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Orders</title>
    <link rel="stylesheet" href="../css/my_order.css">
    <style>
        body {
            background-color: #D7E5CA;
        }
        .orders-topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 18px;
        }
        .orders-nav a {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 5px;
            background: #0a5342;
            color: #fff;
            text-decoration: none;
            font-size: 14px;
            margin-left: 6px;
        }
        .orders-nav a:hover {
            background: #073d30;
        }
        .pay-badge {
            display: inline-block;
            padding: 3px 9px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }
        .pay-paid {
            background: #e6f4ec;
            color: #146c43;
        }
        .pay-unpaid {
            background: #fef5e4;
            color: #9c6210;
        }
        .pay-meta {
            display: block;
            font-size: 12px;
            color: #5d6a62;
            margin-top: 2px;
        }
    </style>
</head>
<body>

<br><br><br>

<div class="container">
    <div class="orders-topbar">
        <h2 class="mb-4" style="margin-bottom: 0 !important;">My Orders</h2>
        <div class="orders-nav">
            <a href="product_page.php">Shop Products</a>
            <a href="index.php">Home</a>
        </div>
    </div>

    <?php if ($result->num_rows == 0) { ?>
        <div class="alert alert-info">
            You have not placed any orders yet.
        </div>
    <?php } else { ?>
        <table class="table table-bordered bg-white">
            <tr>
                <th>Order ID</th>
                <th>Total</th>
                <th>Date</th>
                <th>Payment</th>
                <th>Status</th>
            </tr>

            <?php while ($row = $result->fetch_assoc()) {
                $payStatus = $row['payment_status'] ?? 'Unpaid';
                $payMethod = $row['payment_method'] ?? 'COD';
                $txnId = $row['transaction_id'] ?? '';
                $isPaid = strcasecmp($payStatus, 'Paid') === 0;
            ?>
                <tr>
                    <td>#<?php echo (int) $row['order_id']; ?></td>
                    <td>NRs <?php echo number_format((float) $row['total_price'], 2); ?></td>
                    <td><?php echo htmlspecialchars($row['order_date']); ?></td>
                    <td>
                        <span class="pay-badge <?php echo $isPaid ? 'pay-paid' : 'pay-unpaid'; ?>">
                            <?php echo htmlspecialchars($payStatus); ?>
                        </span>
                        <span class="pay-meta"><?php echo htmlspecialchars($payMethod); ?></span>
                        <?php if ($txnId !== ''): ?>
                            <span class="pay-meta">Ref: <?php echo htmlspecialchars($txnId); ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo htmlspecialchars(ucfirst($row['status'])); ?></td>
                </tr>
            <?php } ?>
        </table>
    <?php } ?>
</div>

</body>
</html>
