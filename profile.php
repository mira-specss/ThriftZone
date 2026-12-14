<?php
/**
 * profile.php – ThriftZone User Profile Hub & Public Seller Storefront.
 *
 * Modes:
 *   1. Public Seller Profile (/profile.php?id=<user_id>, or own preview via &view=public):
 *      Shows avatar, bio, city, Eco-Level, circular stats, and public LISTED items.
 *   2. Personal Profile Dashboard (/profile.php):
 *      - Tab `listings` : Jualan Saya (managed consignment tracking & escrow status)
 *      - Tab `admin`    : Panel Admin QC & Order Hub (admin_qc only, live queue overview)
 *      - Tab `settings` : Edit foto profil, bio, domisili, alamat default checkout,
 *                         rekening default pencairan wallet, & ubah password.
 */

session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/v2_helpers.php';

$db              = getDB();
$viewer          = getCurrentUser($db);
$requestedId     = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$forcePublicView = (($_GET['view'] ?? '') === 'public');
$isSelf          = ($viewer !== null && ($requestedId === 0 || $requestedId === (int) $viewer['id']));
$isPublicMode    = ($requestedId > 0 && (!$isSelf || $forcePublicView));

// =========================================================================
// MODE 1: PUBLIC SELLER STOREFRONT (/profile.php?id=X)
// =========================================================================
if ($isPublicMode) {
    $stmt = $db->prepare(
        'SELECT id, name, role, avatar, bio, city,
                eco_co2_saved_kg, eco_water_saved_liters, eco_points, eco_level, created_at
         FROM users
         WHERE id = ?
         LIMIT 1'
    );
    $stmt->execute([$requestedId]);
    $seller = $stmt->fetch() ?: null;

    if (!$seller) {
        http_response_code(404);
        $pageTitle = 'Profil tidak ditemukan';
        include __DIR__ . '/includes/header.php';
        echo '<main><div class="container page-wrap"><div class="empty-state">'
           . '<i class="bi bi-person-x"></i>'
           . '<h3>Profil pengguna tidak ditemukan</h3>'
           . '<p>Akun yang Anda cari tidak tersedia atau telah dihapus.</p>'
           . '<a href="/" class="btn btn-primary mt-2">Kembali ke Beranda</a>'
           . '</div></div></main>';
        include __DIR__ . '/includes/footer.php';
        exit;
    }

    $statStmt = $db->prepare(
        "SELECT
            COUNT(*) FILTER (WHERE consignment_status = 'LISTED' AND is_sold = 0) AS listed_cnt,
            COUNT(*) FILTER (WHERE consignment_status = 'SOLD' OR is_sold = 1)    AS sold_cnt,
            COUNT(*) FILTER (WHERE cycle_count > 1)                               AS rethrift_cnt
         FROM items
         WHERE user_id = ?"
    );
    $statStmt->execute([$requestedId]);
    $sellerStats = $statStmt->fetch() ?: ['listed_cnt' => 0, 'sold_cnt' => 0, 'rethrift_cnt' => 0];

    $itemsStmt = $db->prepare(
        "SELECT i.*, c.name AS category_name, g.assigned_grade, g.total_score
         FROM items i
         JOIN categories c ON c.id = i.category_id
         LEFT JOIN item_qc_gradings g ON g.item_id = i.id
         WHERE i.user_id = ?
           AND i.is_sold = 0
           AND i.consignment_status = 'LISTED'
         ORDER BY i.created_at DESC"
    );
    $itemsStmt->execute([$requestedId]);
    $sellerItems = $itemsStmt->fetchAll();

    $pageTitle = 'Profil ' . $seller['name'];
    include __DIR__ . '/includes/header.php';
    ?>
    <main>
    <div class="container page-wrap">

        <?php if ($isSelf && $forcePublicView): ?>
            <div class="alert alert-info mb-3" style="justify-content:space-between;flex-wrap:wrap;gap:10px;">
                <span>
                    <i class="bi bi-eye-fill"></i>
                    Kamu sedang melihat tampilan <strong>Etalase Publik</strong> profilmu sebagaimana dilihat pembeli.
                </span>
                <a href="/profile.php" class="btn btn-primary btn-sm">
                    <i class="bi bi-arrow-left"></i> Kembali ke Dashboard Profil
                </a>
            </div>
        <?php endif; ?>

        <!-- Public Seller Hero -->
        <section class="profile-hero-card mb-3">
            <div class="profile-hero-main">
                <div class="profile-avatar-lg">
                    <?php if (!empty($seller['avatar'])): ?>
                        <img
                            src="/<?= htmlspecialchars($seller['avatar']) ?>"
                            alt="<?= htmlspecialchars($seller['name']) ?>"
                            onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                        >
                        <span class="avatar-initials" style="display:none;"><?= htmlspecialchars(getUserInitials($seller['name'])) ?></span>
                    <?php else: ?>
                        <span class="avatar-initials"><?= htmlspecialchars(getUserInitials($seller['name'])) ?></span>
                    <?php endif; ?>
                </div>
                <div class="profile-hero-info">
                    <div class="profile-name-row">
                        <h1><?= htmlspecialchars($seller['name']) ?></h1>
                        <?php if ($seller['role'] === 'admin_qc'): ?>
                            <span class="profile-role-pill role-admin">
                                <i class="bi bi-shield-check"></i> Official Curator
                            </span>
                        <?php endif; ?>
                        <span class="profile-role-pill role-eco">
                            <i class="bi bi-award-fill"></i> <?= htmlspecialchars($seller['eco_level']) ?>
                        </span>
                    </div>

                    <?php if (!empty($seller['bio'])): ?>
                        <p class="profile-bio"><?= nl2br(htmlspecialchars($seller['bio'])) ?></p>
                    <?php endif; ?>

                    <div class="profile-meta-line">
                        <?php if (!empty($seller['city'])): ?>
                            <span><i class="bi bi-geo-alt-fill"></i> <?= htmlspecialchars($seller['city']) ?></span>
                        <?php endif; ?>
                        <span>
                            <i class="bi bi-calendar3"></i>
                            Bergabung <?= date('M Y', strtotime($seller['created_at'])) ?>
                        </span>
                        <span>
                            <i class="bi bi-patch-check-fill" style="color:var(--color-teal);"></i>
                            Seluruh barang terverifikasi Gudang QC ThriftZone
                        </span>
                    </div>
                </div>
                <div class="profile-hero-actions">
                    <?php if (!$isSelf): ?>
                        <a href="/chat.php?to=<?= (int) $seller['id'] ?>" class="btn btn-primary btn-sm">
                            <i class="bi bi-chat-dots-fill"></i> Chat Penjual
                        </a>
                    <?php endif; ?>
                    <button
                        type="button"
                        class="btn btn-secondary btn-sm copy-store-link-btn"
                        data-copy-path="/profile.php?id=<?= (int) $seller['id'] ?>"
                    >
                        <i class="bi bi-share-fill"></i> Salin Link Etalase
                    </button>
                </div>
            </div>

            <div class="profile-stats-strip">
                <div class="profile-stat-box">
                    <span>Barang Tayang</span>
                    <strong><?= (int) $sellerStats['listed_cnt'] ?></strong>
                    <small>Lolos QC (LISTED)</small>
                </div>
                <div class="profile-stat-box">
                    <span>Terjual</span>
                    <strong><?= (int) $sellerStats['sold_cnt'] ?></strong>
                    <small>Transaksi berhasil</small>
                </div>
                <div class="profile-stat-box">
                    <span>Emisi CO₂ Dihemat</span>
                    <strong style="color:var(--color-teal);"><?= number_format((float) $seller['eco_co2_saved_kg'], 2) ?> kg</strong>
                    <small><?= number_format((float) $seller['eco_water_saved_liters'], 0, ',', '.') ?> L air dihemat</small>
                </div>
                <div class="profile-stat-box">
                    <span>Eco Points</span>
                    <strong style="color:var(--color-amber);"><?= number_format((int) $seller['eco_points'], 0, ',', '.') ?> pts</strong>
                    <small><?= htmlspecialchars($seller['eco_level']) ?></small>
                </div>
            </div>
        </section>

        <!-- Seller Public Listed Catalog -->
        <section style="margin-top:28px;">
            <h2 class="section-title">
                Etalase Barang <?= htmlspecialchars($seller['name']) ?> (<?= count($sellerItems) ?>)
            </h2>

            <?php if (empty($sellerItems)): ?>
                <div class="empty-state">
                    <i class="bi bi-bag-x"></i>
                    <h3>Belum ada barang tayang</h3>
                    <p>Penjual ini belum memiliki barang aktif yang lolos QC saat ini.</p>
                    <a href="/" class="btn btn-primary mt-2">Jelajahi Katalog Lain</a>
                </div>
            <?php else: ?>
                <div class="items-grid">
                    <?php foreach ($sellerItems as $item): ?>
                        <?php $gMeta = !empty($item['assigned_grade']) ? getGradeMeta($item['assigned_grade']) : null; ?>
                        <a href="/item.php?id=<?= $item['id'] ?>" class="item-card">
                            <div class="item-card-img-wrap">
                                <img
                                    src="/<?= htmlspecialchars($item['photo']) ?>"
                                    alt="<?= htmlspecialchars($item['title']) ?>"
                                    class="item-card-img"
                                    onerror="this.onerror=null; this.src='/assets/img/sample/placeholder.svg';"
                                >
                                <?php if ($gMeta): ?>
                                    <span class="card-grade-float <?= $gMeta['class'] ?>"><?= htmlspecialchars($gMeta['short']) ?></span>
                                <?php endif; ?>
                                <?php if ((int) ($item['cycle_count'] ?? 1) > 1): ?>
                                    <span class="card-cycle-float"><i class="bi bi-recycle"></i> C<?= (int) $item['cycle_count'] ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="item-card-body">
                                <div class="item-card-title"><?= htmlspecialchars($item['title']) ?></div>
                                <div class="item-card-price">Rp<?= number_format($item['price'], 0, ',', '.') ?></div>
                                <div class="item-card-meta">
                                    <?php if ($gMeta): ?>
                                        <span class="grade-pill <?= $gMeta['class'] ?>"><?= htmlspecialchars($gMeta['short']) ?></span>
                                    <?php else: ?>
                                        <span class="badge-condition"><?= htmlspecialchars($item['condition']) ?></span>
                                    <?php endif; ?>
                                    <span><?= htmlspecialchars($item['category_name']) ?></span>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

    </div>
    </main>
    <?php
    include __DIR__ . '/includes/footer.php';
    exit;
}

