
<?php

error_reporting(E_ALL);
ini_set('display_errors', '0');

/*
|--------------------------------------------------------------------------
| PJMC GUEST DASHBOARD 2.0
|--------------------------------------------------------------------------
| File: student/guest_dashboard.php
|
| - Existing Student Dashboard unchanged
| - Existing Student Login unchanged
| - Anonymous Guest Analytics preserved
| - Student Dashboard card design
| - Account Required Popup
| - Public Solar System access
| - Hindi / Maithili / English
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {

    session_name('PJMC_STUDENT_SESSION');

    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30,
        'path' => '/',
        'secure' => (
            !empty($_SERVER['HTTPS']) &&
            $_SERVER['HTTPS'] !== 'off'
        ),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

date_default_timezone_set('Asia/Kolkata');

/*
|--------------------------------------------------------------------------
| ALREADY LOGGED-IN STUDENT
|--------------------------------------------------------------------------
*/

if ((int)($_SESSION['student_id'] ?? 0) > 0) {

    header('Location: dashboard.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| GUEST SESSION
|--------------------------------------------------------------------------
*/

$_SESSION['guest_mode'] = true;

if (empty($_SESSION['guest_visitor_id'])) {

    try {

        $_SESSION['guest_visitor_id'] =
            bin2hex(random_bytes(32));

    } catch (Throwable $e) {

        $_SESSION['guest_visitor_id'] =
            hash(
                'sha256',
                uniqid('', true) . microtime(true)
            );
    }
}

require_once __DIR__ . '/../config.php';

/*
|--------------------------------------------------------------------------
| GUEST ANALYTICS
|--------------------------------------------------------------------------
*/

function pjmcGuestTrack(
    PDO $conn,
    string $eventName,
    string $pagePath = 'guest_dashboard'
): void {

    try {

        $visitorId = (string)(
            $_SESSION['guest_visitor_id'] ?? ''
        );

        if ($visitorId === '') {
            return;
        }

        if (function_exists('mb_substr')) {

            $eventName = mb_substr($eventName, 0, 80);
            $pagePath = mb_substr($pagePath, 0, 255);

        } else {

            $eventName = substr($eventName, 0, 80);
            $pagePath = substr($pagePath, 0, 255);
        }

        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $eventName)) {
            return;
        }

        $stmt = $conn->prepare("
            INSERT INTO app_analytics
            (
                visitor_id,
                student_id,
                mode,
                event_name,
                page_path,
                created_at
            )
            VALUES
            (
                ?,
                NULL,
                'guest',
                ?,
                ?,
                NOW()
            )
        ");

        $stmt->execute([
            $visitorId,
            $eventName,
            $pagePath
        ]);

    } catch (Throwable $e) {

        error_log(
            'PJMC Guest Dashboard Analytics Error: ' .
            $e->getMessage()
        );
    }
}

pjmcGuestTrack(
    $conn,
    'guest_dashboard_open',
    'guest_dashboard'
);

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

/*
|--------------------------------------------------------------------------
| ROUTES
|--------------------------------------------------------------------------
*/

$signupUrl =
    'https://shivamonline.gt.tc/student/signup.php';

$loginUrl =
    '/student/login.php';

$solarSystemUrl =
    'https://xivam-jha.github.io/pjmc_solar_system/';

$websiteUrl =
    'https://shivamonline.gt.tc';

$courseUrl =
    'https://www.magnetbrains.com/';

/*
|--------------------------------------------------------------------------
| ESCAPE
|--------------------------------------------------------------------------
*/

function pjmcGuestEscape($value): string {

    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| DASHBOARD CARDS
|--------------------------------------------------------------------------
| Same order as the existing Student Dashboard.
|--------------------------------------------------------------------------
*/

$guestCards = [

    [
        'key' => 'my_profile',
        'title' => 'My Profile',
        'icon' => 'fa-user',
        'event' => 'guest_locked_profile',
        'page' => 'profile',
        'locked' => true
    ],

    [
        'key' => 'notifications',
        'title' => 'Notifications',
        'icon' => 'fa-bell',
        'event' => 'guest_locked_notifications',
        'page' => 'notifications',
        'locked' => true
    ],

    [
        'key' => 'fees',
        'title' => 'Fees',
        'icon' => 'fa-indian-rupee-sign',
        'event' => 'guest_locked_fees',
        'page' => 'fees',
        'locked' => true
    ],

    [
        'key' => 'games',
        'title' => 'Games',
        'icon' => 'fa-gamepad',
        'event' => 'guest_games_open',
        'page' => 'games',
        'locked' => false,
        'url' => '/student/games/index.php',
        'subtitle' => 'play_games',
        'subtitle_text' => 'Play & Learn'
    ],

    [
        'key' => 'documents',
        'title' => 'Documents',
        'icon' => 'fa-folder-open',
        'event' => 'guest_locked_documents',
        'page' => 'documents',
        'locked' => true
    ],

    [
        'key' => 'gallery',
        'title' => 'Gallery',
        'icon' => 'fa-images',
        'event' => 'guest_gallery_open',
        'page' => 'gallery',
        'locked' => true
    ],

    [
        'key' => 'study_material',
        'title' => 'Study Material',
        'icon' => 'fa-book-open',
        'event' => 'guest_study_open',
        'page' => 'study',
        'locked' => true
    ],

    [
        'key' => 'homework',
        'title' => 'Homework',
        'icon' => 'fa-book-open-reader',
        'event' => 'guest_locked_homework',
        'page' => 'homework',
        'locked' => true
    ],

    [
        'key' => 'student_art',
        'title' => 'Student Art',
        'icon' => 'fa-palette',
        'event' => 'guest_locked_student_art',
        'page' => 'student_art',
        'locked' => true
    ],

    [
        'key' => 'results',
        'title' => 'Results',
        'icon' => 'fa-square-poll-vertical',
        'event' => 'guest_locked_result',
        'page' => 'results',
        'locked' => true
    ]

];

/*
|--------------------------------------------------------------------------
| QUICK STATUS CARDS
|--------------------------------------------------------------------------
*/

$quickCards = [

    [
        'key' => 'student_status',
        'title' => 'Student Status',
        'icon' => 'fa-user-check'
    ],

    [
        'key' => 'fee_status',
        'title' => 'Fee Status',
        'icon' => 'fa-money-bill-wave'
    ],

    [
        'key' => 'current_class',
        'title' => 'Current Class',
        'icon' => 'fa-school'
    ],

    [
        'key' => 'roll_number',
        'title' => 'Roll Number',
        'icon' => 'fa-id-card'
    ]

];

?>
<!DOCTYPE html>
<html lang="hi">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width,initial-scale=1,viewport-fit=cover">

<meta name="theme-color" content="#e8ecf1">

<meta name="apple-mobile-web-app-capable" content="yes">

<meta name="apple-mobile-web-app-title" content="PJMC Guest">

<title>PJMC Guest Dashboard</title>

<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet">

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<script>
(function(){

    try {

        const mode =
            sessionStorage.getItem('pjmc_native_theme');

        if (mode === 'dark' || mode === 'light') {

            document.documentElement.setAttribute(
                'data-pjmc-theme',
                mode
            );
        }

    } catch (_) {}

})();
</script>

<style>

/* =========================================================
   RESET AND THEME
   ========================================================= */

*{
    margin:0;
    padding:0;
    box-sizing:border-box;
    font-family:'Segoe UI',Roboto,Arial,sans-serif;
}

:root{
    --neo:#e8ecf1;
    --dark:#2f3746;
    --title:#3b4453;
    --muted:#8a93a3;
    --red:#e0645f;
    --blue:#5b7fe0;
    --green:#5d9b76;
    --shadow-dark:#c3c9d1;
    --shadow-light:#ffffff;
}

html{
    scroll-behavior:smooth;
}

body{
    min-height:100vh;
    padding:22px 12px 92px;
    color:var(--dark);
    background:var(--neo);
}

button,a{
    -webkit-tap-highlight-color:transparent;
}

button:focus-visible,
a:focus-visible{
    outline:2px solid var(--blue);
    outline-offset:3px;
}

[hidden]{
    display:none!important;
}

.guest-container{
    width:100%;
    max-width:720px;
    margin:0 auto;
}

/* =========================================================
   HEADER
   ========================================================= */

.header{
    width:100%;
    padding:24px;
    color:var(--dark);
    border-radius:28px;
    background:var(--neo);
    box-shadow:
        10px 10px 24px var(--shadow-dark),
        -10px -10px 24px var(--shadow-light);
    position:relative;
    margin-bottom:24px;
}

/* =========================================================
   LANGUAGE SWITCHER
   ========================================================= */

.language-switcher{
    position:absolute;
    top:20px;
    right:20px;
    z-index:30;
}

.language-btn{
    min-width:112px;
    height:40px;
    padding:0 14px;
    border:0;
    border-radius:20px;
    background:var(--neo);
    color:var(--dark);
    box-shadow:
        5px 5px 10px var(--shadow-dark),
        -5px -5px 10px var(--shadow-light);
    font-size:13px;
    font-weight:700;
    cursor:pointer;
}

.language-btn:active{
    transform:scale(.96);
}

.language-menu{
    display:none;
    position:absolute;
    top:48px;
    right:0;
    width:155px;
    padding:7px;
    border-radius:15px;
    background:var(--neo);
    box-shadow:
        8px 8px 18px var(--shadow-dark),
        -8px -8px 18px var(--shadow-light);
}

.language-menu.show{
    display:block;
}

.language-option{
    width:100%;
    border:0;
    padding:10px 11px;
    border-radius:10px;
    background:transparent;
    color:var(--dark);
    text-align:left;
    font-size:13px;
    font-weight:700;
    cursor:pointer;
}

.language-option:hover,
.language-option.active{
    color:var(--blue);
    box-shadow:
        inset 3px 3px 7px var(--shadow-dark),
        inset -3px -3px 7px var(--shadow-light);
}

/* =========================================================
   GUEST PROFILE
   ========================================================= */

.profile{
    display:flex;
    align-items:center;
    gap:16px;
    margin-top:55px;
    margin-bottom:22px;
}

.guest-avatar{
    width:74px;
    height:74px;
    min-width:74px;
    display:flex;
    align-items:center;
    justify-content:center;
    border-radius:50%;
    background:var(--neo);
    color:var(--blue);
    font-size:30px;
    box-shadow:
        6px 6px 14px var(--shadow-dark),
        -6px -6px 14px var(--shadow-light);
}

.profile-content{
    min-width:0;
    flex:1;
}

.name{
    font-size:19px;
    font-weight:700;
    color:var(--dark);
    margin-bottom:4px;
}

.small{
    font-size:13px;
    color:var(--muted);
    line-height:1.55;
}

.guest-badge{
    width:max-content;
    display:flex;
    align-items:center;
    gap:6px;
    margin-top:7px;
    padding:6px 11px;
    border-radius:50px;
    color:var(--blue);
    font-size:10px;
    font-weight:800;
    background:var(--neo);
    box-shadow:
        inset 3px 3px 6px var(--shadow-dark),
        inset -3px -3px 6px var(--shadow-light);
}

/* =========================================================
   GREETING
   ========================================================= */

.greeting-box{
    display:flex;
    align-items:center;
    gap:12px;
    margin:0 0 24px;
    padding:18px 20px;
    border-radius:20px;
    background:var(--neo);
    box-shadow:
        inset 6px 6px 12px var(--shadow-dark),
        inset -6px -6px 12px var(--shadow-light);
}

.greeting-icon{
    font-size:28px;
    flex-shrink:0;
}

.greeting-title{
    font-size:19px;
    font-weight:700;
    color:var(--title);
    margin-bottom:5px;
}

.greeting-sub{
    font-size:13px;
    color:var(--muted);
    line-height:1.6;
}

/* =========================================================
   ACCOUNT ACTIONS
   ========================================================= */

.guest-account-actions{
    display:flex;
    flex-direction:column;
    align-items:center;
    gap:14px;
}

.guest-create-btn{
    display:flex;
    align-items:center;
    justify-content:center;
    gap:10px;
    width:100%;
    min-height:48px;
    padding:12px 18px;
    border:0;
    border-radius:15px;
    background:var(--neo);
    color:var(--blue);
    font-size:14px;
    font-weight:800;
    text-decoration:none;
    cursor:pointer;
    box-shadow:
        6px 6px 13px var(--shadow-dark),
        -6px -6px 13px var(--shadow-light);
    transition:transform .15s ease;
}

.guest-create-btn:hover{
    color:var(--blue);
}

.guest-create-btn:active{
    transform:scale(.97);
    box-shadow:
        inset 4px 4px 8px var(--shadow-dark),
        inset -4px -4px 8px var(--shadow-light);
}

.guest-existing{
    text-align:center;
    font-size:12px;
    line-height:1.7;
    color:var(--muted);
}

.guest-existing a{
    font-weight:800;
    color:var(--blue);
    text-decoration:none;
}

/* =========================================================
   DASHBOARD CARDS
   Same design as Student Dashboard
   ========================================================= */

.cards{
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:16px;
    padding:0;
    margin-bottom:24px;
}

.card-box{
    position:relative;
    overflow:hidden;
    display:block;
    width:100%;
    padding:20px 14px;
    text-align:center;
    text-decoration:none;
    border:0;
    border-radius:20px;
    background:var(--neo);
    color:var(--dark);
    box-shadow:
        7px 7px 16px var(--shadow-dark),
        -7px -7px 16px var(--shadow-light);
    transition:
        transform .15s ease,
        box-shadow .15s ease;
    cursor:pointer;
}

.card-box:hover{
    color:var(--dark);
}

.card-box:active{
    transform:scale(.96);
}

.card-box .main-icon{
    display:flex;
    align-items:center;
    justify-content:center;
    width:48px;
    height:48px;
    margin:0 auto 10px;
    border-radius:14px;
    background:var(--neo);
    color:var(--blue);
    font-size:20px;
    box-shadow:
        inset 4px 4px 8px var(--shadow-dark),
        inset -4px -4px 8px var(--shadow-light);
}

.card-title{
    font-size:14px;
    font-weight:700;
    color:var(--title);
    margin-bottom:4px;
}

.card-box small{
    font-size:12px;
    font-weight:600;
}

.guest-card-lock{
    position:absolute;
    top:11px;
    right:12px;
    color:var(--muted);
    font-size:10px;
}

.guest-locked-label{
    color:var(--muted);
}

.guest-public-label{
    color:var(--green);
}

/* =========================================================
   SECTION
   ========================================================= */

.section{
    padding:0;
    margin:0 0 24px;
}

.section-title{
    margin:0 0 14px;
    font-size:18px;
    font-weight:700;
    color:var(--title);
}

/* =========================================================
   QUICK STATUS
   ========================================================= */

.quick-grid{
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:16px;
}

.quick-card{
    position:relative;
    display:flex;
    flex-direction:column;
    justify-content:center;
    align-items:center;
    min-height:124px;
    padding:18px 12px;
    text-align:center;
    text-decoration:none;
    border:0;
    border-radius:20px;
    background:var(--neo);
    color:var(--dark);
    box-shadow:
        7px 7px 16px var(--shadow-dark),
        -7px -7px 16px var(--shadow-light);
    cursor:pointer;
    transition:transform .15s ease;
}

.quick-card:active{
    transform:scale(.96);
}

.quick-card .quick-icon{
    font-size:25px;
    color:var(--blue);
    margin-bottom:8px;
}

.quick-card strong{
    font-size:21px;
    color:var(--title);
    margin-bottom:4px;
}

.quick-card small{
    font-size:12px;
    color:var(--muted);
    font-weight:700;
}

/* =========================================================
   DASHBOARD WIDGETS
   ========================================================= */

.widget-grid{
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:16px;
}

.widget-card{
    position:relative;
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    min-height:155px;
    padding:18px 12px;
    text-align:center;
    text-decoration:none;
    color:var(--dark);
    background:var(--neo);
    border:0;
    border-radius:20px;
    box-shadow:
        7px 7px 16px var(--shadow-dark),
        -7px -7px 16px var(--shadow-light);
    cursor:pointer;
    transition:transform .15s ease;
}

.widget-card:hover{
    color:var(--dark);
}

.widget-card:active{
    transform:scale(.96);
}

.widget-icon{
    font-size:28px;
    color:var(--blue);
    margin-bottom:12px;
}

.widget-card h6{
    font-size:14px;
    font-weight:750;
    margin:0 0 5px;
    color:var(--title);
}

.widget-card p{
    font-size:11px;
    color:var(--muted);
    margin:0;
    line-height:1.5;
}

.widget-action{
    margin-top:12px;
    padding:7px 13px;
    border-radius:10px;
    font-size:11px;
    font-weight:800;
    color:var(--blue);
    box-shadow:
        4px 4px 8px var(--shadow-dark),
        -4px -4px 8px var(--shadow-light);
}

.widget-green{
    color:var(--green);
}

/* =========================================================
   NOTICE
   ========================================================= */

.notice-card{
    padding:18px;
    border-radius:20px;
    background:var(--neo);
    box-shadow:
        7px 7px 16px var(--shadow-dark),
        -7px -7px 16px var(--shadow-light);
}

.notice-row{
    display:flex;
    gap:12px;
    align-items:flex-start;
}

.notice-icon{
    width:45px;
    height:45px;
    min-width:45px;
    display:flex;
    align-items:center;
    justify-content:center;
    border-radius:14px;
    color:#c58b3c;
    background:var(--neo);
    box-shadow:
        inset 3px 3px 7px var(--shadow-dark),
        inset -3px -3px 7px var(--shadow-light);
}

.notice-content strong{
    display:block;
    font-size:14px;
    color:var(--title);
    margin-bottom:5px;
}

.notice-content p{
    margin:0;
    font-size:12px;
    line-height:1.6;
    color:var(--muted);
}

/* =========================================================
   ACCOUNT REQUIRED POPUP
   ========================================================= */

.guest-account-dialog{
    position:fixed;
    inset:0;
    width:min(calc(100% - 32px),390px);
    max-height:calc(100dvh - 32px);
    overflow:auto;
    margin:auto;
    padding:0;
    border:1px solid rgba(255,255,255,.55);
    border-radius:28px;
    background:var(--neo);
    color:var(--dark);
    box-shadow:
        20px 24px 55px rgba(35,45,65,.24);
}

.guest-account-dialog:not([open]){
    display:none;
}

.guest-account-dialog::backdrop{
    background:rgba(83,99,125,.25);
    backdrop-filter:blur(9px);
    -webkit-backdrop-filter:blur(9px);
}

.guest-account-dialog[open]{
    animation:guestDialogEnter .24s ease-out;
}

@keyframes guestDialogEnter{
    from{
        opacity:0;
        transform:translateY(14px) scale(.95);
    }
    to{
        opacity:1;
        transform:translateY(0) scale(1);
    }
}

.guest-popup-content{
    position:relative;
    padding:30px 24px 24px;
    text-align:center;
}

.guest-popup-close{
    position:absolute;
    top:12px;
    right:12px;
    display:flex;
    align-items:center;
    justify-content:center;
    width:34px;
    height:34px;
    border:0;
    border-radius:50%;
    background:var(--neo);
    color:var(--muted);
    box-shadow:
        4px 4px 9px var(--shadow-dark),
        -4px -4px 9px var(--shadow-light);
    cursor:pointer;
}

.guest-popup-icon{
    display:flex;
    align-items:center;
    justify-content:center;
    width:78px;
    height:78px;
    margin:0 auto 22px;
    border-radius:25px;
    color:var(--blue);
    background:var(--neo);
    font-size:30px;
    box-shadow:
        7px 7px 17px var(--shadow-dark),
        -7px -7px 17px var(--shadow-light);
}

.guest-popup-feature{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:6px;
    padding:7px 12px;
    margin-bottom:14px;
    border-radius:50px;
    background:var(--neo);
    color:var(--blue);
    font-size:11px;
    font-weight:800;
    box-shadow:
        inset 3px 3px 7px var(--shadow-dark),
        inset -3px -3px 7px var(--shadow-light);
}

.guest-popup-title{
    color:var(--title);
    font-size:22px;
    font-weight:800;
    line-height:1.4;
    margin:0 0 10px;
}

.guest-popup-message{
    color:var(--muted);
    font-size:13px;
    line-height:1.75;
    margin:0 0 23px;
}

.guest-popup-actions{
    display:flex;
    flex-direction:column;
    gap:18px;
}

.guest-popup-cancel{
    display:block;
    width:100%;
    min-height:40px;
    border:0;
    background:transparent;
    color:var(--muted);
    font-size:12px;
    font-weight:700;
    cursor:pointer;
}

.guest-popup-brand{
    margin-top:10px;
    font-size:10px;
    color:var(--muted);
    letter-spacing:.06em;
}

body.guest-popup-open{
    overflow:hidden;
}

/* =========================================================
   FOOTER
   ========================================================= */

.guest-footer{
    text-align:center;
    margin:28px 0 12px;
    color:var(--muted);
    font-size:12px;
    line-height:1.8;
}

.guest-footer a{
    color:var(--blue);
    font-weight:800;
    text-decoration:none;
}

/* =========================================================
   DARK MODE
   ========================================================= */

html[data-pjmc-theme="dark"]{

    color-scheme:dark;

    --neo:#24324a;
    --dark:#edf2fc;
    --title:#e8efff;
    --muted:#b6c4db;
    --blue:#b0c3ff;
    --green:#8ce0b1;
    --red:#ff9a9a;
    --shadow-dark:#152033;
    --shadow-light:#344563;
}

html[data-pjmc-theme="dark"] body{
    background:#172237;
}

html[data-pjmc-theme="dark"] .guest-account-dialog{
    border-color:#4b5d7c;
}

html[data-pjmc-theme="dark"]
.guest-account-dialog::backdrop{
    background:rgba(11,20,35,.42);
}

html[data-pjmc-theme="dark"] .guest-popup-icon{
    color:#c3d1ff;
}

/* =========================================================
   RESPONSIVE
   ========================================================= */

@media(max-width:600px){

    body{
        padding:12px 10px 85px;
    }

    .header{
        padding:20px 16px;
        border-radius:24px;
    }

    .language-switcher{
        top:15px;
        right:15px;
    }

    .profile{
        gap:12px;
    }

    .guest-avatar{
        width:65px;
        height:65px;
        min-width:65px;
        font-size:27px;
    }

    .name{
        font-size:17px;
    }

    .small{
        font-size:11px;
    }

    .greeting-box{
        padding:15px;
    }

    .greeting-title{
        font-size:17px;
    }

    .greeting-sub{
        font-size:12px;
    }

    .cards,
    .quick-grid,
    .widget-grid{
        gap:13px;
    }

    .card-box{
        padding:17px 10px;
    }

    .card-title{
        font-size:13px;
    }

    .card-box small{
        font-size:11px;
    }
}

@media(max-width:350px){

    .cards,
    .quick-grid,
    .widget-grid{
        gap:10px;
    }

    .card-title{
        font-size:12px;
    }

    .guest-popup-content{
        padding:26px 18px 20px;
    }
}

@media(prefers-reduced-motion:reduce){

    *,
    *::before,
    *::after{
        animation:none!important;
        transition:none!important;
        scroll-behavior:auto!important;
    }
}

</style>

</head>

<body>

<main class="guest-container">

<!-- =====================================================
     HEADER
     ===================================================== -->

<header class="header">

    <div class="language-switcher">

        <button
            type="button"
            class="language-btn"
            id="languageBtn"
            aria-expanded="false"
            aria-controls="languageMenu">

            <i class="fa-solid fa-globe"
               aria-hidden="true"></i>

            <span id="currentLanguage">हिन्दी</span>

            <i class="fa-solid fa-angle-down"
               aria-hidden="true"></i>

        </button>

        <div class="language-menu" id="languageMenu">

            <button type="button"
                    class="language-option"
                    data-lang="mai">
                मैथिली
            </button>

            <button type="button"
                    class="language-option active"
                    data-lang="hi">
                हिन्दी
            </button>

            <button type="button"
                    class="language-option"
                    data-lang="en">
                English
            </button>

        </div>

    </div>

    <div class="profile">

        <div class="guest-avatar">
            <i class="fa-solid fa-user"
               aria-hidden="true"></i>
        </div>

        <div class="profile-content">

            <div class="name" data-i18n="guest_name">
                अतिथि
            </div>

            <div class="small" data-i18n="school">
                पवन झा मैथमेटिक्स क्लासेज
            </div>

            <div class="small" data-i18n="address">
                वार्ड नं.-01, सुखपुर, सुपौल, बिहार-852130
            </div>

            <div class="guest-badge">

                <i class="fa-solid fa-user-shield"
                   aria-hidden="true"></i>

                <span data-i18n="guest_mode">
                    अतिथि मोड
                </span>

            </div>

        </div>

    </div>

    <div class="greeting-box">

        <div class="greeting-icon">
            👋
        </div>

        <div>

            <div class="greeting-title"
                 data-i18n="welcome_title">
                आपका स्वागत है!
            </div>

            <div class="greeting-sub"
                 data-i18n="welcome_text">
                PJMC की सुविधाएँ देखें और अपनी पढ़ाई शुरू करें।
            </div>

        </div>

    </div>

    <div class="guest-account-actions">

        <a
            href="<?= pjmcGuestEscape($signupUrl) ?>"
            class="guest-create-btn"
            data-event="guest_signup_click"
            data-page="guest_dashboard">

            <i class="fa-solid fa-user-plus"
               aria-hidden="true"></i>

            <span data-i18n="create_account">
                खाता बनाएँ
            </span>

        </a>

        <div class="guest-existing">

            <span data-i18n="already_account">
                पहले से खाता है?
            </span>

            <a
                href="<?= pjmcGuestEscape($loginUrl) ?>"
                data-event="guest_login_click"
                data-page="guest_dashboard"
                data-i18n="login_now">

                लॉगिन करें

            </a>

        </div>

    </div>

</header>

<!-- =====================================================
     STUDENT DASHBOARD CARDS
     ===================================================== -->

<div class="cards">

<?php foreach ($guestCards as $card): ?>

    <a
        href="<?= pjmcGuestEscape(
            $card['locked']
                ? $signupUrl
                : $card['url']
        ) ?>"
        class="card-box"
        data-event="<?= pjmcGuestEscape($card['event']) ?>"
        data-page="<?= pjmcGuestEscape($card['page']) ?>"
        <?php if ($card['locked']): ?>
            data-guest-locked="<?= pjmcGuestEscape($card['key']) ?>"
            aria-haspopup="dialog"
        <?php endif; ?>>

        <?php if ($card['locked']): ?>

            <span class="guest-card-lock">
                <i class="fa-solid fa-lock"
                   aria-hidden="true"></i>
            </span>

        <?php endif; ?>

        <i class="fa-solid <?= pjmcGuestEscape($card['icon']) ?> main-icon"
           aria-hidden="true"></i>

        <div class="card-title"
             data-i18n="<?= pjmcGuestEscape($card['key']) ?>">

            <?= pjmcGuestEscape($card['title']) ?>

        </div>

        <?php if ($card['locked']): ?>

            <small
                class="guest-locked-label"
                data-i18n="account_required">
                खाता आवश्यक
            </small>

        <?php else: ?>

            <small
                class="guest-public-label"
                data-i18n="<?= pjmcGuestEscape($card['subtitle']) ?>">

                <?= pjmcGuestEscape($card['subtitle_text']) ?>

            </small>

        <?php endif; ?>

    </a>

<?php endforeach; ?>

</div>

<!-- =====================================================
     QUICK STATUS
     ===================================================== -->

<section class="section">

    <h4 class="section-title"
        data-i18n="quick_status">
        📊 संक्षिप्त स्थिति
    </h4>

    <div class="quick-grid">

        <?php foreach ($quickCards as $card): ?>

            <a
                href="<?= pjmcGuestEscape($signupUrl) ?>"
                class="quick-card"
                data-guest-locked="<?= pjmcGuestEscape($card['key']) ?>"
                data-event="guest_locked_<?= pjmcGuestEscape($card['key']) ?>"
                data-page="<?= pjmcGuestEscape($card['key']) ?>"
                aria-haspopup="dialog">

                <span class="guest-card-lock">
                    <i class="fa-solid fa-lock"
                       aria-hidden="true"></i>
                </span>

                <i class="fa-solid <?= pjmcGuestEscape($card['icon']) ?> quick-icon"
                   aria-hidden="true"></i>

                <strong>—</strong>

                <small
                    data-i18n="<?= pjmcGuestEscape($card['key']) ?>">

                    <?= pjmcGuestEscape($card['title']) ?>

                </small>

            </a>

        <?php endforeach; ?>

    </div>

</section>

<!-- =====================================================
     DASHBOARD WIDGETS
     ===================================================== -->

<section class="section">

    <h4 class="section-title" data-i18n="explore">
        अन्य सुविधाएँ
    </h4>

    <div class="widget-grid">

        <!-- UNREAD NOTIFICATIONS -->

        <a
            href="<?= pjmcGuestEscape($signupUrl) ?>"
            class="widget-card"
            data-guest-locked="notifications"
            data-event="guest_locked_notifications"
            data-page="notifications"
            aria-haspopup="dialog">

            <span class="guest-card-lock">
                <i class="fa-solid fa-lock"
                   aria-hidden="true"></i>
            </span>

            <i class="fa-solid fa-bell widget-icon"
               aria-hidden="true"></i>

            <h6>—</h6>

            <p data-i18n="notification_unread_widget">
                अपठित सूचनाएँ
            </p>

        </a>

        <!-- SOLAR SYSTEM -->

        <a
            href="<?= pjmcGuestEscape($solarSystemUrl) ?>"
            class="widget-card"
            data-event="guest_universe_open"
            data-page="explore_universe">

            <i class="fa-solid fa-earth-americas widget-icon"
               aria-hidden="true"></i>

            <h6 data-i18n="explore_universe">
                ब्रह्मांड की सैर
            </h6>

            <p data-i18n="universe_subtitle">
                ग्रहों और अंतरिक्ष को जानें
            </p>

            <span class="widget-action"
                  data-i18n="open_now">
                खोलें
            </span>

        </a>

        <!-- AI TEACHER -->

        <a
            href="<?= pjmcGuestEscape($signupUrl) ?>"
            class="widget-card"
            data-guest-locked="ai_teacher"
            data-event="guest_locked_ai_teacher"
            data-page="ai_teacher"
            aria-haspopup="dialog">

            <span class="guest-card-lock">
                <i class="fa-solid fa-lock"
                   aria-hidden="true"></i>
            </span>

            <i class="fa-solid fa-robot widget-icon"
               aria-hidden="true"></i>

            <h6 data-i18n="ai_teacher">
                AI शिक्षक
            </h6>

            <span class="widget-action"
                  data-i18n="open_now">
                खोलें
            </span>

        </a>

        <!-- FREE FULL COURSE -->

        <a
            href="<?= pjmcGuestEscape($courseUrl) ?>"
            class="widget-card"
            data-event="guest_course_open"
            data-page="free_course">

            <i class="fa-solid fa-graduation-cap widget-icon widget-green"
               aria-hidden="true"></i>

            <h6 data-i18n="free_course">
                निःशुल्क पाठ्यक्रम
            </h6>

            <p data-i18n="free_course_sub">
                विद्यार्थियों के लिए ऑनलाइन पाठ्यक्रम
            </p>

            <span class="widget-action"
                  data-i18n="explore_courses">
                पाठ्यक्रम देखें
            </span>

        </a>

        <!-- MAIN WEBSITE -->

        <a
            href="<?= pjmcGuestEscape($websiteUrl) ?>"
            class="widget-card"
            data-event="guest_website_open"
            data-page="website">

            <i class="fa-solid fa-globe widget-icon"
               aria-hidden="true"></i>

            <h6 data-i18n="website">
                वेबसाइट
            </h6>

            <p data-i18n="website_sub">
                PJMC की मुख्य वेबसाइट
            </p>

            <span class="widget-action"
                  data-i18n="open_now">
                खोलें
            </span>

        </a>

        <!-- CREATE ACCOUNT -->

        <a
            href="<?= pjmcGuestEscape($signupUrl) ?>"
            class="widget-card"
            data-event="guest_signup_click"
            data-page="guest_dashboard">

            <i class="fa-solid fa-user-plus widget-icon"
               aria-hidden="true"></i>

            <h6 data-i18n="create_account">
                खाता बनाएँ
            </h6>

            <p data-i18n="join_pjmc">
                PJMC से जुड़ें
            </p>

            <span class="widget-action"
                  data-i18n="register_now">
                पंजीकरण करें
            </span>

        </a>

    </div>

</section>

<!-- =====================================================
     NOTICE
     ===================================================== -->

<section class="section">

    <h4 class="section-title"
        data-i18n="notice_title">
        सूचना
    </h4>

    <div class="notice-card">

        <div class="notice-row">

            <div class="notice-icon">
                <i class="fa-solid fa-circle-info"
                   aria-hidden="true"></i>
            </div>

            <div class="notice-content">

                <strong data-i18n="notice_heading">
                    PJMC में आपका स्वागत है
                </strong>

                <p data-i18n="notice_text">
                    विद्यार्थी सुविधाओं का उपयोग करने के लिए
                    अपना खाता बनाएँ या लॉगिन करें।
                </p>

            </div>

        </div>

    </div>

</section>

<!-- =====================================================
     FOOTER
     ===================================================== -->

<footer class="guest-footer">

    <span data-i18n="already_account">
        पहले से खाता है?
    </span>

    <a
        href="<?= pjmcGuestEscape($loginUrl) ?>"
        data-event="guest_footer_login"
        data-page="guest_dashboard"
        data-i18n="login_now">
        लॉगिन करें
    </a>

    <br>

    <span>PJMC Student App</span>

    <br>

    <span>
        &copy; <?= date('Y') ?> PJMC
    </span>

</footer>

</main>

<!-- =====================================================
     PREMIUM ACCOUNT POPUP
     ===================================================== -->

<dialog
    id="guestAccountDialog"
    class="guest-account-dialog"
    aria-labelledby="guestPopupTitle"
    aria-describedby="guestPopupMessage">

    <div class="guest-popup-content">

        <button
            type="button"
            class="guest-popup-close"
            id="guestPopupClose"
            aria-label="Close">

            <i class="fa-solid fa-xmark"
               aria-hidden="true"></i>

        </button>

        <div class="guest-popup-icon">

            <i class="fa-solid fa-user-lock"
               aria-hidden="true"></i>

        </div>

        <div class="guest-popup-feature">

            <i class="fa-solid fa-lock"
               aria-hidden="true"></i>

            <span id="guestPopupFeature">
                PJMC
            </span>

        </div>

        <h2
            class="guest-popup-title"
            id="guestPopupTitle"
            data-i18n="popup_title">

            अपना खाता बनाएँ

        </h2>

        <p
            class="guest-popup-message"
            id="guestPopupMessage"
            data-i18n="popup_message">

            इस सुविधा का उपयोग करने के लिए
            अपना PJMC खाता बनाएँ।

        </p>

        <div class="guest-popup-actions">

            <a
                href="<?= pjmcGuestEscape($signupUrl) ?>"
                class="guest-create-btn"
                id="guestPopupSignup">

                <i class="fa-solid fa-user-plus"
                   aria-hidden="true"></i>

                <span data-i18n="create_account">
                    खाता बनाएँ
                </span>

            </a>

            <div class="guest-existing">

                <span data-i18n="already_account">
                    पहले से खाता है?
                </span>

                <a
                    href="<?= pjmcGuestEscape($loginUrl) ?>"
                    id="guestPopupLogin"
                    data-i18n="login_now">

                    लॉगिन करें

                </a>

            </div>

            <button
                type="button"
                class="guest-popup-cancel"
                id="guestPopupCancel"
                data-i18n="not_now">

                अभी नहीं

            </button>

        </div>

        <div class="guest-popup-brand">
            PJMC STUDENT APP
        </div>

    </div>

</dialog>

<script>

(function(){

    'use strict';

    /*
    |--------------------------------------------------------------------------
    | LANGUAGE DATA
    |--------------------------------------------------------------------------
    */

    const translations = {

        hi: {

            school:'पवन झा मैथमेटिक्स क्लासेज',

            address:'वार्ड नं.-01, सुखपुर, सुपौल, बिहार-852130',

            guest_name:'अतिथि',

            guest_mode:'अतिथि मोड',

            welcome_title:'आपका स्वागत है!',

            welcome_text:'PJMC की सुविधाएँ देखें और अपनी पढ़ाई शुरू करें।',

            create_account:'खाता बनाएँ',

            already_account:'पहले से खाता है?',

            login_now:'लॉगिन करें',

            register_now:'पंजीकरण करें',

            account_required:'खाता आवश्यक',

            my_profile:'मेरी प्रोफाइल',

            notifications:'सूचनाएँ',

            fees:'शुल्क',

            games:'गेम्स',

            play_games:'खेलें और सीखें',

            documents:'दस्तावेज़',

            gallery:'गैलरी',

            study_material:'अध्ययन सामग्री',

            homework:'गृहकार्य',

            student_art:'विद्यार्थी कला',

            results:'परीक्षा परिणाम',

            quick_status:'📊 संक्षिप्त स्थिति',

            student_status:'विद्यार्थी स्थिति',

            fee_status:'शुल्क स्थिति',

            current_class:'वर्तमान कक्षा',

            roll_number:'अनुक्रमांक',

            explore:'अन्य सुविधाएँ',

            notification_unread_widget:'अपठित सूचनाएँ',

            explore_universe:'ब्रह्मांड की सैर',

            universe_subtitle:'ग्रहों और अंतरिक्ष को जानें',

            ai_teacher:'AI शिक्षक',

            free_course:'निःशुल्क पाठ्यक्रम',

            free_course_sub:'विद्यार्थियों के लिए ऑनलाइन पाठ्यक्रम',

            explore_courses:'पाठ्यक्रम देखें',

            website:'वेबसाइट',

            website_sub:'PJMC की मुख्य वेबसाइट',

            join_pjmc:'PJMC से जुड़ें',

            open_now:'खोलें',

            notice_title:'सूचना',

            notice_heading:'PJMC में आपका स्वागत है',

            notice_text:'विद्यार्थी सुविधाओं का उपयोग करने के लिए अपना खाता बनाएँ या लॉगिन करें।',

            popup_title:'अपना खाता बनाएँ',

            popup_message:'इस सुविधा का उपयोग करने के लिए अपना PJMC खाता बनाएँ।',

            not_now:'अभी नहीं',

            close:'बंद करें',

            home:'होम',

            study:'पढ़ाई',

            memory:'यादें',

            profile:'प्रोफाइल',

            more:'अधिक'
        },

        mai: {

            school:'पवन झा मैथमेटिक्स क्लासेज',

            address:'वार्ड नं.-01, सुखपुर, सुपौल, बिहार-852130',

            guest_name:'अतिथि',

            guest_mode:'अतिथि मोड',

            welcome_title:'अहाँक स्वागत अछि!',

            welcome_text:'PJMC क सुविधा देखू आ अपन पढ़ाइ शुरू करू।',

            create_account:'खाता बनाउ',

            already_account:'पहिनेसँ खाता अछि?',

            login_now:'लॉगिन करू',

            register_now:'पंजीकरण करू',

            account_required:'खाता आवश्यक',

            my_profile:'हमर परिचय',

            notifications:'सूचना सभ',

            fees:'शुल्क',

            games:'खेल',

            play_games:'खेलू आ सीखू',

            documents:'दस्तावेज',

            gallery:'गैलरी',

            study_material:'अध्ययन सामग्री',

            homework:'गृहकार्य',

            student_art:'विद्यार्थी कला',

            results:'परीक्षा परिणाम',

            quick_status:'📊 संक्षिप्त स्थिति',

            student_status:'विद्यार्थीक स्थिति',

            fee_status:'शुल्कक स्थिति',

            current_class:'वर्तमान कक्षा',

            roll_number:'अनुक्रमांक',

            explore:'आओर सुविधा',

            notification_unread_widget:'बिनु पढ़ल सूचना',

            explore_universe:'ब्रह्माण्डक सैर',

            universe_subtitle:'ग्रह आ अंतरिक्षक विषयमे जानू',

            ai_teacher:'AI शिक्षक',

            free_course:'निःशुल्क पाठ्यक्रम',

            free_course_sub:'विद्यार्थीसभक लेल ऑनलाइन पाठ्यक्रम',

            explore_courses:'पाठ्यक्रम देखू',

            website:'वेबसाइट',

            website_sub:'PJMC क मुख्य वेबसाइट',

            join_pjmc:'PJMC सँ जुड़ू',

            open_now:'खोलू',

            notice_title:'सूचना',

            notice_heading:'PJMC मे अहाँक स्वागत अछि',

            notice_text:'विद्यार्थी सुविधा उपयोग करबाक लेल अपन खाता बनाउ अथवा लॉगिन करू।',

            popup_title:'अपन खाता बनाउ',

            popup_message:'एहि सुविधाक उपयोग करबाक लेल अपन PJMC खाता बनाउ।',

            not_now:'एखन नहि',

            close:'बंद करू',

            home:'घर',

            study:'पढ़ाई',

            memory:'पुरान याद',

            profile:'हमर परिचय',

            more:'आओर'
        },

        en: {

            school:'Pawan Jha Mathematics Classes',

            address:'Ward No.-01, Sukhpur, Supaul, Bihar-852130',

            guest_name:'Guest',

            guest_mode:'Guest Mode',

            welcome_title:'Welcome!',

            welcome_text:'Explore PJMC and begin your learning journey.',

            create_account:'Create Account',

            already_account:'Already have an account?',

            login_now:'Login',

            register_now:'Register',

            account_required:'Account required',

            my_profile:'My Profile',

            notifications:'Notifications',

            fees:'Fees',

            games:'Games',

            play_games:'Play & Learn',

            documents:'Documents',

            gallery:'Gallery',

            study_material:'Study Material',

            homework:'Homework',

            student_art:'Student Art',

            results:'Results',

            quick_status:'📊 Quick Status',

            student_status:'Student Status',

            fee_status:'Fee Status',

            current_class:'Current Class',

            roll_number:'Roll Number',

            explore:'Explore More',

            notification_unread_widget:'Unread Notifications',

            explore_universe:'Explore Universe',

            universe_subtitle:'Discover the planets',

            ai_teacher:'AI Teacher',

            free_course:'Free Full Course',

            free_course_sub:'Free online courses for students',

            explore_courses:'Explore Courses',

            website:'Website',

            website_sub:'PJMC Main Website',

            join_pjmc:'Join PJMC',

            open_now:'Open',

            notice_title:'Notice',

            notice_heading:'Welcome to PJMC',

            notice_text:'Create an account or log in to access student features.',

            popup_title:'Create your account',

            popup_message:'Create your PJMC account to access this feature.',

            not_now:'Not now',

            close:'Close',

            home:'Home',

            study:'Study',

            memory:'Memory',

            profile:'Profile',

            more:'More'
        }

    };

    const languageNames = {

        hi:'हिन्दी',
        mai:'मैथिली',
        en:'English'

    };

    const languageBtn =
        document.getElementById('languageBtn');

    const languageMenu =
        document.getElementById('languageMenu');

    const currentLanguage =
        document.getElementById('currentLanguage');

    const dialog =
        document.getElementById('guestAccountDialog');

    const popupFeature =
        document.getElementById('guestPopupFeature');

    const popupClose =
        document.getElementById('guestPopupClose');

    const popupCancel =
        document.getElementById('guestPopupCancel');

    const popupSignup =
        document.getElementById('guestPopupSignup');

    const popupLogin =
        document.getElementById('guestPopupLogin');

    let activeLanguage = 'hi';

    let activeFeature = '';

    let previousFocus = null;

    let syncingLanguage = false;

    /*
    |--------------------------------------------------------------------------
    | SAFE LOCAL STORAGE
    |--------------------------------------------------------------------------
    */

    function readStorage(key){

        try {
            return localStorage.getItem(key);
        } catch (_) {
            return null;
        }
    }

    function writeStorage(key,value){

        try {

            if(localStorage.getItem(key) !== value){
                localStorage.setItem(key,value);
            }

        } catch (_) {}
    }

    function validLanguage(value){

        return Object.prototype.hasOwnProperty.call(
            translations,
            value
        );
    }

    /*
    |--------------------------------------------------------------------------
    | LANGUAGE SYSTEM
    |--------------------------------------------------------------------------
    */

    function applyGuestLanguage(lang){

        if(syncingLanguage){
            return;
        }

        if(!validLanguage(lang)){
            lang = 'hi';
        }

        syncingLanguage = true;

        try {

            activeLanguage = lang;

            const dictionary = translations[lang];

            document.documentElement.lang = lang;

            document.querySelectorAll(
                '[data-i18n]'
            ).forEach(function(el){

                const key = el.dataset.i18n;

                if(
                    Object.prototype.hasOwnProperty.call(
                        dictionary,
                        key
                    )
                ){
                    el.textContent = dictionary[key];
                }

            });

            currentLanguage.textContent =
                languageNames[lang];

            document.querySelectorAll(
                '.language-option'
            ).forEach(function(option){

                option.classList.toggle(
                    'active',
                    option.dataset.lang === lang
                );

            });

            popupClose.setAttribute(
                'aria-label',
                dictionary.close
            );

            if(activeFeature){

                popupFeature.textContent =
                    dictionary[activeFeature] || 'PJMC';
            }

            /*
            | Existing Guest language key retained.
            | Existing Native language keys synchronized.
            */

            writeStorage(
                'guestDashboardLanguage',
                lang
            );

            writeStorage(
                'pjmc_language',
                lang
            );

            writeStorage(
                'studentLoginLanguage',
                lang
            );

        } finally {

            syncingLanguage = false;

        }
    }

    /*
    |--------------------------------------------------------------------------
    | NATIVE LANGUAGE COMPATIBILITY
    |--------------------------------------------------------------------------
    */

    window.setLanguage = function(lang){

        if(validLanguage(lang)){
            applyGuestLanguage(lang);
        }

    };

    function synchronizeLanguage(){

        const nativeLang =
            readStorage('pjmc_language');

        const loginLang =
            readStorage('studentLoginLanguage');

        if(
            validLanguage(nativeLang) &&
            nativeLang !== activeLanguage
        ){

            applyGuestLanguage(nativeLang);

        } else if(
            validLanguage(loginLang) &&
            loginLang !== activeLanguage
        ){

            applyGuestLanguage(loginLang);

        }
    }

    /*
    |--------------------------------------------------------------------------
    | LANGUAGE MENU
    |--------------------------------------------------------------------------
    */

    function closeLanguageMenu(){

        languageMenu.classList.remove('show');

        languageBtn.setAttribute(
            'aria-expanded',
            'false'
        );
    }

    languageBtn.addEventListener(
        'click',
        function(event){

            event.stopPropagation();

            const open =
                languageMenu.classList.toggle('show');

            languageBtn.setAttribute(
                'aria-expanded',
                open ? 'true' : 'false'
            );

        }
    );

    document.querySelectorAll(
        '.language-option'
    ).forEach(function(option){

        option.addEventListener(
            'click',
            function(event){

                event.stopPropagation();

                const lang = option.dataset.lang;

                applyGuestLanguage(lang);

                closeLanguageMenu();

                guestEvent(
                    'guest_language_change',
                    lang
                );

                try {

                    window.dispatchEvent(
                        new CustomEvent(
                            'pjmc-language-changed',
                            {detail:lang}
                        )
                    );

                } catch (_) {}

            }
        );

    });

    document.addEventListener(
        'click',
        function(event){

            const picker =
                document.querySelector(
                    '.language-switcher'
                );

            if(
                picker &&
                !picker.contains(event.target)
            ){
                closeLanguageMenu();
            }

        }
    );

    /*
    |--------------------------------------------------------------------------
    | GUEST ANALYTICS EVENT
    |--------------------------------------------------------------------------
    */

    function guestEvent(eventName,pagePath){

        try {

            const data = new URLSearchParams();

            data.append(
                'event_name',
                eventName
            );

            data.append(
                'page_name',
                pagePath
            );

            let sent = false;

            if(typeof navigator.sendBeacon === 'function'){

                sent = navigator.sendBeacon(
                    '/student/guest_analytics.php',
                    data
                );
            }

            if(!sent){

                fetch(
                    '/student/guest_analytics.php',
                    {
                        method:'POST',
                        body:data,
                        credentials:'same-origin',
                        keepalive:true
                    }
                ).catch(function(){});

            }

        } catch (_) {}

    }

    window.guestEvent = guestEvent;

    /*
    |--------------------------------------------------------------------------
    | ACCOUNT REQUIRED POPUP
    |--------------------------------------------------------------------------
    */

    function openAccountPopup(feature,trigger){

        activeFeature = feature || 'my_profile';

        previousFocus =
            trigger || document.activeElement;

        popupFeature.textContent =
            translations[activeLanguage][activeFeature]
            || 'PJMC';

        closeLanguageMenu();

        if(dialog.open){
            return;
        }

        if(typeof dialog.showModal !== 'function'){

            window.location.assign(
                <?= json_encode(
                    $signupUrl,
                    JSON_HEX_TAG |
                    JSON_HEX_AMP |
                    JSON_HEX_APOS |
                    JSON_HEX_QUOT
                ) ?>
            );

            return;
        }

        try {

            dialog.showModal();

            document.body.classList.add(
                'guest-popup-open'
            );

            popupClose.focus();

        } catch (_) {

            window.location.assign(
                <?= json_encode(
                    $signupUrl,
                    JSON_HEX_TAG |
                    JSON_HEX_AMP |
                    JSON_HEX_APOS |
                    JSON_HEX_QUOT
                ) ?>
            );

        }
    }

    function closeAccountPopup(){

        if(dialog.open){
            dialog.close();
        }
    }

    dialog.addEventListener(
        'close',
        function(){

            document.body.classList.remove(
                'guest-popup-open'
            );

            activeFeature = '';

            if(
                previousFocus &&
                previousFocus.isConnected
            ){
                previousFocus.focus();
            }

            previousFocus = null;

        }
    );

    popupClose.addEventListener(
        'click',
        closeAccountPopup
    );

    popupCancel.addEventListener(
        'click',
        closeAccountPopup
    );

    /*
    |--------------------------------------------------------------------------
    | BACKDROP CLICK
    |--------------------------------------------------------------------------
    */

    dialog.addEventListener(
        'click',
        function(event){

            if(event.target !== dialog){
                return;
            }

            const rect =
                dialog.getBoundingClientRect();

            if(
                event.clientX < rect.left ||
                event.clientX > rect.right ||
                event.clientY < rect.top ||
                event.clientY > rect.bottom
            ){

                closeAccountPopup();

            }

        }
    );

    /*
    |--------------------------------------------------------------------------
    | ACCOUNT ACTION TRACKING
    |--------------------------------------------------------------------------
    */

    popupSignup.addEventListener(
        'click',
        function(){

            guestEvent(
                'guest_signup_click',
                activeFeature || 'guest_dashboard'
            );

        }
    );

    popupLogin.addEventListener(
        'click',
        function(){

            guestEvent(
                'guest_login_click',
                activeFeature || 'guest_dashboard'
            );

        }
    );

    /*
    |--------------------------------------------------------------------------
    | CARD AND NAVIGATION CLICK ROUTING
    |--------------------------------------------------------------------------
    */

    document.addEventListener(
        'click',
        function(event){

            if(!(event.target instanceof Element)){
                return;
            }

            const element = event.target.closest(
                '[data-guest-locked], [data-event]'
            );

            if(!element){
                return;
            }

            if(element.dataset.event){

                guestEvent(
                    element.dataset.event,
                    element.dataset.page || 'guest_dashboard'
                );

            }

            if(
                element.hasAttribute('data-guest-locked')
            ){

                event.preventDefault();

                openAccountPopup(
                    element.dataset.guestLocked,
                    element
                );

            }

        }
    );

    /*
    |--------------------------------------------------------------------------
    | SHARED GUEST INTERFACE
    |--------------------------------------------------------------------------
    | Used by the next Bottom Navigation integration.
    |--------------------------------------------------------------------------
    */

    window.PJMCGuestDashboard = Object.freeze({

        openAccount:function(feature){

            openAccountPopup(feature);

        },

        closeAccount:function(){

            closeAccountPopup();

        },

        setLanguage:function(lang){

            applyGuestLanguage(lang);

        },

        getLanguage:function(){

            return activeLanguage;

        }

    });

    /*
    |--------------------------------------------------------------------------
    | LANGUAGE RESTORE
    |--------------------------------------------------------------------------
    */

    const savedLanguage =

        readStorage('pjmc_language') ||

        readStorage('studentLoginLanguage') ||

        readStorage('guestDashboardLanguage') ||

        'hi';

    applyGuestLanguage(savedLanguage);

    /*
    |--------------------------------------------------------------------------
    | NATIVE / WEB SYNCHRONIZATION
    |--------------------------------------------------------------------------
    */

    window.addEventListener(
        'storage',
        synchronizeLanguage
    );

    window.addEventListener(
        'focus',
        synchronizeLanguage
    );

    document.addEventListener(
        'visibilitychange',
        function(){

            if(!document.hidden){
                synchronizeLanguage();
            }

        }
    );

    window.addEventListener(
        'pjmc-language-changed',
        function(event){

            if(
                validLanguage(event.detail) &&
                event.detail !== activeLanguage
            ){
                applyGuestLanguage(event.detail);
            }

        }
    );

    window.addEventListener(
        'pageshow',
        function(event){

            if(event.persisted){

                window.location.reload();

            }

        }
    );

})();
</script>

<?php require_once __DIR__ . '/bottom_nav.php'; ?>

</body>
</html>
