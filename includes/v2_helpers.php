<?php
/**
 * includes/v2_helpers.php
 * Shared V2 business logic helpers for ThriftZone:
 *   - Asset UID generation & Re-Thrift lineage
 *   - Official Condition Grading calculation (S/A/B/C)
 *   - Commission & Escrow split payout calculation
 *   - Eco-Impact benchmark lookup & Eco-Level progression
 *   - Session user & Admin QC role guards
 */

if (!defined('TZ_COMMISSION_RATE')) {
    define('TZ_COMMISSION_RATE', 20.0);
}
if (!defined('TZ_DEFAULT_SHIPPING')) {
    define('TZ_DEFAULT_SHIPPING', 10000);
}

/**
 * Pure helper: formats a lineage asset_uid candidate for a given parent UID and cycle.
 */
function buildLineageAssetUid(string $parentUid, int $cycleCount): string {
    $base = preg_replace('/-C\d+$/', '', trim($parentUid));
    $suffix = '-C' . max(2, $cycleCount);
    $maxBaseLen = 32 - strlen($suffix);
    if (strlen($base) > $maxBaseLen) {
        $base = substr($base, 0, $maxBaseLen);
    }
    return $base . $suffix;
}

/**
 * Generates a unique asset_uid (max 32 chars) for new or re-thrifted items.
 */
function generateAssetUid(PDO $db, ?string $parentUid = null, int $cycleCount = 1): string {
    $check = $db->prepare('SELECT 1 FROM items WHERE asset_uid = ? LIMIT 1');

    if ($parentUid !== null && trim($parentUid) !== '' && $cycleCount > 1) {
        $candidate = buildLineageAssetUid($parentUid, $cycleCount);
        $check->execute([$candidate]);
        if (!$check->fetchColumn()) {
            return $candidate;
        }
        // Fallback if candidate somehow collides
        for ($i = 0; $i < 10; $i++) {
            $rand = strtoupper(bin2hex(random_bytes(2)));
            $base = preg_replace('/-C\d+$/', '', trim($parentUid));
            $suffix = '-C' . $cycleCount . '-' . $rand;
            $candidate = substr($base, 0, 32 - strlen($suffix)) . $suffix;
            $check->execute([$candidate]);
            if (!$check->fetchColumn()) {
                return $candidate;
            }
        }
    }

    $year = date('Y');
    for ($i = 0; $i < 15; $i++) {
        $candidate = 'TZ-' . $year . '-' . strtoupper(bin2hex(random_bytes(4)));
        $check->execute([$candidate]);
        if (!$check->fetchColumn()) {
            return $candidate;
        }
    }

    return 'TZ-' . $year . '-' . strtoupper(substr(uniqid('', true), -8));
}

/**
 * Rule-based Official Condition Grading from total_score (0..100).
 *   >= 90 => S (Mint / Like New)
 *   >= 75 => A (Excellent)
 *   >= 60 => B (Good / Minor Wear)
 *   <  60 => C (Fair / Notable Flaws)
 */
function calculateQcGrade(int $totalScore): string {
    if ($totalScore >= 90) {
        return 'S';
    }
    if ($totalScore >= 75) {
        return 'A';
    }
    if ($totalScore >= 60) {
        return 'B';
    }
    return 'C';
}

/**
 * Display metadata for official QC grades.
 */
function getGradeMeta(?string $grade): array {
    return match ($grade) {
        'S' => [
            'grade' => 'S',
            'label' => 'Grade S · Mint',
            'short' => 'Grade S',
            'class' => 'badge-grade-s',
            'desc'  => 'Kondisi nyaris baru, warna cerah & jahitan sangat rapi',
        ],
        'A' => [
            'grade' => 'A',
            'label' => 'Grade A · Excellent',
            'short' => 'Grade A',
            'class' => 'badge-grade-a',
            'desc'  => 'Kondisi sangat baik, tanda pemakaian sangat minim',
        ],
        'B' => [
            'grade' => 'B',
            'label' => 'Grade B · Good',
            'short' => 'Grade B',
            'class' => 'badge-grade-b',
            'desc'  => 'Kondisi layak pakai baik, terdapat minus minor terverifikasi',
        ],
        'C' => [
            'grade' => 'C',
            'label' => 'Grade C · Fair',
            'short' => 'Grade C',
            'class' => 'badge-grade-c',
            'desc'  => 'Tanda pemakaian jelas namun fungsional & ekonomis',
        ],
        default => [
            'grade' => '',
            'label' => 'Belum Dinilai',
            'short' => 'Pre-V2',
            'class' => 'badge-condition',
            'desc'  => 'Belum memiliki laporan grading QC',
        ],
    };
}

