<?php
/**
 * print_passport.php – Printable QR Product Passport Seal Sticker (Admin QC Only).
 * Accessible ONLY to users with role = 'admin_qc' via requireAdminQc().
 * Displays ThriftZone logo, short item title, asset_uid, QC Grade, Cycle #N,
 * zero-waste reused box notice, and a scannable client-side SVG QR Code
 * pointing directly to /item.php?uid=<asset_uid>.
 */

session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/v2_helpers.php';

try {
    $db    = getDB();
    $admin = requireAdminQc($db, false);
} catch (PDOException $e) {
    http_response_code(500);
    die('Database tidak tersedia.');
}

$itemId  = isset($_GET['item_id']) ? (int) $_GET['item_id'] : (isset($_GET['id']) ? (int) $_GET['id'] : 0);
$itemUid = trim((string) ($_GET['uid'] ?? ''));

$item = null;
try {
    $item = findItemByIdOrUid($db, $itemId, $itemUid);
} catch (PDOException $e) {
    $item = null;
}

if (!$item) {
    http_response_code(404);
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Stiker Passport Tidak Ditemukan | ThriftZone</title>
        <link rel="stylesheet" href="/assets/css/style.css">
    </head>
    <body style="padding:40px 16px;">
        <div class="container" style="max-width:520px;text-align:center;">
            <div class="empty-state" style="background:#fff;border-radius:16px;box-shadow:0 4px 16px rgba(0,0,0,.08);">
                <h3>Barang tidak ditemukan</h3>
                <p>Pastikan parameter <code>item_id</code> atau <code>uid</code> valid.</p>
                <a href="/qc_dashboard.php" class="btn btn-primary mt-2">Kembali ke QC Warehouse</a>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$hasGrading = !empty($item['assigned_grade']);
$gradeMeta  = $hasGrading ? getGradeMeta($item['assigned_grade']) : null;
$laneMeta   = getQcLaneMeta((int) $item['category_id']);
$shortTitle = mb_strlen($item['title']) > 46
    ? mb_substr($item['title'], 0, 45) . '…'
    : $item['title'];

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$scheme  = $isHttps ? 'https' : 'http';
$host    = $_SERVER['HTTP_HOST'] ?? 'thriftzone.duckdns.org';
$passportUrl = $scheme . '://' . $host . '/item.php?uid=' . rawurlencode((string) $item['asset_uid']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stiker Segel QR · <?= htmlspecialchars($item['asset_uid']) ?> | ThriftZone</title>
    <link rel="icon" type="image/png" href="/assets/img/logo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Poppins', Arial, sans-serif;
            background: #f1f5f9;
            color: #0f2a43;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 28px 16px;
            gap: 20px;
        }
        .print-toolbar {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            justify-content: center;
            align-items: center;
            background: #fff;
            padding: 12px 18px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(15, 42, 67, .08);
        }
        .tb-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            border-radius: 999px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: none;
        }
        .tb-btn-primary { background: #0d9488; color: #fff; }
        .tb-btn-primary:hover { background: #0f766e; }
        .tb-btn-secondary { background: #e2e8f0; color: #0f2a43; }
        .tb-btn-secondary:hover { background: #cbd5e1; }

        /* Printable Seal Sticker Label (100mm x 60mm compact ratio) */
        .passport-sticker {
            width: 100mm;
            min-height: 60mm;
            background: #fff;
            border: 1.8pt solid #0f2a43;
            border-radius: 4mm;
            padding: 4mm;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 2.5mm;
            box-shadow: 0 8px 28px rgba(15, 42, 67, .12);
        }
        .sticker-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1pt dashed #94a3b8;
            padding-bottom: 2mm;
            gap: 2mm;
        }
        .sticker-brand {
            display: flex;
            align-items: center;
            gap: 2mm;
        }
        .sticker-brand img {
            height: 7mm;
            width: auto;
            object-fit: contain;
        }
        .sticker-brand-sub {
            font-size: 6.5pt;
            font-weight: 700;
            letter-spacing: .5pt;
            text-transform: uppercase;
            color: #0d9488;
        }
        .sticker-cycle-pill {
            font-size: 7.5pt;
            font-weight: 800;
            background: #0f2a43;
            color: #fff;
            padding: 1mm 2.5mm;
            border-radius: 999px;
            white-space: nowrap;
        }
        .sticker-body {
            display: grid;
            grid-template-columns: 1fr 27mm;
            gap: 3mm;
            align-items: center;
        }
        .sticker-title {
            font-size: 9.5pt;
            font-weight: 700;
            line-height: 1.25;
            color: #0f2a43;
            margin-bottom: 1.5mm;
        }
        .sticker-uid {
            font-family: 'Courier New', Courier, monospace;
            font-size: 8.5pt;
            font-weight: 700;
            background: #f1f5f9;
            border: 0.6pt solid #cbd5e1;
            padding: 1mm 2mm;
            border-radius: 1.5mm;
            display: inline-block;
            margin-bottom: 2mm;
            letter-spacing: .3pt;
        }
        .sticker-badges {
            display: flex;
            flex-wrap: wrap;
            gap: 1.5mm;
            align-items: center;
        }
        .sticker-grade {
            font-size: 8pt;
            font-weight: 800;
            padding: 0.8mm 2.5mm;
            border-radius: 1.5mm;
            border: 1pt solid #0f766e;
            background: #ccfbf1;
            color: #0f766e;
        }
        .sticker-lane {
            font-size: 6.5pt;
            font-weight: 600;
            padding: 0.8mm 2mm;
            border-radius: 1.5mm;
            background: #f8fafc;
            border: 0.6pt solid #cbd5e1;
            color: #334155;
        }
        .sticker-qr-box {
            width: 27mm;
            height: 27mm;
            border: 0.8pt solid #cbd5e1;
            border-radius: 2mm;
            padding: 1mm;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #fff;
        }
        .sticker-qr-box svg {
            width: 100%;
            height: 100%;
            display: block;
        }
        .sticker-foot {
            border-top: 1pt solid #e2e8f0;
            padding-top: 1.8mm;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 2mm;
            font-size: 6.5pt;
            color: #334155;
        }
        .sticker-eco {
            font-weight: 700;
            color: #0f766e;
        }
        .screen-meta {
            font-size: 12px;
            color: #475569;
            max-width: 480px;
            text-align: center;
            line-height: 1.5;
        }
        .screen-meta code {
            background: #e2e8f0;
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 11px;
            word-break: break-all;
        }

        @page {
            size: 105mm 65mm;
            margin: 2.5mm;
        }
        @media print {
            body {
                background: #fff;
                padding: 0;
                min-height: auto;
                display: block;
            }
            .no-print {
                display: none !important;
            }
            .passport-sticker {
                box-shadow: none;
                margin: 0;
                break-inside: avoid;
                page-break-inside: avoid;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>

    <div class="print-toolbar no-print">
        <button type="button" class="tb-btn tb-btn-primary" onclick="window.print()">
            <i class="bi bi-printer-fill"></i> Cetak Stiker Segel QR
        </button>
        <a href="/item.php?uid=<?= rawurlencode((string) $item['asset_uid']) ?>" target="_blank" class="tb-btn tb-btn-secondary">
            <i class="bi bi-box-arrow-up-right"></i> Uji Buka Halaman Passport
        </a>
        <a href="/qc_dashboard.php?inspect=<?= (int) $item['id'] ?>" class="tb-btn tb-btn-secondary">
            <i class="bi bi-arrow-left"></i> Kembali ke QC Hub
        </a>
    </div>

    <!-- Printable QR Product Passport Seal Sticker -->
    <article class="passport-sticker" aria-label="Stiker Segel QR Product Passport">
        <header class="sticker-head">
            <div class="sticker-brand">
                <img src="/assets/img/logo.png" alt="ThriftZone">
                <span class="sticker-brand-sub">Official QC Passport</span>
            </div>
            <span class="sticker-cycle-pill">Cycle #<?= (int) ($item['cycle_count'] ?? 1) ?></span>
        </header>

        <div class="sticker-body">
            <div>
                <div class="sticker-title"><?= htmlspecialchars($shortTitle) ?></div>
                <div class="sticker-uid"><?= htmlspecialchars($item['asset_uid']) ?></div>
                <div class="sticker-badges">
                    <span class="sticker-grade">
                        <?php if ($gradeMeta): ?>
                            <?= htmlspecialchars($gradeMeta['short']) ?> &middot; <?= (int) $item['total_score'] ?>/100
                        <?php else: ?>
                            QC Verified
                        <?php endif; ?>
                    </span>
                    <span class="sticker-lane"><?= htmlspecialchars($item['category_name']) ?></span>
                </div>
            </div>
            <div class="sticker-qr-box" id="passportQrContainer" data-qr-url="<?= htmlspecialchars($passportUrl) ?>" aria-label="QR Code Product Passport"></div>
        </div>

        <footer class="sticker-foot">
            <span class="sticker-eco">&#9851; Kemasan Daur Ulang &mdash; Zero-Waste Reused Box</span>
            <span>Scan QR &bull; Garansi 2&times;24j</span>
        </footer>
    </article>

    <div class="screen-meta no-print">
        <strong>URL Tujuan QR Code:</strong><br>
        <code><?= htmlspecialchars($passportUrl) ?></code><br>
        Ukuran cetak stiker: <strong>100 mm &times; 60 mm</strong> (kompatibel printer label termal &amp; kertas stiker A4).
    </div>

    <script>
    /*
     * Pure Vanilla JS ISO/IEC 18004 QR Code SVG Generator (Model 2, Byte Mode, EC Level M, V1..V10)
     * Zero external dependencies — vector-sharp for thermal/laser printing.
     */
    (function () {
        // GF(256) exp & log tables (primitive poly 0x11D)
        const EXP = new Uint8Array(512);
        const LOG = new Uint8Array(256);
        let x = 1;
        for (let i = 0; i < 255; i++) {
            EXP[i] = x;
            LOG[x] = i;
            x <<= 1;
            if (x & 0x100) x ^= 0x11D;
        }
        for (let i = 255; i < 512; i++) EXP[i] = EXP[i - 255];

        function gfMul(a, b) {
            return (a === 0 || b === 0) ? 0 : EXP[LOG[a] + LOG[b]];
        }

        function rsGenerator(ecLen) {
            let poly = [1];
            for (let i = 0; i < ecLen; i++) {
                const next = new Array(poly.length + 1).fill(0);
                const factor = EXP[i];
                for (let j = 0; j < poly.length; j++) {
                    next[j] ^= poly[j];
                    next[j + 1] ^= gfMul(poly[j], factor);
                }
                poly = next;
            }
            return poly;
        }

        function rsRemainder(data, ecLen) {
            const gen = rsGenerator(ecLen);
            const res = new Uint8Array(ecLen);
            for (let i = 0; i < data.length; i++) {
                const factor = data[i] ^ res[0];
                for (let j = 0; j < ecLen - 1; j++) res[j] = res[j + 1];
                res[ecLen - 1] = 0;
                if (factor !== 0) {
                    for (let j = 0; j < ecLen; j++) {
                        res[j] ^= gfMul(gen[j + 1], factor);
                    }
                }
            }
            return res;
        }

        // ISO/IEC 18004 Table 9 for EC Level M (Versions 1..10):
        // [version, dataCodewords, ecPerBlock, [[numBlocks, dataCwInBlock], ...], alignmentCoords]
        const VER_TABLE = [
            null,
            { ver: 1,  dataCw: 16,  ecCw: 10, blocks: [[1, 16]],          align: [] },
            { ver: 2,  dataCw: 28,  ecCw: 16, blocks: [[1, 28]],          align: [6, 18] },
            { ver: 3,  dataCw: 44,  ecCw: 26, blocks: [[1, 44]],          align: [6, 22] },
            { ver: 4,  dataCw: 64,  ecCw: 18, blocks: [[2, 32]],          align: [6, 26] },
            { ver: 5,  dataCw: 86,  ecCw: 24, blocks: [[2, 43]],          align: [6, 30] },
            { ver: 6,  dataCw: 108, ecCw: 16, blocks: [[4, 27]],          align: [6, 34] },
            { ver: 7,  dataCw: 124, ecCw: 18, blocks: [[4, 31]],          align: [6, 22, 38] },
            { ver: 8,  dataCw: 154, ecCw: 22, blocks: [[2, 38], [2, 39]], align: [6, 24, 42] },
            { ver: 9,  dataCw: 182, ecCw: 22, blocks: [[3, 36], [2, 37]], align: [6, 26, 46] },
            { ver: 10, dataCw: 216, ecCw: 26, blocks: [[4, 43], [1, 44]], align: [6, 28, 50] }
        ];

        function bchFormat(ecBits, mask) {
            const data = (ecBits << 3) | mask;
            let rem = data << 10;
            for (let i = 14; i >= 10; i--) {
                if ((rem >>> i) & 1) rem ^= (0x537 << (i - 10));
            }
            return ((data << 10) | rem) ^ 0x5412;
        }

        function bchVersion(ver) {
            let rem = ver << 12;
            for (let i = 17; i >= 12; i--) {
                if ((rem >>> i) & 1) rem ^= (0x1F25 << (i - 12));
            }
            return (ver << 12) | rem;
        }

        function encodeQR(text) {
            const bytes = new TextEncoder().encode(text);
            let spec = null;
            for (let v = 1; v <= 10; v++) {
                const s = VER_TABLE[v];
                const ccBits = v <= 9 ? 8 : 16;
                const availBytes = Math.floor((s.dataCw * 8 - 4 - ccBits) / 8);
                if (bytes.length <= availBytes) {
                    spec = s;
                    break;
                }
            }
            if (!spec) {
                throw new Error('URL terlalu panjang untuk QR V1-V10');
            }

            // 1. Build data bit stream (Byte mode 0100)
            const bits = [];
            function pushBits(val, len) {
                for (let i = len - 1; i >= 0; i--) bits.push((val >>> i) & 1);
            }
            pushBits(0b0100, 4);
            pushBits(bytes.length, spec.ver <= 9 ? 8 : 16);
            for (let i = 0; i < bytes.length; i++) pushBits(bytes[i], 8);

            const totalDataBits = spec.dataCw * 8;
            const termLen = Math.min(4, totalDataBits - bits.length);
            pushBits(0, termLen);
            while (bits.length % 8 !== 0) bits.push(0);

            const dataCws = new Uint8Array(spec.dataCw);
            let cwIdx = 0;
            for (let i = 0; i < bits.length; i += 8) {
                let b = 0;
                for (let k = 0; k < 8; k++) b = (b << 1) | bits[i + k];
                dataCws[cwIdx++] = b;
            }
            const padBytes = [0xEC, 0x11];
            let pIdx = 0;
            while (cwIdx < spec.dataCw) {
                dataCws[cwIdx++] = padBytes[pIdx++ & 1];
            }

            // 2. Split into RS blocks & interleave
            const dataBlocks = [];
            const ecBlocks   = [];
            let offset = 0;
            for (const [count, size] of spec.blocks) {
                for (let b = 0; b < count; b++) {
                    const slice = dataCws.subarray(offset, offset + size);
                    offset += size;
                    dataBlocks.push(slice);
                    ecBlocks.push(rsRemainder(slice, spec.ecCw));
                }
            }

            const finalCws = [];
            const maxDataLen = Math.max(...dataBlocks.map(b => b.length));
            for (let i = 0; i < maxDataLen; i++) {
                for (const blk of dataBlocks) {
                    if (i < blk.length) finalCws.push(blk[i]);
                }
            }
            for (let i = 0; i < spec.ecCw; i++) {
                for (const blk of ecBlocks) finalCws.push(blk[i]);
            }

            // 3. Build matrix & function modules
            const n = 17 + 4 * spec.ver;
            const mat  = Array.from({ length: n }, () => new Uint8Array(n));
            const func = Array.from({ length: n }, () => new Uint8Array(n));

            function setFunc(r, c, dark) {
                if (r < 0 || c < 0 || r >= n || c >= n) return;
                mat[r][c]  = dark ? 1 : 0;
                func[r][c] = 1;
            }

            function drawFinder(top, left) {
                for (let dr = -1; dr <= 7; dr++) {
                    for (let dc = -1; dc <= 7; dc++) {
                        const r = top + dr, c = left + dc;
                        if (r < 0 || c < 0 || r >= n || c >= n) continue;
                        const dist = Math.max(Math.abs(dr - 3), Math.abs(dc - 3));
                        setFunc(r, c, dist !== 2 && dist !== 4);
                    }
                }
            }
            drawFinder(0, 0);
            drawFinder(0, n - 7);
            drawFinder(n - 7, 0);

            // Timing patterns
            for (let i = 8; i < n - 8; i++) {
                setFunc(6, i, i % 2 === 0);
                setFunc(i, 6, i % 2 === 0);
            }

            // Alignment patterns
            const al = spec.align;
            for (let i = 0; i < al.length; i++) {
                for (let j = 0; j < al.length; j++) {
                    const cr = al[i], cc = al[j];
                    if ((cr <= 8 && cc <= 8) || (cr <= 8 && cc >= n - 9) || (cr >= n - 9 && cc <= 8)) continue;
                    for (let dr = -2; dr <= 2; dr++) {
                        for (let dc = -2; dc <= 2; dc++) {
                            const d = Math.max(Math.abs(dr), Math.abs(dc));
                            setFunc(cr + dr, cc + dc, d !== 1);
                        }
                    }
                }
            }

            // Reserve format info + dark module
            for (let i = 0; i <= 8; i++) {
                if (!func[8][i]) setFunc(8, i, false);
                if (!func[i][8]) setFunc(i, 8, false);
            }
            for (let i = n - 8; i < n; i++) {
                setFunc(8, i, false);
                setFunc(i, 8, false);
            }
            setFunc(n - 8, 8, true); // Dark module

            // Version info (V7+)
            if (spec.ver >= 7) {
                const vBits = bchVersion(spec.ver);
                for (let i = 0; i < 18; i++) {
                    const dark = ((vBits >>> i) & 1) === 1;
                    const a = Math.floor(i / 3);
                    const b = n - 11 + (i % 3);
                    setFunc(a, b, dark);
                    setFunc(b, a, dark);
                }
            }

            // 4. Place data bits in zig-zag order
            let bitPtr = 0;
            const totalStreamBits = finalCws.length * 8;
            let upward = true;
            for (let right = n - 1; right >= 1; right -= 2) {
                if (right === 6) right = 5;
                for (let step = 0; step < n; step++) {
                    const r = upward ? (n - 1 - step) : step;
                    for (let colOff = 0; colOff < 2; colOff++) {
                        const c = right - colOff;
                        if (func[r][c]) continue;
                        let bit = 0;
                        if (bitPtr < totalStreamBits) {
                            bit = (finalCws[bitPtr >>> 3] >>> (7 - (bitPtr & 7))) & 1;
                            bitPtr++;
                        }
                        mat[r][c] = bit;
                    }
                }
                upward = !upward;
            }

            // 5. Evaluate 8 masks & pick lowest penalty
            function maskCond(m, r, c) {
                switch (m) {
                    case 0: return (r + c) % 2 === 0;
                    case 1: return r % 2 === 0;
                    case 2: return c % 3 === 0;
                    case 3: return (r + c) % 3 === 0;
                    case 4: return (Math.floor(r / 2) + Math.floor(c / 3)) % 2 === 0;
                    case 5: return ((r * c) % 2 + (r * c) % 3) === 0;
                    case 6: return (((r * c) % 2 + (r * c) % 3) % 2) === 0;
                    case 7: return (((r + c) % 2 + (r * c) % 3) % 2) === 0;
                }
                return false;
            }

            function writeFormat(grid, m) {
                const fmt = bchFormat(0b00, m); // EC Level M = 00
                const coords1 = [
                    [8,0],[8,1],[8,2],[8,3],[8,4],[8,5],[8,7],[8,8],
                    [7,8],[5,8],[4,8],[3,8],[2,8],[1,8],[0,8]
                ];
                const coords2 = [
                    [n-1,8],[n-2,8],[n-3,8],[n-4,8],[n-5,8],[n-6,8],[n-7,8],
                    [8,n-8],[8,n-7],[8,n-6],[8,n-5],[8,n-4],[8,n-3],[8,n-2],[8,n-1]
                ];
                for (let i = 0; i < 15; i++) {
                    const bit = (fmt >>> (14 - i)) & 1;
                    grid[coords1[i][0]][coords1[i][1]] = bit;
                    grid[coords2[i][0]][coords2[i][1]] = bit;
                }
            }

            function penalty(grid) {
                let score = 0;
                // Rule 1: runs of 5+
                for (let r = 0; r < n; r++) {
                    let runH = 1, runV = 1;
                    for (let c = 1; c < n; c++) {
                        if (grid[r][c] === grid[r][c - 1]) {
                            runH++;
                            if (runH === 5) score += 3;
                            else if (runH > 5) score += 1;
                        } else runH = 1;

                        if (grid[c][r] === grid[c - 1][r]) {
                            runV++;
                            if (runV === 5) score += 3;
                            else if (runV > 5) score += 1;
                        } else runV = 1;
                    }
                }
                // Rule 2: 2x2 blocks
                for (let r = 0; r < n - 1; r++) {
                    for (let c = 0; c < n - 1; c++) {
                        const v = grid[r][c];
                        if (v === grid[r][c+1] && v === grid[r+1][c] && v === grid[r+1][c+1]) score += 3;
                    }
                }
                // Rule 4: dark ratio
                let dark = 0;
                for (let r = 0; r < n; r++) for (let c = 0; c < n; c++) dark += grid[r][c];
                const pct = Math.abs((dark * 100 / (n * n)) - 50);
                score += Math.floor(pct / 5) * 10;
                return score;
            }

            let bestGrid = null;
            let bestPen  = Infinity;
            for (let m = 0; m < 8; m++) {
                const cand = mat.map((row, r) => {
                    const copy = new Uint8Array(row);
                    for (let c = 0; c < n; c++) {
                        if (!func[r][c] && maskCond(m, r, c)) copy[c] ^= 1;
                    }
                    return copy;
                });
                writeFormat(cand, m);
                const p = penalty(cand);
                if (p < bestPen) {
                    bestPen  = p;
                    bestGrid = cand;
                }
            }
            return bestGrid;
        }

        function renderQrSvg(container, url) {
            const grid = encodeQR(url);
            const n = grid.length;
            const quiet = 4;
            const vb = n + quiet * 2;
            const rects = [];
            for (let r = 0; r < n; r++) {
                for (let c = 0; c < n; c++) {
                    if (grid[r][c]) {
                        rects.push(`M${c + quiet},${r + quiet}h1v1h-1z`);
                    }
                }
            }
            container.innerHTML =
                `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${vb} ${vb}" shape-rendering="crispEdges" role="img" aria-label="QR Code Product Passport">` +
                `<rect width="${vb}" height="${vb}" fill="#ffffff"/>` +
                `<path d="${rects.join('')}" fill="#0f2a43"/>` +
                `</svg>`;
        }

        const box = document.getElementById('passportQrContainer');
        if (box && box.dataset.qrUrl) {
            renderQrSvg(box, box.dataset.qrUrl);
        }
    })();
    </script>
</body>
</html>
