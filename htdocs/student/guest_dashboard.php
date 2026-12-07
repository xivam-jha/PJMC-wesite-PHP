<?php

error_reporting(E_ALL);
ini_set('display_errors', '1');

/*
|--------------------------------------------------------------------------
| PJMC GUEST DASHBOARD
|--------------------------------------------------------------------------
| IMPORTANT:
| - Existing dashboard.php is NOT modified.
| - Existing student login flow is NOT modified.
| - Guest uses separate guest_mode session flag.
| - Analytics uses actual app_analytics table structure.
|--------------------------------------------------------------------------
*/


/*
|--------------------------------------------------------------------------
| SESSION
|--------------------------------------------------------------------------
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
|--------------------------------------------------------------------------
| DATABASE
|--------------------------------------------------------------------------
*/

require_once("../config.php");

date_default_timezone_set('Asia/Kolkata');


/*
|--------------------------------------------------------------------------
| ALREADY LOGGED-IN STUDENT
|--------------------------------------------------------------------------
|
| अगर student पहले से login है तो existing dashboard.php पर ही जाए।
| Existing dashboard को touch नहीं किया गया।
|
*/

if (
    !empty($_SESSION['student_id']) &&
    !empty($_SESSION['session_id'])
) {

    header("Location: dashboard.php");
    exit;
}


/*
|--------------------------------------------------------------------------
| GUEST MODE
|--------------------------------------------------------------------------
*/

$_SESSION['guest_mode'] = true;


/*
|--------------------------------------------------------------------------
| GUEST VISITOR ID
|--------------------------------------------------------------------------
|
| एक guest session का एक अलग anonymous visitor ID रहेगा।
|
*/

if (empty($_SESSION['guest_visitor_id'])) {

    try {

        $_SESSION['guest_visitor_id'] =
            bin2hex(random_bytes(32));

    } catch (Throwable $e) {

        $_SESSION['guest_visitor_id'] =
            hash(
                'sha256',
                uniqid('', true) .
                microtime(true)
            );
    }
}


/*
|--------------------------------------------------------------------------
| GUEST ANALYTICS
|--------------------------------------------------------------------------
|
| Actual table:
|
| id
| visitor_id
| student_id
| mode
| event_name
| page_path
| created_at
|
|--------------------------------------------------------------------------
*/

function pjmcGuestTrack(
    PDO $conn,
    string $eventName,
    string $pagePath = 'guest_dashboard'
): void {

    try {

        $visitorId =
            (string)(
                $_SESSION['guest_visitor_id'] ?? ''
            );


        if ($visitorId === '') {
            return;
        }


        /*
        |--------------------------------------------------------------------------
        | Safety length limit
        |--------------------------------------------------------------------------
        */

        if (function_exists('mb_substr')) {

            $eventName =
                mb_substr(
                    $eventName,
                    0,
                    80
                );

            $pagePath =
                mb_substr(
                    $pagePath,
                    0,
                    255
                );

        } else {

            $eventName =
                substr(
                    $eventName,
                    0,
                    80
                );

            $pagePath =
                substr(
                    $pagePath,
                    0,
                    255
                );
        }


        /*
        |--------------------------------------------------------------------------
        | Event name validation
        |--------------------------------------------------------------------------
        */

        if (
            !preg_match(
                '/^[a-zA-Z0-9_\-]+$/',
                $eventName
            )
        ) {

            return;
        }


        /*
        |--------------------------------------------------------------------------
        | Actual INSERT
        |--------------------------------------------------------------------------
        */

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

        /*
        |--------------------------------------------------------------------------
        | Analytics error must never break dashboard.
        |--------------------------------------------------------------------------
        */

        error_log(
            "PJMC Guest Dashboard Analytics Error: " .
            $e->getMessage()
        );
    }

}


/*
|--------------------------------------------------------------------------
| TRACK DASHBOARD OPEN
|--------------------------------------------------------------------------
*/

pjmcGuestTrack(
    $conn,
    'guest_dashboard_open',
    'guest_dashboard'
);

?>

<!DOCTYPE html>

<html lang="hi">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<meta
    name="theme-color"
    content="#e8ecf1"
>

<meta
    name="apple-mobile-web-app-capable"
    content="yes"
>

<meta
    name="apple-mobile-web-app-title"
    content="PJMC Guest"
>

<title>PJMC Guest Dashboard</title>


<!-- Bootstrap -->

<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>


<!-- Font Awesome -->

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>


<style>

/* =========================================================
   RESET
   ========================================================= */

*{
    margin:0;
    padding:0;
    box-sizing:border-box;
    font-family:
        'Segoe UI',
        Roboto,
        Arial,
        sans-serif;
}


/* =========================================================
   VARIABLES
   ========================================================= */

