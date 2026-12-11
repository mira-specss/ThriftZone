<?php
/**
 * index.php – ThriftZone Landing Page
 * Shows a randomised grid of up to 12 recent LISTED & available items with QC Grade badges.
 */

session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/v2_helpers.php';

$pageTitle = 'Beranda';

// Fetch the latest 40 available LISTED items, then shuffle and show 12
try {
    $db   = getDB();
    $stmt = $db->query(
        "SELECT i.*, c.name AS category_name,
                g.assigned_grade, g.total_score
         FROM items i
         JOIN categories c ON c.id = i.category_id
         LEFT JOIN item_qc_gradings g ON g.item_id = i.id
         WHERE i.is_sold = 0
           AND i.consignment_status = 'LISTED'
         ORDER BY i.created_at DESC
         LIMIT 40"
    );
    $items = $stmt->fetchAll();
    shuffle($items);
    $items = array_slice($items, 0, 12);
} catch (PDOException $e) {
    $items = [];
}

include __DIR__ . '/includes/header.php';
?>

<main>
    <!-- Hero banner -->
    <section class="hero">
        <div class="container">
            <h1>Belanja Preloved, <span style="color:var(--color-teal-light)">Terverifikasi QC &amp; Sirkular</span></h1>
            <p>Setiap barang dikurasi di Gudang QC ThriftZone lengkap dengan Official Grade S/A/B/C, Defect Pinpointing transparan, dan Eco-Impact Meter.</p>
            <div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap;">
                <a href="/category.php?id=1" class="btn btn-primary">Jelajahi Barang</a>
                <?php if (!isset($_SESSION['user_id'])): ?>
                    <a href="/register.php" class="btn btn-secondary" style="background:rgba(255,255,255,.1);color:#fff;border-color:rgba(255,255,255,.4);">Daftar Gratis</a>
                <?php else: ?>
                    <a href="/sell.php" class="btn btn-secondary" style="background:rgba(255,255,255,.1);color:#fff;border-color:rgba(255,255,255,.4);">Titip Jual (Consignment)</a>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <div class="container page-wrap">

        <!-- Flash messages -->
        <?php if (!empty($_SESSION['flash'])): ?>
            <div class="alert alert-<?= htmlspecialchars($_SESSION['flash']['type']) ?>">
                <i class="bi bi-info-circle"></i>
                <?= htmlspecialchars($_SESSION['flash']['message']) ?>
            </div>
            <?php unset($_SESSION['flash']); ?>
        <?php endif; ?>

        <h2 class="section-title"><i class="bi bi-lightning-charge-fill" style="color:var(--color-amber)"></i> Barang Terbaru Lolos QC</h2>

        <?php if (empty($items)): ?>
            <div class="empty-state">
                <i class="bi bi-box-open"></i>
                <h3>Belum ada barang tayang</h3>
                <p>Import <code>database.sql</code> &amp; <code>migration_v2_consignment.sql</code>, atau titip jual barangmu untuk diverifikasi QC!</p>
                <a href="/sell.php" class="btn btn-primary mt-2">Titip Jual Sekarang</a>
            </div>
        <?php else: ?>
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
                                <?php if ($gMeta): ?>
                                    <span class="grade-pill <?= $gMeta['class'] ?>"><?= htmlspecialchars($gMeta['short']) ?></span>
                                <?php else: ?>
                                    <span class="badge-condition"><?= htmlspecialchars($item['condition']) ?></span>
                                <?php endif; ?>
                                <span><?= htmlspecialchars($item['category_name']) ?></span>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>

            <div style="text-align:center;margin-top:32px;">
                <a href="/category.php?id=1" class="btn btn-outline">Lihat Semua Barang</a>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
