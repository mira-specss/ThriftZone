<?php
/**
 * chat.php – Direct Buyer <-> Seller Chat Inbox.
 * Allows buyers to ask sellers directly about item condition, completeness, or details.
 * Supports /chat.php?to=<seller_id>&item_id=<item_id> to start a product-anchored thread.
 */

session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/v2_helpers.php';

if (!isset($_SESSION['user_id'])) {
    $_SESSION['flash'] = ['type' => 'info', 'message' => 'Silakan masuk terlebih dahulu untuk mengirim pesan ke penjual.'];
    header('Location: /login.php');
    exit;
}

$userId       = (int) $_SESSION['user_id'];
$targetTo     = isset($_GET['to']) ? (int) $_GET['to'] : 0;
$contextItemId = isset($_GET['item_id']) ? (int) $_GET['item_id'] : 0;
$pageTitle    = 'Pesan / Chat';

$db            = getDB();
$conversations = [];
$activePartner = null;
$contextItem   = null;
$initialMsgs   = [];

try {
    // Load existing conversations
    $cStmt = $db->prepare(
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
    $cStmt->execute([$userId, $userId, $userId, $userId]);
    $conversations = $cStmt->fetchAll();

    // Determine active partner (explicit ?to= takes priority; else first conversation)
    if ($targetTo > 0 && $targetTo !== $userId) {
        $pStmt = $db->prepare(
            'SELECT id AS partner_id, name, avatar, city, role, eco_level FROM users WHERE id = ? LIMIT 1'
        );
        $pStmt->execute([$targetTo]);
        $activePartner = $pStmt->fetch() ?: null;
    } elseif (!empty($conversations)) {
        $activePartner = $conversations[0];
        $targetTo      = (int) $activePartner['partner_id'];
    }

    // Load optional product context card when opened from item.php
    if ($contextItemId > 0) {
        $iStmt = $db->prepare(
            'SELECT i.id, i.user_id, i.title, i.price, i.photo, i.asset_uid, g.assigned_grade
             FROM items i
             LEFT JOIN item_qc_gradings g ON g.item_id = i.id
             WHERE i.id = ?
             LIMIT 1'
        );
        $iStmt->execute([$contextItemId]);
        $contextItem = $iStmt->fetch() ?: null;
    }

    // Load initial thread messages & mark incoming as read
    if ($activePartner) {
        $partnerId = (int) $activePartner['partner_id'];

        $db->prepare(
            'UPDATE messages SET is_read = TRUE
             WHERE sender_id = ? AND receiver_id = ? AND is_read = FALSE'
        )->execute([$partnerId, $userId]);

        // Reflect read status in left conversation list
        foreach ($conversations as &$cRow) {
            if ((int) $cRow['partner_id'] === $partnerId) {
                $cRow['unread_cnt'] = 0;
            }
        }
        unset($cRow);

        $mStmt = $db->prepare(
            'SELECT m.id, m.sender_id, m.receiver_id, m.item_id, m.body, m.is_read, m.created_at,
                    i.title AS item_title, i.price AS item_price, i.photo AS item_photo,
                    g.assigned_grade AS item_grade
             FROM messages m
             LEFT JOIN items i ON i.id = m.item_id
             LEFT JOIN item_qc_gradings g ON g.item_id = i.id
             WHERE (m.sender_id = ? AND m.receiver_id = ?)
                OR (m.sender_id = ? AND m.receiver_id = ?)
             ORDER BY m.created_at ASC, m.id ASC
             LIMIT 200'
        );
        $mStmt->execute([$userId, $partnerId, $partnerId, $userId]);
        $initialMsgs = $mStmt->fetchAll();
    }
} catch (PDOException $e) {
    $conversations = [];
}

$lastMsgId = !empty($initialMsgs) ? (int) end($initialMsgs)['id'] : 0;

include __DIR__ . '/includes/header.php';
?>

<main>
<div class="container page-wrap">

    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:18px;">
        <div>
            <h1 class="section-title mb-0" style="margin-bottom:4px;">
                <i class="bi bi-chat-dots-fill" style="color:var(--color-teal);"></i> Pesan &amp; Diskusi Penjual
            </h1>
            <p class="text-muted" style="font-size:13px;">
                Tanyakan detail kondisi, kelengkapan, atau riwayat pemakaian langsung ke penjual sebelum checkout.
            </p>
        </div>
        <a href="/search.php" class="btn btn-secondary btn-sm">
            <i class="bi bi-search"></i> Cari Barang / Toko
        </a>
    </div>

    <div class="chat-shell">
        <!-- Left Sidebar: Conversation List -->
        <aside class="chat-sidebar">
            <div class="chat-sidebar-head">
                <strong>Percakapan (<?= count($conversations) ?>)</strong>
            </div>

            <div class="chat-conv-list" id="chatConvList">
                <?php if ($activePartner && !in_array((int) $activePartner['partner_id'], array_map('intval', array_column($conversations, 'partner_id')), true)): ?>
                    <a href="/chat.php?to=<?= (int) $activePartner['partner_id'] ?>" class="chat-conv-item active">
                        <span class="chat-avatar">
                            <?php if (!empty($activePartner['avatar'])): ?>
                                <img src="/<?= htmlspecialchars($activePartner['avatar']) ?>" alt="<?= htmlspecialchars($activePartner['name']) ?>">
                            <?php else: ?>
                                <?= htmlspecialchars(getUserInitials($activePartner['name'])) ?>
                            <?php endif; ?>
                        </span>
                        <div class="chat-conv-meta">
                            <div class="chat-conv-top">
                                <strong><?= htmlspecialchars($activePartner['name']) ?></strong>
                                <span style="font-size:10px;color:var(--color-teal);font-weight:600;">Baru</span>
                            </div>
                            <div class="chat-conv-preview">Mulai percakapan baru…</div>
                        </div>
                    </a>
                <?php endif; ?>

                <?php if (empty($conversations) && !$activePartner): ?>
                    <div class="chat-empty-list">
                        <i class="bi bi-chat-square-text" style="font-size:28px;color:var(--color-gray);display:block;margin-bottom:8px;"></i>
                        Belum ada percakapan.<br>
                        Buka halaman produk atau profil penjual lalu klik <strong>Chat Penjual</strong>.
                    </div>
                <?php else: ?>
                    <?php foreach ($conversations as $conv): ?>
                        <?php $isActive = ($activePartner && (int) $activePartner['partner_id'] === (int) $conv['partner_id']); ?>
                        <a href="/chat.php?to=<?= (int) $conv['partner_id'] ?>"
                           class="chat-conv-item <?= $isActive ? 'active' : '' ?>"
                           data-partner-id="<?= (int) $conv['partner_id'] ?>">
                            <span class="chat-avatar">
                                <?php if (!empty($conv['avatar'])): ?>
                                    <img src="/<?= htmlspecialchars($conv['avatar']) ?>" alt="<?= htmlspecialchars($conv['name']) ?>">
                                <?php else: ?>
                                    <?= htmlspecialchars(getUserInitials($conv['name'])) ?>
                                <?php endif; ?>
                            </span>
                            <div class="chat-conv-meta">
                                <div class="chat-conv-top">
                                    <strong><?= htmlspecialchars($conv['name']) ?></strong>
                                    <small><?= date('d M', strtotime($conv['last_at'])) ?></small>
                                </div>
                                <div class="chat-conv-bottom">
                                    <span class="chat-conv-preview"><?= htmlspecialchars(mb_strimwidth($conv['last_body'], 0, 44, '…')) ?></span>
                                    <?php if ((int) $conv['unread_cnt'] > 0): ?>
                                        <span class="chat-unread-pill"><?= (int) $conv['unread_cnt'] ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </aside>

        <!-- Right Pane: Active Thread -->
        <section class="chat-main">
            <?php if (!$activePartner): ?>
                <div class="chat-empty-thread">
                    <i class="bi bi-chat-left-heart" style="font-size:44px;color:var(--color-teal);opacity:.7;"></i>
                    <h3>Pilih percakapan atau mulai chat baru</h3>
                    <p class="text-muted" style="max-width:380px;font-size:13px;">
                        Kamu dapat menghubungi penjual langsung dari halaman detail produk maupun profil toko untuk menanyakan kondisi barang.
                    </p>
                    <a href="/" class="btn btn-primary btn-sm mt-2">Jelajahi Katalog</a>
                </div>
            <?php else: ?>
                <!-- Thread Header -->
                <div class="chat-main-head">
                    <div style="display:flex;align-items:center;gap:12px;min-width:0;">
                        <span class="chat-avatar">
                            <?php if (!empty($activePartner['avatar'])): ?>
                                <img src="/<?= htmlspecialchars($activePartner['avatar']) ?>" alt="<?= htmlspecialchars($activePartner['name']) ?>">
                            <?php else: ?>
                                <?= htmlspecialchars(getUserInitials($activePartner['name'])) ?>
                            <?php endif; ?>
                        </span>
                        <div style="min-width:0;">
                            <div style="font-weight:700;font-size:15px;color:var(--color-navy);display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                <?= htmlspecialchars($activePartner['name']) ?>
                                <?php if (($activePartner['role'] ?? '') === 'admin_qc'): ?>
                                    <span class="profile-role-pill role-admin" style="font-size:10px;padding:1px 7px;">Official Curator</span>
                                <?php endif; ?>
                            </div>
                            <div style="font-size:12px;color:var(--color-gray);">
                                <?= !empty($activePartner['city']) ? htmlspecialchars($activePartner['city']) . ' · ' : '' ?>
                                <?= htmlspecialchars($activePartner['eco_level'] ?? 'Eco Starter') ?>
                            </div>
                        </div>
                    </div>
                    <a href="/profile.php?id=<?= (int) $activePartner['partner_id'] ?>" class="btn btn-secondary btn-sm">
                        <i class="bi bi-shop"></i> Lihat Profil
                    </a>
                </div>

                <!-- Messages Feed -->
                <div class="chat-messages-feed" id="chatMessagesFeed"
                     data-partner-id="<?= (int) $activePartner['partner_id'] ?>"
                     data-last-id="<?= $lastMsgId ?>">
                    <?php if (empty($initialMsgs)): ?>
                        <div class="chat-first-hint" id="chatFirstHint">
                            <i class="bi bi-shield-check" style="color:var(--color-teal);"></i>
                            Belum ada pesan dengan <strong><?= htmlspecialchars($activePartner['name']) ?></strong>.
                            Kirim pesan pertama di bawah untuk berdiskusi langsung mengenai kondisi barang.
                        </div>
                    <?php else: ?>
                        <?php foreach ($initialMsgs as $m): ?>
                            <?php $isMine = ((int) $m['sender_id'] === $userId); ?>
                            <div class="chat-msg-row <?= $isMine ? 'mine' : 'theirs' ?>" data-msg-id="<?= (int) $m['id'] ?>">
                                <div class="chat-bubble">
                                    <?php if (!empty($m['item_id']) && !empty($m['item_title'])): ?>
                                        <a href="/item.php?id=<?= (int) $m['item_id'] ?>" class="chat-item-chip">
                                            <img src="/<?= htmlspecialchars($m['item_photo']) ?>" alt="" onerror="this.src='/assets/img/sample/placeholder.svg';">
                                            <div>
                                                <div class="chat-item-chip-title"><?= htmlspecialchars($m['item_title']) ?></div>
                                                <div class="chat-item-chip-price">
                                                    Rp<?= number_format((int) $m['item_price'], 0, ',', '.') ?>
                                                    <?= !empty($m['item_grade']) ? ' · Grade ' . htmlspecialchars($m['item_grade']) : '' ?>
                                                </div>
                                            </div>
                                        </a>
                                    <?php endif; ?>
                                    <div class="chat-bubble-text"><?= nl2br(htmlspecialchars($m['body'])) ?></div>
                                    <div class="chat-bubble-time"><?= date('d M, H:i', strtotime($m['created_at'])) ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Optional Attached Product Context Strip -->
                <?php if ($contextItem): ?>
                    <div class="chat-context-bar" id="chatContextBar" data-item-id="<?= (int) $contextItem['id'] ?>">
                        <img src="/<?= htmlspecialchars($contextItem['photo']) ?>" alt="" onerror="this.src='/assets/img/sample/placeholder.svg';">
                        <div style="flex:1;min-width:0;">
                            <div style="font-size:11px;color:var(--color-teal);font-weight:600;">Menanyakan produk:</div>
                            <div style="font-size:13px;font-weight:600;color:var(--color-navy);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                                <?= htmlspecialchars($contextItem['title']) ?>
                            </div>
                            <div style="font-size:12px;color:var(--color-gray);">
                                Rp<?= number_format((int) $contextItem['price'], 0, ',', '.') ?>
                                <?= !empty($contextItem['assigned_grade']) ? ' · Grade ' . htmlspecialchars($contextItem['assigned_grade']) : '' ?>
                            </div>
                        </div>
                        <button type="button" class="filter-close" id="clearContextItemBtn" title="Lepas tautan produk">&times;</button>
                    </div>
                <?php endif; ?>

                <!-- Quick Question Chips -->
                <div class="chat-quick-chips">
                    <button type="button" class="quick-chip" data-text="Halo, apakah barang ini masih tersedia?">Masih tersedia?</button>
                    <button type="button" class="quick-chip" data-text="Boleh info lebih detail mengenai kondisi fisik dan kelengkapannya?">Detail kondisi &amp; kelengkapan?</button>
                    <button type="button" class="quick-chip" data-text="Apakah ada minus pemakaian lain di luar laporan QC?">Ada minus lain?</button>
                </div>

                <!-- Message Composer -->
                <form class="chat-composer" id="chatComposerForm">
                    <textarea
                        id="chatBodyInput"
                        class="form-control chat-input"
                        rows="1"
                        maxlength="1000"
                        placeholder="Tulis pesan ke <?= htmlspecialchars($activePartner['name']) ?>… (Enter untuk kirim)"
                        required
                    ></textarea>
                    <button type="submit" class="btn btn-primary" id="chatSendBtn">
                        <i class="bi bi-send-fill"></i> Kirim
                    </button>
                </form>
            <?php endif; ?>
        </section>
    </div>

</div>
</main>

<?php if ($activePartner): ?>
<script>
(function () {
    const feed       = document.getElementById('chatMessagesFeed');
    const form       = document.getElementById('chatComposerForm');
    const input      = document.getElementById('chatBodyInput');
    const sendBtn    = document.getElementById('chatSendBtn');
    const contextBar = document.getElementById('chatContextBar');
    const clearCtx   = document.getElementById('clearContextItemBtn');

    if (!feed || !form || !input) return;

    const partnerId  = parseInt(feed.dataset.partnerId, 10);
    let lastId       = parseInt(feed.dataset.lastId || '0', 10);
    let attachedItem = contextBar ? parseInt(contextBar.dataset.itemId || '0', 10) : 0;

    function scrollBottom() {
        feed.scrollTop = feed.scrollHeight;
    }
    scrollBottom();

    if (clearCtx && contextBar) {
        clearCtx.addEventListener('click', function () {
            attachedItem = 0;
            contextBar.remove();
        });
    }

    document.querySelectorAll('.quick-chip').forEach(btn => {
        btn.addEventListener('click', function () {
            input.value = btn.dataset.text || '';
            input.focus();
        });
    });

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function appendMessage(msg) {
        if (document.querySelector('.chat-msg-row[data-msg-id="' + msg.id + '"]')) {
            return;
        }
        const firstHint = document.getElementById('chatFirstHint');
        if (firstHint) firstHint.remove();

        const row = document.createElement('div');
        row.className = 'chat-msg-row ' + (msg.is_mine ? 'mine' : 'theirs');
        row.dataset.msgId = String(msg.id);

        let itemHtml = '';
        if (msg.item && msg.item.title) {
            const gradePart = msg.item.grade ? (' · Grade ' + escapeHtml(msg.item.grade)) : '';
            itemHtml = `
                <a href="/item.php?id=${msg.item.id}" class="chat-item-chip">
                    <img src="/${escapeHtml(msg.item.photo)}" alt="" onerror="this.src='/assets/img/sample/placeholder.svg';">
                    <div>
                        <div class="chat-item-chip-title">${escapeHtml(msg.item.title)}</div>
                        <div class="chat-item-chip-price">Rp${parseInt(msg.item.price, 10).toLocaleString('id-ID')}${gradePart}</div>
                    </div>
                </a>`;
        }

        const safeBody = escapeHtml(msg.body).replace(/\n/g, '<br>');
        row.innerHTML = `
            <div class="chat-bubble">
                ${itemHtml}
                <div class="chat-bubble-text">${safeBody}</div>
                <div class="chat-bubble-time">${escapeHtml(msg.created_at)}</div>
            </div>`;
        feed.appendChild(row);
        if (msg.id > lastId) lastId = msg.id;
        scrollBottom();
    }

    async function sendMessage() {
        const text = input.value.trim();
        if (!text) return;

        sendBtn.disabled = true;
        try {
            const res = await fetch('/api/chat.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'send',
                    receiver_id: partnerId,
                    item_id: attachedItem > 0 ? attachedItem : null,
                    body: text
                })
            });
            const data = await res.json();
            if (data.success && data.message) {
                appendMessage(data.message);
                input.value = '';
                if (attachedItem > 0 && contextBar) {
                    attachedItem = 0;
                    contextBar.remove();
                }
            } else {
                showToast(data.message || 'Gagal mengirim pesan.', 'error');
            }
        } catch {
            showToast('Koneksi error saat mengirim pesan.', 'error');
        } finally {
            sendBtn.disabled = false;
            input.focus();
        }
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        sendMessage();
    });

    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendMessage();
        }
    });

    // Lightweight polling every 4 seconds for incoming replies
    setInterval(async function () {
        if (document.hidden) return;
        try {
            const res = await fetch('/api/chat.php?action=messages&with=' + partnerId + '&after_id=' + lastId);
            const data = await res.json();
            if (data.success && Array.isArray(data.messages)) {
                data.messages.forEach(appendMessage);
            }
        } catch {}
    }, 4000);
})();
</script>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
