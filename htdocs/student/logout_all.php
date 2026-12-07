<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

/*
=========================================================
PJMC STUDENT - LOGOUT ALL DEVICES
=========================================================

यह file:
1. Student की सभी login_sessions rows को बंद करेगी।
2. सभी remember tokens revoke करेगी।
3. Current browser का remember cookie हटाएगी।
4. Current PHP authentication session destroy करेगी।
5. अंत में login.php पर भेजेगी।

Auto-timeout इस file में handle नहीं होता।
=========================================================
*/

if (session_status() === PHP_SESSION_NONE) {

    session_name('PJMC_STUDENT_SESSION');

    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

require_once("../config.php");

date_default_timezone_set('Asia/Kolkata');

try {
    $conn->exec("SET time_zone = '+05:30'");
} catch (Throwable $e) {
    error_log("Student Logout All timezone setup error: " . $e->getMessage());
}

$studentId = isset($_SESSION['student_id'])
    ? (int)$_SESSION['student_id']
    : 0;

$rememberCookieName = 'PJMC_REMEMBER_TOKEN';

/*
=========================================================
CLOSE ALL ACTIVITY SESSIONS + REVOKE ALL TOKENS
=========================================================
*/
if ($studentId > 0) {

    try {

        /*
         * जिन sessions को अभी open माना जा रहा है,
         * उन्हें manual logout के रूप में बंद करें।
         *
         * last_active = NOW()
         * केवल active rows को ही update किया जाएगा।
         */
        $stmt = $conn->prepare("
            UPDATE login_sessions
            SET
                logout_time = NOW(),
                last_active = NOW(),
                remember_token = NULL,
                token_created_at = NULL,
                token_expires_at = NULL
            WHERE student_id = ?
              AND logout_time IS NULL
        ");

        $stmt->execute([$studentId]);

        /*
         * पुराने auto/stale records में भी remember token
         * बचा हुआ हो सकता है। उन्हें भी revoke करना जरूरी है,
         * ताकि logout_all के बाद कोई पुराना token restore न हो।
         */
        $tokenStmt = $conn->prepare("
            UPDATE login_sessions
            SET
                remember_token = NULL,
                token_created_at = NULL,
                token_expires_at = NULL
            WHERE student_id = ?
              AND (
                    remember_token IS NOT NULL
                 OR token_created_at IS NOT NULL
                 OR token_expires_at IS NOT NULL
              )
        ");

        $tokenStmt->execute([$studentId]);

    } catch (Throwable $e) {

        error_log(
            "Student Logout All Error: " .
            $e->getMessage()
        );
    }
}

/*
=========================================================
REMOVE REMEMBER TOKEN COOKIE
=========================================================
*/
try {

    setcookie(
        $rememberCookieName,
        '',
        [
            'expires'  => time() - 42000,
            'path'     => '/',
            'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
            'httponly' => true,
            'samesite' => 'Lax'
        ]
    );

} catch (Throwable $e) {

    error_log(
        "Student Logout All Cookie Delete Error: " .
        $e->getMessage()
    );
}

/*
=========================================================
DESTROY PHP SESSION DATA
=========================================================
*/
$_SESSION = [];

/*
=========================================================
REMOVE PHP SESSION COOKIE
=========================================================
*/
if (ini_get("session.use_cookies")) {

    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"] ?? '',
        $params["secure"],
        $params["httponly"]
    );
}

/*
=========================================================
DESTROY PHP SESSION
=========================================================
*/
session_destroy();

/*
=========================================================
GO TO LOGIN PAGE
=========================================================
*/
header("Location: login.php?logout=all");
exit;

?>
