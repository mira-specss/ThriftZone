<?php
/**
 * wardrobe.php – Digital Wardrobe, Eco-Impact Meter & Seller Wallet Hub (V2).
 * - Displays user's Eco-Impact Meter (CO2 saved kg, Water saved liters, Eco Points & Eco Level progress)
 * - Displays Seller Wallet Balance (settled escrow payouts) & Pending Escrow summary
 * - Lists Buyer's Digital Wardrobe items with Product Passport (asset_uid & cycle_count)
 * - Provides 1-Click "Re-Thrift" modal calling api/rethrift.php
 * - Shows recent Eco-Impact Logs & Payout Ledger history
 */

session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/v2_helpers.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php');
    exit;
}

$pageTitle = 'Digital Wardrobe & Eco-Impact';
$userId    = (int) $_SESSION['user_id'];

$user          = null;
$wardrobeItems = [];
$ecoLogs       = [];
$payoutLogs    = [];
$withdrawLogs  = [];
$escrowHeldSum = 0.0;
$escrowHeldCnt = 0;

try {
    $db   = getDB();
    $user = getCurrentUser($db);

    if (!$user) {
        header('Location: /login.php');
        exit;
    }

    // Load Digital Wardrobe items
    $wStmt = $db->prepare(
        'SELECT dw.id AS wardrobe_id, dw.item_id, dw.order_id, dw.asset_uid,
                dw.wardrobe_status, dw.rethrift_item_id, dw.acquired_at,
                i.title, i.price, i.photo, i.cycle_count, i.size,
                c.name AS category_name,
                g.assigned_grade, g.total_score,
                ri.asset_uid AS rethrift_asset_uid,
                ri.cycle_count AS rethrift_cycle_count,
                ri.consignment_status AS rethrift_status,
                ci.tracking_number AS rethrift_tracking,
                ci.courier_name AS rethrift_courier
         FROM digital_wardrobe dw
         JOIN items i ON i.id = dw.item_id
         JOIN categories c ON c.id = i.category_id
         LEFT JOIN item_qc_gradings g ON g.item_id = i.id
         LEFT JOIN items ri ON ri.id = dw.rethrift_item_id
         LEFT JOIN consignment_inbounds ci ON ci.item_id = dw.rethrift_item_id
         WHERE dw.owner_id = ?
         ORDER BY dw.acquired_at DESC'
    );
    $wStmt->execute([$userId]);
    $wardrobeItems = $wStmt->fetchAll();

    // Load recent Eco-Impact logs (Buyer & Seller contributions)
    $eStmt = $db->prepare(
        'SELECT el.order_id, el.actor_role, el.co2_saved_kg, el.water_saved_liters,
                el.points_earned, el.created_at, i.title AS item_title, i.asset_uid
         FROM eco_impact_logs el
         JOIN items i ON i.id = el.item_id
         WHERE el.user_id = ?
         ORDER BY el.created_at DESC
         LIMIT 15'
    );
    $eStmt->execute([$userId]);
    $ecoLogs = $eStmt->fetchAll();

    // Load Seller Payout Ledger summary & recent rows
    $heldStmt = $db->prepare(
        "SELECT COUNT(*) AS cnt, COALESCE(SUM(net_payout), 0) AS total_held
         FROM payout_ledger
         WHERE seller_id = ? AND payout_status = 'ESCROW_HELD'"
    );
    $heldStmt->execute([$userId]);
    $heldRow       = $heldStmt->fetch();
    $escrowHeldCnt = (int) ($heldRow['cnt'] ?? 0);
    $escrowHeldSum = (float) ($heldRow['total_held'] ?? 0);

    $pStmt = $db->prepare(
        'SELECT pl.order_id, pl.gross_amount, pl.commission_rate, pl.commission_amount,
                pl.net_payout, pl.payout_status, pl.settled_at, pl.created_at,
                i.title AS item_title
         FROM payout_ledger pl
         JOIN order_items oi ON oi.id = pl.order_item_id
         JOIN items i ON i.id = oi.item_id
         WHERE pl.seller_id = ?
         ORDER BY pl.created_at DESC
         LIMIT 15'
    );
    $pStmt->execute([$userId]);
    $payoutLogs = $pStmt->fetchAll();

    // Load Seller withdrawal requests history
    $wdLogStmt = $db->prepare(
        'SELECT id, amount, bank_name, account_number, account_holder,
                withdrawal_status, transfer_reference, transfer_proof,
                admin_notes, processed_at, created_at
         FROM seller_withdrawals
         WHERE seller_id = ?
         ORDER BY created_at DESC
         LIMIT 15'
    );
    $wdLogStmt->execute([$userId]);
    $withdrawLogs = $wdLogStmt->fetchAll();
} catch (PDOException $e) {
    $user = $user ?? [
        'name'                   => $_SESSION['user_name'] ?? 'Member',
        'wallet_balance'         => 0,
        'eco_co2_saved_kg'       => 0,
        'eco_water_saved_liters' => 0,
        'eco_points'             => 0,
        'eco_level'              => 'Eco Starter',
    ];
}

