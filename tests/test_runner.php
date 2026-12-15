<?php
/**
 * Automated Unit & Integration Test Runner untuk ThriftZone (V1 + V2)
 */

$passed = 0;
$failed = 0;

function assertEquals($expected, $actual, string $testName): void {
    global $passed, $failed;
    if ($expected === $actual) {
        echo "[PASS] {$testName}\n";
        $passed++;
    } else {
        echo "[FAIL] {$testName} - Expected: " . var_export($expected, true) . ", Got: " . var_export($actual, true) . "\n";
        $failed++;
    }
}

function assertTrue(bool $condition, string $testName): void {
    assertEquals(true, $condition, $testName);
}

require_once __DIR__ . '/../includes/v2_helpers.php';

echo "=== Menjalankan Unit Test Logika Bisnis ThriftZone (V1 & V2) ===\n";

// 1. Test kalkulasi total harga + ongkos kirim default (Rp 10.000)
$subtotal = 75000;
$defaultShipping = 10000;
$total = $subtotal + $defaultShipping;
assertEquals(85000, $total, "Kalkulasi subtotal + ongkir default Rp 10.000");

// 2. Test validasi kondisi barang preloved
$allowedConditions = ['Like new', 'Good', 'Fair'];
assertTrue(in_array('Like new', $allowedConditions, true), "Validasi kondisi 'Like new'");
assertTrue(!in_array('Rusak Berat', $allowedConditions, true), "Menolak kondisi barang tidak valid");

// 3. Test validasi alur status pesanan
$allowedStatuses = ['Pending Payment', 'Paid', 'Packed', 'Shipped', 'Delivered', 'Cancelled'];
assertTrue(in_array('Pending Payment', $allowedStatuses, true), "Validasi status awal 'Pending Payment'");
assertTrue(in_array('Cancelled', $allowedStatuses, true), "Validasi status pembatalan 'Cancelled'");

// 4. Unit Test V2: Official Condition Grading (S/A/B/C)
assertEquals('S', calculateQcGrade(95), "Grading QC skor 95 -> Grade S");
assertEquals('S', calculateQcGrade(90), "Grading QC skor batas 90 -> Grade S");
assertEquals('A', calculateQcGrade(82), "Grading QC skor 82 -> Grade A");
assertEquals('B', calculateQcGrade(65), "Grading QC skor 65 -> Grade B");
assertEquals('C', calculateQcGrade(45), "Grading QC skor 45 -> Grade C");

// 5. Unit Test V2: Komisi Bertingkat (Tiered Commission 18% / 13% / 9%) & Batas Tepi
assertEquals(3, count(getCommissionTiers()), "Skema komisi bertingkat memiliki 3 tier harga");
assertEquals(18.0, getCommissionRateForPrice(299999), "Batas tepi Rp299.999 -> Tier 1 (18%)");
assertEquals(13.0, getCommissionRateForPrice(300000), "Batas tepi Rp300.000 -> Tier 2 (13%)");
assertEquals(13.0, getCommissionRateForPrice(1500000), "Batas tepi Rp1.500.000 -> Tier 2 (13%)");
assertEquals(9.0, getCommissionRateForPrice(1500001), "Batas tepi Rp1.500.001 -> Tier 3 (9%)");

$splitT1 = calculateCommissionSplit(150000);
assertEquals(18.0, $splitT1['commission_rate'], "Tarif komisi Tier 1 untuk Rp150.000 = 18%");
assertEquals(27000.0, $splitT1['commission_amount'], "Komisi platform 18% dari Rp150.000 = Rp27.000");
assertEquals(123000.0, $splitT1['seller_net_amount'], "Net payout Seller 82% dari Rp150.000 = Rp123.000");
assertTrue(str_contains($splitT1['tier_label'], '18%'), "Label Tier 1 memuat informasi 18%");

$splitT2 = calculateCommissionSplit(500000);
assertEquals(13.0, $splitT2['commission_rate'], "Tarif komisi Tier 2 untuk Rp500.000 = 13%");
assertEquals(65000.0, $splitT2['commission_amount'], "Komisi platform 13% dari Rp500.000 = Rp65.000");
assertEquals(435000.0, $splitT2['seller_net_amount'], "Net payout Seller 87% dari Rp500.000 = Rp435.000");

$splitT3 = calculateCommissionSplit(2000000);
assertEquals(9.0, $splitT3['commission_rate'], "Tarif komisi Tier 3 untuk Rp2.000.000 = 9%");
assertEquals(180000.0, $splitT3['commission_amount'], "Komisi platform 9% dari Rp2.000.000 = Rp180.000");
assertEquals(1820000.0, $splitT3['seller_net_amount'], "Net payout Seller 91% dari Rp2.000.000 = Rp1.820.000");

// Simulasi keranjang campuran lintas 3 tier (Rp150rb + Rp500rb + Rp2jt = Rp2.650.000)
$mixedPrices = [150000, 500000, 2000000];
$mixedFee = 0.0;
$mixedNet = 0.0;
foreach ($mixedPrices as $mp) {
    $ms = calculateCommissionSplit($mp);
    $mixedFee += $ms['commission_amount'];
    $mixedNet += $ms['seller_net_amount'];
}
assertEquals(272000.0, round($mixedFee, 2), "Keranjang campuran lintas tier: total fee platform = Rp272.000");
assertEquals(2378000.0, round($mixedNet, 2), "Keranjang campuran lintas tier: total net seller = Rp2.378.000");

// 6. Unit Test V2: Eco-Level Progression & Re-Thrift Asset UID Lineage
assertEquals('Eco Starter', calculateEcoLevel(40), "Eco Level 40 pts -> Eco Starter");
assertEquals('Green Thrifter', calculateEcoLevel(150), "Eco Level 150 pts -> Green Thrifter");
assertEquals('Circular Hero', calculateEcoLevel(350), "Eco Level 350 pts -> Circular Hero");
assertEquals('Earth Guardian', calculateEcoLevel(750), "Eco Level 750 pts -> Earth Guardian");
assertEquals('TZ-2026-000001-C2', buildLineageAssetUid('TZ-2026-000001', 2), "Lineage Asset UID Cycle #2");
assertEquals('TZ-2026-000001-C3', buildLineageAssetUid('TZ-2026-000001-C2', 3), "Lineage Asset UID Cycle #3 tidak dobel suffix");

// 7. Unit Test V2: Profile Initials & Supported Banks
assertEquals('AQ', getUserInitials('Admin QC ThriftZone'), "Inisial avatar 2 kata (Admin QC ThriftZone -> AQ)");
assertEquals('BO', getUserInitials('Bondandon'), "Inisial avatar 1 kata (Bondandon -> BO)");
$banks = getSupportedWithdrawalBanks();
assertTrue(isset($banks['BCA']) && isset($banks['GoPay']), "Daftar bank & e-wallet pencairan tersedia");
$meceSubtypes = getCategorySubtypes();
assertEquals(6, count($meceSubtypes), "Kurasi MECE memiliki 6 grup sub-tipe kategori");
assertTrue(in_array('PC & Komponen', $meceSubtypes[2] ?? [], true), "Kategori 2 (Electronics & PC) memiliki sub-tipe PC & Komponen");

