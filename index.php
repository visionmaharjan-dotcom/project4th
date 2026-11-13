<?php
session_start();

$isAdmin = isset($_SESSION['admin_id'], $_SESSION['adminname']);
$isLoggedIn = $isAdmin || isset($_SESSION['username']);
$displayName = $isAdmin ? $_SESSION['adminname'] : ($_SESSION['username'] ?? '');
$dashboardUrl = 'admin/signin_up.php';
$dashboardLabel = 'Login';

if ($isAdmin) {
    $dashboardUrl = 'admin/admin.php';
    $dashboardLabel = 'Admin Panel';
} elseif ($isLoggedIn) {
    if (isset($_SESSION['seller_id'])) {
        $dashboardUrl = 'seller/seller_dashboard.php';
        $dashboardLabel = 'Dashboard';
    } else {
        $dashboardUrl = 'user/index.php';
        $dashboardLabel = 'Shop';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AgroMart - Smart Agriculture &amp; Irrigation</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.2/css/all.min.css">
    <link rel="stylesheet" href="css/index.css">
</head>
<body>

<!-- header section starts -->
<header>
    <a href="#home" class="logo"><i class="fas fa-seedling"></i>AgroMart</a>

    <nav class="navbar">
        <ul>
            <li><a href="#home">Home</a></li>
            <li><a href="#about">About</a></li>
            <li><a href="#service">Service</a></li>
            <li><a href="#products">Products</a></li>
            <?php if ($isLoggedIn): ?>
                <li class="dropdown">
                    <a href="<?php echo $dashboardUrl; ?>" class="dropbtn">
                        <i class="fa fa-user"></i> <?php echo htmlspecialchars($displayName); ?>
                    </a>
                    <div class="dropdown-content">
                        <?php if ($isAdmin): ?>
                            <a href="admin/admin.php"><i class="fa fa-tachometer-alt"></i> Dashboard</a>
                            <a href="admin/admin_products.php"><i class="fa fa-box-open"></i> Products</a>
                            <a href="admin/admin_categories.php"><i class="fa fa-tags"></i> Categories</a>
                            <a href="admin/admin_orders.php"><i class="fa fa-shopping-bag"></i> Orders</a>
                            <a href="admin/admin_users.php"><i class="fa fa-users"></i> Users</a>
                        <?php elseif (isset($_SESSION['seller_id'])): ?>
                            <a href="seller/seller_dashboard.php"><i class="fa fa-tachometer-alt"></i> Dashboard</a>
                            <a href="seller/add_product.php"><i class="fa fa-plus"></i> Add Product</a>
                            <a href="seller/manage_product.php"><i class="fa fa-box"></i> Manage Products</a>
                            <a href="seller/orders.php"><i class="fa fa-shopping-bag"></i> Orders</a>
                        <?php else: ?>
                            <a href="user/index.php"><i class="fa fa-home"></i> Home</a>
                            <a href="user/product_page.php"><i class="fa fa-store"></i> Products</a>
                            <a href="user/cart.php"><i class="fa fa-shopping-cart"></i> Cart</a>
                            <a href="user/my_order.php"><i class="fa fa-receipt"></i> My Orders</a>
                            <a href="user/account.php"><i class="fa fa-user"></i> Account</a>
                        <?php endif; ?>
                        <a href="admin/logout.php"><i class="fa fa-sign-out-alt"></i> Logout</a>
                    </div>
                </li>
            <?php else: ?>
                <li><a href="admin/signin_up.php" class="nav-btn">Login</a></li>
                <li><a href="admin/signup.php" class="nav-btn nav-btn-solid">Sign Up</a></li>
            <?php endif; ?>
        </ul>
    </nav>

    <div class="fas fa-bars" aria-label="Toggle menu"></div>
</header>
<!-- header section ends -->

<!-- home section starts -->
<section class="home" id="home">
    <div class="content">
        <h1>AgroMart</h1>
        <p>Digital agriculture is a lifeline for the planet, but also for your pocket.</p>
        <div class="hero-actions">
            <a href="#products" class="btn btn-filled">explore products</a>
            <?php if ($isLoggedIn): ?>
                <a href="<?php echo $dashboardUrl; ?>" class="btn">go to <?php echo strtolower($dashboardLabel); ?></a>
            <?php else: ?>
                <a href="admin/signup.php" class="btn">get started</a>
            <?php endif; ?>
        </div>
    </div>
</section>
<!-- home section ends -->

<!-- about section starts -->
<section class="about" id="about">
    <h1 class="heading"><i class="fas fa-quote-left"></i> about us <i class="fas fa-quote-right"></i></h1>

    <div class="row">
        <div class="image">
            <img src="images/1.jpg.jpg" alt="Smart irrigation technology in action">
        </div>

        <div class="content">
            <h3>Why choose us?</h3>
            <p>Our innovative technology guarantees accurate watering. Eco-friendly methods and water conservation are our top priorities, helping farmers save water, reduce costs, and grow healthier crops.</p>
            <a href="#service" class="btn">learn more</a>
        </div>
    </div>

    <div class="box-container">
        <div class="box">
            <i class="fas fa-users"></i>
            <h3>1000+</h3>
            <p>optimization</p>
        </div>

        <div class="box">
            <i class="fas fa-tree"></i>
            <h3>1300+</h3>
            <p>conservation</p>
        </div>

        <div class="box">
            <i class="fas fa-water"></i>
            <h3>450+</h3>
            <p>sustainability</p>
        </div>

        <div class="box">
            <i class="fas fa-seedling"></i>
            <h3>850+</h3>
            <p>growth</p>
        </div>
    </div>
</section>
<!-- about section ends -->

<!-- service section starts -->
<section class="service" id="service">
    <h1 class="heading"><i class="fas fa-quote-left"></i> our services <i class="fas fa-quote-right"></i></h1>

    <div class="box-container">
        <div class="box">
            <i class="fas fa-tree"></i>
            <h3>customized irrigation plans</h3>
            <p>Development of personalized watering schedules based on soil, plant, and climate data.</p>
        </div>

        <div class="box">
            <i class="fas fa-hand-holding-water"></i>
            <h3>system monitoring and maintenance</h3>
            <p>Regular check-ups and maintenance to ensure optimal performance.</p>
        </div>

        <div class="box">
            <i class="fas fa-water"></i>
            <h3>data analysis and reporting</h3>
            <p>Real-time data tracking and detailed reports on water usage and system efficiency.</p>
        </div>

        <div class="box">
            <i class="fas fa-handshake"></i>
            <h3>expert consultation and support</h3>
            <p>Ongoing support and guidance from our team of irrigation specialists.</p>
        </div>
    </div>
</section>
<!-- service section ends -->

<!-- featured products section starts -->
<section class="project" id="products">
    <h1 class="heading"><i class="fas fa-quote-left"></i> price of the item <i class="fas fa-quote-right"></i></h1>
    <p class="section-subtitle">Hover over any item to preview its price, or sign in to browse the full catalog and place an order.</p>

    <div class="box-container">
        <div class="box">
            <img src="images/1.png.jpeg" alt="AgroMart irrigation product">
            <div class="icons">
                <a style="--i:1;" href="<?php echo $isLoggedIn ? 'user/product_page.php' : 'admin/signin_up.php'; ?>">Rs 4,500 NPR</a>
            </div>
        </div>

        <div class="box">
            <img src="images/2.png.png" alt="AgroMart irrigation product">
            <div class="icons">
                <a style="--i:1;" href="<?php echo $isLoggedIn ? 'user/product_page.php' : 'admin/signin_up.php'; ?>">Rs 224.00 NPR</a>
            </div>
        </div>

        <div class="box">
            <img src="images/3.jpg" alt="AgroMart irrigation product">
            <div class="icons">
                <a style="--i:1;" href="<?php echo $isLoggedIn ? 'user/product_page.php' : 'admin/signin_up.php'; ?>">Rs 4,090.00 NPR</a>
            </div>
        </div>

        <div class="box">
            <img src="images/3.jpg.jpg" alt="AgroMart irrigation product">
            <div class="icons">
                <a style="--i:1;" href="<?php echo $isLoggedIn ? 'user/product_page.php' : 'admin/signin_up.php'; ?>">Rs 350 NPR each</a>
            </div>
        </div>

        <div class="box">
            <img src="images/4.jpg.jpg" alt="AgroMart irrigation product">
            <div class="icons">
                <a style="--i:1;" href="<?php echo $isLoggedIn ? 'user/product_page.php' : 'admin/signin_up.php'; ?>">Rs 4,300.00 NPR</a>
            </div>
        </div>

        <div class="box">
            <img src="images/6.jpg.jpg" alt="AgroMart irrigation product">
            <div class="icons">
                <a style="--i:1;" href="<?php echo $isLoggedIn ? 'user/product_page.php' : 'admin/signin_up.php'; ?>">Rs 450.00 NPR</a>
            </div>
        </div>
    </div>

    <div class="cta-wrap">
        <a href="<?php echo $isLoggedIn ? 'user/product_page.php' : 'admin/signin_up.php'; ?>" class="btn btn-light">
            <?php echo $isLoggedIn ? 'browse all products' : 'login to shop all products'; ?>
        </a>
    </div>
</section>
<!-- featured products section ends -->

<!-- call to action strip starts -->
<section class="cta-strip">
    <h2>Ready to Grow Green With Us?</h2>
    <p>Create an AgroMart account to shop smart irrigation tools and farm equipment, or join as a seller to list your own products.</p>
    <div class="cta-actions">
        <a href="admin/signup.php" class="btn btn-filled">create account</a>
        <a href="admin/signin_up.php" class="btn">sign in</a>
    </div>
</section>
<!-- call to action strip ends -->

<!-- footer section starts -->
<section class="footer">
    <div class="box-container">
        <div class="box">
            <a href="#home" class="logo"><i class="fas fa-seedling"></i>AgroMart</a>
            <p>"Conserve water, reduce costs, and nurture healthier plants. Grow green with us!"</p>
        </div>

        <div class="box">
            <h3 class="share">quick links</h3>
            <a href="#home">home</a>
            <a href="#about">about</a>
            <a href="#service">service</a>
            <a href="#products">products</a>
            <a href="admin/signin_up.php">login</a>
            <a href="admin/signup.php">sign up</a>
        </div>

        <div class="box">
            <h3 class="letter">email</h3>
            <form action="#home" onsubmit="event.preventDefault(); alert('Thanks for subscribing to AgroMart updates!'); this.reset();">
                <input type="email" placeholder="enter your email" required>
                <button type="submit" class="fas fa-paper-plane" aria-label="Subscribe"></button>
            </form>
        </div>
    </div>

    <div class="credit">&copy; 2026 <span>AgroMart</span>. All rights reserved.</div>
</section>
<!-- footer section ends -->

<script>
    const menu = document.querySelector('.fa-bars');
    const navbar = document.querySelector('.navbar');

    if (menu && navbar) {
        menu.addEventListener('click', function () {
            menu.classList.toggle('fa-times');
            navbar.classList.toggle('nav-toggle');
        });

        window.addEventListener('scroll', () => {
            menu.classList.remove('fa-times');
            navbar.classList.remove('nav-toggle');
        });
    }
</script>
</body>
</html>