/**
 * Computes platform commission and seller net payout for a line item.
 */
function calculateCommissionSplit(int|float $grossAmount, float $commissionRate = TZ_COMMISSION_RATE): array {
    $gross      = round((float) $grossAmount, 2);
    $commission = round($gross * ($commissionRate / 100.0), 2);
    $sellerNet  = round($gross - $commission, 2);

    return [
        'gross_amount'      => $gross,
        'commission_rate'   => round($commissionRate, 2),
        'commission_amount' => $commission,
        'seller_net_amount' => $sellerNet,
    ];
}

/**
 * Maps accumulated eco_points to eco_level (max 30 chars).
 */
function calculateEcoLevel(int $ecoPoints): string {
    if ($ecoPoints >= 700) {
        return 'Earth Guardian';
    }
    if ($ecoPoints >= 300) {
        return 'Circular Hero';
    }
    if ($ecoPoints >= 100) {
        return 'Green Thrifter';
    }
    return 'Eco Starter';
}

/**
 * Returns level progression info for UI progress bars.
 */
function getEcoLevelProgress(int $ecoPoints): array {
    $tiers = [
        ['name' => 'Eco Starter',    'min' => 0,   'next' => 100, 'next_name' => 'Green Thrifter'],
        ['name' => 'Green Thrifter', 'min' => 100, 'next' => 300, 'next_name' => 'Circular Hero'],
        ['name' => 'Circular Hero',  'min' => 300, 'next' => 700, 'next_name' => 'Earth Guardian'],
        ['name' => 'Earth Guardian', 'min' => 700, 'next' => null,'next_name' => null],
    ];

    $current = $tiers[0];
    foreach ($tiers as $tier) {
        if ($ecoPoints >= $tier['min']) {
            $current = $tier;
        }
    }

    if ($current['next'] === null) {
        return [
            'level'      => $current['name'],
            'next_level' => null,
            'next_pts'   => null,
            'remaining'  => 0,
            'percent'    => 100,
        ];
    }

    $span      = $current['next'] - $current['min'];
    $progress  = max(0, $ecoPoints - $current['min']);
    $percent   = (int) min(100, round(($progress / max(1, $span)) * 100));

    return [
        'level'      => $current['name'],
        'next_level' => $current['next_name'],
        'next_pts'   => $current['next'],
        'remaining'  => max(0, $current['next'] - $ecoPoints),
        'percent'    => $percent,
    ];
}

/**
 * Fetches eco-impact benchmark (CO2 kg, water liters, eco_points) for an item.
 */
