
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['username'])) {
    header("Location: ../index.php");
    exit();
}
include("header.php");

?>

<div class="fas fa-bars"></div>

</header>

<!-- header section ends -->

<!-- home section starts  -->

<section class="home" id="home" style="background-image: url('../images/2.jpg.jpg'); background-repeat: no-repeat; background-size: cover;">

<div class="content" >

    <h1>AgroMart</h1>
    <p>Digital agriculture is a lifeline for the planet, but also for your pocket</p>
  

</div>

</section>

<!-- home section ends -->

<!-- about section starts  -->

<section class="about" id="about">

<h1 class="heading"> <i class="fas fa-quote-left"></i> about us <i class="fas fa-quote-right"></i> </h1>

<div class="row">

    <div class="image">
        <img src="../images/1.jpg.jpg" alt="">
    </div>

    <div class="content">
        <h3>Why choose us?</h3>
        <p> Our innovative technology guarantees accurate watering. Eco-friendly methods and water conservation are our top priorities.</p>
        <a href="#"><button class="btn">learn more</button></a>
    </div>

</div>

<div class="box-container">

    <div class="box">
        <i class="fas fa-users"></i>
        <h3>1000+</h3>
        <p>Optimization</p>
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


<!-- service section starts  -->

<section class="service" id="service">

<h1 class="heading"> <i class="fas fa-quote-left"></i> our services <i class="fas fa-quote-right"></i> </h1>

<div class="box-container">


    <div class="box">
        <i class="fas fa-tree"></i>
        <h3>customized irrigation plans</h3>
        <p>Development of personalized watering schedules based on soil, plant, and climate data.</p>
    </div>

    <div class="box">
        <i class="fas fa-hand-holding-water"></i>
        <h3>system monitoring and maintainance</h3>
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

<!-- project section starts  -->

<section class="project" id="project">

<h1 class="heading"> <i class="fas fa-quote-left"></i> Price of the Item<i class="fas fa-quote-right"></i> </h1>

<div class="box-container">

    <div class="box">
        <img src="../images/1.png.jpeg" alt="">
        <div class="icons">
            <a style="--i:1;" href="#">Rs4,500 NPR</a>

        </div>
    </div>

    <div class="box">
        <img src="../images/2.png.png" alt="">
        <div class="icons">
            <a style="--i:1;" href="#" class=>Rs224.00 NPR</a>
        </div>
    </div>

    <div class="box">
        <img src="../images/3.jpg" alt="">
        <div class="icons">
            <a style="--i:1;" href="#" class=>Rs4090.00 NPR</a>
        </div>
    </div>

    <div class="box">
        <img src="../images/3.jpg.jpg" alt="">
        <div class="icons">
            <a style="--i:1;" href="#" class=>Rs350 NPR each</a>
        </div>
    </div>

    <div class="box">
        <img src="../images/4.jpg.jpg" alt="">
        <div class="icons">
            <a style="--i:1;" href="#" >RS4,300.00 NPR</a>
        </div>
    </div>

    <div class="box">
        <img src="../images/6.jpg.jpg" alt="">
        <div class="icons">
            <a style="--i:1;" href="#" class=>RS450.00 NPR</a>
        </div>
    </div>

</div>

</section>

<!-- project section ends -->


<!-- footer section starts  -->

<section class="footer">

<div class="box-container">

    <div class="box">
        <a href="#" class="logo"><i class="fas fa-AgroMart"></i>AgroMart</a>
        <p>"Conserve water, reduce costs, and nurture healthier plants. Grow green with us!"</p>
    </div>

    <div class="box">
        <h3 class="share">share</h3>
        <a href="#">facebook</a>
        <a href="#">twitter</a>
        <a href="#">instagram</a>
        <a href="#">github</a>
    </div>

    <div class="box">
        <h3 class="letter">email</h3>
        <form action="">
            <input type="email" placeholder="enter your email">
            <button type="submit" class="fas fa-paper-plane"></button>
        </form>
    </div>

</div>

</section>

<!-- footer section ends -->

<!-- custom js file link  -->
<script src="main.js"></script>
<script type="text/javascript" src="//code.jquery.com/jquery-1.11.0.min.js"></script>
<script type="text/javascript" src="//code.jquery.com/jquery-migrate-1.2.1.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/slick-carousel/1.9.0/slick.min.js" charset="utf-8"></script>
<script src="script.js"></script>
</body>
</html>