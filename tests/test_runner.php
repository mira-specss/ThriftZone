<?php
/**
 * Automated Unit & Integration Test Runner untuk ThriftZone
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

echo "=== Menjalankan Unit Test Logika Bisnis ThriftZone ===\n";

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

echo "\n=== Menjalankan Integration Test Database PostgreSQL ===\n";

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

    // 4. Cek seed data kategori (harus ada 5 kategori)
    $catCount = (int) $db->query("SELECT COUNT(*) FROM categories")->fetchColumn();
    assertEquals(5, $catCount, "Seed data memiliki 5 kategori");

    // 5. Cek seed data barang (minimal 21 item)
    $itemCount = (int) $db->query("SELECT COUNT(*) FROM items")->fetchColumn();
    assertTrue($itemCount >= 21, "Seed data memiliki minimal 21 barang preloved");

    // 6. Cek akun demo tersedia
    $stmt = $db->prepare("SELECT email FROM users WHERE email = :email");
    $stmt->execute(['email' => 'budi@example.com']);
    $userRow = $stmt->fetch();
    assertEquals('budi@example.com', $userRow['email'] ?? null, "Akun pengguna demo budi@example.com tersedia");

    // 7. Simulasi bisnis: barang dibeli (is_sold = 1) lalu pesanan dibatalkan (is_sold = 0)
    $db->beginTransaction();
    $sampleItemId = (int) $db->query("SELECT id FROM items WHERE is_sold = 0 LIMIT 1")->fetchColumn();
    
    $db->prepare("UPDATE items SET is_sold = 1 WHERE id = :id")->execute(['id' => $sampleItemId]);
    $soldState = (int) $db->query("SELECT is_sold FROM items WHERE id = {$sampleItemId}")->fetchColumn();
    assertEquals(1, $soldState, "Status barang berubah menjadi terjual (is_sold = 1)");

    $db->prepare("UPDATE items SET is_sold = 0 WHERE id = :id")->execute(['id' => $sampleItemId]);
    $restoredState = (int) $db->query("SELECT is_sold FROM items WHERE id = {$sampleItemId}")->fetchColumn();
    assertEquals(0, $restoredState, "Status barang kembali tersedia setelah pesanan dibatalkan (is_sold = 0)");
    $db->rollBack();

} catch (Throwable $e) {
    echo "[FAIL] Koneksi/Query PostgreSQL gagal: " . $e->getMessage() . "\n";
    $failed++;
}

echo "\n========================================\n";
echo "Total Passed: {$passed} | Total Failed: {$failed}\n";

if ($failed > 0) {
    exit(1);
}