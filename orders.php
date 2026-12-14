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

    // Load orders with eco-packaging, payment verification, warranty & dispute metadata (newest first)
    $stmt = $db->prepare(
        'SELECT o.id, o.fullname, o.address, o.phone, o.subtotal, o.shipping,
                o.packaging_cost, o.platform_fee_total, o.seller_payout_total,
                o.escrow_status, o.payment_unique_code, o.payment_proof,
                o.payment_submitted_at, o.payment_rejection_note,
                o.shipped_at, o.warranty_expires_at,
                o.dispute_status, o.dispute_reason, o.dispute_proof,
                o.dispute_opened_at, o.dispute_resolved_at, o.dispute_resolution_note,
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
                $cancelled       = ($order['status'] === 'Cancelled');
                $disputeStatus   = $order['dispute_status'] ?? 'NONE';
                $disputeMeta     = getDisputeStatusMeta($disputeStatus);
                $isDisputeOpen   = ($disputeStatus === 'OPEN');
                $isVerifying     = ($order['status'] === 'Pending Payment' && !empty($order['payment_proof']));
                $isRejectedProof = ($order['status'] === 'Pending Payment' && empty($order['payment_proof']) && !empty($order['payment_rejection_note']));
                $canComplete     = in_array($order['status'], ['Paid', 'Packed', 'Shipped'], true)
                                   && (($order['escrow_status'] ?? 'HELD') === 'HELD')
                                   && !$isDisputeOpen;
                $canOpenDispute  = ($order['status'] === 'Shipped' && $disputeStatus === 'NONE');
                $isCompleted     = ($order['status'] === 'Delivered' && ($order['escrow_status'] ?? '') === 'RELEASED');
                $displayStatus   = $isCompleted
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
                        <?php if ($disputeStatus !== 'NONE'): ?>
                            <span class="order-status <?= $disputeMeta['class'] ?>" style="font-size:11px;">
                                <i class="bi bi-exclamation-diamond-fill"></i> <?= htmlspecialchars($disputeMeta['label']) ?>
                            </span>
                        <?php endif; ?>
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
                        <?php if ($order['status'] === 'Shipped'): ?>
                            <div class="warranty-banner">
                                <i class="bi bi-shield-check"></i>
                                <div>
                                    <strong>Garansi Uji Fungsi 2&times;24 Jam:</strong>
                                    <?php if (!empty($order['warranty_expires_at'])): ?>
                                        Berlaku hingga <strong><?= date('d M Y, H:i', strtotime($order['warranty_expires_at'])) ?></strong>.
                                    <?php else: ?>
                                        Periksa kondisi &amp; fungsi barang dalam 48 jam setelah pengiriman.
                                    <?php endif; ?>
                                    Jika barang tidak sesuai QC atau bermasalah, ajukan komplain/retur sebelum menekan <em>Pesanan Selesai</em>.
                                </div>
                            </div>
                        <?php endif; ?>
                        <?php if ($disputeStatus !== 'NONE'): ?>
                            <div class="dispute-info-box <?= $disputeStatus === 'RESOLVED_RELEASE' ? 'dispute-resolved-release' : 'dispute-open-box' ?>">
                                <div style="font-weight:700;font-size:12px;margin-bottom:4px;">
                                    <i class="bi bi-exclamation-octagon-fill"></i>
                                    <?= htmlspecialchars($disputeMeta['label']) ?>
                                    <?php if (!empty($order['dispute_opened_at'])): ?>
                                        <span style="font-weight:400;opacity:.8;">&bull; Diajukan <?= date('d M Y, H:i', strtotime($order['dispute_opened_at'])) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($order['dispute_reason'])): ?>
                                    <div style="font-size:12px;">Alasan Pembeli: <?= htmlspecialchars($order['dispute_reason']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($order['dispute_proof'])): ?>
                                    <div style="font-size:12px;margin-top:3px;">
                                        <a href="/<?= htmlspecialchars($order['dispute_proof']) ?>" target="_blank" style="font-weight:600;">
                                            <i class="bi bi-image"></i> Lihat Foto Bukti Komplain &rarr;
                                        </a>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($order['dispute_resolution_note'])): ?>
                                    <div style="font-size:12px;margin-top:5px;padding-top:5px;border-top:1px solid rgba(0,0,0,.08);">
                                        <strong>Keputusan Admin QC:</strong> <?= htmlspecialchars($order['dispute_resolution_note']) ?>
                                    </div>
                                <?php endif; ?>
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
                        <?php elseif ($isDisputeOpen): ?>
                            <div style="margin-top:8px;">
                                <span class="order-status status-cancelled" style="font-size:11px;padding:5px 12px;">
                                    <i class="bi bi-hourglass-split"></i> Komplain Ditinjau Admin QC (Escrow Ditahan)
                                </span>
                            </div>
                        <?php elseif ($canComplete): ?>
                            <div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap;margin-top:8px;">
                                <?php if ($canOpenDispute): ?>
                                    <button type="button" class="btn btn-cancel btn-sm open-dispute-btn"
                                            data-order-id="<?= $order['id'] ?>"
                                            data-order-label="#<?= str_pad((string) $order['id'], 6, '0', STR_PAD_LEFT) ?>">
                                        <i class="bi bi-exclamation-octagon"></i> Ajukan Komplain / Retur
                                    </button>
                                <?php endif; ?>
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

