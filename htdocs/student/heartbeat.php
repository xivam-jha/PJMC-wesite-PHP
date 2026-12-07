<?php

/*
=========================================================
PJMC STUDENT ERP
Heartbeat API

File:
student/heartbeat.php

Purpose:
हर 60 सेकंड में AJAX से call होकर current activity session
का last_active update करना।

IMPORTANT:
- 30-day student authentication को destroy नहीं किया जाएगा।
- Activity session और authentication को अलग रखा गया है।
- Current activity session अगर 5 मिनट से stale है,
  तो उसे revive नहीं किया जाएगा।
- उसकी जगह नई login_sessions row बनाई जाएगी।
- पुराने stale record का logout_time NULL ही रहेगा,
  ताकि Admin उसे "Auto Logged Out" के रूप में पहचान सके।
- Manual logout के बाद closed session को नया activity session
  नहीं बनाया जाएगा। उस स्थिति में 401 लौटेगा।
- Remember token / password यहाँ raw form में save नहीं किया जाता।
=========================================================
*/

error_reporting(E_ALL);
ini_set('display_errors', '0'); // Keep PHP warnings out of JSON responses.


/*
=========================================================
STUDENT SESSION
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


/*
=========================================================
JSON RESPONSE
=========================================================
*/

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');


/*
=========================================================
LOGIN CHECK
=========================================================
*/

if (empty($_SESSION['student_id'])) {

    http_response_code(401);

    echo json_encode([
        'success' => false,
        'status'  => 'logged_out',
        'message' => 'Student session not found.'
    ]);

    exit;
}


/*
=========================================================
DATABASE
=========================================================
*/

require_once("../config.php");

date_default_timezone_set('Asia/Kolkata');

try {

    $conn->exec("SET time_zone = '+05:30'");

} catch (Throwable $e) {

    error_log(
        "Heartbeat timezone setup error: " .
        $e->getMessage()
    );
}


/*
=========================================================
STUDENT ID
=========================================================
*/

$studentId = (int)$_SESSION['student_id'];

if ($studentId <= 0) {

    http_response_code(401);

    echo json_encode([
        'success' => false,
        'status'  => 'logged_out',
        'message' => 'Invalid student session.'
    ]);

    exit;
}


/*
=========================================================
CURRENT ACTIVITY SESSION ID
=========================================================
*/

$sessionId = 0;

if (!empty($_SESSION['session_id'])) {

    $sessionId = (int)$_SESSION['session_id'];

} elseif (!empty($_SESSION['login_session_id'])) {

    $sessionId = (int)$_SESSION['login_session_id'];
}


/*
=========================================================
SESSION ID CHECK
=========================================================
*/

if ($sessionId <= 0) {

    /*
     * Authentication session मौजूद हो सकती है,
     * लेकिन activity session ID नहीं है।
     * अगली login/session creation flow इसे set करेगी।
     * यहाँ बिना valid existing activity identity के
     * blind session create नहीं करते।
     */
    http_response_code(401);

    echo json_encode([
        'success' => false,
        'status'  => 'logged_out',
        'message' => 'Activity session ID not found.'
    ]);

    exit;
}


/*
=========================================================
ACTIVITY SESSION WINDOW
=========================================================
*/

/*
 * Admin side पर भी 5-minute live window इस्तेमाल हो रही है।
 * इसलिए student heartbeat में भी यही सीमा रखी गई है।
 */
$activityTimeoutSeconds = 5 * 60;

/* =========================================================
   STEP 6 — ACCOUNT / PHOTO RESTRICTION FIELDS
   Called only AFTER heartbeat's activity-session transaction commits.
   Database/ restriction errors never destroy the 30-day login session.

   restrictions_checked=false means "unknown", NOT "unblocked".
   Clients must preserve their previous lock state in that case.
   ========================================================= */
function pjmcHeartbeatRestrictionFields(PDO $conn, int $studentId): array
{
    try {
        require_once __DIR__ . '/restrictions.php'; // Step 2 helper

        if (!function_exists('pjmcGetStudentRestrictions')) {
            throw new RuntimeException('Student restriction helper unavailable.');
        }

        $restrictions = pjmcGetStudentRestrictions($conn, $studentId);

        return [
            'restrictions_checked' => true,
            'account_blocked' => !empty($restrictions['account']['blocked']),
            'photo_blocked' => !empty($restrictions['photo']['blocked']),
            'restrictions' => $restrictions,
        ];

    } catch (Throwable $restrictionError) {
        error_log('PJMC Heartbeat Restriction Check: ' . $restrictionError->getMessage());

        // Activity heartbeat stays online. Never report false/unblocked here.
        return ['restrictions_checked' => false];
    }
}