// =========================================================================
// MODE 2: PERSONAL PROFILE DASHBOARD (/profile.php)
// =========================================================================
if (!$viewer) {
    header('Location: /login.php');
    exit;
}

$userId         = (int) $viewer['id'];
$isAdminUser    = ($viewer['role'] === 'admin_qc');
$supportedBanks = getSupportedWithdrawalBanks();

$allowedTabs = $isAdminUser ? ['listings', 'admin', 'settings'] : ['listings', 'settings'];
$tab         = trim((string) ($_GET['tab'] ?? 'listings'));
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'listings';
}

$profileErrors  = [];
$passwordErrors = [];
$formProfile    = [
    'name'                   => $viewer['name'] ?? '',
    'bio'                    => $viewer['bio'] ?? '',
    'city'                   => $viewer['city'] ?? '',
    'phone'                  => $viewer['phone'] ?? '',
    'default_address'        => $viewer['default_address'] ?? '',
    'default_postal'         => $viewer['default_postal'] ?? '',
    'default_bank_name'      => $viewer['default_bank_name'] ?? '',
    'default_account_number' => $viewer['default_account_number'] ?? '',
    'default_account_holder' => $viewer['default_account_holder'] ?? '',
];

// ── Handle POST actions (Profile Edit & Password Change) ────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = trim((string) ($_POST['action'] ?? ''));

    if ($postAction === 'update_profile') {
        $tab = 'settings';

        $formProfile['name']                   = trim(preg_replace('/\s+/u', ' ', (string) ($_POST['name'] ?? '')));
        $formProfile['bio']                    = trim((string) ($_POST['bio'] ?? ''));
        $formProfile['city']                   = trim((string) ($_POST['city'] ?? ''));
        $formProfile['phone']                  = preg_replace('/[\s\-]+/', '', trim((string) ($_POST['phone'] ?? '')));
        $formProfile['default_address']        = trim((string) ($_POST['default_address'] ?? ''));
        $formProfile['default_postal']         = trim((string) ($_POST['default_postal'] ?? ''));
        $formProfile['default_bank_name']      = trim((string) ($_POST['default_bank_name'] ?? ''));
        $formProfile['default_account_number'] = preg_replace('/[\s\-]+/', '', trim((string) ($_POST['default_account_number'] ?? '')));
        $formProfile['default_account_holder'] = trim((string) ($_POST['default_account_holder'] ?? ''));
        $removeAvatar                          = (($_POST['remove_avatar'] ?? '') === '1');

        if ($formProfile['name'] !== trim((string) ($viewer['name'] ?? ''))) {
            // Name/store name changed: must stay unique, non-impersonating, and not use reserved brand words
            $nameError = validateDisplayName($db, $formProfile['name'], $userId, $isAdminUser);
            if ($nameError !== null) {
                $profileErrors['name'] = $nameError;
            }
        } elseif (mb_strlen($formProfile['name']) < 2 || mb_strlen($formProfile['name']) > 100) {
            $profileErrors['name'] = 'Nama lengkap harus 2–100 karakter.';
        }
        if (mb_strlen($formProfile['bio']) > 300) {
            $profileErrors['bio'] = 'Bio maksimal 300 karakter.';
        }
        if (mb_strlen($formProfile['city']) > 80) {
            $profileErrors['city'] = 'Nama kota/domisili maksimal 80 karakter.';
        }
        if ($formProfile['phone'] !== '' && !preg_match('/^\+?\d{8,15}$/', $formProfile['phone'])) {
            $profileErrors['phone'] = 'Nomor telepon harus 8–15 digit angka.';
        }
        if (mb_strlen($formProfile['default_address']) > 500) {
            $profileErrors['default_address'] = 'Alamat maksimal 500 karakter.';
        }
        if ($formProfile['default_postal'] !== '' && !preg_match('/^\d{5}$/', $formProfile['default_postal'])) {
            $profileErrors['default_postal'] = 'Kode pos harus 5 digit angka.';
        }
        if ($formProfile['default_bank_name'] !== '' && !array_key_exists($formProfile['default_bank_name'], $supportedBanks)) {
            $profileErrors['default_bank_name'] = 'Pilih bank atau e-wallet yang tersedia.';
        }
        if ($formProfile['default_account_number'] !== '' && !preg_match('/^\d{5,30}$/', $formProfile['default_account_number'])) {
            $profileErrors['default_account_number'] = 'Nomor rekening/e-wallet harus 5–30 digit angka.';
        }
        if (mb_strlen($formProfile['default_account_holder']) > 100) {
            $profileErrors['default_account_holder'] = 'Nama pemilik rekening maksimal 100 karakter.';
        }

        // Optional avatar upload
        $newAvatarPath = $viewer['avatar'] ?? null;
        $uploadedNew   = false;
        if (isset($_FILES['avatar']) && ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = handleProductPhotoUpload($_FILES['avatar'], __DIR__ . '/uploads', 'avatar');
            if ($up['success']) {
                $newAvatarPath = $up['path'];
                $uploadedNew   = true;
            } else {
                $profileErrors['avatar'] = $up['message'];
            }
        } elseif ($removeAvatar) {
            $newAvatarPath = null;
        }

        if (empty($profileErrors)) {
            try {
                $oldAvatar = $viewer['avatar'] ?? null;

                $upd = $db->prepare(
                    'UPDATE users
                     SET name = ?,
                         bio = ?,
                         city = ?,
                         phone = ?,
                         default_address = ?,
                         default_postal = ?,
                         default_bank_name = ?,
                         default_account_number = ?,
                         default_account_holder = ?,
                         avatar = ?
                     WHERE id = ?'
                );
                $upd->execute([
                    $formProfile['name'],
                    $formProfile['bio'] !== '' ? $formProfile['bio'] : null,
                    $formProfile['city'] !== '' ? $formProfile['city'] : null,
                    $formProfile['phone'] !== '' ? $formProfile['phone'] : null,
                    $formProfile['default_address'] !== '' ? $formProfile['default_address'] : null,
                    $formProfile['default_postal'] !== '' ? $formProfile['default_postal'] : null,
                    $formProfile['default_bank_name'] !== '' ? $formProfile['default_bank_name'] : null,
                    $formProfile['default_account_number'] !== '' ? $formProfile['default_account_number'] : null,
                    $formProfile['default_account_holder'] !== '' ? $formProfile['default_account_holder'] : null,
                    $newAvatarPath,
                    $userId,
                ]);

                // Clean up replaced/removed old avatar file safely
                if (($uploadedNew || $removeAvatar) && $oldAvatar && $oldAvatar !== $newAvatarPath && str_starts_with($oldAvatar, 'uploads/avatar_')) {
                    $oldFull = __DIR__ . '/' . $oldAvatar;
                    if (is_file($oldFull)) {
                        @unlink($oldFull);
                    }
                }

                $_SESSION['user_name'] = $formProfile['name'];
                $_SESSION['flash'] = [
                    'type'    => 'success',
                    'message' => 'Pengaturan profil berhasil diperbarui.',
                ];
                header('Location: /profile.php?tab=settings');
                exit;
            } catch (PDOException $e) {
                if (isUniqueViolation($e) && str_contains($e->getMessage(), 'uq_users_name_normalized')) {
                    $profileErrors['name'] = 'Nama / nama toko ini baru saja digunakan akun lain. Silakan pilih nama lain.';
                } else {
                    $profileErrors['general'] = 'Gagal menyimpan perubahan profil. Silakan coba lagi.';
                }
            }
        }
    } elseif ($postAction === 'change_password') {
        $tab = 'settings';

        $currPw    = (string) ($_POST['current_password'] ?? '');
        $newPw     = (string) ($_POST['new_password'] ?? '');
        $confirmPw = (string) ($_POST['confirm_password'] ?? '');

        $pwStmt = $db->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
        $pwStmt->execute([$userId]);
        $currentHash = (string) $pwStmt->fetchColumn();

        if ($currPw === '' || !password_verify($currPw, $currentHash)) {
            $passwordErrors['current_password'] = 'Password saat ini tidak sesuai.';
        }
        if (strlen($newPw) < 6) {
            $passwordErrors['new_password'] = 'Password baru minimal 6 karakter.';
        }
        if ($newPw !== $confirmPw) {
            $passwordErrors['confirm_password'] = 'Konfirmasi password baru tidak cocok.';
        }

        if (empty($passwordErrors)) {
            try {
                $newHash = password_hash($newPw, PASSWORD_BCRYPT);
                $db->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([$newHash, $userId]);

                $_SESSION['flash'] = [
                    'type'    => 'success',
                    'message' => 'Password akun berhasil diubah.',
                ];
                header('Location: /profile.php?tab=settings');
                exit;
            } catch (PDOException $e) {
                $passwordErrors['general'] = 'Gagal memperbarui password. Silakan coba lagi.';
            }
        }
    }
}