:root{

    --neo:#e8ecf1;

    --dark:#2f3746;

    --title:#3b4453;

    --muted:#8a93a3;

    --blue:#5b7fe0;

    --purple:#7b5fe7;

    --green:#5d9b76;

    --gold:#c58b3c;

    --red:#dc5a68;

    --shadow-dark:#c3c9d1;

    --white:#ffffff;
}


/* =========================================================
   HTML
   ========================================================= */

html{
    scroll-behavior:smooth;
}


/* =========================================================
   BODY
   ========================================================= */

body{

    min-height:100vh;

    padding:
        12px
        10px
        28px;

    background:var(--neo);

    color:var(--dark);
}


/* =========================================================
   MAIN CONTAINER
   ========================================================= */

.guest-container{

    width:100%;

    max-width:720px;

    margin:0 auto;
}


/* =========================================================
   HEADER
   ========================================================= */

.guest-header{

    position:relative;

    overflow:hidden;

    padding:18px;

    border-radius:30px;

    background:var(--neo);

    box-shadow:
        10px 10px 24px var(--shadow-dark),
        -10px -10px 24px #fff;
}


.guest-header::before{

    content:"";

    position:absolute;

    width:200px;
    height:200px;

    top:-115px;
    left:-85px;

    border-radius:50%;

    background:
        rgba(91,127,224,.07);

    pointer-events:none;
}


.guest-header::after{

    content:"";

    position:absolute;

    width:190px;
    height:190px;

    right:-95px;
    bottom:-125px;

    border-radius:50%;

    background:
        rgba(123,95,231,.07);

    pointer-events:none;
}


/* =========================================================
   LANGUAGE SWITCHER
   ========================================================= */

.language-switcher{

    position:absolute;

    top:14px;
    right:14px;

    z-index:500;
}


.language-btn{

    min-width:108px;

    height:38px;

    padding:0 12px;

    display:flex;

    align-items:center;

    justify-content:center;

    gap:6px;

    border:0;

    border-radius:50px;

    background:var(--neo);

    color:#596273;

    box-shadow:
        5px 5px 10px var(--shadow-dark),
        -5px -5px 10px #fff;

    font-size:12px;

    font-weight:800;

    cursor:pointer;

    transition:.18s ease;
}


.language-btn:hover{

    transform:translateY(-1px);
}


.language-btn:active{

    transform:scale(.96);
}


.language-menu{

    position:absolute;

    top:45px;
    right:0;

    width:155px;

    padding:7px;

    display:none;

    border-radius:16px;

    background:var(--neo);

    box-shadow:
        8px 8px 18px var(--shadow-dark),
        -8px -8px 18px #fff;
}


.language-menu.show{

    display:block;
}


.language-option{

    width:100%;

    padding:
        10px
        11px;

    border:0;

    border-radius:10px;

    background:transparent;

    color:#5b6472;

    text-align:left;

    font-size:12px;

    font-weight:700;

    cursor:pointer;
}


.language-option:hover,
.language-option.active{

    background:#dfe4ea;

    color:#4f68b8;
}


/* =========================================================
   HEADER CONTENT
   ========================================================= */

.header-content{

    position:relative;

    z-index:5;

    display:flex;

    align-items:center;

    gap:13px;

    padding-top:39px;
}


.logo{

    width:66px;

    height:66px;

    min-width:66px;

    display:flex;

    align-items:center;

    justify-content:center;

    border-radius:50%;

    background:var(--neo);

    box-shadow:
        7px 7px 14px var(--shadow-dark),
        -7px -7px 14px #fff;

    font-size:28px;
}


.header-info{

    min-width:0;

    flex:1;
}


.header-info h1{

    margin:0 0 4px;

    color:var(--title);

    font-size:20px;

    font-weight:800;

    line-height:1.28;
}


.header-info p{

    margin:0;

    color:var(--muted);

    font-size:11px;

    line-height:1.45;
}


.guest-badge{

    width:max-content;

    margin-top:8px;

    padding:
        7px
        11px;

    display:flex;

    align-items:center;

    gap:6px;

    border-radius:50px;

    background:var(--neo);

    color:var(--blue);

    box-shadow:
        inset 3px 3px 7px var(--shadow-dark),
        inset -3px -3px 7px #fff;

    font-size:10px;

    font-weight:900;

    letter-spacing:.04em;
}


/* =========================================================
   WELCOME
   ========================================================= */

.welcome-card{

    position:relative;

    overflow:hidden;

    margin-top:18px;

    padding:20px;

    border-radius:23px;

    background:
        linear-gradient(
            135deg,
            rgba(91,127,224,.12),
            rgba(123,95,231,.08)
        );

    box-shadow:
        inset 5px 5px 12px
        rgba(195,201,209,.65),

        inset -5px -5px 12px #fff;
}


