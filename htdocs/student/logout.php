<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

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

/*
=========================================================
STUDENT LOGOUT
=========================================================

Manual logout होने पर:

1. Current login_sessions record बंद होगा।
2. Remember Token revoke होगा।
3. Remember Token browser cookie हटेगी।
4. PHP authentication session destroy होगी।
5. Student login.php पर जाएगा।

IMPORTANT:
- Auto activity timeout यहाँ नहीं handle होता।
- यह केवल वास्तविक/manual logout के लिए है।
=========================================================
*/

require_once("../config.php");

date_default_timezone_set('Asia/Kolkata');

try {
    $conn->exec("SET time_zone = '+05:30'");
} catch (Throwable $e) {
    error_log(
        "Student Logout timezone setup error: "
        . $e->getMessage()
    );
}


/*
=========================================================
CURRENT SESSION DETAILS
=========================================================
*/

$studentId = isset($_SESSION['student_id'])
    ? (int)$_SESSION['student_id']
    : 0;

$loginSessionId = isset($_SESSION['session_id'])
    ? (int)$_SESSION['session_id']
    : 0;

$rememberCookieName = 'PJMC_REMEMBER_TOKEN';


/*
=========================================================
GET CURRENT REMEMBER TOKEN HASH
=========================================================

Current browser में जो raw remember token है, वही इस device
का authentication token है. उसी का hash database में खोजकर
पूरे उसी token-chain को revoke किया जाएगा।

इससे heartbeat द्वारा बनाई गई पुरानी activity rows में
same token बचा हो तो भी logout के बाद login.php उसे restore
नहीं कर पाएगा।
=========================================================
*/

$currentRememberHash = '';
$rememberToken = trim((string)($_COOKIE[$rememberCookieName] ?? ''));

if ($rememberToken !== '' && preg_match('/^[a-f0-9]{64}$/i', $rememberToken)) {
    $currentRememberHash = hash('sha256', $rememberToken);
}

/*
 * Cookie उपलब्ध न हो तो current login_sessions row से fallback
 * token hash लिया जाएगा।
 */
if (
    $currentRememberHash === '' &&
    $studentId > 0 &&
    $loginSessionId > 0
) {
    try {
        $tokenStmt = $conn->prepare("
            SELECT remember_token
            FROM login_sessions
            WHERE id = ?
              AND student_id = ?
            LIMIT 1
        ");

        $tokenStmt->execute([
            $loginSessionId,
            $studentId
        ]);

        $tokenRow = $tokenStmt->fetch(PDO::FETCH_ASSOC);

        if ($tokenRow) {
            $currentRememberHash = trim(
                (string)($tokenRow['remember_token'] ?? '')
            );
        }
    } catch (Throwable $e) {
        error_log(
            "Student Logout Token Read Error: "
            . $e->getMessage()
        );
    }
}


/*
=========================================================
SAVE LOGOUT TIME + REVOKE REMEMBER TOKEN
=========================================================
*/

if ($studentId > 0) {
    try {

        /*
         * 1. पहले current activity session को manual logout करें।
         */
        if ($loginSessionId > 0) {
            $stmt = $conn->prepare("
                UPDATE login_sessions
                SET
                    logout_time = NOW(),
                    last_active = NOW()
                WHERE id = ?
                  AND student_id = ?
                  AND logout_time IS NULL
                LIMIT 1
            ");

            $stmt->execute([
                $loginSessionId,
                $studentId
            ]);
        }

        /*
         * 2. Current browser के remember token की सभी copies revoke करें।
         *    Heartbeat/reopen ने उसी token को multiple activity rows में
         *    copy किया हो सकता है।
         */
        if ($currentRememberHash !== '') {
            $revokeStmt = $conn->prepare("
                UPDATE login_sessions
                SET
                    remember_token = NULL,
                    token_created_at = NULL,
                    token_expires_at = NULL
                WHERE student_id = ?
                  AND remember_token = ?
            ");

            $revokeStmt->execute([
                $studentId,
                $currentRememberHash
            ]);
        }

        /* =====================================================
           CLEAR STUDENT FCM TOKEN ON REAL LOGOUT
           =====================================================
           This prevents server-side notifications from being sent
           to a device after the student has logged out. The next
           authenticated login will register the current FCM token
           again through save_fcm_token.php.
           ===================================================== */
        $clearFcmStmt = $conn->prepare("
            UPDATE students
            SET fcm_token = NULL
            WHERE id = ?
            LIMIT 1
        ");
        $clearFcmStmt->execute([
            $studentId
        ]);

    } catch (Throwable $e) {
        error_log(
            "Student Logout Error: "
            . $e->getMessage()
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
            'expires' => time() - 42000,
            'path' => '/',
            'secure' =>
                (!empty($_SERVER['HTTPS'])
                && $_SERVER['HTTPS'] !== 'off'),
            'httponly' => true,
            'samesite' => 'Lax'
        ]
    );

} catch (Throwable $e) {

    error_log(
        "Student Remember Cookie Delete Error: "
        . $e->getMessage()
    );
}


/*
=========================================================
DESTROY PHP SESSION
=========================================================
*/

$_SESSION = [];


/*
=========================================================
REMOVE SESSION COOKIE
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
DESTROY SESSION
=========================================================
*/

session_destroy();


/*
=========================================================
GO TO LOGIN
=========================================================
*/

header("Location: login.php?logout=success");
exit;

?>