// ── Load Personal Consignment Listings & Status Counts ──────────────────────
$statusFilter = strtoupper(trim((string) ($_GET['status'] ?? 'ALL')));
$allowedStatuses = ['ALL', 'PENDING_INBOUND', 'IN_QC', 'LISTED', 'SOLD', 'REJECTED'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'ALL';
}

$listingCounts = [
    'ALL'             => 0,
    'PENDING_INBOUND' => 0,
    'IN_QC'           => 0,
    'LISTED'          => 0,
    'SOLD'            => 0,
    'REJECTED'        => 0,
];
$myConsignments = [];
$wardrobeCount  = 0;
$myOrdersCount  = 0;

try {
    $cntStmt = $db->prepare(
        'SELECT consignment_status, COUNT(*) AS cnt
         FROM items
         WHERE user_id = ?
         GROUP BY consignment_status'
    );
    $cntStmt->execute([$userId]);
    foreach ($cntStmt->fetchAll() as $cr) {
        $st = $cr['consignment_status'];
        if (isset($listingCounts[$st])) {
            $listingCounts[$st] = (int) $cr['cnt'];
        }
        $listingCounts['ALL'] += (int) $cr['cnt'];
    }

    $whereStatus = '';
    $params      = [$userId];
    if ($statusFilter !== 'ALL') {
        $whereStatus = ' AND i.consignment_status = ?';
        $params[]    = $statusFilter;
    }

    $listStmt = $db->prepare(
        "SELECT i.id, i.title, i.price, i.photo, i.asset_uid, i.cycle_count,
                i.consignment_status, i.is_sold, i.created_at,
                ci.courier_name, ci.tracking_number, ci.inbound_status, ci.is_rethrift,
                ci.warehouse_notes, ci.rejection_reason_code,
                g.assigned_grade, g.total_score,
                ord.order_id, ord.order_status, ord.escrow_status,
                ord.commission_rate, ord.seller_net_amount, ord.payout_status
         FROM items i
         LEFT JOIN consignment_inbounds ci ON ci.item_id = i.id
         LEFT JOIN item_qc_gradings g ON g.item_id = i.id
         LEFT JOIN LATERAL (
             SELECT o.id AS order_id, o.status AS order_status, o.escrow_status,
                    oi.commission_rate, oi.seller_net_amount, pl.payout_status
             FROM order_items oi
             JOIN orders o ON o.id = oi.order_id
             LEFT JOIN payout_ledger pl ON pl.order_item_id = oi.id
             WHERE oi.item_id = i.id
               AND o.status <> 'Cancelled'
             ORDER BY oi.id DESC
             LIMIT 1
         ) ord ON TRUE
         WHERE i.user_id = ?{$whereStatus}
         ORDER BY i.created_at DESC
         LIMIT 50"
    );
    $listStmt->execute($params);
    $myConsignments = $listStmt->fetchAll();

    $wStmt = $db->prepare('SELECT COUNT(*) FROM digital_wardrobe WHERE owner_id = ?');
    $wStmt->execute([$userId]);
    $wardrobeCount = (int) $wStmt->fetchColumn();

    $oStmt = $db->prepare('SELECT COUNT(*) FROM orders WHERE user_id = ?');
    $oStmt->execute([$userId]);
    $myOrdersCount = (int) $oStmt->fetchColumn();
} catch (PDOException $e) {
    $myConsignments = [];
}

// ── Load Admin Operational Overview (admin_qc only) ─────────────────────────
$adminOverview = [
    'pending_inbound'       => 0,
    'in_qc'                 => 0,
    'listed_total'          => 0,
    'rejected_total'        => 0,
    'verify_payment'        => 0,
    'paid'                  => 0,
    'packed'                => 0,
    'shipped'               => 0,
    'open_disputes'         => 0,
    'pending_withdraw_cnt'  => 0,
    'pending_withdraw_sum'  => 0.0,
    'platform_fee_settled'  => 0.0,
    'reused_box_stock'      => 0,
    'recent_qc_queue'       => [],
    'recent_order_queue'    => [],
];
$startupKpis = null;

if ($isAdminUser) {
    $startupKpis = getStartupAdminKpis($db);
    try {
        foreach ($db->query('SELECT consignment_status, COUNT(*) AS cnt FROM items GROUP BY consignment_status')->fetchAll() as $r) {
            match ($r['consignment_status']) {
                'PENDING_INBOUND' => $adminOverview['pending_inbound'] = (int) $r['cnt'],
                'IN_QC'           => $adminOverview['in_qc']           = (int) $r['cnt'],
                'LISTED'          => $adminOverview['listed_total']    = (int) $r['cnt'],
                'REJECTED'        => $adminOverview['rejected_total']  = (int) $r['cnt'],
                default           => null,
            };
        }

        $adminOverview['verify_payment'] = (int) $db->query(
            "SELECT COUNT(*) FROM orders WHERE status = 'Pending Payment' AND payment_proof IS NOT NULL"
        )->fetchColumn();

        $adminOverview['open_disputes'] = (int) $db->query(
            "SELECT COUNT(*) FROM orders WHERE dispute_status = 'OPEN'"
        )->fetchColumn();

        foreach ($db->query("SELECT status, COUNT(*) AS cnt FROM orders WHERE status IN ('Paid','Packed','Shipped') GROUP BY status")->fetchAll() as $r) {
            match ($r['status']) {
                'Paid'    => $adminOverview['paid']    = (int) $r['cnt'],
                'Packed'  => $adminOverview['packed']  = (int) $r['cnt'],
                'Shipped' => $adminOverview['shipped'] = (int) $r['cnt'],
                default   => null,
            };
        }

        $wdSum = $db->query(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS total
             FROM seller_withdrawals
             WHERE withdrawal_status = 'PENDING'"
        )->fetch();
        $adminOverview['pending_withdraw_cnt'] = (int) ($wdSum['cnt'] ?? 0);
        $adminOverview['pending_withdraw_sum'] = (float) ($wdSum['total'] ?? 0);

        $adminOverview['platform_fee_settled'] = (float) $db->query(
            "SELECT COALESCE(SUM(commission_amount), 0) FROM payout_ledger WHERE payout_status = 'SETTLED'"
        )->fetchColumn();

        $adminOverview['reused_box_stock'] = (int) $db->query(
            'SELECT COALESCE(stock_qty, 0) FROM eco_packaging_materials WHERE is_active = TRUE ORDER BY unit_cost ASC, id ASC LIMIT 1'
        )->fetchColumn();

        $adminOverview['recent_qc_queue'] = $db->query(
            "SELECT i.id, i.title, i.asset_uid, i.consignment_status, i.price, i.photo,
                    u.name AS seller_name, ci.courier_name, ci.tracking_number
             FROM items i
             JOIN users u ON u.id = i.user_id
             LEFT JOIN consignment_inbounds ci ON ci.item_id = i.id
             WHERE i.consignment_status IN ('PENDING_INBOUND', 'IN_QC')
             ORDER BY CASE i.consignment_status WHEN 'IN_QC' THEN 1 ELSE 2 END, i.created_at ASC
             LIMIT 5"
        )->fetchAll();

        $adminOverview['recent_order_queue'] = $db->query(
            "SELECT o.id, o.fullname, o.total, o.status, o.payment_proof, o.payment_unique_code, o.created_at
             FROM orders o
             WHERE o.status IN ('Paid', 'Packed')
                OR (o.status = 'Pending Payment' AND o.payment_proof IS NOT NULL)
             ORDER BY o.created_at ASC
             LIMIT 5"
        )->fetchAll();
    } catch (PDOException $e) {
        // Keep safe defaults
    }
}

