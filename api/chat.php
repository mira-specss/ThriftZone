<?php
/**
 * api/chat.php – Direct Buyer <-> Seller messaging JSON endpoint.
 *
 * GET:
 *   ?action=conversations                     -> Conversation list + unread counts
 *   ?action=messages&with=<uid>&after_id=<id> -> Thread messages (marks incoming read)
 *
 * POST (JSON):
 *   { action: 'send', receiver_id, body, item_id? }
 */

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/v2_helpers.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Silakan masuk untuk menggunakan fitur chat.']);
    exit;
}

$userId = (int) $_SESSION['user_id'];

try {
    $db = getDB();
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Koneksi database gagal.']);
    exit;
}

// ── GET: Fetch conversations or thread messages ─────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = trim((string) ($_GET['action'] ?? 'conversations'));

    try {
        if ($action === 'conversations') {
            $stmt = $db->prepare(
                'WITH conv AS (
                     SELECT
                         CASE WHEN sender_id = ? THEN receiver_id ELSE sender_id END AS partner_id,
                         id, body, created_at
                     FROM messages
                     WHERE sender_id = ? OR receiver_id = ?
                 ),
                 latest AS (
                     SELECT DISTINCT ON (partner_id)
                         partner_id, body AS last_body, created_at AS last_at
                     FROM conv
                     ORDER BY partner_id, created_at DESC, id DESC
                 ),
                 unread AS (
                     SELECT sender_id AS partner_id, COUNT(*) AS unread_cnt
                     FROM messages
                     WHERE receiver_id = ? AND is_read = FALSE
                     GROUP BY sender_id
                 )
                 SELECT l.partner_id, u.name, u.avatar, u.city, u.role, u.eco_level,
                        l.last_body, l.last_at, COALESCE(un.unread_cnt, 0) AS unread_cnt
                 FROM latest l
                 JOIN users u ON u.id = l.partner_id
                 LEFT JOIN unread un ON un.partner_id = l.partner_id
                 ORDER BY l.last_at DESC'
            );
            $stmt->execute([$userId, $userId, $userId, $userId]);
            $rows = $stmt->fetchAll();

            $conversations = [];
            $totalUnread   = 0;
            foreach ($rows as $r) {
                $uc = (int) $r['unread_cnt'];
                $totalUnread += $uc;
                $conversations[] = [
                    'partner_id'   => (int) $r['partner_id'],
                    'name'         => $r['name'],
                    'initials'     => getUserInitials($r['name']),
                    'avatar'       => $r['avatar'],
                    'city'         => $r['city'],
                    'role'         => $r['role'],
                    'eco_level'    => $r['eco_level'],
                    'last_body'    => $r['last_body'],
                    'last_at'      => date('d M, H:i', strtotime($r['last_at'])),
                    'unread_count' => $uc,
                ];
            }

            echo json_encode([
                'success'       => true,
                'conversations' => $conversations,
                'unread_total'  => $totalUnread,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($action === 'messages') {
            $partnerId = (int) ($_GET['with'] ?? 0);
            $afterId   = max(0, (int) ($_GET['after_id'] ?? 0));

            if ($partnerId <= 0 || $partnerId === $userId) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Penerima chat tidak valid.']);
                exit;
            }

            // Mark incoming messages from this partner as read
            $markStmt = $db->prepare(
                'UPDATE messages SET is_read = TRUE
                 WHERE sender_id = ? AND receiver_id = ? AND is_read = FALSE'
            );
            $markStmt->execute([$partnerId, $userId]);

            $msgStmt = $db->prepare(
                'SELECT m.id, m.sender_id, m.receiver_id, m.item_id, m.body, m.is_read, m.created_at,
                        i.title AS item_title, i.price AS item_price, i.photo AS item_photo,
                        g.assigned_grade AS item_grade
                 FROM messages m
                 LEFT JOIN items i ON i.id = m.item_id
                 LEFT JOIN item_qc_gradings g ON g.item_id = i.id
                 WHERE ((m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?))
                   AND m.id > ?
                 ORDER BY m.created_at ASC, m.id ASC
                 LIMIT 200'
            );
            $msgStmt->execute([$userId, $partnerId, $partnerId, $userId, $afterId]);
            $rawMsgs = $msgStmt->fetchAll();

            $messages = [];
            foreach ($rawMsgs as $m) {
                $messages[] = [
                    'id'          => (int) $m['id'],
                    'sender_id'   => (int) $m['sender_id'],
                    'receiver_id' => (int) $m['receiver_id'],
                    'is_mine'     => ((int) $m['sender_id'] === $userId),
                    'body'        => $m['body'],
                    'is_read'     => (bool) $m['is_read'],
                    'created_at'  => date('d M, H:i', strtotime($m['created_at'])),
                    'item'        => !empty($m['item_id']) && !empty($m['item_title']) ? [
                        'id'    => (int) $m['item_id'],
                        'title' => $m['item_title'],
                        'price' => (int) $m['item_price'],
                        'photo' => $m['item_photo'],
                        'grade' => $m['item_grade'],
                    ] : null,
                ];
            }

            echo json_encode([
                'success'      => true,
                'messages'     => $messages,
                'unread_total' => getUnreadMessageCount($db, $userId),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Aksi GET tidak dikenal.']);
        exit;
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Gagal memuat pesan.']);
        exit;
    }
}

// ── POST: Send a new direct message ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Metode tidak diizinkan.']);
    exit;
}

$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Payload JSON tidak valid.']);
    exit;
}

$action     = trim((string) ($payload['action'] ?? 'send'));
$receiverId = (int) ($payload['receiver_id'] ?? 0);
$itemId     = isset($payload['item_id']) && (int) $payload['item_id'] > 0 ? (int) $payload['item_id'] : null;
$body       = trim((string) ($payload['body'] ?? ''));

if ($action !== 'send') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Aksi POST tidak dikenal.']);
    exit;
}

