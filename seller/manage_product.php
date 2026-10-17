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

$stmt_role = $conn->prepare("SELECT role FROM users WHERE userid = ? LIMIT 1");
$stmt_role->bind_param("i", $seller_id);
$stmt_role->execute();
$seller_row = $stmt_role->get_result()->fetch_assoc();
$stmt_role->close();

if (!$seller_row || strtolower($seller_row['role']) !== 'seller') {
    header("Location: ../user/index.php");
    exit();
}

if (isset($_POST['delete_product'], $_POST['product_id'])) {
    $product_id = (int) $_POST['product_id'];

    $sql_delete = "DELETE FROM product WHERE id = ? AND seller_id = ?";
    $stmt_delete = $conn->prepare($sql_delete);
    $stmt_delete->bind_param("ii", $product_id, $seller_id);
    $stmt_delete->execute();
    $stmt_delete->close();

    header("Location: manage_product.php");
    exit();
}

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

$catSelect = ($hasCategoriesTable && $hasCategoryCol) ? "C.name AS category_name" : "NULL AS category_name";
$catJoin = ($hasCategoriesTable && $hasCategoryCol) ? "LEFT JOIN categories C ON P.category_id = C.category_id" : "";
$statusSelect = $hasStatusCol ? "P.status" : "'Approved' AS status";

$sql_select = "SELECT P.*, $catSelect, $statusSelect FROM product P $catJoin WHERE P.seller_id = ? ORDER BY P.id DESC";
$stmt = $conn->prepare($sql_select);
$stmt->bind_param("i", $seller_id);
$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <title>Manage Products</title>
    <link rel="stylesheet" href="../css/manage_product.css">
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
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h3>Manage Products</h3>
            <a href="add_product.php" class="btn btn-success">Add New Product</a>
        </div>
        <table class="table table-bordered bg-white">
            <tr>
                <th>Image</th>
                <th>Name</th>
                <?php if ($hasCategoriesTable && $hasCategoryCol): ?>
                    <th>Category</th>
                <?php endif; ?>
                <th>Price</th>
                <th>Description</th>
                <?php if ($hasStatusCol): ?>
                    <th>Status</th>
                <?php endif; ?>
                <th>Action</th>
            </tr>
            <?php while ($row = $result->fetch_assoc()) {
                $statusVal = $row['status'] ?? 'Approved';
                $statusClass = strtolower($statusVal);
            ?>
            <tr>
                <td><img src="<?php echo htmlspecialchars($row['image']); ?>" width="60" alt="<?php echo htmlspecialchars($row['name']); ?>"></td>
                <td><?php echo htmlspecialchars($row['name']); ?></td>
                <?php if ($hasCategoriesTable && $hasCategoryCol): ?>
                    <td><?php echo htmlspecialchars($row['category_name'] ?? 'Uncategorized'); ?></td>
                <?php endif; ?>
                <td><?php echo htmlspecialchars($row['price']); ?></td>
                <td><?php echo htmlspecialchars($row['description']); ?></td>
                <?php if ($hasStatusCol): ?>
                    <td><span class="status-badge status-<?php echo htmlspecialchars($statusClass); ?>"><?php echo htmlspecialchars($statusVal); ?></span></td>
                <?php endif; ?>
                <td>
                    <div class="d-flex" style="gap: 6px; align-items: center;">
                        <a href="edit_product.php?id=<?php echo (int) $row['id']; ?>" class="btn btn-primary btn-sm">Edit</a>
                        <form method="POST" onsubmit="return confirm('Delete this product?');">
                            <input type="hidden" name="product_id" value="<?php echo (int) $row['id']; ?>">
                            <button type="submit" name="delete_product" class="btn btn-danger btn-sm">Delete</button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php } ?>
        </table>
    </div>
</div>

</body>
</html>