$totalAdminQueue = $adminOverview['pending_inbound'] + $adminOverview['in_qc']
                 + $adminOverview['verify_payment'] + $adminOverview['paid']
                 + $adminOverview['packed'] + $adminOverview['open_disputes']
                 + $adminOverview['pending_withdraw_cnt'];

$pageTitle = 'Profil Saya';
include __DIR__ . '/includes/header.php';
?>

<main>
<div class="container page-wrap">

    <?php if (!empty($_SESSION['flash'])): ?>
        <div class="alert alert-<?= htmlspecialchars($_SESSION['flash']['type']) ?> mb-3">
            <i class="bi bi-check-circle-fill"></i>
            <?= htmlspecialchars($_SESSION['flash']['message']) ?>
        </div>
        <?php unset($_SESSION['flash']); ?>
    <?php endif; ?>

    <!-- Profile Hero Banner -->
    <section class="profile-hero-card mb-3">
        <div class="profile-hero-main">
            <div class="profile-avatar-lg">
                <?php if (!empty($viewer['avatar'])): ?>
                    <img
                        src="/<?= htmlspecialchars($viewer['avatar']) ?>"
                        alt="<?= htmlspecialchars($viewer['name']) ?>"
                        onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                    >
                    <span class="avatar-initials" style="display:none;"><?= htmlspecialchars(getUserInitials($viewer['name'])) ?></span>
                <?php else: ?>
                    <span class="avatar-initials"><?= htmlspecialchars(getUserInitials($viewer['name'])) ?></span>
                <?php endif; ?>
            </div>

            <div class="profile-hero-info">
                <div class="profile-name-row">
                    <h1><?= htmlspecialchars($viewer['name']) ?></h1>
                    <?php if ($isAdminUser): ?>
                        <span class="profile-role-pill role-admin">
                            <i class="bi bi-shield-check"></i> Admin QC &amp; Operasional
                        </span>
                    <?php else: ?>
                        <span class="profile-role-pill role-member">
                            <i class="bi bi-person-check"></i> Member
                        </span>
                    <?php endif; ?>
                    <span class="profile-role-pill role-eco">
                        <i class="bi bi-award-fill"></i> <?= htmlspecialchars($viewer['eco_level']) ?>
                    </span>
                </div>

                <?php if (!empty($viewer['bio'])): ?>
                    <p class="profile-bio"><?= nl2br(htmlspecialchars($viewer['bio'])) ?></p>
                <?php else: ?>
                    <p class="profile-bio text-muted" style="font-style:italic;">
                        Belum ada bio. Tambahkan bio, domisili, &amp; alamat default di tab Pengaturan Profil.
                    </p>
                <?php endif; ?>

                <div class="profile-meta-line">
                    <span><i class="bi bi-envelope"></i> <?= htmlspecialchars($viewer['email']) ?></span>
                    <?php if (!empty($viewer['city'])): ?>
                        <span><i class="bi bi-geo-alt-fill"></i> <?= htmlspecialchars($viewer['city']) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($viewer['phone'])): ?>
                        <span><i class="bi bi-telephone"></i> <?= htmlspecialchars($viewer['phone']) ?></span>
                    <?php endif; ?>
                    <span>
                        <i class="bi bi-calendar3"></i>
                        Bergabung <?= date('M Y', strtotime($viewer['created_at'])) ?>
                    </span>
                </div>
            </div>

            <div class="profile-hero-actions">
                <a href="/sell.php" class="btn btn-primary btn-sm">
                    <i class="bi bi-plus-circle"></i> Titip Jual
                </a>
                <a href="/profile.php?id=<?= $userId ?>&view=public" class="btn btn-secondary btn-sm">
                    <i class="bi bi-shop"></i> Lihat Etalase Publik
                </a>
                <a href="/wardrobe.php" class="btn btn-secondary btn-sm">
                    <i class="bi bi-recycle"></i> Wardrobe &amp; Wallet
                </a>
            </div>
        </div>

        <div class="profile-stats-strip">
            <a href="/profile.php?tab=listings" class="profile-stat-box">
                <span>Barang Jualan</span>
                <strong><?= $listingCounts['ALL'] ?></strong>
                <small><?= $listingCounts['LISTED'] ?> tayang &bull; <?= $listingCounts['SOLD'] ?> terjual</small>
            </a>
            <a href="/wardrobe.php" class="profile-stat-box">
                <span>Saldo Seller Wallet</span>
                <strong style="color:var(--color-teal);">Rp<?= number_format((float) $viewer['wallet_balance'], 0, ',', '.') ?></strong>
                <small>Kelola &amp; tarik saldo di Wallet</small>
            </a>
            <a href="/wardrobe.php" class="profile-stat-box">
                <span>Eco-Impact Meter</span>
                <strong><?= number_format((float) $viewer['eco_co2_saved_kg'], 2) ?> kg CO₂</strong>
                <small><?= number_format((int) $viewer['eco_points'], 0, ',', '.') ?> Eco Points</small>
            </a>
            <?php if ($isAdminUser): ?>
                <a href="/profile.php?tab=admin" class="profile-stat-box stat-highlight">
                    <span>Antrean Admin</span>
                    <strong style="color:var(--color-amber);"><?= $totalAdminQueue ?></strong>
                    <small>
                        <?= $adminOverview['pending_inbound'] + $adminOverview['in_qc'] ?> QC
                        &bull; <?= $adminOverview['verify_payment'] + $adminOverview['paid'] + $adminOverview['packed'] + $adminOverview['open_disputes'] + $adminOverview['pending_withdraw_cnt'] ?> Order/Payout
                    </small>
                </a>
            <?php else: ?>
                <a href="/orders.php" class="profile-stat-box">
                    <span>Pesanan &amp; Wardrobe</span>
                    <strong><?= $myOrdersCount ?></strong>
                    <small><?= $wardrobeCount ?> barang di Digital Wardrobe</small>
                </a>
            <?php endif; ?>
        </div>
    </section>

    <!-- Main Profile Navigation Tabs -->
    <div class="qc-tabs mb-3" role="tablist">
        <a href="/profile.php?tab=listings" class="qc-tab <?= $tab === 'listings' ? 'active' : '' ?>" role="tab">
            <i class="bi bi-box-seam"></i> Jualan Saya (<?= $listingCounts['ALL'] ?>)
        </a>
        <?php if ($isAdminUser): ?>
        <a href="/profile.php?tab=admin" class="qc-tab <?= $tab === 'admin' ? 'active' : '' ?>" role="tab">
            <i class="bi bi-shield-check"></i> Panel Admin (QC &amp; Order)
            <?php if ($totalAdminQueue > 0): ?>
                <span class="profile-tab-badge"><?= $totalAdminQueue ?></span>
            <?php endif; ?>
        </a>
        <?php endif; ?>
        <a href="/profile.php?tab=settings" class="qc-tab <?= $tab === 'settings' ? 'active' : '' ?>" role="tab">
            <i class="bi bi-sliders"></i> Pengaturan Profil
        </a>
    </div>

    <!-- ===================================================================== -->
    <!-- TAB 1: JUALAN SAYA (Consignment Listings & Escrow Tracking)           -->
    <!-- ===================================================================== -->
    <?php if ($tab === 'listings'): ?>
    <section id="my-consignments">
        <div class="profile-section-head">
            <div>
                <h2 class="section-title mb-0" style="margin-bottom:4px;">Barang Jualan &amp; Tiket Consignment</h2>
                <p class="text-muted" style="font-size:13px;">
                    Pantau status pengiriman inbound, hasil Official QC Grading, hingga pencairan Escrow ke Wallet.
                </p>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <button
                    type="button"
                    class="btn btn-secondary btn-sm copy-store-link-btn"
                    data-copy-path="/profile.php?id=<?= $userId ?>"
                >
                    <i class="bi bi-share-fill"></i> Salin Link Etalase
                </button>
                <a href="/sell.php" class="btn btn-primary btn-sm">
                    <i class="bi bi-plus-circle"></i> Titip Jual Barang Baru
                </a>
            </div>
        </div>

        <!-- Status Sub-Filters -->
        <div class="profile-subfilters mb-3">
            <?php
                $filterMap = [
                    'ALL'             => 'Semua',
                    'PENDING_INBOUND' => 'Menunggu Inbound',
                    'IN_QC'           => 'Proses QC',
                    'LISTED'          => 'Tayang',
                    'SOLD'            => 'Terjual',
                    'REJECTED'        => 'Ditolak QC',
                ];
                foreach ($filterMap as $key => $label):
                    $isActive = ($statusFilter === $key);
            ?>
                <a href="/profile.php?tab=listings&status=<?= $key ?>" class="subfilter-pill <?= $isActive ? 'active' : '' ?>">
                    <?= htmlspecialchars($label) ?> <span><?= $listingCounts[$key] ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if (empty($myConsignments)): ?>
            <div class="empty-state" style="padding:40px 20px;">
                <i class="bi bi-inbox"></i>
                <h3><?= $statusFilter === 'ALL' ? 'Belum ada barang jualan' : 'Tidak ada barang dengan status ini' ?></h3>
                <p>
                    <?= $statusFilter === 'ALL'
                        ? 'Daftarkan barang preloved-mu untuk dikirim ke Gudang QC ThriftZone.'
                        : 'Coba pilih filter status lain atau daftarkan barang baru.' ?>
                </p>
                <a href="/sell.php" class="btn btn-primary mt-2">
                    <i class="bi bi-plus-circle"></i> Titip Jual Sekarang
                </a>
            </div>
        <?php else: ?>
            <div style="overflow-x:auto;background:var(--color-card);border-radius:var(--radius-lg);box-shadow:var(--shadow-sm);">
                <table class="cart-table">
                    <thead>
                        <tr>
                            <th colspan="2">Barang &amp; Passport</th>
                            <th>Kurir &amp; Resi Inbound</th>
                            <th>Status Consignment</th>
                            <th>Hasil QC</th>
                            <th>Penjualan &amp; Escrow</th>
                            <th>Harga</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($myConsignments as $row): ?>
                        <?php
                            $cMeta = getConsignmentStatusMeta($row['consignment_status']);
                            $iMeta = $row['inbound_status'] ? getInboundStatusMeta($row['inbound_status']) : null;
                            $gMeta = $row['assigned_grade'] ? getGradeMeta($row['assigned_grade']) : null;
                        ?>
                        <tr>
                            <td style="width:68px;">
                                <img
                                    src="/<?= htmlspecialchars($row['photo']) ?>"
                                    alt="<?= htmlspecialchars($row['title']) ?>"
                                    class="cart-thumb"
                                    onerror="this.onerror=null; this.src='/assets/img/sample/placeholder.svg';"
                                >
                            </td>
                            <td>
                                <a href="/item.php?id=<?= $row['id'] ?>" style="font-weight:600;color:var(--color-navy);">
                                    <?= htmlspecialchars($row['title']) ?>
                                </a>
                                <div style="font-size:12px;color:var(--color-gray);margin-top:2px;">
                                    <code><?= htmlspecialchars($row['asset_uid']) ?></code>
                                    &bull; Cycle #<?= (int) $row['cycle_count'] ?>
                                    <?php if (!empty($row['is_rethrift'])): ?>
                                        <span class="badge-rethrift">Re-Thrift</span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($row['rejection_reason_code']) || !empty($row['warehouse_notes'])): ?>
                                    <div style="font-size:12px;color:#991b1b;margin-top:4px;">
                                        <i class="bi bi-chat-left-text"></i>
                                        <?php if (!empty($row['rejection_reason_code'])): ?>
                                            <strong><?= htmlspecialchars(getRejectionReasonLabel($row['rejection_reason_code'])) ?></strong><?= !empty($row['warehouse_notes']) ? ' — ' : '' ?>
                                        <?php else: ?>
                                            Catatan QC:
                                        <?php endif; ?>
                                        <?= htmlspecialchars($row['warehouse_notes'] ?? '') ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:13px;">
                                <?php if ($row['courier_name']): ?>
                                    <div style="font-weight:600;"><?= htmlspecialchars($row['courier_name']) ?></div>
                                    <code style="font-size:12px;"><?= htmlspecialchars($row['tracking_number']) ?></code>
                                    <?php if ($iMeta): ?>
                                        <div style="margin-top:4px;">
                                            <span class="order-status <?= $iMeta['class'] ?>" style="font-size:10px;padding:2px 8px;">
                                                <?= htmlspecialchars($iMeta['label']) ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted">Pre-V2 Listing</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="order-status <?= $cMeta['class'] ?>" style="font-size:11px;">
                                    <?= htmlspecialchars($cMeta['label']) ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($gMeta): ?>
                                    <span class="grade-pill <?= $gMeta['class'] ?>"><?= htmlspecialchars($gMeta['short']) ?></span>
                                    <div style="font-size:11px;color:var(--color-gray);margin-top:2px;">
                                        Skor <?= (int) $row['total_score'] ?>/100
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size:12px;">Belum dinilai</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:12px;">
                                <?php if (!empty($row['order_id'])): ?>
                                    <?php
                                        $ordLabel = match ($row['order_status']) {
                                            'Pending Payment' => 'Menunggu Bayar / Verifikasi QRIS',
                                            'Paid'            => 'Dibayar · Siap Dikemas Gudang',
                                            'Packed'          => 'Dikemas (Reused Box + Stiker)',
                                            'Shipped'         => 'Dikirim ke Buyer',
                                            'Delivered'       => 'Selesai Diterima Buyer',
                                            default           => $row['order_status'],
                                        };
                                        $fallbackSplit = calculateCommissionSplit((int) $row['price']);
                                        $netAmt        = (float) ($row['seller_net_amount'] ?? $fallbackSplit['seller_net_amount']);
                                        $rateApplied   = (float) ($row['commission_rate'] ?? $fallbackSplit['commission_rate']);
                                        $rateLabel     = rtrim(rtrim(number_format($rateApplied, 2, '.', ''), '0'), '.');
                                        $isSettled     = (($row['payout_status'] ?? '') === 'SETTLED' || ($row['escrow_status'] ?? '') === 'RELEASED');
                                    ?>
                                    <div style="font-weight:600;color:var(--color-navy);">
                                        Order #<?= str_pad((string) $row['order_id'], 6, '0', STR_PAD_LEFT) ?>
                                        <small style="font-weight:500;color:var(--color-gray);">(Fee <?= $rateLabel ?>%)</small>
                                    </div>
                                    <div style="color:var(--color-gray);margin-bottom:3px;"><?= htmlspecialchars($ordLabel) ?></div>
                                    <?php if ($isSettled): ?>
                                        <a href="/wardrobe.php" class="order-status status-delivered" style="font-size:10px;padding:2px 8px;text-decoration:none;">
                                            Cair ke Wallet: +Rp<?= number_format($netAmt, 0, ',', '.') ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="order-status status-pending" style="font-size:10px;padding:2px 8px;">
                                            Escrow Ditahan: Rp<?= number_format($netAmt, 0, ',', '.') ?>
                                        </span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted">Belum terjual</span>
                                <?php endif; ?>
                            </td>
                            <td class="fw-bold" style="color:var(--color-teal);white-space:nowrap;">
                                Rp<?= number_format($row['price'], 0, ',', '.') ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- ===================================================================== -->
    <!-- TAB 2: PANEL ADMIN (QC Warehouse Hub & Admin Order / Payout Hub)      -->
    <!-- ===================================================================== -->
    <?php elseif ($tab === 'admin' && $isAdminUser): ?>
    <section>
        <div class="profile-section-head">
            <div>
                <h2 class="section-title mb-0" style="margin-bottom:4px;">Pusat Operasional Admin ThriftZone</h2>
                <p class="text-muted" style="font-size:13px;">
                    Ringkasan antrean live Gudang QC, verifikasi QRIS, pengiriman pesanan, dan pencairan saldo Seller.
                </p>
            </div>
            <div class="admin-fee-pill">
                <span style="font-size:11px;color:var(--color-gray);display:block;">Komisi Platform Settled (Bertingkat 9%–18%)</span>
                <strong style="color:var(--color-teal);font-size:17px;">
                    Rp<?= number_format($adminOverview['platform_fee_settled'], 0, ',', '.') ?>
                </strong>
            </div>
        </div>

        <!-- Startup Live KPI Dashboard (PostgreSQL 15) -->
        <?php if ($startupKpis !== null): ?>
        <div class="startup-kpi-grid mb-3">
            <div class="startup-kpi-card">
                <div class="startup-kpi-label"><i class="bi bi-graph-up-arrow" style="color:var(--color-teal);"></i> Blended AOV</div>
                <div class="startup-kpi-val">Rp<?= number_format((float) $startupKpis['blended_aov'], 0, ',', '.') ?></div>
                <div class="startup-kpi-sub">
                    <?= (int) $startupKpis['valid_orders_count'] ?> transaksi valid &bull; Target Rp180.000
                </div>
            </div>
            <div class="startup-kpi-card">
                <div class="startup-kpi-label"><i class="bi bi-percent" style="color:#2563eb;"></i> Blended Take Rate</div>
                <div class="startup-kpi-val" style="color:#1d4ed8;"><?= number_format((float) $startupKpis['blended_take_rate'], 2, ',', '.') ?>%</div>
                <div class="startup-kpi-sub">
                    Komisi tertimbang 18% / 13% / 9% &bull; Target 15%
                </div>
            </div>
            <div class="startup-kpi-card">
                <div class="startup-kpi-label"><i class="bi bi-shield-x" style="color:var(--color-danger);"></i> QC Rejection Rate</div>
                <div class="startup-kpi-val" style="color:<?= $startupKpis['qc_rejection_rate'] > 20 ? 'var(--color-danger)' : 'var(--color-navy)' ?>;">
                    <?= number_format((float) $startupKpis['qc_rejection_rate'], 2, ',', '.') ?>%
                </div>
                <div class="startup-kpi-sub">
                    <?= (int) $startupKpis['qc_returned_count'] ?> ditolak dari <?= (int) $startupKpis['qc_completed_count'] ?> selesai QC
                </div>
            </div>
            <div class="startup-kpi-card">
                <div class="startup-kpi-label"><i class="bi bi-arrow-repeat" style="color:#0f766e;"></i> Re-Thrift Conversion</div>
                <div class="startup-kpi-val" style="color:var(--color-teal);"><?= number_format((float) $startupKpis['rethrift_conversion_rate'], 2, ',', '.') ?>%</div>
                <div class="startup-kpi-sub">
                    <?= (int) $startupKpis['rethrift_converted_count'] ?> dari <?= (int) $startupKpis['wardrobe_total_count'] ?> item Digital Wardrobe
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="admin-hub-cards">
            <!-- Card A: QC Warehouse Hub -->
            <div class="admin-hub-card">
                <div class="admin-hub-card-head">
                    <div>
                        <span class="profile-role-pill role-admin" style="margin-bottom:8px;">
                            <i class="bi bi-shield-check"></i> Gudang Kurasi &amp; Grading
                        </span>
                        <h3>QC Warehouse Hub</h3>
                        <p class="text-muted" style="font-size:13px;margin-top:4px;">
                            Terima paket inbound, isi skor Official Condition Grading (S/A/B/C), tandai Defect Pinpointing, dan publikasikan barang ke katalog.
                        </p>
                    </div>
                </div>

                <div class="admin-mini-stats">
                    <div>
                        <span>Menunggu Inbound</span>
                        <strong style="color:#d97706;"><?= $adminOverview['pending_inbound'] ?></strong>
                    </div>
                    <div>
                        <span>Sedang Proses QC</span>
                        <strong style="color:#2563eb;"><?= $adminOverview['in_qc'] ?></strong>
                    </div>
                    <div>
                        <span>Tayang (Listed)</span>
                        <strong style="color:var(--color-teal);"><?= $adminOverview['listed_total'] ?></strong>
                    </div>
                    <div>
                        <span>Pool Reused Box</span>
                        <strong><?= $adminOverview['reused_box_stock'] ?></strong>
                    </div>
                </div>

                <?php if (!empty($adminOverview['recent_qc_queue'])): ?>
                    <div class="admin-queue-preview">
                        <div class="admin-queue-title">Antrean QC Terbaru</div>
                        <?php foreach ($adminOverview['recent_qc_queue'] as $qItem): ?>
                            <?php $qMeta = getConsignmentStatusMeta($qItem['consignment_status']); ?>
                            <a href="/qc_dashboard.php?inspect=<?= (int) $qItem['id'] ?>" class="admin-queue-row">
                                <img
                                    src="/<?= htmlspecialchars($qItem['photo']) ?>"
                                    alt="<?= htmlspecialchars($qItem['title']) ?>"
                                    onerror="this.onerror=null; this.src='/assets/img/sample/placeholder.svg';"
                                >
                                <div style="flex:1;min-width:0;">
                                    <div class="admin-queue-name"><?= htmlspecialchars($qItem['title']) ?></div>
                                    <div class="admin-queue-sub">
                                        <?= htmlspecialchars($qItem['seller_name']) ?> &bull; <code><?= htmlspecialchars($qItem['asset_uid']) ?></code>
                                    </div>
                                </div>
                                <span class="order-status <?= $qMeta['class'] ?>" style="font-size:10px;padding:2px 8px;white-space:nowrap;">
                                    <?= htmlspecialchars($qMeta['label']) ?>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="admin-queue-empty">
                        <i class="bi bi-check2-circle"></i> Semua paket inbound sudah selesai di-QC.
                    </div>
                <?php endif; ?>

                <a href="/qc_dashboard.php" class="btn btn-primary" style="width:100%;margin-top:auto;">
                    <i class="bi bi-shield-check"></i> Buka Workspace QC Warehouse
                </a>
            </div>

            <!-- Card B: Admin Order, QRIS & Payout Hub -->
            <div class="admin-hub-card">
                <div class="admin-hub-card-head">
                    <div>
                        <span class="profile-role-pill role-eco" style="margin-bottom:8px;">
                            <i class="bi bi-truck"></i> Transaksi, QRIS &amp; Payout
                        </span>
                        <h3>Admin Order &amp; Payout Hub</h3>
                        <p class="text-muted" style="font-size:13px;margin-top:4px;">
                            Verifikasi mutasi QRIS + kode unik 3 digit, proses pengemasan Reused Box + pengiriman, dan cairkan penarikan saldo Seller.
                        </p>
                    </div>
                </div>

                <div class="admin-mini-stats">
                    <div>
                        <span>Verifikasi QRIS</span>
                        <strong style="color:#d97706;"><?= $adminOverview['verify_payment'] ?></strong>
                    </div>
                    <div>
                        <span>Perlu Dikemas</span>
                        <strong style="color:#2563eb;"><?= $adminOverview['paid'] ?></strong>
                    </div>
                    <div>
                        <span>Siap Dikirim</span>
                        <strong style="color:#7c3aed;"><?= $adminOverview['packed'] ?></strong>
                    </div>
                    <div>
                        <span>Tarik Saldo</span>
                        <strong style="color:#dc2626;"><?= $adminOverview['pending_withdraw_cnt'] ?></strong>
                    </div>
                </div>

                <?php if (!empty($adminOverview['recent_order_queue'])): ?>
                    <div class="admin-queue-preview">
                        <div class="admin-queue-title">Pesanan Butuh Tindakan</div>
                        <?php foreach ($adminOverview['recent_order_queue'] as $qOrd): ?>
                            <?php
                                $needsVerify = ($qOrd['status'] === 'Pending Payment' && !empty($qOrd['payment_proof']));
                                $badgeLabel  = $needsVerify ? 'Verifikasi QRIS' : ($qOrd['status'] === 'Paid' ? 'Perlu Dikemas' : 'Siap Dikirim');
                                $badgeClass  = $needsVerify ? 'status-pending' : ($qOrd['status'] === 'Paid' ? 'status-paid' : 'status-packed');
                                $targetTab   = $needsVerify ? 'verify' : ($qOrd['status'] === 'Paid' ? 'paid' : 'packed');
                            ?>
                            <a href="/admin_orders.php?tab=<?= $targetTab ?>" class="admin-queue-row">
                                <div class="admin-order-icon"><i class="bi bi-receipt"></i></div>
                                <div style="flex:1;min-width:0;">
                                    <div class="admin-queue-name">
                                        Order #<?= str_pad((string) $qOrd['id'], 6, '0', STR_PAD_LEFT) ?> &bull; <?= htmlspecialchars($qOrd['fullname']) ?>
                                    </div>
                                    <div class="admin-queue-sub">
                                        Rp<?= number_format((int) $qOrd['total'], 0, ',', '.') ?>
                                        <?php if ((int) $qOrd['payment_unique_code'] > 0): ?>
                                            (kode unik <?= str_pad((string) $qOrd['payment_unique_code'], 3, '0', STR_PAD_LEFT) ?>)
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <span class="order-status <?= $badgeClass ?>" style="font-size:10px;padding:2px 8px;white-space:nowrap;">
                                    <?= $badgeLabel ?>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="admin-queue-empty">
                        <i class="bi bi-check2-circle"></i> Tidak ada antrean verifikasi atau pengemasan pesanan saat ini.
                    </div>
                <?php endif; ?>

                <div style="display:flex;gap:10px;margin-top:auto;flex-wrap:wrap;">
                    <a href="/admin_orders.php" class="btn btn-primary" style="flex:1;">
                        <i class="bi bi-truck"></i> Buka Order &amp; QRIS Hub
                    </a>
                    <?php if ($adminOverview['open_disputes'] > 0): ?>
                        <a href="/admin_orders.php?tab=disputes" class="btn btn-danger">
                            Komplain (<?= $adminOverview['open_disputes'] ?>)
                        </a>
                    <?php endif; ?>
                    <?php if ($adminOverview['pending_withdraw_cnt'] > 0): ?>
                        <a href="/admin_orders.php?tab=withdrawals" class="btn btn-secondary">
                            Tarik Saldo (<?= $adminOverview['pending_withdraw_cnt'] ?>)
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <!-- ===================================================================== -->
    <!-- TAB 3: PENGATURAN PROFIL (Avatar, Bio, Alamat Default, Bank, Password)-->
    <!-- ===================================================================== -->
    <?php elseif ($tab === 'settings'): ?>
    <section class="profile-settings-grid">

        <!-- Left: Edit Profile, Shipping Defaults & Payout Account -->
        <div class="profile-settings-card">
            <h2 style="font-size:18px;font-weight:700;margin-bottom:4px;">
                <i class="bi bi-person-gear" style="color:var(--color-teal);"></i> Informasi Profil &amp; Preferensi
            </h2>
            <p class="text-muted" style="font-size:13px;margin-bottom:20px;">
                Nama, foto profil, bio, dan kota tampil di etalase publikmu. Alamat &amp; rekening default bersifat privat untuk mempercepat checkout &amp; pencairan saldo.
            </p>

            <?php if (!empty($profileErrors['general'])): ?>
                <div class="alert alert-error"><i class="bi bi-x-circle"></i> <?= htmlspecialchars($profileErrors['general']) ?></div>
            <?php endif; ?>

            <form method="POST" action="/profile.php?tab=settings" enctype="multipart/form-data" id="profileEditForm">
                <input type="hidden" name="action" value="update_profile">

                <!-- Avatar Upload Block -->
                <div class="avatar-upload-row mb-3">
                    <div class="profile-avatar-md" id="avatarPreviewWrap">
                        <?php if (!empty($viewer['avatar'])): ?>
                            <img src="/<?= htmlspecialchars($viewer['avatar']) ?>" alt="Avatar" id="avatarPreviewImg">
                        <?php else: ?>
                            <span class="avatar-initials" id="avatarInitialsFallback"><?= htmlspecialchars(getUserInitials($viewer['name'])) ?></span>
                            <img src="" alt="Avatar" id="avatarPreviewImg" style="display:none;">
                        <?php endif; ?>
                    </div>
                    <div style="flex:1;min-width:200px;">
                        <label class="form-label" for="avatarInput" style="margin-bottom:4px;">Foto Profil (Opsional)</label>
                        <input
                            type="file"
                            id="avatarInput"
                            name="avatar"
                            class="form-control <?= isset($profileErrors['avatar']) ? 'is-invalid' : '' ?>"
                            accept="image/jpeg,image/png,image/webp,image/gif,image/avif,.jpg,.jpeg,.png,.webp,.gif,.avif"
                        >
                        <small class="text-muted" style="font-size:11px;display:block;margin-top:4px;">
                            JPG, PNG, WEBP, GIF, atau AVIF (maks 10 MB).
                        </small>
                        <div id="avatarOptimizeInfo" style="font-size:11px;color:var(--color-teal);margin-top:3px;display:none;"></div>
                        <?php if (isset($profileErrors['avatar'])): ?>
                            <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($profileErrors['avatar']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($viewer['avatar'])): ?>
                            <label style="display:inline-flex;align-items:center;gap:6px;font-size:12px;color:var(--color-danger);margin-top:8px;cursor:pointer;">
                                <input type="checkbox" name="remove_avatar" value="1">
                                Hapus foto profil saat ini
                            </label>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Name & City -->
                <div class="profile-two-col">
                    <div class="form-group">
                        <label class="form-label" for="profName">Nama / Nama Toko <span style="color:var(--color-danger)">*</span></label>
                        <input
                            type="text" id="profName" name="name"
                            class="form-control <?= isset($profileErrors['name']) ? 'is-invalid' : '' ?>"
                            value="<?= htmlspecialchars($formProfile['name']) ?>"
                            maxlength="100" required
                        >
                        <small class="text-muted" style="font-size:11px;">Unik &amp; tidak boleh sama dengan akun lain.</small>
                        <?php if (isset($profileErrors['name'])): ?>
                            <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($profileErrors['name']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="profCity">Kota / Domisili</label>
                        <input
                            type="text" id="profCity" name="city"
                            class="form-control <?= isset($profileErrors['city']) ? 'is-invalid' : '' ?>"
                            value="<?= htmlspecialchars($formProfile['city']) ?>"
                            placeholder="Contoh: Bandung, Jakarta Selatan"
                            maxlength="80"
                        >
                        <?php if (isset($profileErrors['city'])): ?>
                            <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($profileErrors['city']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Bio -->
                <div class="form-group">
                    <label class="form-label" for="profBio">Bio Singkat</label>
                    <textarea
                        id="profBio" name="bio" rows="3" maxlength="300"
                        class="form-control <?= isset($profileErrors['bio']) ? 'is-invalid' : '' ?>"
                        placeholder="Ceritakan gaya fashion atau koleksi preloved favoritmu..."
                    ><?= htmlspecialchars($formProfile['bio']) ?></textarea>
                    <?php if (isset($profileErrors['bio'])): ?>
                        <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($profileErrors['bio']) ?></div>
                    <?php endif; ?>
                </div>

                <hr class="profile-divider">

                <h3 style="font-size:15px;font-weight:700;margin-bottom:12px;">
                    <i class="bi bi-geo-alt-fill" style="color:var(--color-teal);"></i> Alamat Pengiriman Default (Auto-fill Checkout)
                </h3>

                <div class="profile-two-col">
                    <div class="form-group">
                        <label class="form-label" for="profPhone">Nomor Telepon / WhatsApp</label>
                        <input
                            type="tel" id="profPhone" name="phone"
                            class="form-control <?= isset($profileErrors['phone']) ? 'is-invalid' : '' ?>"
                            value="<?= htmlspecialchars($formProfile['phone']) ?>"
                            placeholder="081234567890"
                            maxlength="20"
                        >
                        <?php if (isset($profileErrors['phone'])): ?>
                            <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($profileErrors['phone']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="profPostal">Kode Pos Default</label>
                        <input
                            type="text" id="profPostal" name="default_postal"
                            class="form-control <?= isset($profileErrors['default_postal']) ? 'is-invalid' : '' ?>"
                            value="<?= htmlspecialchars($formProfile['default_postal']) ?>"
                            placeholder="40132"
                            maxlength="5"
                        >
                        <?php if (isset($profileErrors['default_postal'])): ?>
                            <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($profileErrors['default_postal']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="profAddress">Alamat Lengkap Default</label>
                    <textarea
                        id="profAddress" name="default_address" rows="2" maxlength="500"
                        class="form-control <?= isset($profileErrors['default_address']) ? 'is-invalid' : '' ?>"
                        placeholder="Jalan, nomor rumah, kelurahan, kecamatan, kota/kabupaten, provinsi"
                    ><?= htmlspecialchars($formProfile['default_address']) ?></textarea>
                    <?php if (isset($profileErrors['default_address'])): ?>
                        <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($profileErrors['default_address']) ?></div>
                    <?php endif; ?>
                </div>

                <hr class="profile-divider">

                <h3 style="font-size:15px;font-weight:700;margin-bottom:12px;">
                    <i class="bi bi-wallet2" style="color:var(--color-teal);"></i> Rekening / E-Wallet Pencairan Seller
                </h3>

                <div class="profile-two-col">
                    <div class="form-group">
                        <label class="form-label" for="profBank">Bank / E-Wallet</label>
                        <select id="profBank" name="default_bank_name" class="form-control <?= isset($profileErrors['default_bank_name']) ? 'is-invalid' : '' ?>">
                            <option value="">-- Pilih Bank / E-Wallet --</option>
                            <?php foreach ($supportedBanks as $bVal => $bLabel): ?>
                                <option value="<?= htmlspecialchars($bVal) ?>" <?= $formProfile['default_bank_name'] === $bVal ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($bLabel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($profileErrors['default_bank_name'])): ?>
                            <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($profileErrors['default_bank_name']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="profAccNum">Nomor Rekening / No. HP E-Wallet</label>
                        <input
                            type="text" id="profAccNum" name="default_account_number"
                            class="form-control <?= isset($profileErrors['default_account_number']) ? 'is-invalid' : '' ?>"
                            value="<?= htmlspecialchars($formProfile['default_account_number']) ?>"
                            placeholder="Contoh: 1234567890"
                            maxlength="30"
                        >
                        <?php if (isset($profileErrors['default_account_number'])): ?>
                            <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($profileErrors['default_account_number']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="profAccHolder">Nama Pemilik Rekening</label>
                    <input
                        type="text" id="profAccHolder" name="default_account_holder"
                        class="form-control <?= isset($profileErrors['default_account_holder']) ? 'is-invalid' : '' ?>"
                        value="<?= htmlspecialchars($formProfile['default_account_holder']) ?>"
                        placeholder="Sesuai buku tabungan / akun e-wallet"
                        maxlength="100"
                    >
                    <?php if (isset($profileErrors['default_account_holder'])): ?>
                        <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($profileErrors['default_account_holder']) ?></div>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn btn-primary" style="width:100%;">
                    <i class="bi bi-check2-circle"></i> Simpan Perubahan Profil
                </button>
            </form>
        </div>

        <!-- Right: Security & Password Change -->
        <div class="profile-settings-card" style="align-self:start;">
            <h2 style="font-size:18px;font-weight:700;margin-bottom:4px;">
                <i class="bi bi-shield-lock-fill" style="color:var(--color-navy);"></i> Keamanan Akun
            </h2>
            <p class="text-muted" style="font-size:13px;margin-bottom:18px;">
                Email login: <strong><?= htmlspecialchars($viewer['email']) ?></strong>
            </p>

            <?php if (!empty($passwordErrors['general'])): ?>
                <div class="alert alert-error"><i class="bi bi-x-circle"></i> <?= htmlspecialchars($passwordErrors['general']) ?></div>
            <?php endif; ?>

            <form method="POST" action="/profile.php?tab=settings">
                <input type="hidden" name="action" value="change_password">

                <div class="form-group">
                    <label class="form-label" for="currPw">Password Saat Ini <span style="color:var(--color-danger)">*</span></label>
                    <div class="password-field-wrap">
                        <input
                            type="password" id="currPw" name="current_password"
                            class="form-control <?= isset($passwordErrors['current_password']) ? 'is-invalid' : '' ?>"
                            required
                        >
                        <button type="button" class="password-toggle-btn" aria-label="Tampilkan password" aria-pressed="false" title="Tampilkan password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                    <?php if (isset($passwordErrors['current_password'])): ?>
                        <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($passwordErrors['current_password']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label" for="newPw">Password Baru <span style="color:var(--color-danger)">*</span></label>
                    <div class="password-field-wrap">
                        <input
                            type="password" id="newPw" name="new_password"
                            class="form-control <?= isset($passwordErrors['new_password']) ? 'is-invalid' : '' ?>"
                            minlength="6" required
                        >
                        <button type="button" class="password-toggle-btn" aria-label="Tampilkan password" aria-pressed="false" title="Tampilkan password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                    <?php if (isset($passwordErrors['new_password'])): ?>
                        <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($passwordErrors['new_password']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label" for="confirmPw">Konfirmasi Password Baru <span style="color:var(--color-danger)">*</span></label>
                    <div class="password-field-wrap">
                        <input
                            type="password" id="confirmPw" name="confirm_password"
                            class="form-control <?= isset($passwordErrors['confirm_password']) ? 'is-invalid' : '' ?>"
                            minlength="6" required
                        >
                        <button type="button" class="password-toggle-btn" aria-label="Tampilkan password" aria-pressed="false" title="Tampilkan password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                    <?php if (isset($passwordErrors['confirm_password'])): ?>
                        <div class="invalid-feedback" style="display:block;"><?= htmlspecialchars($passwordErrors['confirm_password']) ?></div>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn btn-secondary" style="width:100%;">
                    <i class="bi bi-key-fill"></i> Ubah Password
                </button>
            </form>

            <hr class="profile-divider">

            <div style="font-size:12px;color:var(--color-gray);line-height:1.6;">
                <strong>Pintasan Cepat Akun:</strong>
                <ul style="margin-top:8px;display:flex;flex-direction:column;gap:6px;">
                    <li><a href="/orders.php"><i class="bi bi-box-seam"></i> Riwayat Pesanan Saya</a></li>
                    <li><a href="/wardrobe.php"><i class="bi bi-recycle"></i> Digital Wardrobe &amp; Tarik Saldo Wallet</a></li>
                    <li><a href="/wishlist.php"><i class="bi bi-heart"></i> Barang Favorit (Wishlist)</a></li>
                    <li><a href="/logout.php" style="color:var(--color-danger);"><i class="bi bi-box-arrow-right"></i> Keluar dari Akun</a></li>
                </ul>
            </div>
        </div>
    </section>
    <?php endif; ?>

</div>
</main>

<?php if ($tab === 'settings'): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const avatarInput = document.getElementById('avatarInput');
    const previewImg  = document.getElementById('avatarPreviewImg');
    const initialsEl  = document.getElementById('avatarInitialsFallback');
    const infoEl      = document.getElementById('avatarOptimizeInfo');

    if (avatarInput) {
        avatarInput.addEventListener('change', async function () {
            const rawFile = avatarInput.files && avatarInput.files[0];
            if (!rawFile) return;

            let fileToUse = rawFile;
            if (typeof window.optimizeImageFile === 'function' && rawFile.size > 1024 * 1024) {
                try {
                    const opt = await window.optimizeImageFile(rawFile, 800, 0.85);
                    if (opt && opt.optimized && opt.file && typeof DataTransfer !== 'undefined') {
                        const dt = new DataTransfer();
                        dt.items.add(opt.file);
                        avatarInput.files = dt.files;
                        fileToUse = opt.file;
                        if (infoEl) {
                            infoEl.textContent = 'Foto dioptimalkan otomatis menjadi ' + (opt.file.size / 1024).toFixed(0) + ' KB.';
                            infoEl.style.display = 'block';
                        }
                    }
                } catch {}
            }

            if (previewImg) {
                const reader = new FileReader();
                reader.onload = function (ev) {
                    previewImg.src = ev.target.result;
                    previewImg.style.display = 'block';
                    if (initialsEl) initialsEl.style.display = 'none';
                };
                reader.readAsDataURL(fileToUse);
            }
        });
    }
});
</script>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