.welcome-card h2{

    margin:0 0 7px;

    color:var(--title);

    font-size:20px;

    font-weight:800;
}


.welcome-card p{

    margin:0;

    color:#70798a;

    font-size:13px;

    line-height:1.7;
}


/* =========================================================
   LOGIN CTA
   ========================================================= */

.login-cta{

    margin-top:14px;

    padding:15px;

    display:flex;

    align-items:center;

    gap:13px;

    border-radius:20px;

    background:var(--neo);

    box-shadow:
        6px 6px 14px var(--shadow-dark),
        -6px -6px 14px #fff;
}


.login-cta-text{

    min-width:0;

    flex:1;
}


.login-cta-text strong{

    display:block;

    margin-bottom:4px;

    color:var(--title);

    font-size:13px;

    font-weight:800;

    line-height:1.4;
}


.login-cta-text span{

    display:block;

    color:var(--muted);

    font-size:11px;

    line-height:1.5;
}


.login-btn{

    min-width:105px;

    min-height:43px;

    padding:
        0
        14px;

    flex-shrink:0;

    display:flex;

    align-items:center;

    justify-content:center;

    gap:7px;

    border-radius:50px;

    background:
        linear-gradient(
            135deg,
            var(--blue),
            var(--purple)
        );

    color:#fff;

    text-decoration:none;

    font-size:12px;

    font-weight:800;

    box-shadow:
        0 8px 20px
        rgba(91,127,224,.25);

    transition:.18s ease;
}


.login-btn:hover{

    color:#fff;

    transform:translateY(-2px);
}


.login-btn:active{

    transform:scale(.96);
}


/* =========================================================
   SECTION
   ========================================================= */

.section{

    margin-top:24px;
}


.section-title{

    margin:
        0
        0
        13px;

    color:var(--title);

    font-size:17px;

    font-weight:800;
}


/* =========================================================
   PUBLIC GRID
   ========================================================= */

.public-grid{

    display:grid;

    grid-template-columns:
        repeat(2,1fr);

    gap:14px;
}


.public-card{

    position:relative;

    min-height:145px;

    padding:
        17px
        11px;

    display:flex;

    flex-direction:column;

    align-items:center;

    justify-content:center;

    text-align:center;

    border-radius:22px;

    background:var(--neo);

    color:var(--dark);

    text-decoration:none;

    box-shadow:
        7px 7px 16px var(--shadow-dark),
        -7px -7px 16px #fff;

    transition:
        transform .18s ease,
        box-shadow .18s ease;
}


.public-card:hover{

    color:var(--dark);

    transform:
        translateY(-2px);
}


.public-card:active{

    transform:scale(.96);
}


.public-icon{

    width:54px;

    height:54px;

    margin-bottom:11px;

    display:flex;

    align-items:center;

    justify-content:center;

    border-radius:16px;

    background:var(--neo);

    color:var(--blue);

    font-size:22px;

    box-shadow:
        inset 4px 4px 8px var(--shadow-dark),
        inset -4px -4px 8px #fff;
}


.public-card h3{

    margin:
        0
        0
        4px;

    color:var(--title);

    font-size:14px;

    font-weight:800;
}


.public-card p{

    margin:0;

    color:var(--muted);

    font-size:11px;

    line-height:1.4;
}


/* =========================================================
   LOCKED FEATURES
   ========================================================= */

.locked-card{

    position:relative;

    width:100%;

    margin-bottom:12px;

    padding:16px;

    display:flex;

    align-items:center;

    gap:13px;

    border-radius:20px;

    background:var(--neo);

    color:var(--dark);

    text-decoration:none;

    box-shadow:
        6px 6px 14px var(--shadow-dark),
        -6px -6px 14px #fff;

    transition:
        transform .16s ease,
        box-shadow .16s ease;
}


.locked-card:hover{

    color:var(--dark);

    transform:translateY(-2px);
}


.locked-card:active{

    transform:scale(.98);
}


.locked-icon{

    width:48px;

    height:48px;

    min-width:48px;

    display:flex;

    align-items:center;

    justify-content:center;

    border-radius:15px;

    background:var(--neo);

    color:var(--red);

    box-shadow:
        inset 3px 3px 7px var(--shadow-dark),
        inset -3px -3px 7px #fff;
}


.locked-info{

    min-width:0;

    flex:1;
}


.locked-info strong{

    display:block;

    margin-bottom:4px;

    color:var(--title);

    font-size:13px;

    font-weight:800;
}


.locked-info span{

    display:block;

    color:var(--muted);

    font-size:11px;

    line-height:1.5;
}


