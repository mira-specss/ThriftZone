<?php
/**
 * includes/v2_helpers.php
 * Shared V2 business logic helpers for ThriftZone:
 *   - Asset UID generation & Re-Thrift lineage
 *   - Official Condition Grading calculation (S/A/B/C) & Adaptive QC Rubrics
 *   - Separate QC Lanes (Fast vs Special) & Structured Rejection Reasons
 *   - Tiered Commission (18% / 13% / 9%) & Escrow split payout calculation
 *   - Order Settlement, Eco-Impact benchmark lookup & Eco-Level progression
 *   - Startup Admin KPIs & Item UID lookup
 *   - Session user & Admin QC role guards
 */

if (!defined('TZ_COMMISSION_TIER1_RATE')) {
    define('TZ_COMMISSION_TIER1_RATE', 18.0);
}
if (!defined('TZ_COMMISSION_TIER2_RATE')) {
    define('TZ_COMMISSION_TIER2_RATE', 13.0);
}
if (!defined('TZ_COMMISSION_TIER3_RATE')) {
    define('TZ_COMMISSION_TIER3_RATE', 9.0);
}
if (!defined('TZ_COMMISSION_TIER2_MIN')) {
    define('TZ_COMMISSION_TIER2_MIN', 300000);
}
if (!defined('TZ_COMMISSION_TIER3_MIN')) {
    define('TZ_COMMISSION_TIER3_MIN', 1500001);
}
if (!defined('TZ_DEFAULT_SHIPPING')) {
    define('TZ_DEFAULT_SHIPPING', 10000);
}
if (!defined('TZ_MAX_ITEM_PHOTOS')) {
    define('TZ_MAX_ITEM_PHOTOS', 8);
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
 * Returns the canonical Tiered Commission schedule table for UI display.
 *   - < Rp300.000              => 18% platform / 82% seller
 *   - Rp300.000 - Rp1.500.000  => 13% platform / 87% seller
 *   - > Rp1.500.000            =>  9% platform / 91% seller
 */
function getCommissionTiers(): array {
    return [
        [
            'key'         => 'tier_1',
            'label'       => 'Tier 1 (< Rp300.000)',
            'range_text'  => '< Rp300.000',
            'min_price'   => 0,
            'max_price'   => 299999,
            'rate'        => TZ_COMMISSION_TIER1_RATE,
            'seller_rate' => 82.0,
        ],
        [
            'key'         => 'tier_2',
            'label'       => 'Tier 2 (Rp300.000 – Rp1.500.000)',
            'range_text'  => 'Rp300.000 – Rp1.500.000',
            'min_price'   => TZ_COMMISSION_TIER2_MIN,
            'max_price'   => 1500000,
            'rate'        => TZ_COMMISSION_TIER2_RATE,
            'seller_rate' => 87.0,
        ],
        [
            'key'         => 'tier_3',
            'label'       => 'Tier 3 (> Rp1.500.000)',
            'range_text'  => '> Rp1.500.000',
            'min_price'   => TZ_COMMISSION_TIER3_MIN,
            'max_price'   => null,
            'rate'        => TZ_COMMISSION_TIER3_RATE,
            'seller_rate' => 91.0,
        ],
    ];
}

/**
 * Resolves platform commission percentage for a single item price.
 */
function getCommissionRateForPrice(float $price): float {
    if ($price > 1500000.0) {
        return TZ_COMMISSION_TIER3_RATE;
    }
    if ($price >= 300000.0) {
        return TZ_COMMISSION_TIER2_RATE;
    }
    return TZ_COMMISSION_TIER1_RATE;
}

/**
 * Returns human-readable Indonesian tier label for a given item price.
 */
function getCommissionTierLabel(float $price): string {
    if ($price > 1500000.0) {
        return 'Tier 3 (> Rp1.500.000 · Komisi 9%)';
    }
    if ($price >= 300000.0) {
        return 'Tier 2 (Rp300.000 – Rp1.500.000 · Komisi 13%)';
    }
    return 'Tier 1 (< Rp300.000 · Komisi 18%)';
}

/**
 * Computes tiered platform commission and seller net payout for a line item.
 */
function calculateCommissionSplit(int|float $grossAmount, ?float $commissionRate = null): array {
    $gross      = round((float) $grossAmount, 2);
    $rate       = $commissionRate !== null
        ? round($commissionRate, 2)
        : getCommissionRateForPrice($gross);
    $commission = round($gross * ($rate / 100.0), 2);
    $sellerNet  = round($gross - $commission, 2);

    return [
        'gross_amount'      => $gross,
        'commission_rate'   => $rate,
        'seller_rate'       => round(100.0 - $rate, 2),
        'commission_amount' => $commission,
        'seller_net_amount' => $sellerNet,
        'tier_label'        => getCommissionTierLabel($gross),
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
            'dimension_mode'      => 'show',
            'dimension_hint'      => 'Ukur lebar (lingkar dada / bahu) & panjang pakaian',
            'preflight_checklist' => [],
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
            'pillars_short'       => ['Fisik & Bodi', 'Fungsi & Performa', 'Port & Konektor', 'Kelengkapan'],
            'defect_types'        => ['Baret / Dent Bodi', 'Baut Hilang / Longgar', 'Debu / Oksidasi', 'Port / Pin Minus', 'Layar / Pixel Minus', 'Baterai Menurun', 'Aksesoris Kurang', 'Lainnya'],
            'default_defect'      => 'Baret / Dent Bodi',
            'pin_hint'            => 'baret bodi, baut longgar, port atau pin minus, dan minus fisik lainnya',
            'summary_hint'        => 'Contoh: Lolos POST & stress test 30 menit, semua slot & port berfungsi normal, tanpa pin bengkok.',
            'dimension_mode'      => 'hide',
            'dimension_hint'      => '',
            'preflight_checklist' => [
                'power_post'       => 'Tes Nyala / POST',
                'ports_connectors' => 'Uji Port & Konektor',
                'physical_screws'  => 'Cek Fisik & Kelengkapan Baut',
                'thermal_battery'  => 'Cek Suhu / Performa / Baterai',
            ],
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
            'pillars_short'       => ['Fisik & Permukaan', 'Fungsi & Struktur', 'Kebersihan', 'Kelengkapan Part'],
            'defect_types'        => ['Goresan / Lecet', 'Retak / Penyok', 'Noda / Karat', 'Bagian Longgar', 'Part Tidak Lengkap', 'Lainnya'],
            'default_defect'      => 'Goresan / Lecet',
            'pin_hint'            => 'goresan, retak, karat, bagian longgar, atau part yang kurang',
            'summary_hint'        => 'Contoh: Seluruh fungsi normal, permukaan bersih, kaki meja kokoh, baut lengkap.',
            'dimension_mode'      => 'optional',
            'dimension_hint'      => 'Opsional: lebar (L) & panjang (P) barang dalam cm',
            'preflight_checklist' => [],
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
            'pillars_short'       => ['Fisik, Cat & Detail', 'Sendi & Mekanisme', 'Keutuhan Koleksi', 'Box & Kelengkapan'],
            'defect_types'        => ['Cat Terkelupas / Pudar', 'Sendi / Part Longgar', 'Goresan / Lipatan', 'Box Penyok / Tanpa Box', 'Part Hilang', 'Lainnya'],
            'default_defect'      => 'Goresan / Lipatan',
            'pin_hint'            => 'cat terkelupas, sendi longgar, lipatan, atau part yang hilang',
            'summary_hint'        => 'Contoh: Segel box utuh, cat mulus tanpa chipping, seluruh sendi masih kencang, lengkap dengan stand.',
            'dimension_mode'      => 'hide',
            'dimension_hint'      => '',
            'preflight_checklist' => [],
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
            'pillars_short'       => ['Fisik & Material', 'Struktur & Keamanan', 'Kebersihan', 'Kelengkapan Part'],
            'defect_types'        => ['Lecet / Baret Pakai', 'Aus / Grip Menipis', 'Jahitan / Lem Terbuka', 'Karat / Oksidasi', 'Pengunci / Pengait Minus', 'Lainnya'],
            'default_defect'      => 'Lecet / Baret Pakai',
            'pin_hint'            => 'lecet pemakaian, grip menipis, karat, atau jahitan/lem yang terbuka',
            'summary_hint'        => 'Contoh: Rangka kokoh tanpa retak, grip masih tebal, semua pengunci berfungsi, lengkap dengan tas.',
            'dimension_mode'      => 'hide',
            'dimension_hint'      => '',
            'preflight_checklist' => [],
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
            'pillars_short'       => ['Fisik & Tampilan', 'Fungsi & Kelayakan', 'Kebersihan', 'Kelengkapan'],
            'defect_types'        => ['Goresan / Lecet', 'Penyok / Retak', 'Noda / Kotoran', 'Bagian Longgar', 'Kelengkapan Kurang', 'Lainnya'],
            'default_defect'      => 'Goresan / Lecet',
            'pin_hint'            => 'goresan, penyok, noda, bagian longgar, atau minus lainnya',
            'summary_hint'        => 'Contoh: Berfungsi normal, tampilan bersih, lengkap dengan box dan aksesoris bawaan.',
            'dimension_mode'      => 'hide',
            'dimension_hint'      => '',
            'preflight_checklist' => [],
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

/**
 * QC Lane grouping:
 *   - Jalur Cepat (fast): Fashion (1), Home & Living (3), Other (6)
 *   - Jalur Khusus & Uji Fungsi (special): Electronics & PC (2), Hobbies & Collectibles (4), Sports & Outdoor (5)
 */
function getQcLaneCategoryIds(string $lane): array {
    return match ($lane) {
        'fast'    => [1, 3, 6],
        'special' => [2, 4, 5],
        default   => [1, 2, 3, 4, 5, 6],
    };
}

function getQcLaneMeta(?int $categoryId): array {
    if (in_array((int) $categoryId, getQcLaneCategoryIds('special'), true)) {
        return [
            'lane'        => 'special',
            'label'       => 'Jalur Khusus (Uji Fungsi)',
            'short'       => 'Jalur Khusus',
            'badge_class' => 'badge-lane-special',
            'desc'        => 'Inspeksi mendalam, uji fungsi, & pengecekan keaslian',
        ];
    }
    return [
        'lane'        => 'fast',
        'label'       => 'Jalur Cepat',
        'short'       => 'Jalur Cepat',
        'badge_class' => 'badge-lane-fast',
        'desc'        => 'Inspeksi visual, kebersihan, & grading cepat',
    ];
}

/**
 * Structured QC rejection reason codes (stored in consignment_inbounds.rejection_reason_code).
 */
function getRejectionReasons(): array {
    return [
        'DAMAGED_FUNCTION'     => 'Fungsi Rusak / Mati Total / Gagal Uji',
        'COUNTERFEIT_SUSPECT'  => 'Indikasi Barang Palsu / Tidak Autentik',
        'SEVERE_DEFECT'        => 'Cacat Fisik Berat (Sobek Besar / Retak / Patah)',
        'INCOMPLETE_PARTS'     => 'Komponen / Kelengkapan Utama Tidak Lengkap',
        'MISMATCH_DESCRIPTION' => 'Tidak Sesuai Deskripsi / Foto Seller',
        'OTHER'                => 'Alasan Operasional Lainnya',
    ];
}

function getRejectionReasonLabel(?string $code): string {
    if ($code === null || trim($code) === '') {
        return '';
    }
    $reasons = getRejectionReasons();
    return $reasons[$code] ?? $code;
}

/**
 * Merges checked Electronics & PC pre-flight checklist keys into qc_summary cleanly
 * without duplicating existing checklist headers.
 */
function buildQcSummaryWithChecklist(?int $categoryId, string $summary, array $checkedKeys): string {
    $rubric    = getQcRubric($categoryId);
    $checklist = $rubric['preflight_checklist'] ?? [];
    $cleanNote = trim((string) preg_replace('/^\[Uji Fungsi QC:[^\]]*\]\s*/u', '', trim($summary)));

    if (empty($checklist) || empty($checkedKeys)) {
        return $cleanNote;
    }

    $passedLabels = [];
    foreach ($checklist as $key => $label) {
        if (in_array($key, $checkedKeys, true) || in_array($label, $checkedKeys, true)) {
            $passedLabels[] = $label . ' ✓';
        }
    }

    if (empty($passedLabels)) {
        return $cleanNote;
    }

    $prefix = '[Uji Fungsi QC: ' . implode(', ', $passedLabels) . ']';
    return $cleanNote !== '' ? ($prefix . ' ' . $cleanNote) : $prefix;
}

/**
 * Display metadata for orders.dispute_status.
 */
function getDisputeStatusMeta(?string $status): array {
    return match ($status) {
        'OPEN'             => ['label' => 'Komplain Aktif (Ditinjau QC)',     'class' => 'status-cancelled'],
        'RESOLVED_REFUND'  => ['label' => 'Komplain Disetujui (Refund)',      'class' => 'status-cancelled'],
        'RESOLVED_RELEASE' => ['label' => 'Komplain Selesai (Dana Cair)',     'class' => 'status-delivered'],
        default            => ['label' => 'Tidak Ada Komplain',               'class' => 'status-delivered'],
    };
}

/**
 * Shared atomic order completion & settlement logic.
 * MUST be called inside an active DB transaction after locking the orders row FOR UPDATE.
 * Used by both Buyer "Pesanan Selesai" (action=complete) and Admin dispute release (action=resolve_dispute).
 */
function settleOrderCompletion(PDO $db, int $orderId, int $buyerId): array {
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
            $split = calculateCommissionSplit((int) $oi['price']);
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
            $buyerId,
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
                $buyerId,
            ]);
            $newBuyerPts   = (int) $updUserEco->fetchColumn();
            $buyerNewLevel = calculateEcoLevel($newBuyerPts);
            $updUserLevel->execute([$buyerNewLevel, $buyerId]);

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
            $buyerId,
            (int) $oi['item_id'],
            $orderId,
            $oi['asset_uid'],
        ]);
        if ($insWardrobe->fetchColumn()) {
            $wardrobeAdded++;
        }
    }

    return [
        'payouts_settled'     => count($settledRows),
        'seller_payout_total' => round($totalSellerCredited, 2),
        'wardrobe_added'      => $wardrobeAdded,
        'eco_earned'          => [
            'co2_saved_kg'       => round($buyerTotalCo2, 2),
            'water_saved_liters' => round($buyerTotalWater, 2),
            'points_earned'      => $buyerTotalPoints,
            'new_eco_level'      => $buyerNewLevel,
        ],
    ];
}

