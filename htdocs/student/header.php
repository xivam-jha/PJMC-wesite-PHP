<?php

/*
=========================================================
PJMC STUDENT ERP
Heartbeat API

File:
student/heartbeat.php

Purpose:
हर 30-60 सेकंड में AJAX से call होकर current
login session का last_active update करता है।
=========================================================
*/

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
session_start();
}

header('Content-Type: application/json; charset=UTF-8');

/*
=========================================================
LOGIN CHECK
=========================================================
*/

if (
    !isset($_SESSION['student_id']) ||
    !isset($_SESSION['session_id'])
) {
    http_response_code(401);

    echo json_encode([
        'success' => false,
        'status'  => 'logged_out',
        'message' => 'Student session not found.'
    ]);

    exit;
}

require_once("../config.php");

$studentId = (int)$_SESSION['student_id'];
$sessionId = (int)$_SESSION['session_id'];

/*
=========================================================
UPDATE HEARTBEAT
=========================================================

सिर्फ उसी student की उसी login_sessions row को update
करेंगे जो अभी तक logout नहीं हुई है।
*/

try {

    $stmt = $conn->prepare("
        UPDATE login_sessions
        SET last_active = NOW()
        WHERE id = ?
          AND student_id = ?
          AND logout_time IS NULL
        LIMIT 1
    ");

    $stmt->execute([
        $sessionId,
        $studentId
    ]);

    /*
    =====================================================
    CHECK WHETHER SESSION IS STILL VALID
    =====================================================
    */

    if ($stmt->rowCount() === 0) {

        /*
        Session database में बंद हो चुकी है।
        PHP session भी खत्म कर दें।
        */

        $_SESSION = [];

        if (ini_get("session.use_cookies")) {

            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params["path"],
                $params["domain"],
                $params["secure"],
                $params["httponly"]
            );
        }

        session_destroy();

        http_response_code(401);

        echo json_encode([
            'success' => false,
            'status'  => 'logged_out',
            'message' => 'Login session is no longer active.'
        ]);

        exit;
    }

    /*
    =====================================================
    SUCCESS
    =====================================================
    */

    echo json_encode([
        'success'    => true,
        'status'     => 'online',
        'session_id' => $sessionId,
        'last_active' => date('Y-m-d H:i:s')
    ]);

} catch (Throwable $e) {

    error_log(
        "Student Heartbeat Error: " . $e->getMessage()
    );

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'status'  => 'server_error',
        'message' => 'Heartbeat update failed.'
    ]);
}

?>