function getEcoBenchmark(PDO $db, int $categoryId, ?string $subtype = null, string $title = ''): array {
    // 1. Exact subtype match if provided
    if ($subtype !== null && trim($subtype) !== '') {
        $stmt = $db->prepare(
            'SELECT co2_saved_kg, water_saved_liters, eco_points_reward
             FROM eco_impact_benchmarks
             WHERE category_id = ? AND subtype = ?
             LIMIT 1'
        );
        $stmt->execute([$categoryId, trim($subtype)]);
        $row = $stmt->fetch();
        if ($row) {
            return [
                'co2_saved_kg'       => (float) $row['co2_saved_kg'],
                'water_saved_liters' => (float) $row['water_saved_liters'],
                'eco_points_reward'  => (int) $row['eco_points_reward'],
            ];
        }
    }

    // 2. Smart match for Outerwear & Denim inside Fashion category
    if ($title !== '' && preg_match('/\b(jaket|jacket|denim|jeans|hoodie|coat|blazer|parka|outerwear|sweater|cardigan)\b/i', $title)) {
        $stmt = $db->prepare(
            "SELECT co2_saved_kg, water_saved_liters, eco_points_reward
             FROM eco_impact_benchmarks
             WHERE category_id = ? AND subtype = 'Outerwear & Denim'
             LIMIT 1"
        );
        $stmt->execute([$categoryId]);
        $row = $stmt->fetch();
        if ($row) {
            return [
                'co2_saved_kg'       => (float) $row['co2_saved_kg'],
                'water_saved_liters' => (float) $row['water_saved_liters'],
                'eco_points_reward'  => (int) $row['eco_points_reward'],
            ];
        }
    }

    // 3. Category General benchmark
    $stmt = $db->prepare(
        "SELECT co2_saved_kg, water_saved_liters, eco_points_reward
         FROM eco_impact_benchmarks
         WHERE category_id = ? AND subtype = 'General'
         LIMIT 1"
    );
    $stmt->execute([$categoryId]);
    $row = $stmt->fetch();
    if ($row) {
        return [
            'co2_saved_kg'       => (float) $row['co2_saved_kg'],
            'water_saved_liters' => (float) $row['water_saved_liters'],
            'eco_points_reward'  => (int) $row['eco_points_reward'],
        ];
    }

    // 4. Safe fallback
    return [
        'co2_saved_kg'       => 3.00,
        'water_saved_liters' => 450.00,
        'eco_points_reward'  => 40,
    ];
}

/**
 * Returns the currently logged-in user row from PostgreSQL (authoritative role & wallet).
 */
function getCurrentUser(PDO $db): ?array {
    if (!isset($_SESSION['user_id'])) {
        return null;
    }

    $stmt = $db->prepare(
        'SELECT id, name, email, role, wallet_balance,
                eco_co2_saved_kg, eco_water_saved_liters, eco_points, eco_level,
                avatar, bio, phone, city, default_address, default_postal,
                default_bank_name, default_account_number, default_account_holder,
                created_at
         FROM users
         WHERE id = ?
         LIMIT 1'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user) {
        return null;
    }

    $_SESSION['user_name'] = $user['name'];
    $_SESSION['user_role'] = $user['role'];

    return $user;
}

/**
 * Generates clean 1-2 letter uppercase initials for avatar fallbacks.
 */
function getUserInitials(string $name): string {
    $clean = trim(preg_replace('/\s+/', ' ', $name));
    if ($clean === '') {
        return 'TZ';
    }
    $parts = explode(' ', $clean);
    if (count($parts) >= 2) {
        return mb_strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
    }
    return mb_strtoupper(mb_substr($clean, 0, 2));
}

/**
 * Supported banks & e-wallets for Seller wallet withdrawals and default payout profile.
 */
function getSupportedWithdrawalBanks(): array {
    return [
        'BCA'       => 'BCA',
        'Mandiri'   => 'Bank Mandiri',
        'BNI'       => 'BNI',
        'BRI'       => 'BRI',
        'BSI'       => 'BSI',
        'SeaBank'   => 'SeaBank',
        'Bank Jago' => 'Bank Jago',
        'GoPay'     => 'GoPay',
        'OVO'       => 'OVO',
        'DANA'      => 'DANA',
        'ShopeePay' => 'ShopeePay',
    ];
}

/**
 * Curated MECE sub-types per category ID (single source of truth for sell.php & category.php).
 */
function getCategorySubtypes(): array {
    return [
        1 => ['Pakaian', 'Sepatu', 'Tas & Dompet', 'Aksesoris Fashion'],
        2 => ['PC & Komponen', 'Laptop & Gadget', 'Audio & Kamera', 'Aksesoris Elektronik'],
        3 => ['Peralatan Dapur', 'Furnitur & Dekorasi', 'Perkakas', 'Kebutuhan Rumah'],
        4 => ['Figure & Model Kit', 'Konsol & Video Game', 'Buku & Komik', 'Musik & Memorabilia'],
        5 => ['Olahraga & Fitness', 'Camping & Hiking', 'Sepeda'],
        6 => ['Alat Tulis & Kantor', 'Otomotif', 'Lainnya'],
    ];
}