if ($receiverId <= 0 || $receiverId === $userId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Tidak dapat mengirim pesan ke akun sendiri atau tujuan tidak valid.']);
    exit;
}

if ($body === '' || mb_strlen($body) > 1000) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Pesan harus diisi (maksimal 1.000 karakter).']);
    exit;
}

try {
    // Verify recipient exists
    $uStmt = $db->prepare('SELECT id, name FROM users WHERE id = ? LIMIT 1');
    $uStmt->execute([$receiverId]);
    if (!$uStmt->fetch()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Pengguna tujuan tidak ditemukan.']);
        exit;
    }

    // Verify optional attached item exists
    $itemMeta = null;
    if ($itemId !== null) {
        $iStmt = $db->prepare(
            'SELECT i.id, i.title, i.price, i.photo, g.assigned_grade
             FROM items i
             LEFT JOIN item_qc_gradings g ON g.item_id = i.id
             WHERE i.id = ?
             LIMIT 1'
        );
        $iStmt->execute([$itemId]);
        $itemRow = $iStmt->fetch();
        if ($itemRow) {
            $itemMeta = [
                'id'    => (int) $itemRow['id'],
                'title' => $itemRow['title'],
                'price' => (int) $itemRow['price'],
                'photo' => $itemRow['photo'],
                'grade' => $itemRow['assigned_grade'],
            ];
        } else {
            $itemId = null;
        }
    }

    $ins = $db->prepare(
        'INSERT INTO messages (sender_id, receiver_id, item_id, body, is_read)
         VALUES (?, ?, ?, ?, FALSE)
         RETURNING id, created_at'
    );
    $ins->execute([$userId, $receiverId, $itemId, $body]);
    $created = $ins->fetch();

    echo json_encode([
        'success' => true,
        'message' => [
            'id'          => (int) $created['id'],
            'sender_id'   => $userId,
            'receiver_id' => $receiverId,
            'is_mine'     => true,
            'body'        => $body,
            'is_read'     => false,
            'created_at'  => date('d M, H:i', strtotime($created['created_at'])),
            'item'        => $itemMeta,
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal mengirim pesan. Silakan coba lagi.']);
}
