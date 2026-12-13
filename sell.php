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

// Sub-types per category (must match database.sql)
$subtypes = [
    1 => ['Clothes', 'Shoes', 'Bags', 'Accessories'],
    2 => ['Books', 'Vinyl & CDs', 'Games', 'Movies'],
    3 => ['Kitchenware', 'Home Decor', 'Electronics', 'Tools'],
    4 => ['Toys', 'Figurines', 'Trading Cards', 'Coins & Stamps'],
    5 => ['Anything else'],
];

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
    $old['target']          = trim($_POST['target']          ?? '');
    $old['condition']       = trim($_POST['condition']       ?? '');
    $old['size']            = trim($_POST['size']            ?? '');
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
    if (!in_array($old['target'], ['Women', 'Men', 'Unisex', 'Toddler'], true)) {
        $errors['target'] = 'Pilih target pembeli.';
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

    // ── Photo upload (WAJIB, max 10 MB, JPG/PNG/WEBP/GIF/AVIF) ──
    $photoPath = '';
    if (!isset($_FILES['photo']) || $_FILES['photo']['error'] === UPLOAD_ERR_NO_FILE) {
        $errors['photo'] = 'Foto barang wajib diunggah agar tim QC dapat langsung melakukan Defect Pinpointing.';
    } else {
        $uploadRes = handleProductPhotoUpload($_FILES['photo'], __DIR__ . '/uploads');
        if ($uploadRes['success']) {
            $photoPath = $uploadRes['path'];
        } else {
            $errors['photo'] = $uploadRes['message'];
        }
    }

    // ── Save PENDING_INBOUND item + consignment_inbounds ticket ──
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
                $old['target'],
                $old['condition'],
                $old['size'] ?: null,
                $price,
                $photoPath,
                $assetUid,
            ]);
            $newItemId = (int) $insItem->fetchColumn();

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

            $_SESSION['flash'] = [
                'type'    => 'success',
                'message' => "Tiket Consignment berhasil dibuat! Asset UID: {$assetUid}. Barang berstatus Menunggu Inbound hingga diterima & lolos QC Gudang ThriftZone.",
            ];
            header('Location: /sell.php#my-consignments');
            exit;
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $errors['general'] = 'Gagal membuat tiket consignment. Silakan coba lagi.';
        }
    }
}

