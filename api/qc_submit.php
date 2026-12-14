<?php
/**
 * api/qc_submit.php – Admin QC Warehouse JSON endpoint.
 * Protected: requires role = 'admin_qc'.
 *
 * Supported POST JSON actions:
 *   1) { action: 'receive', item_id, warehouse_notes? }
 *      -> Marks inbound package RECEIVED_AT_HUB and item IN_QC.
 *   2) { action: 'approve', item_id, color_score, stitching_score, stain_score,
 *        tag_completeness_score, actual_width_cm, actual_length_cm, qc_summary?,
 *        checked_tests?: string[], defect_pins?: [{ coord_x, coord_y, defect_type, severity, description }] }
 *      -> Saves Official Condition Grading (including Electronics pre-flight checklist summary)
 *         + Defect Pins, publishes item (LISTED).
 *   3) { action: 'reject', item_id, rejection_reason_code, warehouse_notes }
 *      -> Validates structured rejection_reason_code, rejects item (REJECTED),
 *         and marks inbound RETURNED.
 */

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/v2_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Metode tidak diizinkan.']);
    exit;
}

try {
    $db    = getDB();
    $admin = requireAdminQc($db, true);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Koneksi database gagal.']);
    exit;
}

// Handle multipart/form-data Studio QC photo upload
if (($_POST['action'] ?? '') === 'upload_photo') {
    $itemId = (int) ($_POST['item_id'] ?? 0);
    if ($itemId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Item tidak valid.']);
        exit;
    }

    try {
        $stmt = $db->prepare('SELECT id, consignment_status, is_sold FROM items WHERE id = ?');
        $stmt->execute([$itemId]);
        $item = $stmt->fetch();

        if (!$item) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Barang tidak ditemukan.']);
            exit;
        }
        if ($item['consignment_status'] === 'SOLD' || (int) $item['is_sold'] === 1) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Barang sudah terjual sehingga foto tidak dapat diubah.']);
            exit;
        }

        $uploadRes = handleProductPhotoUpload($_FILES['photo'] ?? [], __DIR__ . '/../uploads');
        if (!$uploadRes['success']) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => $uploadRes['message']]);
            exit;
        }

        $db->prepare('UPDATE items SET photo = ? WHERE id = ?')
           ->execute([$uploadRes['path'], $itemId]);

        echo json_encode([
            'success' => true,
            'message' => 'Foto Studio QC berhasil diunggah! Anda sekarang bisa menandai Defect Pins pada foto ini.',
            'photo'   => $uploadRes['path'],
        ]);
        exit;
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Gagal menyimpan foto ke database.']);
        exit;
    }
}

$body   = json_decode(file_get_contents('php://input'), true);
if (!is_array($body)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Payload JSON tidak valid.']);
    exit;
}

$action = trim((string) ($body['action'] ?? ''));
$itemId = (int) ($body['item_id'] ?? 0);

if ($itemId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Item tidak valid.']);
    exit;
}

