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

// Check if payment columns exist in `orders`
$hasPaymentCols = false;
$resCol = $conn->query("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'orders' AND column_name = 'payment_status' LIMIT 1");
if ($resCol && $resCol->num_rows > 0) {
    $hasPaymentCols = true;
}

// Get customer's cart
$stmt = $conn->prepare("SELECT cart_id FROM cart WHERE user_id = ? ORDER BY cart_id ASC LIMIT 1");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$cart = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$cart) {
    header("Location: cart.php");
    exit();
}
$cart_id = (int) $cart['cart_id'];

// Get cart items and calculate totals server-side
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
$shipping_charge = 0.0;
$discount = round($subtotal * 0.10, 2);
$final_amount = round($subtotal + $shipping_charge - $discount, 2);

// CSRF token
if (empty($_SESSION['payment_csrf_token'])) {
    $_SESSION['payment_csrf_token'] = bin2hex(random_bytes(32));
}

$error = "";
$selectedMethod = $_POST['payment_method'] ?? 'eSewa';
$allowedMethods = ['eSewa', 'Khalti', 'Card', 'COD'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pay_action'])) {
    $postedCsrf = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['payment_csrf_token'], $postedCsrf)) {
        $error = "Invalid session token. Please refresh and try again.";
    } elseif (!in_array($selectedMethod, $allowedMethods, true)) {
        $error = "Please select a valid payment method.";
    } elseif ($_POST['pay_action'] === 'simulate_fail') {
        $error = "Simulated payment failed or was cancelled. Your order was not placed. Please try again.";
    } elseif ($_POST['pay_action'] === 'pay_now') {
        // Basic demo field validation for online methods
        if ($selectedMethod === 'eSewa' || $selectedMethod === 'Khalti') {
            $walletId = trim($_POST['wallet_id'] ?? '');
            $walletPin = trim($_POST['wallet_pin'] ?? '');
            if ($walletId === '' || strlen($walletPin) < 4) {
                $error = "For simulation, enter any wallet ID/phone and a 4+ digit demo PIN.";
            }
        } elseif ($selectedMethod === 'Card') {
            $cardNumber = preg_replace('/\s+/', '', $_POST['card_number'] ?? '');
            $cardExpiry = trim($_POST['card_expiry'] ?? '');
            $cardCvv = trim($_POST['card_cvv'] ?? '');
            if (strlen($cardNumber) < 12 || $cardExpiry === '' || strlen($cardCvv) < 3) {
                $error = "For simulation, enter a dummy card number (12+ digits), expiry, and 3+ digit CVV.";
            }
        }

        if ($error === "") {
            $isOnline = $selectedMethod !== 'COD';
            $txnId = $isOnline
                ? 'AGM-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)))
                : null;

            $_SESSION['payment_checkout'] = [
                'cart_id' => $cart_id,
                'payment_method' => $selectedMethod,
                'payment_status' => $isOnline ? 'Paid' : 'Unpaid',
                'transaction_id' => $txnId,
                'paid_at' => $isOnline ? date('Y-m-d H:i:s') : null,
                'amount' => $final_amount,
            ];

            header("Location: confirmation.php");
            exit();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Gateway (Simulation) - AgroMart</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.2/css/all.min.css">
    <link rel="stylesheet" href="../css/payment.css">
</head>
<body>

<div class="payment-wrapper">
    <div class="payment-topbar">
        <a href="index.php" class="payment-brand"><i class="fas fa-seedling"></i> AgroMart</a>
        <h1>Online Payment Checkout</h1>
        <div class="sim-banner">
            <i class="fas fa-flask"></i>
            Demo Simulation Only &mdash; Do not enter real card numbers, PINs, or banking credentials
        </div>
    </div>

    <?php if (!$hasPaymentCols): ?>
        <div class="alert alert-warning">
            <i class="fas fa-database"></i>
            To save payment status (Paid / Unpaid) and transaction IDs, run <code>admin/payment_migration.sql</code> in phpMyAdmin on the <code>nature</code> database.
        </div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="alert alert-error">
            <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <div class="payment-grid">
        <!-- Payment Method Form -->
        <section class="card">
            <div class="card-header">
                <i class="fas fa-credit-card"></i> Choose Payment Method
            </div>
            <div class="card-body">
                <form method="POST" action="payment.php" id="paymentForm">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['payment_csrf_token']); ?>">

                    <div class="method-list">
                        <label class="method-option <?php echo $selectedMethod === 'eSewa' ? 'active' : ''; ?>" data-method="eSewa">
                            <input type="radio" name="payment_method" value="eSewa" <?php echo $selectedMethod === 'eSewa' ? 'checked' : ''; ?>>
                            <div class="method-meta">
                                <strong>eSewa</strong>
                                <span>Digital Wallet</span>
                            </div>
                            <span class="method-badge badge-esewa">Sim</span>
                        </label>

                        <label class="method-option <?php echo $selectedMethod === 'Khalti' ? 'active' : ''; ?>" data-method="Khalti">
                            <input type="radio" name="payment_method" value="Khalti" <?php echo $selectedMethod === 'Khalti' ? 'checked' : ''; ?>>
                            <div class="method-meta">
                                <strong>Khalti</strong>
                                <span>Digital Wallet</span>
                            </div>
                            <span class="method-badge badge-khalti">Sim</span>
                        </label>

                        <label class="method-option <?php echo $selectedMethod === 'Card' ? 'active' : ''; ?>" data-method="Card">
                            <input type="radio" name="payment_method" value="Card" <?php echo $selectedMethod === 'Card' ? 'checked' : ''; ?>>
                            <div class="method-meta">
                                <strong>Debit / Credit Card</strong>
                                <span>Test Card Only</span>
                            </div>
                            <span class="method-badge badge-card">Sim</span>
                        </label>

                        <label class="method-option <?php echo $selectedMethod === 'COD' ? 'active' : ''; ?>" data-method="COD">
                            <input type="radio" name="payment_method" value="COD" <?php echo $selectedMethod === 'COD' ? 'checked' : ''; ?>>
                            <div class="method-meta">
                                <strong>Cash on Delivery</strong>
                                <span>Pay on arrival</span>
                            </div>
                            <span class="method-badge badge-cod">Unpaid</span>
                        </label>
                    </div>

                    <!-- Wallet Demo Inputs -->
                    <div class="method-fields" id="walletFields">
                        <p class="hint" id="walletHint">Enter any fake test wallet ID and 4-digit PIN to simulate payment.</p>
                        <div class="form-group">
                            <label for="wallet_id">Demo Wallet ID / Mobile</label>
                            <input type="text" id="wallet_id" name="wallet_id" class="form-control" placeholder="e.g. 9800000000" value="<?php echo htmlspecialchars($_POST['wallet_id'] ?? '9800000000'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="wallet_pin">Demo MPIN</label>
                            <input type="password" id="wallet_pin" name="wallet_pin" class="form-control" placeholder="e.g. 1234" value="1234">
                        </div>
                    </div>

                    <!-- Card Demo Inputs -->
                    <div class="method-fields" id="cardFields">
                        <p class="hint">Simulation only &mdash; use dummy test card values (e.g. 4242 4242 4242 4242).</p>
                        <div class="form-group">
                            <label for="card_number">Test Card Number</label>
                            <input type="text" id="card_number" name="card_number" class="form-control" placeholder="4242 4242 4242 4242" value="<?php echo htmlspecialchars($_POST['card_number'] ?? '4242 4242 4242 4242'); ?>">
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="card_expiry">Expiry (MM/YY)</label>
                                <input type="text" id="card_expiry" name="card_expiry" class="form-control" placeholder="12/30" value="<?php echo htmlspecialchars($_POST['card_expiry'] ?? '12/30'); ?>">
                            </div>
                            <div class="form-group">
                                <label for="card_cvv">Test CVV</label>
                                <input type="text" id="card_cvv" name="card_cvv" class="form-control" placeholder="123" value="123">
                            </div>
                        </div>
                    </div>

                    <!-- COD Info -->
                    <div class="method-fields" id="codFields">
                        <p class="hint" style="margin-bottom: 0;">
                            Your order will be placed with payment status <strong>Unpaid (Cash on Delivery)</strong>. Both you and the seller will see this status on the order record.
                        </p>
                    </div>

                    <div class="action-row">
                        <button type="submit" name="pay_action" value="pay_now" class="btn btn-pay" id="payButton">
                            <i class="fas fa-lock"></i> Pay NRs <?php echo number_format($final_amount, 2); ?> (Simulate)
                        </button>
                        <button type="submit" name="pay_action" value="simulate_fail" class="btn btn-fail" id="failButton">
                            <i class="fas fa-times-circle"></i> Simulate Fail
                        </button>
                    </div>

                    <a href="checkout.php" class="btn btn-back">
                        <i class="fas fa-arrow-left"></i> Back to Checkout
                    </a>
                </form>
            </div>
        </section>

        <!-- Order Summary -->
        <aside class="card">
            <div class="card-header">
                <i class="fas fa-receipt"></i> Order Summary
            </div>
            <div class="card-body">
                <?php foreach ($items as $item):
                    $lineTotal = ((float) $item['price']) * ((int) $item['product_quantity']);
                ?>
                    <div class="summary-item">
                        <div>
                            <strong><?php echo htmlspecialchars($item['name']); ?></strong>
                            <div class="qty">Qty: <?php echo (int) $item['product_quantity']; ?> &times; NRs <?php echo number_format((float) $item['price'], 2); ?></div>
                        </div>
                        <div>NRs <?php echo number_format($lineTotal, 2); ?></div>
                    </div>
                <?php endforeach; ?>

                <div class="summary-totals">
                    <div class="summary-row">
                        <span>Subtotal</span>
                        <span>NRs <?php echo number_format($subtotal, 2); ?></span>
                    </div>
                    <div class="summary-row">
                        <span>Shipping</span>
                        <span>Free Delivery</span>
                    </div>
                    <div class="summary-row">
                        <span>Discount (10%)</span>
                        <span>- NRs <?php echo number_format($discount, 2); ?></span>
                    </div>
                    <div class="summary-row total">
                        <span>Total Payable</span>
                        <span>NRs <?php echo number_format($final_amount, 2); ?></span>
                    </div>
                </div>
            </div>
        </aside>
    </div>
</div>

<script>
    const options = document.querySelectorAll('.method-option');
    const walletFields = document.getElementById('walletFields');
    const cardFields = document.getElementById('cardFields');
    const codFields = document.getElementById('codFields');
    const walletHint = document.getElementById('walletHint');
    const payButton = document.getElementById('payButton');
    const failButton = document.getElementById('failButton');
    const amountText = <?php echo json_encode(number_format($final_amount, 2)); ?>;

    function updateMethodUI() {
        const checked = document.querySelector('input[name="payment_method"]:checked');
        if (!checked) return;
        const method = checked.value;

        options.forEach(opt => {
            opt.classList.toggle('active', opt.dataset.method === method);
        });

        walletFields.classList.toggle('visible', method === 'eSewa' || method === 'Khalti');
        cardFields.classList.toggle('visible', method === 'Card');
        codFields.classList.toggle('visible', method === 'COD');

        if (method === 'eSewa' || method === 'Khalti') {
            walletHint.textContent = 'Simulation only — enter any fake ' + method + ' ID/phone and 4+ digit demo PIN.';
        }

        if (method === 'COD') {
            payButton.innerHTML = '<i class="fas fa-check-circle"></i> Confirm COD Order (NRs ' + amountText + ')';
            failButton.style.display = 'none';
        } else {
            payButton.innerHTML = '<i class="fas fa-lock"></i> Pay NRs ' + amountText + ' (Simulate ' + method + ')';
            failButton.style.display = 'inline-flex';
        }
    }

    options.forEach(opt => {
        opt.addEventListener('change', updateMethodUI);
    });
    updateMethodUI();
</script>
</body>
</html>
