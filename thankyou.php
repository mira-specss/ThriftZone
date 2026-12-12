<?php
/**
 * thankyou.php – Shown after successful payment confirmation (V2).
 */

session_start();
require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php');
    exit;
}

$pageTitle = 'Pesanan Dikonfirmasi';
$orderId   = isset($_GET['order_id']) ? (int) $_GET['order_id'] : 0;
$userId    = (int) $_SESSION['user_id'];

try {
    $db   = getDB();
    $stmt = $db->prepare(
        'SELECT o.id, o.total, o.packaging_cost, o.escrow_status, o.status, o.created_at, o.eta,
                pm.name AS packaging_name
         FROM orders o
         LEFT JOIN eco_packaging_materials pm ON pm.id = o.packaging_id
         WHERE o.id = ? AND o.user_id = ?'
    );
    $stmt->execute([$orderId, $userId]);
    $order = $stmt->fetch();
} catch (PDOException $e) {
    $order = null;
}

include __DIR__ . '/includes/header.php';
?>

<main>
<div class="container">
<div class="thankyou-wrap">

    <div class="thankyou-icon"><i class="bi bi-patch-check-fill"></i></div>

    <h1>Terima Kasih!</h1>

    <p>
        Pesananmu telah <?= ($order && $order['status'] !== 'Pending Payment') ? 'dikonfirmasi' : 'dibuat' ?> dan dana aman ditahan di Escrow ThriftZone.
        Setelah paket diterima, tekan <strong>Pesanan Selesai</strong> di halaman Pesanan Saya untuk mengklaim <strong>Eco-Impact Points</strong> &amp; menyimpan barang ke <strong>Digital Wardrobe</strong>!
    </p>

    <?php if ($order): ?>
    <div style="background:var(--color-card);border-radius:var(--radius-lg);box-shadow:var(--shadow-sm);padding:24px;min-width:300px;text-align:left;">
        <div class="cart-summary-row">
            <span>Nomor Pesanan</span>
            <strong>#<?= str_pad($order['id'], 6, '0', STR_PAD_LEFT) ?></strong>
        </div>
        <?php if (!empty($order['packaging_name'])): ?>
        <div class="cart-summary-row">
            <span>Kemasan Sirkular</span>
            <strong><?= htmlspecialchars($order['packaging_name']) ?> (<?= (float) $order['packaging_cost'] > 0 ? 'Rp' . number_format((float) $order['packaging_cost'], 0, ',', '.') : 'Gratis' ?>)</strong>
        </div>
        <?php endif; ?>
        <div class="cart-summary-row">
            <span>Total Bayar</span>
            <strong style="color:var(--color-teal);">Rp<?= number_format($order['total'], 0, ',', '.') ?></strong>
        </div>
        <div class="cart-summary-row">
            <span>Escrow</span>
            <span class="order-status status-pending" style="font-size:11px;">
                <?= htmlspecialchars($order['escrow_status'] ?? 'HELD') ?>
            </span>
        </div>
        <div class="cart-summary-row">
            <span>Status</span>
            <span class="order-status status-<?= strtolower(str_replace(' ', '-', $order['status'])) ?>">
                <?= htmlspecialchars($order['status']) ?>
            </span>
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
