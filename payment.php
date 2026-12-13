<?php
/**
 * payment.php – QRIS payment page with 3-digit unique verification code & mandatory receipt upload.
 * Buyers transfer the exact amount (including 3-digit unique code) to ThriftZone's QRIS
 * and upload their payment proof screenshot for Admin verification before status becomes 'Paid'.
 */

session_start();
require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php');
    exit;
}

$pageTitle = 'Pembayaran QRIS';
$orderId   = isset($_GET['order_id']) ? (int) $_GET['order_id'] : 0;
$userId    = (int) $_SESSION['user_id'];

try {
    $db   = getDB();
    $stmt = $db->prepare(
        "SELECT o.*, u.name AS buyer_name
         FROM orders o
         JOIN users u ON u.id = o.user_id
         WHERE o.id = ? AND o.user_id = ?"
    );
    $stmt->execute([$orderId, $userId]);
    $order = $stmt->fetch();
} catch (PDOException $e) {
    $order = null;
}

if (!$order) {
    header('Location: /orders.php');
    exit;
}

if ($order['status'] === 'Cancelled') {
    header('Location: /orders.php');
    exit;
}

// If already verified Paid or beyond, go to thank-you
if ($order['status'] !== 'Pending Payment') {
    header('Location: /thankyou.php?order_id=' . $orderId);
    exit;
}

$uniqueCode      = (int) ($order['payment_unique_code'] ?? 0);
$hasSubmitted    = !empty($order['payment_proof']);
$rejectionNote   = trim((string) ($order['payment_rejection_note'] ?? ''));
$formattedTotal  = number_format((int) $order['total'], 0, ',', '.');

// Highlight last 3 digits if unique code > 0
if ($uniqueCode > 0 && strlen($formattedTotal) >= 3) {
    $prefixPart = substr($formattedTotal, 0, -3);
    $last3Part  = substr($formattedTotal, -3);
    $displayTotalHtml = 'Rp' . htmlspecialchars($prefixPart) . '<span class="unique-code-highlight">' . htmlspecialchars($last3Part) . '</span>';
} else {
    $displayTotalHtml = 'Rp' . htmlspecialchars($formattedTotal);
}

include __DIR__ . '/includes/header.php';
?>