try {

    /*
    =====================================================
    TRANSACTION
    =====================================================

    एक समय में दो heartbeat requests आने पर भी
    stale session से multiple नई rows बनने की संभावना
    कम करने के लिए current row को lock किया जाता है।
    */

    $conn->beginTransaction();


    /*
    =====================================================
    LOAD CURRENT SESSION
    =====================================================
    */

    $currentStmt = $conn->prepare("
        SELECT
            id,
            student_id,
            login_time,
            last_active,
            logout_time,
            ip_address,
            remember_token,
            token_created_at,
            token_expires_at
        FROM login_sessions
        WHERE id = ?
          AND student_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $currentStmt->execute([
        $sessionId,
        $studentId
    ]);

    $current = $currentStmt->fetch(PDO::FETCH_ASSOC);


    /*
    =====================================================
    CURRENT RECORD NOT FOUND
    =====================================================
    */

    if (!$current) {

        $conn->rollBack();

        http_response_code(401);

        echo json_encode([
            'success' => false,
            'status'  => 'logged_out',
            'message' => 'Activity session no longer exists.'
        ]);

        exit;
    }


    /*
    =====================================================
    MANUAL / REAL LOGOUT CHECK
    =====================================================

    logout_time set है तो यह session explicitly closed है।
    इसे कभी revive नहीं करना है और नया heartbeat session
    भी create नहीं करना है।
    */

    if (!empty($current['logout_time'])) {

        $conn->rollBack();

        http_response_code(401);

        echo json_encode([
            'success' => false,
            'status'  => 'logged_out',
            'message' => 'Activity session has been closed.'
        ]);

        exit;
    }


    /*
    =====================================================
    CALCULATE STALENESS
    =====================================================
    */

    $lastActiveTs = !empty($current['last_active'])
        ? strtotime($current['last_active'])
        : 0;

    $nowTs = time();

    $isStale = (
        $lastActiveTs > 0 &&
        ($nowTs - $lastActiveTs) >= $activityTimeoutSeconds
    );


    /*
    =====================================================
    CURRENT SESSION STILL ACTIVE
    =====================================================
    */

    if (!$isStale) {

        $updateStmt = $conn->prepare("
            UPDATE login_sessions
            SET last_active = NOW()
            WHERE id = ?
              AND student_id = ?
              AND logout_time IS NULL
            LIMIT 1
        ");

        $updateStmt->execute([
            $sessionId,
            $studentId
        ]);

        $conn->commit();

        $onlineResponse = [
            'success'     => true,
            'status'      => 'online',
            'session_id'  => $sessionId,
            'student_id'  => $studentId,
            'last_active' => date('Y-m-d H:i:s')
        ];

        // Transaction is already committed: do not hold a row lock while
        // reading Account/Photo restrictions.
        echo json_encode(
            array_merge($onlineResponse, pjmcHeartbeatRestrictionFields($conn, $studentId)),
            JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );

        exit;
    }


    /*
    =====================================================
    CURRENT SESSION IS STALE
    =====================================================

    IMPORTANT:
    पुरानी row को logout_time से close नहीं करते।

    क्योंकि admin side का existing live rule है:

      logout_time IS NULL
      + last_active पुराना
      = Auto Logged Out

    इसलिए पुराना record history में independently बना रहेगा।

    अब उसी student के लिए NEW activity session बनाया जाएगा।
    */

    $newIpAddress = $_SERVER['REMOTE_ADDR'] ?? null;


    /*
    =====================================================
    CREATE NEW ACTIVITY SESSION
    =====================================================

    Remember-token fields पुराने authenticated session से
    copy किए जाते हैं ताकि 30-day remember mechanism के साथ
    activity session बदलने पर authentication token का relation
    बना रहे।

    Raw remember token यहाँ उपलब्ध नहीं है; database में केवल
    existing hash copy होता है।
    */

    $insertStmt = $conn->prepare("
        INSERT INTO login_sessions
        (
            student_id,
            login_time,
            last_active,
            logout_time,
            ip_address,
            remember_token,
            token_created_at,
            token_expires_at
        )
        VALUES
        (
            ?,
            NOW(),
            NOW(),
            NULL,
            ?,
            ?,
            ?,
            ?
        )
    ");

    $insertStmt->execute([
        $studentId,
        $newIpAddress,
        $current['remember_token'] ?? null,
        $current['token_created_at'] ?? null,
        $current['token_expires_at'] ?? null
    ]);


    /*
    =====================================================
    NEW ACTIVITY SESSION ID
    =====================================================
    */

    $newSessionId = (int)$conn->lastInsertId();


    if ($newSessionId <= 0) {

        throw new RuntimeException(
            'Unable to create new activity session.'
        );
    }


    /*
    =====================================================
    SWITCH CURRENT STUDENT SESSION TO NEW ACTIVITY ID
    =====================================================
    */

    $_SESSION['session_id'] = $newSessionId;

    /*
     * Future-compatible alias भी update रखें।
     */
    $_SESSION['login_session_id'] = $newSessionId;


    $conn->commit();


    /*
    =====================================================
    SUCCESS - NEW ACTIVITY SESSION
    =====================================================
    */

    $onlineResponse = [
        'success'        => true,
        'status'         => 'online',
        'session_id'     => $newSessionId,
        'student_id'     => $studentId,
        'new_session'    => true,
        'previous_session_id' => $sessionId,
        'last_active'    => date('Y-m-d H:i:s')
    ];

    // A stale activity row was replaced successfully. Restriction lookup
    // must not affect the new session or its 30-day authentication.
    echo json_encode(
        array_merge($onlineResponse, pjmcHeartbeatRestrictionFields($conn, $studentId)),
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;


} catch (Throwable $e) {

    /*
    =====================================================
    ROLLBACK
    =====================================================
    */

    if ($conn->inTransaction()) {
        try {
            $conn->rollBack();
        } catch (Throwable $rollbackError) {
            error_log(
                "Heartbeat rollback error: " .
                $rollbackError->getMessage()
            );
        }
    }


    error_log(
        "Student Heartbeat Error: " .
        $e->getMessage()
    );


    /*
    * Database/network problem पर authentication session को
    * destroy नहीं किया जाएगा।
    */
    http_response_code(500);

    echo json_encode([
        'success' => false,
        'status'  => 'server_error',
        'message' => 'Heartbeat update failed.'
    ]);

    exit;
}

?>
