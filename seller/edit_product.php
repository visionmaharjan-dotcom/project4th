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

// Verify seller role
$stmt_role = $conn->prepare("SELECT role FROM users WHERE userid = ? LIMIT 1");
$stmt_role->bind_param("i", $seller_id);
$stmt_role->execute();
$seller_row = $stmt_role->get_result()->fetch_assoc();
$stmt_role->close();

if (!$seller_row || strtolower($seller_row['role']) !== 'seller') {
    header("Location: ../user/index.php");
    exit();
}

$product_id = (int) ($_GET['id'] ?? $_POST['product_id'] ?? 0);
if ($product_id <= 0) {
    header("Location: manage_product.php");
    exit();
}

// Check whether optional migration columns exist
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

// Fetch existing product owned by this seller
$stmt = $conn->prepare("SELECT * FROM product WHERE id = ? AND seller_id = ? LIMIT 1");
$stmt->bind_param("ii", $product_id, $seller_id);
$stmt->execute();
$product = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$product) {
    echo "<script>alert('Product not found or you do not have permission to edit it.'); window.location.href = 'manage_product.php';</script>";
    exit();
}

$categories = [];
if ($hasCategoriesTable && $hasCategoryCol) {
    $resCats = $conn->query("SELECT category_id, name FROM categories ORDER BY name ASC");
    if ($resCats) {
        $categories = $resCats->fetch_all(MYSQLI_ASSOC);
    }
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_product'])) {
    $name = trim($_POST['name'] ?? '');
    $price = (int) ($_POST['price'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $rawCategoryId = $_POST['category_id'] ?? '';
    $categoryId = $rawCategoryId !== '' ? (int) $rawCategoryId : null;
    $image = $product['image'];

    if ($name === '' || $price <= 0 || $description === '') {
        $error = "Please provide a valid product name, price, and description.";
    } elseif (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            $error = "Error uploading the new image. Please try again.";
        } else {
            $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExts, true)) {
                $error = "Only JPG, JPEG, PNG, WEBP, and GIF images are allowed.";
            } elseif ($_FILES['image']['size'] > 5 * 1024 * 1024) {
                $error = "Image size must be 5 MB or less.";
            } else {
                $filename = 'prod_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                $newImage = "../images/" . $filename;
                if (move_uploaded_file($_FILES['image']['tmp_name'], $newImage)) {
                    $image = $newImage;
                } else {
                    $error = "Failed to save uploaded image.";
                }
            }
        }
    }

    if ($error === "") {
        if ($hasCategoryCol) {
            if ($categoryId === null) {
                $stmt_update = $conn->prepare("UPDATE product SET name = ?, price = ?, image = ?, description = ?, category_id = NULL WHERE id = ? AND seller_id = ?");
                $stmt_update->bind_param("sissii", $name, $price, $image, $description, $product_id, $seller_id);
            } else {
                $stmt_update = $conn->prepare("UPDATE product SET name = ?, price = ?, image = ?, description = ?, category_id = ? WHERE id = ? AND seller_id = ?");
                $stmt_update->bind_param("sissiii", $name, $price, $image, $description, $categoryId, $product_id, $seller_id);
            }
        } else {
            $stmt_update = $conn->prepare("UPDATE product SET name = ?, price = ?, image = ?, description = ? WHERE id = ? AND seller_id = ?");
            $stmt_update->bind_param("sissii", $name, $price, $image, $description, $product_id, $seller_id);
        }

        if ($stmt_update->execute()) {
            $stmt_update->close();
            echo "<script>alert('Product updated successfully.'); window.location.href = 'manage_product.php';</script>";
            exit();
        } else {
            $error = "Error updating product: " . $stmt_update->error;
            $stmt_update->close();
        }
    }

    // Keep submitted values in form on error
    $product['name'] = $name;
    $product['price'] = $price;
    $product['description'] = $description;
    if ($hasCategoryCol) {
        $product['category_id'] = $categoryId;
    }
}
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <title>Edit Product</title>
    <link rel="stylesheet" href="../css/seller.css">
    <style>
        body {
            background-color: #D7E5CA;
        }
        .current-img-preview {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 10px;
        }
        .current-img-preview img {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 6px;
            border: 1px solid #ccc;
            background: #fff;
        }
        .status-pill {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }
        .status-pending { background: #fef5e4; color: #9c6210; }
        .status-approved { background: #e6f4ec; color: #146c43; }
        .status-rejected { background: #fdecea; color: #a52834; }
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
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span>Edit Product #<?php echo (int) $product['id']; ?></span>
                        <?php if ($hasStatusCol):
                            $st = $product['status'] ?? 'Pending';
                        ?>
                            <span class="status-pill status-<?php echo htmlspecialchars(strtolower($st)); ?>">
                                <?php echo htmlspecialchars($st); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <?php if ($error !== ""): ?>
                            <div style="background:#fdecea;color:#842029;border:1px solid #f5c2c7;padding:10px 14px;border-radius:6px;margin-bottom:15px;">
                                <?php echo htmlspecialchars($error); ?>
                            </div>
                        <?php endif; ?>

                        <form action="" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="product_id" value="<?php echo (int) $product['id']; ?>">

                            <div class="mb-3">
                                <label class="form-label">Product Name</label>
                                <input type="text" name="name" class="form-control" value="<?php echo htmlspecialchars($product['name']); ?>" required>
                            </div>

                            <?php if ($hasCategoriesTable && $hasCategoryCol): ?>
                            <div class="mb-3">
                                <label class="form-label">Category</label>
                                <select name="category_id" class="form-select">
                                    <option value="">Uncategorized</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?php echo (int) $cat['category_id']; ?>" <?php echo (int) ($product['category_id'] ?? 0) === (int) $cat['category_id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($cat['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?php endif; ?>

                            <div class="mb-3">
                                <label class="form-label">Price (NRs)</label>
                                <input type="number" name="price" class="form-control" min="1" value="<?php echo htmlspecialchars($product['price']); ?>" required>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Description</label>
                                <textarea name="description" class="form-control" rows="4" required><?php echo htmlspecialchars($product['description']); ?></textarea>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Product Image (leave empty to keep current image)</label>
                                <div class="current-img-preview">
                                    <img src="<?php echo htmlspecialchars($product['image']); ?>" alt="<?php echo htmlspecialchars($product['name']); ?>">
                                    <span style="font-size: 13px; color: #555;">Current image</span>
                                </div>
                                <input type="file" name="image" class="form-control" accept=".jpg,.jpeg,.png,.webp,.gif">
                            </div>

                            <div class="d-flex" style="gap: 10px;">
                                <button type="submit" name="update_product" class="btn btn-success">Save Changes</button>
                                <a href="manage_product.php" class="btn btn-secondary">Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

</body>
</html>
