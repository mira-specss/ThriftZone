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
                <?php
                $footerCats = [];
                try {
                    if (function_exists('getDB')) {
                        $footerCats = getDB()->query('SELECT id, name FROM categories ORDER BY id')->fetchAll();
                    }
                } catch (Throwable $e) {
                    $footerCats = [];
                }
                if (empty($footerCats)) {
                    $footerCats = [
                        ['id' => 1, 'name' => 'Fashion'],
                        ['id' => 2, 'name' => 'Electronics & PC'],
                        ['id' => 3, 'name' => 'Home & Living'],
                        ['id' => 4, 'name' => 'Hobbies & Collectibles'],
                        ['id' => 5, 'name' => 'Sports & Outdoor'],
                        ['id' => 6, 'name' => 'Other'],
                    ];
                }
                foreach ($footerCats as $fCat):
                ?>
                    <li><a href="/category.php?id=<?= (int) $fCat['id'] ?>"><?= htmlspecialchars($fCat['name']) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>

        <div class="footer-links">
            <h4>Akun</h4>
            <ul>
                <?php if (isset($_SESSION['user_id'])): ?>
                    <li><a href="/profile.php">Profil &amp; Jualan Saya</a></li>
                    <li><a href="/chat.php">Pesan / Chat Penjual</a></li>
                    <li><a href="/wardrobe.php">Digital Wardrobe &amp; Wallet</a></li>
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

<!-- Mobile nav & Profile dropdown toggle script -->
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

    const pBtn  = document.getElementById('profileMenuBtn');
    const pMenu = document.getElementById('profileDropdown');
    const pWrap = document.getElementById('profileMenuWrap');
    if (pBtn && pMenu && pWrap) {
        function closeProfileMenu() {
            pMenu.hidden = true;
            pBtn.setAttribute('aria-expanded', 'false');
        }
        pBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            const willOpen = pMenu.hidden;
            pMenu.hidden = !willOpen;
            pBtn.setAttribute('aria-expanded', String(willOpen));
        });
        document.addEventListener('click', function(e) {
            if (!pWrap.contains(e.target)) {
                closeProfileMenu();
            }
        });
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeProfileMenu();
            }
        });
    }
})();
</script>

<!-- Main JS -->
<script src="/assets/js/main.js"></script>
</body>
</html>

