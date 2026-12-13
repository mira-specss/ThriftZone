<?php
/**
 * api/payment.php – Receives Buyer's QRIS transfer proof (multipart/form-data).
 *
 * Security / Anti-Fake-Click Rule (Zero-API Static QRIS Verification):
 *   - Requires uploaded receipt image (`payment_proof`) + sender name (`sender_name`)
 *   - Does NOT mark order as 'Paid' immediately!
 *   - Keeps orders.status = 'Pending Payment' with payment_proof & payment_submitted_at set,
 *     putting the order into Admin's "Verifikasi Pembayaran" queue on admin_orders.php.
 *   - Only Admin (role = 'admin_qc') can approve -> 'Paid' after matching QRIS bank mutation
 *     against the exact total (including 3-digit unique code) and uploaded receipt.
 *
 * To upgrade to an automated Payment Gateway (e.g. Midtrans / Xendit) at enterprise scale:
 *   Verify the webhook HMAC signature here and update status to 'Paid' automatically.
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

$userId     = (int) $_SESSION['user_id'];
$orderId    = (int) ($_POST['order_id'] ?? 0);
$senderName = trim((string) ($_POST['sender_name'] ?? ''));

if ($orderId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Order tidak valid.']);
    exit;
}

if (mb_strlen($senderName) < 2 || mb_strlen($senderName) > 100) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Nama pengirim / E-Wallet / Bank wajib diisi (minimal 2 karakter).']);
    exit;
}

if (!isset($_FILES['payment_proof']) || (int) $_FILES['payment_proof']['error'] === UPLOAD_ERR_NO_FILE) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Screenshot bukti pembayaran QRIS wajib diunggah sebelum konfirmasi.']);
    exit;
}

try {
    $db = getDB();
    $db->beginTransaction();

    // Lock order row owned by buyer and ensure it is still Pending Payment
    $stmt = $db->prepare(
        "SELECT id, status, total, payment_unique_code
         FROM orders
         WHERE id = ? AND user_id = ?
         FOR UPDATE"
    );
    $stmt->execute([$orderId, $userId]);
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
        echo json_encode(['success' => false, 'message' => 'Pesanan ini sudah terverifikasi atau dibatalkan.']);
        exit;
    }

    $uploadRes = handleProductPhotoUpload($_FILES['payment_proof'], __DIR__ . '/../uploads', 'pay');
    if (!$uploadRes['success']) {
        $db->rollBack();
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => $uploadRes['message']]);
        exit;
    }

    // Store payment proof; keep status = 'Pending Payment' until Admin verifies mutation
    $upd = $db->prepare(
        'UPDATE orders
         SET payment_proof          = ?,
             payment_sender_name    = ?,
             payment_submitted_at   = NOW(),
             payment_rejection_note = NULL
         WHERE id = ?'
    );
    $upd->execute([$uploadRes['path'], $senderName, $orderId]);

    $db->commit();

    echo json_encode([
        'success'             => true,
        'message'             => 'Bukti pembayaran berhasil diunggah! Admin ThriftZone akan memverifikasi mutasi QRIS Anda segera.',
        'order_status'        => 'Pending Payment',
        'verification_status' => 'WAITING_VERIFICATION',
        'payment_proof'       => $uploadRes['path'],
    ]);
} catch (PDOException $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan server saat menyimpan bukti pembayaran.']);
}