/**
 * Resolves a product item detail row by numeric ID or Product Passport asset_uid.
 * Never exposes private seller columns (email, phone, address, bank, wallet, password).
 */
function findItemByIdOrUid(PDO $db, int $itemId = 0, string $assetUid = ''): ?array {
    $baseSql = 'SELECT i.*, c.name AS category_name,
                       u.name AS seller_name, u.avatar AS seller_avatar,
                       u.city AS seller_city, u.eco_level AS seller_eco_level,
                       g.color_score, g.stitching_score, g.stain_score, g.tag_completeness_score,
                       g.total_score, g.assigned_grade, g.actual_width_cm, g.actual_length_cm,
                       g.qc_summary, g.graded_at,
                       qcu.name AS qc_inspector_name
                FROM items i
                JOIN categories c ON c.id = i.category_id
                JOIN users u ON u.id = i.user_id
                LEFT JOIN item_qc_gradings g ON g.item_id = i.id
                LEFT JOIN users qcu ON qcu.id = g.qc_by';

    if ($itemId > 0) {
        $stmt = $db->prepare($baseSql . ' WHERE i.id = ? LIMIT 1');
        $stmt->execute([$itemId]);
        return $stmt->fetch() ?: null;
    }

    $cleanUid = strtoupper(trim($assetUid));
    if ($cleanUid !== '') {
        $stmt = $db->prepare($baseSql . ' WHERE UPPER(i.asset_uid) = ? LIMIT 1');
        $stmt->execute([$cleanUid]);
        return $stmt->fetch() ?: null;
    }

    return null;
}