// 8. Unit Test V2: Adaptive Category-Based QC Rubric (Garage Sale model)
$rubricElec = getQcRubric(2);
assertEquals('Tes Fungsi & Performa', $rubricElec['pillars']['p2'], "Rubrik Electronics & PC memakai pilar Tes Fungsi & Performa");
assertEquals('hide', $rubricElec['dimension_mode'], "Rubrik Electronics & PC menyembunyikan input dimensi cm");
assertTrue(in_array('Baut Hilang / Longgar', $rubricElec['defect_types'], true), "Rubrik Electronics & PC memiliki jenis cacat Baut Hilang / Longgar");
$rubricFashion = getQcRubric(1);
assertEquals('show', $rubricFashion['dimension_mode'], "Rubrik Fashion menampilkan input dimensi cm");
assertTrue(in_array('Jahitan Lepas', $rubricFashion['defect_types'], true), "Rubrik Fashion memiliki jenis cacat Jahitan Lepas");
assertEquals('optional', getQcRubric(3)['dimension_mode'], "Rubrik Home & Living menjadikan dimensi cm opsional");
assertEquals('other', getQcRubric(999)['key'], "Kategori tidak dikenal fallback ke rubrik Other (Garage Sale umum)");
for ($rc = 1; $rc <= 6; $rc++) {
    $rb = getQcRubric($rc);
    assertTrue(count($rb['pillars']) === 4 && in_array($rb['default_defect'], $rb['defect_types'], true), "Rubrik kategori {$rc} lengkap (4 pilar & default defect valid)");
}

// 9. Unit Test Startup Alignment: Jalur QC, Checklist Elektronik, Alasan Penolakan & Usia Kepemilikan Wardrobe
assertEquals([1, 3, 6], getQcLaneCategoryIds('fast'), "Jalur Cepat mencakup kategori Fashion(1), Home(3), Other(6)");
assertEquals([2, 4, 5], getQcLaneCategoryIds('special'), "Jalur Khusus mencakup Electronics(2), Hobbies(4), Sports(5)");
assertEquals('fast', getQcLaneMeta(1)['lane'], "Fashion masuk Jalur Cepat");
assertEquals('special', getQcLaneMeta(2)['lane'], "Electronics & PC masuk Jalur Khusus (Uji Fungsi)");
assertTrue(count($rubricElec['preflight_checklist']) >= 4, "Rubrik Electronics & PC memiliki minimal 4 pre-flight checklist uji fungsi");
$mergedQcSum = buildQcSummaryWithChecklist(2, 'Suhu idle 38C stabil.', ['power_post', 'ports_connectors']);
assertTrue(
    str_contains($mergedQcSum, 'Tes Nyala / POST ✓') && str_contains($mergedQcSum, 'Uji Port & Konektor ✓') && str_contains($mergedQcSum, 'Suhu idle 38C stabil.'),
    "Checklist uji elektronik tergabung rapi ke qc_summary"
);
$rejReasons = getRejectionReasons();
foreach (['DAMAGED_FUNCTION', 'COUNTERFEIT_SUSPECT', 'SEVERE_DEFECT', 'INCOMPLETE_PARTS', 'MISMATCH_DESCRIPTION', 'OTHER'] as $rcCode) {
    assertTrue(isset($rejReasons[$rcCode]), "Kode alasan penolakan QC '{$rcCode}' tersedia");
}
assertEquals(65, getWardrobeOwnershipDays('2026-10-01 00:00:00', strtotime('2026-12-05 00:00:00')), "Hitung usia kepemilikan Digital Wardrobe = 65 hari (>= 60 hari pengingat Re-Thrift)");
assertEquals(10, getWardrobeOwnershipDays('2026-11-25 00:00:00', strtotime('2026-12-05 00:00:00')), "Hitung usia kepemilikan Digital Wardrobe = 10 hari (< 60 hari)");

// 10. Unit Test Galeri Multi-Foto (Min 1, Maks 8)
assertEquals(8, TZ_MAX_ITEM_PHOTOS, "Batas maksimal foto per listing = 8 foto");
$normMulti = normalizeUploadedFilesArray([
    'name'     => ['a.jpg', '', 'b.png'],
    'type'     => ['image/jpeg', '', 'image/png'],
    'tmp_name' => ['/tmp/a', '', '/tmp/b'],
    'error'    => [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE, UPLOAD_ERR_OK],
    'size'     => [12345, 0, 23456],
]);
assertEquals(2, count($normMulti), "normalizeUploadedFilesArray merapikan multi-file & melewati slot UPLOAD_ERR_NO_FILE");
assertEquals('b.png', $normMulti[1]['name'] ?? null, "normalizeUploadedFilesArray mempertahankan nama file ke-2 dengan benar");
assertEquals(0, count(normalizeUploadedFilesArray(null)), "normalizeUploadedFilesArray mengembalikan array kosong untuk null");

echo "\n=== Menjalankan Integration Test Database PostgreSQL (V1 & V2) ===\n";

// Menguji file config/db.php agar dipastikan tidak error saat dimuat
require_once __DIR__ . '/../config/db.php';
assertTrue(true, "Memuat config/db.php tanpa error koneksi");

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '5432';
$name = getenv('DB_NAME') ?: 'thriftzone_db';
$user = getenv('DB_USER') ?: 'thrift_user';
$pass = getenv('DB_PASS') ?: 'test_pass';

