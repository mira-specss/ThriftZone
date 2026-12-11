<?php
/**
 * api/items.php – JSON endpoint for category page filtering (PostgreSQL 15).
 * Only returns items with consignment_status = 'LISTED'.
 * Accepts GET params: category_id, target, subtype, condition, grade, sort
 * Returns: { "items": [...] }
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

try {
    $db = getDB();

    $sql = 'SELECT i.id, i.title, i.price, i.photo, i."condition",
                   i.target, i.subtype, i.is_sold, i.asset_uid, i.cycle_count,
                   c.name AS category_name,
                   g.assigned_grade, g.total_score, g.actual_width_cm, g.actual_length_cm
            FROM items i
            JOIN categories c ON c.id = i.category_id
            LEFT JOIN item_qc_gradings g ON g.item_id = i.id
            WHERE i.category_id = ?
              AND i.consignment_status = \'LISTED\'';

    $params = [(int) ($_GET['category_id'] ?? 1)];

    // Target filter
    if (!empty($_GET['target'])) {
        $validTargets = ['Women', 'Men', 'Unisex', 'Toddler'];
        $targets = array_values(array_intersect(array_filter(explode(',', $_GET['target'])), $validTargets));
        if (!empty($targets)) {
            $in = implode(',', array_fill(0, count($targets), '?'));
            $sql .= " AND i.target IN ($in)";
            $params = array_merge($params, $targets);
        }
    }

    // Subtype filter
    if (!empty($_GET['subtype'])) {
        $subtypes = array_values(array_filter(array_map('trim', explode(',', $_GET['subtype']))));
        if (!empty($subtypes)) {
            $in = implode(',', array_fill(0, count($subtypes), '?'));
            $sql .= " AND i.subtype IN ($in)";
            $params = array_merge($params, $subtypes);
        }
    }

    // Condition filter (PostgreSQL double-quoted "condition")
    if (!empty($_GET['condition'])) {
        $validCond = ['Like new', 'Good', 'Fair'];
        $conditions = array_values(array_intersect(array_filter(explode(',', $_GET['condition'])), $validCond));
        if (!empty($conditions)) {
            $in = implode(',', array_fill(0, count($conditions), '?'));
            $sql .= " AND i.\"condition\" IN ($in)";
            $params = array_merge($params, $conditions);
        }
    }

    // Official QC Grade filter (S / A / B / C)
    if (!empty($_GET['grade'])) {
        $validGrades = ['S', 'A', 'B', 'C'];
        $grades = array_values(array_intersect(array_filter(explode(',', $_GET['grade'])), $validGrades));
        if (!empty($grades)) {
            $in = implode(',', array_fill(0, count($grades), '?'));
            $sql .= " AND g.assigned_grade IN ($in)";
            $params = array_merge($params, $grades);
        }
    }

    // Sort
    $sortMap = [
        'newest'     => 'i.created_at DESC',
        'price_asc'  => 'i.price ASC',
        'price_desc' => 'i.price DESC',
        'grade_best' => 'COALESCE(g.total_score, 0) DESC, i.created_at DESC',
    ];
    $sort = $sortMap[$_GET['sort'] ?? 'newest'] ?? 'i.created_at DESC';

    $sql .= ' ORDER BY ' . $sort . ' LIMIT 100';

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll();

    echo json_encode(['items' => $items], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database error', 'items' => []]);
}
