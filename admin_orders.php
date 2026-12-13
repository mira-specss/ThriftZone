<?php
/**
 * admin_orders.php – Admin Order Fulfillment & Transaction Management Hub.
 * Accessible ONLY to users with role = 'admin_qc'.
 * Allows Admin to:
 *   - View all incoming customer orders, addresses, eco/reused packaging, & escrow splits
 *   - Pack Paid orders using Reused Inbound Box + Stiker ThriftZone (Paid -> Packed)
 *   - Ship Packed orders to Buyers (Packed -> Shipped)
 *   - Track Escrow settlements (HELD -> RELEASED) & Platform Commission (20%)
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
$validTabs = ['actionable', 'paid', 'packed', 'shipped', 'delivered', 'pending', 'cancelled', 'all'];
if (!in_array($tab, $validTabs, true)) {
    $tab = 'actionable';
}

// KPI counts across order statuses + platform commission totals
$kpi = [
    'Pending Payment' => 0,
    'Paid'            => 0,
    'Packed'          => 0,
    'Shipped'         => 0,
    'Delivered'       => 0,
    'Cancelled'       => 0,
];
$commissionSettled = 0.0;
$commissionHeld    = 0.0;

try {
    $kStmt = $db->query('SELECT status, COUNT(*) AS cnt FROM orders GROUP BY status');
    foreach ($kStmt->fetchAll() as $r) {
        if (isset($kpi[$r['status']])) {
            $kpi[$r['status']] = (int) $r['cnt'];
        }
    }

    $feeRow = $db->query(
        "SELECT
            COALESCE(SUM(CASE WHEN escrow_status = 'RELEASED' THEN platform_fee_total ELSE 0 END), 0) AS settled_fee,
            COALESCE(SUM(CASE WHEN escrow_status = 'HELD' AND status <> 'Cancelled' THEN platform_fee_total ELSE 0 END), 0) AS held_fee
         FROM orders"
    )->fetch();
    $commissionSettled = (float) ($feeRow['settled_fee'] ?? 0);
    $commissionHeld    = (float) ($feeRow['held_fee'] ?? 0);
} catch (PDOException $e) {}

$whereSql = match ($tab) {
    'paid'      => "o.status = 'Paid'",
    'packed'    => "o.status = 'Packed'",
    'shipped'   => "o.status = 'Shipped'",
    'delivered' => "o.status = 'Delivered'",
    'pending'   => "o.status = 'Pending Payment'",
    'cancelled' => "o.status = 'Cancelled'",
    'all'       => '1 = 1',
    default     => "o.status IN ('Paid', 'Packed', 'Shipped')",
};

$orders = [];
$orderItemsStmt = null;
try {
    $oStmt = $db->query(
        "SELECT o.id, o.fullname, o.address, o.phone, o.postal,
                o.subtotal, o.shipping, o.packaging_cost,
                o.platform_fee_total, o.seller_payout_total,
                o.escrow_status, o.total, o.status, o.created_at, o.eta, o.completed_at,
                u.name AS buyer_name, u.email AS buyer_email,
                pm.name AS packaging_name
         FROM orders o
         JOIN users u ON u.id = o.user_id
         LEFT JOIN eco_packaging_materials pm ON pm.id = o.packaging_id
         WHERE {$whereSql}
         ORDER BY
            CASE o.status
                WHEN 'Paid' THEN 1
                WHEN 'Packed' THEN 2
                WHEN 'Shipped' THEN 3
                WHEN 'Pending Payment' THEN 4
                WHEN 'Delivered' THEN 5
                ELSE 6
            END,
            o.created_at DESC
         LIMIT 60"
    );
    $orders = $oStmt->fetchAll();

    $orderItemsStmt = $db->prepare(
        'SELECT oi.id, oi.item_id, oi.price, oi.commission_amount, oi.seller_net_amount,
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

include __DIR__ . '/includes/header.php';
?>

<main>
<div class="container page-wrap">

    <!-- Admin Hub Mode Switcher -->
    <div class="admin-hub-switcher mb-3">
        <a href="/qc_dashboard.php" class="admin-hub-pill">
            <i class="bi bi-shield-check"></i> QC Inbound &amp; Grading
        </a>
        <a href="/admin_orders.php" class="admin-hub-pill active">
            <i class="bi bi-truck"></i> Kelola Pesanan &amp; Pengiriman
            <?php if (($kpi['Paid'] + $kpi['Packed']) > 0): ?>
                <span class="hub-count"><?= $kpi['Paid'] + $kpi['Packed'] ?></span>
            <?php endif; ?>
        </a>
    </div>

    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
        <div>
            <h1 class="section-title mb-0" style="margin-bottom:4px;">
                <i class="bi bi-clipboard-data" style="color:var(--color-teal)"></i>
                Admin Order Fulfillment &amp; Escrow Hub
            </h1>
            <p class="text-muted" style="font-size:13px;">
                Kelola pengemasan (Reused Box + Stiker ThriftZone), pengiriman pesanan ke Buyer, serta pantau split payout &amp; komisi platform (20%).
            </p>
        </div>
        <div class="admin-fee-pill">
            <span style="font-size:11px;color:var(--color-gray);display:block;">Komisi Platform (20%)</span>
            <strong style="color:var(--color-teal);font-size:16px;">Rp<?= number_format($commissionSettled, 0, ',', '.') ?></strong>
            <span style="font-size:11px;color:var(--color-gray);">
                (Escrow tertahan: Rp<?= number_format($commissionHeld, 0, ',', '.') ?>)
            </span>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="qc-kpi-grid mb-3">
        <a href="/admin_orders.php?tab=paid" class="qc-kpi-card <?= $tab === 'paid' ? 'active' : '' ?>">
            <span class="qc-kpi-label">Perlu Dikemas (Paid)</span>
            <span class="qc-kpi-val" style="color:#1d4ed8;"><?= $kpi['Paid'] ?></span>
        </a>
        <a href="/admin_orders.php?tab=packed" class="qc-kpi-card <?= $tab === 'packed' ? 'active' : '' ?>">
            <span class="qc-kpi-label">Siap Dikirim (Packed)</span>
            <span class="qc-kpi-val" style="color:#6d28d9;"><?= $kpi['Packed'] ?></span>
        </a>
        <a href="/admin_orders.php?tab=shipped" class="qc-kpi-card <?= $tab === 'shipped' ? 'active' : '' ?>">
            <span class="qc-kpi-label">Sedang Dikirim (Shipped)</span>
            <span class="qc-kpi-val" style="color:#15803d;"><?= $kpi['Shipped'] ?></span>
        </a>
        <a href="/admin_orders.php?tab=delivered" class="qc-kpi-card <?= $tab === 'delivered' ? 'active' : '' ?>">
            <span class="qc-kpi-label">Selesai &amp; Escrow Cair</span>
            <span class="qc-kpi-val" style="color:var(--color-teal);"><?= $kpi['Delivered'] ?></span>
        </a>
    </div>

    <!-- Filter Tabs -->
    <div class="qc-tabs mb-3">
        <a href="/admin_orders.php?tab=actionable" class="qc-tab <?= $tab === 'actionable' ? 'active' : '' ?>">
            <i class="bi bi-lightning-fill"></i> Perlu Diproses &amp; Kirim (<?= $kpi['Paid'] + $kpi['Packed'] + $kpi['Shipped'] ?>)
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
        <a href="/admin_orders.php?tab=delivered" class="qc-tab <?= $tab === 'delivered' ? 'active' : '' ?>">
            Selesai (<?= $kpi['Delivered'] ?>)
        </a>
        <a href="/admin_orders.php?tab=pending" class="qc-tab <?= $tab === 'pending' ? 'active' : '' ?>">
            Belum Bayar (<?= $kpi['Pending Payment'] ?>)
        </a>
        <a href="/admin_orders.php?tab=all" class="qc-tab <?= $tab === 'all' ? 'active' : '' ?>">
            Semua
        </a>
    </div>

    <!-- Orders List -->
    <?php if (empty($orders)): ?>
        <div class="empty-state" style="background:var(--color-card);border-radius:var(--radius-lg);box-shadow:var(--shadow-sm);">
            <i class="bi bi-inbox"></i>
            <h3>Tidak ada pesanan pada tab ini</h3>
            <p>Pesanan yang masuk dari Buyer akan muncul di sini untuk dikemas &amp; dikirim oleh tim gudang ThriftZone.</p>
        </div>
    <?php else: ?>
        <?php foreach ($orders as $order): ?>
            <?php
                $orderItemsStmt->execute([(int) $order['id']]);
                $orderItems = $orderItemsStmt->fetchAll();
                $css        = $statusClass[$order['status']] ?? 'status-pending';
                $escInfo    = $escrowMeta[$order['escrow_status'] ?? 'HELD'] ?? $escrowMeta['HELD'];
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
                            <?php if (!empty($order['eta'])): ?>
                                &bull; ETA: <?= date('d M Y', strtotime($order['eta'])) ?>
                            <?php endif; ?>
                            <?php if (!empty($order['completed_at'])): ?>
                                &bull; Selesai: <?= date('d M Y, H:i', strtotime($order['completed_at'])) ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                        <span class="order-status <?= $escInfo['class'] ?>" style="font-size:11px;">
                            <i class="bi bi-shield-lock"></i> <?= htmlspecialchars($escInfo['label']) ?>
                        </span>
                        <span class="order-status <?= $css ?>">
                            <?= htmlspecialchars($order['status']) ?>
                        </span>
                    </div>
                </div>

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
                                <th>Fee Platform (20%)</th>
                                <th>Net Seller (80%)</th>
                                <th>Ledger</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($orderItems as $oi): ?>
                            <?php
                                $gm = !empty($oi['assigned_grade']) ? getGradeMeta($oi['assigned_grade']) : null;
                                $pStatus = $oi['payout_status'] ?? 'ESCROW_HELD';
                                $pCls = $pStatus === 'SETTLED' ? 'status-delivered' : ($pStatus === 'CANCELLED' ? 'status-cancelled' : 'status-pending');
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
                                    <div style="font-size:11px;color:var(--color-gray);">
                                        <code><?= htmlspecialchars($oi['asset_uid']) ?></code>
                                        <?php if ($gm): ?>
                                            <span class="grade-pill <?= $gm['class'] ?>" style="font-size:10px;padding:1px 6px;"><?= htmlspecialchars($gm['short']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td><?= htmlspecialchars($oi['seller_name'] ?? '-') ?></td>
                                <td style="white-space:nowrap;">Rp<?= number_format((int) $oi['price'], 0, ',', '.') ?></td>
                                <td style="white-space:nowrap;color:var(--color-gray);">Rp<?= number_format((float) $oi['commission_amount'], 0, ',', '.') ?></td>
                                <td style="white-space:nowrap;font-weight:700;color:var(--color-teal);">Rp<?= number_format((float) $oi['seller_net_amount'], 0, ',', '.') ?></td>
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
                        Total Bayar Buyer:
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
                                <i class="bi bi-patch-check-fill"></i> Selesai &amp; Dana Seller sudah dicairkan
                            </span>
                        <?php elseif ($order['status'] === 'Pending Payment'): ?>
                            <span style="font-size:12px;color:var(--color-gray);">
                                Menunggu pembayaran QRIS dari Buyer
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

</div>
</main>

<script>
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
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