$ecoPoints   = (int) ($user['eco_points'] ?? 0);
$co2Saved    = (float) ($user['eco_co2_saved_kg'] ?? 0);
$waterSaved  = (float) ($user['eco_water_saved_liters'] ?? 0);
$walletBal   = (float) ($user['wallet_balance'] ?? 0);
$ecoProgress = getEcoLevelProgress($ecoPoints);

// Relatable environmental equivalents
$carKmAvoided   = (int) round($co2Saved / 0.12);     // ~120g CO2/km passenger car
$drinkingDays   = (int) round($waterSaved / 2.0);    // ~2L/day drinking water

$wardrobeStatusMeta = [
    'OWNED'            => ['label' => 'Dimiliki (Siap Re-Thrift)', 'class' => 'status-delivered'],
    'RETHRIFT_PENDING' => ['label' => 'Re-Thrift Menunggu QC',     'class' => 'status-pending'],
    'RETHRIFTED'       => ['label' => 'Sudah Di-Re-Thrift',        'class' => 'status-paid'],
];

$payoutStatusMeta = [
    'ESCROW_HELD' => ['label' => 'Ditahan Escrow', 'class' => 'status-pending'],
    'SETTLED'     => ['label' => 'Cair ke Wallet', 'class' => 'status-delivered'],
    'CANCELLED'   => ['label' => 'Dibatalkan',     'class' => 'status-cancelled'],
];

$withdrawStatusMeta = [
    'PENDING'  => ['label' => 'Menunggu Transfer Admin', 'class' => 'status-pending'],
    'PAID'     => ['label' => 'Sudah Ditransfer',        'class' => 'status-delivered'],
    'REJECTED' => ['label' => 'Ditolak (Saldo Kembali)', 'class' => 'status-cancelled'],
];

include __DIR__ . '/includes/header.php';
?>

