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

$itemId  = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$itemUid = trim((string) ($_GET['uid'] ?? ''));

$item       = null;
$itemPhotos = [];
$defectPins = [];
$ecoPreview = null;
$viewer     = null;

try {
    $db     = getDB();
    $viewer = getCurrentUser($db);

    $item = findItemByIdOrUid($db, $itemId, $itemUid);

    if ($item) {
        $itemId    = (int) $item['id'];
        $isOwner   = $viewer && ((int) $viewer['id'] === (int) $item['user_id']);
        $isAdminQc = $viewer && ($viewer['role'] === 'admin_qc');
        $isPublic  = in_array($item['consignment_status'], ['LISTED', 'SOLD'], true);

        if (!$isPublic && !$isOwner && !$isAdminQc) {
            $item = null;
        }
    }

    if ($item) {
        $itemPhotos = getItemPhotos($db, $itemId, (string) $item['photo']);

        $pinStmt = $db->prepare(
            'SELECT id, item_photo_id, coord_x, coord_y, defect_type, severity, description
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

// Map each gallery photo ID -> slide index and bind every defect pin to its photo slide
$photoIndexById   = [];
$pinsCountBySlide = [];
foreach ($itemPhotos as $sIdx => $ph) {
    if (!empty($ph['id'])) {
        $photoIndexById[(int) $ph['id']] = $sIdx;
    }
    $pinsCountBySlide[$sIdx] = 0;
}
foreach ($defectPins as &$dp) {
    $pid = !empty($dp['item_photo_id']) ? (int) $dp['item_photo_id'] : 0;
    $dp['slide_index'] = ($pid > 0 && isset($photoIndexById[$pid])) ? $photoIndexById[$pid] : 0;
    $pinsCountBySlide[$dp['slide_index']] = ($pinsCountBySlide[$dp['slide_index']] ?? 0) + 1;
}
unset($dp);
$photoCount = count($itemPhotos);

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

    <!-- Left: Multi-Photo Slider (Shopee/Tokopedia Style) + Interactive Defect Pinpointing Viewer -->
    <div class="item-gallery-col">
        <div class="defect-viewer-wrap gallery-stage" id="itemPhotoViewer" data-photo-count="<?= $photoCount ?>">
            <img
                src="/<?= htmlspecialchars($itemPhotos[0]['photo_path'] ?? $item['photo']) ?>"
                alt="<?= htmlspecialchars($item['title']) ?>"
                id="itemMainPhoto"
                class="item-detail-img"
                onerror="this.onerror=null; this.src='/assets/img/sample/placeholder.svg';"
            >

            <?php if ($photoCount > 1): ?>
                <button type="button" class="gallery-nav-btn gallery-prev" id="galleryPrevBtn" aria-label="Foto sebelumnya">
                    <i class="bi bi-chevron-left"></i>
                </button>
                <button type="button" class="gallery-nav-btn gallery-next" id="galleryNextBtn" aria-label="Foto berikutnya">
                    <i class="bi bi-chevron-right"></i>
                </button>
                <div class="gallery-counter-pill" id="galleryCounter">1 / <?= $photoCount ?></div>
            <?php endif; ?>

            <?php if (!empty($defectPins)): ?>
            <div class="defect-pins-overlay" id="itemPinsOverlay">
                <?php foreach ($defectPins as $idx => $pin): ?>
                    <?php
                        $isMod = ($pin['severity'] === 'Moderate');
                        $pSlide = (int) $pin['slide_index'];
                    ?>
                    <button
                        type="button"
                        class="defect-pin-marker <?= $isMod ? 'pin-moderate' : 'pin-minor' ?>"
                        style="left: <?= htmlspecialchars((string) $pin['coord_x']) ?>%; top: <?= htmlspecialchars((string) $pin['coord_y']) ?>%;<?= $pSlide !== 0 ? ' display:none;' : '' ?>"
                        data-pin-index="<?= $idx ?>"
                        data-slide-index="<?= $pSlide ?>"
                        data-type="<?= htmlspecialchars($pin['defect_type']) ?>"
                        data-severity="<?= htmlspecialchars($pin['severity']) ?>"
                        data-desc="<?= htmlspecialchars($pin['description']) ?>"
                        data-x="<?= htmlspecialchars((string) $pin['coord_x']) ?>"
                        data-y="<?= htmlspecialchars((string) $pin['coord_y']) ?>"
                        aria-label="Titik cacat #<?= $idx + 1 ?> (Foto #<?= $pSlide + 1 ?>): <?= htmlspecialchars($pin['defect_type']) ?>"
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

        <?php if ($photoCount > 1): ?>
        <!-- Thumbnail Strip (Shopee / Tokopedia style) -->
        <div class="gallery-thumbs-strip" id="galleryThumbsStrip" role="tablist" aria-label="Galeri foto produk">
            <?php foreach ($itemPhotos as $sIdx => $ph): ?>
                <?php $slidePins = (int) ($pinsCountBySlide[$sIdx] ?? 0); ?>
                <button
                    type="button"
                    class="gallery-thumb-btn <?= $sIdx === 0 ? 'is-active' : '' ?>"
                    data-slide-index="<?= $sIdx ?>"
                    data-photo-src="/<?= htmlspecialchars($ph['photo_path']) ?>"
                    role="tab"
                    aria-selected="<?= $sIdx === 0 ? 'true' : 'false' ?>"
                    aria-label="Lihat foto #<?= $sIdx + 1 ?>"
                >
                    <img
                        src="/<?= htmlspecialchars($ph['photo_path']) ?>"
                        alt="Thumbnail #<?= $sIdx + 1 ?>"
                        onerror="this.onerror=null; this.src='/assets/img/sample/placeholder.svg';"
                    >
                    <?php if ($slidePins > 0): ?>
                        <span class="thumb-pin-badge" title="<?= $slidePins ?> titik cacat QC di foto ini"><?= $slidePins ?></span>
                    <?php endif; ?>
                </button>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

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
                    Klik pin bernomor pada foto atau item di bawah<?= $photoCount > 1 ? ' (slider otomatis berpindah ke foto terkait)' : '' ?> untuk memeriksa transparansi kondisi barang.
                </p>
                <div class="defect-legend-list">
                    <?php foreach ($defectPins as $idx => $pin): ?>
                        <?php $isMod = ($pin['severity'] === 'Moderate'); ?>
                        <button type="button" class="defect-legend-item" data-pin-index="<?= $idx ?>" data-slide-index="<?= (int) $pin['slide_index'] ?>">
                            <span class="pin-index-badge <?= $isMod ? 'pin-moderate' : 'pin-minor' ?>"><?= $idx + 1 ?></span>
                            <div style="text-align:left;flex:1;">
                                <div style="font-weight:600;font-size:13px;color:var(--color-navy);display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                    <span><?= htmlspecialchars($pin['defect_type']) ?></span>
                                    <span style="font-weight:500;font-size:11px;color:<?= $isMod ? '#b91c1c' : '#b45309' ?>;">
                                        (<?= htmlspecialchars($pin['severity']) ?>)
                                    </span>
                                    <?php if ($photoCount > 1): ?>
                                        <span class="pin-slide-chip">Foto #<?= (int) $pin['slide_index'] + 1 ?></span>
                                    <?php endif; ?>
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
            <span>
                <i class="bi bi-qr-code"></i> Product Passport: <code><?= htmlspecialchars($item['asset_uid']) ?></code>
                <span class="qc-lane-badge <?= getQcLaneMeta((int) $item['category_id'])['badge_class'] ?>" style="margin-left:6px;">
                    <?= htmlspecialchars(getQcLaneMeta((int) $item['category_id'])['label']) ?>
                </span>
            </span>
            <span>
                <i class="bi bi-shield-check" style="color:var(--color-teal);"></i>
                Dilindungi <strong>Garansi Uji Fungsi 2&times;24 Jam</strong> &amp; Escrow ThriftZone
            </span>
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

<?php if ($photoCount > 1 || !empty($defectPins)): ?>
<script>
(function () {
    const viewer     = document.getElementById('itemPhotoViewer');
    const mainImg    = document.getElementById('itemMainPhoto');
    const prevBtn    = document.getElementById('galleryPrevBtn');
    const nextBtn    = document.getElementById('galleryNextBtn');
    const counterEl  = document.getElementById('galleryCounter');
    const thumbBtns  = [...document.querySelectorAll('.gallery-thumb-btn')];
    const overlay    = document.getElementById('itemPinsOverlay');
    const popover    = document.getElementById('defectPopover');
    const popTitle   = document.getElementById('popTitle');
    const popSev     = document.getElementById('popSeverity');
    const popDesc    = document.getElementById('popDesc');
    const toggleBtn  = document.getElementById('togglePinsBtn');

    if (!viewer || !mainImg) return;

    const pinButtons    = overlay ? [...overlay.querySelectorAll('.defect-pin-marker')] : [];
    const legendButtons = [...document.querySelectorAll('.defect-legend-item')];
    const totalSlides   = Math.max(1, thumbBtns.length);
    let currentSlide    = 0;
    let activePinIdx    = -1;

    function hidePopover() {
        activePinIdx = -1;
        if (popover) popover.hidden = true;
        pinButtons.forEach(b => b.classList.remove('is-selected'));
        legendButtons.forEach(b => b.classList.remove('is-selected'));
    }

    function goToSlide(targetIdx) {
        if (totalSlides <= 1) return;
        const normalized = ((targetIdx % totalSlides) + totalSlides) % totalSlides;
        currentSlide = normalized;

        const targetThumb = thumbBtns[currentSlide];
        if (targetThumb && targetThumb.dataset.photoSrc) {
            mainImg.src = targetThumb.dataset.photoSrc;
        }
        if (counterEl) {
            counterEl.textContent = (currentSlide + 1) + ' / ' + totalSlides;
        }
        thumbBtns.forEach((tb, i) => {
            const isAct = (i === currentSlide);
            tb.classList.toggle('is-active', isAct);
            tb.setAttribute('aria-selected', isAct ? 'true' : 'false');
        });
        if (targetThumb && typeof targetThumb.scrollIntoView === 'function') {
            targetThumb.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'nearest' });
        }

        // Filter visible defect pins to those on the active slide
        pinButtons.forEach(btn => {
            const pSlide = parseInt(btn.dataset.slideIndex || '0', 10);
            btn.style.display = (pSlide === currentSlide) ? '' : 'none';
        });
        hidePopover();
    }

    function showPin(idx) {
        const btn = pinButtons[idx];
        if (!btn || !popover) return;

        const targetSlide = parseInt(btn.dataset.slideIndex || '0', 10);
        if (targetSlide !== currentSlide) {
            goToSlide(targetSlide);
        }

        activePinIdx = idx;
        pinButtons.forEach((b, i) => b.classList.toggle('is-selected', i === idx));
        legendButtons.forEach((b, i) => b.classList.toggle('is-selected', i === idx));

        const sev = btn.dataset.severity || 'Minor';
        const slidePrefix = totalSlides > 1 ? ` (Foto #${targetSlide + 1})` : '';
        popTitle.textContent = '#' + (idx + 1) + ' · ' + (btn.dataset.type || 'Cacat') + slidePrefix;
        popSev.textContent   = sev;
        popSev.className     = 'order-status ' + (sev === 'Moderate' ? 'status-cancelled' : 'status-pending');
        popDesc.textContent  = btn.dataset.desc || '';

        const x = parseFloat(btn.dataset.x || '50');
        const y = parseFloat(btn.dataset.y || '50');
        popover.style.left = Math.max(12, Math.min(88, x)) + '%';
        popover.style.top  = (y > 65 ? Math.max(15, y - 16) : Math.min(85, y + 10)) + '%';
        popover.hidden     = false;
    }

    // Slider arrows & thumbnail clicks
    prevBtn?.addEventListener('click', function (e) {
        e.stopPropagation();
        goToSlide(currentSlide - 1);
    });
    nextBtn?.addEventListener('click', function (e) {
        e.stopPropagation();
        goToSlide(currentSlide + 1);
    });
    thumbBtns.forEach(tb => {
        tb.addEventListener('click', function () {
            const idx = parseInt(this.dataset.slideIndex || '0', 10);
            goToSlide(idx);
        });
    });

    // Touch swipe navigation on mobile
    if (totalSlides > 1) {
        let touchStartX = 0;
        let touchStartY = 0;
        viewer.addEventListener('touchstart', function (e) {
            if (e.touches.length !== 1) return;
            touchStartX = e.touches[0].clientX;
            touchStartY = e.touches[0].clientY;
        }, { passive: true });
        viewer.addEventListener('touchend', function (e) {
            if (!e.changedTouches.length) return;
            const dx = e.changedTouches[0].clientX - touchStartX;
            const dy = e.changedTouches[0].clientY - touchStartY;
            if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy)) {
                goToSlide(dx < 0 ? currentSlide + 1 : currentSlide - 1);
            }
        }, { passive: true });

        // Keyboard left/right arrow navigation
        document.addEventListener('keydown', function (e) {
            if (e.target && ['INPUT', 'TEXTAREA', 'SELECT'].includes(e.target.tagName)) return;
            if (e.key === 'ArrowLeft') goToSlide(currentSlide - 1);
            else if (e.key === 'ArrowRight') goToSlide(currentSlide + 1);
        });
    }

    // Defect pin clicks & legend auto-slide
    pinButtons.forEach((btn, idx) => {
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (activePinIdx === idx && popover && !popover.hidden) {
                hidePopover();
            } else {
                showPin(idx);
            }
        });
    });

    legendButtons.forEach((btn, idx) => {
        btn.addEventListener('click', function () {
            if (overlay && overlay.style.display === 'none') {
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

    if (toggleBtn && overlay) {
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
