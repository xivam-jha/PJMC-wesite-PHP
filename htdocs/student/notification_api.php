
<?php

/* =========================================================
   PJMC STUDENT APP
   NATIVE NOTIFICATION API
   InfinityFree + WebView + Firebase Sync
   Version 1.0
========================================================= */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

/* =========================================================
   STUDENT SESSION
========================================================= */

session_name('PJMC_STUDENT_SESSION');
session_start();

/* =========================================================
   JSON RESPONSE
========================================================= */

function notificationResponse($data, $status = 200)
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

/* =========================================================
   VALIDATE HTTPS URL
========================================================= */

function notificationValidUrl($url)
{
    $url = trim((string)$url);

    if ($url === '') {
        return false;
    }

    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }

    $parts = parse_url($url);

    return
        strtolower($parts['scheme'] ?? '') === 'https'
        && !empty($parts['host'])
        && !isset($parts['user'])
        && !isset($parts['pass']);
}

/* =========================================================
   VALIDATE NOTIFICATION BUTTON
========================================================= */

function notificationParseAction($action)
{
    if (!is_array($action)) {
        return null;
    }

    $text = trim((string)($action['text'] ?? ''));
    $url = trim((string)($action['url'] ?? ''));

    if ($text === '' || !notificationValidUrl($url)) {
        return null;
    }

    return [
        'text' => $text,
        'url' => $url
    ];
}

/* =========================================================
   START API
========================================================= */

