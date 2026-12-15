<?php
/**
 * sell.php – Managed Consignment inbound submission page.
 * Sellers register items as PENDING_INBOUND tickets with courier & tracking number
 * to be sent to ThriftZone QC Warehouse before listing.
 */

session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/v2_helpers.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php');
    exit;
}

$pageTitle = 'Titip Jual (Consignment)';
$userId    = (int) $_SESSION['user_id'];
$errors    = [];
$old       = [];

// Curated MECE sub-types per category (single source of truth)
$subtypes = getCategorySubtypes();

$couriers = [
    'JNE',
    'J&T Express',
    'SiCepat',
    'AnterAja',
    'Pos Indonesia',
    'GoSend / GrabExpress',
    'Drop-off Hub ThriftZone',
];

$db = null;
try {
    $db   = getDB();
    $cats = $db->query('SELECT id, name FROM categories ORDER BY id')->fetchAll();
} catch (PDOException $e) {
    $cats = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // ── Collect & sanitise fields ───────────────────────────
    $old['title']           = trim($_POST['title']           ?? '');
    $old['description']     = trim($_POST['description']     ?? '');
    $old['category_id']     = (int) ($_POST['category_id']   ?? 0);
    $old['subtype']         = trim($_POST['subtype']         ?? '');
    $old['condition']       = trim($_POST['condition']       ?? '');
    $old['price']           = trim($_POST['price']           ?? '');
    $old['courier_name']    = trim($_POST['courier_name']    ?? '');
    $old['tracking_number'] = trim($_POST['tracking_number'] ?? '');

    // ── Validation ─────────────────────────────────────────
    if (mb_strlen($old['title']) < 3) {
        $errors['title'] = 'Judul minimal 3 karakter.';
    }
    if (!$old['category_id']) {
        $errors['category_id'] = 'Pilih kategori.';
    }
    if (!in_array($old['condition'], ['Like new', 'Good', 'Fair'], true)) {
        $errors['condition'] = 'Pilih estimasi kondisi awal.';
    }
    $price = (int) preg_replace('/\D/', '', $old['price']);
    if ($price <= 0) {
        $errors['price'] = 'Harga harus lebih dari 0.';
    }
    if ($old['courier_name'] === '' || mb_strlen($old['courier_name']) > 60) {
        $errors['courier_name'] = 'Pilih kurir atau metode pengiriman ke Gudang QC.';
    }
    if (mb_strlen($old['tracking_number']) < 4 || mb_strlen($old['tracking_number']) > 100) {
        $errors['tracking_number'] = 'Nomor resi / kode drop-off minimal 4 karakter.';
    }

    // ── Multi-photo upload (WAJIB min 1, maks 8 foto, max 10 MB/file) ──
    $uploadedPhotos = [];
    $photoPath      = '';
    $rawPhotoInput  = $_FILES['photos'] ?? ($_FILES['photo'] ?? null);
    if (empty($errors)) {
        $uploadRes = handleMultipleProductPhotoUploads($rawPhotoInput, __DIR__ . '/uploads', TZ_MAX_ITEM_PHOTOS);
        if ($uploadRes['success']) {
            $uploadedPhotos = $uploadRes['paths'];
            $photoPath      = $uploadedPhotos[0];
        } else {
            $errors['photo'] = $uploadRes['message'];
        }
    } else {
        // Still surface missing photo validation alongside other field errors
        $selectedFiles = normalizeUploadedFilesArray($rawPhotoInput);
        if (empty($selectedFiles)) {
            $errors['photo'] = 'Minimal 1 foto barang wajib diunggah agar tim QC dapat melakukan inspeksi & Defect Pinpointing.';
        } elseif (count($selectedFiles) > TZ_MAX_ITEM_PHOTOS) {
            $errors['photo'] = 'Maksimal ' . TZ_MAX_ITEM_PHOTOS . ' foto per barang.';
        }
    }

    // ── Save PENDING_INBOUND item + item_photos + consignment_inbounds ticket ──
    if (empty($errors)) {
        try {
            $db->beginTransaction();

            $assetUid = generateAssetUid($db);

            $insItem = $db->prepare(
                'INSERT INTO items
                   (user_id, category_id, title, description, subtype, target, "condition",
                    size, price, photo, is_sold, asset_uid, cycle_count, consignment_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 1, \'PENDING_INBOUND\')
                 RETURNING id'
            );
            $insItem->execute([
                $userId,
                $old['category_id'],
                $old['title'],
                $old['description'],
                $old['subtype'] ?: null,
                'Unisex',
                $old['condition'],
                null,
                $price,
                $photoPath,
                $assetUid,
            ]);
            $newItemId = (int) $insItem->fetchColumn();

            $insPhoto = $db->prepare(
                'INSERT INTO item_photos (item_id, photo_path, sort_order) VALUES (?, ?, ?)'
            );
            foreach ($uploadedPhotos as $sortIdx => $relPath) {
                $insPhoto->execute([$newItemId, $relPath, $sortIdx]);
            }

            $insInbound = $db->prepare(
                'INSERT INTO consignment_inbounds
                   (item_id, seller_id, courier_name, tracking_number, inbound_status, is_rethrift)
                 VALUES (?, ?, ?, ?, \'IN_TRANSIT\', FALSE)'
            );
            $insInbound->execute([
                $newItemId,
                $userId,
                $old['courier_name'],
                strtoupper($old['tracking_number']),
            ]);

            $db->commit();

            $photoCnt = count($uploadedPhotos);
            $_SESSION['flash'] = [
                'type'    => 'success',
                'message' => "Tiket Consignment berhasil dibuat ({$photoCnt} foto terunggah)! Asset UID: {$assetUid}. Barang berstatus Menunggu Inbound hingga diterima & lolos QC Gudang ThriftZone.",
            ];
            header('Location: /profile.php?tab=listings');
            exit;
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            foreach ($uploadedPhotos as $relPath) {
                $fullPath = __DIR__ . '/' . ltrim($relPath, '/');
                if (is_file($fullPath)) {
                    @unlink($fullPath);
                }
            }
            $errors['general'] = 'Gagal membuat tiket consignment. Silakan coba lagi.';
        }
    }
}

// Count Seller's existing consignment items for shortcut banner to Profile
$myConsignmentCount = 0;
if ($db instanceof PDO) {
    try {
        $stmt = $db->prepare('SELECT COUNT(*) FROM items WHERE user_id = ?');
        $stmt->execute([$userId]);
        $myConsignmentCount = (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        $myConsignmentCount = 0;
    }
}

include __DIR__ . '/includes/header.php';
?>

<main>
<div class="container page-wrap">

    <?php if (!empty($_SESSION['flash'])): ?>
        <div class="alert alert-<?= htmlspecialchars($_SESSION['flash']['type']) ?>">
            <i class="bi bi-check-circle-fill"></i>
            <?= htmlspecialchars($_SESSION['flash']['message']) ?>
        </div>
        <?php unset($_SESSION['flash']); ?>
    <?php endif; ?>

    <!-- Managed Consignment Step Banner -->
    <div class="consignment-steps-card mb-3">
        <div class="consignment-steps-header" style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
            <div>
                <h2><i class="bi bi-box2-heart-fill" style="color:var(--color-teal)"></i> Alur Managed Consignment ThriftZone</h2>
                <p class="text-muted">Setiap barang diverifikasi langsung oleh tim QC untuk meningkatkan kepercayaan pembeli &amp; harga jual.</p>
            </div>
            <a href="/profile.php?tab=listings" class="btn btn-secondary btn-sm">
                <i class="bi bi-box-seam"></i> Lihat Jualan Saya (<?= $myConsignmentCount ?>)
            </a>
        </div>
        <div class="consignment-steps-grid">
            <div class="step-box">
                <span class="step-num">1</span>
                <strong>Buat Tiket &amp; Kirim</strong>
                <small>Isi detail barang + resi pengiriman ke Hub QC ThriftZone.</small>
            </div>
            <div class="step-box">
                <span class="step-num">2</span>
                <strong>Official QC Grading</strong>
                <small>Tim QC menilai skor 0–100 (Grade S/A/B/C), ukuran aktual (cm), &amp; Defect Pins.</small>
            </div>
            <div class="step-box">
                <span class="step-num">3</span>
                <strong>Tayang di Katalog</strong>
                <small>Barang berstatus <code>LISTED</code> tampil dengan badge Grade resmi.</small>
            </div>
            <div class="step-box">
                <span class="step-num">4</span>
                <strong>Auto Split Payout</strong>
                <small>Saat pesanan selesai, <strong>82%–91%</strong> masuk Wallet Seller (komisi bertingkat <strong>18% / 13% / 9%</strong> sesuai tier harga).</small>
            </div>
        </div>
    </div>

    <div class="sell-wrap" style="padding-block:0;">
    <div class="sell-card">
        <h2><i class="bi bi-truck" style="color:var(--color-teal)"></i> Daftarkan Barang &amp; Tiket Inbound</h2>

        <?php if (!empty($errors['general'])): ?>
            <div class="alert alert-error"><i class="bi bi-x-circle"></i> <?= htmlspecialchars($errors['general']) ?></div>
        <?php endif; ?>

        <form method="POST" action="" enctype="multipart/form-data" id="sellForm">

            <!-- Title -->
            <div class="form-group">
                <label class="form-label" for="title">Judul Barang <span style="color:var(--color-danger)">*</span></label>
                <input
                    type="text" id="title" name="title"
                    class="form-control <?= isset($errors['title']) ? 'is-invalid' : '' ?>"
                    value="<?= htmlspecialchars($old['title'] ?? '') ?>"
                    placeholder="Contoh: Motherboard ASUS ROG Z590 / Jaket Denim Vintage"
                    maxlength="200"
                    required
                >
                <?php if (isset($errors['title'])): ?>
                    <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($errors['title']) ?></div>
                <?php endif; ?>
            </div>

            <!-- Description -->
            <div class="form-group">
                <label class="form-label" for="description">Deskripsi Barang</label>
                <textarea
                    id="description" name="description"
                    class="form-control"
                    placeholder="Ceritakan merek, bahan, riwayat pemakaian, atau catatan khusus untuk tim QC."
                    rows="3"
                ><?= htmlspecialchars($old['description'] ?? '') ?></textarea>
            </div>

            <!-- Category & Sub-type -->
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                <div class="form-group">
                    <label class="form-label" for="category_id">Kategori <span style="color:var(--color-danger)">*</span></label>
                    <select
                        id="category_id" name="category_id"
                        class="form-control <?= isset($errors['category_id']) ? 'is-invalid' : '' ?>"
                        required onchange="updateSubtypes(this.value)"
                    >
                        <option value="">-- Pilih Kategori --</option>
                        <?php foreach ($cats as $cat): ?>
                        <option value="<?= $cat['id'] ?>" <?= (isset($old['category_id']) && $old['category_id'] == $cat['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($cat['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['category_id'])): ?>
                        <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($errors['category_id']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label" for="subtype">Tipe</label>
                    <select id="subtype" name="subtype" class="form-control">
                        <option value="">-- Pilih tipe (opsional) --</option>
                    </select>
                </div>
            </div>

            <!-- Initial Condition & Price -->
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                <div class="form-group">
                    <label class="form-label" for="condition">Estimasi Kondisi Awal <span style="color:var(--color-danger)">*</span></label>
                    <select id="condition" name="condition" class="form-control <?= isset($errors['condition']) ? 'is-invalid' : '' ?>" required>
                        <option value="">-- Pilih --</option>
                        <?php foreach (['Like new', 'Good', 'Fair'] as $c): ?>
                        <option value="<?= $c ?>" <?= (isset($old['condition']) && $old['condition'] === $c) ? 'selected' : '' ?>><?= $c ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['condition'])): ?>
                        <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($errors['condition']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label" for="price">Harga Jual (Rp) <span style="color:var(--color-danger)">*</span></label>
                    <input
                        type="number" id="price" name="price"
                        class="form-control <?= isset($errors['price']) ? 'is-invalid' : '' ?>"
                        value="<?= htmlspecialchars($old['price'] ?? '') ?>"
                        placeholder="150000"
                        min="1000"
                        required
                    >
                    <small id="payoutEstimateHint" class="text-muted" style="font-size:12px;display:block;margin-top:4px;">
                        Masukkan harga jual untuk simulasi komisi bertingkat (18% / 13% / 9%).
                    </small>
                    <?php if (isset($errors['price'])): ?>
                        <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($errors['price']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Live Tiered Commission Calculator & Schedule -->
            <div id="commissionCalcBox" class="commission-calc-card mb-3">
                <div class="commission-calc-head">
                    <div>
                        <strong style="font-size:13px;color:var(--color-navy);">
                            <i class="bi bi-calculator-fill" style="color:var(--color-teal);"></i>
                            Simulasi Pendapatan Seller (Komisi Bertingkat)
                        </strong>
                        <div id="calcTierBadge" style="font-size:11px;color:var(--color-gray);margin-top:2px;">
                            Tier otomatis menyesuaikan harga jual barang
                        </div>
                    </div>
                    <span id="calcRatePill" class="order-status status-packed" style="font-size:11px;padding:3px 10px;">
                        Komisi 18%
                    </span>
                </div>

                <div class="commission-calc-metrics">
                    <div class="commission-metric-item">
                        <span>Harga Jual</span>
                        <strong id="calcGrossVal">Rp0</strong>
                    </div>
                    <div class="commission-metric-item">
                        <span id="calcFeeLabel">Komisi QC &amp; Platform (18%)</span>
                        <strong id="calcFeeVal" style="color:#b45309;">-Rp0</strong>
                    </div>
                    <div class="commission-metric-item highlight">
                        <span id="calcNetLabel">Estimasi Masuk Wallet (82%)</span>
                        <strong id="calcNetVal" style="color:var(--color-teal);">Rp0</strong>
                    </div>
                </div>

                <div class="commission-tiers-strip">
                    <?php foreach (getCommissionTiers() as $tier): ?>
                        <div class="commission-tier-chip" data-tier-key="<?= htmlspecialchars($tier['key']) ?>">
                            <div style="font-weight:600;color:var(--color-navy);"><?= htmlspecialchars($tier['range_text']) ?></div>
                            <div style="font-size:11px;color:var(--color-gray);">
                                Fee <strong><?= (int) $tier['rate'] ?>%</strong> &middot; Seller <strong style="color:var(--color-teal);"><?= (int) $tier['seller_rate'] ?>%</strong>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Multi-Photo Gallery Uploader (Min 1, Max 8) -->
            <div class="form-group">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
                    <label class="form-label mb-0" for="photoInput">
                        Foto Barang (Galeri Slide) <span style="color:var(--color-danger)">*</span>
                    </label>
                    <span id="photoSlotCounter" class="order-status status-packed" style="font-size:11px;padding:2px 10px;">
                        0 / <?= TZ_MAX_ITEM_PHOTOS ?> foto
                    </span>
                </div>
                <p class="text-muted" style="font-size:12px;margin-bottom:10px;">
                    Unggah <strong>minimal 1 hingga <?= TZ_MAX_ITEM_PHOTOS ?> foto</strong> (depan, belakang, detail port/tag, minus). Foto pertama otomatis menjadi <strong>Foto Sampul</strong> &mdash; JPG/PNG/WEBP/GIF/AVIF, maks 10 MB/foto.
                </p>

                <!-- Actual submitted multi-file input (kept in sync via DataTransfer) -->
                <input
                    type="file"
                    id="photoInput"
                    name="photos[]"
                    data-max-photos="<?= TZ_MAX_ITEM_PHOTOS ?>"
                    class="form-control <?= isset($errors['photo']) ? 'is-invalid' : '' ?>"
                    accept="image/jpeg,image/png,image/webp,image/gif,image/avif,.jpg,.jpeg,.png,.webp,.gif,.avif"
                    multiple
                    style="display:none;"
                >
                <!-- Picker input used to incrementally append photos -->
                <input
                    type="file"
                    id="photoPickerInput"
                    accept="image/jpeg,image/png,image/webp,image/gif,image/avif,.jpg,.jpeg,.png,.webp,.gif,.avif"
                    multiple
                    style="display:none;"
                >

                <div class="multi-photo-grid" id="multiPhotoGrid">
                    <button type="button" class="multi-photo-add-tile" id="addMorePhotosBtn">
                        <i class="bi bi-camera-fill"></i>
                        <strong>Tambah Foto</strong>
                        <small>Min. 1 · Maks. <?= TZ_MAX_ITEM_PHOTOS ?></small>
                    </button>
                </div>

                <?php if (isset($errors['photo'])): ?>
                    <div class="invalid-feedback" style="display:block;margin-top:6px;"><?= htmlspecialchars($errors['photo']) ?></div>
                <?php endif; ?>
                <div id="photoOptimizeInfo" style="font-size:12px;color:var(--color-teal);margin-top:6px;display:none;"></div>
            </div>

            <!-- Inbound Logistics Box -->
            <div class="inbound-box">
                <h4><i class="bi bi-geo-alt-fill" style="color:var(--color-teal)"></i> Informasi Pengiriman ke Gudang QC ThriftZone</h4>
                <p class="text-muted" style="font-size:12px;margin-bottom:14px;">
                    Tujuan Hub: <strong>ThriftZone QC Warehouse, Jl. Ekonomi Sirkular No. 88, Bandung 40132</strong>
                </p>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                    <div class="form-group mb-0">
                        <label class="form-label" for="courier_name">Kurir / Metode Kirim <span style="color:var(--color-danger)">*</span></label>
                        <select
                            id="courier_name" name="courier_name"
                            class="form-control <?= isset($errors['courier_name']) ? 'is-invalid' : '' ?>"
                            required
                        >
                            <option value="">-- Pilih Kurir --</option>
                            <?php foreach ($couriers as $cr): ?>
                            <option value="<?= htmlspecialchars($cr) ?>" <?= (isset($old['courier_name']) && $old['courier_name'] === $cr) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cr) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['courier_name'])): ?>
                            <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($errors['courier_name']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="form-group mb-0">
                        <label class="form-label" for="tracking_number">Nomor Resi / Kode Drop-off <span style="color:var(--color-danger)">*</span></label>
                        <input
                            type="text" id="tracking_number" name="tracking_number"
                            class="form-control <?= isset($errors['tracking_number']) ? 'is-invalid' : '' ?>"
                            value="<?= htmlspecialchars($old['tracking_number'] ?? '') ?>"
                            placeholder="Contoh: JNE8829104421"
                            maxlength="100"
                            required
                        >
                        <?php if (isset($errors['tracking_number'])): ?>
                            <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($errors['tracking_number']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary" style="width:100%;margin-top:16px;">
                <i class="bi bi-send-check-fill"></i> Buat Tiket Inbound &amp; Kirim ke QC Hub
            </button>

        </form>
    </div>
    </div>

    <div style="text-align:center;margin-top:22px;font-size:13px;color:var(--color-gray);">
        Ingin memantau status QC, tiket inbound, atau pencairan Escrow barang jualanmu?
        <a href="/profile.php?tab=listings" style="font-weight:600;color:var(--color-teal);">Buka Jualan Saya di Profil &rarr;</a>
    </div>

</div>
</main>

<script>
const subtypeData = <?= json_encode($subtypes) ?>;

function updateSubtypes(catId) {
    const sel  = document.getElementById('subtype');
    const list = subtypeData[catId] || [];
    sel.innerHTML = '<option value="">-- Pilih tipe (opsional) --</option>';
    list.forEach(st => {
        const opt = document.createElement('option');
        opt.value       = st;
        opt.textContent = st;
        sel.appendChild(opt);
    });
}

document.addEventListener('DOMContentLoaded', function () {
    const catSel = document.getElementById('category_id');
    const oldSub = <?= json_encode($old['subtype'] ?? '') ?>;
    if (catSel && catSel.value) {
        updateSubtypes(catSel.value);
        const subSel = document.getElementById('subtype');
        if (subSel && oldSub) subSel.value = oldSub;
    }

    const priceInput = document.getElementById('price');
    if (priceInput && typeof window.bindSellCommissionCalculator === 'function') {
        window.bindSellCommissionCalculator(priceInput);
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
