<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized.'
    ]);
    exit;
}

require_once("../../config.php");

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);

    echo json_encode([
        'success' => false,
        'message' => 'Invalid request method.'
    ]);
    exit;
}

$orderRaw = $_POST['order'] ?? '';

if ($orderRaw === '') {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Album order data missing.'
    ]);
    exit;
}

$decoded = is_string($orderRaw)
    ? json_decode($orderRaw, true)
    : $orderRaw;

if (!is_array($decoded) || empty($decoded)) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Invalid album order data.'
    ]);
    exit;
}

try {

    /*
     * Only "All Students" albums are sortable from the main
     * admin gallery index. Personal/Class/Student/Private albums
     * must not be mixed into this order.
     */
    $albumStmt = $conn->query("
        SELECT id
        FROM gallery_albums
        WHERE visibility = 'all'
    ");

    $allowedIds = [];

    while ($row = $albumStmt->fetch(PDO::FETCH_ASSOC)) {
        $allowedIds[(int)$row['id']] = true;
    }

    $clean = [];
    $usedOrders = [];
    $usedIds = [];

    foreach ($decoded as $item) {

        if (!is_array($item)) {
            continue;
        }

        $albumId = (int)($item['id'] ?? 0);
        $displayOrder = (int)($item['display_order'] ?? 0);

        if ($albumId <= 0 || !isset($allowedIds[$albumId])) {
            continue;
        }

        if ($displayOrder < 1) {
            continue;
        }

        if (isset($usedIds[$albumId])) {
            continue;
        }

        if (isset($usedOrders[$displayOrder])) {
            continue;
        }

        $clean[] = [
            'id' => $albumId,
            'display_order' => $displayOrder
        ];

        $usedIds[$albumId] = true;
        $usedOrders[$displayOrder] = true;
    }

    if (!$clean) {
        http_response_code(400);

        echo json_encode([
            'success' => false,
            'message' => 'No valid album order received.'
        ]);
        exit;
    }

    /*
     * Make sure every sortable "All Students" album is represented.
     * Personal/Class/Student/Private albums are intentionally ignored.
     */
    if (count($clean) !== count($allowedIds)) {
        http_response_code(400);

        echo json_encode([
            'success' => false,
            'message' => 'Incomplete album order data.'
        ]);
        exit;
    }

    $conn->beginTransaction();

    /*
     * Temporary negative values prevent collisions while swapping
     * existing display_order values.
     */
    $tempStmt = $conn->prepare("
        UPDATE gallery_albums
        SET display_order = ?
        WHERE id = ?
          AND visibility = 'all'
        LIMIT 1
    ");

    $temporary = -1000000;

    foreach ($clean as $item) {

        $tempStmt->execute([
            $temporary--,
            $item['id']
        ]);
    }

    $saveStmt = $conn->prepare("
        UPDATE gallery_albums
        SET display_order = ?
        WHERE id = ?
          AND visibility = 'all'
        LIMIT 1
    ");

    foreach ($clean as $item) {

        $saveStmt->execute([
            $item['display_order'],
            $item['id']
        ]);
    }

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Album order saved successfully.'
    ]);
    exit;

} catch (Throwable $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    error_log('Gallery Album Order Error: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Album order save failed.'
    ]);
    exit;
}
?>