/**
 * Anti-impersonation validation for a user's public display name / store name.
 *
 * Rules:
 *   1. 3-60 characters, Latin letters/digits/space and . _ - ' & only
 *      (blocks Cyrillic/Greek look-alike letters such as a Cyrillic "o").
 *   2. Must be unique, case-insensitively and ignoring spaces/punctuation, so
 *      "Bondandon", "bond andon" and "BONDANDON" are the same name.
 *   3. Members cannot use brand / authority words (ThriftZone, Official, Admin, ...)
 *      so nobody can pose as the platform or its official curators.
 *
 * @return string|null Indonesian error message, or null when the name is acceptable.
 */
function validateDisplayName(PDO $db, string $name, ?int $excludeUserId = null, bool $isStaff = false): ?string {
    $name = trim(preg_replace('/\s+/u', ' ', $name));
    $len  = mb_strlen($name);

    if ($len < 3 || $len > 60) {
        return 'Nama / nama toko harus 3-60 karakter.';
    }
    if (!preg_match('/^[\p{Latin}\p{N} .\'_\-&]+$/u', $name)) {
        return 'Nama hanya boleh berisi huruf Latin, angka, spasi, serta tanda . _ - \' &.';
    }
    if (!preg_match('/[\p{L}\p{N}]{3,}/u', preg_replace('/[ .\'_\-&]/u', '', $name))) {
        return 'Nama harus mengandung minimal 3 huruf atau angka.';
    }

    if (!$isStaff) {
        // Fold common leet-speak (0->o, 1->i, 3->e, 4->a, 5->s, @->a, $->s) before checking brand words
        $folded  = strtr(mb_strtolower($name), ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '@' => 'a', '$' => 's']);
        $compact = preg_replace('/[^a-z]/', '', $folded);

        foreach (['thriftzone', 'thriftzon', 'official', 'resmi'] as $brandWord) {
            if (str_contains($compact, $brandWord)) {
                return 'Nama tidak boleh memuat kata "' . $brandWord . '" karena dicadangkan untuk akun resmi ThriftZone.';
            }
        }
        if (preg_match('/(^|[^a-z])(admin|administrator|support|staff|moderator|cs|qc)([^a-z]|$)/', $folded)) {
            return 'Nama tidak boleh memuat kata admin, support, staff, moderator, CS, atau QC (dicadangkan untuk tim ThriftZone).';
        }
    }

    $stmt = $db->prepare(
        "SELECT 1 FROM users
         WHERE lower(regexp_replace(name, '[^[:alnum:]]', '', 'g'))
               = lower(regexp_replace(?::text, '[^[:alnum:]]', '', 'g'))
           AND id <> ?
         LIMIT 1"
    );
    $stmt->execute([$name, $excludeUserId ?? 0]);
    if ($stmt->fetchColumn()) {
        return 'Nama / nama toko ini sudah digunakan (atau terlalu mirip dengan akun lain). Silakan pilih nama lain.';
    }

    return null;
}

/**
 * True when a PDOException is a PostgreSQL unique-constraint violation (SQLSTATE 23505).
 */
function isUniqueViolation(PDOException $e): bool {
    return ($e->errorInfo[0] ?? $e->getCode()) === '23505';
}

/**
 * Adaptive Category-Based QC Rubric ("Managed Garage Sale").
 * Maps the 4 fixed numeric score columns (0..25 each) to category-specific
 * inspection pillars, defect pin types, default pin text, and dimension relevance.
 *
 * Column mapping (DB schema unchanged):
 *   p1 => color_score | p2 => stitching_score | p3 => stain_score | p4 => tag_completeness_score
 *
 * dimension_mode: 'show' (fashion), 'optional' (home & living), 'hide' (everything else)
 */
