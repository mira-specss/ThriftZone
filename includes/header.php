<?php
/**
 * includes/header.php
 * Shared header: logo, search bar, navigation icons, category bar.
 * Include at the top of every page.
 *
 * Required before including this file:
 *   session_start() must already be called.
 *   $pageTitle (string) – used for <title>.
 */

require_once __DIR__ . '/v2_helpers.php';

// Count cart, wishlist, QC queue, Admin order queue & current user role
$cartCount         = 0;
$wishlistCount     = 0;
$qcQueueCount      = 0;
$pendingOrderCount = 0;
$currentUser       = null;
$isAdminQc         = false;

if (isset($_SESSION['user_id'])) {
    try {
        $db = getDB();

        $currentUser = getCurrentUser($db);
        $isAdminQc   = ($currentUser && ($currentUser['role'] ?? 'member') === 'admin_qc');

        $stmt = $db->prepare('SELECT COUNT(*) FROM cart_items WHERE user_id = ?');
        $stmt->execute([$_SESSION['user_id']]);
        $cartCount = (int) $stmt->fetchColumn();

        $stmt = $db->prepare('SELECT COUNT(*) FROM wishlist WHERE user_id = ?');
        $stmt->execute([$_SESSION['user_id']]);
        $wishlistCount = (int) $stmt->fetchColumn();

        if ($isAdminQc) {
            $qcQueueCount = (int) $db->query(
                "SELECT COUNT(*) FROM items WHERE consignment_status IN ('PENDING_INBOUND', 'IN_QC')"
            )->fetchColumn();
            $pendingOrderCount = (int) $db->query(
                "SELECT
                    (SELECT COUNT(*) FROM orders WHERE status IN ('Paid', 'Packed')
                        OR (status = 'Pending Payment' AND payment_proof IS NOT NULL))
                    +
                    (SELECT COUNT(*) FROM seller_withdrawals WHERE withdrawal_status = 'PENDING')"
            )->fetchColumn();
        }
    } catch (PDOException $e) {
        // Silently ignore – badges simply show 0
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'ThriftZone') ?> | ThriftZone</title>

    <!-- Favicon -->
    <link rel="icon" type="image/png" href="/assets/img/logo.png">

    <!-- Google Fonts: Poppins -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- Main stylesheet -->
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>

<!-- ===== TOP HEADER ===== -->
<header class="site-header">
    <div class="header-inner container">

        <!-- Logo -->
        <a href="/" class="header-logo" aria-label="ThriftZone Home">
            <img src="/assets/img/logo.png" alt="ThriftZone Logo" class="logo-img">
        </a>

        <!-- Search bar -->
        <form class="search-form" action="/search.php" method="GET" role="search">
            <input
                type="search"
                name="q"
                class="search-input"
                placeholder="Cari barang preloved…"
                value="<?= htmlspecialchars($_GET['q'] ?? '') ?>"
                aria-label="Search items"
            >
            <button type="submit" class="search-btn" aria-label="Search">
                <i class="bi bi-search"></i>
            </button>
        </form>

        <!-- Right-side nav icons -->
        <nav class="header-nav" aria-label="User navigation">

            <?php if (isset($_SESSION['user_id'])): ?>
                <?php if ($isAdminQc): ?>
                <!-- Admin QC Dashboard -->
                <a href="/qc_dashboard.php" class="nav-icon-link nav-qc-link" title="Dashboard Admin QC">
                    <i class="bi bi-shield-check"></i>
                    <?php if ($qcQueueCount > 0): ?>
                        <span class="badge"><?= $qcQueueCount ?></span>
                    <?php endif; ?>
                    <span class="nav-label">QC Hub</span>
                </a>
                <!-- Admin Order Fulfillment Hub -->
                <a href="/admin_orders.php" class="nav-icon-link nav-qc-link" title="Kelola Pesanan Masuk">
                    <i class="bi bi-truck"></i>
                    <?php if ($pendingOrderCount > 0): ?>
                        <span class="badge"><?= $pendingOrderCount ?></span>
                    <?php endif; ?>
                    <span class="nav-label">Order Hub</span>
                </a>
                <?php endif; ?>

                <!-- Sell / Consign button -->
                <a href="/sell.php" class="nav-btn btn-sell" title="Titip Jual (Consignment)">
                    <i class="bi bi-plus-circle"></i>
                    <span class="nav-label">Jual</span>
                </a>

                <!-- Digital Wardrobe & Eco-Impact -->
                <a href="/wardrobe.php" class="nav-icon-link" title="Digital Wardrobe & Eco-Impact">
                    <i class="bi bi-recycle"></i>
                    <span class="nav-label">Wardrobe</span>
                </a>

                <!-- Wishlist -->
                <a href="/wishlist.php" class="nav-icon-link" title="Wishlist">
                    <i class="bi bi-heart"></i>
                    <?php if ($wishlistCount > 0): ?>
                        <span class="badge"><?= $wishlistCount ?></span>
                    <?php endif; ?>
                    <span class="nav-label">Wishlist</span>
                </a>

                <!-- Cart -->
                <a href="/cart.php" class="nav-icon-link" title="Keranjang">
                    <i class="bi bi-bag"></i>
                    <?php if ($cartCount > 0): ?>
                        <span class="badge"><?= $cartCount ?></span>
                    <?php endif; ?>
                    <span class="nav-label">Keranjang</span>
                </a>

                <!-- My Orders -->
                <a href="/orders.php" class="nav-icon-link" title="Pesanan Saya">
                    <i class="bi bi-box-seam"></i>
                    <span class="nav-label">Pesanan</span>
                </a>

                <!-- Logout -->
                <a href="/logout.php" class="nav-icon-link" title="Keluar">
                    <i class="bi bi-box-arrow-right"></i>
                    <span class="nav-label">Keluar</span>
                </a>

            <?php else: ?>
                <!-- Login / Register -->
                <a href="/login.php" class="nav-btn btn-login">Masuk</a>
                <a href="/register.php" class="nav-btn btn-register">Daftar</a>
            <?php endif; ?>
        </nav>

        <!-- Mobile hamburger (reveals nav on small screens) -->
        <button class="hamburger" id="hamburgerBtn" aria-label="Toggle menu" aria-expanded="false">
            <i class="bi bi-list"></i>
        </button>
    </div>

    <!-- Mobile nav drawer -->
    <div class="mobile-nav" id="mobileNav" hidden>
        <?php if (isset($_SESSION['user_id'])): ?>
            <?php if ($isAdminQc): ?>
                <a href="/qc_dashboard.php"><i class="bi bi-shield-check"></i> QC Warehouse Hub <?= $qcQueueCount > 0 ? "($qcQueueCount)" : '' ?></a>
                <a href="/admin_orders.php"><i class="bi bi-truck"></i> Admin Order Hub <?= $pendingOrderCount > 0 ? "($pendingOrderCount)" : '' ?></a>
            <?php endif; ?>
            <a href="/sell.php"><i class="bi bi-plus-circle"></i> Titip Jual (Consignment)</a>
            <a href="/wardrobe.php"><i class="bi bi-recycle"></i> Digital Wardrobe &amp; Eco-Impact</a>
            <a href="/wishlist.php"><i class="bi bi-heart"></i> Wishlist <?= $wishlistCount > 0 ? "($wishlistCount)" : '' ?></a>
            <a href="/cart.php"><i class="bi bi-bag"></i> Keranjang <?= $cartCount > 0 ? "($cartCount)" : '' ?></a>
            <a href="/orders.php"><i class="bi bi-box-seam"></i> Pesanan Saya</a>
            <a href="/logout.php"><i class="bi bi-box-arrow-right"></i> Keluar</a>
        <?php else: ?>
            <a href="/login.php"><i class="bi bi-person"></i> Masuk</a>
            <a href="/register.php"><i class="bi bi-person-plus"></i> Daftar</a>
        <?php endif; ?>
    </div>
</header>

<!-- ===== CATEGORY BAR ===== -->
<nav class="category-bar" aria-label="Product categories">
    <div class="container category-list">
        <?php
        // Load categories from DB for the bar
        try {
            $catDb = getDB();
            $cats  = $catDb->query('SELECT id, name, icon FROM categories ORDER BY id')->fetchAll();
            foreach ($cats as $cat):
                $active = (isset($_GET['id']) && (int)$_GET['id'] === (int)$cat['id']) ? ' active' : '';
        ?>
            <a href="/category.php?id=<?= $cat['id'] ?>"
               class="cat-link<?= $active ?>">
                <i class="bi <?= htmlspecialchars($cat['icon']) ?>"></i>
                <?= htmlspecialchars($cat['name']) ?>
            </a>
        <?php
            endforeach;
        } catch (PDOException $e) {
            // DB not ready yet – skip silently
        }
        ?>
    </div>
</nav>

