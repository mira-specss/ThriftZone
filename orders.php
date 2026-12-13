<?php
/**
 * orders.php – My Orders page (V2).
 * Shows orders with Eco-Packaging info, Escrow status (HELD / RELEASED / REFUNDED),
 * Cancel button for Pending Payment, and "Pesanan Selesai" button for Paid/Packed/Shipped
 * which releases escrow, credits Eco-Impact, and adds items to Digital Wardrobe.
 */

session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/v2_helpers.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php');
    exit;
}

$pageTitle = 'Pesanan Saya';
$userId    = (int) $_SESSION['user_id'];

try {
    $db = getDB();

    // Load orders with eco-packaging & payment verification metadata (newest first)
    $stmt = $db->prepare(
        'SELECT o.id, o.fullname, o.address, o.phone, o.subtotal, o.shipping,
                o.packaging_cost, o.platform_fee_total, o.seller_payout_total,
                o.escrow_status, o.payment_unique_code, o.payment_proof,
                o.payment_submitted_at, o.payment_rejection_note,
                o.total, o.status, o.created_at, o.eta, o.completed_at,
                pm.name AS packaging_name
         FROM orders o
         LEFT JOIN eco_packaging_materials pm ON pm.id = o.packaging_id
         WHERE o.user_id = ?
         ORDER BY o.created_at DESC'
    );
    $stmt->execute([$userId]);
    $orders = $stmt->fetchAll();

    // Load items per order (including passport & official grade)
    $orderItemsStmt = $db->prepare(
        'SELECT oi.price, i.id AS item_id, i.title, i.photo, i.asset_uid, i.cycle_count,
                g.assigned_grade
         FROM order_items oi
         JOIN items i ON i.id = oi.item_id
         LEFT JOIN item_qc_gradings g ON g.item_id = i.id
         WHERE oi.order_id = ?'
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

    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
        <h1 class="section-title mb-0" style="flex:1;">
            <i class="bi bi-box-seam-fill" style="color:var(--color-teal)"></i> Pesanan Saya
        </h1>
        <a href="/wardrobe.php" class="btn btn-outline btn-sm">
            <i class="bi bi-recycle"></i> Buka Digital Wardrobe
        </a>
    </div>

    <?php if (empty($orders)): ?>
        <div class="empty-state">
            <i class="bi bi-box-seam"></i>
            <h3>Belum ada pesanan</h3>
            <p>Yuk, mulai belanja barang preloved terverifikasi QC favoritmu!</p>
            <a href="/" class="btn btn-primary mt-2">Belanja Sekarang</a>
        </div>
    <?php else: ?>
        <?php foreach ($orders as $order): ?>
            <?php
                $orderItemsStmt->execute([$order['id']]);
                $orderItems  = $orderItemsStmt->fetchAll();
                $css         = $statusClass[$order['status']] ?? 'status-pending';
                $escInfo     = $escrowMeta[$order['escrow_status'] ?? 'HELD'] ?? $escrowMeta['HELD'];
                $cancelled   = ($order['status'] === 'Cancelled');
                $isVerifying = ($order['status'] === 'Pending Payment' && !empty($order['payment_proof']));
                $isRejectedProof = ($order['status'] === 'Pending Payment' && empty($order['payment_proof']) && !empty($order['payment_rejection_note']));
                $canComplete = in_array($order['status'], ['Paid', 'Packed', 'Shipped'], true)
                               && (($order['escrow_status'] ?? 'HELD') === 'HELD');
                $isCompleted = ($order['status'] === 'Delivered' && ($order['escrow_status'] ?? '') === 'RELEASED');
                $displayStatus = $isCompleted
                    ? 'Selesai (Delivered)'
                    : ($isVerifying ? 'Menunggu Verifikasi Pembayaran' : $order['status']);
                $displayCss = $isVerifying ? 'status-packed' : $css;
            ?>
            <div class="order-card"<?= $cancelled ? ' style="opacity:.8;"' : '' ?>>
                <!-- Order header -->
                <div class="order-card-header">
                    <div>
                        <div class="order-number">
                            Pesanan #<?= str_pad($order['id'], 6, '0', STR_PAD_LEFT) ?>
                        </div>
                        <div style="font-size:12px;color:var(--color-gray);">
                            <?= date('d M Y, H:i', strtotime($order['created_at'])) ?>
                            <?php if (!empty($order['completed_at'])): ?>
                                &bull; Selesai: <?= date('d M Y, H:i', strtotime($order['completed_at'])) ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                        <span class="order-status <?= $escInfo['class'] ?>" style="font-size:11px;">
                            <i class="bi bi-shield-lock"></i> <?= htmlspecialchars($escInfo['label']) ?>
                        </span>
                        <span class="order-status <?= $displayCss ?>">
                            <?= htmlspecialchars($displayStatus) ?>
                        </span>
                    </div>
                </div>

                <!-- Order items thumbnails -->
                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px;">
                    <?php foreach ($orderItems as $oi): ?>
                        <?php $gm = !empty($oi['assigned_grade']) ? getGradeMeta($oi['assigned_grade']) : null; ?>
                        <a href="/item.php?id=<?= $oi['item_id'] ?>"
                           style="display:flex;align-items:center;gap:10px;background:var(--color-bg);border-radius:var(--radius-sm);padding:8px 12px;font-size:13px;color:inherit;text-decoration:none;">
                            <img
                                src="/<?= htmlspecialchars($oi['photo']) ?>"
                                alt="<?= htmlspecialchars($oi['title']) ?>"
                                style="width:44px;height:44px;object-fit:cover;border-radius:6px;"
                                onerror="this.onerror=null; this.src='/assets/img/sample/placeholder.svg';"
                            >
                            <div>
                                <div style="font-weight:600;color:var(--color-navy);"><?= htmlspecialchars($oi['title']) ?></div>
                                <div style="display:flex;align-items:center;gap:6px;margin-top:2px;">
                                    <span style="color:var(--color-teal);font-weight:600;">
                                        Rp<?= number_format($oi['price'], 0, ',', '.') ?>
                                    </span>
                                    <?php if ($gm): ?>
                                        <span class="grade-pill <?= $gm['class'] ?>" style="font-size:10px;padding:1px 6px;">
                                            <?= htmlspecialchars($gm['short']) ?>
                                        </span>
                                    <?php endif; ?>
                                    <code style="font-size:11px;color:var(--color-gray);"><?= htmlspecialchars($oi['asset_uid']) ?></code>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>

                <!-- Order footer: shipping + eco-packaging + totals + actions -->
                <div style="display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:12px;border-top:1px solid var(--color-border);padding-top:12px;">
                    <div style="display:flex;flex-direction:column;gap:3px;">
                        <div style="font-size:13px;color:var(--color-gray);">
                            Dikirim ke: <strong><?= htmlspecialchars($order['fullname']) ?></strong>
                        </div>
                        <?php if (!empty($order['packaging_name'])): ?>
                            <div style="font-size:12px;color:#0f766e;">
                                <i class="bi bi-recycle"></i>
                                Kemasan: <strong><?= htmlspecialchars($order['packaging_name']) ?></strong>
                                (<?= (float) $order['packaging_cost'] > 0
                                    ? 'Rp' . number_format((float) $order['packaging_cost'], 0, ',', '.')
                                    : 'Gratis · Upcycled' ?>)
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($order['eta']) && !$cancelled && !$isCompleted): ?>
                            <div style="font-size:12px;color:var(--color-gray);">
                                Estimasi tiba: <strong><?= date('d M Y', strtotime($order['eta'])) ?></strong>
                            </div>
                        <?php endif; ?>
                        <?php
                            $fulfillmentHint = match (true) {
                                $isVerifying     => 'Bukti pembayaran QRIS sudah diterima — Admin sedang mencocokkan mutasi.',
                                $isRejectedProof => 'Bukti pembayaran ditolak Admin: ' . $order['payment_rejection_note'],
                                $order['status'] === 'Paid'    => 'Pembayaran terverifikasi — sedang antre dikemas di Gudang QC ThriftZone.',
                                $order['status'] === 'Packed'  => 'Sudah dikemas dengan Reused Box + Stiker ThriftZone, siap diserahkan ke kurir.',
                                $order['status'] === 'Shipped' => 'Paket sedang dalam pengiriman ke alamatmu. Klik "Pesanan Selesai" setelah barang diterima.',
                                default   => '',
                            };
                        ?>
                        <?php if ($fulfillmentHint !== ''): ?>
                            <div style="font-size:12px;color:<?= $isRejectedProof ? '#991b1b' : 'var(--color-navy)' ?>;margin-top:2px;">
                                <i class="bi <?= $isRejectedProof ? 'bi-exclamation-triangle-fill' : 'bi-truck' ?>" style="color:<?= $isRejectedProof ? '#dc2626' : 'var(--color-teal)' ?>"></i>
                                <?= htmlspecialchars($fulfillmentHint) ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div style="text-align:right;">
                        <div style="font-size:12px;color:var(--color-gray);">
                            Subtotal Rp<?= number_format($order['subtotal'], 0, ',', '.') ?>
                            + Ongkir Rp<?= number_format($order['shipping'], 0, ',', '.') ?>
                            <?php if ((float) $order['packaging_cost'] > 0): ?>
                                + Kemasan Rp<?= number_format((float) $order['packaging_cost'], 0, ',', '.') ?>
                            <?php endif; ?>
                            <?php if ((int) ($order['payment_unique_code'] ?? 0) > 0): ?>
                                + Kode Unik Rp<?= (int) $order['payment_unique_code'] ?>
                            <?php endif; ?>
                        </div>
                        <div style="font-size:19px;font-weight:700;color:var(--color-teal);">
                            Rp<?= number_format($order['total'], 0, ',', '.') ?>
                        </div>

                        <?php if ($order['status'] === 'Pending Payment'): ?>
                            <div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap;margin-top:8px;">
                                <button type="button" class="btn btn-cancel btn-sm cancel-order-btn"
                                        data-order-id="<?= $order['id'] ?>">
                                    <i class="bi bi-x-circle"></i> Batalkan
                                </button>
                                <a href="/payment.php?order_id=<?= $order['id'] ?>" class="btn btn-primary btn-sm">
                                    <i class="bi bi-<?= $isVerifying ? 'receipt' : 'credit-card' ?>"></i>
                                    <?= $isVerifying ? 'Lihat Bukti Bayar' : ($isRejectedProof ? 'Upload Ulang Bukti' : 'Bayar & Upload Bukti') ?>
                                </a>
                            </div>
                        <?php elseif ($canComplete): ?>
                            <div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap;margin-top:8px;">
                                <button type="button" class="btn btn-primary btn-sm complete-order-btn"
                                        data-order-id="<?= $order['id'] ?>">
                                    <i class="bi bi-check2-circle"></i> Pesanan Selesai
                                </button>
                            </div>
                        <?php elseif ($isCompleted): ?>
                            <div style="margin-top:8px;">
                                <a href="/wardrobe.php" class="btn btn-outline btn-sm">
                                    <i class="bi bi-recycle"></i> Cek di Digital Wardrobe &amp; Eco-Impact
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

</div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