.lock-symbol{

    width:31px;

    height:31px;

    min-width:31px;

    display:flex;

    align-items:center;

    justify-content:center;

    border-radius:50%;

    background:var(--neo);

    color:var(--red);

    font-size:11px;

    box-shadow:
        4px 4px 8px var(--shadow-dark),
        -4px -4px 8px #fff;
}


/* =========================================================
   NOTICE
   ========================================================= */

.notice-card{

    padding:17px;

    border-radius:20px;

    background:var(--neo);

    box-shadow:
        7px 7px 16px var(--shadow-dark),
        -7px -7px 16px #fff;
}


.notice-row{

    display:flex;

    align-items:flex-start;

    gap:12px;
}


.notice-icon{

    width:45px;

    height:45px;

    min-width:45px;

    display:flex;

    align-items:center;

    justify-content:center;

    border-radius:14px;

    background:var(--neo);

    color:var(--gold);

    box-shadow:
        inset 3px 3px 7px var(--shadow-dark),
        inset -3px -3px 7px #fff;
}


.notice-content strong{

    display:block;

    margin-bottom:4px;

    color:var(--title);

    font-size:13px;

    font-weight:800;
}


.notice-content p{

    margin:0;

    color:var(--muted);

    font-size:11px;

    line-height:1.55;
}


/* =========================================================
   FOOTER
   ========================================================= */

.guest-footer{

    margin-top:25px;

    padding:
        5px
        5px
        15px;

    text-align:center;

    color:var(--muted);

    font-size:11px;

    line-height:1.7;
}


.guest-footer a{

    color:var(--blue);

    text-decoration:none;

    font-weight:800;
}


.guest-footer a:hover{

    text-decoration:underline;
}


/* =========================================================
   MOBILE
   ========================================================= */

@media(max-width:600px){

    body{

        padding:
            9px
            8px
            24px;
    }


    .guest-header{

        padding:
            17px
            14px;
    }


    .header-content{

        gap:10px;

        padding-top:39px;
    }


    .logo{

        width:58px;

        height:58px;

        min-width:58px;

        font-size:25px;
    }


    .header-info h1{

        font-size:17px;
    }


    .header-info p{

        font-size:9.5px;
    }


    .guest-badge{

        padding:
            6px
            9px;

        font-size:9px;
    }


    .login-cta{

        align-items:flex-start;

        flex-direction:column;
    }


    .login-btn{

        width:100%;
    }


    .public-grid{

        gap:12px;
    }


    .public-card{

        min-height:138px;

        padding:
            16px
            9px;
    }


    .public-icon{

        width:51px;

        height:51px;

        font-size:20px;
    }


    .locked-card{

        padding:14px;
    }

}


/* =========================================================
   VERY SMALL MOBILE
   ========================================================= */

@media(max-width:360px){

    .language-btn{

        min-width:98px;

        font-size:11px;
    }


    .header-info h1{

        font-size:15.5px;
    }


    .guest-badge{

        font-size:8.5px;
    }


    .public-card{

        min-height:132px;
    }


    .public-card h3{

        font-size:13px;
    }


    .locked-info span{

        font-size:10.5px;
    }

}

</style>

</head>


<body>


<div class="guest-container">


<!-- =========================================================
     HEADER
     ========================================================= -->

<div class="guest-header">


    <!-- LANGUAGE SWITCHER -->

    <div class="language-switcher">


        <button
            type="button"
            class="language-btn"
            id="languageBtn"
            aria-expanded="false"
        >

            <i class="fa-solid fa-globe"></i>

            <span id="currentLanguage">
                हिन्दी
            </span>

            <span>
                ⌄
            </span>

        </button>


        <div
            class="language-menu"
            id="languageMenu"
        >

            <button
                type="button"
                class="language-option"
                data-lang="mai"
            >
                मैथिली
            </button>


            <button
                type="button"
                class="language-option active"
                data-lang="hi"
            >
                हिन्दी
            </button>


            <button
                type="button"
                class="language-option"
                data-lang="en"
            >
                English
            </button>

        </div>

    </div>


    <!-- HEADER CONTENT -->

    <div class="header-content">


        <div class="logo">
            🎓
        </div>


        <div class="header-info">


            <h1
                data-i18n="school"
            >
                पवन झा मैथमेटिक्स क्लासेज
            </h1>


            <p
                data-i18n="address"
            >
                वार्ड नं.-01, सुखपुर, सुपौल, बिहार-852130
            </p>


            <div class="guest-badge">

                <i class="fa-solid fa-user"></i>

                <span
                    data-i18n="guest_mode"
                >
                    GUEST MODE
                </span>

            </div>


        </div>


    </div>


</div>


<!-- =========================================================
     WELCOME
     ========================================================= -->

