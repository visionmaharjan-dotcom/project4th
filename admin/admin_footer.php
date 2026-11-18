</main>

<footer class="admin-footer">
    &copy; 2026 <strong>AgroMart</strong> Admin Management Panel &middot; Signed in as <?php echo admin_h($admin_username); ?>
</footer>

<script>
    const menuToggle = document.getElementById('adminMenuToggle');
    const adminNav = document.getElementById('adminNav');
    if (menuToggle && adminNav) {
        menuToggle.addEventListener('click', function () {
            adminNav.classList.toggle('open');
            const icon = menuToggle.querySelector('i');
            if (icon) {
                icon.classList.toggle('fa-bars');
                icon.classList.toggle('fa-times');
            }
        });
    }
</script>
</body>
</html>
