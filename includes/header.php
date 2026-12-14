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

// Count cart, wishlist, unread chats, QC queue, Admin order queue & current user role
$cartCount         = 0;
$wishlistCount     = 0;
$unreadChatCount   = 0;
$qcQueueCount      = 0;
$pendingOrderCount = 0;
$currentUser       = null;
$isAdminQc         = false;

if (isset($_SESSION['user_id'])) {
    try {
        $db = getDB();

        $currentUser     = getCurrentUser($db);
        $isAdminQc       = ($currentUser && ($currentUser['role'] ?? 'member') === 'admin_qc');
        $unreadChatCount = getUnreadMessageCount($db, (int) $_SESSION['user_id']);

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
                        OR (status = 'Pending Payment' AND payment_proof IS NOT NULL)
                        OR dispute_status = 'OPEN')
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
                placeholder="Cari barang preloved atau toko/penjual…"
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
                <?php
                    $navUserName  = $currentUser['name'] ?? ($_SESSION['user_name'] ?? 'Akun');
                    $navShortName = explode(' ', trim($navUserName))[0];
                    if (mb_strlen($navShortName) > 12) {
                        $navShortName = mb_substr($navShortName, 0, 12) . '…';
                    }
                    $navAvatar    = $currentUser['avatar'] ?? null;
                    $navInitials  = getUserInitials($navUserName);
                    $adminTotalQ  = $isAdminQc ? ($qcQueueCount + $pendingOrderCount) : 0;
                ?>

                <!-- Sell / Consign CTA -->
                <a href="/sell.php" class="nav-btn btn-sell" title="Titip Jual (Consignment)">
                    <i class="bi bi-plus-circle"></i>
                    <span class="nav-label">Jual</span>
                </a>

                <!-- Direct Chat -->
                <a href="/chat.php" class="nav-icon-link" title="Pesan / Chat Penjual">
                    <i class="bi bi-chat-dots"></i>
                    <?php if ($unreadChatCount > 0): ?>
                        <span class="badge"><?= $unreadChatCount ?></span>
                    <?php endif; ?>
                    <span class="nav-label">Chat</span>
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

                <!-- Profile Avatar Dropdown -->
                <div class="profile-menu-wrap" id="profileMenuWrap">
                    <button
                        type="button"
                        class="profile-trigger-btn"
                        id="profileMenuBtn"
                        aria-expanded="false"
                        aria-haspopup="true"
                        title="Profil & Menu Akun"
                    >
                        <span class="nav-avatar-circle">
                            <?php if (!empty($navAvatar)): ?>
                                <img
                                    src="/<?= htmlspecialchars($navAvatar) ?>"
                                    alt="<?= htmlspecialchars($navUserName) ?>"
                                    onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                >
                                <span style="display:none;"><?= htmlspecialchars($navInitials) ?></span>
                            <?php else: ?>
                                <span><?= htmlspecialchars($navInitials) ?></span>
                            <?php endif; ?>
                        </span>
                        <span class="profile-trigger-name"><?= htmlspecialchars($navShortName) ?></span>
                        <i class="bi bi-chevron-down profile-trigger-caret"></i>
                        <?php if ($adminTotalQ > 0): ?>
                            <span class="badge profile-trigger-badge" title="<?= $adminTotalQ ?> antrean Admin aktif"><?= $adminTotalQ ?></span>
                        <?php endif; ?>
                    </button>

                    <div class="profile-dropdown" id="profileDropdown" hidden>
                        <a href="/profile.php" class="profile-dropdown-header">
                            <span class="nav-avatar-circle" style="width:38px;height:38px;font-size:13px;">
                                <?php if (!empty($navAvatar)): ?>
                                    <img
                                        src="/<?= htmlspecialchars($navAvatar) ?>"
                                        alt="<?= htmlspecialchars($navUserName) ?>"
                                        onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                    >
                                    <span style="display:none;"><?= htmlspecialchars($navInitials) ?></span>
                                <?php else: ?>
                                    <span><?= htmlspecialchars($navInitials) ?></span>
                                <?php endif; ?>
                            </span>
                            <div style="min-width:0;flex:1;">
                                <div class="dropdown-user-name"><?= htmlspecialchars($navUserName) ?></div>
                                <div class="dropdown-user-sub">
                                    <?= htmlspecialchars($currentUser['eco_level'] ?? 'Eco Starter') ?>
                                    <?= $isAdminQc ? ' · Admin QC' : '' ?>
                                </div>
                            </div>
                        </a>

                        <div class="profile-dropdown-divider"></div>

                        <a href="/profile.php" class="profile-dropdown-item">
                            <i class="bi bi-person-circle"></i> Profil &amp; Jualan Saya
                        </a>
                        <a href="/chat.php" class="profile-dropdown-item">
                            <i class="bi bi-chat-dots"></i> Pesan / Chat
                            <?php if ($unreadChatCount > 0): ?>
                                <span class="dropdown-pill"><?= $unreadChatCount ?></span>
                            <?php endif; ?>
                        </a>
                        <a href="/orders.php" class="profile-dropdown-item">
                            <i class="bi bi-box-seam"></i> Pesanan Saya
                        </a>
                        <a href="/wardrobe.php" class="profile-dropdown-item">
                            <i class="bi bi-recycle"></i> Digital Wardrobe &amp; Wallet
                        </a>
                        <a href="/profile.php?tab=settings" class="profile-dropdown-item">
                            <i class="bi bi-sliders"></i> Pengaturan Profil
                        </a>

                        <?php if ($isAdminQc): ?>
                            <div class="profile-dropdown-divider"></div>
                            <div class="profile-dropdown-section">Admin Workspace</div>
                            <a href="/profile.php?tab=admin" class="profile-dropdown-item">
                                <i class="bi bi-speedometer2"></i> Panel Admin (Ringkasan)
                            </a>
                            <a href="/qc_dashboard.php" class="profile-dropdown-item">
                                <i class="bi bi-shield-check"></i> QC Warehouse Hub
                                <?php if ($qcQueueCount > 0): ?>
                                    <span class="dropdown-pill"><?= $qcQueueCount ?></span>
                                <?php endif; ?>
                            </a>
                            <a href="/admin_orders.php" class="profile-dropdown-item">
                                <i class="bi bi-truck"></i> Order &amp; Payout Hub
                                <?php if ($pendingOrderCount > 0): ?>
                                    <span class="dropdown-pill"><?= $pendingOrderCount ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endif; ?>

                        <div class="profile-dropdown-divider"></div>
                        <a href="/logout.php" class="profile-dropdown-item dropdown-logout">
                            <i class="bi bi-box-arrow-right"></i> Keluar
                        </a>
                    </div>
                </div>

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
            <a href="/profile.php"><i class="bi bi-person-circle"></i> Profil &amp; Jualan Saya</a>
            <a href="/profile.php?tab=settings"><i class="bi bi-sliders"></i> Pengaturan Profil</a>
            <a href="/sell.php"><i class="bi bi-plus-circle"></i> Titip Jual (Consignment)</a>
            <a href="/chat.php"><i class="bi bi-chat-dots"></i> Pesan / Chat <?= $unreadChatCount > 0 ? "($unreadChatCount)" : '' ?></a>
            <a href="/wishlist.php"><i class="bi bi-heart"></i> Wishlist <?= $wishlistCount > 0 ? "($wishlistCount)" : '' ?></a>
            <a href="/cart.php"><i class="bi bi-bag"></i> Keranjang <?= $cartCount > 0 ? "($cartCount)" : '' ?></a>
            <a href="/orders.php"><i class="bi bi-box-seam"></i> Pesanan Saya</a>
            <a href="/wardrobe.php"><i class="bi bi-recycle"></i> Digital Wardrobe &amp; Wallet</a>
            <?php if ($isAdminQc): ?>
                <a href="/profile.php?tab=admin"><i class="bi bi-speedometer2"></i> Panel Admin (Ringkasan)</a>
                <a href="/qc_dashboard.php"><i class="bi bi-shield-check"></i> QC Warehouse Hub <?= $qcQueueCount > 0 ? "($qcQueueCount)" : '' ?></a>
                <a href="/admin_orders.php"><i class="bi bi-truck"></i> Order &amp; Payout Hub <?= $pendingOrderCount > 0 ? "($pendingOrderCount)" : '' ?></a>
            <?php endif; ?>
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

