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

$album_id = (int)($_POST['album_id'] ?? 0);
$orderRaw = $_POST['order'] ?? '';

if ($album_id <= 0) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Invalid album ID.'
    ]);
    exit;
}

if ($orderRaw === '') {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Photo / Video order data missing.'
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
        'message' => 'Invalid photo / video order data.'
    ]);
    exit;
}

try {

    /*
     * Verify that the album exists.
     */
    $albumStmt = $conn->prepare("
        SELECT id
        FROM gallery_albums
        WHERE id = ?
        LIMIT 1
    ");

    $albumStmt->execute([$album_id]);

    if (!$albumStmt->fetch(PDO::FETCH_ASSOC)) {
        http_response_code(404);

        echo json_encode([
            'success' => false,
            'message' => 'Album not found.'
        ]);
        exit;
    }

    /*
     * Fetch every file that actually belongs to this album.
     */
    $fileStmt = $conn->prepare("
        SELECT id
        FROM gallery_files
        WHERE album_id = ?
        ORDER BY display_order ASC, id ASC
    ");

    $fileStmt->execute([$album_id]);

    $allowedIds = [];

    while ($row = $fileStmt->fetch(PDO::FETCH_ASSOC)) {
        $allowedIds[(int)$row['id']] = true;
    }

    /*
     * Number of existing files must exactly match
     * the number of files received from the sortable list.
     */
    if (count($decoded) !== count($allowedIds)) {
        http_response_code(400);

        echo json_encode([
            'success' => false,
            'message' => 'Incomplete photo / video order data.'
        ]);
        exit;
    }

    $clean = [];
    $usedIds = [];
    $usedOrders = [];

    foreach ($decoded as $item) {

        if (!is_array($item)) {
            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => 'Invalid photo / video order item.'
            ]);
            exit;
        }

        $fileId = (int)($item['id'] ?? 0);
        $displayOrder = (int)($item['display_order'] ?? 0);

        if ($fileId <= 0 || !isset($allowedIds[$fileId])) {
            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => 'Invalid photo / video ID received.'
            ]);
            exit;
        }

        if ($displayOrder < 1) {
            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => 'Invalid serial number received.'
            ]);
            exit;
        }

        if (isset($usedIds[$fileId])) {
            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => 'Duplicate photo / video received.'
            ]);
            exit;
        }

        if (isset($usedOrders[$displayOrder])) {
            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => 'Duplicate serial number received.'
            ]);
            exit;
        }

        $clean[] = [
            'id' => $fileId,
            'display_order' => $displayOrder
        ];

        $usedIds[$fileId] = true;
        $usedOrders[$displayOrder] = true;
    }

    /*
     * Make sure every existing file is represented.
     */
    if (count($usedIds) !== count($allowedIds)) {
        http_response_code(400);

        echo json_encode([
            'success' => false,
            'message' => 'Incomplete photo / video list received.'
        ]);
        exit;
    }

    /*
     * Serial numbers must be exactly 1..N.
     * This keeps the gallery sequence clean after every save.
     */
    $totalFiles = count($allowedIds);

    for ($serial = 1; $serial <= $totalFiles; $serial++) {

        if (!isset($usedOrders[$serial])) {
            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => 'Photo / Video serial numbers must be continuous.'
            ]);
            exit;
        }
    }

    $conn->beginTransaction();

    /*
     * First move all files to temporary negative values so
     * no existing order can collide during re-ordering.
     */
    $tempStmt = $conn->prepare("
        UPDATE gallery_files
        SET display_order = ?
        WHERE id = ?
          AND album_id = ?
        LIMIT 1
    ");

    $temporary = -1000000;

    foreach ($clean as $item) {

        $tempStmt->execute([
            $temporary--,
            $item['id'],
            $album_id
        ]);
    }

    /*
     * Save final serial numbers.
     */
    $saveStmt = $conn->prepare("
        UPDATE gallery_files
        SET display_order = ?
        WHERE id = ?
          AND album_id = ?
        LIMIT 1
    ");

    foreach ($clean as $item) {

        $saveStmt->execute([
            $item['display_order'],
            $item['id'],
            $album_id
        ]);
    }

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Photo / Video order saved successfully.'
    ]);
    exit;

} catch (Throwable $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    error_log('Gallery Media Order Error: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Order save failed.'
    ]);
    exit;
}
?>
