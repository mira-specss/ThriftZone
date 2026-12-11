<?php
/**
 * api/cancel_order.php – Cancel a pending order (V2).
 * POST JSON: { "order_id": 123 }
 * Rules:
 *   - user must be logged in and own the order
 *   - only orders with status "Pending Payment" can be cancelled
 *   - marks order Cancelled & escrow_status = 'REFUNDED'
 *   - marks payout_ledger rows as 'CANCELLED'
 *   - restores eco_packaging_materials stock_qty (+1)
 *   - restores items back to available (is_sold = 0, consignment_status = 'LISTED')
 */

session_start();
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Silakan login terlebih dahulu.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Metode tidak diizinkan.']);
    exit;
}

$input   = json_decode(file_get_contents('php://input'), true);
$orderId = (int) ($input['order_id'] ?? 0);
$userId  = (int) $_SESSION['user_id'];

if ($orderId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Pesanan tidak valid.']);
    exit;
}

try {
    $db = getDB();
    $db->beginTransaction();

    // Lock the order row so it cannot be paid and cancelled at the same time
    $stmt = $db->prepare('SELECT id, status, packaging_id FROM orders WHERE id = ? AND user_id = ? FOR UPDATE');
    $stmt->execute([$orderId, $userId]);
    $order = $stmt->fetch();

    if (!$order) {
        $db->rollBack();
        echo json_encode(['success' => false, 'message' => 'Pesanan tidak ditemukan.']);
        exit;
    }

    if ($order['status'] !== 'Pending Payment') {
        $db->rollBack();
        echo json_encode(['success' => false, 'message' => 'Hanya pesanan yang belum dibayar yang bisa dibatalkan.']);
        exit;
    }

    // 1) Mark the order as Cancelled and escrow as REFUNDED
    $db->prepare("UPDATE orders SET status = 'Cancelled', escrow_status = 'REFUNDED' WHERE id = ?")
       ->execute([$orderId]);

    // 2) Mark payout_ledger entries as CANCELLED
    $db->prepare("UPDATE payout_ledger SET payout_status = 'CANCELLED' WHERE order_id = ? AND payout_status = 'ESCROW_HELD'")
       ->execute([$orderId]);

    // 3) Restore eco-packaging stock if reserved
    if (!empty($order['packaging_id'])) {
        $db->prepare('UPDATE eco_packaging_materials SET stock_qty = stock_qty + 1 WHERE id = ?')
           ->execute([(int) $order['packaging_id']]);
    }

    // 4) Make the items available again (LISTED)
    $db->prepare(
        "UPDATE items
         SET is_sold = 0,
             consignment_status = 'LISTED'
         WHERE id IN (SELECT item_id FROM order_items WHERE order_id = ?)"
    )->execute([$orderId]);

    $db->commit();
    echo json_encode(['success' => true, 'message' => 'Pesanan dibatalkan. Stok kemasan & barang telah dikembalikan.']);
} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan server.']);
}
