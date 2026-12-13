<?php
/**
 * item.php – Item detail page (V2).
 * Shows Official Condition Grading (S/A/B/C), actual QC measurements (cm),
 * interactive Defect Pinpointing on product photo, Digital Product Passport
 * (asset_uid & cycle_count), and Eco-Impact preview.
 * Publicly visible only for LISTED (and SOLD) items; non-LISTED items can only
 * be previewed by their Seller or an admin_qc inspector.
 */

session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/v2_helpers.php';

$itemId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

$item       = null;
$defectPins = [];
$ecoPreview = null;
$viewer     = null;

try {
    $db     = getDB();
    $viewer = getCurrentUser($db);

    $stmt = $db->prepare(
        'SELECT i.*, c.name AS category_name,
                u.name AS seller_name, u.avatar AS seller_avatar,
                u.city AS seller_city, u.eco_level AS seller_eco_level,
                g.color_score, g.stitching_score, g.stain_score, g.tag_completeness_score,
                g.total_score, g.assigned_grade, g.actual_width_cm, g.actual_length_cm,
                g.qc_summary, g.graded_at,
                qcu.name AS qc_inspector_name
         FROM items i
         JOIN categories c ON c.id = i.category_id
         JOIN users u ON u.id = i.user_id
         LEFT JOIN item_qc_gradings g ON g.item_id = i.id
         LEFT JOIN users qcu ON qcu.id = g.qc_by
         WHERE i.id = ?'
    );
    $stmt->execute([$itemId]);
    $item = $stmt->fetch() ?: null;

    if ($item) {
        $isOwner   = $viewer && ((int) $viewer['id'] === (int) $item['user_id']);
        $isAdminQc = $viewer && ($viewer['role'] === 'admin_qc');
        $isPublic  = in_array($item['consignment_status'], ['LISTED', 'SOLD'], true);

        if (!$isPublic && !$isOwner && !$isAdminQc) {
            $item = null;
        }
    }

    if ($item) {
        $pinStmt = $db->prepare(
            'SELECT id, coord_x, coord_y, defect_type, severity, description
             FROM item_defect_pins
             WHERE item_id = ?
             ORDER BY id ASC'
        );
        $pinStmt->execute([$itemId]);
        $defectPins = $pinStmt->fetchAll();

        $ecoPreview = getEcoBenchmark($db, (int) $item['category_id'], $item['subtype'], $item['title']);
    }
} catch (PDOException $e) {
    $item = null;
}

if (!$item) {
    http_response_code(404);
    $pageTitle = 'Barang tidak ditemukan';
    include __DIR__ . '/includes/header.php';
    echo '<div class="container page-wrap"><div class="empty-state"><i class="bi bi-exclamation-circle"></i><h3>Barang tidak ditemukan atau belum lolos QC</h3><p>Hanya barang berstatus <code>LISTED</code> yang ditampilkan pada katalog publik.</p><a href="/" class="btn btn-primary mt-2">Kembali ke Beranda</a></div></div>';
    include __DIR__ . '/includes/footer.php';
    exit;
}

$pageTitle    = $item['title'];
$hasGrading   = !empty($item['assigned_grade']);
$gradeMeta    = $hasGrading ? getGradeMeta($item['assigned_grade']) : null;
$consignMeta  = getConsignmentStatusMeta($item['consignment_status']);
$qcRubric     = getQcRubric((int) $item['category_id']);
$canPurchase  = ($item['consignment_status'] === 'LISTED' && (int) $item['is_sold'] === 0);

// Check if item is in wishlist (for logged-in users)
$wished = false;
if (isset($_SESSION['user_id'])) {
    try {
        $ws = $db->prepare('SELECT 1 FROM wishlist WHERE user_id = ? AND item_id = ?');
        $ws->execute([$_SESSION['user_id'], $itemId]);
        $wished = (bool) $ws->fetchColumn();
    } catch (PDOException $e) {}
}

include __DIR__ . '/includes/header.php';
?>

<main>
<div class="container">

    <?php if ($item['consignment_status'] !== 'LISTED' && $item['consignment_status'] !== 'SOLD'): ?>
        <div class="alert alert-warning mt-2">
            <i class="bi bi-shield-exclamation"></i>
            <span>
                <strong>Mode Preview Internal:</strong> Status barang ini adalah
                <span class="order-status <?= $consignMeta['class'] ?>" style="font-size:11px;padding:2px 8px;">
                    <?= htmlspecialchars($consignMeta['label']) ?>
                </span>
                dan belum tampil di katalog publik.
            </span>
        </div>
    <?php endif; ?>