function getQcRubric(?int $categoryId): array {
    $rubrics = [
        1 => [ // Fashion
            'key'            => 'fashion',
            'name'           => 'Fashion',
            'pillars'        => [
                'p1' => 'Ketajaman Warna & Bahan',
                'p2' => 'Kerapian Jahitan & Struktur',
                'p3' => 'Kebersihan / Bebas Noda',
                'p4' => 'Kelengkapan Tag, Kancing & Resleting',
            ],
            'pillars_short'  => ['Warna & Bahan', 'Jahitan & Struktur', 'Bebas Noda', 'Kelengkapan Tag'],
            'defect_types'   => ['Noda', 'Jahitan Lepas', 'Lubang / Sobek', 'Warna Pudar', 'Kancing / Resleting', 'Pilling / Berbulu', 'Lainnya'],
            'default_defect' => 'Noda',
            'pin_hint'       => 'noda, jahitan lepas, lubang, atau minus pemakaian',
            'summary_hint'   => 'Contoh: Sudah di-steam steril, warna masih pekat, ukuran LD aktual 54 cm.',
            'dimension_mode' => 'show',
            'dimension_hint' => 'Ukur lebar (lingkar dada / bahu) & panjang pakaian',
        ],
        2 => [ // Electronics & PC
            'key'            => 'electronics',
            'name'           => 'Electronics & PC',
            'pillars'        => [
                'p1' => 'Kondisi Fisik & Bodi',
                'p2' => 'Tes Fungsi & Performa',
                'p3' => 'Kebersihan, Port & Konektor',
                'p4' => 'Kelengkapan (Box, Kabel, Manual, Part)',
            ],
            'pillars_short'  => ['Fisik & Bodi', 'Fungsi & Performa', 'Port & Konektor', 'Kelengkapan'],
            'defect_types'   => ['Baret / Dent Bodi', 'Baut Hilang / Longgar', 'Debu / Oksidasi', 'Port / Pin Minus', 'Layar / Pixel Minus', 'Baterai Menurun', 'Aksesoris Kurang', 'Lainnya'],
            'default_defect' => 'Baret / Dent Bodi',
            'pin_hint'       => 'baret bodi, baut longgar, port atau pin minus, dan minus fisik lainnya',
            'summary_hint'   => 'Contoh: Lolos POST & stress test 30 menit, semua slot & port berfungsi normal, tanpa pin bengkok.',
            'dimension_mode' => 'hide',
            'dimension_hint' => '',
        ],
        3 => [ // Home & Living
            'key'            => 'home',
            'name'           => 'Home & Living',
            'pillars'        => [
                'p1' => 'Kondisi Fisik & Permukaan',
                'p2' => 'Fungsi & Kekokohan Struktur',
                'p3' => 'Kebersihan & Higienitas',
                'p4' => 'Kelengkapan Part & Panduan',
            ],
            'pillars_short'  => ['Fisik & Permukaan', 'Fungsi & Struktur', 'Kebersihan', 'Kelengkapan Part'],
            'defect_types'   => ['Goresan / Lecet', 'Retak / Penyok', 'Noda / Karat', 'Bagian Longgar', 'Part Tidak Lengkap', 'Lainnya'],
            'default_defect' => 'Goresan / Lecet',
            'pin_hint'       => 'goresan, retak, karat, bagian longgar, atau part yang kurang',
            'summary_hint'   => 'Contoh: Seluruh fungsi normal, permukaan bersih, kaki meja kokoh, baut lengkap.',
            'dimension_mode' => 'optional',
            'dimension_hint' => 'Opsional: lebar (L) & panjang (P) barang dalam cm',
        ],
        4 => [ // Hobbies & Collectibles
            'key'            => 'hobbies',
            'name'           => 'Hobbies & Collectibles',
            'pillars'        => [
                'p1' => 'Kondisi Fisik, Cat & Detail',
                'p2' => 'Sendi / Mekanisme / Fungsi',
                'p3' => 'Kebersihan & Keutuhan Koleksi',
                'p4' => 'Kelengkapan Box, Part & Sertifikat',
            ],
            'pillars_short'  => ['Fisik, Cat & Detail', 'Sendi & Mekanisme', 'Keutuhan Koleksi', 'Box & Kelengkapan'],
            'defect_types'   => ['Cat Terkelupas / Pudar', 'Sendi / Part Longgar', 'Goresan / Lipatan', 'Box Penyok / Tanpa Box', 'Part Hilang', 'Lainnya'],
            'default_defect' => 'Goresan / Lipatan',
            'pin_hint'       => 'cat terkelupas, sendi longgar, lipatan, atau part yang hilang',
            'summary_hint'   => 'Contoh: Segel box utuh, cat mulus tanpa chipping, seluruh sendi masih kencang, lengkap dengan stand.',
            'dimension_mode' => 'hide',
            'dimension_hint' => '',
        ],
        5 => [ // Sports & Outdoor
            'key'            => 'sports',
            'name'           => 'Sports & Outdoor',
            'pillars'        => [
                'p1' => 'Kondisi Fisik & Material',
                'p2' => 'Kekuatan Struktur & Keamanan Pakai',
                'p3' => 'Kebersihan & Kondisi Bahan',
                'p4' => 'Kelengkapan Part & Aksesoris',
            ],
            'pillars_short'  => ['Fisik & Material', 'Struktur & Keamanan', 'Kebersihan', 'Kelengkapan Part'],
            'defect_types'   => ['Lecet / Baret Pakai', 'Aus / Grip Menipis', 'Jahitan / Lem Terbuka', 'Karat / Oksidasi', 'Pengunci / Pengait Minus', 'Lainnya'],
            'default_defect' => 'Lecet / Baret Pakai',
            'pin_hint'       => 'lecet pemakaian, grip menipis, karat, atau jahitan/lem yang terbuka',
            'summary_hint'   => 'Contoh: Rangka kokoh tanpa retak, grip masih tebal, semua pengunci berfungsi, lengkap dengan tas.',
            'dimension_mode' => 'hide',
            'dimension_hint' => '',
        ],
        6 => [ // Other (Garage Sale umum)
            'key'            => 'other',
            'name'           => 'Other',
            'pillars'        => [
                'p1' => 'Kondisi Fisik & Tampilan',
                'p2' => 'Fungsi & Kelayakan Pakai',
                'p3' => 'Kebersihan Barang',
                'p4' => 'Kelengkapan Box & Aksesoris',
            ],
            'pillars_short'  => ['Fisik & Tampilan', 'Fungsi & Kelayakan', 'Kebersihan', 'Kelengkapan'],
            'defect_types'   => ['Goresan / Lecet', 'Penyok / Retak', 'Noda / Kotoran', 'Bagian Longgar', 'Kelengkapan Kurang', 'Lainnya'],
            'default_defect' => 'Goresan / Lecet',
            'pin_hint'       => 'goresan, penyok, noda, bagian longgar, atau minus lainnya',
            'summary_hint'   => 'Contoh: Berfungsi normal, tampilan bersih, lengkap dengan box dan aksesoris bawaan.',
            'dimension_mode' => 'hide',
            'dimension_hint' => '',
        ],
    ];

    return $rubrics[$categoryId ?? 6] ?? $rubrics[6];
}