/**
 * Computes how many whole days a Digital Wardrobe item has been owned.
 */
function getWardrobeOwnershipDays(string $acquiredAt, ?int $nowTs = null): int {
    $acquiredTs = strtotime($acquiredAt);
    if ($acquiredTs === false) {
        return 0;
    }
    $refTs = $nowTs ?? time();
    return max(0, (int) floor(($refTs - $acquiredTs) / 86400));
}

/**
 * Live Startup KPI metrics for Admin Panel (profile.php?tab=admin).
 * 100% division-by-zero safe when tables are empty.
 */
function getStartupAdminKpis(PDO $db): array {
    $kpis = [
        'blended_aov'              => 0.0,
        'valid_orders_count'       => 0,
        'blended_take_rate'        => 0.0,
        'total_gross_gmv'          => 0.0,
        'total_commission'         => 0.0,
        'qc_rejection_rate'        => 0.0,
        'qc_returned_count'        => 0,
        'qc_completed_count'       => 0,
        'rethrift_conversion_rate' => 0.0,
        'rethrift_converted_count' => 0,
        'wardrobe_total_count'     => 0,
    ];

    try {
        // 1. Blended AOV (average subtotal of non-cancelled orders)
        $aovRow = $db->query(
            "SELECT COUNT(*) AS cnt, COALESCE(AVG(subtotal), 0) AS avg_subtotal
             FROM orders
             WHERE status <> 'Cancelled'"
        )->fetch();
        $kpis['valid_orders_count'] = (int) ($aovRow['cnt'] ?? 0);
        $kpis['blended_aov']        = $kpis['valid_orders_count'] > 0
            ? round((float) $aovRow['avg_subtotal'], 2)
            : 0.0;

        // 2. Blended Take Rate (%) = weighted average commission from order_items of valid orders
        $takeRow = $db->query(
            "SELECT COALESCE(SUM(oi.price), 0) AS total_gross,
                    COALESCE(SUM(oi.commission_amount), 0) AS total_commission
             FROM order_items oi
             JOIN orders o ON o.id = oi.order_id
             WHERE o.status <> 'Cancelled'"
        )->fetch();
        $totalGross      = (float) ($takeRow['total_gross'] ?? 0);
        $totalCommission = (float) ($takeRow['total_commission'] ?? 0);
        $kpis['total_gross_gmv']   = round($totalGross, 2);
        $kpis['total_commission']  = round($totalCommission, 2);
        $kpis['blended_take_rate'] = $totalGross > 0
            ? round(($totalCommission / $totalGross) * 100.0, 2)
            : 0.0;

        // 3. QC Rejection Rate (%) = RETURNED / (QC_DONE + RETURNED)
        $qcRow = $db->query(
            "SELECT
                COUNT(*) FILTER (WHERE inbound_status = 'RETURNED') AS returned_cnt,
                COUNT(*) FILTER (WHERE inbound_status IN ('QC_DONE', 'RETURNED')) AS completed_cnt
             FROM consignment_inbounds"
        )->fetch();
        $returnedCnt  = (int) ($qcRow['returned_cnt'] ?? 0);
        $completedCnt = (int) ($qcRow['completed_cnt'] ?? 0);
        $kpis['qc_returned_count']  = $returnedCnt;
        $kpis['qc_completed_count'] = $completedCnt;
        $kpis['qc_rejection_rate']  = $completedCnt > 0
            ? round(($returnedCnt / $completedCnt) * 100.0, 2)
            : 0.0;

        // 4. Re-Thrift Conversion (%) = (RETHRIFT_PENDING + RETHRIFTED) / total wardrobe items
        $rtRow = $db->query(
            "SELECT
                COUNT(*) FILTER (WHERE wardrobe_status IN ('RETHRIFT_PENDING', 'RETHRIFTED')) AS converted_cnt,
                COUNT(*) AS total_cnt
             FROM digital_wardrobe"
        )->fetch();
        $convertedCnt = (int) ($rtRow['converted_cnt'] ?? 0);
        $totalWdCnt   = (int) ($rtRow['total_cnt'] ?? 0);
        $kpis['rethrift_converted_count'] = $convertedCnt;
        $kpis['wardrobe_total_count']     = $totalWdCnt;
        $kpis['rethrift_conversion_rate'] = $totalWdCnt > 0
            ? round(($convertedCnt / $totalWdCnt) * 100.0, 2)
            : 0.0;
    } catch (PDOException $e) {
        // Keep safe zero defaults
    }

    return $kpis;
}