<div class="item-detail-wrap">

    <!-- Left: Photo + Interactive Defect Pinpointing Viewer -->
    <div>
        <div class="defect-viewer-wrap" id="itemPhotoViewer">
            <img
                src="/<?= htmlspecialchars($item['photo']) ?>"
                alt="<?= htmlspecialchars($item['title']) ?>"
                class="item-detail-img"
                onerror="this.onerror=null; this.src='/assets/img/sample/placeholder.svg';"
            >

            <?php if (!empty($defectPins)): ?>
            <div class="defect-pins-overlay" id="itemPinsOverlay">
                <?php foreach ($defectPins as $idx => $pin): ?>
                    <?php $isMod = ($pin['severity'] === 'Moderate'); ?>
                    <button
                        type="button"
                        class="defect-pin-marker <?= $isMod ? 'pin-moderate' : 'pin-minor' ?>"
                        style="left: <?= htmlspecialchars((string) $pin['coord_x']) ?>%; top: <?= htmlspecialchars((string) $pin['coord_y']) ?>%;"
                        data-pin-index="<?= $idx ?>"
                        data-type="<?= htmlspecialchars($pin['defect_type']) ?>"
                        data-severity="<?= htmlspecialchars($pin['severity']) ?>"
                        data-desc="<?= htmlspecialchars($pin['description']) ?>"
                        data-x="<?= htmlspecialchars((string) $pin['coord_x']) ?>"
                        data-y="<?= htmlspecialchars((string) $pin['coord_y']) ?>"
                        aria-label="Titik cacat #<?= $idx + 1 ?>: <?= htmlspecialchars($pin['defect_type']) ?>"
                    ><?= $idx + 1 ?></button>
                <?php endforeach; ?>
            </div>

            <!-- Interactive Floating Tooltip -->
            <div class="defect-popover" id="defectPopover" hidden>
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:4px;">
                    <strong id="popTitle" style="font-size:13px;"></strong>
                    <span id="popSeverity" class="order-status" style="font-size:10px;padding:2px 7px;"></span>
                </div>
                <p id="popDesc" style="font-size:12px;color:var(--color-gray);margin:0;"></p>
            </div>
            <?php endif; ?>
        </div>

        <!-- Defect Pinpointing Legend Bar -->
        <?php if (!empty($defectPins)): ?>
            <div class="defect-legend-card mt-2">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:8px;flex-wrap:wrap;">
                    <strong style="font-size:14px;">
                        <i class="bi bi-crosshair" style="color:var(--color-danger)"></i>
                        Defect Pinpointing (<?= count($defectPins) ?> Titik Terverifikasi QC)
                    </strong>
                    <button type="button" id="togglePinsBtn" class="btn btn-secondary btn-sm" style="padding:4px 12px;font-size:12px;">
                        <i class="bi bi-eye-slash"></i> Sembunyikan Pin
                    </button>
                </div>
                <p class="text-muted" style="font-size:12px;margin-bottom:10px;">
                    Klik pin bernomor pada foto atau item di bawah untuk memeriksa transparansi kondisi barang.
                </p>
                <div class="defect-legend-list">
                    <?php foreach ($defectPins as $idx => $pin): ?>
                        <?php $isMod = ($pin['severity'] === 'Moderate'); ?>
                        <button type="button" class="defect-legend-item" data-pin-index="<?= $idx ?>">
                            <span class="pin-index-badge <?= $isMod ? 'pin-moderate' : 'pin-minor' ?>"><?= $idx + 1 ?></span>
                            <div style="text-align:left;flex:1;">
                                <div style="font-weight:600;font-size:13px;color:var(--color-navy);">
                                    <?= htmlspecialchars($pin['defect_type']) ?>
                                    <span style="font-weight:500;font-size:11px;color:<?= $isMod ? '#b91c1c' : '#b45309' ?>;">
                                        (<?= htmlspecialchars($pin['severity']) ?>)
                                    </span>
                                </div>
                                <div style="font-size:12px;color:var(--color-gray);"><?= htmlspecialchars($pin['description']) ?></div>
                            </div>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php elseif ($hasGrading): ?>
            <div class="alert alert-success mt-2" style="margin-bottom:0;">
                <i class="bi bi-patch-check-fill"></i>
                <span><strong>0 Titik Cacat:</strong> Barang ini lulus inspeksi fisik Gudang QC tanpa catatan defect minor/moderate.</span>
            </div>
        <?php endif; ?>
    </div>

    <!-- Right: Info, Official QC Grading, Passport & Actions -->
    <div class="item-detail-info">

        <!-- Category, Official Grade & Passport badges -->
        <div class="item-detail-meta" style="align-items:center;">
            <?php if ($gradeMeta): ?>
                <span class="grade-pill <?= $gradeMeta['class'] ?>" style="font-size:12px;padding:4px 12px;">
                    <i class="bi bi-patch-check-fill"></i> <?= htmlspecialchars($gradeMeta['label']) ?>
                </span>
            <?php else: ?>
                <span class="badge-condition"><?= htmlspecialchars($item['condition']) ?></span>
            <?php endif; ?>

            <?php if ($item['is_sold'] || $item['consignment_status'] === 'SOLD'): ?>
                <span class="badge-sold">Terjual</span>
            <?php endif; ?>

            <span class="badge-cycle">
                <i class="bi bi-recycle"></i> Cycle #<?= (int) ($item['cycle_count'] ?? 1) ?>
            </span>

            <span class="text-muted" style="font-size:13px;"><?= htmlspecialchars($item['category_name']) ?></span>
            <?php if ($item['subtype']): ?>
                <span class="text-muted" style="font-size:13px;">&bull; <?= htmlspecialchars($item['subtype']) ?></span>
            <?php endif; ?>
        </div>

        <h1 class="item-detail-title"><?= htmlspecialchars($item['title']) ?></h1>

        <div class="item-detail-price">Rp<?= number_format($item['price'], 0, ',', '.') ?></div>

        <!-- Digital Product Passport + Meta -->
        <div class="passport-meta-box">
            <span><i class="bi bi-qr-code"></i> Product Passport: <code><?= htmlspecialchars($item['asset_uid']) ?></code></span>
            <?php if ($hasGrading && (float) ($item['actual_width_cm'] ?? 0) > 0 && (float) ($item['actual_length_cm'] ?? 0) > 0): ?>
                <span>
                    <i class="bi bi-rulers" style="color:var(--color-teal)"></i>
                    Ukuran Aktual QC:
                    <strong style="color:var(--color-navy);">
                        Lebar <?= rtrim(rtrim((string) $item['actual_width_cm'], '0'), '.') ?> cm
                        &times;
                        Panjang <?= rtrim(rtrim((string) $item['actual_length_cm'], '0'), '.') ?> cm
                    </strong>
                </span>
            <?php endif; ?>
            <span class="item-detail-seller" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <span><i class="bi bi-shop"></i> Consignor (Seller):</span>
                <a href="/profile.php?id=<?= (int) $item['user_id'] ?>" class="seller-profile-link" title="Lihat profil &amp; etalase penjual">
                    <span class="seller-mini-avatar">
                        <?php if (!empty($item['seller_avatar'])): ?>
                            <img
                                src="/<?= htmlspecialchars($item['seller_avatar']) ?>"
                                alt="<?= htmlspecialchars($item['seller_name']) ?>"
                                onerror="this.style.display='none'; this.nextElementSibling.style.display='inline';"
                            >
                            <span style="display:none;"><?= htmlspecialchars(getUserInitials($item['seller_name'])) ?></span>
                        <?php else: ?>
                            <span><?= htmlspecialchars(getUserInitials($item['seller_name'])) ?></span>
                        <?php endif; ?>
                    </span>
                    <span><?= htmlspecialchars($item['seller_name']) ?></span>
                    <?php if (!empty($item['seller_city'])): ?>
                        <small style="font-weight:400;color:var(--color-gray);">&bull; <?= htmlspecialchars($item['seller_city']) ?></small>
                    <?php endif; ?>
                    <i class="bi bi-chevron-right" style="font-size:11px;color:var(--color-gray);"></i>
                </a>
                <?php if (!isset($_SESSION['user_id']) || (int) $_SESSION['user_id'] !== (int) $item['user_id']): ?>
                    <a href="/chat.php?to=<?= (int) $item['user_id'] ?>&item_id=<?= (int) $item['id'] ?>" class="btn btn-secondary btn-sm" style="padding:4px 12px;font-size:12px;">
                        <i class="bi bi-chat-dots"></i> Chat Penjual
                    </a>
                <?php endif; ?>
            </span>
        </div>

        <!-- Official Condition Grading Breakdown Card -->
        <?php if ($hasGrading): ?>
        <div class="qc-report-card">
            <div class="qc-report-header">
                <div>
                    <div style="font-size:12px;font-weight:700;color:var(--color-teal);text-transform:uppercase;letter-spacing:.4px;">
                        <i class="bi bi-shield-fill-check"></i> Laporan Official Condition Grading
                        <span class="qc-rubric-chip" style="text-transform:none;letter-spacing:0;"><?= htmlspecialchars($qcRubric['name']) ?></span>
                    </div>
                    <div style="font-size:12px;color:var(--color-gray);">
                        <?= htmlspecialchars($gradeMeta['desc']) ?>
                    </div>
                </div>
                <div class="qc-score-circle">
                    <span><?= (int) $item['total_score'] ?></span>
                    <small>/100</small>
                </div>
            </div>

            <div class="qc-bars-grid">
                <?php
                    $metrics = [
                        ['label' => $qcRubric['pillars_short'][0], 'val' => (int) $item['color_score']],
                        ['label' => $qcRubric['pillars_short'][1], 'val' => (int) $item['stitching_score']],
                        ['label' => $qcRubric['pillars_short'][2], 'val' => (int) $item['stain_score']],
                        ['label' => $qcRubric['pillars_short'][3], 'val' => (int) $item['tag_completeness_score']],
                    ];
                    foreach ($metrics as $m):
                        $pct = min(100, (int) round(($m['val'] / 25) * 100));
                ?>
                <div class="qc-bar-item">
                    <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:4px;">
                        <span><?= htmlspecialchars($m['label']) ?></span>
                        <strong><?= $m['val'] ?>/25</strong>
                    </div>
                    <div class="qc-bar-track">
                        <div class="qc-bar-fill" style="width:<?= $pct ?>%;"></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <?php if (!empty($item['qc_summary'])): ?>
                <div class="qc-summary-quote">
                    <i class="bi bi-quote"></i> <?= htmlspecialchars($item['qc_summary']) ?>
                </div>
            <?php endif; ?>

            <div style="font-size:11px;color:var(--color-gray);margin-top:8px;">
                Diverifikasi oleh <strong><?= htmlspecialchars($item['qc_inspector_name'] ?: 'Admin QC ThriftZone') ?></strong>
                <?php if (!empty($item['graded_at'])): ?>
                    pada <?= date('d M Y, H:i', strtotime($item['graded_at'])) ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Eco-Impact Preview Banner -->
        <?php if ($ecoPreview): ?>
        <div class="eco-preview-pill">
            <i class="bi bi-globe-asia-australia"></i>
            <div>
                <strong>Dampak Sirkular Pembelian Ini:</strong>
                Hemat <strong><?= number_format($ecoPreview['co2_saved_kg'], 2) ?> kg CO₂</strong>,
                <strong><?= number_format($ecoPreview['water_saved_liters'], 0, ',', '.') ?> L air</strong>,
                &amp; raih <strong>+<?= (int) $ecoPreview['eco_points_reward'] ?> Eco Points</strong> saat pesanan selesai!
            </div>
        </div>
        <?php endif; ?>

        <!-- Description -->
        <div class="item-detail-desc">
            <?= nl2br(htmlspecialchars($item['description'] ?? '')) ?>
        </div>

        <!-- Action buttons -->
        <?php if ($canPurchase): ?>
            <?php if (isset($_SESSION['user_id'])): ?>
            <div class="item-detail-actions">
                <button
                    id="addCartBtn"
                    class="btn btn-primary"
                    data-item-id="<?= $item['id'] ?>">
                    <i class="bi bi-bag-plus"></i> Tambah Keranjang
                </button>
                <button
                    id="addWishBtn"
                    class="btn <?= $wished ? 'btn-primary' : 'btn-outline' ?>"
                    data-item-id="<?= $item['id'] ?>"
                    data-wished="<?= $wished ? '1' : '0' ?>">
                    <i class="bi <?= $wished ? 'bi-heart-fill' : 'bi-heart' ?>"></i>
                    <?= $wished ? 'Di Wishlist' : 'Tambah Wishlist' ?>
                </button>
                <?php if ((int) $_SESSION['user_id'] !== (int) $item['user_id']): ?>
                    <a href="/chat.php?to=<?= (int) $item['user_id'] ?>&item_id=<?= (int) $item['id'] ?>" class="btn btn-secondary">
                        <i class="bi bi-chat-dots-fill"></i> Tanya Kondisi
                    </a>
                <?php endif; ?>
            </div>
            <?php else: ?>
            <div class="alert alert-info">
                <i class="bi bi-info-circle"></i>
                <a href="/login.php">Masuk</a> atau <a href="/register.php">daftar</a> untuk membeli barang ini.
            </div>
            <?php endif; ?>
        <?php elseif ($item['is_sold'] || $item['consignment_status'] === 'SOLD'): ?>
            <div class="alert alert-warning">
                <i class="bi bi-exclamation-triangle"></i>
                Barang ini sudah <strong>terjual</strong>.
            </div>
            <div class="item-detail-actions">
                <button class="btn btn-primary" disabled><i class="bi bi-bag-x"></i> Sudah Terjual</button>
                <button class="btn btn-outline" disabled><i class="bi bi-heart"></i> Tambah Wishlist</button>
            </div>
        <?php else: ?>
            <div class="alert alert-info">
                <i class="bi bi-hourglass-split"></i>
                Barang sedang diproses dalam alur Consignment QC dan belum dapat dibeli.
            </div>
        <?php endif; ?>

    </div><!-- /info -->