try {
    $db->beginTransaction();

    // Lock the item row
    $stmt = $db->prepare('SELECT id, category_id, title, consignment_status, is_sold FROM items WHERE id = ? FOR UPDATE');
    $stmt->execute([$itemId]);
    $item = $stmt->fetch();

    if (!$item) {
        $db->rollBack();
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Barang tidak ditemukan.']);
        exit;
    }

    if ($item['consignment_status'] === 'SOLD' || (int) $item['is_sold'] === 1) {
        $db->rollBack();
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'Barang sudah terjual dan tidak dapat diubah status QC-nya.']);
        exit;
    }

    // ── ACTION 1: RECEIVE PACKAGE AT HUB ────────────────────
    if ($action === 'receive') {
        if ($item['consignment_status'] !== 'PENDING_INBOUND') {
            $db->rollBack();
            echo json_encode(['success' => false, 'message' => 'Paket ini sudah diterima atau sudah melewati tahap inbound.']);
            exit;
        }

        $notes = trim((string) ($body['warehouse_notes'] ?? ''));

        $db->prepare("UPDATE items SET consignment_status = 'IN_QC' WHERE id = ?")
           ->execute([$itemId]);

        if ($notes !== '') {
            $db->prepare(
                "UPDATE consignment_inbounds
                 SET inbound_status = 'RECEIVED_AT_HUB',
                     received_at = COALESCE(received_at, NOW()),
                     warehouse_notes = ?
                 WHERE item_id = ?"
            )->execute([$notes, $itemId]);
        } else {
            $db->prepare(
                "UPDATE consignment_inbounds
                 SET inbound_status = 'RECEIVED_AT_HUB',
                     received_at = COALESCE(received_at, NOW())
                 WHERE item_id = ?"
            )->execute([$itemId]);
        }

        // Reuse Seller's inbound box/pouch into warehouse recycled packaging pool
        $db->prepare(
            "UPDATE eco_packaging_materials
             SET stock_qty = stock_qty + 1
             WHERE is_active = TRUE AND unit_cost = 0"
        )->execute();

        $db->commit();
        echo json_encode([
            'success'            => true,
            'message'            => 'Paket diterima di Gudang QC (IN_QC). Kemasan bekas inbound masuk ke stok Reused Packaging gudang.',
            'consignment_status' => 'IN_QC',
        ]);
        exit;
    }

    // ── ACTION 2: APPROVE, SAVE GRADING + DEFECT PINS & LIST ──
    if ($action === 'approve') {
        $colorScore     = filter_var($body['color_score'] ?? null, FILTER_VALIDATE_INT);
        $stitchingScore = filter_var($body['stitching_score'] ?? null, FILTER_VALIDATE_INT);
        $stainScore     = filter_var($body['stain_score'] ?? null, FILTER_VALIDATE_INT);
        $tagScore       = filter_var($body['tag_completeness_score'] ?? null, FILTER_VALIDATE_INT);
        $rawWidth       = $body['actual_width_cm'] ?? null;
        $rawLength      = $body['actual_length_cm'] ?? null;
        $actualWidth    = ($rawWidth === null || $rawWidth === '' || (is_numeric($rawWidth) && (float) $rawWidth === 0.0))
            ? null
            : filter_var($rawWidth, FILTER_VALIDATE_FLOAT);
        $actualLength   = ($rawLength === null || $rawLength === '' || (is_numeric($rawLength) && (float) $rawLength === 0.0))
            ? null
            : filter_var($rawLength, FILTER_VALIDATE_FLOAT);
        $qcSummary      = trim((string) ($body['qc_summary'] ?? ''));
        $rawChecked     = is_array($body['checked_tests'] ?? null) ? $body['checked_tests'] : [];
        $checkedTests   = array_values(array_filter(array_map(fn($v) => trim((string) $v), $rawChecked), fn($v) => $v !== ''));
        $qcSummary      = buildQcSummaryWithChecklist((int) $item['category_id'], $qcSummary, $checkedTests);
        $rawPins        = is_array($body['defect_pins'] ?? null) ? $body['defect_pins'] : [];

        foreach (
            [
                'Skor Fisik & Warna' => $colorScore,
                'Skor Struktur'      => $stitchingScore,
                'Skor Kebersihan'    => $stainScore,
                'Skor Kelengkapan'   => $tagScore,
            ] as $label => $scoreVal
        ) {
            if ($scoreVal === false || $scoreVal < 0 || $scoreVal > 25) {
                $db->rollBack();
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => "{$label} harus berupa angka bulat antara 0 sampai 25."]);
                exit;
            }
        }

        if ($actualWidth !== null && ($actualWidth === false || $actualWidth < 0 || $actualWidth > 999.9)) {
            $db->rollBack();
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Lebar aktual (cm) harus antara 0.1 hingga 999.9 cm atau dikosongkan.']);
            exit;
        }
        if ($actualLength !== null && ($actualLength === false || $actualLength < 0 || $actualLength > 999.9)) {
            $db->rollBack();
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Panjang aktual (cm) harus antara 0.1 hingga 999.9 cm atau dikosongkan.']);
            exit;
        }

        // Validate defect pins
        $cleanPins = [];
        foreach ($rawPins as $idx => $pin) {
            if (!is_array($pin)) {
                continue;
            }
            $cx   = filter_var($pin['coord_x'] ?? null, FILTER_VALIDATE_FLOAT);
            $cy   = filter_var($pin['coord_y'] ?? null, FILTER_VALIDATE_FLOAT);
            $type = mb_substr(trim((string) ($pin['defect_type'] ?? '')), 0, 50);
            $sev  = trim((string) ($pin['severity'] ?? 'Minor'));
            $desc = mb_substr(trim((string) ($pin['description'] ?? '')), 0, 255);

            if ($cx === false || $cx < 0 || $cx > 100 || $cy === false || $cy < 0 || $cy > 100) {
                $db->rollBack();
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Koordinat Defect Pin #' . ($idx + 1) . ' harus 0–100%.']);
                exit;
            }
            if ($type === '' || $desc === '') {
                $db->rollBack();
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Jenis cacat dan deskripsi Defect Pin #' . ($idx + 1) . ' wajib diisi.']);
                exit;
            }
            if (!in_array($sev, ['Minor', 'Moderate'], true)) {
                $sev = 'Minor';
            }

            $cleanPins[] = [
                'coord_x'     => round($cx, 2),
                'coord_y'     => round($cy, 2),
                'defect_type' => $type,
                'severity'    => $sev,
                'description' => $desc,
            ];
        }

        // Authoritative server-side grade calculation
        $computedTotal = $colorScore + $stitchingScore + $stainScore + $tagScore;
        $assignedGrade = calculateQcGrade($computedTotal);

        // Upsert Official Condition Grading
        $gradeStmt = $db->prepare(
            'INSERT INTO item_qc_gradings
               (item_id, qc_by, color_score, stitching_score, stain_score, tag_completeness_score,
                assigned_grade, actual_width_cm, actual_length_cm, qc_summary, graded_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
             ON CONFLICT (item_id) DO UPDATE SET
               qc_by                  = EXCLUDED.qc_by,
               color_score            = EXCLUDED.color_score,
               stitching_score        = EXCLUDED.stitching_score,
               stain_score            = EXCLUDED.stain_score,
               tag_completeness_score = EXCLUDED.tag_completeness_score,
               assigned_grade         = EXCLUDED.assigned_grade,
               actual_width_cm        = EXCLUDED.actual_width_cm,
               actual_length_cm       = EXCLUDED.actual_length_cm,
               qc_summary             = EXCLUDED.qc_summary,
               graded_at              = NOW()
             RETURNING total_score, assigned_grade'
        );
        $gradeStmt->execute([
            $itemId,
            (int) $admin['id'],
            $colorScore,
            $stitchingScore,
            $stainScore,
            $tagScore,
            $assignedGrade,
            $actualWidth !== null ? round($actualWidth, 1) : null,
            $actualLength !== null ? round($actualLength, 1) : null,
            $qcSummary !== '' ? $qcSummary : null,
        ]);
        $gradeRow = $gradeStmt->fetch();

        // Replace Defect Pins
        $db->prepare('DELETE FROM item_defect_pins WHERE item_id = ?')->execute([$itemId]);
        if (!empty($cleanPins)) {
            $pinStmt = $db->prepare(
                'INSERT INTO item_defect_pins (item_id, coord_x, coord_y, defect_type, severity, description)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            foreach ($cleanPins as $p) {
                $pinStmt->execute([
                    $itemId,
                    $p['coord_x'],
                    $p['coord_y'],
                    $p['defect_type'],
                    $p['severity'],
                    $p['description'],
                ]);
            }
        }

        // Publish item to catalog (LISTED)
        $db->prepare(
            "UPDATE items
             SET consignment_status = 'LISTED',
                 is_sold = 0,
                 approved_by = ?,
                 approved_at = NOW()
             WHERE id = ?"
        )->execute([(int) $admin['id'], $itemId]);

        // Update consignment inbound ticket if exists
        $db->prepare(
            "UPDATE consignment_inbounds
             SET inbound_status = 'QC_DONE',
                 received_at = COALESCE(received_at, NOW())
             WHERE item_id = ?"
        )->execute([$itemId]);

        // If this item originated from 1-Click Re-Thrift, finalize wardrobe status
        $db->prepare(
            "UPDATE digital_wardrobe
             SET wardrobe_status = 'RETHRIFTED'
             WHERE rethrift_item_id = ? AND wardrobe_status = 'RETHRIFT_PENDING'"
        )->execute([$itemId]);

        $db->commit();

        echo json_encode([
            'success'            => true,
            'message'            => "QC selesai! Barang dipublikasikan ke katalog dengan Grade {$gradeRow['assigned_grade']} (Skor {$gradeRow['total_score']}/100).",
            'total_score'        => (int) $gradeRow['total_score'],
            'assigned_grade'     => $gradeRow['assigned_grade'],
            'pins_count'         => count($cleanPins),
            'consignment_status' => 'LISTED',
        ]);
        exit;
    }

    // ── ACTION 3: REJECT ITEM ───────────────────────────────
    if ($action === 'reject') {
        $reasonCode   = strtoupper(trim((string) ($body['rejection_reason_code'] ?? '')));
        $validReasons = getRejectionReasons();
        if ($reasonCode === '' || !array_key_exists($reasonCode, $validReasons)) {
            $db->rollBack();
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Pilih kode alasan penolakan QC yang valid terlebih dahulu.']);
            exit;
        }

        $notes = trim((string) ($body['warehouse_notes'] ?? ''));
        if (mb_strlen($notes) < 5) {
            $db->rollBack();
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Catatan detail penolakan QC minimal 5 karakter.']);
            exit;
        }

        $db->prepare("UPDATE items SET consignment_status = 'REJECTED', is_sold = 0 WHERE id = ?")
           ->execute([$itemId]);

        $db->prepare(
            "UPDATE consignment_inbounds
             SET inbound_status        = 'RETURNED',
                 received_at           = COALESCE(received_at, NOW()),
                 rejection_reason_code = ?,
                 warehouse_notes       = ?
             WHERE item_id = ?"
        )->execute([$reasonCode, $notes, $itemId]);

        // Revert digital_wardrobe back to OWNED if a Re-Thrift submission was rejected
        $db->prepare(
            "UPDATE digital_wardrobe
             SET wardrobe_status = 'OWNED',
                 rethrift_item_id = NULL
             WHERE rethrift_item_id = ? AND wardrobe_status = 'RETHRIFT_PENDING'"
        )->execute([$itemId]);

        $db->commit();
        echo json_encode([
            'success'               => true,
            'message'               => 'Barang ditolak QC (' . $validReasons[$reasonCode] . ') dan status inbound ditandai untuk dikembalikan ke Seller.',
            'consignment_status'    => 'REJECTED',
            'rejection_reason_code' => $reasonCode,
        ]);
        exit;
    }

    $db->rollBack();
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Aksi QC tidak dikenal.']);
} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan server saat menyimpan data QC.']);
}
