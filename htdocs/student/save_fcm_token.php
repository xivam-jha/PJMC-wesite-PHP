<?php
/* =========================================================
   PJMC - SAVE FCM TOKEN
   Student + Admin support without Android app change

   Student:
     session cookie = PJMC_STUDENT_SESSION
     session value  = $_SESSION['student_id']
     token stored   = students.fcm_token

   Admin:
     session cookie = PHPSESSID (existing admin session)
     session value  = $_SESSION['admin_id']
     token stored   = admins.fcm_token

   The Android WebView can keep calling this same endpoint.
   No Android code change is required for token registration.
   ========================================================= */

error_reporting(E_ALL);
ini_set('display_errors', '0');

header('Content-Type: application/json; charset=UTF-8');

require_once('../config.php');

try {

    /* ---------------------------------------------------------
       Decide which existing PHP session belongs to this request.
       Admin pages use the default PHP session in the existing code.
       Student pages use PJMC_STUDENT_SESSION.
       --------------------------------------------------------- */
    $referer = strtolower((string)($_SERVER['HTTP_REFERER'] ?? ''));

    $looksLikeAdminPage =
        strpos($referer, '/admin/') !== false
        || strpos($referer, 'firebase_admin_msg.php') !== false
        || strpos($referer, 'firebase_admin_msg') !== false;

    $hasStudentCookie = isset($_COOKIE['PJMC_STUDENT_SESSION'])
        && trim((string)$_COOKIE['PJMC_STUDENT_SESSION']) !== '';

    $hasAdminCookie = isset($_COOKIE['PHPSESSID'])
        && trim((string)$_COOKIE['PHPSESSID']) !== '';

    /*
     * If the request comes from the Admin panel, use the Admin session.
     * Otherwise prefer the normal Student session when it exists.
     * If no Student session exists but PHPSESSID exists, use Admin.
     */
    $useAdminSession = $looksLikeAdminPage || (!$hasStudentCookie && $hasAdminCookie);

    if (session_status() !== PHP_SESSION_NONE) {
        session_write_close();
    }

    if ($useAdminSession) {
        /* Existing Admin system uses the default PHP session name. */
        session_name('PHPSESSID');
        session_start();
    } else {
        /* Preserve the existing Student session behaviour exactly. */
        session_name('PJMC_STUDENT_SESSION');
        session_set_cookie_params([
            'lifetime' => 2592000,
            'path' => '/',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
        session_start();
    }

    /* ---------------------------------------------------------
       FCM token receive + basic validation
       --------------------------------------------------------- */
    $token = trim((string)($_POST['fcm_token'] ?? ''));

    if ($token === '') {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'FCM token खाली है.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (strlen($token) < 20 || strlen($token) > 4096) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid FCM token.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /* ---------------------------------------------------------
       ADMIN FLOW
       --------------------------------------------------------- */
    if ($useAdminSession) {

        if (empty($_SESSION['admin_id'])) {
            http_response_code(401);
            echo json_encode([
                'success' => false,
                'message' => 'Admin login session नहीं मिली.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $adminId = (int)$_SESSION['admin_id'];

        $checkStmt = $conn->prepare("
            SELECT id
            FROM admins
            WHERE id = ?
            LIMIT 1
        ");
        $checkStmt->execute([$adminId]);

        if (!$checkStmt->fetchColumn()) {
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'message' => 'Admin नहीं मिला.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $updateStmt = $conn->prepare("
            UPDATE admins
            SET fcm_token = ?
            WHERE id = ?
            LIMIT 1
        ");

        $updateStmt->execute([$token, $adminId]);

        echo json_encode([
            'success' => true,
            'message' => 'Admin FCM token successfully saved.',
            'role' => 'admin',
            'admin_id' => $adminId
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /* ---------------------------------------------------------
       STUDENT FLOW
       --------------------------------------------------------- */
    if (empty($_SESSION['student_id'])) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'message' => 'Student login session नहीं मिली.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $studentId = (int)$_SESSION['student_id'];
    $loginSessionId = isset($_SESSION['session_id'])
        ? (int)$_SESSION['session_id']
        : 0;

    /* ---------------------------------------------------------
       VERIFY THAT THIS IS STILL THE CURRENT ACTIVE LOGIN
       ---------------------------------------------------------
       A delayed WebView request from an older device/session must
       never be allowed to restore an old FCM token after logout or
       after a newer login closed the old login_sessions row.
       --------------------------------------------------------- */
    if ($loginSessionId <= 0) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'message' => 'Active student login session नहीं मिली.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $activeSessionStmt = $conn->prepare("
        SELECT id
        FROM login_sessions
        WHERE id = ?
          AND student_id = ?
          AND logout_time IS NULL
        LIMIT 1
    ");
    $activeSessionStmt->execute([
        $loginSessionId,
        $studentId
    ]);

    if (!$activeSessionStmt->fetchColumn()) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'message' => 'यह login session अब active नहीं है.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $checkStmt = $conn->prepare("
        SELECT id
        FROM students
        WHERE id = ?
        LIMIT 1
    ");
    $checkStmt->execute([$studentId]);

    if (!$checkStmt->fetchColumn()) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Student नहीं मिला.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $updateStmt = $conn->prepare("
        UPDATE students
        SET fcm_token = ?
        WHERE id = ?
        LIMIT 1
    ");

    $updateStmt->execute([$token, $studentId]);

    echo json_encode([
        'success' => true,
        'message' => 'FCM token successfully saved.',
        'role' => 'student',
        'student_id' => $studentId
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {

    error_log('FCM token save error: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Server error.'
    ], JSON_UNESCAPED_UNICODE);
}