/**
 * Normalizes a PHP $_FILES entry (single file or multi-file `name="photos[]"`)
 * into a clean sequential list of individual file arrays, omitting UPLOAD_ERR_NO_FILE.
 */
function normalizeUploadedFilesArray(?array $fileInput): array {
    if (!is_array($fileInput) || !isset($fileInput['name'])) {
        return [];
    }

    if (!is_array($fileInput['name'])) {
        if ((int) ($fileInput['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [];
        }
        return [$fileInput];
    }

    $normalized = [];
    $count      = count($fileInput['name']);
    for ($i = 0; $i < $count; $i++) {
        $err = (int) ($fileInput['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $normalized[] = [
            'name'     => (string) ($fileInput['name'][$i] ?? ''),
            'type'     => (string) ($fileInput['type'][$i] ?? ''),
            'tmp_name' => (string) ($fileInput['tmp_name'][$i] ?? ''),
            'error'    => $err,
            'size'     => (int) ($fileInput['size'][$i] ?? 0),
        ];
    }

    return $normalized;
}

/**
 * Validates and uploads 1..$maxPhotos product photos atomically.
 * If any photo fails validation, already-moved files in the batch are cleaned up.
 *
 * @return array{success: bool, paths?: string[], message?: string}
 */
function handleMultipleProductPhotoUploads(?array $fileInput, string $uploadDir, int $maxPhotos = TZ_MAX_ITEM_PHOTOS, string $prefix = ''): array {
    $files = normalizeUploadedFilesArray($fileInput);
    if (empty($files)) {
        return [
            'success' => false,
            'message' => 'Minimal 1 foto barang wajib diunggah agar tim QC dapat melakukan inspeksi & Defect Pinpointing.',
        ];
    }

    if (count($files) > $maxPhotos) {
        return [
            'success' => false,
            'message' => "Maksimal {$maxPhotos} foto per barang (Anda memilih " . count($files) . ' foto).',
        ];
    }

    $uploadedPaths = [];
    $destBaseDir   = rtrim($uploadDir, '/\\') . DIRECTORY_SEPARATOR;

    foreach ($files as $idx => $singleFile) {
        $res = handleProductPhotoUpload($singleFile, $uploadDir, $prefix);
        if (!$res['success']) {
            // Roll back any already-uploaded files from this batch
            foreach ($uploadedPaths as $savedRel) {
                $full = $destBaseDir . basename($savedRel);
                if (is_file($full)) {
                    @unlink($full);
                }
            }
            return [
                'success' => false,
                'message' => 'Foto #' . ($idx + 1) . ': ' . ($res['message'] ?? 'Gagal mengunggah foto.'),
            ];
        }
        $uploadedPaths[] = $res['path'];
    }

    return [
        'success' => true,
        'paths'   => $uploadedPaths,
    ];
}

/**
 * Returns the ordered gallery photos for an item (Slide 1 = cover photo).
 * Always falls back cleanly to items.photo if no item_photos rows exist yet.
 */
function getItemPhotos(PDO $db, int $itemId, ?string $fallbackPhoto = null): array {
    try {
        $stmt = $db->prepare(
            'SELECT id, item_id, photo_path, sort_order
             FROM item_photos
             WHERE item_id = ?
             ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute([$itemId]);
        $rows = $stmt->fetchAll();
        if (!empty($rows)) {
            return $rows;
        }
    } catch (PDOException $e) {
        // Fall back cleanly if table not migrated yet
    }

    $fallback = trim((string) ($fallbackPhoto ?? ''));
    if ($fallback !== '') {
        return [[
            'id'         => null,
            'item_id'    => $itemId,
            'photo_path' => $fallback,
            'sort_order' => 0,
        ]];
    }

    return [];
}

/**
 * Ensures item_photos contains at least the primary cover photo from items.photo
 * and returns the primary photo's item_photos.id.
 */
function ensureItemHasPrimaryPhotoRow(PDO $db, int $itemId): ?int {
    $existing = $db->prepare(
        'SELECT id FROM item_photos WHERE item_id = ? ORDER BY sort_order ASC, id ASC LIMIT 1'
    );
    $existing->execute([$itemId]);
    $firstId = $existing->fetchColumn();
    if ($firstId !== false && $firstId !== null) {
        return (int) $firstId;
    }

    $itemStmt = $db->prepare('SELECT photo FROM items WHERE id = ? LIMIT 1');
    $itemStmt->execute([$itemId]);
    $photoPath = trim((string) ($itemStmt->fetchColumn() ?: ''));
    if ($photoPath === '') {
        return null;
    }

    $ins = $db->prepare(
        'INSERT INTO item_photos (item_id, photo_path, sort_order) VALUES (?, ?, 0) RETURNING id'
    );
    $ins->execute([$itemId, $photoPath]);
    return (int) $ins->fetchColumn();
}

/**
 * Re-normalizes sort_order (0..N-1) and keeps items.photo synced to Slide 1.
 */
function syncItemCoverPhoto(PDO $db, int $itemId): ?string {
    $stmt = $db->prepare(
        'SELECT id, photo_path
         FROM item_photos
         WHERE item_id = ?
         ORDER BY sort_order ASC, id ASC'
    );
    $stmt->execute([$itemId]);
    $rows = $stmt->fetchAll();
    if (empty($rows)) {
        return null;
    }

    $updSort = $db->prepare('UPDATE item_photos SET sort_order = ? WHERE id = ?');
    foreach ($rows as $idx => $r) {
        $updSort->execute([$idx, (int) $r['id']]);
    }

    $coverPath = (string) $rows[0]['photo_path'];
    $db->prepare('UPDATE items SET photo = ? WHERE id = ?')->execute([$coverPath, $itemId]);

    return $coverPath;
}