/**
 * Counts unread direct messages for the specified user.
 */
function getUnreadMessageCount(PDO $db, int $userId): int {
    try {
        $stmt = $db->prepare('SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = FALSE');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

/**
 * Enforces that the current session belongs to an admin_qc user.
 */
function requireAdminQc(PDO $db, bool $jsonResponse = false): array {
    $user = getCurrentUser($db);

    if (!$user) {
        if ($jsonResponse) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Silakan masuk terlebih dahulu.']);
            exit;
        }
        header('Location: /login.php');
        exit;
    }

    if ($user['role'] !== 'admin_qc') {
        if ($jsonResponse) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Akses ditolak. Fitur ini khusus Admin QC.']);
            exit;
        }
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Akses ditolak. Halaman ini khusus Admin QC.'];
        header('Location: /');
        exit;
    }

    return $user;
}

/**
 * Display labels and CSS classes for consignment & inbound statuses.
 */
function getConsignmentStatusMeta(string $status): array {
    return match ($status) {
        'PENDING_INBOUND' => ['label' => 'Menunggu Inbound', 'class' => 'status-pending'],
        'IN_QC'           => ['label' => 'Proses QC Hub',    'class' => 'status-packed'],
        'LISTED'          => ['label' => 'Tayang (Listed)',  'class' => 'status-delivered'],
        'SOLD'            => ['label' => 'Terjual',          'class' => 'status-paid'],
        'REJECTED'        => ['label' => 'Ditolak QC',       'class' => 'status-cancelled'],
        default           => ['label' => $status,            'class' => 'status-pending'],
    };
}

