<?php
/**
 * api/withdraw.php – Seller Wallet Withdrawal (Disbursement) endpoint.
 *
 * Actions:
 *   1) Seller requests withdrawal (POST JSON or form):
 *      { action: 'request', amount, bank_name, account_number, account_holder }
 *      -> Deducts users.wallet_balance atomically & inserts seller_withdrawals (PENDING)
 *
 *   2) Admin approves withdrawal (role = 'admin_qc', POST multipart/form-data or JSON):
 *      { action: 'approve', withdrawal_id, transfer_reference, admin_notes?, transfer_proof?(file) }
 *      -> Marks seller_withdrawals PAID with bank transfer reference & optional proof image
 *
 *   3) Admin rejects withdrawal (role = 'admin_qc', POST JSON or form):
 *      { action: 'reject', withdrawal_id, admin_notes }
 *      -> Marks seller_withdrawals REJECTED and refunds amount back to Seller's users.wallet_balance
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

// Accept both JSON and multipart/form-data payloads
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($contentType, 'application/json') !== false) {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = [];
    }
} else {
    $input = $_POST;
}

$action = trim((string) ($input['action'] ?? ''));
$userId = (int) $_SESSION['user_id'];

try {
    $db = getDB();

    // ── ACTION 1: SELLER REQUESTS WITHDRAWAL ────────────────
    if ($action === 'request') {
        $amount        = (int) preg_replace('/\D/', '', (string) ($input['amount'] ?? '0'));
        $bankName      = trim((string) ($input['bank_name'] ?? ''));
        $accountNumber = preg_replace('/\s+/', '', trim((string) ($input['account_number'] ?? '')));
        $accountHolder = trim((string) ($input['account_holder'] ?? ''));

        if ($amount < 10000) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Minimal penarikan saldo adalah Rp10.000.']);
            exit;
        }
        if ($bankName === '' || mb_strlen($bankName) > 60) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Pilih Bank atau E-Wallet tujuan.']);
            exit;
        }
        if (!preg_match('/^\d{6,30}$/', $accountNumber)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Nomor rekening / e-wallet harus berupa 6–30 digit angka.']);
            exit;
        }
        if (mb_strlen($accountHolder) < 3 || mb_strlen($accountHolder) > 100) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Nama pemilik rekening minimal 3 karakter.']);
            exit;
        }

        $db->beginTransaction();

        // Lock seller row to prevent double-withdrawal race condition
        $uStmt = $db->prepare('SELECT id, wallet_balance FROM users WHERE id = ? FOR UPDATE');
        $uStmt->execute([$userId]);
        $seller = $uStmt->fetch();

        if (!$seller) {
            $db->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Akun pengguna tidak ditemukan.']);
            exit;
        }

        $currentBal = (float) $seller['wallet_balance'];
        if ($currentBal < $amount) {
            $db->rollBack();
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => 'Saldo Wallet tidak mencukupi (Saldo tersedia: Rp' . number_format($currentBal, 0, ',', '.') . ').',
            ]);
            exit;
        }

        // Deduct wallet_balance atomically
        $updBal = $db->prepare(
            'UPDATE users SET wallet_balance = wallet_balance - ? WHERE id = ? RETURNING wallet_balance'
        );
        $updBal->execute([$amount, $userId]);
        $newBalance = (float) $updBal->fetchColumn();

        // Record withdrawal request
        $ins = $db->prepare(
            "INSERT INTO seller_withdrawals
               (seller_id, amount, bank_name, account_number, account_holder, withdrawal_status)
             VALUES (?, ?, ?, ?, ?, 'PENDING')
             RETURNING id"
        );
        $ins->execute([$userId, $amount, $bankName, $accountNumber, $accountHolder]);
        $withdrawalId = (int) $ins->fetchColumn();

        $db->commit();

        echo json_encode([
            'success'            => true,
            'message'            => 'Pengajuan tarik saldo Rp' . number_format($amount, 0, ',', '.') . " ke {$bankName} berhasil dibuat! Admin akan memproses transfer ke rekening Anda.",
            'withdrawal_id'      => $withdrawalId,
            'new_wallet_balance' => round($newBalance, 2),
        ]);
        exit;
    }

    // ── ACTION 2: ADMIN APPROVES & MARKS TRANSFER PAID ──────
    if ($action === 'approve') {
        $admin = requireAdminQc($db, true);

        $withdrawalId = (int) ($input['withdrawal_id'] ?? 0);
        $transferRef  = trim((string) ($input['transfer_reference'] ?? ''));
        $adminNotes   = trim((string) ($input['admin_notes'] ?? ''));

        if ($withdrawalId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'ID penarikan tidak valid.']);
            exit;
        }
        if (mb_strlen($transferRef) < 3 || mb_strlen($transferRef) > 120) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Nomor referensi transfer bank / BI-FAST wajib diisi (min. 3 karakter).']);
            exit;
        }

        // Optional transfer proof image
        $proofPath = null;
        if (isset($_FILES['transfer_proof']) && (int) $_FILES['transfer_proof']['error'] !== UPLOAD_ERR_NO_FILE) {
            $up = handleProductPhotoUpload($_FILES['transfer_proof'], __DIR__ . '/../uploads', 'wd');
            if (!$up['success']) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => $up['message']]);
                exit;
            }
            $proofPath = $up['path'];
        }

        $db->beginTransaction();

        $wStmt = $db->prepare('SELECT id, seller_id, amount, withdrawal_status FROM seller_withdrawals WHERE id = ? FOR UPDATE');
        $wStmt->execute([$withdrawalId]);
        $wd = $wStmt->fetch();

        if (!$wd) {
            $db->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Pengajuan penarikan tidak ditemukan.']);
            exit;
        }
        if ($wd['withdrawal_status'] !== 'PENDING') {
            $db->rollBack();
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Pengajuan penarikan ini sudah diproses sebelumnya.']);
            exit;
        }

        $db->prepare(
            "UPDATE seller_withdrawals
             SET withdrawal_status  = 'PAID',
                 transfer_reference = ?,
                 transfer_proof     = COALESCE(?, transfer_proof),
                 admin_notes        = NULLIF(?, ''),
                 processed_by       = ?,
                 processed_at       = NOW()
             WHERE id = ?"
        )->execute([$transferRef, $proofPath, $adminNotes, (int) $admin['id'], $withdrawalId]);

        $db->commit();

        echo json_encode([
            'success'           => true,
            'message'           => 'Pencairan #' . str_pad((string) $withdrawalId, 5, '0', STR_PAD_LEFT) . ' ditandai sudah ditransfer (PAID).',
            'withdrawal_status' => 'PAID',
            'transfer_proof'    => $proofPath,
        ]);
        exit;
    }

    // ── ACTION 3: ADMIN REJECTS & REFUNDS SELLER WALLET ─────
    if ($action === 'reject') {
        $admin = requireAdminQc($db, true);

        $withdrawalId = (int) ($input['withdrawal_id'] ?? 0);
        $adminNotes   = trim((string) ($input['admin_notes'] ?? ''));

        if ($withdrawalId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'ID penarikan tidak valid.']);
            exit;
        }
        if (mb_strlen($adminNotes) < 5) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Alasan penolakan minimal 5 karakter (mis. nomor rekening tidak valid).']);
            exit;
        }

        $db->beginTransaction();

        $wStmt = $db->prepare('SELECT id, seller_id, amount, withdrawal_status FROM seller_withdrawals WHERE id = ? FOR UPDATE');
        $wStmt->execute([$withdrawalId]);
        $wd = $wStmt->fetch();

        if (!$wd) {
            $db->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Pengajuan penarikan tidak ditemukan.']);
            exit;
        }
        if ($wd['withdrawal_status'] !== 'PENDING') {
            $db->rollBack();
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Pengajuan penarikan ini sudah diproses sebelumnya.']);
            exit;
        }

        $db->prepare(
            "UPDATE seller_withdrawals
             SET withdrawal_status = 'REJECTED',
                 admin_notes       = ?,
                 processed_by      = ?,
                 processed_at      = NOW()
             WHERE id = ?"
        )->execute([$adminNotes, (int) $admin['id'], $withdrawalId]);

        // Refund balance back to Seller's wallet
        $refundAmount = (float) $wd['amount'];
        $db->prepare('UPDATE users SET wallet_balance = wallet_balance + ? WHERE id = ?')
           ->execute([$refundAmount, (int) $wd['seller_id']]);

        $db->commit();

        echo json_encode([
            'success'           => true,
            'message'           => 'Pengajuan ditolak dan saldo Rp' . number_format($refundAmount, 0, ',', '.') . ' dikembalikan ke Wallet Seller.',
            'withdrawal_status' => 'REJECTED',
            'refunded_amount'   => round($refundAmount, 2),
        ]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Aksi withdraw tidak dikenal.']);
} catch (PDOException $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan server saat memproses penarikan saldo.']);
}
