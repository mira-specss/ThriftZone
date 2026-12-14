<?php
/**
 * checkout.php – V2 Order checkout with Automatic Reused Packaging & Escrow Split Payout.
 * - Automatically assigns ThriftZone's reused inbound box/packaging + ThriftZone sticker seal (Rp0)
 * - Decrements reused packaging stock_qty atomically when stock > 0
 * - Computes tiered platform commission per item (18% / 13% / 9%) & seller net payout (82% / 87% / 91%)
 * - Inserts orders (escrow_status = 'HELD'), order_items, and payout_ledger ('ESCROW_HELD')
 */

session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/v2_helpers.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php');
    exit;
}

$pageTitle = 'Checkout';
$userId    = (int) $_SESSION['user_id'];

// Load cart items & automatic reused warehouse packaging
$reusedPackaging = null;
try {
    $db   = getDB();
    $stmt = $db->prepare(
        'SELECT i.id, i.user_id AS seller_id, i.title, i.price, i.photo,
                i.is_sold, i.consignment_status, i.asset_uid,
                g.assigned_grade
         FROM cart_items ci
         JOIN items i ON i.id = ci.item_id
         LEFT JOIN item_qc_gradings g ON g.item_id = i.id
         WHERE ci.user_id = ?
         ORDER BY ci.added_at DESC'
    );
    $stmt->execute([$userId]);
    $cartItems = $stmt->fetchAll();

    $pkgStmt = $db->query(
        'SELECT id, name, material_type, unit_cost, stock_qty, co2_footprint_kg
         FROM eco_packaging_materials
         WHERE is_active = TRUE
         ORDER BY unit_cost ASC, id ASC
         LIMIT 1'
    );
    $reusedPackaging = $pkgStmt->fetch() ?: null;
} catch (PDOException $e) {
    $cartItems       = [];
    $reusedPackaging = null;
}

// Redirect if cart is empty
if (empty($cartItems)) {
    header('Location: /cart.php');
    exit;
}

// Filter out sold or non-LISTED items
$cartItems = array_values(array_filter(
    $cartItems,
    fn($ci) => !$ci['is_sold'] && $ci['consignment_status'] === 'LISTED'
));

if (empty($cartItems)) {
    $_SESSION['flash'] = ['type' => 'error', 'message' => 'Semua barang di keranjang sudah terjual atau belum lolos QC.'];
    header('Location: /cart.php');
    exit;
}

$subtotal    = (int) array_sum(array_column($cartItems, 'price'));
$shipping    = TZ_DEFAULT_SHIPPING;
$packagingCost = $reusedPackaging ? (int) round((float) $reusedPackaging['unit_cost']) : 0;

$errors = [];
$old    = [];

