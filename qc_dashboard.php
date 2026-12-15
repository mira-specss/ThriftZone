<?php
/**
 * qc_dashboard.php – Admin QC Warehouse Dashboard.
 * Accessible ONLY to users with role = 'admin_qc'.
 * Features:
 *   - Inbound package reception (PENDING_INBOUND -> IN_QC)
 *   - Official Condition Grading (0..25 x 4 -> auto total_score & Grade S/A/B/C)
 *     with an Adaptive Category-Based Rubric (getQcRubric): pillar labels, defect types,
 *     and dimension input relevance adapt to the item's category (Garage Sale model)
 *   - Optional physical measurement input (width & length in cm) for Fashion / Home & Living
 *   - Interactive Defect Pinpointing directly on product photo (coord_x%, coord_y%)
 *   - Approve & Publish (LISTED) or Reject (REJECTED)
 */

session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/v2_helpers.php';

try {
    $db    = getDB();
    $admin = requireAdminQc($db, false);
} catch (PDOException $e) {
    http_response_code(500);
    die('Database tidak tersedia.');
}

$pageTitle = 'QC Warehouse Hub';

// Active queue filter tab & QC Lane filter (all | fast | special)
$tab = $_GET['tab'] ?? 'queue';
$validTabs = ['queue', 'pending', 'in_qc', 'listed', 'rejected'];
if (!in_array($tab, $validTabs, true)) {
    $tab = 'queue';
}

$lane = $_GET['lane'] ?? 'all';
$validLanes = ['all', 'fast', 'special'];
if (!in_array($lane, $validLanes, true)) {
    $lane = 'all';
}

// KPI counts across consignment_status
$kpi = [
    'PENDING_INBOUND' => 0,
    'IN_QC'           => 0,
    'LISTED'          => 0,
    'REJECTED'        => 0,
];
try {
    $kStmt = $db->query('SELECT consignment_status, COUNT(*) AS cnt FROM items GROUP BY consignment_status');
    foreach ($kStmt->fetchAll() as $r) {
        if (isset($kpi[$r['consignment_status']])) {
            $kpi[$r['consignment_status']] = (int) $r['cnt'];
        }
    }
} catch (PDOException $e) {}

// Load items for current status tab & lane
$statusClause = match ($tab) {
    'pending'  => "i.consignment_status = 'PENDING_INBOUND'",
    'in_qc'    => "i.consignment_status = 'IN_QC'",
    'listed'   => "i.consignment_status = 'LISTED'",
    'rejected' => "i.consignment_status = 'REJECTED'",
    default    => "i.consignment_status IN ('PENDING_INBOUND', 'IN_QC')",
};

$fastIdsSql    = implode(',', getQcLaneCategoryIds('fast'));
$specialIdsSql = implode(',', getQcLaneCategoryIds('special'));

$laneCounts = ['all' => 0, 'fast' => 0, 'special' => 0];
try {
    $lcRow = $db->query(
        "SELECT
            COUNT(*) AS all_cnt,
            COUNT(*) FILTER (WHERE i.category_id IN ({$fastIdsSql})) AS fast_cnt,
            COUNT(*) FILTER (WHERE i.category_id IN ({$specialIdsSql})) AS special_cnt
         FROM items i
         WHERE {$statusClause}"
    )->fetch();
    $laneCounts['all']     = (int) ($lcRow['all_cnt'] ?? 0);
    $laneCounts['fast']    = (int) ($lcRow['fast_cnt'] ?? 0);
    $laneCounts['special'] = (int) ($lcRow['special_cnt'] ?? 0);
} catch (PDOException $e) {}

$laneClause = match ($lane) {
    'fast'    => " AND i.category_id IN ({$fastIdsSql})",
    'special' => " AND i.category_id IN ({$specialIdsSql})",
    default   => '',
};

$whereClause = $statusClause . $laneClause;

$queueStmt = $db->query(
    "SELECT i.id, i.title, i.price, i.photo, i.asset_uid, i.cycle_count, i.size, i.target,
            i.\"condition\", i.description, i.consignment_status, i.is_sold, i.created_at,
            i.category_id, c.name AS category_name, i.subtype,
            u.name AS seller_name, u.email AS seller_email,
            ci.courier_name, ci.tracking_number, ci.inbound_status, ci.is_rethrift,
            ci.received_at, ci.warehouse_notes, ci.rejection_reason_code,
            g.color_score, g.stitching_score, g.stain_score, g.tag_completeness_score,
            g.total_score, g.assigned_grade, g.actual_width_cm, g.actual_length_cm, g.qc_summary
     FROM items i
     JOIN categories c ON c.id = i.category_id
     JOIN users u ON u.id = i.user_id
     LEFT JOIN consignment_inbounds ci ON ci.item_id = i.id
     LEFT JOIN item_qc_gradings g ON g.item_id = i.id
     WHERE {$whereClause}
     ORDER BY
        CASE i.consignment_status
            WHEN 'IN_QC' THEN 1
            WHEN 'PENDING_INBOUND' THEN 2
            ELSE 3
        END,
        i.created_at DESC
     LIMIT 60"
);
$queueItems = $queueStmt->fetchAll();

// Determine selected item to inspect (supports ?inspect= and legacy ?item_id=)
$inspectId    = isset($_GET['inspect']) ? (int) $_GET['inspect'] : (isset($_GET['item_id']) ? (int) $_GET['item_id'] : 0);
$selectedItem = null;

if ($inspectId > 0) {
    foreach ($queueItems as $qi) {
        if ((int) $qi['id'] === $inspectId) {
            $selectedItem = $qi;
            break;
        }
    }
    // If not in current tab, fetch directly so direct links work
    if (!$selectedItem) {
        $oneStmt = $db->prepare(
            'SELECT i.id, i.title, i.price, i.photo, i.asset_uid, i.cycle_count, i.size, i.target,
                    i."condition", i.description, i.consignment_status, i.is_sold, i.created_at,
                    i.category_id, c.name AS category_name, i.subtype,
                    u.name AS seller_name, u.email AS seller_email,
                    ci.courier_name, ci.tracking_number, ci.inbound_status, ci.is_rethrift,
                    ci.received_at, ci.warehouse_notes, ci.rejection_reason_code,
                    g.color_score, g.stitching_score, g.stain_score, g.tag_completeness_score,
                    g.total_score, g.assigned_grade, g.actual_width_cm, g.actual_length_cm, g.qc_summary
             FROM items i
             JOIN categories c ON c.id = i.category_id
             JOIN users u ON u.id = i.user_id
             LEFT JOIN consignment_inbounds ci ON ci.item_id = i.id
             LEFT JOIN item_qc_gradings g ON g.item_id = i.id
             WHERE i.id = ?
             LIMIT 1'
        );
        $oneStmt->execute([$inspectId]);
        $selectedItem = $oneStmt->fetch() ?: null;
    }
} elseif (!empty($queueItems)) {
    $selectedItem = $queueItems[0];
}

$rejectionReasons = getRejectionReasons();

// Fetch gallery photos & existing defect pins for selected item
$selectedPhotos = [];
$existingPins   = [];
if ($selectedItem) {
    ensureItemHasPrimaryPhotoRow($db, (int) $selectedItem['id']);
    $selectedPhotos = getItemPhotos($db, (int) $selectedItem['id'], (string) $selectedItem['photo']);

    $pinStmt = $db->prepare(
        'SELECT id, item_photo_id, coord_x, coord_y, defect_type, severity, description
         FROM item_defect_pins
         WHERE item_id = ?
         ORDER BY id ASC'
    );
    $pinStmt->execute([(int) $selectedItem['id']]);
    $existingPins = $pinStmt->fetchAll();
}

