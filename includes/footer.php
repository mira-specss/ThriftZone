<?php
/**
 * includes/footer.php
 * Shared footer. Include at the bottom of every page before </body>.
 */
?>
<footer class="site-footer">
    <div class="container footer-inner">
        <div class="footer-brand">
            <img src="/assets/img/logo.png" alt="ThriftZone" class="footer-logo">
            <p class="footer-tagline">Belanja preloved, hemat & berkelanjutan.</p>
        </div>

        <div class="footer-links">
            <h4>Kategori</h4>
            <ul>
                <li><a href="/category.php?id=1">Fashion</a></li>
                <li><a href="/category.php?id=2">Entertainment</a></li>
                <li><a href="/category.php?id=3">Utilities</a></li>
                <li><a href="/category.php?id=4">Collectibles</a></li>
                <li><a href="/category.php?id=5">Other</a></li>
            </ul>
        </div>

        <div class="footer-links">
            <h4>Akun</h4>
            <ul>
                <?php if (isset($_SESSION['user_id'])): ?>
                    <li><a href="/wardrobe.php">Digital Wardrobe &amp; Eco-Impact</a></li>
                    <li><a href="/orders.php">Pesanan Saya</a></li>
                    <li><a href="/wishlist.php">Wishlist</a></li>
                    <li><a href="/sell.php">Titip Jual (Consignment)</a></li>
                    <?php if (!empty($isAdminQc)): ?>
                        <li><a href="/qc_dashboard.php">Dashboard Admin QC</a></li>
                        <li><a href="/admin_orders.php">Kelola Pesanan (Order Hub)</a></li>
                    <?php endif; ?>
                    <li><a href="/logout.php">Keluar</a></li>
                <?php else: ?>
                    <li><a href="/login.php">Masuk</a></li>
                    <li><a href="/register.php">Daftar</a></li>
                <?php endif; ?>
            </ul>
        </div>

        <div class="footer-links">
            <h4>ThriftZone</h4>
            <ul>
                <li><a href="/">Beranda</a></li>
                <li><a href="/cart.php">Keranjang</a></li>
            </ul>
        </div>
    </div>

    <div class="footer-bottom">
        <p>&copy; <?= date('Y') ?> ThriftZone. Platform preloved terverifikasi QC untuk ekonomi sirkular.</p>
    </div>
</footer>

<!-- Mobile nav toggle script -->
<script>
(function() {
    const btn = document.getElementById('hamburgerBtn');
    const nav = document.getElementById('mobileNav');
    if (btn && nav) {
        btn.addEventListener('click', function() {
            const isOpen = !nav.hidden;
            nav.hidden = isOpen;
            btn.setAttribute('aria-expanded', String(!isOpen));
        });
    }
})();
</script>

<!-- Main JS -->
<script src="/assets/js/main.js"></script>
</body>
</html>