<div class="welcome-card">


    <h2
        data-i18n="welcome_title"
    >
        स्वागत है!
    </h2>


    <p
        data-i18n="welcome_text"
    >
        आप Guest Mode में हैं। यहाँ से आप app की public सुविधाएँ
        explore कर सकते हैं। अपनी personal सुविधाओं के लिए
        Student Login करें।
    </p>


</div>


<!-- =========================================================
     LOGIN CTA
     ========================================================= -->

<div class="login-cta">


    <div class="login-cta-text">


        <strong
            data-i18n="unlock_title"
        >
            अपना पूरा Student Experience unlock करें
        </strong>


        <span
            data-i18n="unlock_text"
        >
            Result, profile, progress और personal features
            access करने के लिए login करें।
        </span>


    </div>


    <a
        href="login.php"
        class="login-btn"
        onclick="
            guestEvent(
                'guest_login_click',
                'guest_dashboard'
            );
        "
    >

        <i class="fa-solid fa-right-to-bracket"></i>


        <span
            data-i18n="login_now"
        >
            Login करें
        </span>


    </a>


</div>


<!-- =========================================================
     EXPLORE
     ========================================================= -->

<div class="section">


    <h3
        class="section-title"
        data-i18n="explore"
    >
        Explore करें
    </h3>


    <div class="public-grid">


        <!-- GALLERY -->

        <a
            href="gallery/index.php"
            class="public-card"
            onclick="
                guestEvent(
                    'guest_gallery_open',
                    'gallery'
                );
            "
        >

            <div class="public-icon">

                <i
                    class="fa-solid fa-images"
                ></i>

            </div>


            <h3
                data-i18n="gallery"
            >
                Gallery
            </h3>


            <p
                data-i18n="gallery_sub"
            >
                Photos & Videos
            </p>

        </a>


        <!-- GAMES -->

        <a
            href="games/index.php"
            class="public-card"
            onclick="
                guestEvent(
                    'guest_games_open',
                    'games'
                );
            "
        >

            <div class="public-icon">

                <i
                    class="fa-solid fa-gamepad"
                ></i>

            </div>


            <h3
                data-i18n="games"
            >
                Games
            </h3>


            <p
                data-i18n="games_sub"
            >
                Play & Learn
            </p>

        </a>


        <!-- STUDY MATERIAL -->

        <a
            href="study/index.php"
            class="public-card"
            onclick="
                guestEvent(
                    'guest_study_open',
                    'study'
                );
            "
        >

            <div class="public-icon">

                <i
                    class="fa-solid fa-book-open"
                ></i>

            </div>


            <h3
                data-i18n="study"
            >
                Study Material
            </h3>


            <p
                data-i18n="study_sub"
            >
                Notes & Learning
            </p>

        </a>


        <!-- MAIN WEBSITE -->

        <a
            href="https://shivamonline.gt.tc"
            target="_blank"
            rel="noopener noreferrer"
            class="public-card"
            onclick="
                guestEvent(
                    'guest_website_open',
                    'website'
                );
            "
        >

            <div class="public-icon">

                <i
                    class="fa-solid fa-globe"
                ></i>

            </div>


            <h3
                data-i18n="website"
            >
                Website
            </h3>


            <p
                data-i18n="website_sub"
            >
                Main Website देखें
            </p>

        </a>


    </div>


</div>


<!-- =========================================================
     STUDENT FEATURES
     ========================================================= -->

