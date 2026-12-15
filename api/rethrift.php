<?php
/**
 * api/rethrift.php – 1-Click "Re-Thrift" endpoint (V2).
 *
 * POST JSON:
 *   {
 *     "wardrobe_id": 12,
 *     "resale_price": 95000,          // optional; defaults to 85% of previous price
 *     "courier_name": "JNE",          // optional; defaults to "Drop-off Hub ThriftZone"
 *     "tracking_number": "JNE123456"  // optional; auto-generates RTZ-... drop-off code
 *   }
 *
 * Clones the owned item into a new PENDING_INBOUND item with:
 *   - parent_item_id = old item id
 *   - cycle_count    = old cycle_count + 1
 *   - asset_uid      = lineage UID (e.g. TZ-2026-000001-C2)
 * Creates a new consignment_inbounds ticket (is_rethrift = TRUE)
 * Updates digital_wardrobe to RETHRIFT_PENDING + rethrift_item_id.
 */

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/v2_helpers.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Silakan masuk terlebih dahulu.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Metode tidak diizinkan.']);
    exit;
}

$body       = json_decode(file_get_contents('php://input'), true);
$wardrobeId = (int) ($body['wardrobe_id'] ?? 0);
$userId     = (int) $_SESSION['user_id'];

if ($wardrobeId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Item Digital Wardrobe tidak valid.']);
    exit;
}

try {
    $db = getDB();
    $db->beginTransaction();

    // 1. Lock digital_wardrobe row owned by user
    $wStmt = $db->prepare(
        'SELECT id, owner_id, item_id, order_id, asset_uid, wardrobe_status
         FROM digital_wardrobe
         WHERE id = ? AND owner_id = ?
         FOR UPDATE'
    );
    $wStmt->execute([$wardrobeId, $userId]);
    $wardrobe = $wStmt->fetch();

    if (!$wardrobe) {
        $db->rollBack();
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Barang tidak ditemukan di Digital Wardrobe kamu.']);
        exit;
    }

    if ($wardrobe['wardrobe_status'] !== 'OWNED') {
        $db->rollBack();
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'Barang ini sudah diajukan untuk Re-Thrift sebelumnya.']);
        exit;
    }

    // 2. Fetch original item metadata
    $itemStmt = $db->prepare(
        'SELECT id, category_id, title, description, subtype, target, "condition",
                size, price, photo, asset_uid, cycle_count
         FROM items
         WHERE id = ?'
    );
    $itemStmt->execute([(int) $wardrobe['item_id']]);
    $sourceItem = $itemStmt->fetch();

    if (!$sourceItem) {
        $db->rollBack();
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Data barang sumber tidak ditemukan.']);
        exit;
    }

    // 3. Determine resale price, courier & tracking code
    $rawPrice = isset($body['resale_price']) ? (int) preg_replace('/\D/', '', (string) $body['resale_price']) : 0;
    $resalePrice = $rawPrice > 0
        ? $rawPrice
        : max(1000, (int) round((int) $sourceItem['price'] * 0.85));

    $courierName = trim((string) ($body['courier_name'] ?? ''));
    if ($courierName === '') {
        $courierName = 'Drop-off Hub ThriftZone';
    }
    $courierName = mb_substr($courierName, 0, 60);

    $trackingNumber = strtoupper(trim((string) ($body['tracking_number'] ?? '')));
    if ($trackingNumber === '') {
        $trackingNumber = 'RTZ-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }
    $trackingNumber = mb_substr($trackingNumber, 0, 100);

    // 4. Compute next circular lifecycle values
    $newCycleCount = (int) $sourceItem['cycle_count'] + 1;
    $newAssetUid   = generateAssetUid($db, $sourceItem['asset_uid'], $newCycleCount);

    $clonedDesc = trim((string) ($sourceItem['description'] ?? ''));
    $lineageTag = "[Re-Thrift Cycle #{$newCycleCount} · Passport Asal: {$sourceItem['asset_uid']}]";
    if (!str_contains($clonedDesc, $lineageTag)) {
        $clonedDesc = $clonedDesc !== '' ? ($clonedDesc . "\n\n" . $lineageTag) : $lineageTag;
    }

    // 5. Insert cloned item into items (PENDING_INBOUND)
    $insItem = $db->prepare(
        'INSERT INTO items
           (user_id, category_id, title, description, subtype, target, "condition",
            size, price, photo, is_sold, asset_uid, parent_item_id, cycle_count, consignment_status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, \'PENDING_INBOUND\')
         RETURNING id'
    );
    $insItem->execute([
        $userId,
        (int) $sourceItem['category_id'],
        $sourceItem['title'],
        $clonedDesc,
        $sourceItem['subtype'],
        $sourceItem['target'],
        $sourceItem['condition'],
        $sourceItem['size'],
        $resalePrice,
        $sourceItem['photo'],
        $newAssetUid,
        (int) $sourceItem['id'],
        $newCycleCount,
    ]);
    $newItemId = (int) $insItem->fetchColumn();

    // 5B. Clone all gallery photos from source item into item_photos for the new cycle
    $sourcePhotos = getItemPhotos($db, (int) $sourceItem['id'], (string) $sourceItem['photo']);
    if (!empty($sourcePhotos)) {
        $insPhoto = $db->prepare(
            'INSERT INTO item_photos (item_id, photo_path, sort_order) VALUES (?, ?, ?)'
        );
        foreach (array_slice($sourcePhotos, 0, TZ_MAX_ITEM_PHOTOS) as $idx => $sp) {
            $insPhoto->execute([$newItemId, (string) $sp['photo_path'], $idx]);
        }
    }

    // 6. Create instant Re-Thrift consignment inbound ticket
    $insInbound = $db->prepare(
        "INSERT INTO consignment_inbounds
           (item_id, seller_id, courier_name, tracking_number, inbound_status, is_rethrift, warehouse_notes)
         VALUES (?, ?, ?, ?, 'IN_TRANSIT', TRUE, ?)
         RETURNING id"
    );
    $insInbound->execute([
        $newItemId,
        $userId,
        $courierName,
        $trackingNumber,
        "1-Click Re-Thrift dari {$sourceItem['asset_uid']} (Cycle #{$newCycleCount})",
    ]);
    $inboundId = (int) $insInbound->fetchColumn();

    // 7. Update digital_wardrobe status -> RETHRIFT_PENDING
    $db->prepare(
        "UPDATE digital_wardrobe
         SET wardrobe_status = 'RETHRIFT_PENDING',
             rethrift_item_id = ?
         WHERE id = ?"
    )->execute([$newItemId, $wardrobeId]);

    $db->commit();

    echo json_encode([
        'success'         => true,
        'message'         => "1-Click Re-Thrift berhasil! Asset Passport baru {$newAssetUid} (Cycle #{$newCycleCount}) siap dikirim ke QC Hub dengan kode {$trackingNumber}.",
        'new_item_id'     => $newItemId,
        'new_asset_uid'   => $newAssetUid,
        'parent_item_id'  => (int) $sourceItem['id'],
        'cycle_count'     => $newCycleCount,
        'inbound_id'      => $inboundId,
        'tracking_number' => $trackingNumber,
        'resale_price'    => $resalePrice,
    ]);
} catch (PDOException $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal memproses 1-Click Re-Thrift. Silakan coba lagi.']);
}
