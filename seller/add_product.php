<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include("../admin/connection.php");

if (!isset($_SESSION['username']) || !isset($_SESSION['seller_id'])) {
    header("Location: ../admin/signin_up.php");
    exit();
}

$seller_id = (int) $_SESSION['seller_id'];

// Verify seller role before handling POST
$stmt_role = $conn->prepare("SELECT role FROM users WHERE userid = ? LIMIT 1");
$stmt_role->bind_param("i", $seller_id);
$stmt_role->execute();
$seller_row = $stmt_role->get_result()->fetch_assoc();
$stmt_role->close();

if (!$seller_row || strtolower($seller_row['role']) !== 'seller') {
    header("Location: ../user/index.php");
    exit();
}

// Check whether admin migration schema columns exist
$hasCategoriesTable = false;
$hasCategoryCol = false;
$hasStatusCol = false;

$resCheck = $conn->query("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'categories' LIMIT 1");
if ($resCheck && $resCheck->num_rows > 0) {
    $hasCategoriesTable = true;
}
$resCheck = $conn->query("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'product' AND column_name = 'category_id' LIMIT 1");
if ($resCheck && $resCheck->num_rows > 0) {
    $hasCategoryCol = true;
}
$resCheck = $conn->query("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'product' AND column_name = 'status' LIMIT 1");
if ($resCheck && $resCheck->num_rows > 0) {
    $hasStatusCol = true;
}

$categories = [];
if ($hasCategoriesTable) {
    $resCats = $conn->query("SELECT category_id, name FROM categories ORDER BY name ASC");
    if ($resCats) {
        $categories = $resCats->fetch_all(MYSQLI_ASSOC);
    }
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST['name'] ?? '');
    $price = (int) ($_POST['price'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $rawCategoryId = $_POST['category_id'] ?? '';
    $categoryId = $rawCategoryId !== '' ? (int) $rawCategoryId : null;
    $image = "";

    if ($name === '' || $price <= 0 || $description === '') {
        $error = "Please provide a valid product name, price, and description.";
    } elseif (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        $error = "Please upload a valid product image.";
    } else {
        $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true)) {
            $error = "Only JPG, JPEG, PNG, WEBP, and GIF images are allowed.";
        } elseif ($_FILES['image']['size'] > 5 * 1024 * 1024) {
            $error = "Image size must be 5 MB or less.";
        } else {
            $filename = 'prod_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $image = "../images/" . $filename;
            if (!move_uploaded_file($_FILES['image']['tmp_name'], $image)) {
                $error = "Failed to save uploaded image.";
            }
        }
    }

    if ($error === "") {
        if ($hasCategoryCol && $hasStatusCol) {
            $status = 'Pending';
            $stmt_insert = $conn->prepare("INSERT INTO product (name, price, image, description, seller_id, category_id, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt_insert->bind_param("sissiis", $name, $price, $image, $description, $seller_id, $categoryId, $status);
        } elseif ($hasStatusCol) {
            $status = 'Pending';
            $stmt_insert = $conn->prepare("INSERT INTO product (name, price, image, description, seller_id, status) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt_insert->bind_param("sissis", $name, $price, $image, $description, $seller_id, $status);
        } else {
            $stmt_insert = $conn->prepare("INSERT INTO product (name, price, image, description, seller_id) VALUES (?, ?, ?, ?, ?)");
            $stmt_insert->bind_param("sissi", $name, $price, $image, $description, $seller_id);
        }

        if ($stmt_insert->execute()) {
            $msg = $hasStatusCol
                ? 'Product submitted successfully and is pending admin verification.'
                : 'Product added successfully.';
            echo "<script>alert(" . json_encode($msg) . "); window.location.href = 'manage_product.php';</script>";
            exit();
        } else {
            $error = "Error adding product: " . $stmt_insert->error;
        }
        $stmt_insert->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <title>Add Product</title>
    <link rel="stylesheet" href="../css/seller.css">
    <style>
        body {
            background-color: #D7E5CA;
        }
    </style>
</head>
<body>

<?php include 'seller_header.php'; ?>

<br><br><br><br>

<div class="main__content">
    <div class="container">
        <div class="row">
            <div class="col-md-8 offset-md-2">
                <div class="card">
                    <div class="card-header">
                        Add New Product
                    </div>
                    <div class="card-body">
                        <?php if ($error !== ""): ?>
                            <div style="background:#fdecea;color:#842029;border:1px solid #f5c2c7;padding:10px 14px;border-radius:6px;margin-bottom:15px;">
                                <?php echo htmlspecialchars($error); ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($hasStatusCol): ?>
                            <p style="font-size:14px;color:#46544c;margin-top:0;margin-bottom:15px;">
                                New products are submitted with status <strong>Pending</strong> and appear in the store once verified by an Admin.
                            </p>
                        <?php endif; ?>
                        <form action="" method="POST" enctype="multipart/form-data">
                            <div class="mb-3">
                                <label class="form-label">Product Name</label>
                                <input type="text" name="name" class="form-control" required>
                            </div>
                            <?php if ($hasCategoriesTable && $hasCategoryCol): ?>
                            <div class="mb-3">
                                <label class="form-label">Category</label>
                                <select name="category_id" class="form-select">
                                    <option value="">Select Category</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?php echo (int) $cat['category_id']; ?>">
                                            <?php echo htmlspecialchars($cat['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?php endif; ?>
                            <div class="mb-3">
                                <label class="form-label">Price (NRs)</label>
                                <input type="number" name="price" class="form-control" min="1" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Description</label>
                                <textarea name="description" class="form-control" rows="4" required></textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Product Image</label>
                                <input type="file" name="image" class="form-control" accept=".jpg,.jpeg,.png,.webp,.gif" required>
                            </div>
                            <button type="submit" class="btn btn-success">Add Product</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

</body>
</html>