function getInboundStatusMeta(string $status): array {
    return match ($status) {
        'IN_TRANSIT'      => ['label' => 'Dalam Pengiriman', 'class' => 'status-pending'],
        'RECEIVED_AT_HUB' => ['label' => 'Diterima di Hub',  'class' => 'status-packed'],
        'QC_DONE'         => ['label' => 'QC Selesai',       'class' => 'status-delivered'],
        'RETURNED'        => ['label' => 'Dikembalikan',     'class' => 'status-cancelled'],
        default           => ['label' => $status,            'class' => 'status-pending'],
    };
}

/**
 * Validates and moves an uploaded image into uploads/ (max 10 MB).
 * Supports browser-renderable formats: JPG/JPEG, PNG, WEBP, GIF, AVIF.
 */
function handleProductPhotoUpload(array $file, string $uploadDir, string $prefix = ''): array {
    $uploadErr = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($uploadErr !== UPLOAD_ERR_OK) {
        $msg = match ($uploadErr) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE    => 'Ukuran foto melebihi batas maksimal server (10 MB).',
            UPLOAD_ERR_PARTIAL                           => 'Foto hanya terunggah sebagian. Silakan ulangi.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'Server gagal menyimpan file sementara.',
            UPLOAD_ERR_NO_FILE                           => 'Silakan pilih file foto terlebih dahulu.',
            default                                      => 'Terjadi kesalahan saat mengunggah foto (kode ' . $uploadErr . ').',
        };
        return ['success' => false, 'message' => $msg];
    }

    $maxBytes = 10 * 1024 * 1024; // 10 MB
    if ((int) $file['size'] > $maxBytes) {
        $mb = round(((int) $file['size']) / (1024 * 1024), 1);
        return ['success' => false, 'message' => "Foto maksimal 10 MB (ukuran file Anda: {$mb} MB)."];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = strtolower((string) $finfo->file($file['tmp_name']));
    $mimeExtMap = [
        'image/jpeg'  => 'jpg',
        'image/pjpeg' => 'jpg',
        'image/png'   => 'png',
        'image/x-png' => 'png',
        'image/webp'  => 'webp',
        'image/gif'   => 'gif',
        'image/avif'  => 'avif',
    ];

    if (in_array($mime, ['image/heic', 'image/heif'], true)) {
        return [
            'success' => false,
            'message' => 'Format HEIC belum dapat ditampilkan langsung oleh browser web. Silakan simpan atau ekspor foto sebagai JPG, PNG, atau WEBP.',
        ];
    }

    if (!isset($mimeExtMap[$mime])) {
        return [
            'success' => false,
            'message' => 'Format foto tidak didukung (' . $mime . '). Gunakan JPG, PNG, WEBP, GIF, atau AVIF.',
        ];
    }

    $destDir = rtrim($uploadDir, '/\\') . DIRECTORY_SEPARATOR;
    if (!is_dir($destDir)) {
        @mkdir($destDir, 0777, true);
    }
    if (!is_writable($destDir)) {
        return ['success' => false, 'message' => 'Folder uploads/ belum dapat ditulis oleh server.'];
    }

    $safePrefix = preg_replace('/[^a-z0-9_-]/i', '', $prefix);
    $filename   = ($safePrefix !== '' ? $safePrefix . '_' : '') . bin2hex(random_bytes(12)) . '.' . $mimeExtMap[$mime];
    $destPath   = $destDir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['success' => false, 'message' => 'Gagal memindahkan file foto ke folder uploads/. Silakan coba lagi.'];
    }

    @chmod($destPath, 0644);
    return ['success' => true, 'path' => 'uploads/' . $filename];
}

/**
 * Generates a unique 3-digit payment code (1..999) so static QRIS mutations
 * can be matched unambiguously against active Pending Payment orders.
 */
function generatePaymentUniqueCode(PDO $db, int $baseTotal): int {
    $check = $db->prepare("SELECT 1 FROM orders WHERE status = 'Pending Payment' AND total = ? LIMIT 1");
    for ($i = 0; $i < 25; $i++) {
        $code = random_int(1, 999);
        $check->execute([$baseTotal + $code]);
        if (!$check->fetchColumn()) {
            return $code;
        }
    }
    return random_int(1, 999);
}