<div class="section">


    <h3
        class="section-title"
        data-i18n="student_features"
    >
        Student Features
    </h3>


    <!-- RESULT -->

    <a
        href="login.php"
        class="locked-card"
        onclick="
            guestEvent(
                'guest_locked_result',
                'results'
            );
        "
    >

        <div class="locked-icon">

            <i
                class="fa-solid fa-square-poll-vertical"
            ></i>

        </div>


        <div class="locked-info">

            <strong
                data-i18n="my_result"
            >
                My Result
            </strong>


            <span
                data-i18n="my_result_sub"
            >
                अपना academic result देखने के लिए login करें।
            </span>

        </div>


        <div class="lock-symbol">

            <i class="fa-solid fa-lock"></i>

        </div>

    </a>


    <!-- PROFILE -->

    <a
        href="login.php"
        class="locked-card"
        onclick="
            guestEvent(
                'guest_locked_profile',
                'profile'
            );
        "
    >

        <div class="locked-icon">

            <i
                class="fa-solid fa-user"
            ></i>

        </div>


        <div class="locked-info">

            <strong
                data-i18n="my_profile"
            >
                My Profile
            </strong>


            <span
                data-i18n="my_profile_sub"
            >
                अपना profile और personal details देखने के लिए login करें।
            </span>

        </div>


        <div class="lock-symbol">

            <i class="fa-solid fa-lock"></i>

        </div>

    </a>


    <!-- FEES -->

    <a
        href="login.php"
        class="locked-card"
        onclick="
            guestEvent(
                'guest_locked_fees',
                'fees'
            );
        "
    >

        <div class="locked-icon">

            <i
                class="fa-solid fa-indian-rupee-sign"
            ></i>

        </div>


        <div class="locked-info">

            <strong
                data-i18n="my_fees"
            >
                My Fees
            </strong>


            <span
                data-i18n="my_fees_sub"
            >
                अपनी fee status और payment details देखने के लिए login करें।
            </span>

        </div>


        <div class="lock-symbol">

            <i class="fa-solid fa-lock"></i>

        </div>

    </a>


    <!-- DOCUMENTS -->

    <a
        href="login.php"
        class="locked-card"
        onclick="
            guestEvent(
                'guest_locked_documents',
                'documents'
            );
        "
    >

        <div class="locked-icon">

            <i
                class="fa-solid fa-folder-open"
            ></i>

        </div>


        <div class="locked-info">

            <strong
                data-i18n="documents"
            >
                My Documents
            </strong>


            <span
                data-i18n="documents_sub"
            >
                Certificates और personal documents के लिए login करें।
            </span>

        </div>


        <div class="lock-symbol">

            <i class="fa-solid fa-lock"></i>

        </div>

    </a>


    <!-- NOTIFICATIONS -->

    <a
        href="login.php"
        class="locked-card"
        onclick="
            guestEvent(
                'guest_locked_notifications',
                'notifications'
            );
        "
    >

        <div class="locked-icon">

            <i
                class="fa-solid fa-bell"
            ></i>

        </div>


        <div class="locked-info">

            <strong
                data-i18n="notifications"
            >
                Notifications
            </strong>


            <span
                data-i18n="notifications_sub"
            >
                अपनी personal notifications देखने के लिए login करें।
            </span>

        </div>


        <div class="lock-symbol">

            <i class="fa-solid fa-lock"></i>

        </div>

    </a>


</div>


<!-- =========================================================
     NOTICE
     ========================================================= -->

<div class="section">


    <h3
        class="section-title"
        data-i18n="notice_title"
    >
        सूचना
    </h3>


    <div class="notice-card">


        <div class="notice-row">


            <div class="notice-icon">

                <i
                    class="fa-solid fa-bullhorn"
                ></i>

            </div>


            <div class="notice-content">


                <strong
                    data-i18n="notice_heading"
                >
                    PJMC में आपका स्वागत है
                </strong>


                <p
                    data-i18n="notice_text"
                >
                    General notices और public updates यहाँ
                    दिखाई जा सकती हैं।
                </p>


            </div>


        </div>


    </div>


</div>


<!-- =========================================================
     FOOTER
     ========================================================= -->

<div class="guest-footer">


    <span
        data-i18n="footer_text"
    >
        आप Guest Mode में हैं।
    </span>


    <br>


    <span
        data-i18n="footer_login"
    >
        Personal access के लिए
    </span>


    <a
        href="login.php"
        onclick="
            guestEvent(
                'guest_footer_login',
                'guest_dashboard'
            );
        "
    >

        <span
            data-i18n="student_login"
        >
            Student Login
        </span>

    </a>


</div>


</div>


<script>

/*
|--------------------------------------------------------------------------
| LANGUAGE DATA
|--------------------------------------------------------------------------
*/