</div><!-- /wrap -->
</div><!-- /container -->
</main>

<?php if (!empty($defectPins)): ?>
<script>
(function () {
    const viewer    = document.getElementById('itemPhotoViewer');
    const overlay   = document.getElementById('itemPinsOverlay');
    const popover   = document.getElementById('defectPopover');
    const popTitle  = document.getElementById('popTitle');
    const popSev    = document.getElementById('popSeverity');
    const popDesc   = document.getElementById('popDesc');
    const toggleBtn = document.getElementById('togglePinsBtn');

    if (!viewer || !overlay || !popover) return;

    const pinButtons    = [...overlay.querySelectorAll('.defect-pin-marker')];
    const legendButtons = [...document.querySelectorAll('.defect-legend-item')];
    let activeIdx = -1;

    function showPin(idx) {
        const btn = pinButtons[idx];
        if (!btn) return;
        activeIdx = idx;

        pinButtons.forEach((b, i) => b.classList.toggle('is-selected', i === idx));
        legendButtons.forEach((b, i) => b.classList.toggle('is-selected', i === idx));

        const sev = btn.dataset.severity || 'Minor';
        popTitle.textContent = '#' + (idx + 1) + ' · ' + (btn.dataset.type || 'Cacat');
        popSev.textContent   = sev;
        popSev.className     = 'order-status ' + (sev === 'Moderate' ? 'status-cancelled' : 'status-pending');
        popDesc.textContent  = btn.dataset.desc || '';

        const x = parseFloat(btn.dataset.x || '50');
        const y = parseFloat(btn.dataset.y || '50');
        popover.style.left = Math.max(12, Math.min(88, x)) + '%';
        popover.style.top  = (y > 65 ? Math.max(15, y - 16) : Math.min(85, y + 10)) + '%';
        popover.hidden     = false;
    }

    function hidePopover() {
        activeIdx = -1;
        popover.hidden = true;
        pinButtons.forEach(b => b.classList.remove('is-selected'));
        legendButtons.forEach(b => b.classList.remove('is-selected'));
    }

    pinButtons.forEach((btn, idx) => {
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (activeIdx === idx && !popover.hidden) {
                hidePopover();
            } else {
                showPin(idx);
            }
        });
    });

    legendButtons.forEach((btn, idx) => {
        btn.addEventListener('click', function () {
            if (overlay.style.display === 'none') {
                overlay.style.display = '';
                if (toggleBtn) toggleBtn.innerHTML = '<i class="bi bi-eye-slash"></i> Sembunyikan Pin';
            }
            showPin(idx);
            viewer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        });
    });

    document.addEventListener('click', function (e) {
        if (!viewer.contains(e.target) && !e.target.closest('.defect-legend-item')) {
            hidePopover();
        }
    });

    if (toggleBtn) {
        toggleBtn.addEventListener('click', function () {
            const isHidden = overlay.style.display === 'none';
            overlay.style.display = isHidden ? '' : 'none';
            if (!isHidden) hidePopover();
            toggleBtn.innerHTML = isHidden
                ? '<i class="bi bi-eye-slash"></i> Sembunyikan Pin'
                : '<i class="bi bi-eye"></i> Tampilkan Pin';
        });
    }
})();
</script>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
