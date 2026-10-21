<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include("../admin/connection.php");

if (!isset($_SESSION['username']) || !isset($_SESSION['customer_id'])) {
    header("Location: ../admin/signin_up.php");
    exit();
}

$user_id = (int) $_SESSION['customer_id'];

if (empty($_SESSION['payment_checkout'])) {
    header("Location: checkout.php");
    exit();
}

$paymentData = $_SESSION['payment_checkout'];
unset($_SESSION['payment_checkout']);

$cart_id = (int) ($paymentData['cart_id'] ?? 0);
$paymentMethod = $paymentData['payment_method'] ?? 'COD';
$paymentStatus = $paymentData['payment_status'] ?? 'Unpaid';
$transactionId = $paymentData['transaction_id'] ?? null;
$paidAt = $paymentData['paid_at'] ?? null;

// Check if payment columns exist in `orders`
$hasPaymentCols = false;
$resCol = $conn->query("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'orders' AND column_name = 'payment_status' LIMIT 1");
if ($resCol && $resCol->num_rows > 0) {
    $hasPaymentCols = true;
}

// Verify cart belongs to user
$stmt = $conn->prepare("SELECT cart_id FROM cart WHERE cart_id = ? AND user_id = ? LIMIT 1");
$stmt->bind_param("ii", $cart_id, $user_id);
$stmt->execute();
$cart = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$cart) {
    header("Location: cart.php");
    exit();
}

// Fetch cart items and calculate authoritative total server-side
$stmt = $conn->prepare("
    SELECT CI.product_id, CI.product_quantity, P.name, P.price
    FROM cart_item CI
    JOIN product P ON CI.product_id = P.id
    WHERE CI.cart_id = ?
");
$stmt->bind_param("i", $cart_id);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

if (empty($items)) {
    echo "<script>alert('Your cart is empty.'); window.location.href = 'product_page.php';</script>";
    exit();
}

$subtotal = 0.0;
foreach ($items as $item) {
    $subtotal += ((float) $item['price']) * ((int) $item['product_quantity']);
}
$discount = round($subtotal * 0.10, 2);
$total_price = round($subtotal - $discount, 2);

$order_id = 0;

$conn->begin_transaction();
try {
    if ($hasPaymentCols) {
        $stmt = $conn->prepare("
            INSERT INTO orders (user_id, total_price, payment_method, payment_status, transaction_id, paid_at)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("idssss", $user_id, $total_price, $paymentMethod, $paymentStatus, $transactionId, $paidAt);
    } else {
        $stmt = $conn->prepare("INSERT INTO orders (user_id, total_price) VALUES (?, ?)");
        $stmt->bind_param("id", $user_id, $total_price);
    }
    $stmt->execute();
    $order_id = $stmt->insert_id;
    $stmt->close();

    $stmt_item = $conn->prepare("
        INSERT INTO order_item (order_id, product_id, product_quantity, price)
        VALUES (?, ?, ?, ?)
    ");
    foreach ($items as $item) {
        $pid = (int) $item['product_id'];
        $qty = (int) $item['product_quantity'];
        $price = (float) $item['price'];
        $stmt_item->bind_param("iiid", $order_id, $pid, $qty, $price);
        $stmt_item->execute();
    }
    $stmt_item->close();

    $stmt = $conn->prepare("DELETE FROM cart_item WHERE cart_id = ?");
    $stmt->bind_param("i", $cart_id);
    $stmt->execute();
    $stmt->close();

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    die("Could not place your order. Please try again.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Confirmation - AgroMart</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.2/css/all.min.css">
    <link rel="stylesheet" href="../css/payment.css">
</head>
<body>

<div class="payment-wrapper">
    <div class="payment-topbar">
        <a href="index.php" class="payment-brand"><i class="fas fa-seedling"></i> AgroMart</a>
    </div>

    <section class="card receipt-card">
        <div class="card-body">
            <div class="receipt-icon">
                <i class="fas fa-check"></i>
            </div>
            <h1 class="receipt-title">
                <?php echo $paymentStatus === 'Paid' ? 'Payment Successful &amp; Order Placed!' : 'Order Placed Successfully!'; ?>
            </h1>
            <p class="receipt-sub">
                <?php echo $paymentStatus === 'Paid'
                    ? 'Your simulated online payment has been recorded. Both you and the seller can see the Paid status.'
                    : 'Your Cash on Delivery order has been placed with payment status Unpaid.'; ?>
            </p>

            <div class="receipt-grid">
                <div class="receipt-row">
                    <span class="label">Order ID</span>
                    <strong>#<?php echo (int) $order_id; ?></strong>
                </div>
                <div class="receipt-row">
                    <span class="label">Order Status</span>
                    <strong>Pending</strong>
                </div>
                <div class="receipt-row">
                    <span class="label">Payment Method</span>
                    <strong><?php echo htmlspecialchars($paymentMethod); ?></strong>
                </div>
                <div class="receipt-row">
                    <span class="label">Payment Status</span>
                    <span class="pay-badge <?php echo $paymentStatus === 'Paid' ? 'pay-paid' : 'pay-unpaid'; ?>">
                        <i class="fas <?php echo $paymentStatus === 'Paid' ? 'fa-check-circle' : 'fa-clock'; ?>"></i>
                        <?php echo htmlspecialchars($paymentStatus); ?>
                    </span>
                </div>
                <?php if (!empty($transactionId)): ?>
                    <div class="receipt-row">
                        <span class="label">Transaction ID</span>
                        <strong><?php echo htmlspecialchars($transactionId); ?></strong>
                    </div>
                <?php endif; ?>
                <div class="receipt-row">
                    <span class="label">Total Amount</span>
                    <strong>NRs <?php echo number_format($total_price, 2); ?></strong>
                </div>
            </div>

            <div class="action-row">
                <a href="my_order.php" class="btn btn-pay"><i class="fas fa-receipt"></i> View My Orders</a>
                <a href="product_page.php" class="btn btn-fail" style="color:#0a5342;border-color:#0a5342;"><i class="fas fa-store"></i> Continue Shopping</a>
            </div>
        </div>
    </section>
</div>

</body>
</html>
