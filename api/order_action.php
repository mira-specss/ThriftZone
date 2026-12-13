<?php
/**
 * api/order_action.php – Order lifecycle completion & Escrow release endpoint (V2).
 *
 * POST JSON:
 *   { "action": "complete", "order_id": 123 }
 *     - Buyer confirms "Pesanan Selesai" on Paid / Packed / Shipped order
 *     - Sets orders.status = 'Delivered', escrow_status = 'RELEASED', completed_at = NOW()
 *     - Settles payout_ledger ('ESCROW_HELD' -> 'SETTLED') & credits Seller users.wallet_balance
 *     - Credits Eco-Impact (CO2 kg, water liters, eco_points, eco_level) to eco_impact_logs & users (Buyer & Seller)
 *     - Adds purchased items to Buyer's digital_wardrobe ('OWNED')
 *
 *   { "action": "advance_status", "order_id": 123, "next_status": "Packed" | "Shipped" }
 *     - Optional Admin QC action to advance order fulfillment status.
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

$body    = json_decode(file_get_contents('php://input'), true);
$action  = trim((string) ($body['action'] ?? ''));
$orderId = (int) ($body['order_id'] ?? 0);
$userId  = (int) $_SESSION['user_id'];

if ($orderId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'ID pesanan tidak valid.']);
    exit;
}

try {
    $db = getDB();

    // ── ACTION 1: BUYER CONFIRMS "PESANAN SELESAI" ──────────
    if ($action === 'complete') {
        $db->beginTransaction();

        // Lock order row owned by buyer
        $ordStmt = $db->prepare(
            'SELECT id, user_id, status, escrow_status, completed_at
             FROM orders
             WHERE id = ? AND user_id = ?
             FOR UPDATE'
        );
        $ordStmt->execute([$orderId, $userId]);
        $order = $ordStmt->fetch();

        if (!$order) {
            $db->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Pesanan tidak ditemukan.']);
            exit;
        }

        if ($order['status'] === 'Delivered' && $order['escrow_status'] === 'RELEASED') {
            $db->rollBack();
            echo json_encode(['success' => false, 'message' => 'Pesanan ini sudah diselesaikan sebelumnya.']);
            exit;
        }

        if (!in_array($order['status'], ['Paid', 'Packed', 'Shipped'], true)) {
            $db->rollBack();
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Pesanan harus berstatus sudah dibayar/dikirim sebelum diselesaikan.']);
            exit;
        }

        // 1) Mark order as Delivered + Escrow RELEASED + completed_at = NOW()
        $db->prepare(
            "UPDATE orders
             SET status = 'Delivered',
                 escrow_status = 'RELEASED',
                 completed_at = NOW()
             WHERE id = ?"
        )->execute([$orderId]);

        // 2) Settle payout_ledger & credit Seller wallet_balance atomically
        $settleStmt = $db->prepare(
            "UPDATE payout_ledger
             SET payout_status = 'SETTLED',
                 settled_at = NOW()
             WHERE order_id = ? AND payout_status = 'ESCROW_HELD'
             RETURNING seller_id, net_payout, commission_amount"
        );
        $settleStmt->execute([$orderId]);
        $settledRows = $settleStmt->fetchAll();

        $creditWallet = $db->prepare(
            'UPDATE users SET wallet_balance = wallet_balance + ? WHERE id = ?'
        );
        $totalSellerCredited = 0.0;

        foreach ($settledRows as $sr) {
            $net = (float) $sr['net_payout'];
            if ($net > 0) {
                $creditWallet->execute([$net, (int) $sr['seller_id']]);
                $totalSellerCredited += $net;
            }
        }

        // 3) Fetch order items to credit Eco-Impact (Buyer & Seller) and populate Digital Wardrobe
        $itemsStmt = $db->prepare(
            'SELECT oi.id AS order_item_id, oi.item_id, oi.price,
                    COALESCE(oi.seller_id, i.user_id) AS seller_id,
                    i.category_id, i.subtype, i.title, i.asset_uid
             FROM order_items oi
             JOIN items i ON i.id = oi.item_id
             WHERE oi.order_id = ?'
        );
        $itemsStmt->execute([$orderId]);
        $orderItems = $itemsStmt->fetchAll();

        // Fallback for pre-V2 orders that had no payout_ledger created at checkout
        if (empty($settledRows) && !empty($orderItems)) {
            $insFallbackLedger = $db->prepare(
                "INSERT INTO payout_ledger
                   (order_id, order_item_id, seller_id, gross_amount,
                    commission_rate, commission_amount, net_payout, payout_status, settled_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'SETTLED', NOW())
                 ON CONFLICT (order_item_id) DO NOTHING
                 RETURNING seller_id, net_payout"
            );
            foreach ($orderItems as $oi) {
                $split = calculateCommissionSplit((int) $oi['price'], TZ_COMMISSION_RATE);
                $insFallbackLedger->execute([
                    $orderId,
                    (int) $oi['order_item_id'],
                    (int) $oi['seller_id'],
                    $split['gross_amount'],
                    $split['commission_rate'],
                    $split['commission_amount'],
                    $split['seller_net_amount'],
                ]);
                $fbRow = $insFallbackLedger->fetch();
                if ($fbRow) {
                    $creditWallet->execute([(float) $fbRow['net_payout'], (int) $fbRow['seller_id']]);
                    $totalSellerCredited += (float) $fbRow['net_payout'];
                    $settledRows[] = $fbRow;
                }
            }
        }

        $insEcoLog = $db->prepare(
            'INSERT INTO eco_impact_logs
               (order_id, item_id, user_id, actor_role, co2_saved_kg, water_saved_liters, points_earned)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (order_id, item_id, user_id, actor_role) DO NOTHING
             RETURNING id'
        );

        $updUserEco = $db->prepare(
            'UPDATE users
             SET eco_co2_saved_kg       = eco_co2_saved_kg + ?,
                 eco_water_saved_liters = eco_water_saved_liters + ?,
                 eco_points             = eco_points + ?
             WHERE id = ?
             RETURNING eco_points'
        );

        $updUserLevel = $db->prepare('UPDATE users SET eco_level = ? WHERE id = ?');

        $insWardrobe = $db->prepare(
            "INSERT INTO digital_wardrobe
               (owner_id, item_id, order_id, asset_uid, wardrobe_status)
             VALUES (?, ?, ?, ?, 'OWNED')
             ON CONFLICT (owner_id, item_id) DO NOTHING
             RETURNING id"
        );

        $buyerTotalCo2    = 0.0;
        $buyerTotalWater  = 0.0;
        $buyerTotalPoints = 0;
        $buyerNewLevel    = null;
        $wardrobeAdded    = 0;

        foreach ($orderItems as $oi) {
            $bm = getEcoBenchmark(
                $db,
                (int) $oi['category_id'],
                $oi['subtype'],
                (string) $oi['title']
            );

            // Credit BUYER eco-impact (idempotent)
            $insEcoLog->execute([
                $orderId,
                (int) $oi['item_id'],
                $userId,
                'BUYER',
                $bm['co2_saved_kg'],
                $bm['water_saved_liters'],
                $bm['eco_points_reward'],
            ]);
            if ($insEcoLog->fetchColumn()) {
                $updUserEco->execute([
                    $bm['co2_saved_kg'],
                    $bm['water_saved_liters'],
                    $bm['eco_points_reward'],
                    $userId,
                ]);
                $newBuyerPts   = (int) $updUserEco->fetchColumn();
                $buyerNewLevel = calculateEcoLevel($newBuyerPts);
                $updUserLevel->execute([$buyerNewLevel, $userId]);

                $buyerTotalCo2    += $bm['co2_saved_kg'];
                $buyerTotalWater  += $bm['water_saved_liters'];
                $buyerTotalPoints += $bm['eco_points_reward'];
            }

            // Credit SELLER eco-impact (idempotent)
            $sellerId = (int) $oi['seller_id'];
            if ($sellerId > 0) {
                $insEcoLog->execute([
                    $orderId,
                    (int) $oi['item_id'],
                    $sellerId,
                    'SELLER',
                    $bm['co2_saved_kg'],
                    $bm['water_saved_liters'],
                    $bm['eco_points_reward'],
                ]);
                if ($insEcoLog->fetchColumn()) {
                    $updUserEco->execute([
                        $bm['co2_saved_kg'],
                        $bm['water_saved_liters'],
                        $bm['eco_points_reward'],
                        $sellerId,
                    ]);
                    $newSellerPts   = (int) $updUserEco->fetchColumn();
                    $newSellerLevel = calculateEcoLevel($newSellerPts);
                    $updUserLevel->execute([$newSellerLevel, $sellerId]);
                }
            }

            // Insert into Buyer's Digital Wardrobe
            $insWardrobe->execute([
                $userId,
                (int) $oi['item_id'],
                $orderId,
                $oi['asset_uid'],
            ]);
            if ($insWardrobe->fetchColumn()) {
                $wardrobeAdded++;
            }
        }

        $db->commit();

        echo json_encode([
            'success'               => true,
            'message'               => 'Pesanan selesai! Dana escrow dilepas ke Seller, Eco-Impact dikreditkan, dan barang masuk ke Digital Wardrobe kamu.',
            'order_status'          => 'Delivered',
            'escrow_status'         => 'RELEASED',
            'payouts_settled'       => count($settledRows),
            'seller_payout_total'   => round($totalSellerCredited, 2),
            'wardrobe_added'        => $wardrobeAdded,
            'eco_earned'            => [
                'co2_saved_kg'       => round($buyerTotalCo2, 2),
                'water_saved_liters' => round($buyerTotalWater, 2),
                'points_earned'      => $buyerTotalPoints,
                'new_eco_level'      => $buyerNewLevel,
            ],
        ]);
        exit;
    }

    // ── ACTION 2: ADMIN VERIFIES BUYER QRIS PAYMENT PROOF ───
    if ($action === 'verify_payment') {
        $admin    = requireAdminQc($db, true);
        $decision = trim((string) ($body['decision'] ?? ''));
        $reason   = trim((string) ($body['reason'] ?? ''));

        if (!in_array($decision, ['approve', 'reject'], true)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Keputusan verifikasi harus approve atau reject.']);
            exit;
        }
        if ($decision === 'reject' && mb_strlen($reason) < 5) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Alasan penolakan bukti pembayaran minimal 5 karakter.']);
            exit;
        }

        $db->beginTransaction();
        $stmt = $db->prepare('SELECT id, status, payment_proof, total FROM orders WHERE id = ? FOR UPDATE');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();

        if (!$order) {
            $db->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Pesanan tidak ditemukan.']);
            exit;
        }

        if ($order['status'] !== 'Pending Payment') {
            $db->rollBack();
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Pesanan ini tidak berada dalam status menunggu verifikasi pembayaran.']);
            exit;
        }

        if (empty($order['payment_proof'])) {
            $db->rollBack();
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Pembeli belum mengunggah bukti pembayaran QRIS.']);
            exit;
        }

        $orderPad = str_pad((string) $orderId, 6, '0', STR_PAD_LEFT);

        if ($decision === 'approve') {
            $db->prepare(
                "UPDATE orders
                 SET status                 = 'Paid',
                     payment_verified_by    = ?,
                     payment_verified_at    = NOW(),
                     payment_rejection_note = NULL
                 WHERE id = ?"
            )->execute([(int) $admin['id'], $orderId]);
            $db->commit();

            echo json_encode([
                'success'      => true,
                'message'      => "Pembayaran Pesanan #{$orderPad} terverifikasi (Paid)! Pesanan siap dikemas.",
                'order_status' => 'Paid',
            ]);
            exit;
        }

        // Reject proof: keep status Pending Payment, clear proof, store rejection note
        $db->prepare(
            'UPDATE orders
             SET payment_proof          = NULL,
                 payment_verified_by    = NULL,
                 payment_verified_at    = NULL,
                 payment_rejection_note = ?
             WHERE id = ?'
        )->execute([$reason, $orderId]);
        $db->commit();

        echo json_encode([
            'success'      => true,
            'message'      => "Bukti pembayaran Pesanan #{$orderPad} ditolak. Pembeli diminta mengunggah ulang bukti yang valid.",
            'order_status' => 'Pending Payment',
        ]);
        exit;
    }

    // ── ACTION 3: ADMIN QC ADVANCES FULFILLMENT STATUS ──────
    if ($action === 'advance_status') {
        requireAdminQc($db, true);
        $nextStatus = trim((string) ($body['next_status'] ?? ''));
        if (!in_array($nextStatus, ['Packed', 'Shipped'], true)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Status tujuan harus Packed atau Shipped.']);
            exit;
        }

        $db->beginTransaction();
        $stmt = $db->prepare('SELECT id, status FROM orders WHERE id = ? FOR UPDATE');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();

        if (!$order) {
            $db->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Pesanan tidak ditemukan.']);
            exit;
        }

        if ($order['status'] === 'Paid' && $nextStatus !== 'Packed') {
            $db->rollBack();
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Pesanan berstatus Paid harus dikemas (Packed) terlebih dahulu sebelum dikirim.']);
            exit;
        }
        if ($order['status'] === 'Packed' && $nextStatus !== 'Shipped') {
            $db->rollBack();
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Pesanan sudah dikemas; langkah berikutnya adalah Shipped.']);
            exit;
        }
        if (!in_array($order['status'], ['Paid', 'Packed'], true)) {
            $db->rollBack();
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Status pesanan tidak dapat diperbarui dari ' . $order['status'] . '.']);
            exit;
        }

        $db->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$nextStatus, $orderId]);
        $db->commit();

        $msg = $nextStatus === 'Packed'
            ? "Pesanan #" . str_pad((string) $orderId, 6, '0', STR_PAD_LEFT) . " selesai dikemas dengan Reused Box + Stiker ThriftZone."
            : "Pesanan #" . str_pad((string) $orderId, 6, '0', STR_PAD_LEFT) . " berhasil dikirim ke pembeli (Shipped).";

        echo json_encode([
            'success'      => true,
            'message'      => $msg,
            'order_status' => $nextStatus,
        ]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Aksi tidak dikenal.']);
} catch (PDOException $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan server saat memproses pesanan.']);
}