include __DIR__ . '/includes/header.php';
?>

<main>
<div class="container page-wrap">

    <!-- Admin Hub Mode Switcher -->
    <div class="admin-hub-switcher mb-3">
        <a href="/profile.php?tab=admin" class="admin-hub-pill">
            <i class="bi bi-speedometer2"></i> Panel Admin Profil
        </a>
        <a href="/qc_dashboard.php" class="admin-hub-pill active">
            <i class="bi bi-shield-check"></i> QC Inbound &amp; Grading
            <?php if (($kpi['PENDING_INBOUND'] + $kpi['IN_QC']) > 0): ?>
                <span class="hub-count"><?= $kpi['PENDING_INBOUND'] + $kpi['IN_QC'] ?></span>
            <?php endif; ?>
        </a>
        <a href="/admin_orders.php" class="admin-hub-pill">
            <i class="bi bi-truck"></i> Kelola Pesanan &amp; Pengiriman
            <?php if (!empty($pendingOrderCount)): ?>
                <span class="hub-count"><?= (int) $pendingOrderCount ?></span>
            <?php endif; ?>
        </a>
    </div>

    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
        <div>
            <h1 class="section-title mb-0" style="margin-bottom:4px;">
                <i class="bi bi-shield-check" style="color:var(--color-teal)"></i>
                Admin QC Warehouse Hub
            </h1>
            <p class="text-muted" style="font-size:13px;">
                Inspektor aktif: <strong><?= htmlspecialchars($admin['name']) ?></strong> (<code><?= htmlspecialchars($admin['email']) ?></code>)
            </p>
        </div>
        <a href="/sell.php" class="btn btn-secondary btn-sm">
            <i class="bi bi-plus-circle"></i> Titip Jual Barang
        </a>
    </div>

    <!-- KPI Summary Strip -->
    <div class="qc-kpi-grid mb-3">
        <a href="/qc_dashboard.php?tab=pending" class="qc-kpi-card <?= $tab === 'pending' ? 'active' : '' ?>">
            <span class="qc-kpi-label">Menunggu Inbound</span>
            <span class="qc-kpi-val" style="color:var(--color-amber);"><?= $kpi['PENDING_INBOUND'] ?></span>
        </a>
        <a href="/qc_dashboard.php?tab=in_qc" class="qc-kpi-card <?= $tab === 'in_qc' ? 'active' : '' ?>">
            <span class="qc-kpi-label">Sedang Inspeksi QC</span>
            <span class="qc-kpi-val" style="color:#6d28d9;"><?= $kpi['IN_QC'] ?></span>
        </a>
        <a href="/qc_dashboard.php?tab=listed" class="qc-kpi-card <?= $tab === 'listed' ? 'active' : '' ?>">
            <span class="qc-kpi-label">Tayang di Katalog</span>
            <span class="qc-kpi-val" style="color:var(--color-teal);"><?= $kpi['LISTED'] ?></span>
        </a>
        <a href="/qc_dashboard.php?tab=rejected" class="qc-kpi-card <?= $tab === 'rejected' ? 'active' : '' ?>">
            <span class="qc-kpi-label">Ditolak QC</span>
            <span class="qc-kpi-val" style="color:var(--color-danger);"><?= $kpi['REJECTED'] ?></span>
        </a>
    </div>

    <!-- Status Filter Tabs -->
    <div class="qc-tabs mb-2">
        <a href="/qc_dashboard.php?tab=queue&amp;lane=<?= urlencode($lane) ?>" class="qc-tab <?= $tab === 'queue' ? 'active' : '' ?>">
            <i class="bi bi-inbox-fill"></i> Antrean Aktif (<?= $kpi['PENDING_INBOUND'] + $kpi['IN_QC'] ?>)
        </a>
        <a href="/qc_dashboard.php?tab=pending&amp;lane=<?= urlencode($lane) ?>" class="qc-tab <?= $tab === 'pending' ? 'active' : '' ?>">
            Menunggu Inbound (<?= $kpi['PENDING_INBOUND'] ?>)
        </a>
        <a href="/qc_dashboard.php?tab=in_qc&amp;lane=<?= urlencode($lane) ?>" class="qc-tab <?= $tab === 'in_qc' ? 'active' : '' ?>">
            Inspeksi QC (<?= $kpi['IN_QC'] ?>)
        </a>
        <a href="/qc_dashboard.php?tab=listed&amp;lane=<?= urlencode($lane) ?>" class="qc-tab <?= $tab === 'listed' ? 'active' : '' ?>">
            Sudah Listed (<?= $kpi['LISTED'] ?>)
        </a>
        <a href="/qc_dashboard.php?tab=rejected&amp;lane=<?= urlencode($lane) ?>" class="qc-tab <?= $tab === 'rejected' ? 'active' : '' ?>">
            Ditolak (<?= $kpi['REJECTED'] ?>)
        </a>
    </div>

    <!-- Separate QC Lane Filter Strip (Semua / Jalur Cepat / Jalur Khusus) -->
    <div class="qc-lane-bar mb-3">
        <span style="font-size:12px;font-weight:700;color:var(--color-navy);margin-right:4px;">
            <i class="bi bi-signpost-split-fill" style="color:var(--color-teal);"></i> Jalur QC:
        </span>
        <a href="/qc_dashboard.php?tab=<?= urlencode($tab) ?>&amp;lane=all"
           class="subfilter-pill <?= $lane === 'all' ? 'active' : '' ?>">
            Semua <span><?= $laneCounts['all'] ?></span>
        </a>
        <a href="/qc_dashboard.php?tab=<?= urlencode($tab) ?>&amp;lane=fast"
           class="subfilter-pill <?= $lane === 'fast' ? 'active' : '' ?>"
           title="Fashion, Home &amp; Living, Other">
            <i class="bi bi-lightning-charge-fill"></i> Jalur Cepat <span><?= $laneCounts['fast'] ?></span>
        </a>
        <a href="/qc_dashboard.php?tab=<?= urlencode($tab) ?>&amp;lane=special"
           class="subfilter-pill <?= $lane === 'special' ? 'active' : '' ?>"
           title="Electronics &amp; PC, Hobbies &amp; Collectibles, Sports &amp; Outdoor">
            <i class="bi bi-cpu-fill"></i> Jalur Khusus (Uji Fungsi) <span><?= $laneCounts['special'] ?></span>
        </a>
    </div>

    <!-- Main 2-column QC Workspace -->
    <div class="qc-workspace">

        <!-- Left: Queue List -->
        <aside class="qc-queue-panel">
            <h3 style="font-size:15px;font-weight:700;margin-bottom:12px;">
                Daftar Barang (<?= count($queueItems) ?>)
            </h3>

            <?php if (empty($queueItems)): ?>
                <div class="empty-state" style="padding:30px 12px;">
                    <i class="bi bi-check2-circle"></i>
                    <h3>Antrean kosong</h3>
                    <p style="font-size:13px;">Tidak ada barang pada tab ini.</p>
                </div>
            <?php else: ?>
                <div class="qc-queue-list">
                    <?php foreach ($queueItems as $qi): ?>
                        <?php
                            $cMeta    = getConsignmentStatusMeta($qi['consignment_status']);
                            $qLane    = getQcLaneMeta((int) $qi['category_id']);
                            $isActive = ($selectedItem && (int) $selectedItem['id'] === (int) $qi['id']);
                        ?>
                        <a href="/qc_dashboard.php?tab=<?= urlencode($tab) ?>&amp;lane=<?= urlencode($lane) ?>&amp;inspect=<?= $qi['id'] ?>"
                           class="qc-queue-item <?= $isActive ? 'active' : '' ?>">
                            <img
                                src="/<?= htmlspecialchars($qi['photo']) ?>"
                                alt="<?= htmlspecialchars($qi['title']) ?>"
                                class="qc-queue-thumb"
                                onerror="this.onerror=null; this.src='/assets/img/sample/placeholder.svg';"
                            >
                            <div style="flex:1;min-width:0;">
                                <div class="qc-queue-title"><?= htmlspecialchars($qi['title']) ?></div>
                                <div style="font-size:11px;color:var(--color-gray);">
                                    <code><?= htmlspecialchars($qi['asset_uid']) ?></code>
                                    <?php if (!empty($qi['is_rethrift'])): ?>
                                        <span class="badge-rethrift">Re-Thrift C<?= (int) $qi['cycle_count'] ?></span>
                                    <?php endif; ?>
                                </div>
                                <div style="display:flex;align-items:center;gap:6px;margin-top:4px;flex-wrap:wrap;">
                                    <span class="order-status <?= $cMeta['class'] ?>" style="font-size:10px;padding:2px 8px;">
                                        <?= htmlspecialchars($cMeta['label']) ?>
                                    </span>
                                    <span class="qc-lane-badge <?= $qLane['badge_class'] ?>">
                                        <?= htmlspecialchars($qLane['short']) ?>
                                    </span>
                                    <?php if (!empty($qi['assigned_grade'])): ?>
                                        <?php $gm = getGradeMeta($qi['assigned_grade']); ?>
                                        <span class="grade-pill <?= $gm['class'] ?>" style="font-size:10px;padding:2px 7px;">
                                            <?= htmlspecialchars($gm['short']) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </aside>

        <!-- Right: Inspection & Defect Pinpointing Panel -->
        <section class="qc-inspector-panel">
            <?php if (!$selectedItem): ?>
                <div class="empty-state">
                    <i class="bi bi-clipboard-check"></i>
                    <h3>Pilih barang untuk diinspeksi</h3>
                    <p>Klik salah satu barang dari antrean di sebelah kiri untuk menerima paket, mengisi Official Grading, atau menandai titik cacat.</p>
                </div>
            <?php else: ?>
                <?php
                    $selMeta    = getConsignmentStatusMeta($selectedItem['consignment_status']);
                    $selInbMeta = $selectedItem['inbound_status'] ? getInboundStatusMeta($selectedItem['inbound_status']) : null;
                    $defColor   = $selectedItem['color_score']            !== null ? (int) $selectedItem['color_score']            : 22;
                    $defStitch  = $selectedItem['stitching_score']        !== null ? (int) $selectedItem['stitching_score']        : 22;
                    $defStain   = $selectedItem['stain_score']            !== null ? (int) $selectedItem['stain_score']            : 21;
                    $defTag     = $selectedItem['tag_completeness_score'] !== null ? (int) $selectedItem['tag_completeness_score'] : 20;
                    $defWidth   = ($selectedItem['actual_width_cm']  !== null && (float) $selectedItem['actual_width_cm']  > 0) ? (float) $selectedItem['actual_width_cm']  : '';
                    $defLength  = ($selectedItem['actual_length_cm'] !== null && (float) $selectedItem['actual_length_cm'] > 0) ? (float) $selectedItem['actual_length_cm'] : '';
                    $isSold     = ($selectedItem['consignment_status'] === 'SOLD' || (int) $selectedItem['is_sold'] === 1);
                    $rubric     = getQcRubric((int) $selectedItem['category_id']);
                    $selLane    = getQcLaneMeta((int) $selectedItem['category_id']);
                    $preflight  = $rubric['preflight_checklist'] ?? [];
                    $rawSummary = (string) ($selectedItem['qc_summary'] ?? '');
                    $cleanSummaryNote = trim((string) preg_replace('/^\[Uji Fungsi QC:[^\]]*\]\s*/u', '', $rawSummary));
                    $canPrintPassport = in_array($selectedItem['consignment_status'], ['LISTED', 'SOLD'], true) || !empty($selectedItem['assigned_grade']);
                    $dimMode    = $rubric['dimension_mode'];
                    if ($dimMode === 'hide') {
                        $defWidth  = '';
                        $defLength = '';
                    }
                ?>

                <!-- Item Inspector Header -->
                <div class="qc-inspector-header">
                    <div>
                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
                            <span class="order-status <?= $selMeta['class'] ?>"><?= htmlspecialchars($selMeta['label']) ?></span>
                            <span class="qc-lane-badge <?= $selLane['badge_class'] ?>" style="font-size:11px;padding:3px 10px;">
                                <i class="bi <?= $selLane['lane'] === 'special' ? 'bi-cpu-fill' : 'bi-lightning-charge-fill' ?>"></i>
                                <?= htmlspecialchars($selLane['label']) ?>
                            </span>
                            <code style="font-size:12px;background:var(--color-bg);padding:3px 8px;border-radius:4px;">
                                <?= htmlspecialchars($selectedItem['asset_uid']) ?>
                            </code>
                            <span class="badge-cycle">Cycle #<?= (int) $selectedItem['cycle_count'] ?></span>
                            <?php if (!empty($selectedItem['is_rethrift'])): ?>
                                <span class="badge-rethrift"><i class="bi bi-recycle"></i> Re-Thrift</span>
                            <?php endif; ?>
                        </div>
                        <h2 style="font-size:20px;font-weight:700;"><?= htmlspecialchars($selectedItem['title']) ?></h2>
                        <div style="font-size:13px;color:var(--color-gray);margin-top:4px;">
                            Seller: <strong><?= htmlspecialchars($selectedItem['seller_name']) ?></strong>
                            &bull; <?= htmlspecialchars($selectedItem['category_name']) ?>
                            <?= $selectedItem['subtype'] ? ' · ' . htmlspecialchars($selectedItem['subtype']) : '' ?>
                            &bull; Harga: <strong style="color:var(--color-teal);">Rp<?= number_format($selectedItem['price'], 0, ',', '.') ?></strong>
                        </div>
                    </div>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                        <?php if ($canPrintPassport): ?>
                            <a href="/print_passport.php?item_id=<?= (int) $selectedItem['id'] ?>" target="_blank" class="btn btn-primary btn-sm">
                                <i class="bi bi-qr-code"></i> Cetak Stiker QR
                            </a>
                        <?php endif; ?>
                        <a href="/item.php?id=<?= $selectedItem['id'] ?>" target="_blank" class="btn btn-secondary btn-sm">
                            <i class="bi bi-box-arrow-up-right"></i> Preview Halaman Produk
                        </a>
                    </div>
                </div>

                <!-- Inbound Ticket Bar -->
                <?php if ($selectedItem['courier_name']): ?>
                <div class="qc-inbound-strip">
                    <div>
                        <span class="text-muted" style="font-size:12px;">Tiket Inbound:</span>
                        <strong><?= htmlspecialchars($selectedItem['courier_name']) ?></strong>
                        &mdash; <code><?= htmlspecialchars($selectedItem['tracking_number']) ?></code>
                        <?php if ($selInbMeta): ?>
                            <span class="order-status <?= $selInbMeta['class'] ?>" style="font-size:10px;padding:2px 8px;margin-left:6px;">
                                <?= htmlspecialchars($selInbMeta['label']) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <?php if ($selectedItem['consignment_status'] === 'PENDING_INBOUND'): ?>
                        <button type="button" id="receiveInboundBtn" class="btn btn-primary btn-sm"
                                data-item-id="<?= $selectedItem['id'] ?>">
                            <i class="bi bi-box-arrow-in-down"></i> Terima Paket di Hub (Mulai QC)
                        </button>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <?php if ($isSold): ?>
                    <div class="alert alert-warning">
                        <i class="bi bi-lock-fill"></i> Barang ini sudah terjual sehingga formulir QC terkunci.
                    </div>
                <?php endif; ?>

                <!-- 2-column: Defect Pinpointing Canvas + Grading Form -->
                <div class="qc-form-grid">

                    <!-- Left Column: Multi-Slide Interactive Defect Pinpointing -->
                    <div>
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:4px;">
                            <h3 class="qc-subhead" style="margin-bottom:0;">
                                <i class="bi bi-crosshair" style="color:var(--color-danger)"></i>
                                1. Defect Pinpointing (Klik Foto)
                            </h3>
                            <span id="qcSlideCounterBadge" class="order-status status-packed" style="font-size:11px;padding:2px 9px;">
                                Foto 1 / <?= max(1, count($selectedPhotos)) ?>
                            </span>
                        </div>
                        <p class="text-muted" style="font-size:12px;margin-bottom:10px;">
                            Pilih slide foto di bawah, lalu klik titik mana saja pada foto untuk menandai posisi <?= htmlspecialchars($rubric['pin_hint']) ?>.
                        </p>

                        <div class="defect-canvas-wrap gallery-stage" id="qcPhotoCanvas" title="Klik pada foto untuk menambah Defect Pin pada slide aktif">
                            <img
                                src="/<?= htmlspecialchars($selectedPhotos[0]['photo_path'] ?? $selectedItem['photo']) ?>"
                                alt="<?= htmlspecialchars($selectedItem['title']) ?>"
                                id="qcTargetImg"
                                class="defect-canvas-img"
                                onerror="this.onerror=null; this.src='/assets/img/sample/placeholder.svg';"
                            >
                            <button type="button" class="gallery-nav-btn gallery-prev" id="qcPrevSlideBtn" aria-label="Slide sebelumnya" style="<?= count($selectedPhotos) <= 1 ? 'display:none;' : '' ?>">
                                <i class="bi bi-chevron-left"></i>
                            </button>
                            <button type="button" class="gallery-nav-btn gallery-next" id="qcNextSlideBtn" aria-label="Slide berikutnya" style="<?= count($selectedPhotos) <= 1 ? 'display:none;' : '' ?>">
                                <i class="bi bi-chevron-right"></i>
                            </button>
                            <div id="qcPinsOverlay" class="defect-pins-overlay"></div>
                        </div>

                        <!-- Multi-photo QC Thumbnail Strip -->
                        <div class="gallery-thumbs-strip qc-thumbs-strip" id="qcThumbsStrip"></div>

                        <?php if (!$isSold): ?>
                        <details class="qc-studio-photo-box" style="margin-top:10px;padding:10px 14px;background:var(--color-bg);border:1px solid var(--color-border);border-radius:var(--radius-md);" <?= $selectedItem['photo'] === 'assets/img/sample/placeholder.svg' ? 'open' : '' ?>>
                            <summary style="font-size:12px;font-weight:600;color:var(--color-gray);cursor:pointer;">
                                <i class="bi bi-images"></i>
                                Kelola Galeri Foto Studio QC (<span id="qcPhotoTotalLabel"><?= count($selectedPhotos) ?></span>/<?= TZ_MAX_ITEM_PHOTOS ?> foto)
                            </summary>

                            <!-- Add New Photos (up to 8) -->
                            <div style="margin-top:10px;">
                                <div style="font-size:11px;font-weight:600;color:var(--color-navy);margin-bottom:5px;">
                                    Tambah Foto Baru ke Galeri Slide (maks. <?= TZ_MAX_ITEM_PHOTOS ?> total):
                                </div>
                                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                                    <input type="file" id="qcAddPhotoInput" class="form-control" style="flex:1;min-width:180px;padding:6px 10px;font-size:12px;"
                                           accept="image/jpeg,image/png,image/webp,image/gif,image/avif,.jpg,.jpeg,.png,.webp,.gif,.avif" multiple>
                                    <button type="button" id="addQcPhotoBtn" class="btn btn-primary btn-sm">
                                        <i class="bi bi-plus-circle"></i> Tambah Foto
                                    </button>
                                </div>
                            </div>

                            <!-- Replace Active Slide Photo -->
                            <div style="margin-top:10px;padding-top:10px;border-top:1px dashed var(--color-border);">
                                <div style="font-size:11px;font-weight:600;color:var(--color-navy);margin-bottom:5px;">
                                    Ganti Foto pada Slide Aktif:
                                </div>
                                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                                    <input type="file" id="qcPhotoInput" class="form-control" style="flex:1;min-width:180px;padding:6px 10px;font-size:12px;"
                                           accept="image/jpeg,image/png,image/webp,image/gif,image/avif,.jpg,.jpeg,.png,.webp,.gif,.avif">
                                    <button type="button" id="uploadQcPhotoBtn" class="btn btn-secondary btn-sm">
                                        <i class="bi bi-cloud-upload"></i> Ganti Slide
                                    </button>
                                </div>
                            </div>

                            <!-- Cover & Delete Controls for Active Slide -->
                            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;padding-top:10px;border-top:1px dashed var(--color-border);">
                                <button type="button" id="setCoverPhotoBtn" class="btn btn-secondary btn-sm" style="font-size:11px;padding:5px 10px;">
                                    <i class="bi bi-star-fill"></i> Jadikan Slide Ini Foto Utama
                                </button>
                                <button type="button" id="deleteActivePhotoBtn" class="btn btn-danger btn-sm" style="font-size:11px;padding:5px 10px;">
                                    <i class="bi bi-trash"></i> Hapus Foto Slide Ini
                                </button>
                            </div>
                        </details>
                        <?php endif; ?>

                        <div style="display:flex;justify-content:space-between;align-items:center;margin-top:10px;margin-bottom:8px;">
                            <strong style="font-size:13px;">Daftar Titik Cacat (<span id="pinCountLabel">0</span>)</strong>
                            <button type="button" id="clearPinsBtn" class="btn btn-secondary btn-sm" style="padding:4px 10px;font-size:12px;">
                                <i class="bi bi-trash"></i> Hapus Semua Pin
                            </button>
                        </div>

                        <div id="defectPinsList" class="defect-pins-editor-list"></div>
                    </div>

                    <!-- Right Column: Official Condition Grading -->
                    <div>
                        <h3 class="qc-subhead">
                            <i class="bi bi-award-fill" style="color:var(--color-teal)"></i>
                            2. Official Condition Grading
                            <span class="qc-rubric-chip"><i class="bi bi-clipboard2-pulse"></i> Rubrik <?= htmlspecialchars($rubric['name']) ?></span>
                        </h3>

                        <!-- Live Grade Scoreboard -->
                        <div class="qc-live-grade-box" id="liveGradeBox">
                            <div>
                                <div style="font-size:12px;color:var(--color-gray);">Total Skor QC</div>
                                <div style="font-size:28px;font-weight:700;line-height:1.1;">
                                    <span id="liveTotalScore">0</span><span style="font-size:15px;color:var(--color-gray);">/100</span>
                                </div>
                            </div>
                            <div style="text-align:right;">
                                <div style="font-size:12px;color:var(--color-gray);margin-bottom:4px;">Grade Otomatis</div>
                                <span id="liveGradeBadge" class="grade-pill badge-grade-a" style="font-size:14px;padding:6px 14px;">Grade A</span>
                            </div>
                        </div>

                        <form id="qcGradingForm" data-item-id="<?= $selectedItem['id'] ?>">
                            <div class="qc-slider-group">
                                <label>
                                    <span><?= htmlspecialchars($rubric['pillars']['p1']) ?> (0–25)</span>
                                    <strong id="valColor"><?= $defColor ?></strong>
                                </label>
                                <input type="range" id="color_score" min="0" max="25" value="<?= $defColor ?>" class="qc-range">
                            </div>

                            <div class="qc-slider-group">
                                <label>
                                    <span><?= htmlspecialchars($rubric['pillars']['p2']) ?> (0–25)</span>
                                    <strong id="valStitch"><?= $defStitch ?></strong>
                                </label>
                                <input type="range" id="stitching_score" min="0" max="25" value="<?= $defStitch ?>" class="qc-range">
                            </div>

                            <div class="qc-slider-group">
                                <label>
                                    <span><?= htmlspecialchars($rubric['pillars']['p3']) ?> (0–25)</span>
                                    <strong id="valStain"><?= $defStain ?></strong>
                                </label>
                                <input type="range" id="stain_score" min="0" max="25" value="<?= $defStain ?>" class="qc-range">
                            </div>

                            <div class="qc-slider-group">
                                <label>
                                    <span><?= htmlspecialchars($rubric['pillars']['p4']) ?> (0–25)</span>
                                    <strong id="valTag"><?= $defTag ?></strong>
                                </label>
                                <input type="range" id="tag_completeness_score" min="0" max="25" value="<?= $defTag ?>" class="qc-range">
                            </div>

                            <?php if ($dimMode !== 'hide'): ?>
                            <div style="margin-top:14px;">
                                <div class="text-muted" style="font-size:12px;margin-bottom:6px;">
                                    <i class="bi bi-rulers"></i> <?= htmlspecialchars($rubric['dimension_hint']) ?>
                                </div>
                                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                                    <div class="form-group mb-1">
                                        <label class="form-label" for="actual_width_cm">Lebar Aktual (cm<?= $dimMode === 'optional' ? ' &middot; Opsional' : '' ?>)</label>
                                        <input type="number" step="0.5" min="0" max="999.9" id="actual_width_cm"
                                               class="form-control" value="<?= htmlspecialchars((string) $defWidth) ?>"
                                               placeholder="<?= $dimMode === 'optional' ? 'Opsional' : 'cm' ?>">
                                    </div>
                                    <div class="form-group mb-1">
                                        <label class="form-label" for="actual_length_cm">Panjang Aktual (cm<?= $dimMode === 'optional' ? ' &middot; Opsional' : '' ?>)</label>
                                        <input type="number" step="0.5" min="0" max="999.9" id="actual_length_cm"
                                               class="form-control" value="<?= htmlspecialchars((string) $defLength) ?>"
                                               placeholder="<?= $dimMode === 'optional' ? 'Opsional' : 'cm' ?>">
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>

                            <?php if (!empty($preflight)): ?>
                            <div class="qc-preflight-box mt-2">
                                <div style="font-size:12px;font-weight:700;color:#0f766e;margin-bottom:8px;">
                                    <i class="bi bi-cpu-fill"></i> Pre-Flight Checklist Uji Fungsi (<?= htmlspecialchars($rubric['name']) ?>)
                                </div>
                                <div class="qc-preflight-grid">
                                    <?php foreach ($preflight as $ckKey => $ckLabel): ?>
                                        <?php $isChecked = str_contains($rawSummary, $ckLabel); ?>
                                        <label class="qc-preflight-item">
                                            <input type="checkbox" class="qc-preflight-check" value="<?= htmlspecialchars($ckKey) ?>" <?= $isChecked ? 'checked' : '' ?>>
                                            <span><?= htmlspecialchars($ckLabel) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <small class="text-muted" style="font-size:11px;display:block;margin-top:6px;">
                                    Item yang dicentang otomatis digabungkan ke Ringkasan Laporan QC agar transparan di halaman produk.
                                </small>
                            </div>
                            <?php endif; ?>

                            <div class="form-group mt-1">
                                <label class="form-label" for="qc_summary">Ringkasan Laporan QC (Tampil ke Pembeli)</label>
                                <textarea id="qc_summary" class="form-control" rows="3"
                                          placeholder="<?= htmlspecialchars($rubric['summary_hint']) ?>"><?= htmlspecialchars($cleanSummaryNote) ?></textarea>
                            </div>

                            <button type="submit" id="approveQcBtn" class="btn btn-primary" style="width:100%;" <?= $isSold ? 'disabled' : '' ?>>
                                <i class="bi bi-patch-check-fill"></i> Setujui &amp; Publikasikan ke Katalog (LISTED)
                            </button>
                        </form>

                        <!-- Reject Box -->
                        <?php if (!$isSold): ?>
                        <div class="qc-reject-box">
                            <label class="form-label" for="rejectReasonCode" style="color:#991b1b;">
                                <i class="bi bi-exclamation-octagon"></i> Tolak Barang (Tidak Lolos QC)
                            </label>
                            <?php $existingRejCode = (string) ($selectedItem['rejection_reason_code'] ?? ''); ?>
                            <select id="rejectReasonCode" class="form-control" style="margin-top:6px;margin-bottom:8px;font-size:13px;">
                                <option value="">-- Pilih Kode Alasan Penolakan (Wajib) --</option>
                                <?php foreach ($rejectionReasons as $rCode => $rLabel): ?>
                                    <option value="<?= htmlspecialchars($rCode) ?>" <?= $existingRejCode === $rCode ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($rLabel) ?> (<?= htmlspecialchars($rCode) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div style="display:flex;gap:8px;">
                                <input type="text" id="rejectReason" class="form-control"
                                       placeholder="Catatan detail penolakan untuk Seller (min. 5 karakter)…"
                                       value="<?= htmlspecialchars($selectedItem['warehouse_notes'] ?? '') ?>">
                                <button type="button" id="rejectQcBtn" class="btn btn-danger btn-sm"
                                        data-item-id="<?= $selectedItem['id'] ?>">
                                    Tolak
                                </button>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>

                </div><!-- /qc-form-grid -->
            <?php endif; ?>
        </section>

    </div><!-- /qc-workspace -->

</div>
</main>

<?php if ($selectedItem): ?>
<script>
(function () {
    const itemId = <?= (int) $selectedItem['id'] ?>;
    const maxPhotos = <?= TZ_MAX_ITEM_PHOTOS ?>;
    const defectTypes   = <?= json_encode($rubric['defect_types'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const defaultDefect = <?= json_encode($rubric['default_defect'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

    // Pre-load gallery photos & existing pins from DB
    let photos = <?= json_encode(array_map(fn($ph) => [
        'id'         => $ph['id'] !== null ? (int) $ph['id'] : null,
        'photo_path' => (string) $ph['photo_path'],
        'sort_order' => (int) ($ph['sort_order'] ?? 0),
    ], $selectedPhotos), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

    let activeSlide = 0;

    let pins = <?= json_encode(array_map(fn($p) => [
        'item_photo_id' => $p['item_photo_id'] !== null ? (int) $p['item_photo_id'] : null,
        'coord_x'       => (float) $p['coord_x'],
        'coord_y'       => (float) $p['coord_y'],
        'defect_type'   => $p['defect_type'],
        'severity'      => $p['severity'],
        'description'   => $p['description'],
    ], $existingPins), JSON_UNESCAPED_UNICODE) ?>;

    const canvasWrap    = document.getElementById('qcPhotoCanvas');
    const qcTargetImg   = document.getElementById('qcTargetImg');
    const pinsOverlay   = document.getElementById('qcPinsOverlay');
    const pinsList      = document.getElementById('defectPinsList');
    const pinCountEl    = document.getElementById('pinCountLabel');
    const thumbsStrip   = document.getElementById('qcThumbsStrip');
    const slideBadge    = document.getElementById('qcSlideCounterBadge');
    const prevSlideBtn  = document.getElementById('qcPrevSlideBtn');
    const nextSlideBtn  = document.getElementById('qcNextSlideBtn');
    const photoTotalEl  = document.getElementById('qcPhotoTotalLabel');
    const setCoverBtn   = document.getElementById('setCoverPhotoBtn');
    const delPhotoBtn   = document.getElementById('deleteActivePhotoBtn');

    function getSlideIndexForPin(pin) {
        if (pin.item_photo_id !== null && pin.item_photo_id !== undefined) {
            const idx = photos.findIndex(ph => ph.id === pin.item_photo_id);
            if (idx >= 0) return idx;
        }
        return 0;
    }

    function getActivePhoto() {
        return photos[activeSlide] || photos[0] || null;
    }

    // ── Live Grade Calculation ──────────────────────────────
    const sliders = [
        { el: document.getElementById('color_score'),            out: document.getElementById('valColor') },
        { el: document.getElementById('stitching_score'),        out: document.getElementById('valStitch') },
        { el: document.getElementById('stain_score'),            out: document.getElementById('valStain') },
        { el: document.getElementById('tag_completeness_score'), out: document.getElementById('valTag') },
    ];
    const totalEl = document.getElementById('liveTotalScore');
    const badgeEl = document.getElementById('liveGradeBadge');

    function computeGrade(total) {
        if (total >= 90) return { code: 'S', label: 'Grade S · Mint',      cls: 'badge-grade-s' };
        if (total >= 75) return { code: 'A', label: 'Grade A · Excellent', cls: 'badge-grade-a' };
        if (total >= 60) return { code: 'B', label: 'Grade B · Good',      cls: 'badge-grade-b' };
        return                  { code: 'C', label: 'Grade C · Fair',      cls: 'badge-grade-c' };
    }

    function updateGradePreview() {
        let total = 0;
        sliders.forEach(s => {
            const v = parseInt(s.el.value, 10) || 0;
            s.out.textContent = v;
            total += v;
        });
        totalEl.textContent = total;
        const g = computeGrade(total);
        badgeEl.textContent = g.label;
        badgeEl.className = 'grade-pill ' + g.cls;
        badgeEl.style.fontSize = '14px';
        badgeEl.style.padding = '6px 14px';
    }

    sliders.forEach(s => s.el.addEventListener('input', updateGradePreview));
    updateGradePreview();

    // ── Render Defect Pins (Overlay + Editable List) ────────
    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function renderGalleryChrome() {
        if (activeSlide >= photos.length) activeSlide = Math.max(0, photos.length - 1);
        const curPhoto = getActivePhoto();
        if (curPhoto && qcTargetImg) {
            qcTargetImg.src = '/' + curPhoto.photo_path;
        }
        if (slideBadge) {
            slideBadge.textContent = `Foto ${activeSlide + 1} / ${Math.max(1, photos.length)}`;
        }
        if (photoTotalEl) {
            photoTotalEl.textContent = String(photos.length);
        }
        if (prevSlideBtn) prevSlideBtn.style.display = photos.length > 1 ? '' : 'none';
        if (nextSlideBtn) nextSlideBtn.style.display = photos.length > 1 ? '' : 'none';
        if (setCoverBtn) setCoverBtn.disabled = (activeSlide === 0 || photos.length <= 1);
        if (delPhotoBtn) delPhotoBtn.disabled = (photos.length <= 1);

        if (thumbsStrip) {
            thumbsStrip.innerHTML = '';
            photos.forEach((ph, sIdx) => {
                const countOnSlide = pins.filter(p => getSlideIndexForPin(p) === sIdx).length;
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'gallery-thumb-btn' + (sIdx === activeSlide ? ' is-active' : '');
                btn.dataset.slideIdx = String(sIdx);
                btn.innerHTML = `
                    <img src="/${escapeHtml(ph.photo_path)}" alt="Slide #${sIdx + 1}" onerror="this.onerror=null; this.src='/assets/img/sample/placeholder.svg';">
                    ${sIdx === 0 ? '<span class="thumb-cover-tag">Utama</span>' : ''}
                    ${countOnSlide > 0 ? `<span class="thumb-pin-badge" title="${countOnSlide} titik cacat">${countOnSlide}</span>` : ''}
                `;
                btn.addEventListener('click', function () {
                    activeSlide = sIdx;
                    renderPins();
                });
                thumbsStrip.appendChild(btn);
            });
        }
    }

    function renderPins() {
        renderGalleryChrome();
        pinCountEl.textContent = pins.length;
        pinsOverlay.innerHTML = '';
        pinsList.innerHTML = '';

        if (pins.length === 0) {
            pinsList.innerHTML = '<div class="text-muted" style="font-size:12px;padding:10px;background:var(--color-bg);border-radius:8px;">Belum ada titik cacat ditandai (barang mulus / klik slide foto untuk menambahkan).</div>';
            return;
        }

        pins.forEach((pin, idx) => {
            const pinSlideIdx = getSlideIndexForPin(pin);

            // Render marker on image ONLY for the currently active slide
            if (pinSlideIdx === activeSlide) {
                const dot = document.createElement('span');
                dot.className = 'defect-pin-marker ' + (pin.severity === 'Moderate' ? 'pin-moderate' : 'pin-minor');
                dot.style.left = pin.coord_x + '%';
                dot.style.top  = pin.coord_y + '%';
                dot.textContent = idx + 1;
                dot.title = `#${idx + 1} (Foto #${pinSlideIdx + 1}): ${pin.defect_type} (${pin.severity})`;
                pinsOverlay.appendChild(dot);
            }

            // Editor card (shows all pins across all slides with quick jump-to-slide button)
            const card = document.createElement('div');
            card.className = 'defect-pin-editor-row' + (pinSlideIdx === activeSlide ? ' is-active-slide-pin' : '');

            const knownTypes = defectTypes.includes(pin.defect_type) ? defectTypes : [pin.defect_type, ...defectTypes];
            const typeOptions = knownTypes.map(t =>
                `<option value="${escapeHtml(t)}" ${pin.defect_type === t ? 'selected' : ''}>${escapeHtml(t)}</option>`
            ).join('');

            card.innerHTML = `
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;gap:6px;flex-wrap:wrap;">
                    <strong style="font-size:12px;display:flex;align-items:center;gap:5px;flex-wrap:wrap;">
                        <span class="pin-index-badge ${pin.severity === 'Moderate' ? 'pin-moderate' : 'pin-minor'}">${idx + 1}</span>
                        <button type="button" class="pin-slide-chip btn-jump-slide" data-slide-idx="${pinSlideIdx}" title="Buka Foto #${pinSlideIdx + 1}">
                            Foto #${pinSlideIdx + 1}
                        </button>
                        <span>(${pin.coord_x.toFixed(1)}%, ${pin.coord_y.toFixed(1)}%)</span>
                    </strong>
                    <button type="button" class="btn-remove-pin" data-idx="${idx}" title="Hapus pin">&times;</button>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-bottom:6px;">
                    <select class="form-control pin-type-input" data-idx="${idx}" style="padding:6px 8px;font-size:12px;">
                        ${typeOptions}
                    </select>
                    <select class="form-control pin-sev-input" data-idx="${idx}" style="padding:6px 8px;font-size:12px;">
                        <option value="Minor" ${pin.severity === 'Minor' ? 'selected' : ''}>Minor</option>
                        <option value="Moderate" ${pin.severity === 'Moderate' ? 'selected' : ''}>Moderate</option>
                    </select>
                </div>
                <input type="text" class="form-control pin-desc-input" data-idx="${idx}"
                       style="padding:6px 10px;font-size:12px;"
                       placeholder="Deskripsi singkat cacat di titik ini…"
                       value="${escapeHtml(pin.description)}" maxlength="255">
            `;
            pinsList.appendChild(card);
        });
    }

    prevSlideBtn?.addEventListener('click', function (e) {
        e.stopPropagation();
        if (photos.length <= 1) return;
        activeSlide = (activeSlide - 1 + photos.length) % photos.length;
        renderPins();
    });
    nextSlideBtn?.addEventListener('click', function (e) {
        e.stopPropagation();
        if (photos.length <= 1) return;
        activeSlide = (activeSlide + 1) % photos.length;
        renderPins();
    });

    // Click on image to add a defect pin bound to the active slide photo
    canvasWrap.addEventListener('click', function (e) {
        if (e.target.closest('.defect-pin-marker') || e.target.closest('.gallery-nav-btn')) return;
        const rect = canvasWrap.getBoundingClientRect();
        const x = Math.max(0, Math.min(100, ((e.clientX - rect.left) / rect.width) * 100));
        const y = Math.max(0, Math.min(100, ((e.clientY - rect.top) / rect.height) * 100));
        const curPhoto = getActivePhoto();
        pins.push({
            item_photo_id: curPhoto ? curPhoto.id : null,
            coord_x: Math.round(x * 100) / 100,
            coord_y: Math.round(y * 100) / 100,
            defect_type: defaultDefect,
            severity: 'Minor',
            description: 'Tanda pakai minor pada area ini'
        });
        renderPins();
    });

    // Pin list input & remove / jump-to-slide handlers
    pinsList.addEventListener('input', function (e) {
        const idx = parseInt(e.target.dataset.idx, 10);
        if (isNaN(idx) || !pins[idx]) return;
        if (e.target.classList.contains('pin-desc-input')) {
            pins[idx].description = e.target.value;
        }
    });

    pinsList.addEventListener('change', function (e) {
        const idx = parseInt(e.target.dataset.idx, 10);
        if (isNaN(idx) || !pins[idx]) return;
        if (e.target.classList.contains('pin-type-input')) {
            pins[idx].defect_type = e.target.value;
        } else if (e.target.classList.contains('pin-sev-input')) {
            pins[idx].severity = e.target.value;
            renderPins();
        }
    });

    pinsList.addEventListener('click', function (e) {
        const jumpBtn = e.target.closest('.btn-jump-slide');
        if (jumpBtn) {
            const sIdx = parseInt(jumpBtn.dataset.slideIdx, 10);
            if (!isNaN(sIdx) && sIdx >= 0 && sIdx < photos.length) {
                activeSlide = sIdx;
                renderPins();
                canvasWrap.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
            return;
        }
        const btn = e.target.closest('.btn-remove-pin');
        if (!btn) return;
        const idx = parseInt(btn.dataset.idx, 10);
        pins.splice(idx, 1);
        renderPins();
    });

    document.getElementById('clearPinsBtn')?.addEventListener('click', function () {
        pins = [];
        renderPins();
    });

    renderPins();

    // ── Studio QC Multi-Photo Manager (Add / Replace / Set Cover / Delete) ──
    function syncPhotosFromResponse(data) {
        if (Array.isArray(data.photos)) {
            photos = data.photos.map(ph => ({
                id: ph.id !== null ? parseInt(ph.id, 10) : null,
                photo_path: String(ph.photo_path),
                sort_order: parseInt(ph.sort_order || '0', 10)
            }));
        }
        if (data.cover || data.photo) {
            const activeThumb = document.querySelector('.qc-queue-item.active .qc-queue-thumb');
            if (activeThumb) activeThumb.src = '/' + (data.cover || data.photo) + '?t=' + Date.now();
        }
        renderPins();
    }

    const qcAddPhotoInput = document.getElementById('qcAddPhotoInput');
    const addQcPhotoBtn   = document.getElementById('addQcPhotoBtn');
    if (addQcPhotoBtn && qcAddPhotoInput) {
        addQcPhotoBtn.addEventListener('click', async function () {
            const files = [...(qcAddPhotoInput.files || [])];
            if (files.length === 0) {
                showToast('Pilih minimal 1 foto untuk ditambahkan.', 'error');
                return;
            }
            if (photos.length + files.length > maxPhotos) {
                showToast(`Maksimal ${maxPhotos} foto per barang (sisa slot: ${Math.max(0, maxPhotos - photos.length)}).`, 'error');
                return;
            }

            addQcPhotoBtn.disabled = true;
            const prevHtml = addQcPhotoBtn.innerHTML;
            addQcPhotoBtn.innerHTML = '<i class="bi bi-hourglass-split"></i> Mengunggah…';

            try {
                const fd = new FormData();
                fd.append('action', 'add_photo');
                fd.append('item_id', String(itemId));
                for (const rawFile of files) {
                    const optRes = typeof window.optimizeImageFile === 'function'
                        ? await window.optimizeImageFile(rawFile)
                        : { file: rawFile };
                    fd.append('photos[]', optRes.file);
                }

                const res = await fetch('/api/qc_submit.php', { method: 'POST', body: fd });
                const data = await res.json();
                if (data.success) {
                    syncPhotosFromResponse(data);
                    activeSlide = Math.max(0, photos.length - 1);
                    renderPins();
                    qcAddPhotoInput.value = '';
                    showToast(data.message);
                } else {
                    showToast(data.message || 'Gagal menambahkan foto.', 'error');
                }
            } catch {
                showToast('Koneksi error saat menambah foto.', 'error');
            } finally {
                addQcPhotoBtn.disabled = false;
                addQcPhotoBtn.innerHTML = prevHtml;
            }
        });
    }

    const qcPhotoInput = document.getElementById('qcPhotoInput');
    const uploadQcPhotoBtn = document.getElementById('uploadQcPhotoBtn');
    if (uploadQcPhotoBtn && qcPhotoInput) {
        uploadQcPhotoBtn.addEventListener('click', async function () {
            const rawFile = qcPhotoInput.files[0];
            if (!rawFile) {
                showToast('Pilih file foto terlebih dahulu.', 'error');
                return;
            }
            uploadQcPhotoBtn.disabled = true;
            const prevHtml = uploadQcPhotoBtn.innerHTML;
            uploadQcPhotoBtn.innerHTML = '<i class="bi bi-hourglass-split"></i> Mengunggah…';

            try {
                const optRes = typeof window.optimizeImageFile === 'function'
                    ? await window.optimizeImageFile(rawFile)
                    : { file: rawFile };
                const curPhoto = getActivePhoto();

                const fd = new FormData();
                fd.append('action', 'upload_photo');
                fd.append('item_id', String(itemId));
                if (curPhoto && curPhoto.id) {
                    fd.append('photo_id', String(curPhoto.id));
                }
                fd.append('photo', optRes.file);

                const res = await fetch('/api/qc_submit.php', { method: 'POST', body: fd });
                const data = await res.json();
                if (data.success) {
                    syncPhotosFromResponse(data);
                    qcPhotoInput.value = '';
                    showToast(data.message);
                } else {
                    showToast(data.message || 'Gagal mengunggah foto QC.', 'error');
                }
            } catch {
                showToast('Koneksi error saat mengunggah foto.', 'error');
            } finally {
                uploadQcPhotoBtn.disabled = false;
                uploadQcPhotoBtn.innerHTML = prevHtml;
            }
        });
    }

    if (setCoverBtn) {
        setCoverBtn.addEventListener('click', async function () {
            const curPhoto = getActivePhoto();
            if (!curPhoto || !curPhoto.id || activeSlide === 0) return;
            setCoverBtn.disabled = true;
            try {
                const res = await fetch('/api/qc_submit.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'set_cover_photo', item_id: itemId, photo_id: curPhoto.id })
                });
                const data = await res.json();
                if (data.success) {
                    activeSlide = 0;
                    syncPhotosFromResponse(data);
                    showToast(data.message);
                } else {
                    showToast(data.message || 'Gagal mengubah foto utama.', 'error');
                    renderPins();
                }
            } catch {
                showToast('Koneksi error.', 'error');
                renderPins();
            }
        });
    }

    if (delPhotoBtn) {
        delPhotoBtn.addEventListener('click', async function () {
            const curPhoto = getActivePhoto();
            if (!curPhoto || !curPhoto.id || photos.length <= 1) return;
            if (!confirm(`Hapus Foto #${activeSlide + 1} dari galeri? Titik Defect Pin pada foto ini juga akan terhapus.`)) return;
            delPhotoBtn.disabled = true;
            try {
                const res = await fetch('/api/qc_submit.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'delete_photo', item_id: itemId, photo_id: curPhoto.id })
                });
                const data = await res.json();
                if (data.success) {
                    pins = pins.filter(p => p.item_photo_id !== curPhoto.id);
                    activeSlide = Math.max(0, activeSlide - 1);
                    syncPhotosFromResponse(data);
                    showToast(data.message);
                } else {
                    showToast(data.message || 'Gagal menghapus foto.', 'error');
                    renderPins();
                }
            } catch {
                showToast('Koneksi error.', 'error');
                renderPins();
            }
        });
    }

    // ── Receive Inbound Button ──────────────────────────────
    const receiveBtn = document.getElementById('receiveInboundBtn');
    if (receiveBtn) {
        receiveBtn.addEventListener('click', async function () {
            receiveBtn.disabled = true;
            try {
                const res = await fetch('/api/qc_submit.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'receive', item_id: itemId })
                });
                const data = await res.json();
                if (data.success) {
                    showToast(data.message);
                    setTimeout(() => location.reload(), 700);
                } else {
                    showToast(data.message || 'Gagal menerima paket.', 'error');
                    receiveBtn.disabled = false;
                }
            } catch {
                showToast('Koneksi error.', 'error');
                receiveBtn.disabled = false;
            }
        });
    }

    // ── Approve & Publish QC Form ───────────────────────────
    const qcForm = document.getElementById('qcGradingForm');
    if (qcForm) {
        qcForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            const submitBtn = document.getElementById('approveQcBtn');
            submitBtn.disabled = true;

            const rawW = (document.getElementById('actual_width_cm')?.value || '').trim();
            const rawL = (document.getElementById('actual_length_cm')?.value || '').trim();
            const checkedTests = [...document.querySelectorAll('.qc-preflight-check:checked')].map(el => el.value);
            const payload = {
                action: 'approve',
                item_id: itemId,
                color_score: parseInt(document.getElementById('color_score').value, 10),
                stitching_score: parseInt(document.getElementById('stitching_score').value, 10),
                stain_score: parseInt(document.getElementById('stain_score').value, 10),
                tag_completeness_score: parseInt(document.getElementById('tag_completeness_score').value, 10),
                actual_width_cm: rawW !== '' ? parseFloat(rawW) : null,
                actual_length_cm: rawL !== '' ? parseFloat(rawL) : null,
                qc_summary: document.getElementById('qc_summary').value.trim(),
                checked_tests: checkedTests,
                defect_pins: pins
            };

            try {
                const res = await fetch('/api/qc_submit.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();
                if (data.success) {
                    showToast(data.message);
                    setTimeout(() => {
                        window.location.href = '/qc_dashboard.php?tab=listed&inspect=' + itemId;
                    }, 900);
                } else {
                    showToast(data.message || 'Gagal menyimpan QC.', 'error');
                    submitBtn.disabled = false;
                }
            } catch {
                showToast('Koneksi error.', 'error');
                submitBtn.disabled = false;
            }
        });
    }

    // ── Reject Item Button ──────────────────────────────────
    const rejectBtn = document.getElementById('rejectQcBtn');
    if (rejectBtn) {
        rejectBtn.addEventListener('click', async function () {
            const reasonCode = document.getElementById('rejectReasonCode')?.value.trim() || '';
            const reason     = document.getElementById('rejectReason')?.value.trim() || '';
            if (!reasonCode) {
                showToast('Pilih kode alasan penolakan QC terlebih dahulu.', 'error');
                return;
            }
            if (reason.length < 5) {
                showToast('Isi catatan detail penolakan minimal 5 karakter.', 'error');
                return;
            }
            if (!confirm('Yakin menolak barang ini dan menandainya untuk dikembalikan ke Seller?')) return;

            rejectBtn.disabled = true;
            try {
                const res = await fetch('/api/qc_submit.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'reject',
                        item_id: itemId,
                        rejection_reason_code: reasonCode,
                        warehouse_notes: reason
                    })
                });
                const data = await res.json();
                if (data.success) {
                    showToast(data.message);
                    setTimeout(() => {
                        window.location.href = '/qc_dashboard.php?tab=rejected&inspect=' + itemId;
                    }, 800);
                } else {
                    showToast(data.message || 'Gagal menolak barang.', 'error');
                    rejectBtn.disabled = false;
                }
            } catch {
                showToast('Koneksi error.', 'error');
                rejectBtn.disabled = false;
            }
        });
    }
})();
</script>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