const guestLanguages = {


    /* =====================================================
       MAITHILI
       ===================================================== */

    mai: {

        school:
            "पवन झा मैथमेटिक्स क्लासेज",

        address:
            "वार्ड नं.-01, सुखपुर, सुपौल, बिहार-852130",

        guest_mode:
            "GUEST MODE",

        welcome_title:
            "स्वागत छै!",

        welcome_text:
            "अहाँ Guest Mode मे छी। एतय सँ अहाँ app कऽ public सुविधा explore कऽ सकैत छी। अपन personal सुविधा लेल Student Login करू।",

        unlock_title:
            "अपन पूरा Student Experience unlock करू",

        unlock_text:
            "Result, profile, progress आ personal features access करबाक लेल login करू।",

        login_now:
            "Login करू",

        explore:
            "Explore करू",

        gallery:
            "Gallery",

        gallery_sub:
            "Photos & Videos",

        games:
            "Games",

        games_sub:
            "Play & Learn",

        study:
            "Study Material",

        study_sub:
            "Notes & Learning",

        website:
            "Website",

        website_sub:
            "Main Website देखू",

        student_features:
            "Student Features",

        my_result:
            "अपन Result",

        my_result_sub:
            "अपन academic result देखबाक लेल login करू।",

        my_profile:
            "अपन Profile",

        my_profile_sub:
            "अपन profile आ personal details देखबाक लेल login करू।",

        my_fees:
            "अपन Fees",

        my_fees_sub:
            "अपन fee status आ payment details देखबाक लेल login करू।",

        documents:
            "अपन Documents",

        documents_sub:
            "Certificate आ personal documents लेल login करू।",

        notifications:
            "Notifications",

        notifications_sub:
            "अपन personal notification देखबाक लेल login करू।",

        notice_title:
            "सूचना",

        notice_heading:
            "PJMC मे अहाँक स्वागत अछि",

        notice_text:
            "General notice आ public update एतय देखाओल जा सकैत अछि।",

        footer_text:
            "अहाँ Guest Mode मे छी।",

        footer_login:
            "Personal access लेल",

        student_login:
            "Student Login"

    },


    /* =====================================================
       HINDI
       ===================================================== */

    hi: {

        school:
            "पवन झा मैथमेटिक्स क्लासेज",

        address:
            "वार्ड नं.-01, सुखपुर, सुपौल, बिहार-852130",

        guest_mode:
            "GUEST MODE",

        welcome_title:
            "स्वागत है!",

        welcome_text:
            "आप Guest Mode में हैं। यहाँ से आप app की public सुविधाएँ explore कर सकते हैं। अपनी personal सुविधाओं के लिए Student Login करें।",

        unlock_title:
            "अपना पूरा Student Experience unlock करें",

        unlock_text:
            "Result, profile, progress और personal features access करने के लिए login करें।",

        login_now:
            "Login करें",

        explore:
            "Explore करें",

        gallery:
            "Gallery",

        gallery_sub:
            "Photos & Videos",

        games:
            "Games",

        games_sub:
            "Play & Learn",

        study:
            "Study Material",

        study_sub:
            "Notes & Learning",

        website:
            "Website",

        website_sub:
            "Main Website देखें",

        student_features:
            "Student Features",

        my_result:
            "My Result",

        my_result_sub:
            "अपना academic result देखने के लिए login करें।",

        my_profile:
            "My Profile",

        my_profile_sub:
            "अपना profile और personal details देखने के लिए login करें।",

        my_fees:
            "My Fees",

        my_fees_sub:
            "अपना fee status और payment details देखने के लिए login करें।",

        documents:
            "My Documents",

        documents_sub:
            "Certificates और personal documents के लिए login करें।",

        notifications:
            "Notifications",

        notifications_sub:
            "अपनी personal notifications देखने के लिए login करें।",

        notice_title:
            "सूचना",

        notice_heading:
            "PJMC में आपका स्वागत है",

        notice_text:
            "General notices और public updates यहाँ दिखाई जा सकती हैं।",

        footer_text:
            "आप Guest Mode में हैं।",

        footer_login:
            "Personal access के लिए",

        student_login:
            "Student Login"

    },


    /* =====================================================
       ENGLISH
       ===================================================== */

    en: {

        school:
            "Pawan Jha Mathematics Classes",

        address:
            "Ward No.-01, Sukhpur, Supaul, Bihar-852130",

        guest_mode:
            "GUEST MODE",

        welcome_title:
            "Welcome!",

        welcome_text:
            "You are using Guest Mode. Explore the public features of the app. Login as a student to access your personal features.",

        unlock_title:
            "Unlock Your Full Student Experience",

        unlock_text:
            "Login to access your result, profile, progress and other personal features.",

        login_now:
            "Login Now",

        explore:
            "Explore",

        gallery:
            "Gallery",

        gallery_sub:
            "Photos & Videos",

        games:
            "Games",

        games_sub:
            "Play & Learn",

        study:
            "Study Material",

        study_sub:
            "Notes & Learning",

        website:
            "Website",

        website_sub:
            "Visit Main Website",

        student_features:
            "Student Features",

        my_result:
            "My Result",

        my_result_sub:
            "Login to view your personal academic result.",

        my_profile:
            "My Profile",

        my_profile_sub:
            "Login to view your profile and personal details.",

        my_fees:
            "My Fees",

        my_fees_sub:
            "Login to view your fee status and payment details.",

        documents:
            "My Documents",

        documents_sub:
            "Login to access certificates and personal documents.",

        notifications:
            "Notifications",

        notifications_sub:
            "Login to view your personal notifications.",

        notice_title:
            "Notice",

        notice_heading:
            "Welcome to PJMC",

        notice_text:
            "General notices and public updates can appear here.",

        footer_text:
            "You are using Guest Mode.",

        footer_login:
            "For personal access,",

        student_login:
            "Student Login"

    }

};


/*
|--------------------------------------------------------------------------
| LANGUAGE NAMES
|--------------------------------------------------------------------------
*/

const guestLanguageNames = {

    mai:
        "मैथिली",

    hi:
        "हिन्दी",

    en:
        "English"

};