// Auto-fill shipping defaults from user profile on initial GET
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($db) && $db instanceof PDO) {
    $profileDefaults = getCurrentUser($db);
    if ($profileDefaults) {
        $old['fullname'] = (string) ($profileDefaults['name'] ?? '');
        $old['phone']    = (string) ($profileDefaults['phone'] ?? '');
        $old['address']  = (string) ($profileDefaults['default_address'] ?? '');
        $old['postal']   = (string) ($profileDefaults['default_postal'] ?? '');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['fullname'] = trim($_POST['fullname'] ?? '');
    $old['address']  = trim($_POST['address']  ?? '');
    $old['phone']    = trim($_POST['phone']    ?? '');
    $old['postal']   = trim($_POST['postal']   ?? '');

    // ── Server-side validation ──────────────────────────────
    if (mb_strlen($old['fullname']) < 3) {
        $errors['fullname'] = 'Nama lengkap minimal 3 karakter.';
    }
    if (mb_strlen($old['address']) < 10) {
        $errors['address'] = 'Alamat terlalu singkat.';
    }
    if (!preg_match('/^\d{8,15}$/', preg_replace('/\s+/', '', $old['phone']))) {
        $errors['phone'] = 'Nomor telepon harus 8–15 digit angka.';
    }
    if (!preg_match('/^\d{5}$/', $old['postal'])) {
        $errors['postal'] = 'Kode pos harus 5 digit angka.';
    }

    if (empty($errors)) {
        try {
            $db->beginTransaction();

            // 1. Lock & re-validate available LISTED cart items
            $lockItemsStmt = $db->prepare(
                'SELECT i.id, i.user_id AS seller_id, i.title, i.price, i.is_sold, i.consignment_status
                 FROM cart_items ci
                 JOIN items i ON i.id = ci.item_id
                 WHERE ci.user_id = ?
                 FOR UPDATE OF i'
            );
            $lockItemsStmt->execute([$userId]);
            $lockedItems = array_values(array_filter(
                $lockItemsStmt->fetchAll(),
                fn($ci) => !$ci['is_sold'] && $ci['consignment_status'] === 'LISTED'
            ));

            if (empty($lockedItems)) {
                $db->rollBack();
                $errors['general'] = 'Maaf, barang di keranjang baru saja terjual oleh pembeli lain.';
            } else {
                // 2. Automatically assign active reused warehouse packaging & decrement pool if > 0
                $pkgIdToSave   = null;
                $pkgCostToSave = 0;

                $pkgLock = $db->query(
                    'SELECT id, name, unit_cost, stock_qty
                     FROM eco_packaging_materials
                     WHERE is_active = TRUE
                     ORDER BY unit_cost ASC, id ASC
                     LIMIT 1
                     FOR UPDATE'
                );
                $pkgRow = $pkgLock->fetch();

                if ($pkgRow) {
                    $pkgIdToSave   = (int) $pkgRow['id'];
                    $pkgCostToSave = (int) round((float) $pkgRow['unit_cost']);

                    if ((int) $pkgRow['stock_qty'] > 0) {
                        $db->prepare(
                            'UPDATE eco_packaging_materials SET stock_qty = stock_qty - 1 WHERE id = ?'
                        )->execute([$pkgIdToSave]);
                    }
                }

                // 3. Calculate subtotal, tiered platform commission per item (18% / 13% / 9%), seller payout & grand total
                $calcSubtotal          = 0;
                $calcPlatformFeeTotal  = 0.0;
                $calcSellerPayoutTotal = 0.0;
                $lineSplits            = [];

                foreach ($lockedItems as $ci) {
                    $itemPrice = (int) $ci['price'];
                    $split     = calculateCommissionSplit($itemPrice);

                    $calcSubtotal          += $itemPrice;
                    $calcPlatformFeeTotal  += $split['commission_amount'];
                    $calcSellerPayoutTotal += $split['seller_net_amount'];
                    $lineSplits[$ci['id']]  = $split;
                }

                $baseTotal  = $calcSubtotal + $shipping + $pkgCostToSave;
                $uniqueCode = generatePaymentUniqueCode($db, $baseTotal);
                $calcTotal  = $baseTotal + $uniqueCode;

                // 4. Create order with Escrow HELD & unique 3-digit QRIS verification code
                $insOrder = $db->prepare(
                    "INSERT INTO orders
                       (user_id, fullname, address, phone, postal,
                        subtotal, shipping, packaging_id, packaging_cost,
                        platform_fee_total, seller_payout_total, escrow_status,
                        payment_unique_code, total)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'HELD', ?, ?)
                     RETURNING id"
                );
                $insOrder->execute([
                    $userId,
                    $old['fullname'],
                    $old['address'],
                    $old['phone'],
                    $old['postal'],
                    $calcSubtotal,
                    $shipping,
                    $pkgIdToSave,
                    $pkgCostToSave,
                    round($calcPlatformFeeTotal, 2),
                    round($calcSellerPayoutTotal, 2),
                    $uniqueCode,
                    $calcTotal,
                ]);
                $orderId = (int) $insOrder->fetchColumn();

                // 5. Insert order_items, payout_ledger (ESCROW_HELD), mark items SOLD, clear cart
                $insOI = $db->prepare(
                    'INSERT INTO order_items
                       (order_id, item_id, price, seller_id, commission_rate, commission_amount, seller_net_amount)
                     VALUES (?, ?, ?, ?, ?, ?, ?)
                     RETURNING id'
                );
                $insLedger = $db->prepare(
                    "INSERT INTO payout_ledger
                       (order_id, order_item_id, seller_id, gross_amount,
                        commission_rate, commission_amount, net_payout, payout_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'ESCROW_HELD')"
                );
                $markSold = $db->prepare(
                    "UPDATE items SET is_sold = 1, consignment_status = 'SOLD' WHERE id = ?"
                );
                $delCart = $db->prepare(
                    'DELETE FROM cart_items WHERE user_id = ? AND item_id = ?'
                );

                foreach ($lockedItems as $ci) {
                    $split = $lineSplits[$ci['id']];

                    $insOI->execute([
                        $orderId,
                        (int) $ci['id'],
                        (int) $ci['price'],
                        (int) $ci['seller_id'],
                        $split['commission_rate'],
                        $split['commission_amount'],
                        $split['seller_net_amount'],
                    ]);
                    $orderItemId = (int) $insOI->fetchColumn();

                    $insLedger->execute([
                        $orderId,
                        $orderItemId,
                        (int) $ci['seller_id'],
                        $split['gross_amount'],
                        $split['commission_rate'],
                        $split['commission_amount'],
                        $split['seller_net_amount'],
                    ]);

                    $markSold->execute([(int) $ci['id']]);
                    $delCart->execute([$userId, (int) $ci['id']]);
                }

                $db->commit();

                header('Location: /payment.php?order_id=' . $orderId);
                exit;
            }
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $errors['general'] = 'Gagal membuat pesanan. Silakan coba lagi.';
        }
    }
}

