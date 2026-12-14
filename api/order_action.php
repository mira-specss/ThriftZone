<?php
/**
 * api/order_action.php – Order lifecycle, Escrow release, QRIS verification,
 *                        2x24h Functional Warranty & Dispute Resolution endpoint (V2).
 *
 * Supported POST actions (JSON or multipart/form-data):
 *   1) complete (Buyer owner, JSON):
 *      - Blocked when dispute_status = 'OPEN'.
 *      - Runs settleOrderCompletion(): Delivered + Escrow RELEASED + payout_ledger SETTLED
 *        + Seller wallet credit + Eco-Impact logs + Digital Wardrobe OWNED.
 *   2) verify_payment (admin_qc, JSON):
 *      - Approves (Pending Payment -> Paid) or rejects static QRIS proof.
 *   3) advance_status (admin_qc, JSON):
 *      - Paid -> Packed -> Shipped.
 *      - When transitioning to Shipped, automatically sets shipped_at = NOW()
 *        and warranty_expires_at = NOW() + INTERVAL '48 hours'.
 *   4) open_dispute (Buyer owner, multipart/form-data or JSON):
 *      - Allowed only when status = 'Shipped' and dispute_status = 'NONE'.
 *      - Requires dispute_reason, supports optional dispute_proof upload (prefix dispute_).
 *      - Sets dispute_status = 'OPEN'; escrow remains HELD.
 *   5) resolve_dispute (admin_qc, JSON):
 *      - decision = 'refund': status = 'Cancelled', escrow_status = 'REFUNDED',
 *        dispute_status = 'RESOLVED_REFUND', payout_ledger = 'CANCELLED',
 *        items return to consignment_status = 'IN_QC' (is_sold = 0) for re-inspection.
 *      - decision = 'release': dispute_status = 'RESOLVED_RELEASE' + settleOrderCompletion().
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

$contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
if (str_contains($contentType, 'multipart/form-data') || !empty($_POST)) {
    $body = $_POST;
} else {
    $decoded = json_decode(file_get_contents('php://input'), true);
    $body    = is_array($decoded) ? $decoded : [];
}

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
            'SELECT id, user_id, status, escrow_status, dispute_status, completed_at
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

        if (($order['dispute_status'] ?? 'NONE') === 'OPEN') {
            $db->rollBack();
            http_response_code(409);
            echo json_encode([
                'success' => false,
                'message' => 'Pesanan tidak dapat diselesaikan karena komplain/retur sedang aktif ditinjau oleh Admin QC. Mohon tunggu keputusan resolusi.',
            ]);
            exit;
        }

        if (!in_array($order['status'], ['Paid', 'Packed', 'Shipped'], true)) {
            $db->rollBack();
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Pesanan harus berstatus sudah dibayar/dikirim sebelum diselesaikan.']);
            exit;
        }

        $settlement = settleOrderCompletion($db, $orderId, $userId);
        $db->commit();

        echo json_encode([
            'success'             => true,
            'message'             => 'Pesanan selesai! Dana escrow dilepas ke Seller, Eco-Impact dikreditkan, dan barang masuk ke Digital Wardrobe kamu.',
            'order_status'        => 'Delivered',
            'escrow_status'       => 'RELEASED',
            'payouts_settled'     => $settlement['payouts_settled'],
            'seller_payout_total' => $settlement['seller_payout_total'],
            'wardrobe_added'      => $settlement['wardrobe_added'],
            'eco_earned'          => $settlement['eco_earned'],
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

        $warrantyExpiresAt = null;
        if ($nextStatus === 'Shipped') {
            $upd = $db->prepare(
                "UPDATE orders
                 SET status              = 'Shipped',
                     shipped_at          = NOW(),
                     warranty_expires_at = NOW() + INTERVAL '48 hours'
                 WHERE id = ?
                 RETURNING shipped_at, warranty_expires_at"
            );
            $upd->execute([$orderId]);
            $shipRow           = $upd->fetch();
            $warrantyExpiresAt = $shipRow['warranty_expires_at'] ?? null;
        } else {
            $db->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$nextStatus, $orderId]);
        }

        $db->commit();

        $orderPad = str_pad((string) $orderId, 6, '0', STR_PAD_LEFT);
        $msg = $nextStatus === 'Packed'
            ? "Pesanan #{$orderPad} selesai dikemas dengan Reused Box + Stiker Segel QR ThriftZone."
            : "Pesanan #{$orderPad} berhasil dikirim ke pembeli (Shipped). Garansi Uji Fungsi 2×24 jam telah aktif.";

        echo json_encode([
            'success'             => true,
            'message'             => $msg,
            'order_status'        => $nextStatus,
            'warranty_expires_at' => $warrantyExpiresAt,
        ]);
        exit;
    }

    // ── ACTION 4: BUYER OPENS DISPUTE / RETURN CLAIM (2x24h WARRANTY) ──
    if ($action === 'open_dispute') {
        $reason = trim((string) ($body['dispute_reason'] ?? ''));
        if (mb_strlen($reason) < 10) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Jelaskan kendala/alasan komplain minimal 10 karakter agar tim QC dapat menindaklanjuti.']);
            exit;
        }
        if (mb_strlen($reason) > 1000) {
            $reason = mb_substr($reason, 0, 1000);
        }

        // Handle optional proof image upload before opening transaction
        $proofPath = null;
        if (isset($_FILES['dispute_proof']) && (int) ($_FILES['dispute_proof']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = handleProductPhotoUpload($_FILES['dispute_proof'], __DIR__ . '/../uploads', 'dispute');
            if (!$up['success']) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => $up['message']]);
                exit;
            }
            $proofPath = $up['path'];
        }

        $db->beginTransaction();

        $ordStmt = $db->prepare(
            'SELECT id, user_id, status, escrow_status, dispute_status
             FROM orders
             WHERE id = ? AND user_id = ?
             FOR UPDATE'
        );
        $ordStmt->execute([$orderId, $userId]);
        $order = $ordStmt->fetch();

        if (!$order) {
            $db->rollBack();
            if ($proofPath && is_file(__DIR__ . '/../' . $proofPath)) {
                @unlink(__DIR__ . '/../' . $proofPath);
            }
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Pesanan tidak ditemukan.']);
            exit;
        }

        if ($order['status'] !== 'Shipped') {
            $db->rollBack();
            if ($proofPath && is_file(__DIR__ . '/../' . $proofPath)) {
                @unlink(__DIR__ . '/../' . $proofPath);
            }
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Komplain / retur hanya dapat diajukan saat pesanan berstatus Shipped (dalam masa Garansi Uji Fungsi 2×24 jam).']);
            exit;
        }

        if (($order['dispute_status'] ?? 'NONE') !== 'NONE') {
            $db->rollBack();
            if ($proofPath && is_file(__DIR__ . '/../' . $proofPath)) {
                @unlink(__DIR__ . '/../' . $proofPath);
            }
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Pesanan ini sudah memiliki pengajuan komplain sebelumnya.']);
            exit;
        }

        $db->prepare(
            "UPDATE orders
             SET dispute_status    = 'OPEN',
                 dispute_reason    = ?,
                 dispute_proof     = ?,
                 dispute_opened_at = NOW()
             WHERE id = ?"
        )->execute([$reason, $proofPath, $orderId]);

        $db->commit();

        $orderPad = str_pad((string) $orderId, 6, '0', STR_PAD_LEFT);
        echo json_encode([
            'success'        => true,
            'message'        => "Komplain / retur untuk Pesanan #{$orderPad} berhasil diajukan. Dana Escrow tetap ditahan (HELD) hingga Admin QC menyelesaikan peninjauan.",
            'dispute_status' => 'OPEN',
            'escrow_status'  => 'HELD',
            'dispute_proof'  => $proofPath,
        ]);
        exit;
    }

    // ── ACTION 5: ADMIN QC RESOLVES DISPUTE (REFUND OR RELEASE) ────────
    if ($action === 'resolve_dispute') {
        $admin          = requireAdminQc($db, true);
        $decision       = trim((string) ($body['decision'] ?? ''));
        $resolutionNote = trim((string) ($body['resolution_note'] ?? ''));

        if (!in_array($decision, ['refund', 'release'], true)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Keputusan resolusi harus refund atau release.']);
            exit;
        }
        if (mb_strlen($resolutionNote) < 5) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Catatan resolusi komplain wajib diisi (minimal 5 karakter).']);
            exit;
        }

        $db->beginTransaction();

        $ordStmt = $db->prepare(
            'SELECT id, user_id, status, escrow_status, dispute_status
             FROM orders
             WHERE id = ?
             FOR UPDATE'
        );
        $ordStmt->execute([$orderId]);
        $order = $ordStmt->fetch();

        if (!$order) {
            $db->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Pesanan tidak ditemukan.']);
            exit;
        }

        if (($order['dispute_status'] ?? 'NONE') !== 'OPEN') {
            $db->rollBack();
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Pesanan ini tidak memiliki komplain aktif (OPEN) untuk diproses.']);
            exit;
        }

        $orderPad = str_pad((string) $orderId, 6, '0', STR_PAD_LEFT);

        if ($decision === 'refund') {
            // Approve refund: Cancelled + Escrow REFUNDED + RESOLVED_REFUND + payout CANCELLED + items back to IN_QC
            $db->prepare(
                "UPDATE orders
                 SET status                  = 'Cancelled',
                     escrow_status           = 'REFUNDED',
                     dispute_status          = 'RESOLVED_REFUND',
                     dispute_resolved_by     = ?,
                     dispute_resolved_at     = NOW(),
                     dispute_resolution_note = ?
                 WHERE id = ?"
            )->execute([(int) $admin['id'], $resolutionNote, $orderId]);

            $db->prepare(
                "UPDATE payout_ledger
                 SET payout_status = 'CANCELLED'
                 WHERE order_id = ? AND payout_status = 'ESCROW_HELD'"
            )->execute([$orderId]);

            $db->prepare(
                "UPDATE items
                 SET is_sold            = 0,
                     consignment_status = 'IN_QC'
                 WHERE id IN (SELECT item_id FROM order_items WHERE order_id = ?)"
            )->execute([$orderId]);

            $db->prepare(
                "UPDATE consignment_inbounds
                 SET inbound_status = 'RECEIVED_AT_HUB'
                 WHERE item_id IN (SELECT item_id FROM order_items WHERE order_id = ?)"
            )->execute([$orderId]);

            $db->commit();

            echo json_encode([
                'success'        => true,
                'message'        => "Komplain Pesanan #{$orderPad} disetujui (Refund). Dana Escrow dikembalikan ke Pembeli dan barang dikembalikan ke antrean IN_QC untuk pemeriksaan ulang.",
                'order_status'   => 'Cancelled',
                'escrow_status'  => 'REFUNDED',
                'dispute_status' => 'RESOLVED_REFUND',
            ]);
            exit;
        }

        // Reject dispute & release escrow to Seller using shared settlement helper
        $db->prepare(
            "UPDATE orders
             SET dispute_status          = 'RESOLVED_RELEASE',
                 dispute_resolved_by     = ?,
                 dispute_resolved_at     = NOW(),
                 dispute_resolution_note = ?
             WHERE id = ?"
        )->execute([(int) $admin['id'], $resolutionNote, $orderId]);

        $settlement = settleOrderCompletion($db, $orderId, (int) $order['user_id']);
        $db->commit();

        echo json_encode([
            'success'             => true,
            'message'             => "Komplain Pesanan #{$orderPad} ditutup dan dana Escrow berhasil dicairkan ke Wallet Seller (Delivered).",
            'order_status'        => 'Delivered',
            'escrow_status'       => 'RELEASED',
            'dispute_status'      => 'RESOLVED_RELEASE',
            'payouts_settled'     => $settlement['payouts_settled'],
            'seller_payout_total' => $settlement['seller_payout_total'],
            'wardrobe_added'      => $settlement['wardrobe_added'],
            'eco_earned'          => $settlement['eco_earned'],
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
