<?php
include("header.php");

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
if ($hasCategoriesTable && $hasCategoryCol) {
    $resCats = $conn->query("SELECT category_id, name FROM categories ORDER BY name ASC");
    if ($resCats) {
        $categories = $resCats->fetch_all(MYSQLI_ASSOC);
    }
}

$searchTerm = trim($_GET['search'] ?? '');
$selectedCategory = $_GET['category'] ?? '';
$priceOrder = $_GET['price'] ?? '';
$sortBy = $_GET['sort'] ?? '';

$catSelect = ($hasCategoriesTable && $hasCategoryCol) ? "C.name AS category_name" : "NULL AS category_name";
$catJoin = ($hasCategoriesTable && $hasCategoryCol) ? "LEFT JOIN categories C ON P.category_id = C.category_id" : "";

$sql = "SELECT P.*, $catSelect FROM product P $catJoin WHERE 1=1";
$types = '';
$params = [];

if ($hasStatusCol) {
    $sql .= " AND P.status = 'Approved'";
}

if ($searchTerm !== '') {
    $sql .= " AND UPPER(P.name) LIKE UPPER(?)";
    $types .= 's';
    $params[] = '%' . $searchTerm . '%';
}

if ($hasCategoriesTable && $hasCategoryCol && $selectedCategory !== '' && ctype_digit($selectedCategory)) {
    $sql .= " AND P.category_id = ?";
    $types .= 'i';
    $params[] = (int) $selectedCategory;
}

if ($priceOrder === 'high_to_low') {
    $sql .= " ORDER BY P.price DESC";
} elseif ($priceOrder === 'low_to_high') {
    $sql .= " ORDER BY P.price ASC";
} elseif ($sortBy === 'name_asc') {
    $sql .= " ORDER BY P.name ASC";
} elseif ($sortBy === 'name_desc') {
    $sql .= " ORDER BY P.name DESC";
} else {
    $sql .= " ORDER BY P.id DESC";
}

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$qry = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product page</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.2/css/all.min.css">
    <link rel="stylesheet" href="../css/productpage.css">
</head>
<body bgcolor="#D7E5CA">

<div class="banner" style="background-image: url('../images/bg2.jpg'); background-repeat: no-repeat; background-size: cover;"></div>

<form action="" method="GET" class="rectangle">
    <div class="search-bar">
        <input type="text" name="search" placeholder="Search..." value="<?php echo htmlspecialchars($searchTerm); ?>">
        <button type="submit"><i class="fas fa-search"></i></button>
    </div>

    <div class="dropdowns">
        <?php if ($hasCategoriesTable && $hasCategoryCol): ?>
            <div class="dropdown">
                <label for="category">Category</label>
                <select id="category" name="category" onchange="this.form.submit()">
                    <option value="">All</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo (int) $cat['category_id']; ?>" <?php echo $selectedCategory === (string) $cat['category_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($cat['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <div class="dropdown">
            <label for="price">Price</label>
            <select id="price" name="price" onchange="this.form.submit()">
                <option value="">Select</option>
                <option value="high_to_low" <?php echo $priceOrder === 'high_to_low' ? 'selected' : ''; ?>>High to Low</option>
                <option value="low_to_high" <?php echo $priceOrder === 'low_to_high' ? 'selected' : ''; ?>>Low to High</option>
            </select>
        </div>

        <div class="dropdown">
            <label for="sort">Sort by</label>
            <select id="sort" name="sort" onchange="this.form.submit()">
                <option value="">Select</option>
                <option value="name_asc" <?php echo $sortBy === 'name_asc' ? 'selected' : ''; ?>>Name A-Z</option>
                <option value="name_desc" <?php echo $sortBy === 'name_desc' ? 'selected' : ''; ?>>Name Z-A</option>
            </select>
        </div>
    </div>
</form>

<div class="product-container mb-8">
<?php
if ($qry->num_rows === 0) {
    echo "<p style='padding: 40px; font-size: 1.6rem; color: #333;'>No products found.</p>";
}
while ($row = $qry->fetch_assoc()) {
    $id = (int) $row['id'];
    $name = htmlspecialchars($row['name']);
    $price = htmlspecialchars($row['price']);
    $image = htmlspecialchars($row['image']);
    $categoryName = htmlspecialchars($row['category_name'] ?? '');

    echo "<div class='product' style='background-color: #EEEDEB'>";
    echo "<a href='product_details.php?product_id=$id'>";
    echo "<img src='$image' alt='$name'>";
    echo "</a>";
    echo "<div class='details'>";
    echo "<a href='product_details.php?product_id=$id'><p class='name'>$name</p></a>";
    if ($categoryName !== '') {
        echo "<p class='category'>$categoryName</p>";
    }
    echo "<p class='price'>NRs. $price</p>";
    echo "<form method='post' action='add_to_cart.php'>";
    echo "<div class='buttons'>";
    echo "<input type='hidden' name='product_id' value='$id'>";
    echo "<input type='hidden' name='product_name' value='$name'>";
    echo "<input type='hidden' name='product_price' value='$price'>";
    echo "<input type='hidden' name='product_image' value='$image'>";
    echo "<button type='submit' name='add_to_cart' class='add-to-cart-button'>Add to Cart</button>";
    echo "</div>";
    echo "</form>";
    echo "</div>";
    echo "</div>";
}
$stmt->close();
?>
</div>

</body>
</html>
