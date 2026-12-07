<?php
session_name('PJMC_STUDENT_SESSION');

/*
 * =========================================================
 * PERSISTENT STUDENT LOGIN SESSION
 * =========================================================
 *
 * App/WebView बंद होने के बाद भी login session restore हो सके।
 * 30 दिन तक Remember Token valid रहेगा।
 *
 * IMPORTANT:
 * - Password कहीं save नहीं किया जा रहा।
 * - Existing login_sessions + Heartbeat (last_active) सुरक्षित रहेगा।
 * - Logout के बाद Remember Token भी revoke किया जाएगा
 *   (logout.php में इसे पूरा करने का काम होगा)।
 */

$rememberCookieName = 'PJMC_REMEMBER_TOKEN';
$rememberDays = 30;
$rememberLifetime = 60 * 60 * 24 * $rememberDays;

session_set_cookie_params([
    'lifetime' => $rememberLifetime,
    'path' => '/',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,
    'samesite' => 'Lax'
]);

session_start();

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once("../config.php");


/*
 * =========================================================
 * 1. EXISTING PHP SESSION
 * =========================================================
 *
 * अगर normal PHP session अभी भी मौजूद है,
 * तो सीधे dashboard पर भेजें।
 *
 * IMPORTANT:
 * `session_id` activity/login record की पहचान है।
 * Activity timeout के बाद भी PHP authentication valid रह सकती है।
 * इसलिए यहां सिर्फ authenticated student की मौजूदगी देखी जाती है।
 */