// Load Seller's own consignment items & tickets
$myConsignments = [];
if ($db instanceof PDO) {
    try {
        $stmt = $db->prepare(
            "SELECT i.id, i.title, i.price, i.photo, i.asset_uid, i.cycle_count,
                    i.consignment_status, i.is_sold, i.created_at,
                    ci.courier_name, ci.tracking_number, ci.inbound_status, ci.is_rethrift, ci.warehouse_notes,
                    g.assigned_grade, g.total_score,
                    ord.order_id, ord.order_status, ord.escrow_status,
                    ord.seller_net_amount, ord.payout_status
             FROM items i
             LEFT JOIN consignment_inbounds ci ON ci.item_id = i.id
             LEFT JOIN item_qc_gradings g ON g.item_id = i.id
             LEFT JOIN LATERAL (
                 SELECT o.id AS order_id, o.status AS order_status, o.escrow_status,
                        oi.seller_net_amount, pl.payout_status
                 FROM order_items oi
                 JOIN orders o ON o.id = oi.order_id
                 LEFT JOIN payout_ledger pl ON pl.order_item_id = oi.id
                 WHERE oi.item_id = i.id
                   AND o.status <> 'Cancelled'
                 ORDER BY oi.id DESC
                 LIMIT 1
             ) ord ON TRUE
             WHERE i.user_id = ?
             ORDER BY i.created_at DESC
             LIMIT 25"
        );
        $stmt->execute([$userId]);
        $myConsignments = $stmt->fetchAll();
    } catch (PDOException $e) {
        $myConsignments = [];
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
        <div class="consignment-steps-header">
            <h2><i class="bi bi-box2-heart-fill" style="color:var(--color-teal)"></i> Alur Managed Consignment ThriftZone</h2>
            <p class="text-muted">Setiap barang diverifikasi langsung oleh tim QC untuk meningkatkan kepercayaan pembeli &amp; harga jual.</p>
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
                <small>Saat pesanan selesai, <strong>80%</strong> masuk Wallet Seller (20% komisi layanan QC &amp; platform).</small>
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
                    placeholder="Contoh: Jaket Denim Levi's Vintage ukuran L"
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

            <!-- Target & Initial Condition -->
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                <div class="form-group">
                    <label class="form-label" for="target">Target <span style="color:var(--color-danger)">*</span></label>
                    <select id="target" name="target" class="form-control <?= isset($errors['target']) ? 'is-invalid' : '' ?>" required>
                        <option value="">-- Pilih --</option>
                        <?php foreach (['Women', 'Men', 'Unisex', 'Toddler'] as $t): ?>
                        <option value="<?= $t ?>" <?= (isset($old['target']) && $old['target'] === $t) ? 'selected' : '' ?>><?= $t ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['target'])): ?>
                        <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($errors['target']) ?></div>
                    <?php endif; ?>
                </div>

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
            </div>

            <!-- Size & Price -->
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                <div class="form-group">
                    <label class="form-label" for="size">Ukuran Tag</label>
                    <input
                        type="text" id="size" name="size"
                        class="form-control"
                        value="<?= htmlspecialchars($old['size'] ?? '') ?>"
                        placeholder="S / M / L / 42 / Free Size"
                        maxlength="30"
                    >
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
                    <small id="payoutEstimateHint" class="text-muted" style="font-size:12px;">
                        Estimasi net payout Seller (80%): <strong>Rp0</strong>
                    </small>
                    <?php if (isset($errors['price'])): ?>
                        <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($errors['price']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Photo -->
            <div class="form-group">
                <label class="form-label" for="photoInput">
                    Foto Barang <span style="color:var(--color-danger)">*</span>
                    <span style="font-size:12px;color:var(--color-gray);">(JPG, PNG, WEBP, GIF, AVIF · maks 10 MB — langsung digunakan untuk QC &amp; Katalog)</span>
                </label>
                <input
                    type="file" id="photoInput" name="photo"
                    class="form-control <?= isset($errors['photo']) ? 'is-invalid' : '' ?>"
                    accept="image/jpeg,image/png,image/webp,image/gif,image/avif,.jpg,.jpeg,.png,.webp,.gif,.avif"
                    required
                >
                <?php if (isset($errors['photo'])): ?>
                    <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($errors['photo']) ?></div>
                <?php endif; ?>
                <div id="photoOptimizeInfo" style="font-size:12px;color:var(--color-teal);margin-top:6px;display:none;"></div>
                <img id="photoPreview" src="" alt="Preview foto" class="photo-preview">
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

    <!-- Seller's Consignment Tracking List -->
    <section id="my-consignments" class="mt-3" style="margin-top:40px;">
        <h2 class="section-title">
            <i class="bi bi-clipboard2-check-fill" style="color:var(--color-teal)"></i>
            Status Barang &amp; Tiket Consignment Saya
        </h2>

        <?php if (empty($myConsignments)): ?>
            <div class="empty-state" style="padding:36px 20px;">
                <i class="bi bi-inbox"></i>
                <h3>Belum ada barang terdaftar</h3>
                <p>Daftarkan barang pertamamu di formulir atas untuk memulai proses QC ThriftZone.</p>
            </div>
        <?php else: ?>
            <div style="overflow-x:auto;background:var(--color-card);border-radius:var(--radius-lg);box-shadow:var(--shadow-sm);">
                <table class="cart-table">
                    <thead>
                        <tr>
                            <th colspan="2">Barang &amp; Passport</th>
                            <th>Kurir &amp; Resi Inbound</th>
                            <th>Status Consignment</th>
                            <th>Hasil QC</th>
                            <th>Penjualan &amp; Escrow</th>
                            <th>Harga</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($myConsignments as $row): ?>
                        <?php
                            $cMeta = getConsignmentStatusMeta($row['consignment_status']);
                            $iMeta = $row['inbound_status'] ? getInboundStatusMeta($row['inbound_status']) : null;
                            $gMeta = $row['assigned_grade'] ? getGradeMeta($row['assigned_grade']) : null;
                        ?>
                        <tr>
                            <td style="width:68px;">
                                <img
                                    src="/<?= htmlspecialchars($row['photo']) ?>"
                                    alt="<?= htmlspecialchars($row['title']) ?>"
                                    class="cart-thumb"
                                    onerror="this.onerror=null; this.src='/assets/img/sample/placeholder.svg';"
                                >
                            </td>
                            <td>
                                <a href="/item.php?id=<?= $row['id'] ?>" style="font-weight:600;color:var(--color-navy);">
                                    <?= htmlspecialchars($row['title']) ?>
                                </a>
                                <div style="font-size:12px;color:var(--color-gray);margin-top:2px;">
                                    <code><?= htmlspecialchars($row['asset_uid']) ?></code>
                                    &bull; Cycle #<?= (int) $row['cycle_count'] ?>
                                    <?php if (!empty($row['is_rethrift'])): ?>
                                        <span class="badge-rethrift">Re-Thrift</span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($row['warehouse_notes'])): ?>
                                    <div style="font-size:12px;color:#991b1b;margin-top:4px;">
                                        <i class="bi bi-chat-left-text"></i> Catatan QC: <?= htmlspecialchars($row['warehouse_notes']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:13px;">
                                <?php if ($row['courier_name']): ?>
                                    <div style="font-weight:600;"><?= htmlspecialchars($row['courier_name']) ?></div>
                                    <code style="font-size:12px;"><?= htmlspecialchars($row['tracking_number']) ?></code>
                                    <?php if ($iMeta): ?>
                                        <div style="margin-top:4px;">
                                            <span class="order-status <?= $iMeta['class'] ?>" style="font-size:10px;padding:2px 8px;">
                                                <?= htmlspecialchars($iMeta['label']) ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted">Pre-V2 Listing</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="order-status <?= $cMeta['class'] ?>" style="font-size:11px;">
                                    <?= htmlspecialchars($cMeta['label']) ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($gMeta): ?>
                                    <span class="grade-pill <?= $gMeta['class'] ?>"><?= htmlspecialchars($gMeta['short']) ?></span>
                                    <div style="font-size:11px;color:var(--color-gray);margin-top:2px;">
                                        Skor <?= (int) $row['total_score'] ?>/100
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size:12px;">Belum dinilai</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:12px;">
                                <?php if (!empty($row['order_id'])): ?>
                                    <?php
                                        $ordLabel = match ($row['order_status']) {
                                            'Pending Payment' => 'Menunggu Bayar Buyer',
                                            'Paid'            => 'Dibayar · Siap Dikemas Gudang',
                                            'Packed'          => 'Dikemas (Reused Box + Stiker)',
                                            'Shipped'         => 'Dikirim ke Buyer',
                                            'Delivered'       => 'Selesai Diterima Buyer',
                                            default           => $row['order_status'],
                                        };
                                        $netAmt = (float) ($row['seller_net_amount'] ?? ($row['price'] * 0.8));
                                        $isSettled = (($row['payout_status'] ?? '') === 'SETTLED' || ($row['escrow_status'] ?? '') === 'RELEASED');
                                    ?>
                                    <div style="font-weight:600;color:var(--color-navy);">
                                        Order #<?= str_pad((string) $row['order_id'], 6, '0', STR_PAD_LEFT) ?>
                                    </div>
                                    <div style="color:var(--color-gray);margin-bottom:3px;"><?= htmlspecialchars($ordLabel) ?></div>
                                    <?php if ($isSettled): ?>
                                        <a href="/wardrobe.php" class="order-status status-delivered" style="font-size:10px;padding:2px 8px;text-decoration:none;">
                                            Cair ke Wallet: +Rp<?= number_format($netAmt, 0, ',', '.') ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="order-status status-pending" style="font-size:10px;padding:2px 8px;">
                                            Escrow Ditahan: Rp<?= number_format($netAmt, 0, ',', '.') ?>
                                        </span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted">Belum terjual</span>
                                <?php endif; ?>
                            </td>
                            <td class="fw-bold" style="color:var(--color-teal);white-space:nowrap;">
                                Rp<?= number_format($row['price'], 0, ',', '.') ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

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
    const payoutHint = document.getElementById('payoutEstimateHint');
    function updatePayoutPreview() {
        const val = parseInt(priceInput?.value || '0', 10);
        if (!payoutHint) return;
        const net = val > 0 ? Math.round(val * 0.8) : 0;
        const fee = val > 0 ? (val - net) : 0;
        payoutHint.innerHTML = 'Estimasi net payout Seller (80%): <strong style="color:var(--color-teal);">Rp'
            + net.toLocaleString('id-ID') + '</strong> <span style="opacity:.75;">(Fee QC &amp; Platform Rp'
            + fee.toLocaleString('id-ID') + ')</span>';
    }
    if (priceInput) {
        priceInput.addEventListener('input', updatePayoutPreview);
        updatePayoutPreview();
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
