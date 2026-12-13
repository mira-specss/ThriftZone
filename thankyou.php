<?php
/**
 * thankyou.php – Shown after submitting payment proof or after Admin verifies payment.
 */

session_start();
require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php');
    exit;
}

$pageTitle = 'Konfirmasi Pesanan';
$orderId   = isset($_GET['order_id']) ? (int) $_GET['order_id'] : 0;
$userId    = (int) $_SESSION['user_id'];

try {
    $db   = getDB();
    $stmt = $db->prepare(
        'SELECT o.id, o.total, o.packaging_cost, o.escrow_status, o.status,
                o.payment_unique_code, o.payment_proof, o.payment_submitted_at,
                o.created_at, o.eta, pm.name AS packaging_name
         FROM orders o
         LEFT JOIN eco_packaging_materials pm ON pm.id = o.packaging_id
         WHERE o.id = ? AND o.user_id = ?'
    );
    $stmt->execute([$orderId, $userId]);
    $order = $stmt->fetch();
} catch (PDOException $e) {
    $order = null;
}

$isVerifying = ($order && $order['status'] === 'Pending Payment' && !empty($order['payment_proof']));

include __DIR__ . '/includes/header.php';
?>

<main>
<div class="container">
<div class="thankyou-wrap">

    <div class="thankyou-icon">
        <i class="bi <?= $isVerifying ? 'bi-hourglass-split' : 'bi-patch-check-fill' ?>"></i>
    </div>

    <h1><?= $isVerifying ? 'Bukti Pembayaran Diterima!' : 'Terima Kasih!' ?></h1>

    <p>
        <?php if ($isVerifying): ?>
            Bukti transfer QRIS kamu telah diterima dan sedang <strong>diverifikasi oleh Admin ThriftZone</strong> berdasarkan mutasi &amp; kode unik pembayaran.
            Setelah diverifikasi (<code>Paid</code>), tim gudang akan segera mengemas &amp; mengirimkan pesananmu!
        <?php else: ?>
            Pesananmu telah terverifikasi dan dana aman ditahan di Escrow ThriftZone.
            Setelah paket diterima, tekan <strong>Pesanan Selesai</strong> di halaman Pesanan Saya untuk mengklaim <strong>Eco-Impact Points</strong> &amp; menyimpan barang ke <strong>Digital Wardrobe</strong>!
        <?php endif; ?>
    </p>

    <?php if ($order): ?>
    <div style="background:var(--color-card);border-radius:var(--radius-lg);box-shadow:var(--shadow-sm);padding:24px;min-width:300px;text-align:left;">
        <div class="cart-summary-row">
            <span>Nomor Pesanan</span>
            <strong>#<?= str_pad((string) $order['id'], 6, '0', STR_PAD_LEFT) ?></strong>
        </div>
        <?php if (!empty($order['packaging_name'])): ?>
        <div class="cart-summary-row">
            <span>Kemasan Sirkular</span>
            <strong><?= htmlspecialchars($order['packaging_name']) ?> (<?= (float) $order['packaging_cost'] > 0 ? 'Rp' . number_format((float) $order['packaging_cost'], 0, ',', '.') : 'Gratis' ?>)</strong>
        </div>
        <?php endif; ?>
        <div class="cart-summary-row">
            <span>Total Transfer</span>
            <strong style="color:var(--color-teal);">Rp<?= number_format((int) $order['total'], 0, ',', '.') ?></strong>
        </div>
        <div class="cart-summary-row">
            <span>Escrow</span>
            <span class="order-status status-pending" style="font-size:11px;">
                <?= htmlspecialchars($order['escrow_status'] ?? 'HELD') ?>
            </span>
        </div>
        <div class="cart-summary-row">
            <span>Status</span>
            <?php if ($isVerifying): ?>
                <span class="order-status status-packed">Menunggu Verifikasi Admin</span>
            <?php else: ?>
                <span class="order-status status-<?= strtolower(str_replace(' ', '-', $order['status'])) ?>">
                    <?= htmlspecialchars($order['status']) ?>
                </span>
            <?php endif; ?>
        </div>
        <?php if (!empty($order['eta'])): ?>
        <div class="cart-summary-row" style="border:none;">
            <span>Estimasi Tiba</span>
            <strong><?= date('d M Y', strtotime($order['eta'])) ?></strong>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div style="display:flex;gap:12px;flex-wrap:wrap;justify-content:center;margin-top:8px;">
        <a href="/orders.php" class="btn btn-primary">
            <i class="bi bi-box-seam"></i> Lihat Pesanan Saya
        </a>
        <a href="/wardrobe.php" class="btn btn-outline">
            <i class="bi bi-recycle"></i> Digital Wardrobe
        </a>
    </div>

</div>
</div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