<main>
<div class="container page-wrap">

    <!-- Top Heading -->
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
        <div>
            <h1 class="section-title mb-0" style="margin-bottom:4px;">
                <i class="bi bi-recycle" style="color:var(--color-teal)"></i>
                Digital Wardrobe &amp; Eco-Impact Meter
            </h1>
            <p class="text-muted" style="font-size:13px;">
                Halo, <strong><?= htmlspecialchars($user['name']) ?></strong>! Pantau jejak sirkular, saldo penjualan, dan putar kembali koleksimu lewat 1-Click Re-Thrift.
            </p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a href="/orders.php" class="btn btn-secondary btn-sm"><i class="bi bi-box-seam"></i> Pesanan Saya</a>
            <a href="/sell.php" class="btn btn-primary btn-sm"><i class="bi bi-plus-circle"></i> Titip Jual Baru</a>
        </div>
    </div>

    <!-- 1. Eco-Impact Meter + Seller Wallet Dashboard -->
    <section class="eco-dashboard-grid mb-3">
        <!-- Eco-Level Card -->
        <div class="eco-metric-card eco-card-hero">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;">
                <div>
                    <div class="eco-card-eyebrow">Eco-Impact Tier</div>
                    <div class="eco-level-name">
                        <i class="bi bi-award-fill" style="color:var(--color-amber)"></i>
                        <?= htmlspecialchars($ecoProgress['level']) ?>
                    </div>
                </div>
                <div class="eco-points-pill">
                    <?= number_format($ecoPoints, 0, ',', '.') ?> pts
                </div>
            </div>
            <div class="eco-progress-track">
                <div class="eco-progress-fill" style="width:<?= (int) $ecoProgress['percent'] ?>%;"></div>
            </div>
            <div style="font-size:12px;opacity:.85;">
                <?php if ($ecoProgress['next_level']): ?>
                    Butuh <strong><?= number_format($ecoProgress['remaining'], 0, ',', '.') ?> pts</strong> lagi untuk naik ke
                    <strong><?= htmlspecialchars($ecoProgress['next_level']) ?></strong>
                <?php else: ?>
                    Pencapaian tertinggi! Terima kasih telah menjadi pelopor ekonomi sirkular.
                <?php endif; ?>
            </div>
        </div>

        <!-- CO2 Saved -->
        <div class="eco-metric-card">
            <div class="eco-card-eyebrow"><i class="bi bi-cloud-check-fill" style="color:var(--color-teal)"></i> Emisi CO₂ Dihemat</div>
            <div class="eco-big-num"><?= number_format($co2Saved, 2, ',', '.') ?> <small>kg CO₂</small></div>
            <div class="eco-sub-note">
                Setara menghindari <strong><?= number_format($carKmAvoided, 0, ',', '.') ?> km</strong> perjalanan mobil berbahan bakar bensin.
            </div>
        </div>

        <!-- Water Saved -->
        <div class="eco-metric-card">
            <div class="eco-card-eyebrow"><i class="bi bi-droplet-fill" style="color:#0284c7"></i> Air Bersih Dihemat</div>
            <div class="eco-big-num"><?= number_format($waterSaved, 0, ',', '.') ?> <small>Liter</small></div>
            <div class="eco-sub-note">
                Setara kebutuhan air minum manusia selama <strong><?= number_format($drinkingDays, 0, ',', '.') ?> hari</strong>.
            </div>
        </div>

        <!-- Seller Wallet Balance -->
        <div class="eco-metric-card">
            <div class="eco-card-eyebrow"><i class="bi bi-wallet2" style="color:var(--color-amber)"></i> Saldo Wallet Seller</div>
            <div class="eco-big-num" style="color:var(--color-teal);">Rp<?= number_format($walletBal, 0, ',', '.') ?></div>
            <div class="eco-sub-note">
                <?php if ($escrowHeldCnt > 0): ?>
                    Tertahan di Escrow: <strong>Rp<?= number_format($escrowHeldSum, 0, ',', '.') ?></strong> (<?= $escrowHeldCnt ?> item).
                <?php else: ?>
                    Payout bersih Seller (82%–91% sesuai tier harga) otomatis cair saat pembeli menekan Pesanan Selesai.
                <?php endif; ?>
            </div>
            <button
                type="button"
                id="openWithdrawModalBtn"
                class="btn btn-primary btn-sm"
                style="margin-top:auto;width:100%;"
                <?= $walletBal < 10000 ? 'disabled title="Minimal saldo Rp10.000 untuk ditarik"' : '' ?>
            >
                <i class="bi bi-bank"></i>
                <?= $walletBal >= 10000 ? 'Tarik Saldo ke Bank / E-Wallet' : 'Min. Tarik Rp10.000' ?>
            </button>
        </div>
    </section>

    <!-- 2. Digital Wardrobe Section -->
    <section class="mt-3" style="margin-top:32px;">
        <h2 class="section-title">
            <i class="bi bi-bag-heart-fill" style="color:var(--color-teal)"></i>
            Lemari Digital Saya (<?= count($wardrobeItems) ?> Koleksi)
        </h2>

        <?php if (empty($wardrobeItems)): ?>
            <div class="empty-state" style="background:var(--color-card);border-radius:var(--radius-lg);box-shadow:var(--shadow-sm);">
                <i class="bi bi-stars"></i>
                <h3>Lemari Digital masih kosong</h3>
                <p>Setiap barang yang pesanannya sudah kamu selesaikan (<strong>Pesanan Selesai</strong>) akan otomatis tersimpan di sini beserta Digital Product Passport-nya.</p>
                <div style="display:flex;gap:10px;flex-wrap:wrap;justify-content:center;margin-top:8px;">
                    <a href="/orders.php" class="btn btn-outline">Cek Pesanan Saya</a>
                    <a href="/" class="btn btn-primary">Jelajahi Barang</a>
                </div>
            </div>
        <?php else: ?>
            <div class="wardrobe-grid">
                <?php foreach ($wardrobeItems as $wi): ?>
                    <?php
                        $wsMeta    = $wardrobeStatusMeta[$wi['wardrobe_status']] ?? $wardrobeStatusMeta['OWNED'];
                        $gMeta     = !empty($wi['assigned_grade']) ? getGradeMeta($wi['assigned_grade']) : null;
                        $suggested = max(1000, (int) round((int) $wi['price'] * 0.85));
                        $daysOwned = getWardrobeOwnershipDays((string) $wi['acquired_at']);
                        $daysLabel = $daysOwned === 0 ? 'Hari ini' : ($daysOwned . ' hari');
                        $showRethriftReminder = ($wi['wardrobe_status'] === 'OWNED' && $daysOwned >= 60);
                    ?>
                    <article class="wardrobe-card">
                        <div class="wardrobe-card-top">
                            <img
                                src="/<?= htmlspecialchars($wi['photo']) ?>"
                                alt="<?= htmlspecialchars($wi['title']) ?>"
                                class="wardrobe-card-img"
                                onerror="this.onerror=null; this.src='/assets/img/sample/placeholder.svg';"
                            >
                            <span class="card-cycle-float" style="left:10px;right:auto;">
                                <i class="bi bi-recycle"></i> Cycle #<?= (int) $wi['cycle_count'] ?>
                            </span>
                            <?php if ($gMeta): ?>
                                <span class="card-grade-float <?= $gMeta['class'] ?>"><?= htmlspecialchars($gMeta['short']) ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="wardrobe-card-body">
                            <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap;">
                                <span class="order-status <?= $wsMeta['class'] ?>" style="font-size:10px;padding:2px 9px;">
                                    <?= htmlspecialchars($wsMeta['label']) ?>
                                </span>
                                <span style="font-size:11px;color:var(--color-gray);"><?= htmlspecialchars($wi['category_name']) ?></span>
                            </div>

                            <h3 class="wardrobe-card-title">
                                <a href="/item.php?id=<?= $wi['item_id'] ?>" style="color:var(--color-navy);">
                                    <?= htmlspecialchars($wi['title']) ?>
                                </a>
                            </h3>

                            <div class="wardrobe-passport-row">
                                <div><i class="bi bi-qr-code"></i> Passport: <code><?= htmlspecialchars($wi['asset_uid']) ?></code></div>
                                <div>
                                    <i class="bi bi-calendar-check"></i>
                                    Dimiliki sejak: <?= date('d M Y', strtotime($wi['acquired_at'])) ?>
                                    <?php if ($wi['wardrobe_status'] === 'OWNED'): ?>
                                        <strong>(<?= htmlspecialchars($daysLabel) ?>)</strong>
                                    <?php endif; ?>
                                </div>
                                <div><i class="bi bi-tag"></i> Harga Beli: <strong>Rp<?= number_format($wi['price'], 0, ',', '.') ?></strong></div>
                            </div>

                            <?php if ($showRethriftReminder): ?>
                                <div class="rethrift-reminder-badge">
                                    <i class="bi bi-stars"></i>
                                    <span>Sudah jarang dipakai? Putar kembali dengan 1-Click Re-Thrift!</span>
                                </div>
                            <?php endif; ?>

                            <?php if ($wi['wardrobe_status'] === 'OWNED'): ?>
                                <button
                                    type="button"
                                    class="btn btn-primary btn-sm open-rethrift-btn"
                                    style="width:100%;margin-top:auto;"
                                    data-wardrobe-id="<?= (int) $wi['wardrobe_id'] ?>"
                                    data-title="<?= htmlspecialchars($wi['title']) ?>"
                                    data-asset-uid="<?= htmlspecialchars($wi['asset_uid']) ?>"
                                    data-next-cycle="<?= (int) $wi['cycle_count'] + 1 ?>"
                                    data-suggested-price="<?= $suggested ?>"
                                >
                                    <i class="bi bi-arrow-repeat"></i> 1-Click "Re-Thrift" Sekarang
                                </button>
                            <?php else: ?>
                                <div class="rethrift-trace-box">
                                    <div>
                                        <strong>Jejak Re-Thrift (Cycle #<?= (int) ($wi['rethrift_cycle_count'] ?? ((int) $wi['cycle_count'] + 1)) ?>):</strong>
                                    </div>
                                    <?php if (!empty($wi['rethrift_asset_uid'])): ?>
                                        <div>Passport Baru: <code><?= htmlspecialchars($wi['rethrift_asset_uid']) ?></code></div>
                                    <?php endif; ?>
                                    <?php if (!empty($wi['rethrift_tracking'])): ?>
                                        <div>Resi Inbound: <code><?= htmlspecialchars($wi['rethrift_tracking']) ?></code></div>
                                    <?php endif; ?>
                                    <?php if (!empty($wi['rethrift_item_id'])): ?>
                                        <a href="/item.php?id=<?= (int) $wi['rethrift_item_id'] ?>" style="font-size:12px;font-weight:600;">
                                            Lihat Item Re-Thrift &rarr;
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- 3. Recent Eco-Impact Logs & Payout Ledger -->
    <section class="history-two-col mt-3" style="margin-top:36px;">
        <!-- Eco-Impact Logs -->
        <div class="history-card">
            <h3><i class="bi bi-globe-asia-australia" style="color:var(--color-teal)"></i> Riwayat Eco-Impact</h3>
            <?php if (empty($ecoLogs)): ?>
                <p class="text-muted" style="font-size:13px;">Belum ada log dampak lingkungan. Selesaikan pesanan atau jual barang untuk mulai mengumpulkan Eco Points!</p>
            <?php else: ?>
                <div style="overflow-x:auto;">
                    <table class="cart-table compact-table">
                        <thead>
                            <tr>
                                <th>Barang &amp; Peran</th>
                                <th>CO₂</th>
                                <th>Air</th>
                                <th>Poin</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($ecoLogs as $el): ?>
                            <tr>
                                <td>
                                    <div style="font-weight:600;font-size:13px;"><?= htmlspecialchars($el['item_title']) ?></div>
                                    <span class="order-status <?= $el['actor_role'] === 'BUYER' ? 'status-paid' : 'status-packed' ?>"
                                          style="font-size:10px;padding:1px 7px;">
                                        <?= htmlspecialchars($el['actor_role']) ?>
                                    </span>
                                    <span style="font-size:11px;color:var(--color-gray);margin-left:4px;">
                                        <?= date('d M Y', strtotime($el['created_at'])) ?>
                                    </span>
                                </td>
                                <td style="white-space:nowrap;font-weight:600;color:#0f766e;">
                                    +<?= number_format((float) $el['co2_saved_kg'], 2) ?> kg
                                </td>
                                <td style="white-space:nowrap;">
                                    +<?= number_format((float) $el['water_saved_liters'], 0, ',', '.') ?> L
                                </td>
                                <td style="white-space:nowrap;font-weight:700;color:var(--color-amber);">
                                    +<?= (int) $el['points_earned'] ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Seller Payout Ledger -->
        <div class="history-card">
            <h3><i class="bi bi-cash-coin" style="color:var(--color-teal)"></i> Buku Besar Payout Seller (Escrow)</h3>
            <?php if (empty($payoutLogs)): ?>
                <p class="text-muted" style="font-size:13px;">Belum ada transaksi penjualan sebagai Seller. Titip jual atau Re-Thrift barangmu untuk mulai menerima payout!</p>
            <?php else: ?>
                <div style="overflow-x:auto;">
                    <table class="cart-table compact-table">
                        <thead>
                            <tr>
                                <th>Pesanan &amp; Barang</th>
                                <th>Komisi</th>
                                <th>Net Seller</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($payoutLogs as $pl): ?>
                            <?php $pm = $payoutStatusMeta[$pl['payout_status']] ?? $payoutStatusMeta['ESCROW_HELD']; ?>
                            <tr>
                                <td>
                                    <div style="font-weight:600;font-size:13px;"><?= htmlspecialchars($pl['item_title']) ?></div>
                                    <div style="font-size:11px;color:var(--color-gray);">
                                        Order #<?= str_pad($pl['order_id'], 6, '0', STR_PAD_LEFT) ?>
                                        &bull; Gross Rp<?= number_format((float) $pl['gross_amount'], 0, ',', '.') ?>
                                    </div>
                                </td>
                                <td style="white-space:nowrap;font-size:12px;color:var(--color-gray);">
                                    -Rp<?= number_format((float) $pl['commission_amount'], 0, ',', '.') ?>
                                    <div style="font-size:10px;">(<?= rtrim(rtrim((string) $pl['commission_rate'], '0'), '.') ?>%)</div>
                                </td>
                                <td style="white-space:nowrap;font-weight:700;color:var(--color-teal);">
                                    Rp<?= number_format((float) $pl['net_payout'], 0, ',', '.') ?>
                                </td>
                                <td>
                                    <span class="order-status <?= $pm['class'] ?>" style="font-size:10px;padding:2px 8px;">
                                        <?= htmlspecialchars($pm['label']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- 4. Seller Withdrawal History -->
    <section class="mt-3" style="margin-top:24px;">
        <div class="history-card">
            <h3><i class="bi bi-bank2" style="color:var(--color-teal)"></i> Riwayat Penarikan Saldo (Withdraw ke Bank / E-Wallet)</h3>
            <?php if (empty($withdrawLogs)): ?>
                <p class="text-muted" style="font-size:13px;">Belum ada pengajuan penarikan saldo. Saat saldo Wallet Seller minimal Rp10.000, klik <strong>Tarik Saldo ke Bank / E-Wallet</strong> di atas.</p>
            <?php else: ?>
                <div style="overflow-x:auto;">
                    <table class="cart-table compact-table">
                        <thead>
                            <tr>
                                <th>ID &amp; Tanggal</th>
                                <th>Rekening Tujuan</th>
                                <th>Nominal</th>
                                <th>Status &amp; Referensi Transfer</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($withdrawLogs as $wl): ?>
                            <?php $wm = $withdrawStatusMeta[$wl['withdrawal_status']] ?? $withdrawStatusMeta['PENDING']; ?>
                            <tr>
                                <td>
                                    <strong>#WD-<?= str_pad((string) $wl['id'], 5, '0', STR_PAD_LEFT) ?></strong>
                                    <div style="font-size:11px;color:var(--color-gray);"><?= date('d M Y, H:i', strtotime($wl['created_at'])) ?></div>
                                </td>
                                <td>
                                    <strong><?= htmlspecialchars($wl['bank_name']) ?></strong> &mdash; <code><?= htmlspecialchars($wl['account_number']) ?></code>
                                    <div style="font-size:11px;color:var(--color-gray);">a.n. <?= htmlspecialchars($wl['account_holder']) ?></div>
                                </td>
                                <td style="font-weight:700;color:var(--color-teal);white-space:nowrap;">
                                    Rp<?= number_format((float) $wl['amount'], 0, ',', '.') ?>
                                </td>
                                <td>
                                    <span class="order-status <?= $wm['class'] ?>" style="font-size:10px;padding:2px 8px;">
                                        <?= htmlspecialchars($wm['label']) ?>
                                    </span>
                                    <?php if (!empty($wl['transfer_reference'])): ?>
                                        <div style="font-size:11px;color:var(--color-navy);margin-top:3px;">
                                            Ref: <code><?= htmlspecialchars($wl['transfer_reference']) ?></code>
                                            <?php if (!empty($wl['transfer_proof'])): ?>
                                                &bull; <a href="/<?= htmlspecialchars($wl['transfer_proof']) ?>" target="_blank">Lihat Bukti Transfer</a>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($wl['admin_notes'])): ?>
                                        <div style="font-size:11px;color:<?= $wl['withdrawal_status'] === 'REJECTED' ? '#991b1b' : 'var(--color-gray)' ?>;margin-top:3px;">
                                            Catatan Admin: <?= htmlspecialchars($wl['admin_notes']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </section>

</div>
</main>

<!-- Seller Withdraw Modal -->
<div class="tz-modal-backdrop" id="withdrawModal" hidden>
    <div class="tz-modal" role="dialog" aria-modal="true" aria-labelledby="wdModalTitle">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
            <h3 id="wdModalTitle" style="font-size:18px;font-weight:700;">
                <i class="bi bi-bank" style="color:var(--color-teal)"></i> Tarik Saldo Seller
            </h3>
            <button type="button" class="filter-close" id="closeWithdrawModal" aria-label="Tutup">&times;</button>
        </div>

        <div class="alert alert-info" style="font-size:12px;margin-bottom:14px;">
            <i class="bi bi-wallet2"></i>
            <div>
                Saldo tersedia untuk ditarik:
                <strong>Rp<?= number_format($walletBal, 0, ',', '.') ?></strong><br>
                Admin ThriftZone akan mentransfer langsung dari rekening bank/QRIS pusat ke rekening tujuan Anda.
            </div>
        </div>

        <form id="withdrawForm">
            <div class="form-group">
                <label class="form-label" for="wdAmount">Nominal Penarikan (Rp) <span style="color:var(--color-danger)">*</span></label>
                <input type="number" id="wdAmount" class="form-control" min="10000" max="<?= (int) floor($walletBal) ?>"
                       value="<?= (int) floor($walletBal) ?>" required>
                <small class="text-muted" style="font-size:11px;">Minimal Rp10.000 · Maksimal Rp<?= number_format(floor($walletBal), 0, ',', '.') ?></small>
            </div>

            <div class="form-group">
                <label class="form-label" for="wdBank">Bank / E-Wallet Tujuan <span style="color:var(--color-danger)">*</span></label>
                <?php $defaultBank = $user['default_bank_name'] ?? ''; ?>
                <select id="wdBank" class="form-control" required>
                    <option value="">-- Pilih Bank / E-Wallet --</option>
                    <?php foreach (getSupportedWithdrawalBanks() as $bKey => $bLabel): ?>
                        <option value="<?= htmlspecialchars($bKey) ?>" <?= $defaultBank === $bKey ? 'selected' : '' ?>>
                            <?= htmlspecialchars($bLabel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="wdAccNum">Nomor Rekening / No. HP E-Wallet <span style="color:var(--color-danger)">*</span></label>
                <input type="text" id="wdAccNum" class="form-control" value="<?= htmlspecialchars($user['default_account_number'] ?? '') ?>" placeholder="Contoh: 1234567890" maxlength="30" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="wdAccHolder">Nama Pemilik Rekening <span style="color:var(--color-danger)">*</span></label>
                <input type="text" id="wdAccHolder" class="form-control" value="<?= htmlspecialchars(($user['default_account_holder'] ?? '') !== '' ? $user['default_account_holder'] : $user['name']) ?>" maxlength="100" required>
                <small class="text-muted" style="font-size:11px;">
                    Simpan rekening default di <a href="/profile.php?tab=settings">Pengaturan Profil</a> agar otomatis terisi.
                </small>
            </div>

            <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:16px;">
                <button type="button" class="btn btn-secondary btn-sm" id="cancelWithdrawBtn">Batal</button>
                <button type="submit" class="btn btn-primary btn-sm" id="confirmWithdrawBtn">
                    <i class="bi bi-send-fill"></i> Ajukan Pencairan Dana
                </button>
            </div>
        </form>
    </div>
</div>

<!-- 1-Click Re-Thrift Modal -->
<div class="tz-modal-backdrop" id="rethriftModal" hidden>
    <div class="tz-modal" role="dialog" aria-modal="true" aria-labelledby="rtModalTitle">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
            <h3 id="rtModalTitle" style="font-size:18px;font-weight:700;">
                <i class="bi bi-arrow-repeat" style="color:var(--color-teal)"></i> 1-Click "Re-Thrift"
            </h3>
            <button type="button" class="filter-close" id="closeRethriftModal" aria-label="Tutup">&times;</button>
        </div>

        <p style="font-size:13px;color:var(--color-gray);margin-bottom:14px;">
            Foto, kategori, dan deskripsi barang akan dikloning otomatis menjadi siklus sirkular baru
            (<strong id="rtNextCycleLabel">Cycle #2</strong>) beserta tiket inbound ke Gudang QC ThriftZone.
        </p>

        <div class="alert alert-info" style="font-size:12px;margin-bottom:16px;">
            <i class="bi bi-qr-code"></i>
            <div>
                <strong id="rtItemTitle"></strong><br>
                Passport Asal: <code id="rtSourceUid"></code>
            </div>
        </div>

        <form id="rethriftForm">
            <input type="hidden" id="rtWardrobeId" value="">

            <div class="form-group">
                <label class="form-label" for="rtPrice">Harga Jual Re-Thrift (Rp)</label>
                <input type="number" id="rtPrice" class="form-control" min="1000" required>
                <small class="text-muted" id="rtNetHint" style="font-size:12px;"></small>
            </div>

            <div class="form-group">
                <label class="form-label" for="rtCourier">Metode Kirim ke Gudang QC</label>
                <select id="rtCourier" class="form-control">
                    <option value="Drop-off Hub ThriftZone">Drop-off Hub ThriftZone (Kode Otomatis)</option>
                    <option value="JNE">JNE</option>
                    <option value="J&T Express">J&amp;T Express</option>
                    <option value="SiCepat">SiCepat</option>
                    <option value="GoSend / GrabExpress">GoSend / GrabExpress</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="rtTracking">Nomor Resi <span style="font-size:11px;color:var(--color-gray);">(kosongkan untuk auto-generate kode drop-off)</span></label>
                <input type="text" id="rtTracking" class="form-control" placeholder="Otomatis: RTZ-YYYYMMDD-XXXXXX" maxlength="100">
            </div>

            <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:16px;">
                <button type="button" class="btn btn-secondary btn-sm" id="cancelRethriftBtn">Batal</button>
                <button type="submit" class="btn btn-primary btn-sm" id="confirmRethriftBtn">
                    <i class="bi bi-arrow-repeat"></i> Konfirmasi 1-Click Re-Thrift
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const modal       = document.getElementById('rethriftModal');
    const closeBtn    = document.getElementById('closeRethriftModal');
    const cancelBtn   = document.getElementById('cancelRethriftBtn');
    const form        = document.getElementById('rethriftForm');
    const widInput    = document.getElementById('rtWardrobeId');
    const titleEl     = document.getElementById('rtItemTitle');
    const uidEl       = document.getElementById('rtSourceUid');
    const cycleEl     = document.getElementById('rtNextCycleLabel');
    const priceInput  = document.getElementById('rtPrice');
    const netHint     = document.getElementById('rtNetHint');
    const courierSel  = document.getElementById('rtCourier');
    const trackInput  = document.getElementById('rtTracking');
    const submitBtn   = document.getElementById('confirmRethriftBtn');

    if (!modal || !form) return;

    function updateNetHint() {
        const val = parseInt(priceInput.value || '0', 10);
        const calc = typeof window.calculateTieredCommission === 'function'
            ? window.calculateTieredCommission(val)
            : { rate: 18, sellerRate: 82, sellerNet: val > 0 ? Math.round(val * 0.82) : 0, commission: val > 0 ? Math.round(val * 0.18) : 0 };
        netHint.innerHTML = `Estimasi net payout ke Wallet kamu (<strong>${calc.sellerRate}%</strong> · Fee ${calc.rate}%): `
            + `<strong style="color:var(--color-teal);">Rp${calc.sellerNet.toLocaleString('id-ID')}</strong>`;
    }

    function openModal(btn) {
        widInput.value       = btn.dataset.wardrobeId;
        titleEl.textContent  = btn.dataset.title;
        uidEl.textContent    = btn.dataset.assetUid;
        cycleEl.textContent  = 'Cycle #' + btn.dataset.nextCycle;
        priceInput.value     = btn.dataset.suggestedPrice;
        trackInput.value     = '';
        courierSel.value     = 'Drop-off Hub ThriftZone';
        updateNetHint();
        modal.hidden = false;
        document.body.classList.add('no-scroll');
    }

    function closeModal() {
        modal.hidden = true;
        document.body.classList.remove('no-scroll');
    }

    document.querySelectorAll('.open-rethrift-btn').forEach(btn => {
        btn.addEventListener('click', () => openModal(btn));
    });

    priceInput.addEventListener('input', updateNetHint);
    closeBtn.addEventListener('click', closeModal);
    cancelBtn.addEventListener('click', closeModal);
    modal.addEventListener('click', function (e) {
        if (e.target === modal) closeModal();
    });

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        submitBtn.disabled = true;
        try {
            const res = await fetch('/api/rethrift.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    wardrobe_id: parseInt(widInput.value, 10),
                    resale_price: parseInt(priceInput.value, 10),
                    courier_name: courierSel.value,
                    tracking_number: trackInput.value.trim()
                })
            });
            const data = await res.json();
            if (data.success) {
                showToast(data.message);
                closeModal();
                setTimeout(() => location.reload(), 900);
            } else {
                showToast(data.message || 'Gagal memproses Re-Thrift.', 'error');
                submitBtn.disabled = false;
            }
        } catch {
            showToast('Koneksi error.', 'error');
            submitBtn.disabled = false;
        }
    });

    // ── Seller Withdraw Modal Script ────────────────────────
    const wdModal    = document.getElementById('withdrawModal');
    const wdOpenBtn  = document.getElementById('openWithdrawModalBtn');
    const wdCloseBtn = document.getElementById('closeWithdrawModal');
    const wdCancel   = document.getElementById('cancelWithdrawBtn');
    const wdForm     = document.getElementById('withdrawForm');
    const wdSubmit   = document.getElementById('confirmWithdrawBtn');

    if (wdModal && wdOpenBtn && wdForm) {
        function closeWdModal() {
            wdModal.hidden = true;
            document.body.classList.remove('no-scroll');
        }
        wdOpenBtn.addEventListener('click', function () {
            wdModal.hidden = false;
            document.body.classList.add('no-scroll');
        });
        wdCloseBtn?.addEventListener('click', closeWdModal);
        wdCancel?.addEventListener('click', closeWdModal);
        wdModal.addEventListener('click', e => { if (e.target === wdModal) closeWdModal(); });

        wdForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            wdSubmit.disabled = true;
            try {
                const res = await fetch('/api/withdraw.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'request',
                        amount: parseInt(document.getElementById('wdAmount').value, 10),
                        bank_name: document.getElementById('wdBank').value,
                        account_number: document.getElementById('wdAccNum').value.trim(),
                        account_holder: document.getElementById('wdAccHolder').value.trim()
                    })
                });
                const data = await res.json();
                if (data.success) {
                    showToast(data.message);
                    closeWdModal();
                    setTimeout(() => location.reload(), 900);
                } else {
                    showToast(data.message || 'Gagal mengajukan penarikan.', 'error');
                    wdSubmit.disabled = false;
                }
            } catch {
                showToast('Koneksi error.', 'error');
                wdSubmit.disabled = false;
            }
        });
    }
})();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