try {

    require_once __DIR__ . '/../config.php';

    /* =====================================================
       VERIFY STUDENT SESSION
    ===================================================== */

    $studentId = (int)($_SESSION['student_id'] ?? 0);

    $sessionId = (int)($_SESSION['session_id'] ?? 0);

    if ($studentId <= 0 || $sessionId <= 0) {

        notificationResponse([
            'success' => false,
            'code' => 'LOGIN_REQUIRED',
            'message' => 'Student login required.'
        ], 401);
    }

    /* =====================================================
       VERIFY ACTIVE LOGIN SESSION
    ===================================================== */

    $sessionStmt = $conn->prepare("
        SELECT id
        FROM login_sessions
        WHERE id = ?
          AND student_id = ?
          AND logout_time IS NULL
        LIMIT 1
    ");

    $sessionStmt->execute([
        $sessionId,
        $studentId
    ]);

    if (!$sessionStmt->fetchColumn()) {

        notificationResponse([
            'success' => false,
            'code' => 'SESSION_EXPIRED',
            'message' => 'Login session expired.'
        ], 401);
    }

    /* =====================================================
       GET STUDENT DETAILS
    ===================================================== */

    $studentStmt = $conn->prepare("
        SELECT id, class
        FROM students
        WHERE id = ?
        LIMIT 1
    ");

    $studentStmt->execute([$studentId]);

    $student = $studentStmt->fetch(PDO::FETCH_ASSOC);

    if (!$student) {

        notificationResponse([
            'success' => false,
            'code' => 'STUDENT_NOT_FOUND',
            'message' => 'Student not found.'
        ], 404);
    }

    $studentClass = trim(
        (string)($student['class'] ?? '')
    );

    /* =====================================================
       CSRF SECURITY
    ===================================================== */

    if (empty($_SESSION['notification_csrf'])) {

        $_SESSION['notification_csrf'] =
            bin2hex(random_bytes(32));
    }

    $csrfToken = $_SESSION['notification_csrf'];

    session_write_close();

    /* =====================================================
       NOTIFICATION VISIBILITY FILTER

       1. Personal Notification
       2. Class Notification
       3. All Students Notification
       4. Admin Deleted Notification Hidden
       5. Expired Notification Hidden
       6. Last 5 Days History
    ===================================================== */

    $visibilityFilter = "
        (
            n.student_id IS NULL
            OR n.student_id = ?
        )

        AND

        (
            n.class IS NULL
            OR FIND_IN_SET(?, n.class) > 0
        )

        AND n.deleted_at IS NULL

        AND

        (
            n.expires_at IS NULL
            OR n.expires_at > NOW()
        )

        AND n.created_at >=
            DATE_SUB(NOW(), INTERVAL 5 DAY)
    ";

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    /* =====================================================
       POST REQUEST
       READ / UNREAD MANAGEMENT
    ===================================================== */

    if ($method === 'POST') {

        $receivedToken = (string)(
            $_POST['csrf_token'] ?? ''
        );

        if (!hash_equals($csrfToken, $receivedToken)) {

            notificationResponse([
                'success' => false,
                'code' => 'INVALID_CSRF',
                'message' => 'Invalid security token.'
            ], 403);
        }

        $action = trim(
            (string)($_POST['action'] ?? '')
        );

        /* =================================================
           MARK SINGLE NOTIFICATION READ / UNREAD
        ================================================= */

        if (
            $action === 'mark_read'
            || $action === 'mark_unread'
        ) {

            $notificationId = (int)(
                $_POST['notification_id'] ?? 0
            );

            if ($notificationId <= 0) {

                notificationResponse([
                    'success' => false,
                    'message' => 'Invalid notification ID.'
                ], 400);
            }

            /* Verify Notification Ownership */

            $checkStmt = $conn->prepare("
                SELECT n.id
                FROM notifications n
                WHERE n.id = ?
                AND $visibilityFilter
                LIMIT 1
            ");

            $checkStmt->execute([
                $notificationId,
                $studentId,
                $studentClass
            ]);

            if (!$checkStmt->fetchColumn()) {

                notificationResponse([
                    'success' => false,
                    'message' => 'Notification not found.'
                ], 404);
            }

            /* =============================================
               MARK AS READ
            ============================================= */

            if ($action === 'mark_read') {

                $readStmt = $conn->prepare("
                    INSERT INTO notification_reads
                    (
                        notification_id,
                        student_id,
                        read_at
                    )

                    VALUES (?, ?, NOW())

                    ON DUPLICATE KEY UPDATE
                        read_at = notification_reads.read_at
                ");

                $readStmt->execute([
                    $notificationId,
                    $studentId
                ]);

                notificationResponse([
                    'success' => true,
                    'notification_id' => $notificationId,
                    'is_read' => true
                ]);
            }

            /* =============================================
               MARK AS UNREAD
            ============================================= */

            $unreadStmt = $conn->prepare("
                DELETE FROM notification_reads
                WHERE notification_id = ?
                AND student_id = ?
            ");

            $unreadStmt->execute([
                $notificationId,
                $studentId
            ]);

            notificationResponse([
                'success' => true,
                'notification_id' => $notificationId,
                'is_read' => false
            ]);
        }

        /* =================================================
           MARK ALL NOTIFICATIONS AS READ
        ================================================= */

        if ($action === 'mark_all_read') {

            $allReadStmt = $conn->prepare("
                INSERT INTO notification_reads
                (
                    notification_id,
                    student_id,
                    read_at
                )

                SELECT
                    n.id,
                    ?,
                    NOW()

                FROM notifications n

                WHERE $visibilityFilter

                ON DUPLICATE KEY UPDATE
                    read_at = notification_reads.read_at
            ");

            $allReadStmt->execute([
                $studentId,
                $studentId,
                $studentClass
            ]);

            notificationResponse([
                'success' => true,
                'action' => 'mark_all_read',
                'unread_count' => 0
            ]);
        }

        /* INVALID ACTION */

        notificationResponse([
            'success' => false,
            'message' => 'Invalid action.'
        ], 400);
    }

    /* =====================================================
       ONLY GET AND POST REQUEST
    ===================================================== */

    if ($method !== 'GET') {

        header('Allow: GET, POST');

        notificationResponse([
            'success' => false,
            'message' => 'Method not allowed.'
        ], 405);
    }

    /* =====================================================
       FETCH STUDENT NOTIFICATIONS
    ===================================================== */

    $stmt = $conn->prepare("
        SELECT

            n.id,

            n.title,
            n.title_hi,

            n.message,
            n.message_hi,

            n.type,
            n.icon,
            n.link,
            n.image_url,

            n.created_at,
            n.updated_at,
            n.expires_at,

            UNIX_TIMESTAMP(n.created_at)
                AS created_timestamp,

            UNIX_TIMESTAMP(n.updated_at)
                AS updated_timestamp,

            UNIX_TIMESTAMP(n.expires_at)
                AS expires_timestamp,

            CASE
                WHEN r.notification_id IS NULL
                THEN 0
                ELSE 1
            END AS is_read

        FROM notifications n

        LEFT JOIN notification_reads r

            ON r.notification_id = n.id
            AND r.student_id = ?

        WHERE $visibilityFilter

        ORDER BY
            n.created_at DESC,
            n.id DESC
    ");

    $stmt->execute([
        $studentId,
        $studentId,
        $studentClass
    ]);

    $notifications = [];

    $unreadCount = 0;

    /* =====================================================
       PREPARE NOTIFICATION DATA
    ===================================================== */

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

        $isRead = (int)$row['is_read'] === 1;

        if (!$isRead) {
            $unreadCount++;
        }

        /* =================================================
           MULTIPLE ACTION BUTTONS
        ================================================= */

        $actions = [];

        $mainButton = null;

        $rawLink = trim(
            (string)($row['link'] ?? '')
        );

        if ($rawLink !== '') {

            $linkData = json_decode(
                $rawLink,
                true
            );

            if (is_array($linkData)) {

                $rawActions = array_slice(
                    (array)($linkData['actions'] ?? []),
                    0,
                    3
                );

                foreach ($rawActions as $rawAction) {

                    $validAction =
                        notificationParseAction($rawAction);

                    if ($validAction !== null) {

                        $actions[] = $validAction;
                    }
                }

                $mainButton = notificationParseAction(
                    $linkData['main_button'] ?? null
                );

            } elseif (notificationValidUrl($rawLink)) {

                /* OLD NOTIFICATION LINK SUPPORT */

                $mainButton = [
                    'text' => 'View Details',
                    'url' => $rawLink
                ];
            }
        }

        /* =================================================
           NOTIFICATION IMAGE
        ================================================= */

        $imageUrl = trim(
            (string)($row['image_url'] ?? '')
        );

        if (!notificationValidUrl($imageUrl)) {

            $imageUrl = '';
        }

        /* =================================================
           FINAL NOTIFICATION OBJECT
        ================================================= */

        $notifications[] = [

            'id' => (int)$row['id'],

            'title' =>
                (string)$row['title'],

            'title_hi' =>
                (string)($row['title_hi'] ?? ''),

            'message' =>
                (string)$row['message'],

            'message_hi' =>
                (string)($row['message_hi'] ?? ''),

            'type' =>
                (string)($row['type'] ?? 'General'),

            'icon' =>
                (string)($row['icon'] ?? 'fa-bell'),

            'image_url' => $imageUrl,

            'actions' => $actions,

            'main_button' => $mainButton,

            'is_read' => $isRead,

            'created_at' =>
                $row['created_at'],

            'updated_at' =>
                $row['updated_at'],

            'expires_at' =>
                $row['expires_at'],

            'created_timestamp' =>
                (int)$row['created_timestamp'],

            'updated_timestamp' =>
                (int)$row['updated_timestamp'],

            'expires_timestamp' =>
                $row['expires_timestamp'] !== null
                    ? (int)$row['expires_timestamp']
                    : null
        ];
    }

    /* =====================================================
       FINAL SUCCESS RESPONSE
    ===================================================== */

    notificationResponse([

        'success' => true,

        'complete' => true,

        'api_version' => 1,

        'student_id' => $studentId,

        'retention_days' => 5,

        'server_time' => time(),

        'csrf_token' => $csrfToken,

        'total_count' => count($notifications),

        'unread_count' => $unreadCount,

        'notifications' => $notifications
    ]);

} catch (Throwable $e) {

    /* =====================================================
       SERVER ERROR HANDLING
    ===================================================== */

    error_log(
        'PJMC Notification API Error: '
        . $e->getMessage()
    );

    notificationResponse([
        'success' => false,
        'code' => 'SERVER_ERROR',
        'message' => 'Notification server error.'
    ], 500);
}