/*
|--------------------------------------------------------------------------
| LANGUAGE ELEMENTS
|--------------------------------------------------------------------------
*/

const languageBtn =
    document.getElementById(
        'languageBtn'
    );


const languageMenu =
    document.getElementById(
        'languageMenu'
    );


const currentLanguage =
    document.getElementById(
        'currentLanguage'
    );


const languageOptions =
    document.querySelectorAll(
        '.language-option'
    );


/*
|--------------------------------------------------------------------------
| APPLY LANGUAGE
|--------------------------------------------------------------------------
*/

function applyGuestLanguage(lang){

    const t =
        guestLanguages[lang]
        ||
        guestLanguages.hi;


    document
        .querySelectorAll(
            '[data-i18n]'
        )
        .forEach(
            function(el){

                const key =
                    el.getAttribute(
                        'data-i18n'
                    );


                if(
                    Object.prototype.hasOwnProperty.call(
                        t,
                        key
                    )
                ){

                    el.textContent =
                        t[key];

                }

            }
        );


    if(currentLanguage){

        currentLanguage.textContent =
            guestLanguageNames[lang]
            ||
            guestLanguageNames.hi;

    }


    languageOptions.forEach(
        function(option){

            option.classList.toggle(

                'active',

                option.getAttribute(
                    'data-lang'
                ) === lang

            );

        }
    );


    /*
    |--------------------------------------------------------------------------
    | SAVE GUEST LANGUAGE
    |--------------------------------------------------------------------------
    */

    localStorage.setItem(
        'guestDashboardLanguage',
        lang
    );

}


/*
|--------------------------------------------------------------------------
| CLOSE LANGUAGE MENU
|--------------------------------------------------------------------------
*/

function closeLanguageMenu(){

    if(languageMenu){

        languageMenu.classList.remove(
            'show'
        );

    }


    if(languageBtn){

        languageBtn.setAttribute(
            'aria-expanded',
            'false'
        );

    }

}


/*
|--------------------------------------------------------------------------
| LANGUAGE BUTTON
|--------------------------------------------------------------------------
*/

if(
    languageBtn &&
    languageMenu
){

    languageBtn.addEventListener(
        'click',
        function(event){

            event.stopPropagation();


            const open =
                languageMenu.classList.toggle(
                    'show'
                );


            languageBtn.setAttribute(
                'aria-expanded',
                open
                    ? 'true'
                    : 'false'
            );

        }
    );

}


/*
|--------------------------------------------------------------------------
| LANGUAGE OPTIONS
|--------------------------------------------------------------------------
*/

languageOptions.forEach(
    function(option){

        option.addEventListener(
            'click',
            function(event){

                event.stopPropagation();


                const lang =
                    this.getAttribute(
                        'data-lang'
                    );


                applyGuestLanguage(
                    lang
                );


                closeLanguageMenu();


                guestEvent(
                    'guest_language_change',
                    lang
                );

            }
        );

    }
);


/*
|--------------------------------------------------------------------------
| OUTSIDE CLICK
|--------------------------------------------------------------------------
*/

document.addEventListener(
    'click',
    function(event){

        const picker =
            document.querySelector(
                '.language-switcher'
            );


        if(
            picker &&
            !picker.contains(
                event.target
            )
        ){

            closeLanguageMenu();

        }

    }
);


/*
|--------------------------------------------------------------------------
| DEFAULT LANGUAGE
|--------------------------------------------------------------------------
*/

const savedGuestLanguage =
    localStorage.getItem(
        'guestDashboardLanguage'
    )
    ||
    'hi';


applyGuestLanguage(
    savedGuestLanguage
);


/*
|--------------------------------------------------------------------------
| GUEST ANALYTICS EVENT
|--------------------------------------------------------------------------
*/

function guestEvent(
    eventName,
    pagePath
){

    try {

        const data =
            new URLSearchParams();


        data.append(
            'event_name',
            eventName
        );


        data.append(
            'page_name',
            pagePath
        );


        /*
        |--------------------------------------------------------------------------
        | sendBeacon
        |--------------------------------------------------------------------------
        */

        if(
            navigator.sendBeacon
        ){

            navigator.sendBeacon(
                'guest_analytics.php',
                data
            );


        }else{


            /*
            |--------------------------------------------------------------------------
            | Fallback
            |--------------------------------------------------------------------------
            */

            fetch(
                'guest_analytics.php',
                {
                    method:'POST',

                    body:data,

                    keepalive:true
                }
            ).catch(
                function(){}
            );

        }


    } catch(e) {

        /*
        |--------------------------------------------------------------------------
        | Never break dashboard
        |--------------------------------------------------------------------------
        */

        console.log(
            'Guest Analytics Error:',
            e
        );

    }

}

</script>


</body>

</html>