<!-- Modal Ajukan Komplain / Retur (Garansi Uji Fungsi 2x24 Jam) -->
<div class="tz-modal-backdrop" id="disputeModal" hidden>
    <div class="tz-modal" role="dialog" aria-modal="true" aria-labelledby="disputeModalTitle">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
            <h3 id="disputeModalTitle" style="font-size:18px;font-weight:700;">
                <i class="bi bi-exclamation-octagon-fill" style="color:var(--color-danger)"></i>
                Ajukan Komplain / Retur
            </h3>
            <button type="button" class="filter-close" id="closeDisputeModal" aria-label="Tutup">&times;</button>
        </div>

        <div class="alert alert-warning" style="font-size:12px;margin-bottom:14px;">
            <i class="bi bi-shield-lock-fill"></i>
            <div>
                Pesanan <strong id="disputeOrderLabel"></strong> sedang dilindungi <strong>Garansi Uji Fungsi 2&times;24 Jam</strong>.
                Selama komplain ditinjau Admin QC, dana Escrow tetap aman ditahan (<code>HELD</code>).
            </div>
        </div>

        <form id="disputeForm" enctype="multipart/form-data">
            <input type="hidden" id="disputeOrderId" value="">

            <div class="form-group">
                <label class="form-label" for="disputeReason">
                    Jelaskan Kendala / Ketidaksesuaian Barang <span style="color:var(--color-danger)">*</span>
                </label>
                <textarea
                    id="disputeReason"
                    class="form-control"
                    rows="4"
                    minlength="10"
                    maxlength="1000"
                    placeholder="Contoh: Barang elektronik tidak menyala saat dites, atau ditemukan cacat fisik yang tidak tercatat pada laporan Defect Pinpointing QC…"
                    required
                ></textarea>
                <small class="text-muted" style="font-size:11px;">Minimal 10 karakter.</small>
            </div>

            <div class="form-group">
                <label class="form-label" for="disputeProofInput">
                    Foto Bukti Kondisi / Kendala <span style="font-size:11px;color:var(--color-gray);">(Disarankan · JPG/PNG/WEBP, maks 10 MB)</span>
                </label>
                <input
                    type="file"
                    id="disputeProofInput"
                    class="form-control"
                    accept="image/jpeg,image/png,image/webp,image/gif,image/avif,.jpg,.jpeg,.png,.webp,.gif,.avif"
                >
                <img id="disputeProofPreview" src="" alt="Preview bukti komplain" class="photo-preview">
            </div>

            <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:16px;">
                <button type="button" class="btn btn-secondary btn-sm" id="cancelDisputeBtn">Batal</button>
                <button type="submit" class="btn btn-danger btn-sm" id="submitDisputeBtn">
                    <i class="bi bi-send-exclamation"></i> Kirim Pengajuan Komplain
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const modal      = document.getElementById('disputeModal');
    const closeBtn   = document.getElementById('closeDisputeModal');
    const cancelBtn  = document.getElementById('cancelDisputeBtn');
    const form       = document.getElementById('disputeForm');
    const orderIdEl  = document.getElementById('disputeOrderId');
    const labelEl    = document.getElementById('disputeOrderLabel');
    const reasonEl   = document.getElementById('disputeReason');
    const proofInput = document.getElementById('disputeProofInput');
    const previewImg = document.getElementById('disputeProofPreview');
    const submitBtn  = document.getElementById('submitDisputeBtn');

    if (!modal || !form) return;

    function closeModal() {
        modal.hidden = true;
        document.body.classList.remove('no-scroll');
    }

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.open-dispute-btn');
        if (!btn) return;
        orderIdEl.value      = btn.dataset.orderId || '';
        labelEl.textContent  = btn.dataset.orderLabel || '';
        reasonEl.value       = '';
        if (proofInput) proofInput.value = '';
        if (previewImg) {
            previewImg.src = '';
            previewImg.style.display = 'none';
        }
        modal.hidden = false;
        document.body.classList.add('no-scroll');
    });

    if (proofInput && previewImg) {
        proofInput.addEventListener('change', function () {
            const f = this.files && this.files[0];
            if (!f) {
                previewImg.style.display = 'none';
                return;
            }
            const reader = new FileReader();
            reader.onload = ev => {
                previewImg.src = ev.target.result;
                previewImg.style.display = 'block';
            };
            reader.readAsDataURL(f);
        });
    }

    closeBtn?.addEventListener('click', closeModal);
    cancelBtn?.addEventListener('click', closeModal);
    modal.addEventListener('click', e => { if (e.target === modal) closeModal(); });

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        const reason = reasonEl.value.trim();
        if (reason.length < 10) {
            showToast('Jelaskan alasan komplain minimal 10 karakter.', 'error');
            return;
        }

        submitBtn.disabled = true;
        const prevHtml = submitBtn.innerHTML;
        submitBtn.innerHTML = '<i class="bi bi-hourglass-split"></i> Mengirim…';

        try {
            const fd = new FormData();
            fd.append('action', 'open_dispute');
            fd.append('order_id', orderIdEl.value);
            fd.append('dispute_reason', reason);

            if (proofInput?.files?.[0]) {
                const optRes = typeof window.optimizeImageFile === 'function'
                    ? await window.optimizeImageFile(proofInput.files[0])
                    : { file: proofInput.files[0] };
                fd.append('dispute_proof', optRes.file);
            }

            const res = await fetch('/api/order_action.php', {
                method: 'POST',
                body: fd
            });
            const data = await res.json();
            if (data.success) {
                showToast(data.message);
                closeModal();
                setTimeout(() => window.location.reload(), 900);
            } else {
                showToast(data.message || 'Gagal mengajukan komplain.', 'error');
                submitBtn.disabled = false;
                submitBtn.innerHTML = prevHtml;
            }
        } catch {
            showToast('Koneksi error saat mengajukan komplain.', 'error');
            submitBtn.disabled = false;
            submitBtn.innerHTML = prevHtml;
        }
    });
})();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