if (
    !empty($_SESSION['student_id'])
) {

    /*
     * =====================================================
     * VERIFY DB SESSION IS STILL OPEN
     * =====================================================
     *
     * PHP session cookie अभी भी valid हो सकती है, भले ही
     * किसी दूसरे device के login से इस student की
     * login_sessions row DB में बंद हो चुकी हो।
     *
     * सिर्फ $_SESSION पर भरोसा करने से एक infinite loop बनता
     * है: dashboard -> heartbeat 401 -> login.php ->
     * (यहाँ) dashboard -> फिर से 401 ...
     *
     * इसलिए DB में असली स्थिति भी जांचें।
     */

    $sessionStillOpen = false;

    if (!empty($_SESSION['session_id'])) {

        try {

            $checkStmt = $conn->prepare("
                SELECT id
                FROM login_sessions
                WHERE id = ?
                  AND student_id = ?
                  AND logout_time IS NULL
                LIMIT 1
            ");

            $checkStmt->execute([
                (int)$_SESSION['session_id'],
                (int)$_SESSION['student_id']
            ]);

            $sessionStillOpen =
                (bool)$checkStmt->fetch(
                    PDO::FETCH_ASSOC
                );

        } catch (Throwable $e) {

            error_log(
                "Login session validity check failed: "
                . $e->getMessage()
            );

            /*
             * DB check fail होने पर सुरक्षित तरीका यह है कि
             * dashboard पर जाने दें, session खुद ही आगे
             * heartbeat से सही स्थिति में आ जाएगा।
             */
            $sessionStillOpen = true;
        }
    }

    if ($sessionStillOpen) {

        header("Location: dashboard.php");
        exit;
    }

    /*
     * किसी और device पर login होने से यह session बंद हो चुका
     * है। यहां session destroy करके normal login form दिखाएं।
     */
    $_SESSION = [];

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

    session_destroy();

    session_start();
}


/*
 * =========================================================
 * 2. REMEMBER TOKEN AUTHENTICATION RESTORE
 * =========================================================
 *
 * अगर PHP session खत्म हो गया लेकिन Remember Token cookie
 * अभी valid है, तो student को दोबारा password नहीं भरना होगा।
 *
 * IMPORTANT:
 * - Token की validity authentication के लिए है।
 * - पुरानी login_sessions row को कभी revive नहीं किया जाएगा।
 * - अगर पुरानी activity/login row पहले ही auto-timeout/manual
 *   logout हो चुकी है, तो उसी token से एक नई login_sessions row
 *   बनाई जाएगी।
 *
 * इससे:
 *   Authentication = 30 दिन
 *   Activity Session = हर अलग active period की अलग row
 * =========================================================
 */
if (
    empty($_SESSION['student_id']) &&
    !empty($_COOKIE[$rememberCookieName])
) {
    try {

        $rememberToken = trim(
            (string)$_COOKIE[$rememberCookieName]
        );

        /*
         * Token का expected format:
         * 64 hexadecimal characters
         */
        if (
            preg_match(
                '/^[a-f0-9]{64}$/i',
                $rememberToken
            )
        ) {

            $rememberHash = hash(
                'sha256',
                $rememberToken
            );

            /*
             * सबसे हाल की valid token row खोजें।
             *
             * logout_time की condition यहां जानबूझकर नहीं है।
             * कारण:
             * auto-timeout के बाद पुरानी row बंद हो सकती है,
             * लेकिन token अभी भी valid हो सकता है।
             *
             * इससे authentication restore होगा, पुरानी row revive नहीं।
             */
            $restoreStmt = $conn->prepare("
                SELECT
                    ls.id AS old_session_id,
                    ls.student_id,
                    ls.remember_token,
                    ls.token_expires_at,
                    s.student_name,
                    s.admission_no,
                    s.photo
                FROM login_sessions ls
                INNER JOIN students s
                    ON s.id = ls.student_id
                WHERE
                    ls.remember_token = ?
                    AND ls.token_expires_at IS NOT NULL
                    AND ls.token_expires_at >= NOW()
                    AND s.status = 'Active'
                    AND s.approval_status = 'Approved'
                ORDER BY ls.id DESC
                LIMIT 1
            ");

            $restoreStmt->execute([
                $rememberHash
            ]);

            $rememberStudent =
                $restoreStmt->fetch(
                    PDO::FETCH_ASSOC
                );

            if ($rememberStudent) {

                /*
                 * नया PHP session ID बनाएं।
                 */
                session_regenerate_id(true);

                $_SESSION['student_id'] =
                    (int)$rememberStudent['student_id'];

                $_SESSION['student_name'] =
                    $rememberStudent['student_name'];

                $_SESSION['admission_no'] =
                    $rememberStudent['admission_no'];

                /*
                 * =================================================
                 * CREATE A FRESH ACTIVITY / LOGIN SESSION
                 * =================================================
                 *
                 * पुराने session record को reuse/revive नहीं करना।
                 * Student app दोबारा खोल रहा है, इसलिए नया record।
                 *
                 * Same Remember Token का hash नई row में रखा जाता है,
                 * ताकि authentication window लगातार 30 दिन आगे बढ़ सके।
                 */
                $newExpiry = date(
                    'Y-m-d H:i:s',
                    time() + $rememberLifetime
                );

                /* =====================================================
                   SINGLE-DEVICE LOGIN ENFORCEMENT
                   =====================================================
                   किसी और device पर पुराने open sessions को बंद करें
                   ताकि एक समय में सिर्फ एक ही device active रहे।
                   ===================================================== */
                $closeOldStmt = $conn->prepare("
                    UPDATE login_sessions
                    SET
                        logout_time = NOW(),
                        remember_token = NULL,
                        token_created_at = NULL,
                        token_expires_at = NULL
                    WHERE student_id = ?
                      AND logout_time IS NULL
                ");

                $closeOldStmt->execute([
                    (int)$rememberStudent['student_id']
                ]);

                /* =====================================================
                   RESET CURRENT STUDENT FCM BINDING
                   =====================================================
                   A new login activity gets a fresh server-side FCM
                   binding. The actual Firebase token may stay the same
                   on the same device; Firebase does not guarantee a
                   brand-new token on every login. The old saved token is
                   removed first so notifications cannot target a stale
                   login/device while the new session is being registered.
                   ===================================================== */
                $clearFcmStmt = $conn->prepare("
                    UPDATE students
                    SET fcm_token = NULL
                    WHERE id = ?
                    LIMIT 1
                ");
                $clearFcmStmt->execute([
                    (int)$rememberStudent['student_id']
                ]);

                $ipAddress =
                    $_SERVER['REMOTE_ADDR']
                    ?? null;

                $newSessionStmt = $conn->prepare("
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
                        NOW(),
                        ?
                    )
                ");

                $newSessionStmt->execute([
                    (int)$rememberStudent['student_id'],
                    $ipAddress,
                    $rememberHash,
                    $newExpiry
                ]);

                /*
                 * नई activity/login session ID को PHP session में रखें।
                 */
                $_SESSION['session_id'] =
                    (int)$conn->lastInsertId();

                // Fresh activity/login: force the Suvichar popup on the next dashboard load.
                $_SESSION['suvichar_force_show_once'] = true;

                /*
                 * Remember cookie को भी 30 दिन आगे बढ़ाएं।
                 *
                 * Raw token वही रहता है; database में केवल hash रहता है।
                 */
                setcookie(
                    $rememberCookieName,
                    $rememberToken,
                    [
                        'expires' =>
                            time() + $rememberLifetime,
                        'path' => '/',
                        'secure' =>
                            (!empty($_SERVER['HTTPS'])
                            && $_SERVER['HTTPS'] !== 'off'),
                        'httponly' => true,
                        'samesite' => 'Lax'
                    ]
                );

                header("Location: dashboard.php");
                exit;
            }
        }

    } catch (Throwable $e) {

        /*
         * Token restore fail होने पर normal login page खुलेगा।
         * App crash नहीं होगा।
         */
        error_log(
            "Student remember-token restore failed: "
            . $e->getMessage()
        );
    }
}


/*
 * =========================================================
 * LOGIN VARIABLES
 * =========================================================
 */

$error = "";
$error_key = "";

/* Login animation state — authentication logic above remains unchanged. */
$login_success = false;
$success_student_name = "";


if (isset($_POST['login']))
{
    $mobile = trim(
        $_POST['mobile'] ?? ''
    );

    $password =
        $_POST['password'] ?? '';


    $stmt = $conn->prepare("
        SELECT * FROM students
        WHERE mobile = ?
        LIMIT 1
    ");

    $stmt->execute([
        $mobile
    ]);


    if ($stmt->rowCount() == 1)
    {
        $student =
            $stmt->fetch(
                PDO::FETCH_ASSOC
            );


        if ($student['status'] != "Active")
        {
            $error_key = "inactive";
        }

        elseif (
            $student['approval_status'] != "Approved"
        )
        {
            $error_key = "pending";
        }

        elseif (
            $password == $student['password']
        )
        {
            /*
             * =====================================================
             * CREATE LOGIN SESSION
             * =====================================================
             */

            try {

                /*
                 * Old browser/session को reuse न होने दें।
                 */
                session_regenerate_id(true);


                $_SESSION['student_id'] =
                    (int)$student['id'];

                $_SESSION['student_name'] =
                    $student['student_name'];

                $_SESSION['admission_no'] =
                    $student['admission_no'];

                $_SESSION['student_photo'] =
                    $student['photo'] ?? '';


                /*
                 * =================================================
                 * CREATE REMEMBER TOKEN
                 * =================================================
                 *
                 * Password save नहीं होगा।
                 *
                 * Cookie में raw random token रहेगा।
                 * Database में सिर्फ उसका SHA-256 hash रहेगा।
                 */
                $rememberToken =
                    bin2hex(
                        random_bytes(32)
                    );

                $rememberHash =
                    hash(
                        'sha256',
                        $rememberToken
                    );

                $tokenCreatedAt =
                    date('Y-m-d H:i:s');

                $tokenExpiresAt =
                    date(
                        'Y-m-d H:i:s',
                        time() + $rememberLifetime
                    );

                /* =====================================================
                   SINGLE-DEVICE LOGIN ENFORCEMENT
                   =====================================================
                   किसी और device पर पुराने open sessions को बंद करें
                   ताकि एक समय में सिर्फ एक ही device active रहे।
                   ===================================================== */
                $closeOldStmt = $conn->prepare("
                    UPDATE login_sessions
                    SET
                        logout_time = NOW(),
                        remember_token = NULL,
                        token_created_at = NULL,
                        token_expires_at = NULL
                    WHERE student_id = ?
                      AND logout_time IS NULL
                ");

                $closeOldStmt->execute([
                    (int)$student['id']
                ]);

                /* =====================================================
                   RESET CURRENT STUDENT FCM BINDING
                   =====================================================
                   The notification token is re-bound only after the
                   current authenticated session calls save_fcm_token.php.
                   Clearing it here prevents an older login/device token
                   from receiving notifications after a new login.
                   ===================================================== */
                $clearFcmStmt = $conn->prepare("
                    UPDATE students
                    SET fcm_token = NULL
                    WHERE id = ?
                    LIMIT 1
                ");
                $clearFcmStmt->execute([
                    (int)$student['id']
                ]);


                /*
                 * Student का नया login_sessions record
                 *
                 * Existing heartbeat fields:
                 * login_time
                 * last_active
                 * logout_time
                 *
                 * बिल्कुल वैसे ही रखे गए हैं।
                 */
                $ipAddress =
                    $_SERVER['REMOTE_ADDR']
                    ?? null;


                $sessionStmt = $conn->prepare("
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


                $sessionStmt->execute([
                    (int)$student['id'],
                    $ipAddress,
                    $rememberHash,
                    $tokenCreatedAt,
                    $tokenExpiresAt
                ]);


                /*
                 * Database की नई session ID PHP session में रखें।
                 */
                $_SESSION['session_id'] =
                    (int)$conn->lastInsertId();

                // Fresh successful login: force the Suvichar popup on the next dashboard load.
                $_SESSION['suvichar_force_show_once'] = true;


                /*
                 * =================================================
                 * REMEMBER COOKIE
                 * =================================================
                 */
                setcookie(
                    $rememberCookieName,
                    $rememberToken,
                    [
                        'expires' =>
                            time() + $rememberLifetime,
                        'path' => '/',
                        'secure' =>
                            (!empty($_SERVER['HTTPS'])
                            && $_SERVER['HTTPS'] !== 'off'),
                        'httponly' => true,
                        'samesite' => 'Lax'
                    ]
                );


                /*
                 * Keep the authenticated session exactly as created above.
                 * Instead of redirecting immediately, render a very short
                 * animated success screen and then move to dashboard.php.
                 */
                $login_success = true;
                $success_student_name = (string)$student['student_name'];

            } catch (Throwable $e) {

                error_log(
                    "Student login_sessions insert failed: "
                    . $e->getMessage()
                );

                $error_key = "login_error";
            }
        }
        else
        {
            $error_key = "wrong_password";
        }
    }
    else
    {
        $error_key = "not_registered";
    }
}
?>

<!DOCTYPE html>
<html lang="hi">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0, maximum-scale=1.0">

<title>Student Login - PJMC</title>

<link rel="manifest" href="manifest.json">

<meta name="theme-color" content="#1B2A4A">

<meta
    name="apple-mobile-web-app-capable"
    content="yes">

<meta
    name="apple-mobile-web-app-status-bar-style"
    content="default">

<meta
    name="apple-mobile-web-app-title"
    content="Pawan Jha Mathematics Classes">

<link rel="preconnect" href="https://fonts.googleapis.com">

<link
    href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap"
    rel="stylesheet">


<style>

/* =========================================================
   COLORS
   ========================================================= */

:root{

    --navy:#1B2A4A;
    --navy-2:#2C4270;

    --gold:#C9A227;
    --gold-light:#E4C664;

    --teal:#1F6F5C;
    --teal-2:#2C9178;

    --copper:#A65C32;

    --paper:#FAF7F0;

    --ink:#221C16;
    --ink-soft:#6B6258;

    --line:#E3DCC9;

    --green:#2F7A55;

    --input:#F4EFE4;
}


/* =========================================================
   RESET
   ========================================================= */

*{
    margin:0;
    padding:0;
    box-sizing:border-box;
}


html{
    min-height:100%;
}


body{

    margin:0;

    min-height:100vh;

    background:#E9E5D8;

    font-family:'Inter',sans-serif;

    display:flex;

    justify-content:center;

    color:var(--ink);
}


/* =========================================================
   MAIN CONTAINER
   ========================================================= */

.phone{

    width:100%;

    max-width:420px;

    min-height:100vh;

    background:var(--paper);

    position:relative;

    overflow:hidden;
}


/* =========================================================
   HEADER
   ========================================================= */

.header{

    position:relative;

    padding:10px 20px 10px;

    background:

        repeating-linear-gradient(
            0deg,
            transparent,
            transparent 27px,
            rgba(201,162,39,0.09) 28px
        ),

        repeating-linear-gradient(
            90deg,
            transparent,
            transparent 27px,
            rgba(201,162,39,0.09) 28px
        ),

        radial-gradient(
            ellipse at top,
            var(--navy-2) 0%,
            var(--navy) 65%
        );

    border-radius:
        0 0 46% 46% /
        0 0 12% 12%;

    color:#fff;
}


.header::before{

    content:"";

    position:absolute;

    width:170px;
    height:170px;

    border-radius:50%;

    background:rgba(255,255,255,0.035);

    top:-90px;
    left:-80px;

    pointer-events:none;
}


.header::after{

    content:"";

    position:absolute;

    width:180px;
    height:180px;

    border-radius:50%;

    background:rgba(201,162,39,0.055);

    bottom:-120px;
    right:-70px;

    pointer-events:none;
}


/* =========================================================
   LANGUAGE SELECTOR
   ========================================================= */

.language-select-wrap{

    position:absolute;

    top:20px;
    right:20px;

    z-index:100;

    width:150px;
}


.language-select{

    width:100%;
    height:38px;

    padding:0 12px 0 15px;

    border:none;
    outline:none;

    border-radius:50px;

    background:rgba(255,255,255,0.94);

    color:var(--navy);

    font-family:'Inter',sans-serif;

    font-size:13px;

    font-weight:600;

    letter-spacing:.02em;

    cursor:pointer;

    display:flex;

    align-items:center;

    justify-content:space-between;

    box-shadow:
        0 2px 8px rgba(0,0,0,0.12);
}


.language-arrow{

    font-size:19px;

    line-height:1;

    color:var(--navy);

    transition:transform .2s ease;
}


.language-select.open .language-arrow{

    transform:rotate(180deg);
}


.language-menu{

    display:none;

    position:absolute;

    top:44px;
    left:0;

    width:100%;

    padding:5px;

    border-radius:14px;

    background:#fff;

    box-shadow:
        0 5px 16px rgba(0,0,0,0.14);
}


.language-menu.show{

    display:block;

    animation:languageMenuIn .16s ease;
}


.language-option{

    width:100%;

    height:34px;

    border:0;

    border-radius:9px;

    background:transparent;

    color:var(--ink-soft);

    text-align:left;

    padding:0 10px;

    font-family:'Inter',sans-serif;

    font-size:13px;

    font-weight:600;

    cursor:pointer;
}


.language-option:hover,
.language-option.active{

    color:var(--navy);

    background:#F4EFE4;
}


@keyframes languageMenuIn{

    from{
        opacity:0;
        transform:translateY(-4px) scale(.98);
    }

    to{
        opacity:1;
        transform:translateY(0) scale(1);
    }
}


/* =========================================================
   LOGO
   ========================================================= */

.logo-circle{

    width:76px;
    height:76px;

    margin:5px auto 14px;

    border-radius:50%;

    background:#fff;

    border:none;

    display:flex;

    align-items:center;

    justify-content:center;

    position:relative;

    box-shadow:
        0 6px 18px rgba(0,0,0,0.18);

    font-size:31px;

    z-index:2;
}


/* =========================================================
   HEADER TEXT
   ========================================================= */

.header-title{

    position:relative;

    z-index:2;

    font-family:'Playfair Display',serif;

    font-weight:700;

    font-size:20px;

    color:#F5F0E0;

    text-align:center;

    margin:0 0 4px;

    letter-spacing:.01em;

    line-height:1.25;
}


.header-sub{

    position:relative;

    z-index:2;

    text-align:center;

    color:var(--gold-light);

    font-size:11.5px;

    letter-spacing:.05em;

    margin:0;

    opacity:.9;

    line-height:1.4;
}


/* =========================================================
   BODY
   ========================================================= */

.body-content{

    padding:8px 20px 20px;

    position:relative;
}


/* =========================================================
   WELCOME BOX
   ========================================================= */

.greeting-box{

    background:#fff;

    border:none;

    border-radius:18px;

    padding:16px 20px;

    margin-bottom:20px;

    box-shadow:
        0 4px 16px rgba(92,26,31,0.08);

    text-align:center;
}


.greeting-title{

    font-family:'Playfair Display',serif;

    font-size:17px;

    color:var(--navy);

    margin:0 0 4px;

    font-weight:700;
}


.greeting-sub{

    font-size:12.5px;

    color:var(--ink-soft);

    line-height:1.45;

    margin:0;
}


/* =========================================================
   ERROR
   ========================================================= */

.error{

    background:#FFF3EE;

    color:var(--copper);

    border:
        1px solid rgba(166,92,50,.20);

    border-radius:14px;

    padding:11px 13px;

    margin:-5px 0 15px;

    text-align:center;

    font-size:12px;

    font-weight:600;

    line-height:1.4;
}


/* =========================================================
   FIELD LABEL
   ========================================================= */

.field-label{

    display:flex;

    justify-content:space-between;

    align-items:center;

    font-size:12px;

    font-weight:600;

    letter-spacing:.05em;

    text-transform:uppercase;

    color:var(--ink);

    margin-bottom:8px;
}


.field-label a{

    font-size:12.5px;

    color:var(--teal);

    font-weight:600;

    text-decoration:none;

    border-bottom:1px solid var(--teal);

    padding-bottom:1px;

    text-transform:none;

    letter-spacing:0;
}


/* =========================================================
   INPUT
   ========================================================= */

.input-pill{

    display:flex;

    align-items:center;

    background:var(--input);

    border:none;

    border-radius:50px;

    padding:0 8px;

    height:52px;

    margin-bottom:14px;

    transition:box-shadow .15s;
}


.input-pill:focus-within{

    box-shadow:
        0 0 0 3px rgba(176,141,79,0.22);
}


.input-pill .icon{

    width:36px;
    height:36px;

    border-radius:50%;

    background:#fff;

    display:flex;

    align-items:center;

    justify-content:center;

    flex-shrink:0;

    margin-right:10px;

    box-shadow:
        0 1px 4px rgba(0,0,0,0.06);

    font-size:16px;
}


.input-pill input{

    border:none;

    outline:none;

    flex:1;

    width:100%;

    font-family:'Inter',sans-serif;

    font-size:14.5px;

    font-weight:500;

    color:var(--ink);

    background:transparent;
}


.input-pill input::placeholder{

    color:#A79A87;

    font-family:'Inter',sans-serif;
}


/* =========================================================
   PASSWORD EYE
   ========================================================= */

.toggle-eye{

    background:#fff;

    border:none;

    cursor:pointer;

    width:34px;
    height:34px;

    border-radius:50%;

    display:flex;

    align-items:center;

    justify-content:center;

    margin-left:6px;

    flex-shrink:0;

    font-size:15px;

    user-select:none;
}


/* =========================================================
   BUTTON
   ========================================================= */

.btn{

    width:100%;

    border:none;

    outline:none;

    cursor:pointer;

    display:flex;

    align-items:center;

    justify-content:center;

    gap:8px;

    font-family:'Inter',sans-serif;

    transition:transform .12s;
}


.btn:active{

    transform:translateY(1px);
}


/* =========================================================
   LOGIN BUTTON
   ========================================================= */

.btn-login{

    width:100%;

    height:54px;

    background:
        linear-gradient(
            90deg,
            var(--teal) 0%,
            var(--teal-2) 100%
        );

    color:#fff;

    border-radius:50px;

    font-size:15px;

    font-weight:700;

    letter-spacing:.03em;

    margin-top:4px;

    box-shadow:
        0 6px 16px rgba(31,111,92,0.3);
}


/* =========================================================
   PREMIUM GLASS LOGIN ANIMATION — ADDITIVE ONLY
   ========================================================= */
.login-animation-overlay{
    position:fixed;
    inset:0;
    z-index:99999;
    display:flex;
    align-items:center;
    justify-content:center;
    padding:22px;
    overflow:hidden;
    opacity:0;
    visibility:hidden;
    pointer-events:none;
    background:
        radial-gradient(circle at 18% 20%, rgba(78,123,193,.24), transparent 30%),
        radial-gradient(circle at 82% 78%, rgba(42,145,120,.20), transparent 32%),
        rgba(10,18,30,.76);
    backdrop-filter:blur(17px) saturate(125%);
    -webkit-backdrop-filter:blur(17px) saturate(125%);
    transition:opacity .38s ease, visibility .38s ease;
}

.login-animation-overlay::before,
.login-animation-overlay::after{
    content:"";
    position:absolute;
    border-radius:50%;
    pointer-events:none;
    filter:blur(2px);
}

.login-animation-overlay::before{
    width:180px;
    height:180px;
    top:10%;
    left:8%;
    background:radial-gradient(circle, rgba(228,198,100,.16), transparent 68%);
    animation:glassFloatA 6s ease-in-out infinite;
}

.login-animation-overlay::after{
    width:220px;
    height:220px;
    right:5%;
    bottom:6%;
    background:radial-gradient(circle, rgba(44,145,120,.17), transparent 68%);
    animation:glassFloatB 7s ease-in-out infinite;
}

.login-animation-overlay.show{
    opacity:1;
    visibility:visible;
    pointer-events:auto;
}

/* Hide only the contact number while the login glass popup is visible. */
.login-animation-overlay.show ~ .phone .contact-number{
    opacity:0 !important;
    visibility:hidden !important;
    pointer-events:none !important;
}

.login-animation-card{
    --glass-border:rgba(255,255,255,.19);
    --glass-soft:rgba(255,255,255,.08);
    --glass-text:rgba(255,255,255,.94);
    width:min(372px, 100%);
    position:relative;
    overflow:hidden;
    isolation:isolate;
    border-radius:34px;
    padding:27px 25px 24px;
    text-align:center;
    color:var(--glass-text);
    background:
        linear-gradient(145deg, rgba(255,255,255,.15), rgba(255,255,255,.045)),
        linear-gradient(150deg, rgba(26,43,72,.92), rgba(21,52,50,.90));
    border:1px solid var(--glass-border);
    box-shadow:
        0 34px 90px rgba(0,0,0,.42),
        inset 0 1px 0 rgba(255,255,255,.18),
        inset 0 -1px 0 rgba(255,255,255,.035);
    backdrop-filter:blur(22px) saturate(145%);
    -webkit-backdrop-filter:blur(22px) saturate(145%);
    transform:translateY(26px) scale(.90);
    opacity:0;
    transition:
        transform .58s cubic-bezier(.17,.89,.28,1.06),
        opacity .42s ease;
}

.login-animation-overlay.show .login-animation-card{
    transform:translateY(0) scale(1);
    opacity:1;
}

.login-animation-card::before{
    content:"";
    position:absolute;
    inset:1px;
    border-radius:33px;
    padding:1px;
    background:linear-gradient(
        130deg,
        rgba(255,255,255,.16),
        rgba(228,198,100,.14),
        rgba(44,145,120,.10),
        rgba(255,255,255,.05)
    );
    -webkit-mask:
        linear-gradient(#000 0 0) content-box,
        linear-gradient(#000 0 0);
    -webkit-mask-composite:xor;
    mask-composite:exclude;
    opacity:.9;
    animation:glassBorderFlow 5s linear infinite;
    pointer-events:none;
}

.login-animation-card::after{
    content:"";
    position:absolute;
    width:240px;
    height:240px;
    left:50%;
    top:-128px;
    transform:translateX(-50%);
    border-radius:50%;
    background:radial-gradient(circle, rgba(255,255,255,.09), transparent 67%);
    pointer-events:none;
}

.login-glass-shine{
    position:absolute;
    width:150%;
    height:80px;
    top:-45px;
    left:-25%;
    transform:rotate(-7deg);
    background:linear-gradient(
        90deg,
        transparent,
        rgba(255,255,255,.10),
        transparent
    );
    filter:blur(2px);
    animation:glassShine 4.8s ease-in-out infinite;
    pointer-events:none;
}

.login-animation-art{
    width:150px;
    height:150px;
    margin:0 auto 17px;
    position:relative;
    display:flex;
    align-items:center;
    justify-content:center;
}

.login-orbit{
    position:absolute;
    border-radius:50%;
    border:1px solid rgba(255,255,255,.15);
    box-shadow:0 0 18px rgba(255,255,255,.035);
}

.login-orbit.one{
    width:148px;
    height:148px;
    border-color:rgba(228,198,100,.28);
    animation:loginOrbitSpin 6.2s linear infinite;
}

.login-orbit.two{
    width:118px;
    height:118px;
    border-color:rgba(255,255,255,.17);
    animation:loginOrbitSpinReverse 4.9s linear infinite;
}

.login-orbit.three{
    width:90px;
    height:90px;
    border-color:rgba(44,145,120,.25);
    border-style:dashed;
    animation:loginOrbitSpin 4.2s linear infinite;
}

.login-orbit::before,
.login-orbit::after{
    content:"";
    position:absolute;
    border-radius:50%;
}

.login-orbit::before{
    width:7px;
    height:7px;
    top:9px;
    left:50%;
    transform:translateX(-50%);
    background:#E4C664;
    box-shadow:0 0 18px rgba(228,198,100,.82);
}

.login-orbit::after{
    width:5px;
    height:5px;
    right:7px;
    bottom:18px;
    background:#fff;
    box-shadow:0 0 15px rgba(255,255,255,.78);
}

.login-orbit.three::before{
    width:4px;
    height:4px;
    background:#52C9AA;
    box-shadow:0 0 12px rgba(82,201,170,.75);
    top:6px;
}

.login-animation-particle{
    position:absolute;
    width:5px;
    height:5px;
    border-radius:50%;
    background:rgba(255,255,255,.68);
    box-shadow:0 0 12px rgba(255,255,255,.55);
    animation:particleFloat 3.8s ease-in-out infinite;
}

.login-animation-particle.p1{ top:14px; right:23px; animation-delay:.2s; }
.login-animation-particle.p2{ bottom:14px; left:22px; width:4px; height:4px; animation-delay:1s; }
.login-animation-particle.p3{ top:54px; left:5px; width:3px; height:3px; animation-delay:1.8s; }
.login-animation-particle.p4{ bottom:40px; right:2px; width:4px; height:4px; animation-delay:2.4s; }

.login-core-wrap{
    position:relative;
    z-index:4;
    width:78px;
    height:78px;
    display:flex;
    align-items:center;
    justify-content:center;
}

.login-core-glow{
    position:absolute;
    inset:-14px;
    border-radius:50%;
    background:radial-gradient(circle, rgba(228,198,100,.16), transparent 66%);
    animation:coreGlow 2.4s ease-in-out infinite;
}

.login-core{
    width:72px;
    height:72px;
    position:relative;
    z-index:2;
    border-radius:50%;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:29px;
    background:
        linear-gradient(145deg, rgba(255,255,255,.98), rgba(232,241,237,.88));
    color:var(--teal);
    border:1px solid rgba(255,255,255,.72);
    box-shadow:
        0 0 0 8px rgba(255,255,255,.045),
        0 16px 34px rgba(0,0,0,.28),
        0 0 34px rgba(228,198,100,.19);
    animation:loginCorePulse 2.2s ease-in-out infinite;
}

.login-spinner-ring{
    position:absolute;
    inset:-6px;
    border-radius:50%;
    border:2px solid transparent;
    border-top-color:#2C9178;
    border-right-color:#E4C664;
    border-bottom-color:rgba(255,255,255,.18);
    animation:loginSpin 1.15s cubic-bezier(.45,.05,.55,.95) infinite;
}

.login-animation-stepper{
    display:flex;
    align-items:center;
    justify-content:center;
    gap:7px;
    margin:0 auto 14px;
}

.login-animation-stepper span{
    display:block;
    width:22px;
    height:4px;
    border-radius:999px;
    background:rgba(255,255,255,.13);
    transition:all .35s ease;
}

.login-animation-stepper span.active{
    width:32px;
    background:linear-gradient(90deg,#2C9178,#E4C664);
    box-shadow:0 0 14px rgba(228,198,100,.26);
}

.login-animation-title{
    position:relative;
    z-index:2;
    margin:0;
    font-family:'Playfair Display',serif;
    font-size:25px;
    font-weight:700;
    letter-spacing:.005em;
    line-height:1.16;
    text-shadow:0 2px 16px rgba(0,0,0,.16);
}

.login-animation-title .welcome-name{
    display:inline-block;
    margin-left:3px;
    background:linear-gradient(90deg,#fff,#E4C664,#fff);
    background-size:220% auto;
    -webkit-background-clip:text;
    background-clip:text;
    color:transparent;
    animation:welcomeTextGlow 2.6s linear infinite;
}

.login-animation-subtitle{
    position:relative;
    z-index:2;
    min-height:38px;
    margin:9px 0 0;
    color:rgba(255,255,255,.72);
    font-size:12.5px;
    font-weight:500;
    line-height:1.5;
}

.login-animation-dots{
    display:inline-flex;
    gap:4px;
    margin-left:5px;
    vertical-align:middle;
}

.login-animation-dots i{
    width:4px;
    height:4px;
    border-radius:50%;
    background:currentColor;
    opacity:.22;
    animation:loginDot 1.18s ease-in-out infinite;
}

.login-animation-dots i:nth-child(2){ animation-delay:.16s; }
.login-animation-dots i:nth-child(3){ animation-delay:.32s; }

.login-progress-shell{
    position:relative;
    z-index:2;
    margin-top:20px;
}

.login-progress{
    position:relative;
    width:100%;
    height:6px;
    overflow:hidden;
    border-radius:999px;
    background:rgba(255,255,255,.085);
    border:1px solid rgba(255,255,255,.06);
}

.login-progress-bar{
    width:18%;
    height:100%;
    border-radius:inherit;
    background:linear-gradient(90deg, #2C9178 0%, #E4C664 58%, #fff 100%);
    box-shadow:0 0 20px rgba(228,198,100,.42);
    transition:width .62s cubic-bezier(.2,.8,.2,1);
    animation:loginProgressShimmer 1.35s linear infinite;
}

.login-progress-caption{
    display:flex;
    justify-content:space-between;
    align-items:center;
    margin-top:7px;
    color:rgba(255,255,255,.43);
    font-size:10px;
    letter-spacing:.08em;
    text-transform:uppercase;
}

.login-animation-overlay.success .login-core{
    color:#2F7A55;
    animation:loginSuccessPop .72s cubic-bezier(.17,1.3,.46,1) both;
}

.login-animation-overlay.success .login-spinner-ring{
    border:2px solid rgba(47,122,85,.22);
    border-top-color:#2F7A55;
    border-right-color:#7FD7B7;
    animation:loginSuccessRing .85s ease-out both;
}

.login-animation-overlay.success .login-core-glow{
    background:radial-gradient(circle, rgba(64,189,133,.22), transparent 68%);
}

.login-animation-overlay.error .login-core{
    color:#A65C32;
    animation:loginErrorPop .52s cubic-bezier(.2,.9,.35,1.1) both;
}

.login-animation-overlay.error .login-spinner-ring{
    border:2px solid rgba(166,92,50,.2);
    border-top-color:#A65C32;
    border-right-color:#E4C664;
    animation:loginErrorRing .7s ease both;
}

.login-animation-overlay.pending .login-core{
    color:#B58A22;
}

.login-animation-overlay.error .login-progress-bar,
.login-animation-overlay.pending .login-progress-bar{
    background:linear-gradient(90deg,#A65C32,#E4C664,#fff);
}

.login-shake{
    animation:loginCardShake .45s ease-in-out;
}

@keyframes loginSpin{ to{ transform:rotate(360deg); } }
@keyframes loginOrbitSpin{ to{ transform:rotate(360deg); } }
@keyframes loginOrbitSpinReverse{ to{ transform:rotate(-360deg); } }

@keyframes loginCorePulse{
    0%,100%{ transform:scale(1); }
    50%{ transform:scale(1.045); }
}

@keyframes coreGlow{
    0%,100%{ transform:scale(.88); opacity:.45; }
    50%{ transform:scale(1.08); opacity:.95; }
}

@keyframes particleFloat{
    0%,100%{ transform:translate3d(0,0,0) scale(.85); opacity:.30; }
    50%{ transform:translate3d(0,-7px,0) scale(1.15); opacity:1; }
}

@keyframes loginDot{
    0%,100%{ opacity:.18; transform:translateY(0) scale(.9); }
    50%{ opacity:1; transform:translateY(-2px) scale(1.15); }
}

@keyframes loginProgressShimmer{
    0%{ filter:brightness(1); }
    50%{ filter:brightness(1.18); }
    100%{ filter:brightness(1); }
}

@keyframes glassBorderFlow{
    0%{ transform:translateX(-1%) rotate(0deg); }
    50%{ transform:translateX(1%) rotate(1deg); }
    100%{ transform:translateX(-1%) rotate(0deg); }
}

@keyframes glassShine{
    0%,26%{ transform:translateX(-25%) rotate(-7deg); opacity:0; }
    41%{ opacity:.8; }
    58%{ transform:translateX(18%) rotate(-7deg); opacity:0; }
    100%{ transform:translateX(18%) rotate(-7deg); opacity:0; }
}

@keyframes glassFloatA{
    0%,100%{ transform:translate3d(0,0,0) scale(1); }
    50%{ transform:translate3d(18px,-14px,0) scale(1.08); }
}

@keyframes glassFloatB{
    0%,100%{ transform:translate3d(0,0,0) scale(1); }
    50%{ transform:translate3d(-16px,12px,0) scale(.94); }
}

@keyframes loginSuccessPop{
    0%{ transform:scale(.42) rotate(-10deg); opacity:0; }
    58%{ transform:scale(1.16) rotate(3deg); opacity:1; }
    78%{ transform:scale(.97) rotate(-1deg); }
    100%{ transform:scale(1) rotate(0); opacity:1; }
}

@keyframes loginSuccessRing{
    0%{ transform:scale(.52) rotate(-160deg); opacity:.25; }
    70%{ transform:scale(1.08) rotate(15deg); opacity:1; }
    100%{ transform:scale(1) rotate(0); opacity:1; }
}

@keyframes loginErrorPop{
    0%{ transform:scale(.66); opacity:.35; }
    68%{ transform:scale(1.08); opacity:1; }
    100%{ transform:scale(1); opacity:1; }
}

@keyframes loginErrorRing{
    0%{ transform:scale(.7) rotate(-50deg); opacity:.2; }
    35%{ transform:scale(1.12) rotate(18deg); opacity:1; }
    68%{ transform:scale(.97) rotate(-7deg); }
    100%{ transform:scale(1) rotate(0); }
}

@keyframes loginCardShake{
    0%,100%{ transform:translateX(0); }
    20%{ transform:translateX(-8px); }
    40%{ transform:translateX(8px); }
    60%{ transform:translateX(-6px); }
    80%{ transform:translateX(4px); }
}

@keyframes welcomeTextGlow{
    0%{ background-position:0% 50%; }
    100%{ background-position:220% 50%; }
}

@media(max-width:380px){
    .login-animation-card{
        border-radius:29px;
        padding:24px 19px 22px;
    }
    .login-animation-card::before{ border-radius:28px; }
    .login-animation-art{
        width:130px;
        height:130px;
        margin-bottom:15px;
    }
    .login-orbit.one{ width:130px; height:130px; }
    .login-orbit.two{ width:102px; height:102px; }
    .login-orbit.three{ width:78px; height:78px; }
    .login-core-wrap{ width:70px; height:70px; }
    .login-core{ width:64px; height:64px; font-size:25px; }
    .login-animation-title{ font-size:21px; }
}

@media(prefers-reduced-motion:reduce){
    .login-animation-overlay *,
    .login-animation-overlay::before,
    .login-animation-overlay::after{
        animation-duration:.01ms !important;
        animation-iteration-count:1 !important;
        transition-duration:.01ms !important;
    }
}

/* =========================================================
   DIVIDER
   ========================================================= */

.divider{

    display:flex;

    align-items:center;

    gap:14px;

    margin:18px 0 14px;
}


.divider .line{

    flex:1;

    height:1px;

    background:var(--line);
}


.divider span{

    font-size:11px;

    letter-spacing:.15em;

    color:var(--ink-soft);

    font-weight:600;

    white-space:nowrap;
}


/* =========================================================
   CREATE ACCOUNT
   ========================================================= */

.btn-create{

    width:100%;

    height:52px;

    background:#fff;

    color:var(--copper);

    border:
        1.5px solid var(--copper);

    border-radius:50px;

    font-size:14.5px;

    font-weight:700;

    letter-spacing:.02em;

    text-decoration:none;
}


/* =========================================================
   GUEST ACCESS BUTTON
   ========================================================= */

.btn-guest{

    width:100%;
    height:52px;

    margin-top:12px;

    display:flex;
    align-items:center;
    justify-content:center;
    gap:8px;

    background:linear-gradient(
        135deg,
        #ffffff 0%,
        #f4efe4 100%
    );

    color:var(--navy);

    border:1px solid rgba(201,162,39,.45);

    border-radius:50px;

    font-size:14px;
    font-weight:700;

    letter-spacing:.02em;

    box-shadow:
        0 5px 14px rgba(27,42,74,.10),
        inset 0 1px 0 rgba(255,255,255,.9);

    transition:
        transform .18s ease,
        box-shadow .18s ease,
        background .18s ease;
}

.btn-guest:hover{

    transform:translateY(-2px);

    background:#fff;

    box-shadow:
        0 8px 20px rgba(27,42,74,.14),
        inset 0 1px 0 rgba(255,255,255,.95);
}

.btn-guest:active{

    transform:scale(.97);
}


/* =========================================================
   VISIT WEBSITE
   ========================================================= */

.visit-website-btn{

    width:100%;

    height:48px;

    margin-top:10px;

    display:flex;

    align-items:center;

    justify-content:center;

    gap:8px;

    border-radius:50px;

    text-decoration:none;

    color:var(--navy);

    background:#fff;

    border:1px solid rgba(201,162,39,.35);

    font-size:13.5px;

    font-weight:700;

    letter-spacing:.02em;

    box-shadow:
        0 4px 12px rgba(27,42,74,.08);

    transition:
        transform .18s ease,
        box-shadow .18s ease,
        background .18s ease;
}

.visit-website-btn i{

    color:var(--teal);

    font-size:16px;
}

.visit-website-btn:hover{

    color:var(--navy);

    background:#fff;

    transform:translateY(-2px);

    box-shadow:
        0 7px 18px rgba(27,42,74,.13);
}

.visit-website-btn:active{

    transform:scale(.98);
}

/* =========================================================
   POLICY / WEBSITE LINKS
   ========================================================= */

.policy-links{
    display:grid;
    grid-template-columns:repeat(3, 1fr);
    gap:8px;
    margin-top:10px;
}

.policy-link{
    min-width:0;
    min-height:48px;
    padding:6px 5px;
    display:flex;
    align-items:center;
    justify-content:center;
    flex-direction:column;
    gap:3px;
    border-radius:14px;
    text-decoration:none;
    text-align:center;
    color:var(--navy);
    background:#fff;
    border:1px solid rgba(201,162,39,.35);
    font-size:11px;
    font-weight:700;
    line-height:1.15;
    box-shadow:0 4px 12px rgba(27,42,74,.08);
    transition:transform .18s ease, box-shadow .18s ease, background .18s ease;
}

.policy-link span:first-child{
    font-size:16px;
    line-height:1;
}

.policy-link:hover{
    color:var(--navy);
    background:#fff;
    transform:translateY(-2px);
    box-shadow:0 7px 18px rgba(27,42,74,.13);
}

.policy-link:active{
    transform:scale(.97);
}


/* =========================================================
   CONTACT
   ========================================================= */

.footer-note{

    text-align:center;

    margin-top:30px;

    font-size:12px;

    color:var(--ink-soft);
}


/* =========================================================
   PREMIUM CONTACT PHONE
   ========================================================= */

.contact-number{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:8px;

    margin-top:10px;
    padding:9px 16px;

    color:var(--navy);
    background:linear-gradient(
        135deg,
        #fff,
        #F4EFE4
    );

    border:1px solid rgba(201,162,39,.35);
    border-radius:50px;

    font-family:'JetBrains Mono',monospace;
    font-size:14px;
    font-weight:700;

    text-decoration:none;

    box-shadow:
        0 4px 12px rgba(27,42,74,.10),
        inset 0 1px 0 rgba(255,255,255,.8);

    transition:
        transform .18s ease,
        box-shadow .18s ease,
        background .18s ease;
}

.contact-number::before{
    content:"📞";

    width:27px;
    height:27px;

    display:flex;
    align-items:center;
    justify-content:center;

    background:var(--teal);
    color:#fff;

    border-radius:50%;

    font-size:13px;

    box-shadow:
        0 3px 8px rgba(31,111,92,.25);
}

.contact-number:hover{
    color:var(--navy);

    background:#fff;

    transform:translateY(-2px);

    box-shadow:
        0 7px 18px rgba(27,42,74,.16);
}

.contact-number:active{
    transform:scale(.96);
}


/* =========================================================
   WHATSAPP
   ========================================================= */

.whatsapp-wrap{

    display:flex;

    justify-content:center;

    margin-top:-30px;
    transform:translateX(145px);
}


.whatsapp-btn{

    width:60px;
    height:60px;

    border-radius:50%;

    background:#fff;

    border:none;

    display:flex;

    align-items:center;

    justify-content:center;

    text-decoration:none;

    box-shadow:
        0 4px 12px rgba(0,0,0,0.1);

    transition:transform .12s;
}


.whatsapp-btn:active{

    transform:scale(.95);
}


.whatsapp-btn svg{

    width:55px;
    height:55px;
}


/* =========================================================
   MOBILE
   ========================================================= */

@media(max-width:380px){

    .language-select-wrap{

        top:15px;

        right:12px;

        width:135px;
    }


    .language-select{

        height:35px;

        font-size:12.5px;
    }


    .language-menu{

        top:40px;
    }


    .language-option{

        height:32px;

        font-size:12px;
    }


    .logo-circle{

        width:70px;

        height:70px;

        margin-top:42px;
    }


    .header-title{

        font-size:18px;
    }


    .header-sub{

        font-size:10.5px;
    }


    .body-content{

        padding-left:15px;

        padding-right:15px;
    }

    .visit-website-btn{

        height:45px;

        margin-top:8px;

        font-size:13px;
    }

    .policy-links{
        gap:6px;
        margin-top:8px;
    }

    .policy-link{
        min-height:46px;
        font-size:10px;
        padding:5px 3px;
    }

    .policy-link span:first-child{
        font-size:14px;
    }

}



/* =========================================================
   SMART MOBILE SCREEN AUTO-FIT
   Layout automatically scales to available viewport height.
   Existing page structure and functions remain unchanged.
   ========================================================= */

@media(max-width:600px){

    .phone{

        zoom:var(--phone-zoom,1);

    }

}


/* =========================================================
   PJMC PREMIUM NEUMORPHIC LOGIN SKIN — SAFE ADDITIVE OVERRIDES
   Visual-only rules. Existing PHP authentication, form names,
   language handlers, remember token and session logic are untouched.
   ========================================================= */
:root {
    color-scheme: light;
}

html {
    background: #e7ebf0;
    min-height: 100%;
}

body {
    min-height: 100vh;
    padding: 24px 0 32px;
    align-items: flex-start;
    overflow-x: hidden;
    background:
        radial-gradient(circle at 9% 12%, rgba(0, 114, 255, .07), transparent 24%),
        radial-gradient(circle at 92% 82%, rgba(0, 207, 255, .07), transparent 25%),
        #e7ebf0;
    color: #303943;
}

/* All brand overrides are inherited only inside the login card. */
.phone {
    --navy: #24528f;
    --navy-2: #3679c9;
    --gold: #168bff;
    --gold-light: #0a8cff;
    --teal: #006cff;
    --teal-2: #00b9ef;
    --copper: #b94a48;
    --paper: #e7ebf0;
    --ink: #303943;
    --ink-soft: #77828f;
    --line: #d8e0e9;
    --green: #247b59;
    --input: #e7ebf0;

    width: calc(100% - 40px);
    max-width: 440px;
    min-height: 0;
    margin: 0 auto;
    padding-bottom: 18px;
    overflow: hidden;
    border: 1px solid rgba(255, 255, 255, .78);
    border-radius: 32px;
    background: #e7ebf0;
    box-shadow:
        20px 20px 42px rgba(163, 177, 198, .52),
        -20px -20px 42px rgba(255, 255, 255, .92),
        inset 0 1px 0 rgba(255, 255, 255, .75);
}

.header {
    padding: 18px 20px 14px;
    background: transparent;
    border-radius: 0;
    color: #303943;
}

.header::before {
    width: 170px;
    height: 170px;
    top: -100px;
    left: -75px;
    background: radial-gradient(circle, rgba(0, 108, 255, .11), transparent 68%);
}

.header::after {
    width: 190px;
    height: 190px;
    bottom: -130px;
    right: -82px;
    background: radial-gradient(circle, rgba(0, 207, 255, .10), transparent 68%);
}

.logo-circle {
    width: 78px;
    height: 78px;
    margin: 8px auto 14px;
    border: 1px solid rgba(255, 255, 255, .85);
    background: #e7ebf0;
    color: #087cff;
    box-shadow:
        9px 9px 18px rgba(163, 177, 198, .58),
        -9px -9px 18px rgba(255, 255, 255, .96);
    transition: transform .35s ease, box-shadow .35s ease;
}

.logo-circle:hover {
    transform: translateY(-3px) rotate(5deg);
}

.header-title {
    color: #303943;
    font-size: 20px;
    text-shadow: none;
}

.header-sub {
    color: #087cff;
    opacity: 1;
    font-size: 11.5px;
}

.body-content {
    padding: 8px 22px 18px;
}

.greeting-box {
    padding: 16px 18px;
    border: 1px solid rgba(255, 255, 255, .75);
    border-radius: 22px;
    background: #e7ebf0;
    box-shadow:
        8px 8px 18px rgba(163, 177, 198, .46),
        -8px -8px 18px rgba(255, 255, 255, .88);
}

.greeting-title {
    color: #303943;
}

.greeting-sub {
    color: #77828f;
}

.field-label {
    color: #46515e;
}

.field-label a {
    color: #006cff;
    border-bottom-color: rgba(0, 108, 255, .35);
}

/* Electric animated ring around existing mobile/password inputs. */
.input-pill {
    position: relative;
    isolation: isolate;
    height: 58px;
    margin-bottom: 17px;
    padding: 0 9px;
    overflow: visible;
    border: 0;
    border-radius: 19px;
    background: transparent;
    box-shadow:
        inset 5px 5px 10px rgba(163, 177, 198, .43),
        inset -5px -5px 10px rgba(255, 255, 255, .88);
    transition: box-shadow .25s ease;
}

.input-pill::before {
    content: "";
    position: absolute;
    inset: -2px;
    z-index: 0;
    border-radius: 21px;
    background: conic-gradient(
        from 0deg,
        transparent 0deg,
        transparent 34deg,
        #00eaff 48deg,
        #00aaff 67deg,
        #006cff 83deg,
        transparent 108deg,
        transparent 360deg
    );
    opacity: 0;
    pointer-events: none;
}

.input-pill::after {
    content: "";
    position: absolute;
    inset: 2px;
    z-index: 1;
    border-radius: 17px;
    background: #e7ebf0;
    box-shadow:
        inset 5px 5px 10px rgba(163, 177, 198, .43),
        inset -5px -5px 10px rgba(255, 255, 255, .88);
    pointer-events: none;
}

.input-pill:focus-within {
    box-shadow: 0 0 0 1px rgba(0, 108, 255, .08);
}

.input-pill:focus-within::before {
    opacity: 0;
    animation: none;
}

.input-pill > * {
    position: relative;
    z-index: 2;
}

.input-pill .icon {
    width: 35px;
    height: 35px;
    margin-right: 10px;
    flex-shrink: 0;
    color: #087cff;
    background: #e7ebf0;
    box-shadow:
        4px 4px 8px rgba(163, 177, 198, .42),
        -4px -4px 8px rgba(255, 255, 255, .9);
}

.input-pill input {
    min-width: 0;
    background: transparent;
    color: #303943;
    font-size: 14.5px;
}

.input-pill input::placeholder {
    color: #8994a1;
}

.toggle-eye {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    color: #087cff;
    background: #e7ebf0;
    box-shadow:
        4px 4px 8px rgba(163, 177, 198, .42),
        -4px -4px 8px rgba(255, 255, 255, .9);
    transition: color .2s ease, transform .2s ease;
}

.toggle-eye:hover {
    color: #00a9e8;
    transform: scale(1.06);
}

.btn {
    position: relative;
    transition: transform .2s ease, box-shadow .25s ease, background .25s ease;
}

.btn-login {
    isolation: isolate;
    height: 56px;
    margin-top: 4px;
    overflow: hidden;
    border: 1px solid rgba(255, 255, 255, .48);
    border-radius: 17px;
    color: #fff;
    background: linear-gradient(110deg, #006cff 0%, #00b9ef 52%, #006cff 100%);
    background-size: 200% 100%;
    box-shadow:
        8px 8px 16px rgba(163, 177, 198, .48),
        -5px -5px 12px rgba(255, 255, 255, .78),
        0 8px 20px rgba(0, 108, 255, .18);
}

.btn-login:hover {
    color: #fff;
    background-position: 100% 50%;
    transform: translateY(-3px);
    box-shadow: 0 12px 25px rgba(0, 108, 255, .28);
}

.btn-login:active {
    transform: scale(.98);
}

.btn-create,
.btn-guest,
.visit-website-btn,
.policy-link {
    color: #24528f;
    border-color: rgba(255, 255, 255, .72);
    background: #e7ebf0;
    box-shadow:
        7px 7px 14px rgba(163, 177, 198, .45),
        -7px -7px 14px rgba(255, 255, 255, .86);
}

.btn-create:hover,
.btn-guest:hover,
.visit-website-btn:hover,
.policy-link:hover {
    color: #006cff;
    background: #e7ebf0;
    transform: translateY(-2px);
    box-shadow:
        5px 5px 10px rgba(163, 177, 198, .42),
        -5px -5px 10px rgba(255, 255, 255, .84);
}

.visit-website-btn i {
    color: #087cff;
}

.policy-link {
    border-radius: 14px;
}

.divider .line {
    background: #d0d8e2;
}

.divider span,
.footer-note {
    color: #77828f;
}

.contact-number {
    color: #24528f;
    border-color: rgba(255, 255, 255, .8);
    background: #e7ebf0;
    box-shadow:
        5px 5px 10px rgba(163, 177, 198, .42),
        -5px -5px 10px rgba(255, 255, 255, .86);
}

.contact-number::before {
    background: #087cff;
}

.contact-number:hover {
    color: #006cff;
    background: #e7ebf0;
}

.whatsapp-wrap {
    justify-content: center;
    margin-top: 14px;
    transform: none;
}

.whatsapp-btn {
    background: #e7ebf0;
    box-shadow:
        7px 7px 14px rgba(163, 177, 198, .45),
        -7px -7px 14px rgba(255, 255, 255, .86);
}

.error {
    color: #a53b3b;
    background: #f5e9e9;
    border-color: rgba(165, 59, 59, .18);
}

.language-select {
    color: #24528f;
    background: #e7ebf0;
    box-shadow:
        5px 5px 10px rgba(163, 177, 198, .36),
        -5px -5px 10px rgba(255, 255, 255, .82);
}

.language-arrow {
    color: #087cff;
}

.language-menu {
    border: 1px solid rgba(255, 255, 255, .82);
    background: #e7ebf0;
    box-shadow: 10px 10px 22px rgba(163, 177, 198, .4), -7px -7px 18px rgba(255, 255, 255, .85);
}

.language-option:hover,
.language-option.active {
    color: #006cff;
    background: #e7ebf0;
}


@media (max-width: 600px) {
    body {
        padding: 0;
        background: #e7ebf0;
    }

    .phone {
        width: 100%;
        max-width: 440px;
        min-height: 100vh;
        margin: 0 auto;
        padding-bottom: 14px;
        border-radius: 0;
        border-left: 0;
        border-right: 0;
        box-shadow: none;
    }

    .body-content {
        padding-left: 20px;
        padding-right: 20px;
    }

    .whatsapp-wrap {
        margin-top: 12px;
    }
}

@media (max-width: 380px) {
    .logo-circle {
        margin-top: 8px;
    }

    .header-title {
        font-size: 18px;
    }

    .body-content {
        padding-left: 15px;
        padding-right: 15px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .input-pill:focus-within::before,
    .logo-circle:hover {
        animation: none !important;
        transition-duration: .01ms !important;
    }
}



/* =========================================================
   PRESS-AND-HOLD WATER WAVE FOR ALL LOGIN-PAGE BUTTONS
   Additive only: auth/session logic untouched.
   ========================================================= */
/* Paani ~90% tak bharta hai. Upar ~10% khali rehta hai jisme tez lehar
   chalti rehti hai aur lehar ki chotti (crest) 100% ko chhuti hai. */
.pjmc-wave-target{
    position:relative;
    isolation:isolate;
    overflow:hidden;
    touch-action:manipulation;
    -webkit-tap-highlight-color:transparent;
}
.pjmc-wave-target:not(.contact-number)::before,
.pjmc-wave-target::after{
    content:"";
    position:absolute;
    left:0;
    top:100%;
    width:200%;
    height:200%;
    pointer-events:none;
    background-repeat:repeat-x,no-repeat;
    background-size:25% 6%,100% 95%;
    background-position:0 0,0 100%;
    transition:top .45s cubic-bezier(.22,.75,.28,1);
    will-change:top,transform;
}
/* peeche wali lehar (halki, ulti disha) */
.pjmc-wave-target:not(.contact-number)::before{
    z-index:-2;
    opacity:.6;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 14' preserveAspectRatio='none'%3E%3Cpath d='M0 7 C12.5 14 37.5 14 50 7 S87.5 0 100 7 V14 H0 Z' fill='%2366e6ff'/%3E%3C/svg%3E"),linear-gradient(180deg,#66e6ff 0%,#2fa8ff 100%);
}
/* aage wali lehar (gehri) */
.pjmc-wave-target::after{
    z-index:-1;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 14' preserveAspectRatio='none'%3E%3Cpath d='M0 7 C12.5 0 37.5 0 50 7 S87.5 14 100 7 V14 H0 Z' fill='%2300d7ff'/%3E%3C/svg%3E"),linear-gradient(180deg,#00d7ff 0%,#168cff 45%,#006cff 100%);
}
.pjmc-wave-target.pjmc-wave-active:not(.contact-number)::before{
    top:1%;
    animation:pjmcWaveBack .75s linear infinite;
}
.pjmc-wave-target.pjmc-wave-active::after{
    top:-1%;
    animation:pjmcWaveFront .95s linear infinite;
}
.pjmc-wave-target.pjmc-wave-active.pjmc-wave-active.pjmc-wave-active,
.pjmc-wave-target.pjmc-wave-active>span,
.pjmc-wave-target.pjmc-wave-active>i,
.pjmc-wave-target.pjmc-wave-active .language-arrow{
    color:#fff!important;
}
/* translateX(-50%) = ek poora cycle, isliye loop bina jhatke chalta hai.
   Y me halka uchhal lehar ko upar-neeche karta hai. */
@keyframes pjmcWaveFront{
    0%{transform:translate(0,0)}
    50%{transform:translate(-25%,-1.5%)}
    100%{transform:translate(-50%,0)}
}
@keyframes pjmcWaveBack{
    0%{transform:translate(-50%,0)}
    50%{transform:translate(-25%,1.5%)}
    100%{transform:translate(0,0)}
}
@media(prefers-reduced-motion:reduce){
    .pjmc-wave-target:not(.contact-number)::before,
    .pjmc-wave-target::after{
        transition:none;
        animation:none!important;
    }
}

/* PJMC — shared language selection */
.pjmc-lang-overlay[hidden]{display:none!important}
.pjmc-lang-overlay{
    position:fixed;inset:0;z-index:100001;display:flex;align-items:center;
    justify-content:center;padding:20px;overflow:auto;overscroll-behavior:contain;
    background:rgba(222,230,241,.48);backdrop-filter:blur(12px) saturate(.86);
    -webkit-backdrop-filter:blur(12px) saturate(.86);
}
.pjmc-lang-card{
    width:100%;max-width:365px;max-height:100%;overflow:auto;
    padding:24px 22px 22px;border-radius:28px;
    background:linear-gradient(145deg,#f0f4fa,#e1e7ef);
    border:1px solid rgba(255,255,255,.86);color:#263b58;
    box-shadow:14px 18px 42px rgba(94,115,145,.26),inset 1px 1px 0 #fff;
    font-family:Inter,system-ui,sans-serif;
    animation:pjmcLangIn .22s ease-out;
}
@keyframes pjmcLangIn{from{opacity:0;transform:translateY(9px) scale(.98)}to{opacity:1;transform:none}}
.pjmc-lang-icon{width:54px;height:54px;display:grid;place-items:center;margin:0 auto 14px;
    color:#2366c6;border-radius:18px;background:#e8eef6;
    box-shadow:5px 5px 12px #c8d2df,-5px -5px 12px #fff}
.pjmc-lang-title{text-align:center;font:700 21px/1.4 Inter,system-ui,sans-serif;margin:0 0 20px}
.pjmc-lang-options{display:grid;gap:12px}
.pjmc-lang-option{appearance:none;width:100%;min-height:57px;display:flex;align-items:center;gap:12px;
    padding:10px 15px;border:1px solid transparent;border-radius:16px;background:#e8edf4;
    color:#334761;font:600 16px/1.35 Inter,system-ui,sans-serif;text-align:left;cursor:pointer;
    box-shadow:5px 5px 10px #cbd4e0,-5px -5px 10px #faffff}
.pjmc-lang-option[aria-checked="true"]{border-color:#3479e5;color:#185dc5;background:#eaf2ff;
    box-shadow:inset 2px 2px 5px #d8e3f4,inset -2px -2px 5px #fff}
.pjmc-lang-letter{font-size:20px;width:24px;text-align:center}
.pjmc-lang-check{margin-left:auto;flex:none;width:20px;height:20px;border:1.6px solid #9caabe;border-radius:50%;display:grid;place-items:center}
.pjmc-lang-option[aria-checked="true"] .pjmc-lang-check{background:#3479e5;border-color:#3479e5}
.pjmc-lang-option[aria-checked="true"] .pjmc-lang-check::after{content:"";width:8px;height:4px;border-left:2px solid #fff;border-bottom:2px solid #fff;transform:translateY(-1px) rotate(-45deg)}
.pjmc-lang-remember{display:flex;align-items:center;gap:10px;margin:21px 0;font-size:13px;line-height:1.4;cursor:pointer}
.pjmc-lang-remember input{width:19px;height:19px;flex:none;accent-color:#3479e5;cursor:pointer}
.pjmc-lang-continue{appearance:none;width:100%;min-height:48px;border:0;border-radius:15px;
    background:linear-gradient(145deg,#438bf0,#2566ce);color:#fff;font:600 15px/1.4 Inter,system-ui,sans-serif;
    box-shadow:5px 6px 13px rgba(41,95,175,.24);cursor:pointer}
.pjmc-lang-option:focus-visible,.pjmc-lang-continue:focus-visible,.pjmc-lang-remember input:focus-visible{outline:2px solid #1e65d5;outline-offset:3px}
body.pjmc-lang-open{overflow:hidden}
@media(max-height:440px){.pjmc-lang-overlay{padding:10px}.pjmc-lang-card{padding:14px}.pjmc-lang-icon{display:none}.pjmc-lang-title{margin-bottom:10px}.pjmc-lang-options{gap:7px}.pjmc-lang-option{min-height:42px}.pjmc-lang-remember{margin:12px 0}}
/* Smooth glass entrance — only the language popup is animated. */
.pjmc-lang-overlay:not([hidden]){
    animation:pjmcLangBackdropIn .30s ease-out both;
}
.pjmc-lang-overlay:not([hidden]) .pjmc-lang-card{
    transform-origin:50% 55%;
    animation:pjmcLangGlassIn .46s cubic-bezier(.18,.85,.26,1) both;
}
.pjmc-lang-overlay:not([hidden]) .pjmc-lang-icon{
    animation:pjmcLangIconIn .44s cubic-bezier(.2,.8,.25,1) .06s backwards;
}
.pjmc-lang-overlay:not([hidden]) .pjmc-lang-title{
    animation:pjmcLangItemIn .30s ease-out .08s backwards;
}
.pjmc-lang-overlay:not([hidden]) .pjmc-lang-option{
    animation:pjmcLangItemIn .32s cubic-bezier(.2,.8,.25,1) backwards;
    transition:background .18s ease,color .18s ease,border-color .18s ease,
        box-shadow .18s ease,transform .14s ease;
}
.pjmc-lang-overlay:not([hidden]) .pjmc-lang-option:nth-child(1){animation-delay:.10s}
.pjmc-lang-overlay:not([hidden]) .pjmc-lang-option:nth-child(2){animation-delay:.15s}
.pjmc-lang-overlay:not([hidden]) .pjmc-lang-option:nth-child(3){animation-delay:.20s}
.pjmc-lang-overlay:not([hidden]) .pjmc-lang-remember{
    animation:pjmcLangItemIn .28s ease-out .24s backwards;
}
.pjmc-lang-overlay:not([hidden]) .pjmc-lang-continue{
    animation:pjmcLangItemIn .30s ease-out .27s backwards;
    transition:transform .14s ease,box-shadow .18s ease;
}
.pjmc-lang-option:active,.pjmc-lang-continue:active{
    transform:scale(.975);
}
.pjmc-lang-check{transition:background .18s ease,border-color .18s ease}
@keyframes pjmcLangBackdropIn{
    from{opacity:0}
    to{opacity:1}
}
@keyframes pjmcLangGlassIn{
    0%{opacity:0;transform:translateY(20px) scale(.92)}
    72%{opacity:1;transform:translateY(-2px) scale(1.012)}
    100%{opacity:1;transform:translateY(0) scale(1)}
}
@keyframes pjmcLangIconIn{
    from{opacity:0;transform:translateY(5px) scale(.80)}
    to{opacity:1;transform:translateY(0) scale(1)}
}
@keyframes pjmcLangItemIn{
    from{opacity:0;transform:translateY(9px)}
    to{opacity:1;transform:translateY(0)}
}
/* Smooth reverse animation — keep the dialog mounted until it finishes. */
.pjmc-lang-overlay.pjmc-lang-closing:not([hidden]){
    animation:pjmcLangBackdropOut .36s ease-in-out both;
}
.pjmc-lang-overlay.pjmc-lang-closing:not([hidden]) .pjmc-lang-card{
    animation:pjmcLangGlassOut .30s cubic-bezier(.4,0,.65,1) both;
    pointer-events:none;
}
@keyframes pjmcLangBackdropOut{
    from{opacity:1}
    to{opacity:0}
}
@keyframes pjmcLangGlassOut{
    from{opacity:1;transform:translateY(0) scale(1)}
    to{opacity:0;transform:translateY(12px) scale(.94)}
}
@media(prefers-reduced-motion:reduce){
    .pjmc-lang-overlay,.pjmc-lang-overlay *{
        animation:none!important;
        transition:none!important;
    }
    .pjmc-lang-option:active,.pjmc-lang-continue:active{transform:none}
}

/* About PJMC — matches the language selector's glass surface and motion. */
.pjmc-about-trigger{appearance:none;width:100%;font-family:inherit;cursor:pointer}
.pjmc-about-card{padding:16px 20px 20px;text-align:center}
.pjmc-about-top{display:flex;justify-content:flex-end}
.pjmc-about-x{appearance:none;border:0;width:36px;height:36px;border-radius:50%;
    background:#e8edf4;color:#526780;font:500 24px/1 system-ui;cursor:pointer;
    box-shadow:3px 3px 8px #cbd4e0,-3px -3px 8px #fff}
.pjmc-about-mark{width:78px;height:78px;margin:0 auto 12px;display:flex;
    flex-direction:column;align-items:center;justify-content:center;gap:2px;
    border-radius:50%;background:#f0f4fa;color:#235aa6;
    border:1px solid rgba(255,255,255,.9);box-shadow:6px 6px 15px #cbd4e0,-6px -6px 15px #fff}
.pjmc-about-mark span{font-size:30px;line-height:1.1}
.pjmc-about-mark strong{font-size:13px;letter-spacing:.09em}
.pjmc-about-heading{margin:0;font-size:19px;line-height:1.35;color:#223b60}
.pjmc-about-motto{margin:5px 0 0;font-size:12px;color:#526780}
.pjmc-about-intro{margin:15px 0;padding-top:14px;border-top:1px solid #ced7e3;
    font-size:13px;line-height:1.55;color:#42536b}
.pjmc-about-details{border-radius:18px;padding:3px 12px;background:#e8edf4;
    box-shadow:inset 3px 3px 8px #d0d9e5,inset -3px -3px 8px #f7faff;text-align:left}
.pjmc-about-row{display:flex;gap:12px;align-items:center;padding:12px 2px}
.pjmc-about-row+.pjmc-about-row{border-top:1px solid #d3dce7}
.pjmc-about-row-icon{flex:none;width:30px;text-align:center;font-size:22px}
.pjmc-about-row strong{display:block;font-size:14px;color:#263b58;line-height:1.4}
.pjmc-about-row small{display:block;margin-top:2px;font-size:12px;color:#526780;line-height:1.4}
.pjmc-about-copyright{font-size:10px;color:#526780;margin:16px 0 13px;line-height:1.4}
.pjmc-about-x:focus-visible,.pjmc-about-trigger:focus-visible{outline:2px solid #2566ce;outline-offset:3px}
.pjmc-about-overlay:not([hidden]):not(.pjmc-lang-closing) .pjmc-about-mark{animation:pjmcLangIconIn .44s cubic-bezier(.2,.8,.25,1) .06s backwards}
.pjmc-about-overlay:not([hidden]):not(.pjmc-lang-closing) .pjmc-about-details{animation:pjmcLangItemIn .32s ease-out .14s backwards}
@media(max-height:540px){.pjmc-about-card{padding:12px 16px 16px}.pjmc-about-mark{width:62px;height:62px}.pjmc-about-row{padding:8px 2px}.pjmc-about-intro{margin:10px 0;padding-top:10px}}

</style>

</head>


<body>


<!-- =========================================================
     PREMIUM GLASS LOGIN ANIMATION OVERLAY
     Additive UI only — original page remains underneath.
     ========================================================= -->
<div
    id="loginAnimationOverlay"
    class="login-animation-overlay"
    aria-hidden="true"
>
    <div class="login-animation-card" id="loginAnimationCard">
        <div class="login-glass-shine"></div>

        <div class="login-animation-art" aria-hidden="true">
            <div class="login-orbit one"></div>
            <div class="login-orbit two"></div>
            <div class="login-orbit three"></div>

            <span class="login-animation-particle p1"></span>
            <span class="login-animation-particle p2"></span>
            <span class="login-animation-particle p3"></span>
            <span class="login-animation-particle p4"></span>

            <div class="login-core-wrap">
                <div class="login-core-glow"></div>
                <div class="login-core" id="loginAnimationIcon">
                    <span id="loginAnimationIconText">🔐</span>
                    <span class="login-spinner-ring"></span>
                </div>
            </div>
        </div>

        <div class="login-animation-stepper" aria-hidden="true">
            <span id="loginStep1" class="active"></span>
            <span id="loginStep2"></span>
            <span id="loginStep3"></span>
            <span id="loginStep4"></span>
        </div>

        <h2
            class="login-animation-title"
            id="loginAnimationTitle"
        >
            Authenticating<span class="login-animation-dots"><i></i><i></i><i></i></span>
        </h2>

        <p
            class="login-animation-subtitle"
            id="loginAnimationSubtitle"
        >
            Checking your credentials
        </p>

        <div class="login-progress-shell">
            <div class="login-progress" aria-hidden="true">
                <div class="login-progress-bar" id="loginProgressBar"></div>
            </div>
            <div class="login-progress-caption">
                <span id="loginProgressLabel">SECURE LOGIN</span>
                <span id="loginProgressPercent">18%</span>
            </div>
        </div>
    </div>
</div>


<div class="phone">


    <!-- =====================================================
         HEADER
         ===================================================== -->

    <div class="header">


        <!-- LANGUAGE -->
        <div class="language-select-wrap" id="languagePicker">
            <button type="button" class="language-select" id="languageButton"
                aria-haspopup="dialog" aria-controls="pjmcLanguageOverlay" aria-expanded="false">
                <span id="languageCurrent">हिन्दी</span>
                <span class="language-arrow" aria-hidden="true">⌄</span>
            </button>
        </div>


        <!-- LOGO -->

        <div class="logo-circle">
            🎓
        </div>


        <!-- SCHOOL -->

        <div
            class="header-title"
            data-i18n="school">

            पवन झा मैथमेटिक्स क्लासेज

        </div>


        <div
            class="header-sub"
            data-i18n="address">

            वार्ड नं.-01, सुखपुर, सुपौल, बिहार-852130 

        </div>


    </div>



    <!-- =====================================================
         BODY
         ===================================================== -->

    <div class="body-content">


        <!-- WELCOME -->

        <div class="greeting-box">


            <div
                class="greeting-title"
                data-i18n="welcome">

                👋 आपका फिर से स्वागत है!

            </div>


            <div
                class="greeting-sub"
                data-i18n="welcome_sub">

                लॉगिन करने के लिए अपना मोबाइल नंबर और पासवर्ड दर्ज करें

            </div>


        </div>



        <?php

        if($error_key!="")
        {
            echo "
            <div
                class='error'
                id='loginError'
                data-error-key='".$error_key."'>
            </div>";
        }

        ?>



        <!-- =================================================
             LOGIN FORM
             ================================================= -->

        <form method="POST" autocomplete="off">


            <!-- MOBILE -->

            <div class="field-label">


                <span data-i18n="mobile">

                    मोबाइल नंबर

                </span>


            </div>


            <div class="input-pill">


                <span class="icon">

                    📱

                </span>


                <input
                    type="tel"
                    name="mobile"
                    autocomplete="off"
                    maxlength="10"
                    placeholder="मोबाईल नंबर डाले"
                    data-placeholder-i18n="mobile_placeholder"
                    required>


            </div>



            <!-- PASSWORD -->

            <div class="field-label">


                <span data-i18n="password">

                    पासवर्ड

                </span>


                <a
                    href="https://wa.me/919117921793?text=Namaste%2C%20mujhe%20Student%20Login%20ka%20password%20reset%20karna%20hai."
                    target="_blank"
                    rel="noopener">


                    <span data-i18n="forgot">

                        पासवर्ड भूल गए?

                    </span>


                </a>


            </div>


            <div class="input-pill">


                <span class="icon">

                    🔒

                </span>


                <input
                    id="pwd"
                    type="password"
                    name="password"
                    autocomplete="off"
                    placeholder="अपना पासवर्ड दें"
                    data-placeholder-i18n="password_placeholder"
                    required>


                <span
                    class="toggle-eye"
                    onclick="togglePwd()">

                    👁️

                </span>


            </div>



            <!-- LOGIN BUTTON -->

            <button
                class="btn btn-login"
                type="submit"
                name="login">


                <span data-i18n="login">

                    लॉगिन करें

                </span>


                <span>

                    →

                </span>


            </button>


        </form>

        <!-- =================================================
             GUEST ACCESS
             ================================================= -->

        <a
            href="guest_dashboard.php"
            class="btn btn-guest"
            style="text-decoration:none;"
        >
            <span>👤</span>

            <span data-i18n="guest_login">
                बिना लॉगिन आगे बढ़ें
            </span>

            <span>→</span>
        </a>




        <!-- =================================================
             DIVIDER
             ================================================= -->

        <div class="divider">


            <div class="line"></div>


            <span data-i18n="new_student">

                नए विद्यार्थी

            </span>


            <div class="line"></div>


        </div>



        <!-- =================================================
             CREATE ACCOUNT
             ================================================= -->

        <a
            href="signup.php"
            class="btn btn-create"
            style="text-decoration:none;">


            ➕


            <span data-i18n="create">

                खाता बनाएँ

            </span>


        </a>



        <!-- =================================================
             ABOUT PJMC / POLICY LINKS
             ================================================= -->

        <div class="policy-links">

            <button type="button" class="policy-link pjmc-about-trigger"
                id="pjmcAboutButton" aria-haspopup="dialog"
                aria-controls="pjmcAboutOverlay" aria-expanded="false">
                <span aria-hidden="true">ℹ️</span>
                <span data-i18n="about_pjmc">PJMC के बारे में</span>
            </button>

            <a
                href="privacy-policy.php"
                class="policy-link"
            >
                <span>🔒</span>
                <span>Privacy Policy</span>
            </a>

            <a
                href="delete-account.php"
                class="policy-link"
            >
                <span>🗑️</span>
                <span>Delete Account</span>
            </a>

        </div>


        <!-- =================================================
             CONTACT
             ================================================= -->

        <div class="footer-note">


            <span data-i18n="help">

                मदद चाहिए? संपर्क करें

            </span>


            <a
                href="#"
                class="contact-number"
                aria-label="Call 9117921793"
                onclick="callHelpNumber(event)">

                9117921793

            </a>


        </div>



        <!-- =================================================
             WHATSAPP
             ================================================= -->

        <div class="whatsapp-wrap">


            <a
                class="whatsapp-btn"
                href="https://wa.me/919117921793"
                target="_blank"
                rel="noopener">


                <svg
                    viewBox="0 0 32 32"
                    fill="none"
                    xmlns="http://www.w3.org/2000/svg">


                    <path
                        d="M16.02 3C9.4 3 4 8.37 4 15c0 2.28.63 4.4 1.73 6.22L4 29l7.98-1.66A11.9 11.9 0 0 0 16.02 27C22.65 27 28 21.63 28 15S22.65 3 16.02 3Z"
                        fill="#25D366"/>


                    <path
                        d="M22.1 18.66c-.32-.16-1.9-.94-2.2-1.05-.29-.11-.51-.16-.72.16-.21.32-.83 1.05-1.02 1.26-.19.21-.37.24-.69.08-.32-.16-1.35-.5-2.56-1.58-.95-.85-1.59-1.9-1.78-2.22-.19-.32-.02-.49.14-.65.14-.14.32-.37.48-.56.16-.19.21-.32.32-.53.11-.21.05-.4-.03-.56-.08-.16-.72-1.74-.99-2.38-.26-.63-.53-.54-.72-.55h-.61c-.21 0-.56.08-.85.4-.29.32-1.11 1.09-1.11 2.65 0 1.56 1.14 3.07 1.3 3.28.16.21 2.24 3.42 5.42 4.79.76.33 1.35.53 1.81.68.76.24 1.45.21 2 .13.61-.09 1.9-.78 2.17-1.53.27-.75.27-1.4.19-1.53-.08-.13-.29-.21-.61-.37Z"
                        fill="#fff"/>


                </svg>


            </a>


        </div>


    </div>


</div>



<div id="pjmcLanguageOverlay" class="pjmc-lang-overlay" hidden>
    <section class="pjmc-lang-card" role="dialog" aria-modal="true" aria-labelledby="pjmcLangTitle">
        <div class="pjmc-lang-icon" aria-hidden="true">
            <svg width="29" height="29" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a16 16 0 0 1 0 20M12 2a16 16 0 0 0 0 20"/>
            </svg>
        </div>
        <h2 id="pjmcLangTitle" class="pjmc-lang-title">भाषा चुनें</h2>
        <div class="pjmc-lang-options" role="radiogroup" aria-labelledby="pjmcLangTitle">
            <button type="button" class="pjmc-lang-option" role="radio" aria-checked="true" data-lang="hi" lang="hi"><span class="pjmc-lang-letter" aria-hidden="true">अ</span><span>हिन्दी</span><span class="pjmc-lang-check" aria-hidden="true"></span></button>
            <button type="button" class="pjmc-lang-option" role="radio" aria-checked="false" data-lang="mai" lang="mai"><span class="pjmc-lang-letter" aria-hidden="true">अ</span><span>मैथिली</span><span class="pjmc-lang-check" aria-hidden="true"></span></button>
            <button type="button" class="pjmc-lang-option" role="radio" aria-checked="false" data-lang="en" lang="en"><span class="pjmc-lang-letter" aria-hidden="true">A</span><span>English</span><span class="pjmc-lang-check" aria-hidden="true"></span></button>
        </div>
        <label class="pjmc-lang-remember"><input type="checkbox" id="pjmcLangRemember"><span id="pjmcLangRememberText">मेरी पसंद याद रखें</span></label>
        <button type="button" class="pjmc-lang-continue" id="pjmcLangContinue">आगे बढ़ें</button>
    </section>
</div>

<div id="pjmcAboutOverlay" class="pjmc-lang-overlay pjmc-about-overlay" hidden>
    <section class="pjmc-lang-card pjmc-about-card" role="dialog" aria-modal="true" aria-labelledby="pjmcAboutTitle">
        <div class="pjmc-about-top">
            <button type="button" class="pjmc-about-x" id="pjmcAboutX" aria-label="बंद करें">×</button>
        </div>
        <div class="pjmc-about-mark" aria-hidden="true"><span>🎓</span><strong>PJMC</strong></div>
        <h2 class="pjmc-about-heading" id="pjmcAboutTitle" data-i18n="school">पवन झा मैथमेटिक्स क्लासेज</h2>
        <p class="pjmc-about-motto" data-i18n="about_motto">सीखें • सोचें • आगे बढ़ें</p>
        <p class="pjmc-about-intro" data-i18n="about_intro">बेहतर शिक्षा, आधुनिक तकनीक और विद्यार्थियों के उज्ज्वल भविष्य के लिए एक प्रयास।</p>
        <div class="pjmc-about-details">
            <div class="pjmc-about-row">
                <span class="pjmc-about-row-icon" aria-hidden="true">🎓</span>
                <div><strong data-i18n="about_classes">कक्षा 6–12</strong><small data-i18n="about_subjects">गणित, विज्ञान और अंग्रेज़ी</small></div>
            </div>
            <div class="pjmc-about-row">
                <span class="pjmc-about-row-icon" aria-hidden="true">👨‍💻</span>
                <div><strong data-i18n="about_founder_name">शिवम</strong><small data-i18n="about_founder">PJMC के संस्थापक</small></div>
            </div>
            <div class="pjmc-about-row">
                <span class="pjmc-about-row-icon" aria-hidden="true">📱</span>
                <div><strong>PJMC Student App</strong><small data-i18n="about_platform">आधिकारिक शैक्षणिक मंच</small></div>
            </div>
        </div>
        <p class="pjmc-about-copyright" data-i18n="about_copyright">© 2026 PJMC. सर्वाधिकार सुरक्षित।</p>
        <button type="button" class="pjmc-lang-continue" id="pjmcAboutClose" data-i18n="about_close">बंद करें</button>
    </section>
</div>

<script>

/* =========================================================
   LANGUAGE DATA
   ========================================================= */

const loginLanguages={


    mai:{

        about_pjmc: "PJMC केर विषयमे",
        about_motto: "सीखू • सोचू • आगाँ बढ़ू",
        about_intro: "नीक शिक्षा, आधुनिक तकनीक आ विद्यार्थीसभक उज्ज्वल भविष्य लेल एक प्रयास।",
        about_classes: "कक्षा 6–12",
        about_subjects: "गणित, विज्ञान आ अंग्रेजी",
        about_founder_name: "शिवम",
        about_founder: "PJMC केर संस्थापक",
        about_platform: "आधिकारिक शैक्षणिक मंच",
        about_copyright: "© 2026 PJMC. सभ अधिकार सुरक्षित।",
        about_close: "बंद करू",

        wrong_password:
        "अरे! पासवर्ड तऽ गलत पड़ि गेल 😅 एक बेर फेर सँ कोशिश करू!",

        not_registered:
        "ई मोबाइल नंबर एखन धरि रजिस्टर नहि अछि 📱",

        pending:
        "अहाँक खाता Admin बाबू लग स्वीकृति लेल बैसल अछि 😄",

        inactive:
        "अहाँक खाता एखन Admin बाबू लग😅 स्वीकृति लेल प्रतीक्षा में अछि😒 अगर बहुत जल्दी यऽ तऽ 9117921793 पर संपर्क करू।🙄",

        school:
        "पवन झा मैथमेटिक्स क्लासेज",

        address:
        "वार्ड नं.-01, सुखपुर, सुपौल, बिहार-852130",

        welcome:
        "👋 फेर सँ आबि गेलहुँ! स्वागत अछि 😄",

        welcome_sub:
        "चलू, अपन मोबाइल नंबर आ पासवर्ड दिअ, पढ़ाइमे प्रवेश करू 😄",

        mobile:
        "मोबाइल नंबर दिअ 📱",

        mobile_placeholder:
        "अपन फोन नंबर दियो",

        password:
        "पासवर्ड याद छै? 😜",

        password_placeholder:
        "अपन पासवर्ड भरू आ आगाँ बढ़हु।।",

        forgot:
        "पासवर्ड बिसरि गेलहुँ त एतो छुऊ? 😅",

        login:
        "लॉगिन करू 🚪",

        new_student:
        "नव विद्यार्थी सभ, एतय ध्यान दिअ 👀",

        create:
        "नव खाता बनाउ, पढ़ाइ शुरू करू 😎",

        guest_login:
        "बिना लॉगिन आगाँ बढ़ू 👤",

        help:
        "किछु गड़बड़ छै? हमरा सँ बाजू 😄"

    },


    hi:{

        about_pjmc: "PJMC के बारे में",
        about_motto: "सीखें • सोचें • आगे बढ़ें",
        about_intro: "बेहतर शिक्षा, आधुनिक तकनीक और विद्यार्थियों के उज्ज्वल भविष्य के लिए एक प्रयास।",
        about_classes: "कक्षा 6–12",
        about_subjects: "गणित, विज्ञान और अंग्रेज़ी",
        about_founder_name: "शिवम",
        about_founder: "PJMC के संस्थापक",
        about_platform: "आधिकारिक शैक्षणिक मंच",
        about_copyright: "© 2026 PJMC. सर्वाधिकार सुरक्षित।",
        about_close: "बंद करें",

        wrong_password:
        "गलत पासवर्ड।",

        not_registered:
        "मोबाइल नंबर पंजीकृत नहीं है।",

        pending:
        "एडमिन की स्वीकृति की प्रतीक्षा है।",

        inactive:
        "आपका खाता सक्रिय नहीं है। स्वीकृति के लिए 9117921793 पर संपर्क करें।",

        school:
        "पवन झा मैथमेटिक्स क्लासेज",

        address:
        "वार्ड नं.-01, सुखपुर, सुपौल, बिहार-852130",

        welcome:
        "👋 आपका फिर से स्वागत है!",

        welcome_sub:
        "लॉगिन करने के लिए अपना मोबाइल नंबर और पासवर्ड दर्ज करें",

        mobile:
        "मोबाइल नंबर",

        mobile_placeholder:
        "मोबाईल नंबर डाले",

        password:
        "पासवर्ड",

        password_placeholder:
        "अपना पासवर्ड दें",

        forgot:
        "पासवर्ड भूल गए?",

        login:
        "लॉगिन करें",

        new_student:
        "नए विद्यार्थी",

        create:
        "खाता बनाएँ",

        guest_login:
        "बिना लॉगिन आगे बढ़ें",

        help:
        "मदद चाहिए? संपर्क करें"

    },


    en:{

        about_pjmc: "About PJMC",
        about_motto: "Learn • Think • Achieve",
        about_intro: "An initiative for better education, modern technology and a brighter future for students.",
        about_classes: "Classes 6–12",
        about_subjects: "Mathematics, Science & English",
        about_founder_name: "Shivam",
        about_founder: "Founder of PJMC",
        about_platform: "Official Learning Platform",
        about_copyright: "© 2026 PJMC. All Rights Reserved.",
        about_close: "Close",

        wrong_password:
        "Wrong Password.",

        not_registered:
        "Mobile Number Not Registered.",

        pending:
        "Waiting for Admin Approval.",

        inactive:
        "Your account is not active. Call 9117921793 For Approval",

        school:
        "Pawan Jha Mathematics Classes",

        address:
        "Ward No-01, Sukhpur, Supaul, Bihar-852130",

        welcome:
        "👋 Welcome Back!",

        welcome_sub:
        "Plese Enter Your Registerd Mobile Number And Password For Login",

        mobile:
        "Mobile Number",

        mobile_placeholder:
        "Enter Mobile Number",

        password:
        "Password",

        password_placeholder:
        "Enter Your Password",

        forgot:
        "Forgot Password?",

        login:
        "Login",

        new_student:
        "NEW STUDENT",

        create:
        "Create an Account",

        guest_login:
        "Continue as Guest",

        help:
        "Need help? Contact"

    }

};



/* =========================================================
   APPLY LANGUAGE
   ========================================================= */

function applyLoginLanguage(lang){


    const t =
        loginLanguages[lang] ||
        loginLanguages.hi;


    /* TEXT */

    document
        .querySelectorAll("[data-i18n]")
        .forEach(function(el){


            const key =
                el.getAttribute("data-i18n");


            if(t[key] !== undefined){

                el.textContent =
                    t[key];

            }

        });



    /* PLACEHOLDERS */

    document
        .querySelectorAll("[data-placeholder-i18n]")
        .forEach(function(el){


            const key =
                el.getAttribute(
                    "data-placeholder-i18n"
                );


            if(t[key] !== undefined){

                el.setAttribute(
                    "placeholder",
                    t[key]
                );

            }

        });



    /* ERROR MESSAGE */

    const errorBox =
        document.getElementById(
            "loginError"
        );


    if(errorBox){


        const errorKey =
            errorBox.getAttribute(
                "data-error-key"
            );


        if(
            errorKey &&
            t[errorKey] !== undefined
        ){

            errorBox.textContent =
                t[errorKey];

        }

    }


    /* The dashboard uses this same key. Keep the old key compatible. */
    currentLoginLanguage = lang;
    document.documentElement.lang = lang;
    writeLoginPreference('pjmc_language', lang);
    writeLoginPreference('studentLoginLanguage', lang);

}



/* PJMC — one language preference for Login and Dashboard */
const languageNames = {hi:'हिन्दी', mai:'मैथिली', en:'English'};
const languagePopupWords = {
    hi:{title:'भाषा चुनें',remember:'मेरी पसंद याद रखें',next:'आगे बढ़ें'},
    mai:{title:'भाषा चुनू',remember:'हमर पसिन याद राखू',next:'आगाँ बढ़ू'},
    en:{title:'Choose Language',remember:'Remember my choice',next:'Continue'}
};
function readLoginPreference(key){try{return localStorage.getItem(key);}catch(_){return null;}}
function writeLoginPreference(key,value){try{localStorage.setItem(key,value);}catch(_){}}
function removeLoginPreference(key){try{localStorage.removeItem(key);}catch(_){}}
function validLoginLanguage(lang){return Object.prototype.hasOwnProperty.call(languageNames,lang);}
const sharedLanguage=readLoginPreference('pjmc_language');
const legacyLanguage=readLoginPreference('studentLoginLanguage');
let currentLoginLanguage=validLoginLanguage(sharedLanguage)?sharedLanguage:(validLoginLanguage(legacyLanguage)?legacyLanguage:'hi');
let pendingLoginLanguage=currentLoginLanguage;
const languageButton=document.getElementById('languageButton');
const languageCurrent=document.getElementById('languageCurrent');
const languageOverlay=document.getElementById('pjmcLanguageOverlay');
const languagePhone=document.querySelector('.phone');
const rememberChoice=document.getElementById('pjmcLangRemember');
const languageContinue=document.getElementById('pjmcLangContinue');
const languageOptions=Array.from(languageOverlay.querySelectorAll('.pjmc-lang-option'));
let previousLanguageFocus=null;
let requiredLanguageChoice=false;
let languagePickerClosing=false;

function updateLanguagePicker(lang){languageCurrent.textContent=languageNames[lang];}
function renderLanguageChoice(lang){
    pendingLoginLanguage=lang;
    const words=languagePopupWords[lang];
    document.getElementById('pjmcLangTitle').textContent=words.title;
    document.getElementById('pjmcLangRememberText').textContent=words.remember;
    languageContinue.textContent=words.next;
    languageOverlay.lang=lang;
    languageOptions.forEach(option=>{
        const selected=option.dataset.lang===lang;
        option.setAttribute('aria-checked',String(selected));
        option.tabIndex=selected?0:-1;
    });
}
function openLanguagePicker(required){
    if(languagePickerClosing || !languageOverlay.hidden)return;
    requiredLanguageChoice=required;
    previousLanguageFocus=document.activeElement;
    rememberChoice.checked=readLoginPreference('pjmc_language_remember')==='1';
    renderLanguageChoice(currentLoginLanguage);
    languageOverlay.hidden=false;
    languagePhone.inert=true;
    document.body.classList.add('pjmc-lang-open');
    languageButton.setAttribute('aria-expanded','true');
    languageOptions.find(option=>option.dataset.lang===pendingLoginLanguage).focus({preventScroll:true});
}
function closeLanguagePicker(){
    if(languagePickerClosing || languageOverlay.hidden)return;
    languagePickerClosing=true;
    let fallbackTimer;
    function finishClose(){
        clearTimeout(fallbackTimer);
        languageOverlay.removeEventListener('animationend',onCloseAnimationEnd);
        languageOverlay.hidden=true;
        languageOverlay.classList.remove('pjmc-lang-closing');
        languagePhone.inert=false;
        document.body.classList.remove('pjmc-lang-open');
        languageButton.setAttribute('aria-expanded','false');
        languagePickerClosing=false;
        const target=previousLanguageFocus&&previousLanguageFocus!==document.body?previousLanguageFocus:languageButton;
        target.focus({preventScroll:true});
    }
    function onCloseAnimationEnd(event){
        if(event.target===languageOverlay && event.animationName==='pjmcLangBackdropOut')finishClose();
    }
    if(window.matchMedia('(prefers-reduced-motion: reduce)').matches){
        finishClose();
        return;
    }
    languageOverlay.addEventListener('animationend',onCloseAnimationEnd);
    languageOverlay.classList.add('pjmc-lang-closing');
    fallbackTimer=setTimeout(finishClose,450);
}
languageButton.addEventListener('click',()=>openLanguagePicker(false));
languageOptions.forEach((option,index)=>{
    option.addEventListener('click',()=>{
        if(!languagePickerClosing)renderLanguageChoice(option.dataset.lang);
    });
    option.addEventListener('keydown',event=>{
        const directions={ArrowLeft:-1,ArrowUp:-1,ArrowRight:1,ArrowDown:1};
        if(!Object.prototype.hasOwnProperty.call(directions,event.key))return;
        event.preventDefault();
        const next=languageOptions[(index+directions[event.key]+languageOptions.length)%languageOptions.length];
        renderLanguageChoice(next.dataset.lang);next.focus();
    });
});
languageContinue.addEventListener('click',()=>{
    if(languagePickerClosing)return;
    applyLoginLanguage(pendingLoginLanguage);
    updateLanguagePicker(pendingLoginLanguage);
    if(rememberChoice.checked){writeLoginPreference('pjmc_language_remember','1');}
    else{removeLoginPreference('pjmc_language_remember');}
    closeLanguagePicker();
});
languageOverlay.addEventListener('keydown',event=>{
    if(languagePickerClosing){event.preventDefault();event.stopPropagation();return;}
    if(event.key==='Escape'){
        event.preventDefault();
        if(!requiredLanguageChoice)closeLanguagePicker();
    }else if(event.key==='Tab'){
        const first=languageOptions.find(option=>option.tabIndex===0);
        if(event.shiftKey&&document.activeElement===first){event.preventDefault();languageContinue.focus();}
        else if(!event.shiftKey&&document.activeElement===languageContinue){event.preventDefault();first.focus();}
    }
});
applyLoginLanguage(currentLoginLanguage);
updateLanguagePicker(currentLoginLanguage);
/* A submitted login must retain its selected language without interrupting the
   existing authentication success/error animation. Ask on a new GET only. */
const freshLoginPage=<?php echo (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') ? 'true' : 'false'; ?>;
if(freshLoginPage && !(validLoginLanguage(sharedLanguage)&&readLoginPreference('pjmc_language_remember')==='1')){
    openLanguagePicker(true);
}


function callHelpNumber(event){

    event.preventDefault();
    event.stopPropagation();

    window.location.href = "tel:+919117921793";
}


/* =========================================================
   PASSWORD SHOW / HIDE
   ========================================================= */

function togglePwd(){


    const p =
        document.getElementById(
            'pwd'
        );


    p.type =
        p.type === 'password'
        ? 'text'
        : 'password';

}



/* =========================================================
   PREMIUM GLASS LOGIN ANIMATION CONTROLLER
   Existing authentication + language logic remains untouched.
   ========================================================= */
(function(){

    const overlay = document.getElementById('loginAnimationOverlay');
    const card = document.getElementById('loginAnimationCard');
    const title = document.getElementById('loginAnimationTitle');
    const subtitle = document.getElementById('loginAnimationSubtitle');
    const icon = document.getElementById('loginAnimationIconText');
    const progress = document.getElementById('loginProgressBar');
    const progressPercent = document.getElementById('loginProgressPercent');
    const progressLabel = document.getElementById('loginProgressLabel');
    const form = document.querySelector('form');
    const steps = [
        document.getElementById('loginStep1'),
        document.getElementById('loginStep2'),
        document.getElementById('loginStep3'),
        document.getElementById('loginStep4')
    ];

    if(!overlay){
        return;
    }

    const success = <?php echo $login_success ? 'true' : 'false'; ?>;
    const successName = <?php
        echo json_encode(
            $success_student_name,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    ?>;
    const errorKey = <?php
        echo json_encode(
            $error_key,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    ?>;

    const animationTexts = {
        mai: {
            authenticating: 'प्रमाण जाँचि रहल छी',
            verifying: 'जानकारी सत्यापित भऽ रहल अछि',
            signing: 'खाता खोलल जा रहल अछि',
            success: 'स्वागत अछि, {name}!',
            successSub: 'अहाँक डैशबोर्ड तैयार अछि',
            wrong_password: 'पासवर्ड गलत अछि',
            wrong_password_sub: 'कृपया पासवर्ड जाँचू आ फेर कोशिश करू।',
            not_registered: 'खाता पंजीकृत नहि अछि',
            not_registered_sub: 'ई मोबाइल नंबर अभी तक रजिस्टर नहि अछि।',
            pending: 'स्वीकृति बाकी अछि',
            pending_sub: 'अहाँक खाता Admin केर स्वीकृति के प्रतीक्षा मे अछि।',
            inactive: 'खाता सक्रिय नहि अछि',
            inactive_sub: 'खाता सक्रिय कराबय लेल संस्थान सँ संपर्क करू।',
            login_error: 'लॉगिन नहि भऽ सकल',
            login_error_sub: 'कृपया फेर सँ कोशिश करू।'
        },
        hi: {
            authenticating: 'प्रमाण जाँचे जा रहे हैं',
            verifying: 'जानकारी सत्यापित हो रही है',
            signing: 'खाता खोला जा रहा है',
            success: 'स्वागत है, {name}!',
            successSub: 'आपका दिन शुभ हो',
            wrong_password: 'पासवर्ड गलत है',
            wrong_password_sub: 'कृपया पासवर्ड जाँचें और फिर कोशिश करें।',
            not_registered: 'खाता पंजीकृत नहीं है',
            not_registered_sub: 'यह मोबाइल नंबर अभी तक पंजीकृत नहीं है।',
            pending: 'स्वीकृति बाकी है',
            pending_sub: 'आपका खाता एडमिन की स्वीकृति की प्रतीक्षा में है।',
            inactive: 'खाता सक्रिय नहीं है',
            inactive_sub: 'खाता सक्रिय कराने के लिए संस्थान से संपर्क करें।',
            login_error: 'लॉगिन नहीं हो सका',
            login_error_sub: 'कृपया फिर से कोशिश करें।'
        },
        en: {
            authenticating: 'Authenticating',
            verifying: 'Verifying',
            signing: 'Signing in',
            success: 'Welcome, {name}!',
            successSub: 'Your dashboard is ready',
            wrong_password: 'Incorrect Password',
            wrong_password_sub: 'Please check your password and try again.',
            not_registered: 'Account Not Registered',
            not_registered_sub: 'This mobile number is not registered.',
            pending: 'Approval Pending',
            pending_sub: 'Your account is waiting for admin approval.',
            inactive: 'Account Inactive',
            inactive_sub: 'Please contact the institute to activate your account.',
            login_error: 'Unable to Sign In',
            login_error_sub: 'Please try again.'
        }
    };

    function getLanguage(){
        return currentLoginLanguage;
    }

    function dotTitle(text){
        return text +
            '<span class="login-animation-dots">' +
                '<i></i><i></i><i></i>' +
            '</span>';
    }

    function openOverlay(type){
        overlay.classList.remove('success','error','pending');
        if(type){
            overlay.classList.add(type);
        }
        overlay.classList.add('show');
        overlay.setAttribute('aria-hidden','false');
    }

    function closeOverlay(){
        overlay.classList.remove('show','success','error','pending');
        overlay.setAttribute('aria-hidden','true');
    }

    function setProgress(value, label){
        const safeValue = Math.max(0, Math.min(100, value));
        if(progress){
            progress.style.width = safeValue + '%';
        }
        if(progressPercent){
            progressPercent.textContent = Math.round(safeValue) + '%';
        }
        if(progressLabel && label){
            progressLabel.textContent = label;
        }
    }

    function activateStep(index){
        steps.forEach(function(step, i){
            if(!step){ return; }
            step.classList.toggle('active', i <= index);
        });
    }

    function setStage(stage, lang){
        if(stage === 1){
            icon.textContent = '🔐';
            title.innerHTML = dotTitle(lang.authenticating);
            subtitle.textContent =
                getLanguage() === 'en'
                ? 'Checking your credentials'
                : (getLanguage() === 'mai'
                    ? 'अहाँक लॉगिन विवरण जाँचल जा रहल अछि'
                    : 'आपकी लॉगिन जानकारी जाँची जा रही है');
            activateStep(0);
            setProgress(20, getLanguage() === 'en' ? 'SECURE LOGIN' : 'SECURE LOGIN');
        }

        if(stage === 2){
            icon.textContent = '🔎';
            title.innerHTML = dotTitle(lang.verifying);
            subtitle.textContent =
                getLanguage() === 'en'
                ? 'Confirming your account'
                : (getLanguage() === 'mai'
                    ? 'अहाँक खाता सुनिश्चित कएल जा रहल अछि'
                    : 'आपका खाता सत्यापित किया जा रहा है');
            activateStep(1);
            setProgress(48, getLanguage() === 'en' ? 'VERIFYING ACCOUNT' : 'ACCOUNT VERIFY');
        }

        if(stage === 3){
            icon.textContent = '🚀';
            title.innerHTML = dotTitle(lang.signing);
            subtitle.textContent =
                getLanguage() === 'en'
                ? 'Preparing your dashboard'
                : (getLanguage() === 'mai'
                    ? 'अहाँक डैशबोर्ड तैयार भऽ रहल अछि'
                    : 'आपका डैशबोर्ड तैयार हो रहा है');
            activateStep(2);
            setProgress(76, getLanguage() === 'en' ? 'OPENING DASHBOARD' : 'OPENING DASHBOARD');
        }
    }

    function showWelcome(lang){
        overlay.classList.add('success');
        activateStep(3);
        icon.textContent = '✓';

        const safeName = successName || 'Student';
        const welcomeTemplate = lang.success || 'Welcome, {name}!';
        const welcomeParts = welcomeTemplate.split('{name}');

        title.innerHTML =
            escapeHtml(welcomeParts[0] || '') +
            '<span class="welcome-name">' +
                escapeHtml(safeName) +
            '</span>' +
            escapeHtml(welcomeParts[1] || '');

        subtitle.textContent = lang.successSub || '';
        setProgress(100, 'READY');
    }

    function escapeHtml(value){
        return String(value)
            .replace(/&/g,'&amp;')
            .replace(/</g,'&lt;')
            .replace(/>/g,'&gt;')
            .replace(/"/g,'&quot;')
            .replace(/'/g,'&#039;');
    }

    function playSuccess(){
        const lang = animationTexts[getLanguage()] || animationTexts.hi;
        openOverlay();
        setStage(1,lang);

        window.setTimeout(function(){
            setStage(2,lang);
        }, 420);

        window.setTimeout(function(){
            setStage(3,lang);
        }, 840);

        window.setTimeout(function(){
            showWelcome(lang);
        }, 1210);

        window.setTimeout(function(){
            window.location.replace('dashboard.php');
        }, 2250);
    }

    function playError(key){
        const lang = animationTexts[getLanguage()] || animationTexts.hi;
        const knownKey = lang[key] ? key : 'login_error';
        const isPending = key === 'pending';

        openOverlay(isPending ? 'pending' : 'error');
        setStage(1,lang);

        window.setTimeout(function(){
            setStage(2,lang);
        }, 420);

        window.setTimeout(function(){
            icon.textContent =
                isPending ? '⏳' :
                key === 'inactive' ? '⚠' :
                key === 'login_error' ? '⚠' : '✕';

            title.textContent = lang[knownKey] || lang.login_error;
            subtitle.textContent =
                lang[knownKey + '_sub'] || lang.login_error_sub;

            activateStep(3);
            setProgress(100, 'CHECK COMPLETE');

            if(key === 'wrong_password' ||
               key === 'not_registered' ||
               key === 'login_error'){
                if(card){
                    card.classList.remove('login-shake');
                    void card.offsetWidth;
                    card.classList.add('login-shake');
                }
            }
        }, 840);

        window.setTimeout(function(){
            closeOverlay();
        }, 2050);
    }

    /* Immediate visual feedback when the button is tapped. */
    if(form){
        form.addEventListener('submit',function(event){
            if(form.dataset.loginAnimating === '1'){
                event.preventDefault();
                return;
            }

            form.dataset.loginAnimating = '1';
            event.preventDefault();

            const button = form.querySelector('button[name="login"]');

            if(button){
                button.disabled = true;
                button.style.pointerEvents = 'none';
                button.setAttribute('aria-busy','true');
            }

            const lang =
                animationTexts[getLanguage()] || animationTexts.hi;

            openOverlay();
            setStage(1,lang);

            /*
             * Preserve the original POST condition exactly:
             * $_POST['login'] must still exist.
             */
            const loginField = document.createElement('input');
            loginField.type = 'hidden';
            loginField.name = 'login';
            loginField.value = '1';
            loginField.dataset.loginAnimationField = '1';
            form.appendChild(loginField);

            /* Keep the FIRST login popup visible for a full 2 seconds.
             * Everything after the server response remains unchanged.
             */
            window.setTimeout(function(){
                HTMLFormElement.prototype.submit.call(form);
            }, 4000);
        });
    }

    /* Successful POST: show the complete, slower premium glass sequence. */
    if(success){
        window.setTimeout(playSuccess, 45);
        return;
    }

    /* Failed POST: show the specific animated result, then return to form. */
    if(errorKey){
        window.setTimeout(function(){
            playError(errorKey);
        }, 45);
    }

})();


/* =========================================================
   SMART SCREEN AUTO-FIT
   ========================================================= */

(function(){

    function fitLoginScreen(){

        const phone = document.querySelector('.phone');

        if(!phone){
            return;
        }

        /* Reset first so the natural content height can be measured. */
        phone.style.setProperty('--phone-zoom','1');

        /* Only auto-fit on phone-sized viewports. */
        if(window.innerWidth > 600){
            return;
        }

        const viewportHeight = window.visualViewport
            ? window.visualViewport.height
            : window.innerHeight;

        /* Small safety space prevents the last element touching the edge. */
        const availableHeight = Math.max(320, viewportHeight - 6);

        const contentHeight = phone.scrollHeight;

        if(contentHeight <= availableHeight){

            phone.style.setProperty('--phone-zoom','1');
            return;
        }

        let scale = availableHeight / contentHeight;

        /* Never enlarge. Keep a comfortable minimum for readability. */
        scale = Math.min(1, Math.max(.78, scale));

        phone.style.setProperty('--phone-zoom',scale.toFixed(4));

    }

    function scheduleFit(){

        requestAnimationFrame(function(){
            requestAnimationFrame(fitLoginScreen);
        });

    }

    window.addEventListener('load',scheduleFit);
    window.addEventListener('resize',scheduleFit);
    window.addEventListener('orientationchange',scheduleFit);

    if(window.visualViewport){

        window.visualViewport.addEventListener('resize',scheduleFit);

    }

    scheduleFit();

})();


/* =========================================================
   SERVICE WORKER
   ========================================================= */

if(
    'serviceWorker' in navigator
){

    window.addEventListener(
        'load',
        function(){


            navigator.serviceWorker
                .register('sw.js')


                .then(
                    function(registration){

                        console.log(
                            'Service Worker Registered'
                        );

                    }
                )


                .catch(
                    function(error){

                        console.log(
                            'Service Worker Error:',
                            error
                        );

                    }
                );

        }
    );

}

</script>


<script>
/* About PJMC — independent dialog, using the existing selected language. */
(function(){
    const overlay=document.getElementById('pjmcAboutOverlay');
    const trigger=document.getElementById('pjmcAboutButton');
    const closeX=document.getElementById('pjmcAboutX');
    const closeButton=document.getElementById('pjmcAboutClose');
    let closing=false;
    let timer;
    function openAbout(){
        if(closing || !overlay.hidden || !languageOverlay.hidden ||
            document.getElementById('loginAnimationOverlay').classList.contains('show'))return;
        const words=loginLanguages[currentLoginLanguage] || loginLanguages.hi;
        overlay.lang=currentLoginLanguage;
        closeX.setAttribute('aria-label',words.about_close);
        overlay.hidden=false;
        languagePhone.inert=true;
        document.body.classList.add('pjmc-lang-open');
        trigger.setAttribute('aria-expanded','true');
        closeButton.focus({preventScroll:true});
    }
    function finishClose(){
        clearTimeout(timer);
        overlay.removeEventListener('animationend',onEnd);
        overlay.hidden=true;
        overlay.classList.remove('pjmc-lang-closing');
        languagePhone.inert=false;
        document.body.classList.remove('pjmc-lang-open');
        trigger.setAttribute('aria-expanded','false');
        closing=false;
        trigger.focus({preventScroll:true});
    }
    function onEnd(event){
        if(event.target===overlay && event.animationName==='pjmcLangBackdropOut')finishClose();
    }
    function closeAbout(){
        if(closing || overlay.hidden)return;
        closing=true;
        if(window.matchMedia('(prefers-reduced-motion: reduce)').matches){finishClose();return;}
        overlay.addEventListener('animationend',onEnd);
        overlay.classList.add('pjmc-lang-closing');
        timer=setTimeout(finishClose,450);
    }
    trigger.addEventListener('click',openAbout);
    closeX.addEventListener('click',closeAbout);
    closeButton.addEventListener('click',closeAbout);
    overlay.addEventListener('click',event=>{if(event.target===overlay)closeAbout();});
    overlay.addEventListener('keydown',event=>{
        if(closing){event.preventDefault();return;}
        if(event.key==='Escape'){event.preventDefault();closeAbout();}
        else if(event.key==='Tab'){
            if(event.shiftKey && document.activeElement===closeX){event.preventDefault();closeButton.focus();}
            else if(!event.shiftKey && document.activeElement===closeButton){event.preventDefault();closeX.focus();}
        }
    });
})();
</script>

<!-- Common Fixed Bottom Navigation -->




<script>
/* =========================================================
   PRESS / HOLD / RELEASE WATER WAVE
   Works with touch, mouse, and keyboard. Existing click,
   form-submit, and navigation behavior is not intercepted.
   ========================================================= */
(function(){
    const selector = [
        "button",
        "a.btn",
        'a[class*="btn"]',
        "a.policy-link",
        "a.contact-number",
        ".toggle-eye"
    ].join(",");

    const controls = Array.from(document.querySelectorAll(selector));
    const pressedControls = new Set();

    function press(control){
        if (!control || control.disabled) return;
        control.classList.add("pjmc-wave-target", "pjmc-wave-active");
        pressedControls.add(control);
    }

    function release(control){
        if (!control) return;
        control.classList.remove("pjmc-wave-active");
        pressedControls.delete(control);
    }

    function releaseAll(){
        pressedControls.forEach(function(control){
            control.classList.remove("pjmc-wave-active");
        });
        pressedControls.clear();
    }

    controls.forEach(function(control){
        control.classList.add("pjmc-wave-target");

        control.addEventListener("pointerdown", function(event){
            if (event.isPrimary === false) return;
            if (event.pointerType === "mouse" && event.button !== 0) return;
            press(control);
        }, {passive:true});

        control.addEventListener("pointerleave", function(event){
            if (event.pointerType === "mouse") release(control);
        });

        control.addEventListener("keydown", function(event){
            if ((event.key === " " || event.key === "Enter") && !event.repeat) {
                press(control);
            }
        });

        control.addEventListener("keyup", function(event){
            if (event.key === " " || event.key === "Enter") release(control);
        });

        control.addEventListener("blur", function(){
            release(control);
        });
    });

    /* Also reset if the pointer is released outside the pressed control. */
    document.addEventListener("pointerup", releaseAll, true);
    document.addEventListener("pointercancel", releaseAll, true);
    window.addEventListener("blur", releaseAll);
})();
</script>

</body>
</html>