<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include("../admin/connection.php");
require '../vendor/autoload.php';

if (!isset($_SESSION['username']) || !isset($_SESSION['seller_id'])) {
    header("Location: ../admin/signin_up.php");
    exit();
}

$seller_id = (int) $_SESSION['seller_id'];

$stmt_role = $conn->prepare("SELECT role FROM users WHERE userid = ? LIMIT 1");
$stmt_role->bind_param("i", $seller_id);
$stmt_role->execute();
$seller_row = $stmt_role->get_result()->fetch_assoc();
$stmt_role->close();

if (!$seller_row || strtolower($seller_row['role']) !== 'seller') {
    header("Location: ../user/index.php");
    exit();
}

// Forward-only status workflow (matches admin/admin_orders.php)
$allowedStatuses = ['Pending', 'Approved', 'Shipped', 'Completed', 'Rejected'];
$statusTransitions = [
    'Pending'   => ['Approved', 'Rejected'],
    'Approved'  => ['Shipped', 'Completed'],
    'Shipped'   => ['Completed'],
    'Completed' => [],
    'Rejected'  => [],
];

if (isset($_POST['update_status'], $_POST['order_id'], $_POST['status'])) {
    $order_id = (int) $_POST['order_id'];
    $newStatus = $_POST['status'];

    if (!in_array($newStatus, $allowedStatuses, true)) {
        $_SESSION['seller_flash'] = ['type' => 'error', 'message' => 'Invalid order status.'];
    } else {
        // Verify this order contains a product from this seller and get current status + customer email
        $stmt_check = $conn->prepare("
            SELECT O.status, U.email
            FROM orders O
            JOIN users U ON O.user_id = U.userid
            JOIN order_item OI ON O.order_id = OI.order_id
            JOIN product P ON OI.product_id = P.id
            WHERE O.order_id = ? AND P.seller_id = ?
            LIMIT 1
        ");
        $stmt_check->bind_param("ii", $order_id, $seller_id);
        $stmt_check->execute();
        $orderRow = $stmt_check->get_result()->fetch_assoc();
        $stmt_check->close();

        if (!$orderRow) {
            $_SESSION['seller_flash'] = ['type' => 'error', 'message' => "Order #$order_id not found or does not contain your products."];
        } else {
            $currentStatus = $orderRow['status'];
            $nextAllowed = $statusTransitions[$currentStatus] ?? [];

            if (!in_array($newStatus, $nextAllowed, true)) {
                $allowedText = empty($nextAllowed)
                    ? "no further changes allowed (final status)"
                    : "allowed next: " . implode(', ', $nextAllowed);
                $_SESSION['seller_flash'] = [
                    'type' => 'error',
                    'message' => "Cannot change order #$order_id from $currentStatus to $newStatus ($allowedText)."
                ];
            } else {
                $stmt_update = $conn->prepare("UPDATE orders SET status = ? WHERE order_id = ? AND status = ?");
                $stmt_update->bind_param("sis", $newStatus, $order_id, $currentStatus);
                $stmt_update->execute();
                $updated = $stmt_update->affected_rows > 0;
                $stmt_update->close();

                if ($updated) {
                    $customerEmail = $orderRow['email'];
                    $emailNote = '';
                    try {
                        $mail = new PHPMailer(true);
                        $mail->isSMTP();
                        $mail->Host       = 'smtp.gmail.com';
                        $mail->SMTPAuth   = true;
                        $mail->Username   = 'vision777maharjan@gmail.com';
                        $mail->Password   = 'cwpuvtxlhrzxhqwm';
                        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                        $mail->Port       = 587;

                        $mail->setFrom('vision777maharjan@gmail.com', 'AgroMart');
                        $mail->addAddress($customerEmail);

                        $safeStatus = htmlspecialchars($newStatus, ENT_QUOTES, 'UTF-8');
                        $mail->isHTML(true);
                        $mail->Subject = "AgroMart Order #$order_id Update";
                        $mail->Body    = "
                            <h2>Order $safeStatus</h2>
                            <p>Your AgroMart order (#$order_id) status has been updated to <strong>$safeStatus</strong> by the seller.</p>
                        ";

                        $mail->send();
                        $emailNote = ' Customer notified by email.';
                    } catch (Exception $e) {
                        $emailNote = ' (Email notification could not be sent.)';
                    }

                    $_SESSION['seller_flash'] = [
                        'type' => 'success',
                        'message' => "Order #$order_id status updated from $currentStatus to $newStatus.$emailNote"
                    ];
                } else {
                    $_SESSION['seller_flash'] = [
                        'type' => 'error',
                        'message' => "Order #$order_id status was already changed by someone else. Please refresh."
                    ];
                }
            }
        }
    }

    header("Location: orders.php");
    exit();
}

$flash = null;
if (!empty($_SESSION['seller_flash'])) {
    $flash = $_SESSION['seller_flash'];
    unset($_SESSION['seller_flash']);
}

$hasPaymentCols = false;
$resCol = $conn->query("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'orders' AND column_name = 'payment_status' LIMIT 1");
if ($resCol && $resCol->num_rows > 0) {
    $hasPaymentCols = true;
}
$paymentSelect = $hasPaymentCols
    ? "O.payment_method, O.payment_status, O.transaction_id, O.paid_at,"
    : "'COD' AS payment_method, 'Unpaid' AS payment_status, NULL AS transaction_id, NULL AS paid_at,";

/* Get orders containing this seller's products */
$sql_select = "
    SELECT DISTINCT
        O.order_id,
        O.total_price,
        O.status,
        $paymentSelect
        O.order_date,
        U.username,
        U.email,
        U.contact
    FROM orders O
    JOIN users U ON O.user_id = U.userid
    JOIN order_item OI ON O.order_id = OI.order_id
    JOIN product P ON OI.product_id = P.id
    WHERE P.seller_id = ?
    ORDER BY O.order_date DESC
";

$stmt_select = $conn->prepare($sql_select);
$stmt_select->bind_param("i", $seller_id);
$stmt_select->execute();
$result = $stmt_select->get_result();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <title>Order Requests</title>
    <link rel="stylesheet" href="../css/seller.css">
    <style>
        body {
            background-color: #D7E5CA;
        }
        .flash-msg {
            padding: 12px 16px;
            border-radius: 6px;
            margin-bottom: 16px;
            font-weight: 600;
            font-size: 14px;
        }
        .flash-success {
            background-color: #e6f4ec;
            color: #0f5132;
            border: 1px solid #badbcc;
        }
        .flash-error {
            background-color: #fdecea;
            color: #842029;
            border: 1px solid #f5c2c7;
        }
        .status-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 6px;
        }
        .status-pending { background: #fef5e4; color: #9c6210; }
        .status-approved { background: #e6f4ec; color: #146c43; }
        .status-shipped { background: #efe9fa; color: #5a32a3; }
        .status-completed { background: #e6f4ec; color: #146c43; }
        .status-rejected { background: #fdecea; color: #a52834; }
        .pay-badge {
            display: inline-block;
            padding: 3px 9px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }
        .pay-paid { background: #e6f4ec; color: #146c43; }
        .pay-unpaid { background: #fef5e4; color: #9c6210; }
        .pay-meta { display: block; font-size: 11px; color: #5d6a62; margin-top: 2px; }
    </style>
</head>

<body>

<?php include 'seller_header.php'; ?>

<br><br><br><br>

<div class="main__content">
    <div class="container">
        <h3 class="mb-3">Order Requests</h3>

        <?php if ($flash): ?>
            <div class="flash-msg <?php echo $flash['type'] === 'success' ? 'flash-success' : 'flash-error'; ?>">
                <?php echo htmlspecialchars($flash['message']); ?>
            </div>
        <?php endif; ?>

        <table class="table table-bordered bg-white">
            <tr>
                <th>Order ID</th>
                <th>Customer</th>
                <th>Items</th>
                <th>Total (NRs)</th>
                <th>Payment</th>
                <th>Date</th>
                <th>Status</th>
            </tr>

            <?php while ($row = $result->fetch_assoc()) {
                $order_id = (int) $row['order_id'];
                $currentStatus = $row['status'];
                $nextOptions = $statusTransitions[$currentStatus] ?? [];

                $sql_items = "
                    SELECT
                        P.name,
                        OI.product_quantity
                    FROM order_item OI
                    JOIN product P ON OI.product_id = P.id
                    WHERE OI.order_id = ?
                    AND P.seller_id = ?
                ";

                $stmt_items = $conn->prepare($sql_items);
                $stmt_items->bind_param("ii", $order_id, $seller_id);
                $stmt_items->execute();
                $items_result = $stmt_items->get_result();
            ?>
            <tr>
                <td><?php echo $order_id; ?></td>

                <td>
                    <?php echo htmlspecialchars($row['username']); ?><br>
                    <small><?php echo htmlspecialchars($row['email']); ?></small><br>
                    <small><?php echo htmlspecialchars($row['contact']); ?></small>
                </td>

                <td>
                    <?php
                    while ($item = $items_result->fetch_assoc()) {
                        echo htmlspecialchars($item['name'])
                            . " x"
                            . (int) $item['product_quantity']
                            . "<br>";
                    }
                    $stmt_items->close();
                    ?>
                </td>

                <td>NRs <?php echo number_format((float) $row['total_price'], 2); ?></td>

                <td>
                    <?php
                    $payStatus = $row['payment_status'] ?? 'Unpaid';
                    $payMethod = $row['payment_method'] ?? 'COD';
                    $txnId = $row['transaction_id'] ?? '';
                    $isPaid = strcasecmp($payStatus, 'Paid') === 0;
                    ?>
                    <span class="pay-badge <?php echo $isPaid ? 'pay-paid' : 'pay-unpaid'; ?>">
                        <?php echo htmlspecialchars($payStatus); ?>
                    </span>
                    <span class="pay-meta"><?php echo htmlspecialchars($payMethod); ?></span>
                    <?php if ($txnId !== ''): ?>
                        <span class="pay-meta">Ref: <?php echo htmlspecialchars($txnId); ?></span>
                    <?php endif; ?>
                </td>

                <td><?php echo htmlspecialchars($row['order_date']); ?></td>

                <td>
                    <div>
                        <span class="status-badge status-<?php echo htmlspecialchars(strtolower($currentStatus)); ?>">
                            <?php echo htmlspecialchars($currentStatus); ?>
                        </span>
                    </div>

                    <?php if (!empty($nextOptions)): ?>
                        <form method="POST" action="orders.php">
                            <input type="hidden" name="order_id" value="<?php echo $order_id; ?>">
                            <select name="status" class="form-select form-select-sm mb-1" required>
                                <?php foreach ($nextOptions as $nextStatus): ?>
                                    <option value="<?php echo htmlspecialchars($nextStatus); ?>">
                                        <?php echo htmlspecialchars($nextStatus); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" name="update_status" class="btn btn-primary btn-sm">
                                Update
                            </button>
                        </form>
                    <?php else: ?>
                        <small style="color: #666;">Locked (final)</small>
                    <?php endif; ?>
                </td>
            </tr>
            <?php } ?>
        </table>
    </div>
</div>

</body>
</html>