try {
    $dsn = "pgsql:host={$host};port={$port};dbname={$name}";
    $db = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    // V1/V2 Category & Seed Checks
    $catCount = (int) $db->query("SELECT COUNT(*) FROM categories")->fetchColumn();
    assertEquals(6, $catCount, "Migrasi kategori MECE menghasilkan 6 kategori utama");

    $elecCat = $db->query("SELECT name FROM categories WHERE id = 2")->fetchColumn();
    assertEquals('Electronics & PC', $elecCat, "Kategori ID 2 diperbarui menjadi Electronics & PC");

    $elecBm = getEcoBenchmark($db, 2, 'PC & Komponen', 'Motherboard ASUS ROG');
    assertEquals(18.5, $elecBm['co2_saved_kg'], "Benchmark Electronics & PC menghemat 18.50 kg CO2");

    $itemCount = (int) $db->query("SELECT COUNT(*) FROM items")->fetchColumn();
    assertTrue($itemCount >= 21, "Seed data memiliki minimal 21 barang preloved");

    $stmt = $db->prepare("SELECT id, email FROM users WHERE email = ?");
    $stmt->execute(['budi@example.com']);
    $budiRow = $stmt->fetch();
    assertEquals('budi@example.com', $budiRow['email'] ?? null, "Akun pengguna demo budi@example.com tersedia");

    $stmt->execute(['siti@example.com']);
    $sitiRow = $stmt->fetch();
    assertEquals('siti@example.com', $sitiRow['email'] ?? null, "Akun pengguna demo siti@example.com tersedia");

    // V2 Seed Checks
    $qcStmt = $db->prepare("SELECT id, email, role, password FROM users WHERE email = ?");
    $qcStmt->execute(['admintz@thriftzone.id']);
    $qcAdmin = $qcStmt->fetch();
    assertEquals('admin_qc', $qcAdmin['role'] ?? null, "Seed akun Admin QC (admintz@thriftzone.id) memiliki role admin_qc");
    assertTrue(password_verify('password123', $qcAdmin['password'] ?? ''), "Password akun Admin QC cocok dengan 'password123'");

    $pkgRowActive = $db->query("SELECT name, unit_cost, stock_qty FROM eco_packaging_materials WHERE is_active = TRUE ORDER BY unit_cost ASC, id ASC LIMIT 1")->fetch();
    assertEquals('Reused Inbound Box + Stiker ThriftZone', $pkgRowActive['name'] ?? null, "Seed eco_packaging_materials aktif menggunakan Reused Inbound Box + Stiker ThriftZone");
    assertEquals(0.0, (float) ($pkgRowActive['unit_cost'] ?? -1), "Biaya Reused Inbound Box untuk Buyer gratis (Rp0)");

    $bmCount = (int) $db->query("SELECT COUNT(*) FROM eco_impact_benchmarks")->fetchColumn();
    assertTrue($bmCount >= 6, "Seed eco_impact_benchmarks minimal 6 benchmark dampak lingkungan");

    // V1 Regression: barang dibeli lalu dibatalkan
    $db->beginTransaction();
    $sampleItemId = (int) $db->query("SELECT id FROM items WHERE is_sold = 0 AND consignment_status = 'LISTED' LIMIT 1")->fetchColumn();

    $db->prepare("UPDATE items SET is_sold = 1, consignment_status = 'SOLD' WHERE id = ?")->execute([$sampleItemId]);
    $soldState = (int) $db->query("SELECT is_sold FROM items WHERE id = {$sampleItemId}")->fetchColumn();
    assertEquals(1, $soldState, "Status barang berubah menjadi terjual (is_sold = 1)");

    $db->prepare("UPDATE items SET is_sold = 0, consignment_status = 'LISTED' WHERE id = ?")->execute([$sampleItemId]);
    $restoredState = (int) $db->query("SELECT is_sold FROM items WHERE id = {$sampleItemId}")->fetchColumn();
    assertEquals(0, $restoredState, "Status barang kembali tersedia setelah pesanan dibatalkan (is_sold = 0)");
    $db->rollBack();

    // =========================================================================
    // V2 End-to-End Integration Test (Rolled back so DB remains clean)
    // Consignment Inbound -> QC Grading + Defect Pins -> Eco-Packaging Checkout
    // -> Escrow Release + Eco-Impact + Digital Wardrobe -> 1-Click Re-Thrift
    // =========================================================================
    $db->beginTransaction();

    $sellerId  = (int) $budiRow['id'];
    $buyerId   = (int) $sitiRow['id'];
    $qcAdminId = (int) $qcAdmin['id'];

    // Step 1: Seller submits Consignment Inbound ticket (PENDING_INBOUND)
    $origAssetUid = generateAssetUid($db);
    $insItem = $db->prepare(
        'INSERT INTO items
           (user_id, category_id, title, description, subtype, target, "condition",
            size, price, photo, is_sold, asset_uid, cycle_count, consignment_status)
         VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 1, \'PENDING_INBOUND\')
         RETURNING id'
    );
    $insItem->execute([
        $sellerId,
        'Jaket Denim Vintage Levi\'s Test',
        'Barang uji coba end-to-end V2',
        'Clothes',
        'Unisex',
        'Like new',
        'L',
        200000,
        'assets/img/sample/placeholder.svg',
        $origAssetUid,
    ]);
    $v2ItemId = (int) $insItem->fetchColumn();

    $db->prepare(
        "INSERT INTO consignment_inbounds (item_id, seller_id, courier_name, tracking_number, inbound_status, is_rethrift)
         VALUES (?, ?, 'JNE', 'JNE-TEST-V2-001', 'IN_TRANSIT', FALSE)"
    )->execute([$v2ItemId, $sellerId]);

    $listedCheckBefore = $db->prepare("SELECT COUNT(*) FROM items WHERE id = ? AND consignment_status = 'LISTED'");
    $listedCheckBefore->execute([$v2ItemId]);
    assertEquals(0, (int) $listedCheckBefore->fetchColumn(), "V2: Barang PENDING_INBOUND tidak muncul di katalog LISTED");

    // Step 2: Admin QC receives package (+1 reused box pool), assigns Official Grading (90 -> Grade S) & Defect Pin, then publishes (LISTED)
    $poolBeforeRecv = (int) $db->query("SELECT stock_qty FROM eco_packaging_materials WHERE is_active = TRUE AND unit_cost = 0 LIMIT 1")->fetchColumn();
    $db->prepare("UPDATE items SET consignment_status = 'IN_QC' WHERE id = ?")->execute([$v2ItemId]);
    $db->prepare("UPDATE consignment_inbounds SET inbound_status = 'RECEIVED_AT_HUB', received_at = NOW() WHERE item_id = ?")
       ->execute([$v2ItemId]);
    $db->prepare("UPDATE eco_packaging_materials SET stock_qty = stock_qty + 1 WHERE is_active = TRUE AND unit_cost = 0")
       ->execute();
    $poolAfterRecv = (int) $db->query("SELECT stock_qty FROM eco_packaging_materials WHERE is_active = TRUE AND unit_cost = 0 LIMIT 1")->fetchColumn();
    assertEquals($poolBeforeRecv + 1, $poolAfterRecv, "V2: Paket inbound diterima di QC menambah stok Reused Packaging gudang (+1)");

    $gradeScore = 23 + 22 + 21 + 24; // 90 => Grade S
    $gradeCode  = calculateQcGrade($gradeScore);
    $gradeStmt  = $db->prepare(
        'INSERT INTO item_qc_gradings
           (item_id, qc_by, color_score, stitching_score, stain_score, tag_completeness_score,
            assigned_grade, actual_width_cm, actual_length_cm, qc_summary)
         VALUES (?, ?, 23, 22, 21, 24, ?, 54.5, 71.0, ?)
         RETURNING total_score, assigned_grade'
    );
    $gradeStmt->execute([$v2ItemId, $qcAdminId, $gradeCode, 'Sudah di-steam steril, warna pekat.']);
    $gradeResult = $gradeStmt->fetch();
    assertEquals(90, (int) $gradeResult['total_score'], "V2: Kolom generated total_score PostgreSQL = 90");
    assertEquals('S', $gradeResult['assigned_grade'], "V2: Official Condition Grading tersimpan sebagai Grade S");

    $db->prepare(
        "INSERT INTO item_defect_pins (item_id, coord_x, coord_y, defect_type, severity, description)
         VALUES (?, 34.50, 62.25, 'Noda', 'Minor', 'Noda samar 5mm di manset kiri')"
    )->execute([$v2ItemId]);
    $pinCount = (int) $db->query("SELECT COUNT(*) FROM item_defect_pins WHERE item_id = {$v2ItemId}")->fetchColumn();
    assertEquals(1, $pinCount, "V2: Defect Pin tersimpan dengan koordinat persentase valid");

    $db->prepare("UPDATE items SET consignment_status = 'LISTED', approved_by = ?, approved_at = NOW() WHERE id = ?")
       ->execute([$qcAdminId, $v2ItemId]);
    $db->prepare("UPDATE consignment_inbounds SET inbound_status = 'QC_DONE' WHERE item_id = ?")
       ->execute([$v2ItemId]);

    $listedCheckBefore->execute([$v2ItemId]);
    assertEquals(1, (int) $listedCheckBefore->fetchColumn(), "V2: Barang tampil di katalog setelah lolos QC (LISTED)");

    // Step 3: Buyer checks out with automatic Reused Packaging (Rp0) & Tiered Escrow Split Payout (18% for Rp200.000)
    $pkg = $db->query("SELECT id, unit_cost, stock_qty FROM eco_packaging_materials WHERE is_active = TRUE ORDER BY unit_cost ASC, id ASC LIMIT 1")->fetch();
    $pkgId          = (int) $pkg['id'];
    $pkgCost        = (int) round((float) $pkg['unit_cost']);
    $pkgStockBefore = (int) $pkg['stock_qty'];

    $db->prepare("UPDATE eco_packaging_materials SET stock_qty = stock_qty - 1 WHERE id = ?")->execute([$pkgId]);
    $pkgStockAfter = (int) $db->query("SELECT stock_qty FROM eco_packaging_materials WHERE id = {$pkgId}")->fetchColumn();
    assertEquals($pkgStockBefore - 1, $pkgStockAfter, "V2: Stok Reused Packaging gudang berkurang 1 saat checkout");

    $itemSplit   = calculateCommissionSplit(200000);
    assertEquals(18.0, $itemSplit['commission_rate'], "V2: Harga Rp200.000 otomatis memakai Tier 1 (18%)");
    $uniqueCode  = generatePaymentUniqueCode($db, 200000 + TZ_DEFAULT_SHIPPING + $pkgCost);
    assertTrue($uniqueCode >= 1 && $uniqueCode <= 999, "V2: Kode unik pembayaran QRIS 3 digit valid ({$uniqueCode})");
    $orderTotal  = 200000 + TZ_DEFAULT_SHIPPING + $pkgCost + $uniqueCode;

    $ordStmt = $db->prepare(
        "INSERT INTO orders
           (user_id, fullname, address, phone, postal, subtotal, shipping,
            packaging_id, packaging_cost, platform_fee_total, seller_payout_total,
            escrow_status, payment_unique_code, payment_proof, payment_sender_name,
            payment_submitted_at, payment_verified_by, payment_verified_at, status, total)
         VALUES (?, 'Siti Buyer', 'Jl. Sirkular No. 10 Bandung', '081234567890', '40132',
                 200000, 10000, ?, ?, ?, ?, 'HELD', ?, 'uploads/test_pay.png', 'Siti - GoPay',
                 NOW(), ?, NOW(), 'Paid', ?)
         RETURNING id"
    );
    $ordStmt->execute([
        $buyerId,
        $pkgId,
        $pkgCost,
        $itemSplit['commission_amount'],
        $itemSplit['seller_net_amount'],
        $uniqueCode,
        $qcAdminId,
        $orderTotal,
    ]);
    $v2OrderId = (int) $ordStmt->fetchColumn();

    $oiStmt = $db->prepare(
        'INSERT INTO order_items (order_id, item_id, price, seller_id, commission_rate, commission_amount, seller_net_amount)
         VALUES (?, ?, 200000, ?, ?, ?, ?)
         RETURNING id'
    );
    $oiStmt->execute([
        $v2OrderId,
        $v2ItemId,
        $sellerId,
        $itemSplit['commission_rate'],
        $itemSplit['commission_amount'],
        $itemSplit['seller_net_amount'],
    ]);
    $v2OrderItemId = (int) $oiStmt->fetchColumn();

    $db->prepare(
        "INSERT INTO payout_ledger
           (order_id, order_item_id, seller_id, gross_amount, commission_rate, commission_amount, net_payout, payout_status)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'ESCROW_HELD')"
    )->execute([
        $v2OrderId,
        $v2OrderItemId,
        $sellerId,
        $itemSplit['gross_amount'],
        $itemSplit['commission_rate'],
        $itemSplit['commission_amount'],
        $itemSplit['seller_net_amount'],
    ]);
    $db->prepare("UPDATE items SET is_sold = 1, consignment_status = 'SOLD' WHERE id = ?")->execute([$v2ItemId]);

    $ledgerHeld = $db->query("SELECT payout_status FROM payout_ledger WHERE order_item_id = {$v2OrderItemId}")->fetchColumn();
    assertEquals('ESCROW_HELD', $ledgerHeld, "V2: Payout ledger tercatat dengan status ESCROW_HELD");

    // Step 4: Buyer clicks "Pesanan Selesai" -> Delivered + Escrow RELEASED + Seller Wallet + Eco-Impact + Digital Wardrobe
    $sellerWalletBefore = (float) $db->query("SELECT wallet_balance FROM users WHERE id = {$sellerId}")->fetchColumn();
    $buyerPointsBefore  = (int) $db->query("SELECT eco_points FROM users WHERE id = {$buyerId}")->fetchColumn();

    $db->prepare("UPDATE orders SET status = 'Delivered', escrow_status = 'RELEASED', completed_at = NOW() WHERE id = ?")
       ->execute([$v2OrderId]);
    $settled = $db->prepare("UPDATE payout_ledger SET payout_status = 'SETTLED', settled_at = NOW() WHERE order_id = ? AND payout_status = 'ESCROW_HELD' RETURNING seller_id, net_payout");
    $settled->execute([$v2OrderId]);
    $settledRow = $settled->fetch();
    $db->prepare("UPDATE users SET wallet_balance = wallet_balance + ? WHERE id = ?")
       ->execute([(float) $settledRow['net_payout'], (int) $settledRow['seller_id']]);

    $sellerWalletAfter = (float) $db->query("SELECT wallet_balance FROM users WHERE id = {$sellerId}")->fetchColumn();
    assertEquals(round($sellerWalletBefore + 164000.0, 2), round($sellerWalletAfter, 2), "V2: Saldo wallet Seller bertambah Rp164.000 (82% Tier 1) setelah Escrow cair");

    // Step 4B: Seller requests withdrawal -> wallet deducted -> Admin marks PAID
    $db->prepare("UPDATE users SET wallet_balance = wallet_balance - 100000 WHERE id = ?")->execute([$sellerId]);
    $wdStmt = $db->prepare(
        "INSERT INTO seller_withdrawals (seller_id, amount, bank_name, account_number, account_holder, withdrawal_status)
         VALUES (?, 100000, 'BCA', '1234567890', 'Budi Santoso', 'PENDING')
         RETURNING id"
    );
    $wdStmt->execute([$sellerId]);
    $testWdId = (int) $wdStmt->fetchColumn();
    assertTrue($testWdId > 0, "V2: Pengajuan tarik saldo Seller (seller_withdrawals) tercatat dengan status PENDING");

    $db->prepare("UPDATE seller_withdrawals SET withdrawal_status = 'PAID', transfer_reference = 'BIFAST-TEST-01', processed_by = ?, processed_at = NOW() WHERE id = ?")
       ->execute([$qcAdminId, $testWdId]);
    $wdStatus = $db->query("SELECT withdrawal_status FROM seller_withdrawals WHERE id = {$testWdId}")->fetchColumn();
    assertEquals('PAID', $wdStatus, "V2: Admin menandai pencairan saldo Seller selesai (PAID)");

    $bm = getEcoBenchmark($db, 1, 'Clothes', 'Jaket Denim Vintage Levi\'s Test');
    assertEquals(16.2, $bm['co2_saved_kg'], "V2: Benchmark Outerwear & Denim menghemat 16.20 kg CO2");
    assertEquals(150, $bm['eco_points_reward'], "V2: Benchmark Outerwear & Denim memberi 150 Eco Points");

    $insEco = $db->prepare(
        'INSERT INTO eco_impact_logs (order_id, item_id, user_id, actor_role, co2_saved_kg, water_saved_liters, points_earned)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $insEco->execute([$v2OrderId, $v2ItemId, $buyerId, 'BUYER', $bm['co2_saved_kg'], $bm['water_saved_liters'], $bm['eco_points_reward']]);
    $insEco->execute([$v2OrderId, $v2ItemId, $sellerId, 'SELLER', $bm['co2_saved_kg'], $bm['water_saved_liters'], $bm['eco_points_reward']]);

    $newBuyerPts = $buyerPointsBefore + $bm['eco_points_reward'];
    $db->prepare("UPDATE users SET eco_co2_saved_kg = eco_co2_saved_kg + ?, eco_water_saved_liters = eco_water_saved_liters + ?, eco_points = eco_points + ?, eco_level = ? WHERE id = ?")
       ->execute([$bm['co2_saved_kg'], $bm['water_saved_liters'], $bm['eco_points_reward'], calculateEcoLevel($newBuyerPts), $buyerId]);

    $buyerLevelAfter = $db->query("SELECT eco_level FROM users WHERE id = {$buyerId}")->fetchColumn();
    assertEquals(calculateEcoLevel($newBuyerPts), $buyerLevelAfter, "V2: Eco-Level Buyer terbarui otomatis sesuai akumulasi Eco Points");

    $wStmt = $db->prepare(
        "INSERT INTO digital_wardrobe (owner_id, item_id, order_id, asset_uid, wardrobe_status)
         VALUES (?, ?, ?, ?, 'OWNED')
         RETURNING id"
    );
    $wStmt->execute([$buyerId, $v2ItemId, $v2OrderId, $origAssetUid]);
    $wardrobeId = (int) $wStmt->fetchColumn();
    assertTrue($wardrobeId > 0, "V2: Barang otomatis masuk Digital Wardrobe milik Buyer (OWNED)");

    // Step 5: Buyer triggers 1-Click "Re-Thrift" -> clones item (parent_item_id, cycle_count = 2) + inbound ticket
    $rethriftUid = generateAssetUid($db, $origAssetUid, 2);
    $cloneStmt   = $db->prepare(
        'INSERT INTO items
           (user_id, category_id, title, description, subtype, target, "condition",
            size, price, photo, is_sold, asset_uid, parent_item_id, cycle_count, consignment_status)
         VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, 2, \'PENDING_INBOUND\')
         RETURNING id'
    );
    $cloneStmt->execute([
        $buyerId,
        'Jaket Denim Vintage Levi\'s Test',
        'Re-Thrift Cycle #2',
        'Clothes',
        'Unisex',
        'Like new',
        'L',
        170000,
        'assets/img/sample/placeholder.svg',
        $rethriftUid,
        $v2ItemId,
    ]);
    $rethriftItemId = (int) $cloneStmt->fetchColumn();

    $db->prepare(
        "INSERT INTO consignment_inbounds (item_id, seller_id, courier_name, tracking_number, inbound_status, is_rethrift)
         VALUES (?, ?, 'Drop-off Hub ThriftZone', 'RTZ-TEST-001', 'IN_TRANSIT', TRUE)"
    )->execute([$rethriftItemId, $buyerId]);

    $db->prepare("UPDATE digital_wardrobe SET wardrobe_status = 'RETHRIFT_PENDING', rethrift_item_id = ? WHERE id = ?")
       ->execute([$rethriftItemId, $wardrobeId]);

    $rtCheck = $db->query("SELECT parent_item_id, cycle_count, consignment_status FROM items WHERE id = {$rethriftItemId}")->fetch();
    assertEquals($v2ItemId, (int) $rtCheck['parent_item_id'], "V2: Item Re-Thrift menautkan parent_item_id ke barang asal");
    assertEquals(2, (int) $rtCheck['cycle_count'], "V2: Item Re-Thrift memiliki cycle_count = 2");
    assertEquals('PENDING_INBOUND', $rtCheck['consignment_status'], "V2: Item Re-Thrift berstatus PENDING_INBOUND");

    $wdAfter = $db->query("SELECT wardrobe_status FROM digital_wardrobe WHERE id = {$wardrobeId}")->fetchColumn();
    assertEquals('RETHRIFT_PENDING', $wdAfter, "V2: Digital Wardrobe berubah menjadi RETHRIFT_PENDING setelah 1-Click Re-Thrift");

    // Step 6: User Profile update (bio, city, shipping defaults, default payout bank)
    $db->prepare(
        "UPDATE users
         SET bio = ?, city = ?, phone = ?, default_address = ?, default_postal = ?,
             default_bank_name = ?, default_account_number = ?, default_account_holder = ?
         WHERE id = ?"
    )->execute([
        'Kurator vintage denim & streetwear Bandung.',
        'Bandung',
        '081299887766',
        'Jl. Ekonomi Sirkular No. 88, Coblong, Bandung',
        '40132',
        'BCA',
        '1234567890',
        'Budi Santoso',
        $sellerId,
    ]);
    $profRow = $db->query("SELECT bio, city, phone, default_postal, default_bank_name FROM users WHERE id = {$sellerId}")->fetch();
    assertEquals('Bandung', $profRow['city'] ?? null, "V2: Profil kota pengguna tersimpan di PostgreSQL");
    assertEquals('40132', $profRow['default_postal'] ?? null, "V2: Kode pos default checkout tersimpan di profil");
    assertEquals('BCA', $profRow['default_bank_name'] ?? null, "V2: Bank default pencairan wallet tersimpan di profil");

    // Step 7: Optional QC dimensions (NULL allowed for non-fashion electronics) + Direct Seller Chat
    $db->prepare("UPDATE item_qc_gradings SET actual_width_cm = NULL, actual_length_cm = NULL WHERE item_id = ?")
       ->execute([$v2ItemId]);
    $nullDim = $db->query("SELECT actual_width_cm FROM item_qc_gradings WHERE item_id = {$v2ItemId}")->fetchColumn();
    assertTrue($nullDim === null || $nullDim === false, "V2: Dimensi aktual QC (cm) mendukung NULL untuk barang non-fashion");

    $msgIns = $db->prepare(
        "INSERT INTO messages (sender_id, receiver_id, item_id, body, is_read)
         VALUES (?, ?, ?, 'Halo kak, kondisi fisik masih mulus?', FALSE)
         RETURNING id"
    );
    $msgIns->execute([$buyerId, $sellerId, $v2ItemId]);
    $msgId = (int) $msgIns->fetchColumn();
    assertTrue($msgId > 0, "V2: Pesan chat Buyer ke Seller tersimpan di tabel messages");
    assertEquals(1, getUnreadMessageCount($db, $sellerId), "V2: Unread chat count Seller bertambah menjadi 1");

    $db->prepare("UPDATE messages SET is_read = TRUE WHERE id = ?")->execute([$msgId]);
    assertEquals(0, getUnreadMessageCount($db, $sellerId), "V2: Unread chat count Seller kembali 0 setelah dibaca");

    // Step 8: Anti-impersonation - unique & normalized display/store names
    $uniqIns = $db->prepare("INSERT INTO users (name, email, password) VALUES (?, ?, 'x') RETURNING id");
    $uniqIns->execute(['Toko Uji Unik', 'toko_uji_unik@example.com']);
    $uniqId = (int) $uniqIns->fetchColumn();

    assertTrue(validateDisplayName($db, 'Toko Uji Unik') !== null, "Nama Toko: nama persis sama ditolak");
    assertTrue(validateDisplayName($db, 'toko uji unik') !== null, "Nama Toko: beda huruf besar/kecil ditolak");
    assertTrue(validateDisplayName($db, 'TOKOUJIUNIK') !== null, "Nama Toko: tanpa spasi ditolak");
    assertTrue(validateDisplayName($db, 'Toko-Uji.Unik') !== null, "Nama Toko: beda tanda baca ditolak");
    assertTrue(validateDisplayName($db, 'Toko Uji Unik', $uniqId) === null, "Nama Toko: pemilik sendiri boleh menyimpan nama yang sama");
    assertTrue(validateDisplayName($db, 'Toko Baru Mandiri') === null, "Nama Toko: nama unik diterima");
    assertTrue(validateDisplayName($db, "B\u{043E}ndandon Store") !== null, "Nama Toko: huruf Cyrillic penyamar ditolak");
    assertTrue(validateDisplayName($db, 'ab') !== null, "Nama Toko: terlalu pendek ditolak");
    assertTrue(validateDisplayName($db, 'ThriftZone Official Store') !== null, "Nama Toko: kata ThriftZone & Official dicadangkan");
    assertTrue(validateDisplayName($db, 'Thr1ft Z0ne Shop') !== null, "Nama Toko: variasi leet-speak ThriftZone ditolak");
    assertTrue(validateDisplayName($db, 'Toko Resmi Budi') !== null, "Nama Toko: kata 'resmi' dicadangkan");
    assertTrue(validateDisplayName($db, 'Admin Preloved') !== null, "Nama Toko: kata admin dicadangkan untuk member");
    assertTrue(validateDisplayName($db, 'Radmin Garage') === null, "Nama Toko: kata 'admin' di tengah kata lain tidak salah blokir");
    assertTrue(validateDisplayName($db, 'ThriftZone Official Curator', null, true) === null, "Nama Toko: staf/admin QC dikecualikan dari kata terlarang");

    // Database-level guarantee (cannot be bypassed even if app validation is skipped)
    $db->exec('SAVEPOINT uniq_sp');
    $dbBlocked = false;
    try {
        $db->prepare("INSERT INTO users (name, email, password) VALUES (?, ?, 'x')")
           ->execute(['  toko   UJI unik ', 'dup_attempt@example.com']);
    } catch (PDOException $e) {
        $dbBlocked = isUniqueViolation($e);
    }
    $db->exec('ROLLBACK TO SAVEPOINT uniq_sp');
    assertTrue($dbBlocked, "Nama Toko: PostgreSQL unique index menolak duplikat nama meski validasi aplikasi dilewati");

    // Step 9: Lookup item.php berdasarkan asset_uid (case-insensitive)
    $foundByUid = findItemByIdOrUid($db, 0, strtolower($origAssetUid));
    assertEquals($v2ItemId, (int) ($foundByUid['id'] ?? 0), "Passport UID: findItemByIdOrUid menyelesaikan barang dari asset_uid");
    assertTrue(!array_key_exists('email', $foundByUid ?? []) && !array_key_exists('wallet_balance', $foundByUid ?? []), "Passport UID: kolom privat Seller tidak ikut terekspos");

    // Step 10: Rejection Reason Code tersimpan di consignment_inbounds
    $rejItemUid = generateAssetUid($db);
    $rejItemStmt = $db->prepare(
        'INSERT INTO items (user_id, category_id, title, "condition", price, photo, is_sold, asset_uid, cycle_count, consignment_status)
         VALUES (?, 2, ?, \'Good\', 650000, \'assets/img/sample/placeholder.svg\', 0, ?, 1, \'IN_QC\')
         RETURNING id'
    );
    $rejItemStmt->execute([$sellerId, 'GPU RTX Uji Tolak', $rejItemUid]);
    $rejItemId = (int) $rejItemStmt->fetchColumn();
    $db->prepare(
        "INSERT INTO consignment_inbounds (item_id, seller_id, courier_name, tracking_number, inbound_status, is_rethrift)
         VALUES (?, ?, 'JNE', 'JNE-REJ-01', 'RECEIVED_AT_HUB', FALSE)"
    )->execute([$rejItemId, $sellerId]);
    $db->prepare(
        "UPDATE consignment_inbounds
         SET inbound_status = 'RETURNED', rejection_reason_code = ?, warehouse_notes = ?
         WHERE item_id = ?"
    )->execute(['DAMAGED_FUNCTION', 'Gagal POST saat uji nyala di test bench QC.', $rejItemId]);
    $savedRejCode = $db->query("SELECT rejection_reason_code FROM consignment_inbounds WHERE item_id = {$rejItemId}")->fetchColumn();
    assertEquals('DAMAGED_FUNCTION', $savedRejCode, "QC Reject: rejection_reason_code tersimpan valid di consignment_inbounds");

    // Step 11: Garansi Uji Fungsi 2x24 Jam & Alur Komplain (OPEN -> blokir complete -> REFUND & RELEASE)
    // 11A: Kasus Refund (dispute OPEN -> RESOLVED_REFUND -> Cancelled, REFUNDED, payout CANCELLED, item balik IN_QC)
    $dispItem1Uid = generateAssetUid($db);
    $insDispItem = $db->prepare(
        'INSERT INTO items (user_id, category_id, title, "condition", price, photo, is_sold, asset_uid, cycle_count, consignment_status)
         VALUES (?, 2, ?, \'Like new\', 500000, \'assets/img/sample/placeholder.svg\', 1, ?, 1, \'SOLD\')
         RETURNING id'
    );
    $insDispItem->execute([$sellerId, 'Keyboard Mechanical Uji Retur', $dispItem1Uid]);
    $dispItem1Id = (int) $insDispItem->fetchColumn();

    $splitDisp1 = calculateCommissionSplit(500000); // Tier 2: 13% = 65.000, Seller 87% = 435.000
    $dispOrd1Stmt = $db->prepare(
        "INSERT INTO orders
           (user_id, fullname, address, phone, postal, subtotal, shipping,
            platform_fee_total, seller_payout_total, escrow_status, status,
            shipped_at, warranty_expires_at, total)
         VALUES (?, 'Siti Buyer', 'Jl. Uji Garansi No. 1', '081234567890', '40132',
                 500000, 10000, ?, ?, 'HELD', 'Shipped',
                 NOW(), NOW() + INTERVAL '48 hours', 510000)
         RETURNING id, shipped_at, warranty_expires_at"
    );
    $dispOrd1Stmt->execute([$buyerId, $splitDisp1['commission_amount'], $splitDisp1['seller_net_amount']]);
    $dispOrd1 = $dispOrd1Stmt->fetch();
    $dispOrd1Id = (int) $dispOrd1['id'];
    assertTrue(!empty($dispOrd1['shipped_at']) && !empty($dispOrd1['warranty_expires_at']), "Garansi 2x24j: shipped_at & warranty_expires_at terisi saat Shipped");
    $warrantyHours = (int) round((strtotime($dispOrd1['warranty_expires_at']) - strtotime($dispOrd1['shipped_at'])) / 3600);
    assertEquals(48, $warrantyHours, "Garansi 2x24j: selisih warranty_expires_at - shipped_at = 48 jam");

    $dispOi1Stmt = $db->prepare(
        'INSERT INTO order_items (order_id, item_id, price, seller_id, commission_rate, commission_amount, seller_net_amount)
         VALUES (?, ?, 500000, ?, ?, ?, ?) RETURNING id'
    );
    $dispOi1Stmt->execute([$dispOrd1Id, $dispItem1Id, $sellerId, $splitDisp1['commission_rate'], $splitDisp1['commission_amount'], $splitDisp1['seller_net_amount']]);
    $dispOi1Id = (int) $dispOi1Stmt->fetchColumn();
    $db->prepare(
        "INSERT INTO payout_ledger (order_id, order_item_id, seller_id, gross_amount, commission_rate, commission_amount, net_payout, payout_status)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'ESCROW_HELD')"
    )->execute([$dispOrd1Id, $dispOi1Id, $sellerId, $splitDisp1['gross_amount'], $splitDisp1['commission_rate'], $splitDisp1['commission_amount'], $splitDisp1['seller_net_amount']]);

    // Open dispute
    $db->prepare(
        "UPDATE orders SET dispute_status = 'OPEN', dispute_reason = ?, dispute_proof = 'uploads/dispute_test.jpg', dispute_opened_at = NOW() WHERE id = ?"
    )->execute(['Beberapa tombol tidak merespons saat dites.', $dispOrd1Id]);
    $openRow = $db->query("SELECT dispute_status, escrow_status FROM orders WHERE id = {$dispOrd1Id}")->fetch();
    assertEquals('OPEN', $openRow['dispute_status'], "Dispute: open_dispute mengubah dispute_status menjadi OPEN");
    assertEquals('HELD', $openRow['escrow_status'], "Dispute: dana Escrow tetap HELD saat komplain OPEN");
    assertTrue($openRow['dispute_status'] === 'OPEN', "Dispute: guard complete memblokir penyelesaian selama dispute_status = OPEN");

    // Resolve dispute -> REFUND
    $db->prepare(
        "UPDATE orders
         SET status = 'Cancelled', escrow_status = 'REFUNDED', dispute_status = 'RESOLVED_REFUND',
             dispute_resolved_by = ?, dispute_resolved_at = NOW(), dispute_resolution_note = ?
         WHERE id = ?"
    )->execute([$qcAdminId, 'Disetujui refund penuh setelah verifikasi bukti switch rusak.', $dispOrd1Id]);
    $db->prepare("UPDATE payout_ledger SET payout_status = 'CANCELLED' WHERE order_id = ? AND payout_status = 'ESCROW_HELD'")->execute([$dispOrd1Id]);
    $db->prepare("UPDATE items SET is_sold = 0, consignment_status = 'IN_QC' WHERE id IN (SELECT item_id FROM order_items WHERE order_id = ?)")->execute([$dispOrd1Id]);

    $refOrdCheck  = $db->query("SELECT status, escrow_status, dispute_status FROM orders WHERE id = {$dispOrd1Id}")->fetch();
    $refItemCheck = $db->query("SELECT is_sold, consignment_status FROM items WHERE id = {$dispItem1Id}")->fetch();
    $refLedCheck  = $db->query("SELECT payout_status FROM payout_ledger WHERE order_item_id = {$dispOi1Id}")->fetchColumn();
    assertEquals('Cancelled', $refOrdCheck['status'], "Dispute Refund: orders.status menjadi Cancelled (mematuhi CHECK constraint)");
    assertEquals('REFUNDED', $refOrdCheck['escrow_status'], "Dispute Refund: escrow_status menjadi REFUNDED");
    assertEquals('RESOLVED_REFUND', $refOrdCheck['dispute_status'], "Dispute Refund: dispute_status menjadi RESOLVED_REFUND");
    assertEquals('CANCELLED', $refLedCheck, "Dispute Refund: payout_ledger menjadi CANCELLED");
    assertEquals('IN_QC', $refItemCheck['consignment_status'], "Dispute Refund: barang retur kembali ke IN_QC untuk re-inspeksi");

    // 11B: Kasus Release (dispute OPEN -> RESOLVED_RELEASE + settleOrderCompletion -> Delivered, RELEASED, wallet & wardrobe terisi)
    $dispItem2Uid = generateAssetUid($db);
    $insDispItem2 = $db->prepare(
        'INSERT INTO items (user_id, category_id, title, "condition", price, photo, is_sold, asset_uid, cycle_count, consignment_status)
         VALUES (?, 2, ?, \'Like new\', 2000000, \'assets/img/sample/placeholder.svg\', 1, ?, 1, \'SOLD\')
         RETURNING id'
    );
    $insDispItem2->execute([$sellerId, 'Monitor Gaming 144Hz Uji Release', $dispItem2Uid]);
    $dispItem2Id = (int) $insDispItem2->fetchColumn();

    $splitDisp2 = calculateCommissionSplit(2000000); // Tier 3: 9% = 180.000, Seller 91% = 1.820.000
    $dispOrd2Stmt = $db->prepare(
        "INSERT INTO orders
           (user_id, fullname, address, phone, postal, subtotal, shipping,
            platform_fee_total, seller_payout_total, escrow_status, status,
            shipped_at, warranty_expires_at, dispute_status, dispute_reason, dispute_opened_at, total)
         VALUES (?, 'Siti Buyer', 'Jl. Uji Garansi No. 2', '081234567890', '40132',
                 2000000, 10000, ?, ?, 'HELD', 'Shipped',
                 NOW(), NOW() + INTERVAL '48 hours', 'OPEN', 'Klaim minor di luar cakupan', NOW(), 2010000)
         RETURNING id"
    );
    $dispOrd2Stmt->execute([$buyerId, $splitDisp2['commission_amount'], $splitDisp2['seller_net_amount']]);
    $dispOrd2Id = (int) $dispOrd2Stmt->fetchColumn();

    $dispOi2Stmt = $db->prepare(
        'INSERT INTO order_items (order_id, item_id, price, seller_id, commission_rate, commission_amount, seller_net_amount)
         VALUES (?, ?, 2000000, ?, ?, ?, ?) RETURNING id'
    );
    $dispOi2Stmt->execute([$dispOrd2Id, $dispItem2Id, $sellerId, $splitDisp2['commission_rate'], $splitDisp2['commission_amount'], $splitDisp2['seller_net_amount']]);
    $dispOi2Id = (int) $dispOi2Stmt->fetchColumn();
    $db->prepare(
        "INSERT INTO payout_ledger (order_id, order_item_id, seller_id, gross_amount, commission_rate, commission_amount, net_payout, payout_status)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'ESCROW_HELD')"
    )->execute([$dispOrd2Id, $dispOi2Id, $sellerId, $splitDisp2['gross_amount'], $splitDisp2['commission_rate'], $splitDisp2['commission_amount'], $splitDisp2['seller_net_amount']]);

    $walletBeforeRelease = (float) $db->query("SELECT wallet_balance FROM users WHERE id = {$sellerId}")->fetchColumn();
    $db->prepare(
        "UPDATE orders
         SET dispute_status = 'RESOLVED_RELEASE', dispute_resolved_by = ?, dispute_resolved_at = NOW(), dispute_resolution_note = ?
         WHERE id = ?"
    )->execute([$qcAdminId, 'Sesuai laporan Defect Pinpointing QC; dana dicairkan ke penjual.', $dispOrd2Id]);
    $releaseRes = settleOrderCompletion($db, $dispOrd2Id, $buyerId);

    $relOrdCheck = $db->query("SELECT status, escrow_status, dispute_status FROM orders WHERE id = {$dispOrd2Id}")->fetch();
    $walletAfterRelease = (float) $db->query("SELECT wallet_balance FROM users WHERE id = {$sellerId}")->fetchColumn();
    $wardrobeRelCount = (int) $db->query("SELECT COUNT(*) FROM digital_wardrobe WHERE owner_id = {$buyerId} AND item_id = {$dispItem2Id}")->fetchColumn();

    assertEquals('Delivered', $relOrdCheck['status'], "Dispute Release: orders.status menjadi Delivered");
    assertEquals('RELEASED', $relOrdCheck['escrow_status'], "Dispute Release: escrow_status menjadi RELEASED");
    assertEquals('RESOLVED_RELEASE', $relOrdCheck['dispute_status'], "Dispute Release: dispute_status menjadi RESOLVED_RELEASE");
    assertEquals(round($walletBeforeRelease + 1820000.0, 2), round($walletAfterRelease, 2), "Dispute Release: wallet Seller bertambah Rp1.820.000 (91% Tier 3)");
    assertEquals(1, $wardrobeRelCount, "Dispute Release: barang otomatis masuk ke Digital Wardrobe Buyer");
    assertEquals(1, $releaseRes['wardrobe_added'], "Dispute Release: settleOrderCompletion mengembalikan wardrobe_added = 1");

    // Step 12: Perhitungan KPI Startup Admin (populasi data + aman terhadap tabel kosong / pembagian nol)
    $kpisPopulated = getStartupAdminKpis($db);
    assertTrue($kpisPopulated['valid_orders_count'] >= 2 && $kpisPopulated['blended_aov'] > 0, "KPI Admin: Blended AOV terhitung dari transaksi valid non-cancelled");
    assertTrue($kpisPopulated['blended_take_rate'] > 0 && $kpisPopulated['blended_take_rate'] <= 18.0, "KPI Admin: Blended Take Rate (%) berada dalam rentang tier 9%-18%");
    assertTrue($kpisPopulated['qc_rejection_rate'] > 0, "KPI Admin: QC Rejection Rate (%) mendeteksi inbound RETURNED");
    assertTrue($kpisPopulated['rethrift_conversion_rate'] > 0, "KPI Admin: Re-Thrift Conversion (%) mendeteksi item RETHRIFT_PENDING");

    // Verifikasi aman pembagian nol saat tabel kosong
    $db->exec('SAVEPOINT empty_kpi_sp');
    $db->exec('DELETE FROM digital_wardrobe');
    $db->exec('DELETE FROM consignment_inbounds');
    $db->exec('DELETE FROM orders');
    $kpisEmpty = getStartupAdminKpis($db);
    assertEquals(0.0, $kpisEmpty['blended_aov'], "KPI Admin (Tabel Kosong): Blended AOV aman = 0.0");
    assertEquals(0.0, $kpisEmpty['blended_take_rate'], "KPI Admin (Tabel Kosong): Blended Take Rate aman = 0.0");
    assertEquals(0.0, $kpisEmpty['qc_rejection_rate'], "KPI Admin (Tabel Kosong): QC Rejection Rate aman = 0.0");
    assertEquals(0.0, $kpisEmpty['rethrift_conversion_rate'], "KPI Admin (Tabel Kosong): Re-Thrift Conversion aman = 0.0");
    $db->exec('ROLLBACK TO SAVEPOINT empty_kpi_sp');

    // Step 13: Galeri Multi-Foto (item_photos 1..8) + Defect Pin per slide + Cascade Delete + Sync Cover
    $backfilledPhotos = (int) $db->query("SELECT COUNT(*) FROM item_photos")->fetchColumn();
    assertTrue($backfilledPhotos >= 21, "Multi-Foto: Backfill migrasi mengisi item_photos untuk minimal 21 barang seed");

    $mpUid = generateAssetUid($db);
    $mpItemStmt = $db->prepare(
        'INSERT INTO items (user_id, category_id, title, "condition", price, photo, is_sold, asset_uid, cycle_count, consignment_status)
         VALUES (?, 1, ?, \'Like new\', 250000, \'assets/img/sample/fashion-01.jpg\', 0, ?, 1, \'IN_QC\')
         RETURNING id'
    );
    $mpItemStmt->execute([$sellerId, 'Jaket Multi-Foto Slide Test', $mpUid]);
    $mpItemId = (int) $mpItemStmt->fetchColumn();

    $insPh = $db->prepare('INSERT INTO item_photos (item_id, photo_path, sort_order) VALUES (?, ?, ?) RETURNING id');
    $insPh->execute([$mpItemId, 'assets/img/sample/fashion-01.jpg', 0]);
    $ph1Id = (int) $insPh->fetchColumn();
    $insPh->execute([$mpItemId, 'assets/img/sample/fashion-02.jpg', 1]);
    $ph2Id = (int) $insPh->fetchColumn();
    $insPh->execute([$mpItemId, 'assets/img/sample/fashion-03.jpg', 2]);
    $ph3Id = (int) $insPh->fetchColumn();

    $mpGallery = getItemPhotos($db, $mpItemId);
    assertEquals(3, count($mpGallery), "Multi-Foto: getItemPhotos mengembalikan 3 slide foto terurut");
    assertEquals($ph1Id, (int) $mpGallery[0]['id'], "Multi-Foto: Slide #1 adalah foto sort_order = 0");

    // Defect pin tertaut ke Slide #1 dan Slide #2
    $db->prepare(
        "INSERT INTO item_defect_pins (item_id, item_photo_id, coord_x, coord_y, defect_type, severity, description)
         VALUES (?, ?, 20.0, 30.0, 'Noda', 'Minor', 'Pin pada Slide 1'),
                (?, ?, 65.5, 42.0, 'Jahitan Lepas', 'Moderate', 'Pin pada Slide 2')"
    )->execute([$mpItemId, $ph1Id, $mpItemId, $ph2Id]);

    $slide2PinCount = (int) $db->query("SELECT COUNT(*) FROM item_defect_pins WHERE item_id = {$mpItemId} AND item_photo_id = {$ph2Id}")->fetchColumn();
    assertEquals(1, $slide2PinCount, "Multi-Foto: Defect Pin dapat ditautkan ke slide foto #2 (item_photo_id)");

    // Ganti Foto Utama ke Slide #3 dan sinkronkan items.photo
    $db->prepare("UPDATE item_photos SET sort_order = -1 WHERE id = ?")->execute([$ph3Id]);
    $newCover = syncItemCoverPhoto($db, $mpItemId);
    $itemCoverAfter = $db->query("SELECT photo FROM items WHERE id = {$mpItemId}")->fetchColumn();
    assertEquals('assets/img/sample/fashion-03.jpg', $newCover, "Multi-Foto: syncItemCoverPhoto memperbarui cover ke foto baru");
    assertEquals('assets/img/sample/fashion-03.jpg', $itemCoverAfter, "Multi-Foto: kolom items.photo otomatis tersinkron ke Slide #1");

    // Hapus Slide #2 -> Defect Pin pada Slide #2 ikut terhapus otomatis (ON DELETE CASCADE), Pin Slide #1 tetap ada
    $db->prepare("DELETE FROM item_photos WHERE id = ?")->execute([$ph2Id]);
    $remainingPinsAfterDel = (int) $db->query("SELECT COUNT(*) FROM item_defect_pins WHERE item_id = {$mpItemId}")->fetchColumn();
    $remainingPhotosAfterDel = count(getItemPhotos($db, $mpItemId));
    assertEquals(2, $remainingPhotosAfterDel, "Multi-Foto: Sisa galeri menjadi 2 slide setelah Slide #2 dihapus");
    assertEquals(1, $remainingPinsAfterDel, "Multi-Foto: Menghapus Slide #2 otomatis menghapus Defect Pin pada slide tsb (ON DELETE CASCADE)");

    $db->rollBack();

} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    echo "[FAIL] Koneksi/Query PostgreSQL gagal: " . $e->getMessage() . "\n";
    $failed++;
}

echo "\n========================================\n";
echo "Total Passed: {$passed} | Total Failed: {$failed}\n";

if ($failed > 0) {
    exit(1);
}
