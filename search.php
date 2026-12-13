<?php
/**
 * search.php – Unified search for LISTED preloved items AND Seller Stores / User Profiles
 * (PostgreSQL 15 ILIKE).
 */

session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/v2_helpers.php';

$pageTitle = 'Cari Barang & Toko';
$query     = trim((string) ($_GET['q'] ?? ''));
$type      = trim((string) ($_GET['type'] ?? 'all'));
if (!in_array($type, ['all', 'items', 'profiles'], true)) {
    $type = 'all';
}

$items    = [];
$profiles = [];
$viewerId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;

if ($query !== '') {
    try {
        $db   = getDB();
        $like = '%' . $query . '%';

        // 1. Search matching Seller Stores / User Profiles (public fields only)
        $profStmt = $db->prepare(
            "SELECT u.id, u.name, u.avatar, u.bio, u.city, u.role, u.eco_level,
                    u.eco_co2_saved_kg, u.created_at,
                    COUNT(i.id) FILTER (WHERE i.consignment_status = 'LISTED' AND i.is_sold = 0) AS listed_cnt,
                    COUNT(i.id) FILTER (WHERE i.consignment_status = 'SOLD' OR i.is_sold = 1)    AS sold_cnt
             FROM users u
             LEFT JOIN items i ON i.user_id = u.id
             WHERE u.name ILIKE ?
                OR COALESCE(u.city, '') ILIKE ?
                OR COALESCE(u.bio, '') ILIKE ?
             GROUP BY u.id
             ORDER BY listed_cnt DESC, u.created_at DESC
             LIMIT 24"
        );
        $profStmt->execute([$like, $like, $like]);
        $profiles = $profStmt->fetchAll();

        // 2. Search matching LISTED items (title, description, subtype, asset_uid, category, or seller name)
        $itemStmt = $db->prepare(
            'SELECT i.id, i.title, i.price, i.photo, i."condition", i.is_sold,
                    i.asset_uid, i.cycle_count, i.subtype, c.name AS category_name,
                    u.name AS seller_name,
                    g.assigned_grade, g.total_score
             FROM items i
             JOIN categories c ON c.id = i.category_id
             JOIN users u ON u.id = i.user_id
             LEFT JOIN item_qc_gradings g ON g.item_id = i.id
             WHERE i.consignment_status = \'LISTED\'
               AND (
                    i.title ILIKE ?
                 OR COALESCE(i.description, \'\') ILIKE ?
                 OR COALESCE(i.subtype, \'\') ILIKE ?
                 OR i.asset_uid ILIKE ?
                 OR c.name ILIKE ?
                 OR u.name ILIKE ?
               )
             ORDER BY i.created_at DESC
             LIMIT 60'
        );
        $itemStmt->execute([$like, $like, $like, $like, $like, $like]);
        $items = $itemStmt->fetchAll();
    } catch (PDOException $e) {
        $items    = [];
        $profiles = [];
    }
}

$totalResults = count($items) + count($profiles);
$showProfiles = ($type === 'all' || $type === 'profiles');
$showItems    = ($type === 'all' || $type === 'items');

include __DIR__ . '/includes/header.php';
?>

<main>
<div class="container page-wrap">

    <h1 class="section-title">
        <i class="bi bi-search" style="color:var(--color-teal)"></i>
        <?php if ($query !== ''): ?>
            Hasil pencarian untuk: "<?= htmlspecialchars($query) ?>"
        <?php else: ?>
            Cari Barang Preloved &amp; Toko Penjual
        <?php endif; ?>
    </h1>

    <?php if ($query === ''): ?>
        <div class="alert alert-info">
            <i class="bi bi-info-circle"></i>
            Masukkan kata kunci judul barang, merek, kategori, Asset UID, atau <strong>nama toko / profil penjual</strong> di kotak pencarian di atas.
        </div>
    <?php else: ?>
        <!-- Result Type Tabs -->
        <div class="qc-tabs mb-3">
            <a href="/search.php?q=<?= urlencode($query) ?>&type=all" class="qc-tab <?= $type === 'all' ? 'active' : '' ?>">
                Semua (<?= $totalResults ?>)
            </a>
            <a href="/search.php?q=<?= urlencode($query) ?>&type=items" class="qc-tab <?= $type === 'items' ? 'active' : '' ?>">
                <i class="bi bi-bag"></i> Barang (<?= count($items) ?>)
            </a>
            <a href="/search.php?q=<?= urlencode($query) ?>&type=profiles" class="qc-tab <?= $type === 'profiles' ? 'active' : '' ?>">
                <i class="bi bi-shop"></i> Toko &amp; Profil (<?= count($profiles) ?>)
            </a>
        </div>

        <?php if ($totalResults === 0): ?>
            <div class="empty-state">
                <i class="bi bi-search"></i>
                <h3>Tidak ada barang atau toko yang cocok</h3>
                <p>Coba kata kunci yang lebih singkat atau jelajahi kategori barang yang sudah lolos QC.</p>
                <a href="/" class="btn btn-primary mt-2">Kembali ke Beranda</a>
            </div>
        <?php else: ?>

            <!-- Matching Seller Stores / Profiles -->
            <?php if ($showProfiles && !empty($profiles)): ?>
                <section class="mb-3" style="margin-bottom:32px;">
                    <h2 style="font-size:17px;font-weight:700;color:var(--color-navy);margin-bottom:14px;">
                        <i class="bi bi-shop" style="color:var(--color-teal);"></i>
                        Toko &amp; Profil Penjual (<?= count($profiles) ?>)
                    </h2>

                    <div class="seller-search-grid">
                        <?php foreach ($profiles as $prof): ?>
                            <div class="seller-search-card">
                                <div class="seller-search-top">
                                    <a href="/profile.php?id=<?= (int) $prof['id'] ?>" class="profile-avatar-md" style="width:54px;height:54px;text-decoration:none;">
                                        <?php if (!empty($prof['avatar'])): ?>
                                            <img
                                                src="/<?= htmlspecialchars($prof['avatar']) ?>"
                                                alt="<?= htmlspecialchars($prof['name']) ?>"
                                                onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                            >
                                            <span class="avatar-initials" style="display:none;font-size:18px;"><?= htmlspecialchars(getUserInitials($prof['name'])) ?></span>
                                        <?php else: ?>
                                            <span class="avatar-initials" style="font-size:18px;"><?= htmlspecialchars(getUserInitials($prof['name'])) ?></span>
                                        <?php endif; ?>
                                    </a>
                                    <div style="flex:1;min-width:0;">
                                        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                            <a href="/profile.php?id=<?= (int) $prof['id'] ?>" style="font-weight:700;font-size:15px;color:var(--color-navy);text-decoration:none;">
                                                <?= htmlspecialchars($prof['name']) ?>
                                            </a>
                                            <?php if ($prof['role'] === 'admin_qc'): ?>
                                                <span class="profile-role-pill role-admin" style="font-size:10px;padding:1px 7px;">Official Curator</span>
                                            <?php endif; ?>
                                        </div>
                                        <div style="font-size:12px;color:var(--color-gray);margin-top:2px;">
                                            <?php if (!empty($prof['city'])): ?>
                                                <i class="bi bi-geo-alt-fill" style="color:var(--color-teal);"></i> <?= htmlspecialchars($prof['city']) ?> &bull;
                                            <?php endif; ?>
                                            <span><?= htmlspecialchars($prof['eco_level']) ?></span>
                                        </div>
                                    </div>
                                </div>

                                <?php if (!empty($prof['bio'])): ?>
                                    <p class="seller-search-bio"><?= htmlspecialchars(mb_strimwidth($prof['bio'], 0, 110, '…')) ?></p>
                                <?php endif; ?>

                                <div class="seller-search-stats">
                                    <span><strong><?= (int) $prof['listed_cnt'] ?></strong> tayang</span>
                                    <span>&bull;</span>
                                    <span><strong><?= (int) $prof['sold_cnt'] ?></strong> terjual</span>
                                    <span>&bull;</span>
                                    <span><strong><?= number_format((float) $prof['eco_co2_saved_kg'], 1) ?> kg</strong> CO₂</span>
                                </div>

                                <div class="seller-search-actions">
                                    <a href="/profile.php?id=<?= (int) $prof['id'] ?>" class="btn btn-primary btn-sm" style="flex:1;">
                                        <i class="bi bi-shop"></i> Kunjungi Profil
                                    </a>
                                    <?php if ($viewerId !== (int) $prof['id']): ?>
                                        <a href="/chat.php?to=<?= (int) $prof['id'] ?>" class="btn btn-secondary btn-sm">
                                            <i class="bi bi-chat-dots"></i> Chat
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php elseif ($type === 'profiles'): ?>
                <div class="empty-state">
                    <i class="bi bi-shop"></i>
                    <h3>Toko atau profil tidak ditemukan</h3>
                    <p>Tidak ada akun dengan nama, kota, atau bio "<?= htmlspecialchars($query) ?>".</p>
                </div>
            <?php endif; ?>

            <!-- Matching Listed Items -->
            <?php if ($showItems && !empty($items)): ?>
                <section>
                    <h2 style="font-size:17px;font-weight:700;color:var(--color-navy);margin-bottom:14px;">
                        <i class="bi bi-bag-check" style="color:var(--color-teal);"></i>
                        Barang Preloved Lolos QC (<?= count($items) ?>)
                    </h2>

                    <div class="items-grid">
                        <?php foreach ($items as $item): ?>
                            <?php $gMeta = !empty($item['assigned_grade']) ? getGradeMeta($item['assigned_grade']) : null; ?>
                            <a href="/item.php?id=<?= $item['id'] ?>" class="item-card">
                                <div class="item-card-img-wrap">
                                    <img
                                        src="/<?= htmlspecialchars($item['photo']) ?>"
                                        alt="<?= htmlspecialchars($item['title']) ?>"
                                        class="item-card-img"
                                        onerror="this.onerror=null; this.src='/assets/img/sample/placeholder.svg';"
                                    >
                                    <?php if ($gMeta): ?>
                                        <span class="card-grade-float <?= $gMeta['class'] ?>"><?= htmlspecialchars($gMeta['short']) ?></span>
                                    <?php endif; ?>
                                    <?php if ((int) ($item['cycle_count'] ?? 1) > 1): ?>
                                        <span class="card-cycle-float"><i class="bi bi-recycle"></i> C<?= (int) $item['cycle_count'] ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="item-card-body">
                                    <div class="item-card-title"><?= htmlspecialchars($item['title']) ?></div>
                                    <div class="item-card-price">Rp<?= number_format($item['price'], 0, ',', '.') ?></div>
                                    <div class="item-card-meta">
                                        <?php if ($item['is_sold']): ?>
                                            <span class="badge-sold">Terjual</span>
                                        <?php elseif ($gMeta): ?>
                                            <span class="grade-pill <?= $gMeta['class'] ?>"><?= htmlspecialchars($gMeta['short']) ?></span>
                                        <?php else: ?>
                                            <span class="badge-condition"><?= htmlspecialchars($item['condition']) ?></span>
                                        <?php endif; ?>
                                        <span><?= htmlspecialchars($item['subtype'] ?: $item['category_name']) ?></span>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php elseif ($type === 'items'): ?>
                <div class="empty-state">
                    <i class="bi bi-bag-x"></i>
                    <h3>Barang tidak ditemukan</h3>
                    <p>Tidak ada barang lolos QC untuk kata kunci "<?= htmlspecialchars($query) ?>".</p>
                </div>
            <?php endif; ?>

        <?php endif; ?>
    <?php endif; ?>

</div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