<main>
<div class="container">
<div class="payment-wrap">

    <h1 style="font-size:24px;font-weight:700;">Selesaikan Pembayaran QRIS</h1>
    <p class="text-muted" style="max-width:540px;">
        Scan kode QRIS di bawah, transfer <strong>tepat hingga 3 digit kode unik</strong>, lalu unggah screenshot bukti bayar agar Admin dapat memverifikasi mutasi Anda.
    </p>

    <?php if ($rejectionNote !== '' && !$hasSubmitted): ?>
        <div class="alert alert-error" style="max-width:460px;width:100%;text-align:left;">
            <i class="bi bi-exclamation-octagon-fill"></i>
            <div>
                <strong>Bukti Pembayaran Sebelumnya Ditolak Admin:</strong><br>
                <?= htmlspecialchars($rejectionNote) ?><br>
                <small>Silakan unggah kembali bukti transfer QRIS yang sesuai nominal di bawah.</small>
            </div>
        </div>
    <?php endif; ?>

    <!-- QRIS box -->
    <div class="qris-box" style="max-width:420px;">
        <div style="font-size:13px;font-weight:600;color:var(--color-gray);margin-bottom:10px;text-transform:uppercase;letter-spacing:.5px;">
            QRIS Resmi ThriftZone
        </div>

        <img
            src="/assets/img/qris.jpg?v=2"
            alt="QRIS Resmi THRIFTZONE"
            id="qrisImg"
            style="max-width:320px;margin-inline:auto;border:1px solid var(--color-border);"
        >
        <div style="margin-top:8px;">
            <a href="/assets/img/qris.jpg" download="QRIS-ThriftZone.jpg" style="font-size:12px;font-weight:600;">
                <i class="bi bi-download"></i> Unduh Gambar QRIS
            </a>
        </div>

        <div style="margin-top:16px;font-size:13px;color:var(--color-gray);">
            Transfer <strong>TEPAT</strong> sejumlah:
        </div>
        <div class="payment-total"><?= $displayTotalHtml ?></div>

        <?php if ($uniqueCode > 0): ?>
            <div style="margin-top:6px;">
                <span class="order-status status-pending" style="font-size:11px;text-transform:none;">
                    <i class="bi bi-hash"></i> Termasuk Kode Unik Verifikasi: Rp<?= str_pad((string) $uniqueCode, 3, '0', STR_PAD_LEFT) ?>
                </span>
            </div>
        <?php endif; ?>

        <div style="font-size:12px;color:var(--color-gray);margin-top:8px;">
            Order #<?= str_pad((string) $order['id'], 6, '0', STR_PAD_LEFT) ?>
            &bull; Subtotal Rp<?= number_format((int) $order['subtotal'], 0, ',', '.') ?>
            + Ongkir Rp<?= number_format((int) $order['shipping'], 0, ',', '.') ?>
        </div>
    </div>

    <?php if ($hasSubmitted): ?>
        <!-- Waiting Admin Verification State -->
        <div class="checkout-form-card" style="max-width:460px;width:100%;text-align:left;">
            <div class="alert alert-info" style="margin-bottom:14px;">
                <i class="bi bi-hourglass-split"></i>
                <div>
                    <strong>Bukti Pembayaran Sedang Diverifikasi Admin</strong><br>
                    <small>Diunggah pada <?= date('d M Y, H:i', strtotime($order['payment_submitted_at'])) ?> oleh <strong><?= htmlspecialchars($order['payment_sender_name'] ?? '-') ?></strong>.</small>
                </div>
            </div>

            <div style="margin-bottom:14px;text-align:center;">
                <a href="/<?= htmlspecialchars($order['payment_proof']) ?>" target="_blank" title="Lihat ukuran penuh">
                    <img
                        src="/<?= htmlspecialchars($order['payment_proof']) ?>"
                        alt="Bukti Pembayaran"
                        style="max-height:260px;margin-inline:auto;border-radius:var(--radius-md);border:1px solid var(--color-border);"
                    >
                </a>
                <div style="font-size:11px;color:var(--color-gray);margin-top:6px;">Klik gambar untuk membuka ukuran penuh</div>
            </div>

            <div style="display:flex;gap:10px;flex-wrap:wrap;justify-content:center;">
                <a href="/orders.php" class="btn btn-primary btn-sm">
                    <i class="bi bi-box-seam"></i> Pantau di Pesanan Saya
                </a>
            </div>

            <details style="margin-top:16px;border-top:1px solid var(--color-border);padding-top:12px;">
                <summary style="font-size:12px;font-weight:600;color:var(--color-gray);cursor:pointer;">
                    Salah unggah gambar? Ganti bukti pembayaran
                </summary>
                <form id="paymentProofForm" style="margin-top:12px;">
                    <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                    <div class="form-group">
                        <label class="form-label" for="senderName">Nama Pengirim / E-Wallet / Bank <span style="color:var(--color-danger)">*</span></label>
                        <input type="text" id="senderName" name="sender_name" class="form-control"
                               value="<?= htmlspecialchars($order['payment_sender_name'] ?? $order['buyer_name']) ?>"
                               placeholder="Contoh: Budi Santoso - GoPay / BCA" required maxlength="100">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="proofFileInput">Bukti Transfer Baru <span style="color:var(--color-danger)">*</span></label>
                        <input type="file" id="proofFileInput" name="payment_proof" class="form-control"
                               accept="image/jpeg,image/png,image/webp,image/gif,image/avif,.jpg,.jpeg,.png,.webp,.gif,.avif" required>
                        <img id="proofPreview" src="" alt="Preview bukti" class="photo-preview">
                    </div>
                    <button type="submit" id="submitProofBtn" class="btn btn-primary" style="width:100%;">
                        <i class="bi bi-cloud-upload-fill"></i> Perbarui Bukti Pembayaran
                    </button>
                </form>
            </details>
        </div>
    <?php else: ?>
        <!-- Upload Payment Proof Form -->
        <div class="checkout-form-card" style="max-width:460px;width:100%;text-align:left;">
            <h4 style="font-size:15px;font-weight:700;margin-bottom:10px;">
                <i class="bi bi-receipt-cutoff" style="color:var(--color-teal)"></i>
                Konfirmasi &amp; Upload Bukti Pembayaran
            </h4>
            <ol style="padding-left:18px;font-size:12px;color:var(--color-gray);line-height:1.9;margin-bottom:16px;">
                <li>Scan QRIS di atas dengan e-wallet (GoPay, OVO, DANA, ShopeePay) atau m-banking.</li>
                <li>Masukkan nominal <strong>tepat Rp<?= $formattedTotal ?></strong> (termasuk 3 digit kode unik).</li>
                <li>Screenshot bukti transaksi sukses, lalu unggah pada formulir di bawah ini.</li>
                <li>Admin akan memverifikasi mutasi QRIS sebelum pesanan dikemas &amp; dikirim.</li>
            </ol>

            <form id="paymentProofForm">
                <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">

                <div class="form-group">
                    <label class="form-label" for="senderName">
                        Nama Pengirim / E-Wallet / Bank <span style="color:var(--color-danger)">*</span>
                    </label>
                    <input
                        type="text"
                        id="senderName"
                        name="sender_name"
                        class="form-control"
                        value="<?= htmlspecialchars($order['buyer_name']) ?>"
                        placeholder="Contoh: Siti Rahayu - GoPay / BCA"
                        maxlength="100"
                        required
                    >
                </div>

                <div class="form-group">
                    <label class="form-label" for="proofFileInput">
                        Screenshot Bukti Bayar QRIS <span style="color:var(--color-danger)">*</span>
                        <span style="font-size:11px;color:var(--color-gray);">(JPG/PNG/WEBP · maks 10 MB)</span>
                    </label>
                    <input
                        type="file"
                        id="proofFileInput"
                        name="payment_proof"
                        class="form-control"
                        accept="image/jpeg,image/png,image/webp,image/gif,image/avif,.jpg,.jpeg,.png,.webp,.gif,.avif"
                        required
                    >
                    <img id="proofPreview" src="" alt="Preview bukti bayar" class="photo-preview">
                </div>

                <button type="submit" id="submitProofBtn" class="btn btn-primary" style="width:100%;padding:13px;">
                    <i class="bi bi-check-circle-fill"></i> Kirim Bukti Pembayaran untuk Verifikasi
                </button>
            </form>
        </div>
    <?php endif; ?>

    <!-- Cancel order button (still allowed while Pending Payment) -->
    <button
        type="button"
        class="btn btn-cancel cancel-order-btn"
        data-order-id="<?= (int) $order['id'] ?>"
        style="min-width:220px;"
    >
        <i class="bi bi-x-circle"></i> Batalkan Pesanan
    </button>

    <a href="/orders.php" class="text-muted" style="font-size:13px;">
        Kembali ke Pesanan Saya
    </a>

