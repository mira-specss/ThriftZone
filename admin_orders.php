<?php
/**
 * admin_orders.php – Admin Payment Verification, Order Fulfillment & Seller Withdrawal Hub.
 * Accessible ONLY to users with role = 'admin_qc'.
 * Allows Admin to:
 *   - Verify Buyer's static QRIS payment proofs & unique 3-digit codes (Pending Payment -> Paid / Reject)
 *   - Pack Paid orders using Reused Inbound Box + Stiker ThriftZone (Paid -> Packed)
 *   - Ship Packed orders to Buyers (Packed -> Shipped)
 *   - Handle 2x24h functional test warranty disputes (OPEN -> RESOLVED_REFUND / RESOLVED_RELEASE)
 *   - Process Seller Wallet withdrawal requests to Bank / E-Wallet (PENDING -> PAID / REJECTED)
 *   - Track Escrow settlements (HELD -> RELEASED) & Tiered Platform Commission (18% / 13% / 9%)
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

$pageTitle = 'Admin Order Hub';

$tab = $_GET['tab'] ?? 'actionable';
$validTabs = ['actionable', 'verify', 'paid', 'packed', 'shipped', 'disputes', 'delivered', 'pending', 'cancelled', 'withdrawals', 'all'];
if (!in_array($tab, $validTabs, true)) {
    $tab = 'actionable';
}

// KPI counts across order statuses, payment verification queue, disputes, withdrawals & platform commission
$kpi = [
    'Verify Payment'  => 0,
    'Pending Payment' => 0,
    'Paid'            => 0,
    'Packed'          => 0,
    'Shipped'         => 0,
    'Disputes'        => 0,
    'Delivered'       => 0,
    'Cancelled'       => 0,
];
$pendingWithdrawCount = 0;
$pendingWithdrawTotal = 0.0;
$commissionSettled    = 0.0;
$commissionHeld       = 0.0;

try {
    $kStmt = $db->query('SELECT status, COUNT(*) AS cnt FROM orders GROUP BY status');
    foreach ($kStmt->fetchAll() as $r) {
        if (isset($kpi[$r['status']])) {
            $kpi[$r['status']] = (int) $r['cnt'];
        }
    }

    $kpi['Verify Payment'] = (int) $db->query(
        "SELECT COUNT(*) FROM orders WHERE status = 'Pending Payment' AND payment_proof IS NOT NULL"
    )->fetchColumn();

    $kpi['Disputes'] = (int) $db->query(
        "SELECT COUNT(*) FROM orders WHERE dispute_status = 'OPEN'"
    )->fetchColumn();

    $wdKpi = $db->query(
        "SELECT COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS total_amt
         FROM seller_withdrawals
         WHERE withdrawal_status = 'PENDING'"
    )->fetch();
    $pendingWithdrawCount = (int) ($wdKpi['cnt'] ?? 0);
    $pendingWithdrawTotal = (float) ($wdKpi['total_amt'] ?? 0);

    $feeRow = $db->query(
        "SELECT
            COALESCE(SUM(CASE WHEN escrow_status = 'RELEASED' THEN platform_fee_total ELSE 0 END), 0) AS settled_fee,
            COALESCE(SUM(CASE WHEN escrow_status = 'HELD' AND status <> 'Cancelled' THEN platform_fee_total ELSE 0 END), 0) AS held_fee
         FROM orders"
    )->fetch();
    $commissionSettled = (float) ($feeRow['settled_fee'] ?? 0);
    $commissionHeld    = (float) ($feeRow['held_fee'] ?? 0);
} catch (PDOException $e) {}

$orders         = [];
$orderItemsStmt = null;
$withdrawals    = [];

if ($tab === 'withdrawals') {
    try {
        $withdrawals = $db->query(
            "SELECT sw.*, u.name AS seller_name, u.email AS seller_email, u.wallet_balance AS current_wallet
             FROM seller_withdrawals sw
             JOIN users u ON u.id = sw.seller_id
             ORDER BY
                CASE sw.withdrawal_status
                    WHEN 'PENDING' THEN 1
                    WHEN 'PAID' THEN 2
                    ELSE 3
                END,
                sw.created_at DESC
             LIMIT 60"
        )->fetchAll();
    } catch (PDOException $e) {
        $withdrawals = [];
    }
} else {
    $whereSql = match ($tab) {
        'verify'    => "o.status = 'Pending Payment' AND o.payment_proof IS NOT NULL",
        'paid'      => "o.status = 'Paid'",
        'packed'    => "o.status = 'Packed'",
        'shipped'   => "o.status = 'Shipped'",
        'disputes'  => "o.dispute_status <> 'NONE'",
        'delivered' => "o.status = 'Delivered'",
        'pending'   => "o.status = 'Pending Payment' AND o.payment_proof IS NULL",
        'cancelled' => "o.status = 'Cancelled'",
        'all'       => '1 = 1',
        default     => "((o.status = 'Pending Payment' AND o.payment_proof IS NOT NULL) OR o.status IN ('Paid', 'Packed', 'Shipped') OR o.dispute_status = 'OPEN')",
    };

    try {
        $oStmt = $db->query(
            "SELECT o.id, o.fullname, o.address, o.phone, o.postal,
                    o.subtotal, o.shipping, o.packaging_cost,
                    o.platform_fee_total, o.seller_payout_total,
                    o.escrow_status, o.payment_unique_code, o.payment_proof,
                    o.payment_sender_name, o.payment_submitted_at, o.payment_rejection_note,
                    o.shipped_at, o.warranty_expires_at,
                    o.dispute_status, o.dispute_reason, o.dispute_proof,
                    o.dispute_opened_at, o.dispute_resolved_at, o.dispute_resolution_note,
                    o.total, o.status, o.created_at, o.eta, o.completed_at,
                    u.name AS buyer_name, u.email AS buyer_email,
                    pm.name AS packaging_name
             FROM orders o
             JOIN users u ON u.id = o.user_id
             LEFT JOIN eco_packaging_materials pm ON pm.id = o.packaging_id
             WHERE {$whereSql}
             ORDER BY
                CASE
                    WHEN o.dispute_status = 'OPEN' THEN 0
                    WHEN o.status = 'Pending Payment' AND o.payment_proof IS NOT NULL THEN 1
                    WHEN o.status = 'Paid' THEN 2
                    WHEN o.status = 'Packed' THEN 3
                    WHEN o.status = 'Shipped' THEN 4
                    WHEN o.status = 'Pending Payment' THEN 5
                    WHEN o.status = 'Delivered' THEN 6
                    ELSE 7
                END,
                o.created_at DESC
             LIMIT 60"
        );
        $orders = $oStmt->fetchAll();

        $orderItemsStmt = $db->prepare(
            'SELECT oi.id, oi.item_id, oi.price, oi.commission_rate, oi.commission_amount, oi.seller_net_amount,
                    i.title, i.photo, i.asset_uid, i.cycle_count,
                    su.name AS seller_name,
                    g.assigned_grade,
                    pl.payout_status
             FROM order_items oi
             JOIN items i ON i.id = oi.item_id
             LEFT JOIN users su ON su.id = COALESCE(oi.seller_id, i.user_id)
             LEFT JOIN item_qc_gradings g ON g.item_id = i.id
             LEFT JOIN payout_ledger pl ON pl.order_item_id = oi.id
             WHERE oi.order_id = ?
             ORDER BY oi.id ASC'
        );
    } catch (PDOException $e) {
        $orders = [];
    }
}

$statusClass = [
    'Pending Payment' => 'status-pending',
    'Paid'            => 'status-paid',
    'Packed'          => 'status-packed',
    'Shipped'         => 'status-shipped',
    'Delivered'       => 'status-delivered',
    'Cancelled'       => 'status-cancelled',
];

$escrowMeta = [
    'HELD'     => ['label' => 'Escrow Ditahan',    'class' => 'status-pending'],
    'RELEASED' => ['label' => 'Escrow Cair',       'class' => 'status-delivered'],
    'REFUNDED' => ['label' => 'Escrow Dibatalkan', 'class' => 'status-cancelled'],
];

$wdStatusMeta = [
    'PENDING'  => ['label' => 'Menunggu Transfer',       'class' => 'status-pending'],
    'PAID'     => ['label' => 'Sudah Ditransfer (PAID)', 'class' => 'status-delivered'],
    'REJECTED' => ['label' => 'Ditolak (Saldo Kembali)', 'class' => 'status-cancelled'],
];

$totalActionableOrders = $kpi['Verify Payment'] + $kpi['Paid'] + $kpi['Packed'] + $kpi['Disputes'] + $pendingWithdrawCount;

include __DIR__ . '/includes/header.php';
?>

<main>
<div class="container page-wrap">

    <!-- Admin Hub Mode Switcher -->
    <div class="admin-hub-switcher mb-3">
        <a href="/profile.php?tab=admin" class="admin-hub-pill">
            <i class="bi bi-speedometer2"></i> Panel Admin Profil
        </a>
        <a href="/qc_dashboard.php" class="admin-hub-pill">
            <i class="bi bi-shield-check"></i> QC Inbound &amp; Grading
        </a>
        <a href="/admin_orders.php" class="admin-hub-pill active">
            <i class="bi bi-truck"></i> Kelola Pesanan, Pembayaran &amp; Pencairan
            <?php if ($totalActionableOrders > 0): ?>
                <span class="hub-count"><?= $totalActionableOrders ?></span>
            <?php endif; ?>
        </a>
    </div>

    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
        <div>
            <h1 class="section-title mb-0" style="margin-bottom:4px;">
                <i class="bi bi-clipboard-data" style="color:var(--color-teal)"></i>
                Admin Order, Verifikasi QRIS &amp; Payout Hub
            </h1>
            <p class="text-muted" style="font-size:13px;">
                Verifikasi bukti transfer QRIS + kode unik, kemas &amp; kirim pesanan dengan Reused Box + Stiker ThriftZone, serta proses pencairan saldo Seller.
            </p>
        </div>
        <div class="admin-fee-pill">
            <span style="font-size:11px;color:var(--color-gray);display:block;">Komisi Platform (Bertingkat 9%–18%)</span>
            <strong style="color:var(--color-teal);font-size:16px;">Rp<?= number_format($commissionSettled, 0, ',', '.') ?></strong>
            <span style="font-size:11px;color:var(--color-gray);">
                (Escrow tertahan: Rp<?= number_format($commissionHeld, 0, ',', '.') ?>)
            </span>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="qc-kpi-grid mb-3" style="grid-template-columns:repeat(auto-fit,minmax(175px,1fr));">
        <a href="/admin_orders.php?tab=verify" class="qc-kpi-card <?= $tab === 'verify' ? 'active' : '' ?>">
            <span class="qc-kpi-label">Verifikasi Bukti QRIS</span>
            <span class="qc-kpi-val" style="color:var(--color-amber);"><?= $kpi['Verify Payment'] ?></span>
        </a>
        <a href="/admin_orders.php?tab=paid" class="qc-kpi-card <?= $tab === 'paid' ? 'active' : '' ?>">
            <span class="qc-kpi-label">Perlu Dikemas (Paid)</span>
            <span class="qc-kpi-val" style="color:#1d4ed8;"><?= $kpi['Paid'] ?></span>
        </a>
        <a href="/admin_orders.php?tab=packed" class="qc-kpi-card <?= $tab === 'packed' ? 'active' : '' ?>">
            <span class="qc-kpi-label">Siap Dikirim (Packed)</span>
            <span class="qc-kpi-val" style="color:#6d28d9;"><?= $kpi['Packed'] ?></span>
        </a>
        <a href="/admin_orders.php?tab=disputes" class="qc-kpi-card <?= $tab === 'disputes' ? 'active' : '' ?>">
            <span class="qc-kpi-label">Komplain &amp; Garansi (Open)</span>
            <span class="qc-kpi-val" style="color:var(--color-danger);"><?= $kpi['Disputes'] ?></span>
        </a>
        <a href="/admin_orders.php?tab=withdrawals" class="qc-kpi-card <?= $tab === 'withdrawals' ? 'active' : '' ?>">
            <span class="qc-kpi-label">Tarik Saldo Seller (Pending)</span>
            <span class="qc-kpi-val" style="color:var(--color-teal);"><?= $pendingWithdrawCount ?></span>
            <?php if ($pendingWithdrawTotal > 0): ?>
                <small style="font-size:11px;color:var(--color-gray);">Total Rp<?= number_format($pendingWithdrawTotal, 0, ',', '.') ?></small>
            <?php endif; ?>
        </a>
    </div>

    <!-- Filter Tabs -->
    <div class="qc-tabs mb-3">
        <a href="/admin_orders.php?tab=actionable" class="qc-tab <?= $tab === 'actionable' ? 'active' : '' ?>">
            <i class="bi bi-list-task"></i> Antrean Aktif (<?= $kpi['Verify Payment'] + $kpi['Paid'] + $kpi['Packed'] + $kpi['Shipped'] ?>)
        </a>
        <a href="/admin_orders.php?tab=verify" class="qc-tab <?= $tab === 'verify' ? 'active' : '' ?>">
            <i class="bi bi-qr-code-scan"></i> Verifikasi QRIS (<?= $kpi['Verify Payment'] ?>)
        </a>
        <a href="/admin_orders.php?tab=paid" class="qc-tab <?= $tab === 'paid' ? 'active' : '' ?>">
            Perlu Dikemas (<?= $kpi['Paid'] ?>)
        </a>
        <a href="/admin_orders.php?tab=packed" class="qc-tab <?= $tab === 'packed' ? 'active' : '' ?>">
            Siap Dikirim (<?= $kpi['Packed'] ?>)
        </a>
        <a href="/admin_orders.php?tab=shipped" class="qc-tab <?= $tab === 'shipped' ? 'active' : '' ?>">
            Dikirim (<?= $kpi['Shipped'] ?>)
        </a>
        <a href="/admin_orders.php?tab=disputes" class="qc-tab <?= $tab === 'disputes' ? 'active' : '' ?>">
            <i class="bi bi-exclamation-octagon"></i> Komplain &amp; Garansi (<?= $kpi['Disputes'] ?>)
        </a>
        <a href="/admin_orders.php?tab=delivered" class="qc-tab <?= $tab === 'delivered' ? 'active' : '' ?>">
            Selesai (<?= $kpi['Delivered'] ?>)
        </a>
        <a href="/admin_orders.php?tab=withdrawals" class="qc-tab <?= $tab === 'withdrawals' ? 'active' : '' ?>">
            <i class="bi bi-bank"></i> Pencairan Seller (<?= $pendingWithdrawCount ?>)
        </a>
        <a href="/admin_orders.php?tab=all" class="qc-tab <?= $tab === 'all' ? 'active' : '' ?>">
            Semua Order
        </a>
    </div>

    <?php if ($tab === 'withdrawals'): ?>
        <!-- ===== SELLER WITHDRAWALS QUEUE ===== -->
        <?php if (empty($withdrawals)): ?>
            <div class="empty-state" style="background:var(--color-card);border-radius:var(--radius-lg);box-shadow:var(--shadow-sm);">
                <i class="bi bi-bank"></i>
                <h3>Belum ada pengajuan pencairan saldo Seller</h3>
                <p>Permintaan tarik saldo dari Wallet Seller ke rekening Bank / E-Wallet akan muncul di sini.</p>
            </div>
        <?php else: ?>
            <?php foreach ($withdrawals as $wd): ?>
                <?php $wm = $wdStatusMeta[$wd['withdrawal_status']] ?? $wdStatusMeta['PENDING']; ?>
                <div class="order-card">
                    <div class="order-card-header">
                        <div>
                            <div class="order-number">
                                Pencairan #WD-<?= str_pad((string) $wd['id'], 5, '0', STR_PAD_LEFT) ?>
                                <span style="font-weight:500;font-size:13px;color:var(--color-gray);margin-left:6px;">
                                    &bull; Seller: <strong><?= htmlspecialchars($wd['seller_name']) ?></strong> (<?= htmlspecialchars($wd['seller_email']) ?>)
                                </span>
                            </div>
                            <div style="font-size:12px;color:var(--color-gray);">
                                Diajukan: <?= date('d M Y, H:i', strtotime($wd['created_at'])) ?>
                                <?php if (!empty($wd['processed_at'])): ?>
                                    &bull; Diproses: <?= date('d M Y, H:i', strtotime($wd['processed_at'])) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <span class="order-status <?= $wm['class'] ?>"><?= htmlspecialchars($wm['label']) ?></span>
                    </div>

                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;background:var(--color-bg);border-radius:var(--radius-md);padding:14px;margin-bottom:14px;">
                        <div>
                            <div style="font-size:11px;color:var(--color-gray);">Rekening / E-Wallet Tujuan</div>
                            <strong style="font-size:15px;color:var(--color-navy);"><?= htmlspecialchars($wd['bank_name']) ?></strong>
                            <div><code style="font-size:14px;"><?= htmlspecialchars($wd['account_number']) ?></code></div>
                            <div style="font-size:12px;color:var(--color-gray);">a.n. <strong><?= htmlspecialchars($wd['account_holder']) ?></strong></div>
                        </div>
                        <div>
                            <div style="font-size:11px;color:var(--color-gray);">Nominal Transfer</div>
                            <div style="font-size:22px;font-weight:700;color:var(--color-teal);">
                                Rp<?= number_format((float) $wd['amount'], 0, ',', '.') ?>
                            </div>
                            <div style="font-size:11px;color:var(--color-gray);">
                                Sisa Wallet Seller: Rp<?= number_format((float) $wd['current_wallet'], 0, ',', '.') ?>
                            </div>
                        </div>
                    </div>

                    <?php if ($wd['withdrawal_status'] === 'PENDING'): ?>
                        <div style="display:grid;grid-template-columns:1.3fr 1fr;gap:16px;align-items:start;" class="wd-action-grid">
                            <!-- Approve Transfer Form -->
                            <form class="admin-wd-approve-form" data-wd-id="<?= (int) $wd['id'] ?>"
                                  style="background:#f0fdfa;border:1px solid #99f6e4;border-radius:var(--radius-md);padding:14px;">
                                <div style="font-size:13px;font-weight:700;color:#0f766e;margin-bottom:8px;">
                                    <i class="bi bi-check-circle-fill"></i> Konfirmasi Transfer dari Rekening ThriftZone
                                </div>
                                <div class="form-group mb-1">
                                    <label class="form-label" style="font-size:12px;">No. Referensi Transfer / BI-FAST *</label>
                                    <input type="text" name="transfer_reference" class="form-control" style="padding:7px 10px;font-size:13px;"
                                           placeholder="Contoh: BIFAST-20261213-8821" required maxlength="120">
                                </div>
                                <div class="form-group mb-1">
                                    <label class="form-label" style="font-size:12px;">Bukti Transfer (Opsional, JPG/PNG/WEBP)</label>
                                    <input type="file" name="transfer_proof" class="form-control" style="padding:6px 10px;font-size:12px;"
                                           accept="image/jpeg,image/png,image/webp,image/gif,image/avif">
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm" style="width:100%;margin-top:6px;">
                                    <i class="bi bi-cash-stack"></i> Tandai Sudah Ditransfer (PAID)
                                </button>
                            </form>

                            <!-- Reject & Refund Box -->
                            <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:var(--radius-md);padding:14px;">
                                <div style="font-size:13px;font-weight:700;color:#991b1b;margin-bottom:8px;">
                                    <i class="bi bi-x-octagon-fill"></i> Tolak &amp; Kembalikan ke Wallet Seller
                                </div>
                                <input type="text" class="form-control wd-reject-reason" style="padding:7px 10px;font-size:13px;margin-bottom:8px;"
                                       placeholder="Alasan penolakan (min. 5 karakter)…">
                                <button type="button" class="btn btn-danger btn-sm admin-wd-reject-btn"
                                        data-wd-id="<?= (int) $wd['id'] ?>" style="width:100%;">
                                    <i class="bi bi-arrow-counterclockwise"></i> Tolak &amp; Refund Saldo
                                </button>
                            </div>
                        </div>
                    <?php else: ?>
                        <div style="font-size:13px;color:var(--color-gray);">
                            <?php if (!empty($wd['transfer_reference'])): ?>
                                Referensi Transfer: <code><?= htmlspecialchars($wd['transfer_reference']) ?></code>
                            <?php endif; ?>
                            <?php if (!empty($wd['transfer_proof'])): ?>
                                &bull; <a href="/<?= htmlspecialchars($wd['transfer_proof']) ?>" target="_blank" style="font-weight:600;">Lihat Bukti Transfer &rarr;</a>
                            <?php endif; ?>
                            <?php if (!empty($wd['admin_notes'])): ?>
                                <div style="margin-top:4px;color:<?= $wd['withdrawal_status'] === 'REJECTED' ? '#991b1b' : 'var(--color-gray)' ?>;">
                                    Catatan: <?= htmlspecialchars($wd['admin_notes']) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

    <?php else: ?>
        <!-- ===== ORDERS & QRIS VERIFICATION LIST ===== -->
        <?php if (empty($orders)): ?>
            <div class="empty-state" style="background:var(--color-card);border-radius:var(--radius-lg);box-shadow:var(--shadow-sm);">
                <i class="bi bi-inbox"></i>
                <h3>Tidak ada pesanan pada tab ini</h3>
                <p>Pesanan yang masuk dari Buyer akan muncul di sini untuk verifikasi QRIS, pengemasan, &amp; pengiriman.</p>
            </div>
        <?php else: ?>
            <?php foreach ($orders as $order): ?>
                <?php
                    $orderItemsStmt->execute([(int) $order['id']]);
                    $orderItems    = $orderItemsStmt->fetchAll();
                    $css           = $statusClass[$order['status']] ?? 'status-pending';
                    $escInfo       = $escrowMeta[$order['escrow_status'] ?? 'HELD'] ?? $escrowMeta['HELD'];
                    $needsVerify   = ($order['status'] === 'Pending Payment' && !empty($order['payment_proof']));
                    $uCode         = (int) ($order['payment_unique_code'] ?? 0);
                    $disputeStatus = $order['dispute_status'] ?? 'NONE';
                    $disputeMeta   = getDisputeStatusMeta($disputeStatus);
                ?>
                <div class="order-card" id="admin-order-<?= (int) $order['id'] ?>">
                    <div class="order-card-header">
                        <div>
                            <div class="order-number">
                                Pesanan #<?= str_pad((string) $order['id'], 6, '0', STR_PAD_LEFT) ?>
                                <span style="font-weight:500;font-size:13px;color:var(--color-gray);margin-left:6px;">
                                    &bull; Buyer: <strong><?= htmlspecialchars($order['buyer_name']) ?></strong> (<?= htmlspecialchars($order['buyer_email']) ?>)
                                </span>
                            </div>
                            <div style="font-size:12px;color:var(--color-gray);">
                                Dibuat: <?= date('d M Y, H:i', strtotime($order['created_at'])) ?>
                                <?php if (!empty($order['shipped_at'])): ?>
                                    &bull; Dikirim: <?= date('d M Y, H:i', strtotime($order['shipped_at'])) ?>
                                <?php endif; ?>
                                <?php if (!empty($order['warranty_expires_at']) && $order['status'] === 'Shipped'): ?>
                                    &bull; Garansi 2&times;24j s.d.: <strong><?= date('d M Y, H:i', strtotime($order['warranty_expires_at'])) ?></strong>
                                <?php endif; ?>
                                <?php if (!empty($order['completed_at'])): ?>
                                    &bull; Selesai: <?= date('d M Y, H:i', strtotime($order['completed_at'])) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                            <?php if ($disputeStatus !== 'NONE'): ?>
                                <span class="order-status <?= $disputeMeta['class'] ?>" style="font-size:11px;">
                                    <i class="bi bi-exclamation-octagon-fill"></i> <?= htmlspecialchars($disputeMeta['label']) ?>
                                </span>
                            <?php endif; ?>
                            <span class="order-status <?= $escInfo['class'] ?>" style="font-size:11px;">
                                <i class="bi bi-shield-lock"></i> <?= htmlspecialchars($escInfo['label']) ?>
                            </span>
                            <span class="order-status <?= $needsVerify ? 'status-packed' : $css ?>">
                                <?= htmlspecialchars($needsVerify ? 'Perlu Verifikasi QRIS' : $order['status']) ?>
                            </span>
                        </div>
                    </div>

                    <?php if ($disputeStatus !== 'NONE'): ?>
                        <!-- Dispute / Warranty Resolution Panel -->
                        <div class="admin-dispute-box <?= $disputeStatus === 'OPEN' ? 'is-open' : 'is-resolved' ?>">
                            <?php if (!empty($order['dispute_proof'])): ?>
                                <a href="/<?= htmlspecialchars($order['dispute_proof']) ?>" target="_blank" title="Buka foto bukti komplain ukuran penuh">
                                    <img src="/<?= htmlspecialchars($order['dispute_proof']) ?>" alt="Bukti Komplain" class="payment-proof-thumb">
                                </a>
                            <?php endif; ?>
                            <div style="flex:1;min-width:240px;">
                                <div style="font-size:13px;font-weight:700;color:<?= $disputeStatus === 'OPEN' ? '#991b1b' : '#0f766e' ?>;margin-bottom:4px;">
                                    <i class="bi bi-exclamation-octagon-fill"></i>
                                    Komplain Garansi Uji Fungsi 2&times;24 Jam &mdash; <?= htmlspecialchars($disputeMeta['label']) ?>
                                </div>
                                <div style="font-size:13px;color:var(--color-navy);margin-bottom:6px;">
                                    <strong>Alasan Buyer:</strong> <?= nl2br(htmlspecialchars($order['dispute_reason'] ?? '-')) ?>
                                </div>
                                <div style="font-size:12px;color:var(--color-gray);margin-bottom:10px;">
                                    <?php if (!empty($order['dispute_opened_at'])): ?>
                                        Diajukan: <?= date('d M Y, H:i', strtotime($order['dispute_opened_at'])) ?>
                                    <?php endif; ?>
                                    <?php if (!empty($order['dispute_proof'])): ?>
                                        &bull; <a href="/<?= htmlspecialchars($order['dispute_proof']) ?>" target="_blank" style="font-weight:600;">Lihat Bukti Foto Penuh &rarr;</a>
                                    <?php endif; ?>
                                </div>

                                <?php if ($disputeStatus === 'OPEN'): ?>
                                    <div style="margin-bottom:8px;">
                                        <textarea class="form-control dispute-resolution-note" rows="2" style="font-size:12px;"
                                                  placeholder="Catatan hasil investigasi / keputusan Admin QC (wajib, min. 5 karakter)…"></textarea>
                                    </div>
                                    <div style="display:flex;gap:8px;flex-wrap:wrap;">
                                        <button type="button" class="btn btn-danger btn-sm admin-resolve-dispute-btn"
                                                data-order-id="<?= (int) $order['id'] ?>"
                                                data-decision="refund">
                                            <i class="bi bi-arrow-counterclockwise"></i> Setujui Refund &amp; Retur ke QC
                                        </button>
                                        <button type="button" class="btn btn-primary btn-sm admin-resolve-dispute-btn"
                                                data-order-id="<?= (int) $order['id'] ?>"
                                                data-decision="release">
                                            <i class="bi bi-patch-check-fill"></i> Tolak Komplain &amp; Cairkan ke Penjual
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <div style="font-size:12px;color:var(--color-navy);background:rgba(255,255,255,.7);padding:8px 10px;border-radius:6px;">
                                        <strong>Catatan Resolusi:</strong> <?= htmlspecialchars($order['dispute_resolution_note'] ?? '-') ?>
                                        <?php if (!empty($order['dispute_resolved_at'])): ?>
                                            <span style="color:var(--color-gray);"> (<?= date('d M Y, H:i', strtotime($order['dispute_resolved_at'])) ?>)</span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($needsVerify): ?>
                        <!-- QRIS Payment Proof Verification Panel -->
                        <div class="qris-verify-box">
                            <a href="/<?= htmlspecialchars($order['payment_proof']) ?>" target="_blank" title="Klik untuk melihat bukti ukuran penuh">
                                <img src="/<?= htmlspecialchars($order['payment_proof']) ?>" alt="Bukti Bayar QRIS" class="payment-proof-thumb">
                            </a>
                            <div style="flex:1;min-width:240px;">
                                <div style="font-size:13px;font-weight:700;color:#92400e;margin-bottom:4px;">
                                    <i class="bi bi-qr-code-scan"></i> Cocokkan Mutasi QRIS Sebelum Menyetujui
                                </div>
                                <div style="font-size:13px;margin-bottom:6px;">
                                    Nominal Eksak Wajib Masuk:
                                    <strong style="font-size:17px;color:var(--color-navy);">
                                        Rp<?= number_format((int) $order['total'], 0, ',', '.') ?>
                                    </strong>
                                    <?php if ($uCode > 0): ?>
                                        <span class="unique-code-highlight" style="font-size:11px;margin-left:6px;">
                                            Kode Unik: <?= str_pad((string) $uCode, 3, '0', STR_PAD_LEFT) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div style="font-size:12px;color:var(--color-gray);margin-bottom:10px;">
                                    Pengirim: <strong><?= htmlspecialchars($order['payment_sender_name'] ?? '-') ?></strong>
                                    <?php if (!empty($order['payment_submitted_at'])): ?>
                                        &bull; Diunggah: <?= date('d M Y, H:i', strtotime($order['payment_submitted_at'])) ?>
                                    <?php endif; ?>
                                    &bull; <a href="/<?= htmlspecialchars($order['payment_proof']) ?>" target="_blank">Buka Bukti Penuh</a>
                                </div>

                                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                                    <button type="button" class="btn btn-primary btn-sm admin-verify-pay-btn"
                                            data-order-id="<?= (int) $order['id'] ?>"
                                            data-decision="approve">
                                        <i class="bi bi-patch-check-fill"></i> Konfirmasi Dana Masuk (Paid)
                                    </button>
                                    <input type="text" class="form-control pay-reject-reason"
                                           style="max-width:240px;padding:6px 10px;font-size:12px;"
                                           placeholder="Alasan jika bukti ditolak…">
                                    <button type="button" class="btn btn-danger btn-sm admin-verify-pay-btn"
                                            data-order-id="<?= (int) $order['id'] ?>"
                                            data-decision="reject">
                                        <i class="bi bi-x-circle"></i> Tolak Bukti
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Shipping Destination & Packaging -->
                    <div style="background:var(--color-bg);border-radius:var(--radius-sm);padding:10px 14px;font-size:13px;margin-bottom:14px;display:flex;justify-content:space-between;flex-wrap:wrap;gap:10px;">
                        <div>
                            <i class="bi bi-geo-alt-fill" style="color:var(--color-teal)"></i>
                            <strong><?= htmlspecialchars($order['fullname']) ?></strong> (<?= htmlspecialchars($order['phone']) ?>)
                            &mdash; <?= htmlspecialchars($order['address']) ?>, <?= htmlspecialchars($order['postal']) ?>
                        </div>
                        <?php if (!empty($order['packaging_name'])): ?>
                            <div style="color:#0f766e;font-weight:600;">
                                <i class="bi bi-recycle"></i> <?= htmlspecialchars($order['packaging_name']) ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Items + Seller Split Breakdown -->
                    <div style="overflow-x:auto;margin-bottom:14px;">
                        <table class="cart-table compact-table">
                            <thead>
                                <tr>
                                    <th colspan="2">Barang &amp; Passport</th>
                                    <th>Seller</th>
                                    <th>Harga</th>
                                    <th>Fee Platform</th>
                                    <th>Net Seller</th>
                                    <th>Ledger</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($orderItems as $oi): ?>
                                <?php
                                    $gm = !empty($oi['assigned_grade']) ? getGradeMeta($oi['assigned_grade']) : null;
                                    $pStatus = $oi['payout_status'] ?? 'ESCROW_HELD';
                                    $pCls = $pStatus === 'SETTLED' ? 'status-delivered' : ($pStatus === 'CANCELLED' ? 'status-cancelled' : 'status-pending');
                                    $rateVal = (float) ($oi['commission_rate'] ?? getCommissionRateForPrice((float) $oi['price']));
                                    $rateFmt = rtrim(rtrim(number_format($rateVal, 2, '.', ''), '0'), '.');
                                    $sellerPctFmt = rtrim(rtrim(number_format(100.0 - $rateVal, 2, '.', ''), '0'), '.');
                                ?>
                                <tr>
                                    <td style="width:52px;">
                                        <img
                                            src="/<?= htmlspecialchars($oi['photo']) ?>"
                                            alt="<?= htmlspecialchars($oi['title']) ?>"
                                            style="width:42px;height:42px;object-fit:cover;border-radius:6px;"
                                            onerror="this.onerror=null; this.src='/assets/img/sample/placeholder.svg';"
                                        >
                                    </td>
                                    <td>
                                        <a href="/item.php?id=<?= (int) $oi['item_id'] ?>" target="_blank" style="font-weight:600;color:var(--color-navy);">
                                            <?= htmlspecialchars($oi['title']) ?>
                                        </a>
                                        <div style="font-size:11px;color:var(--color-gray);display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:2px;">
                                            <code><?= htmlspecialchars($oi['asset_uid']) ?></code>
                                            <?php if ($gm): ?>
                                                <span class="grade-pill <?= $gm['class'] ?>" style="font-size:10px;padding:1px 6px;"><?= htmlspecialchars($gm['short']) ?></span>
                                            <?php endif; ?>
                                            <a href="/print_passport.php?item_id=<?= (int) $oi['item_id'] ?>" target="_blank"
                                               style="font-weight:600;color:var(--color-teal);text-decoration:none;">
                                                <i class="bi bi-qr-code"></i> Cetak Stiker QR
                                            </a>
                                        </div>
                                    </td>
                                    <td><?= htmlspecialchars($oi['seller_name'] ?? '-') ?></td>
                                    <td style="white-space:nowrap;">Rp<?= number_format((int) $oi['price'], 0, ',', '.') ?></td>
                                    <td style="white-space:nowrap;color:var(--color-gray);">
                                        Rp<?= number_format((float) $oi['commission_amount'], 0, ',', '.') ?>
                                        <small style="display:block;font-size:10px;">(<?= $rateFmt ?>%)</small>
                                    </td>
                                    <td style="white-space:nowrap;font-weight:700;color:var(--color-teal);">
                                        Rp<?= number_format((float) $oi['seller_net_amount'], 0, ',', '.') ?>
                                        <small style="display:block;font-size:10px;font-weight:500;color:var(--color-gray);">(<?= $sellerPctFmt ?>%)</small>
                                    </td>
                                    <td>
                                        <span class="order-status <?= $pCls ?>" style="font-size:10px;padding:2px 8px;">
                                            <?= htmlspecialchars($pStatus) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Order Footer & Admin Actions -->
                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;border-top:1px solid var(--color-border);padding-top:12px;">
                        <div style="font-size:13px;color:var(--color-gray);">
                            Total Transfer Buyer:
                            <strong style="color:var(--color-navy);font-size:16px;">Rp<?= number_format((int) $order['total'], 0, ',', '.') ?></strong>
                            <span style="margin-left:8px;">
                                (Fee: Rp<?= number_format((float) $order['platform_fee_total'], 0, ',', '.') ?>
                                &bull; Payout Seller: Rp<?= number_format((float) $order['seller_payout_total'], 0, ',', '.') ?>)
                            </span>
                        </div>

                        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                            <?php if ($order['status'] === 'Paid'): ?>
                                <button type="button" class="btn btn-primary btn-sm admin-advance-order-btn"
                                        data-order-id="<?= (int) $order['id'] ?>"
                                        data-next-status="Packed">
                                    <i class="bi bi-box-seam"></i> Kemas Pesanan (Reused Box + Stiker)
                                </button>
                            <?php elseif ($order['status'] === 'Packed'): ?>
                                <button type="button" class="btn btn-primary btn-sm admin-advance-order-btn"
                                        data-order-id="<?= (int) $order['id'] ?>"
                                        data-next-status="Shipped">
                                    <i class="bi bi-truck"></i> Kirim Paket ke Pembeli (Shipped)
                                </button>
                            <?php elseif ($order['status'] === 'Shipped'): ?>
                                <span style="font-size:12px;color:#15803d;font-weight:600;">
                                    <i class="bi bi-clock-history"></i> Paket dikirim &mdash; menunggu Buyer klik "Pesanan Selesai"
                                </span>
                            <?php elseif ($order['status'] === 'Delivered'): ?>
                                <span style="font-size:12px;color:var(--color-teal);font-weight:600;">
                                    <i class="bi bi-patch-check-fill"></i> Selesai &amp; Dana Seller sudah dicairkan ke Wallet
                                </span>
                            <?php elseif ($needsVerify): ?>
                                <span style="font-size:12px;color:#b45309;font-weight:600;">
                                    <i class="bi bi-exclamation-circle"></i> Verifikasi bukti QRIS di panel atas terlebih dahulu
                                </span>
                            <?php elseif ($order['status'] === 'Pending Payment'): ?>
                                <span style="font-size:12px;color:var(--color-gray);">
                                    Menunggu Buyer mengunggah bukti bayar QRIS
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php endif; ?>

</div>
</main>

<script>
// 1. Admin Verify Buyer QRIS Payment (Approve -> Paid / Reject)
document.addEventListener('click', async function (e) {
    const btn = e.target.closest('.admin-verify-pay-btn');
    if (!btn) return;

    const orderId  = parseInt(btn.dataset.orderId, 10);
    const decision = btn.dataset.decision;
    const card     = btn.closest('.qris-verify-box');
    const reason   = card?.querySelector('.pay-reject-reason')?.value.trim() || '';

    if (decision === 'reject' && reason.length < 5) {
        showToast('Isi alasan penolakan bukti bayar minimal 5 karakter.', 'error');
        return;
    }

    const msg = decision === 'approve'
        ? 'Pastikan dana sejumlah nominal eksak (termasuk kode unik) sudah masuk di mutasi QRIS ThriftZone. Konfirmasi Paid?'
        : 'Tolak bukti pembayaran ini dan minta Buyer mengunggah ulang?';
    if (!confirm(msg)) return;

    btn.disabled = true;
    try {
        const res = await fetch('/api/order_action.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'verify_payment',
                order_id: orderId,
                decision: decision,
                reason: reason
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message);
            setTimeout(() => window.location.reload(), 800);
        } else {
            showToast(data.message || 'Gagal memverifikasi pembayaran.', 'error');
            btn.disabled = false;
        }
    } catch {
        showToast('Koneksi error.', 'error');
        btn.disabled = false;
    }
});

// 2. Admin Advance Fulfillment Status (Paid -> Packed -> Shipped)
document.addEventListener('click', async function (e) {
    const btn = e.target.closest('.admin-advance-order-btn');
    if (!btn) return;

    const orderId    = parseInt(btn.dataset.orderId, 10);
    const nextStatus = btn.dataset.nextStatus;
    const confirmMsg = nextStatus === 'Packed'
        ? 'Konfirmasi pesanan ini sudah dikemas dengan Reused Box + Stiker ThriftZone?'
        : 'Konfirmasi paket pesanan ini sudah diserahkan ke kurir untuk dikirim ke pembeli?';

    if (!confirm(confirmMsg)) return;

    btn.disabled = true;
    const prevHtml = btn.innerHTML;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Memproses…';

    try {
        const res = await fetch('/api/order_action.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'advance_status',
                order_id: orderId,
                next_status: nextStatus
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message);
            setTimeout(() => window.location.reload(), 800);
        } else {
            showToast(data.message || 'Gagal memperbarui status pesanan.', 'error');
            btn.disabled = false;
            btn.innerHTML = prevHtml;
        }
    } catch {
        showToast('Koneksi error.', 'error');
        btn.disabled = false;
        btn.innerHTML = prevHtml;
    }
});

// 3. Admin Approve Seller Withdrawal (multipart with optional transfer proof)
document.addEventListener('submit', async function (e) {
    const form = e.target.closest('.admin-wd-approve-form');
    if (!form) return;
    e.preventDefault();

    const wdId = parseInt(form.dataset.wdId, 10);
    const ref  = form.querySelector('input[name="transfer_reference"]').value.trim();
    const fileInput = form.querySelector('input[name="transfer_proof"]');
    const btn  = form.querySelector('button[type="submit"]');

    if (ref.length < 3) {
        showToast('Nomor referensi transfer minimal 3 karakter.', 'error');
        return;
    }
    if (!confirm('Konfirmasi uang sudah ditransfer ke rekening Seller dan tandai PAID?')) return;

    btn.disabled = true;
    try {
        const fd = new FormData();
        fd.append('action', 'approve');
        fd.append('withdrawal_id', String(wdId));
        fd.append('transfer_reference', ref);
        if (fileInput?.files?.[0]) {
            const optRes = typeof window.optimizeImageFile === 'function'
                ? await window.optimizeImageFile(fileInput.files[0])
                : { file: fileInput.files[0] };
            fd.append('transfer_proof', optRes.file);
        }

        const res = await fetch('/api/withdraw.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.success) {
            showToast(data.message);
            setTimeout(() => window.location.reload(), 800);
        } else {
            showToast(data.message || 'Gagal memproses transfer.', 'error');
            btn.disabled = false;
        }
    } catch {
        showToast('Koneksi error.', 'error');
        btn.disabled = false;
    }
});

// 4. Admin Reject Seller Withdrawal & Refund Wallet
document.addEventListener('click', async function (e) {
    const btn = e.target.closest('.admin-wd-reject-btn');
    if (!btn) return;

    const wdId   = parseInt(btn.dataset.wdId, 10);
    const box    = btn.parentElement;
    const reason = box?.querySelector('.wd-reject-reason')?.value.trim() || '';

    if (reason.length < 5) {
        showToast('Isi alasan penolakan minimal 5 karakter.', 'error');
        return;
    }
    if (!confirm('Tolak penarikan ini dan kembalikan saldo ke Wallet Seller?')) return;

    btn.disabled = true;
    try {
        const res = await fetch('/api/withdraw.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'reject',
                withdrawal_id: wdId,
                admin_notes: reason
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message);
            setTimeout(() => window.location.reload(), 800);
        } else {
            showToast(data.message || 'Gagal menolak penarikan.', 'error');
            btn.disabled = false;
        }
    } catch {
        showToast('Koneksi error.', 'error');
        btn.disabled = false;
    }
});

// 5. Admin Resolve Warranty Dispute (Refund vs Release Escrow)
document.addEventListener('click', async function (e) {
    const btn = e.target.closest('.admin-resolve-dispute-btn');
    if (!btn) return;

    const orderId  = parseInt(btn.dataset.orderId, 10);
    const decision = btn.dataset.decision;
    const box      = btn.closest('.admin-dispute-box');
    const note     = box?.querySelector('.dispute-resolution-note')?.value.trim() || '';

    if (note.length < 5) {
        showToast('Isi catatan resolusi komplain minimal 5 karakter.', 'error');
        return;
    }

    const confirmMsg = decision === 'refund'
        ? 'Setujui komplain ini untuk Refund? Pesanan akan dibatalkan (Escrow REFUNDED) dan barang dikembalikan ke antrean IN_QC.'
        : 'Tolak komplain ini dan cairkan dana Escrow ke Wallet Seller (status menjadi Delivered)?';
    if (!confirm(confirmMsg)) return;

    btn.disabled = true;
    const prevHtml = btn.innerHTML;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Memproses…';

    try {
        const res = await fetch('/api/order_action.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'resolve_dispute',
                order_id: orderId,
                decision: decision,
                resolution_note: note
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message);
            setTimeout(() => window.location.reload(), 900);
        } else {
            showToast(data.message || 'Gagal memproses resolusi komplain.', 'error');
            btn.disabled = false;
            btn.innerHTML = prevHtml;
        }
    } catch {
        showToast('Koneksi error.', 'error');
        btn.disabled = false;
        btn.innerHTML = prevHtml;
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