$total = $subtotal + $shipping + $packagingCost;

include __DIR__ . '/includes/header.php';
?>

<main>
<div class="container">
<div class="checkout-wrap">

    <!-- Left: Address & Automatic Reused Packaging Info -->
    <div class="checkout-form-card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px;">
            <h3 style="margin:0;"><i class="bi bi-geo-alt-fill" style="color:var(--color-teal)"></i> Alamat Pengiriman</h3>
            <a href="/profile.php?tab=settings" style="font-size:12px;color:var(--color-teal);font-weight:600;">
                <i class="bi bi-sliders"></i> Atur alamat default di Profil
            </a>
        </div>

        <?php if (!empty($errors['general'])): ?>
            <div class="alert alert-error"><i class="bi bi-x-circle"></i> <?= htmlspecialchars($errors['general']) ?></div>
        <?php endif; ?>

        <form method="POST" action="" id="checkoutForm">

            <div class="form-group">
                <label class="form-label" for="fullname">Nama Lengkap</label>
                <input
                    type="text" id="fullname" name="fullname"
                    class="form-control <?= isset($errors['fullname']) ? 'is-invalid' : '' ?>"
                    value="<?= htmlspecialchars($old['fullname'] ?? '') ?>"
                    placeholder="Nama penerima"
                    required
                >
                <?php if (isset($errors['fullname'])): ?>
                    <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($errors['fullname']) ?></div>
                <?php endif; ?>
                <div class="invalid-feedback">Nama lengkap wajib diisi.</div>
            </div>

            <div class="form-group">
                <label class="form-label" for="phone">Nomor Telepon</label>
                <input
                    type="tel" id="phone" name="phone"
                    class="form-control <?= isset($errors['phone']) ? 'is-invalid' : '' ?>"
                    value="<?= htmlspecialchars($old['phone'] ?? '') ?>"
                    placeholder="081234567890"
                    required
                >
                <?php if (isset($errors['phone'])): ?>
                    <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($errors['phone']) ?></div>
                <?php endif; ?>
                <div class="invalid-feedback">Nomor telepon tidak valid.</div>
            </div>

            <div class="form-group">
                <label class="form-label" for="address">Alamat Lengkap</label>
                <textarea
                    id="address" name="address"
                    class="form-control <?= isset($errors['address']) ? 'is-invalid' : '' ?>"
                    placeholder="Jalan, nomor rumah, kelurahan, kecamatan, kota/kabupaten, provinsi"
                    rows="3"
                    required
                ><?= htmlspecialchars($old['address'] ?? '') ?></textarea>
                <?php if (isset($errors['address'])): ?>
                    <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($errors['address']) ?></div>
                <?php endif; ?>
                <div class="invalid-feedback">Alamat wajib diisi.</div>
            </div>

            <div class="form-group">
                <label class="form-label" for="postal">Kode Pos</label>
                <input
                    type="text" id="postal" name="postal"
                    class="form-control <?= isset($errors['postal']) ? 'is-invalid' : '' ?>"
                    value="<?= htmlspecialchars($old['postal'] ?? '') ?>"
                    placeholder="12345"
                    maxlength="5"
                    required
                >
                <?php if (isset($errors['postal'])): ?>
                    <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($errors['postal']) ?></div>
                <?php endif; ?>
                <div class="invalid-feedback">Kode pos harus 5 digit angka.</div>
            </div>

            <!-- Automatic Zero-Waste Reused Packaging Banner -->
            <div class="eco-pkg-card selected" style="margin-bottom:18px;cursor:default;">
                <div style="font-size:24px;color:var(--color-teal);line-height:1;margin-top:2px;">
                    <i class="bi bi-box2-heart-fill"></i>
                </div>
                <div class="eco-pkg-info">
                    <div class="eco-pkg-title">
                        <span>
                            <?= htmlspecialchars($reusedPackaging['name'] ?? 'Reused Inbound Box + Stiker ThriftZone') ?>
                        </span>
                        <span class="badge-rethrift" style="font-size:11px;padding:3px 9px;">
                            <?= $packagingCost > 0 ? '+Rp' . number_format($packagingCost, 0, ',', '.') : 'Gratis (Rp0)' ?>
                        </span>
                    </div>
                    <p style="font-size:12px;color:var(--color-gray);margin:4px 0 6px;line-height:1.5;">
                        Tim Gudang QC ThriftZone <strong>otomatis</strong> membungkus pesananmu menggunakan kardus/kemasan bekas layak pakai dari paket inbound + <strong>stiker segel identitas ThriftZone</strong> (zero-waste, tanpa memesan kemasan baru dari pabrik).
                    </p>
                    <?php if ($reusedPackaging): ?>
                    <div class="eco-pkg-meta">
                        <span><i class="bi bi-recycle"></i> <?= htmlspecialchars($reusedPackaging['material_type']) ?></span>
                        <span>&bull; Pool Gudang: <strong><?= (int) $reusedPackaging['stock_qty'] ?> kemasan</strong></span>
                        <span>&bull; Jejak: <?= number_format((float) $reusedPackaging['co2_footprint_kg'], 3) ?> kg CO₂</span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Escrow & Functional Warranty Info -->
            <div class="alert alert-info" style="font-size:12px;">
                <i class="bi bi-shield-lock-fill"></i>
                <div>
                    <strong>Perlindungan Escrow &amp; Garansi Uji Fungsi 2&times;24 Jam:</strong> Pembayaran ditahan aman di rekening bersama (<code>ESCROW_HELD</code>).
                    Setelah barang dikirim, Anda memiliki <strong>Garansi Uji Fungsi 2&times;24 jam</strong> untuk mengecek kondisi barang atau mengajukan komplain/retur. Dana bersih Seller (<strong>82%–91%</strong> sesuai tier harga) dan komisi layanan QC &amp; platform (<strong>9%–18%</strong>) baru dicairkan otomatis setelah Anda menekan <strong>Pesanan Selesai</strong>.
                </div>
            </div>

            <button type="submit" class="btn btn-primary" style="width:100%;">
                <i class="bi bi-lock-fill"></i> Buat Pesanan &amp; Bayar via Escrow
            </button>
        </form>
    </div>

    <!-- Right: Order summary -->
    <div class="checkout-summary-card">
        <h3><i class="bi bi-receipt" style="color:var(--color-teal)"></i> Ringkasan Pesanan</h3>

        <!-- Items -->
        <?php foreach ($cartItems as $ci): ?>
            <?php $gm = !empty($ci['assigned_grade']) ? getGradeMeta($ci['assigned_grade']) : null; ?>
            <div class="order-item-row">
                <img
                    src="/<?= htmlspecialchars($ci['photo']) ?>"
                    alt="<?= htmlspecialchars($ci['title']) ?>"
                    class="order-thumb"
                    onerror="this.onerror=null; this.src='/assets/img/sample/placeholder.svg';"
                >
                <div style="flex:1;min-width:0;">
                    <div style="font-weight:600;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                        <?= htmlspecialchars($ci['title']) ?>
                    </div>
                    <div style="display:flex;align-items:center;gap:6px;margin-top:2px;">
                        <span style="color:var(--color-teal);font-weight:700;font-size:14px;">
                            Rp<?= number_format($ci['price'], 0, ',', '.') ?>
                        </span>
                        <?php if ($gm): ?>
                            <span class="grade-pill <?= $gm['class'] ?>" style="font-size:10px;padding:1px 6px;">
                                <?= htmlspecialchars($gm['short']) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

        <!-- Totals -->
        <div style="margin-top:16px;">
            <div class="cart-summary-row">
                <span>Subtotal (<?= count($cartItems) ?> barang)</span>
                <span>Rp<?= number_format($subtotal, 0, ',', '.') ?></span>
            </div>
            <div class="cart-summary-row">
                <span>Ongkos Kirim</span>
                <span>Rp<?= number_format($shipping, 0, ',', '.') ?></span>
            </div>
            <div class="cart-summary-row">
                <span>Reused Packaging + Stiker</span>
                <span style="color:#166534;font-weight:600;">
                    <?= $packagingCost > 0 ? 'Rp' . number_format($packagingCost, 0, ',', '.') : 'Gratis (Rp0)' ?>
                </span>
            </div>
            <div class="cart-summary-row">
                <span>Kode Unik Verifikasi QRIS</span>
                <span style="color:var(--color-gray);font-size:12px;">+Rp1–999 (otomatis)</span>
            </div>
            <div class="cart-summary-row">
                <span style="font-weight:700;">Estimasi Total</span>
                <span style="color:var(--color-teal);font-weight:700;font-size:18px;">
                    Rp<?= number_format($total, 0, ',', '.') ?>+
                </span>
            </div>
        </div>
    </div>

</div>
</div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