</div>
</div>
</main>

<script>
(function () {
    const form       = document.getElementById('paymentProofForm');
    const fileInput  = document.getElementById('proofFileInput');
    const previewImg = document.getElementById('proofPreview');
    const submitBtn  = document.getElementById('submitProofBtn');

    if (fileInput && previewImg) {
        fileInput.addEventListener('change', function () {
            const f = this.files[0];
            if (!f) return;
            const reader = new FileReader();
            reader.onload = e => {
                previewImg.src = e.target.result;
                previewImg.style.display = 'block';
            };
            reader.readAsDataURL(f);
        });
    }

    if (form && submitBtn) {
        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            const rawFile = fileInput?.files?.[0];
            if (!rawFile) {
                showToast('Screenshot bukti pembayaran QRIS wajib diunggah.', 'error');
                return;
            }

            submitBtn.disabled = true;
            const prevHtml = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="bi bi-hourglass-split"></i> Mengunggah bukti…';

            try {
                const optRes = typeof window.optimizeImageFile === 'function'
                    ? await window.optimizeImageFile(rawFile)
                    : { file: rawFile };

                const fd = new FormData();
                fd.append('order_id', form.querySelector('input[name="order_id"]').value);
                fd.append('sender_name', document.getElementById('senderName').value.trim());
                fd.append('payment_proof', optRes.file);

                const res = await fetch('/api/payment.php', {
                    method: 'POST',
                    body: fd
                });
                const data = await res.json();
                if (data.success) {
                    showToast(data.message);
                    setTimeout(() => {
                        window.location.href = '/thankyou.php?order_id=' + form.querySelector('input[name="order_id"]').value;
                    }, 900);
                } else {
                    showToast(data.message || 'Gagal mengunggah bukti bayar.', 'error');
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = prevHtml;
                }
            } catch {
                showToast('Koneksi error saat mengunggah bukti.', 'error');
                submitBtn.disabled = false;
                submitBtn.innerHTML = prevHtml;
            }
        });
    }
})();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
