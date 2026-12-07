<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

/*
=========================================================
PJMC STUDENT ERP
Homework

File:
student/homework/index.php
=========================================================
*/

/*
=========================================================
STUDENT SESSION
=========================================================
*/

if (session_status() === PHP_SESSION_NONE) {

    session_name('PJMC_STUDENT_SESSION');

    session_start();
}


/*
=========================================================
LOGIN CHECK
=========================================================
*/

if (!isset($_SESSION['student_id'])) {

    header("Location: ../login.php");
    exit;
}


/*
=========================================================
DATABASE
=========================================================
*/

require_once("../../config.php");


/*
=========================================================
STUDENT
=========================================================
*/

$studentId = (int)$_SESSION['student_id'];


$stmt = $conn->prepare("
    SELECT
        class,
        student_name
    FROM students
    WHERE id = ?
    LIMIT 1
");


$stmt->execute([
    $studentId
]);


$student = $stmt->fetch(
    PDO::FETCH_ASSOC
);


if (!$student) {

    session_destroy();

    header("Location: ../login.php");
    exit;
}


$class = trim(
    (string)$student['class']
);


/*
=========================================================
SUBJECTS
=========================================================
*/

$subjects = [

    "Mathematics",
    "Science",
    "Social Science",
    "Other"

];


$icons = [

    "fa-square-root-variable",
    "fa-flask",
    "fa-earth-asia",
    "fa-book"

];


/*
=========================================================
TOTAL HOMEWORK

IMPORTANT:
Multiple class supported.

Example:

homework.class = 8,9,10

Student class = 8

यह homework student को दिखेगा।
=========================================================
*/

$totalStmt = $conn->prepare("

    SELECT COUNT(*)

    FROM homework

    WHERE FIND_IN_SET(

        ?,

        REPLACE(
            TRIM(class),
            ' ',
            ''
        )

    ) > 0

");


$totalStmt->execute([
    $class
]);


$totalHomework =
    (int)$totalStmt->fetchColumn();

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width,initial-scale=1"
>

<title>
    Homework
</title>


<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>


<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>


<style>

body{

    background:#eef3fb;

}


/*=========================================================
BANNER
=========================================================*/

.banner{

    position:relative;

    overflow:hidden;

    background:
    linear-gradient(
        135deg,
        #0d6efd,
        #6610f2
    );

    border-radius:22px;

    padding:25px;

    color:#fff;

    box-shadow:
    0 10px 30px
    rgba(13,110,253,.25);

    animation:
    glow 2s infinite alternate;

}


.banner::before{

    content:"";

    position:absolute;

    width:180px;

    height:180px;

    border-radius:50%;

    right:-70px;

    top:-100px;

    background:
    rgba(255,255,255,.10);

}


.banner-content{

    position:relative;

    z-index:2;

}


@keyframes glow{

    from{

        box-shadow:
        0 0 10px
        rgba(13,110,253,.3);

    }

    to{

        box-shadow:
        0 0 28px
        rgba(13,110,253,.65);

    }

}


/*=========================================================
SUBJECT CARD
=========================================================*/

.subject-card{

    border:none;

    border-radius:20px;

    box-shadow:
    0 5px 20px
    rgba(0,0,0,.08);

    transition:
    .3s;

    cursor:pointer;

    overflow:hidden;

}


.subject-card:hover{

    transform:
    translateY(-6px);

    box-shadow:
    0 15px 35px
    rgba(13,110,253,.20);

}


/*=========================================================
NEW BADGE
=========================================================*/

.new-badge{

    display:inline-flex;

    align-items:center;

    gap:5px;

    padding:7px 12px;

    border-radius:30px;

    font-size:11px;

    font-weight:800;

    color:#fff;

    background:
    linear-gradient(
        135deg,
        #dc3545,
        #ff4d6d
    );

    box-shadow:
    0 5px 15px
    rgba(220,53,69,.25);

}


.zero-badge{

    display:inline-flex;

    align-items:center;

    padding:7px 12px;

    border-radius:30px;

    font-size:11px;

    font-weight:800;

}


/*=========================================================
MOBILE
=========================================================*/

@media(max-width:768px){

    .banner{

        padding:20px;

        border-radius:18px;

    }


    .banner h2{

        font-size:22px;

    }


    .banner p{

        font-size:13px;

    }


    .subject-card{

        border-radius:18px;

    }

}



/* =========================================================
   PJMC PREMIUM GLASS LAYER — VISUAL ONLY
   Existing PHP/session/database logic remains unchanged.
========================================================= */
:root {
    --pjmc-ink: #17213b;
    --pjmc-muted: #71809f;
    --pjmc-blue: #4f66f5;
    --pjmc-violet: #8b5cf6;
    --pjmc-glass: rgba(255,255,255,.70);
    --pjmc-stroke: rgba(255,255,255,.82);
}

html { scroll-behavior: smooth; }
body {
    min-height: 100vh;
    overflow-x: hidden;
    color: var(--pjmc-ink);
    background:
        radial-gradient(ellipse at 8% 3%, rgba(91,120,255,.16), transparent 34%),
        radial-gradient(ellipse at 95% 22%, rgba(164,109,255,.15), transparent 33%),
        linear-gradient(145deg, #f4f7ff 0%, #edf2ff 45%, #f8f5ff 100%);
    background-attachment: fixed;
    -webkit-font-smoothing: antialiased;
}
body::before, body::after {
    content: "";
    position: fixed;
    z-index: -1;
    width: 240px;
    height: 240px;
    border-radius: 50%;
    pointer-events: none;
    filter: blur(3px);
    opacity: .55;
    animation: pjmcOrbFloat 11s ease-in-out infinite alternate;
}
body::before {
    top: 23%; left: -145px;
    background: radial-gradient(circle, rgba(99,137,255,.24), transparent 70%);
}
body::after {
    right: -150px; bottom: 8%;
    background: radial-gradient(circle, rgba(177,116,255,.22), transparent 70%);
    animation-delay: -4s;
}
.container.py-4 { position: relative; z-index: 1; max-width: 1180px; }

.banner {
    isolation: isolate;
    padding: clamp(22px, 4vw, 34px) !important;
    border: 1px solid rgba(255,255,255,.42);
    border-radius: 28px !important;
    background:
        radial-gradient(circle at 88% 7%, rgba(255,255,255,.25), transparent 27%),
        linear-gradient(125deg, #3968ed 0%, #6654ed 52%, #8b50dc 100%) !important;
    box-shadow: 0 22px 55px rgba(75,91,218,.24), inset 0 1px 0 rgba(255,255,255,.35) !important;
    animation: pjmcBannerIn .65s cubic-bezier(.2,.75,.25,1) both, glow 3s ease-in-out 0.7s infinite alternate !important;
}
.banner::before {
    width: 260px !important; height: 260px !important;
    right: -74px !important; top: -150px !important;
    border: 1px solid rgba(255,255,255,.18);
    box-shadow: 0 0 0 22px rgba(255,255,255,.035), 0 0 0 45px rgba(255,255,255,.025);
}
.banner::after {
    content: ""; position: absolute; z-index: -1;
    width: 95px; height: 95px; border-radius: 27px;
    right: 20%; bottom: -64px; transform: rotate(28deg);
    background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.10);
}
.banner h2 { font-size: clamp(24px, 4vw, 33px); letter-spacing: -.7px; font-weight: 850; margin-bottom: 10px; text-shadow: 0 2px 12px rgba(25,34,108,.16); }
.banner p { color: rgba(255,255,255,.88); font-weight: 500; line-height: 1.7; }
.banner p b { color: #fff; font-weight: 800; }

/* Dashboard return button at the very top */
.dashboard-topbar {
    display:flex;
    align-items:center;
    justify-content:flex-start;
    margin:0 0 18px;
    animation:pjmcFadeUp .45s ease both;
}
.dashboard-back-btn {
    position:relative;
    display:inline-flex;
    align-items:center;
    gap:12px;
    max-width:100%;
    padding:10px 17px 10px 10px;
    overflow:hidden;
    color:#33446f;
    text-decoration:none;
    border:1px solid rgba(255,255,255,.92);
    border-radius:18px;
    background:linear-gradient(135deg,rgba(255,255,255,.92),rgba(239,243,255,.72));
    -webkit-backdrop-filter:blur(16px);
    backdrop-filter:blur(16px);
    box-shadow:0 9px 24px rgba(52,69,130,.09),inset 0 1px 0 rgba(255,255,255,.95);
    transition:transform .2s ease,box-shadow .2s ease,border-color .2s ease;
    -webkit-tap-highlight-color:transparent;
}
.dashboard-back-btn::after {
    content:"";
    position:absolute;
    top:-50%;left:-60%;
    width:35%;height:200%;
    transform:rotate(22deg);
    background:linear-gradient(90deg,transparent,rgba(255,255,255,.6),transparent);
    transition:left .45s ease;
    pointer-events:none;
}
.dashboard-back-btn:hover {
    color:#2f4ed6;
    transform:translateY(-2px);
    border-color:rgba(117,134,246,.4);
    box-shadow:0 13px 28px rgba(68,84,173,.15),inset 0 1px 0 #fff;
}
.dashboard-back-btn:hover::after { left:130%; }
.dashboard-back-btn:active { transform:scale(.97); box-shadow:0 5px 13px rgba(68,84,173,.12); }
.dashboard-back-btn:focus-visible { outline:3px solid rgba(82,112,239,.45); outline-offset:3px; }
.dashboard-back-icon {
    display:grid;
    place-items:center;
    width:43px;height:43px;flex:0 0 43px;
    color:#fff;
    border-radius:14px;
    background:linear-gradient(135deg,#4f70ef,#8a55e8);
    box-shadow:0 7px 17px rgba(86,93,226,.25),inset 0 1px 0 rgba(255,255,255,.3);
    font-size:16px;
}
.dashboard-back-copy { display:block; min-width:0; line-height:1.25; }
.dashboard-back-copy strong { display:block; color:#2c385f; font-size:13px; font-weight:850; letter-spacing:.1px; }
.dashboard-back-copy small { display:block; margin-top:4px; color:#818cab; font-size:11px; font-weight:500; }
.dashboard-back-chevron { margin-left:4px; color:#7b86af; font-size:12px; transition:transform .2s ease; }
.dashboard-back-btn:hover .dashboard-back-chevron { transform:translateX(-3px); }

/* Subject search / helper toolbar */
.subject-toolbar {
    display: flex; align-items: center; justify-content: space-between; gap: 18px;
    flex-wrap: wrap; margin-bottom: 26px; padding: 17px 20px;
    border-radius: 22px; border: 1px solid var(--pjmc-stroke);
    background: var(--pjmc-glass);
    -webkit-backdrop-filter: blur(18px); backdrop-filter: blur(18px);
    box-shadow: 0 10px 30px rgba(54,71,130,.06), inset 0 1px 0 rgba(255,255,255,.9);
    animation: pjmcFadeUp .55s .08s both;
}
.subject-toolbar-title { display:flex; align-items:center; gap:12px; }
.subject-toolbar-icon {
    display:grid; place-items:center; width:44px; height:44px; flex:0 0 44px;
    color:#fff; border-radius:15px; background:linear-gradient(135deg,#5277f5,#9257e9);
    box-shadow:0 8px 20px rgba(99,91,230,.25);
}
.subject-toolbar-title strong { display:block; color:#202c4c; font-size:15px; letter-spacing:-.2px; }
.subject-toolbar-title small { display:block; margin-top:3px; color:#7b87a4; font-size:12px; }
.subject-search { position:relative; flex:1 1 260px; max-width:390px; }
.subject-search > i { position:absolute; top:50%; left:16px; transform:translateY(-50%); color:#8290b1; pointer-events:none; }
.subject-search input {
    width:100%; min-height:48px; padding:12px 15px 12px 44px;
    border:1px solid rgba(120,139,192,.19); border-radius:15px; outline:none;
    color:#202c4c; background:rgba(255,255,255,.75);
    box-shadow:inset 0 1px 2px rgba(31,51,110,.025);
    transition:border-color .22s, box-shadow .22s, background .22s;
}
.subject-search input::placeholder { color:#9ba6bf; }
.subject-search input:focus { border-color:rgba(91,106,245,.55); background:#fff; box-shadow:0 0 0 4px rgba(91,106,245,.10); }

.subject-card {
    position:relative; isolation:isolate; height:100%; min-height:285px;
    border:1px solid rgba(255,255,255,.92) !important;
    border-radius:25px !important;
    background:linear-gradient(145deg,rgba(255,255,255,.88),rgba(255,255,255,.58)) !important;
    -webkit-backdrop-filter:blur(18px); backdrop-filter:blur(18px);
    box-shadow:0 10px 28px rgba(42,61,117,.075), inset 0 1px 0 rgba(255,255,255,.95) !important;
    transition:transform .28s cubic-bezier(.2,.75,.25,1), box-shadow .28s, border-color .28s !important;
    transform:translateZ(0);
}
.subject-card::before {
    content:""; position:absolute; z-index:-1; top:0; left:18px; right:18px; height:3px;
    border-radius:0 0 8px 8px; opacity:.8;
    background:linear-gradient(90deg,#5477f8,#a16af2);
}
.subject-card::after {
    content:""; position:absolute; z-index:-1; right:-58px; top:68px; width:155px; height:155px;
    border-radius:50%; background:radial-gradient(circle,rgba(112,127,255,.09),transparent 68%);
    pointer-events:none;
}
.subject-card:hover, .subject-card:focus-within {
    transform:translateY(-7px) scale(1.012) !important;
    border-color:rgba(134,144,255,.45) !important;
    box-shadow:0 22px 42px rgba(67,83,180,.15), 0 0 0 4px rgba(255,255,255,.38), inset 0 1px 0 #fff !important;
}
.subject-card:active { transform:scale(.975) !important; box-shadow:0 7px 18px rgba(67,83,180,.14) !important; }
.row > div > a { display:block; height:100%; border-radius:25px; text-decoration:none; -webkit-tap-highlight-color:transparent; }
.subject-card .card-body { position:relative; z-index:1; padding:27px 20px 24px !important; }
.subject-card .fa-4x {
    display:inline-flex; align-items:center; justify-content:center;
    width:92px; height:92px; border-radius:29px; font-size:2.15rem !important;
    color:#4e6cf0 !important; background:linear-gradient(145deg,#eef2ff,#e5eaff);
    box-shadow:inset 0 1px 0 rgba(255,255,255,.95),0 10px 24px rgba(73,99,220,.10);
    transition:transform .28s, box-shadow .28s;
}
.row > div:nth-child(2) .subject-card .fa-4x { color:#0f9c95 !important; background:linear-gradient(145deg,#e5fbf8,#d8f5f4); }
.row > div:nth-child(3) .subject-card .fa-4x { color:#b36a1d !important; background:linear-gradient(145deg,#fff4df,#ffe9c5); }
.row > div:nth-child(4) .subject-card .fa-4x { color:#8754df !important; background:linear-gradient(145deg,#f2eaff,#e8dcff); }
.subject-card:hover .fa-4x { transform:translateY(-3px) rotate(-3deg); box-shadow:inset 0 1px 0 #fff,0 15px 28px rgba(73,99,220,.17); }
.subject-card h4 { margin-bottom:8px !important; letter-spacing:-.45px; font-size:19px; color:#202b4b !important; }
.subject-card p { color:#7d89a5 !important; font-size:13px; margin-bottom:19px; }
.subject-card .btn-primary {
    position:relative; overflow:hidden; min-height:43px; padding:10px 19px;
    border:0 !important; border-radius:14px !important;
    color:#fff; font-weight:750; letter-spacing:.1px;
    background:linear-gradient(110deg,#4f70ef,#8258eb) !important;
    box-shadow:0 8px 18px rgba(86,93,226,.23);
    transition:transform .2s,box-shadow .2s,filter .2s;
}
.subject-card:hover .btn-primary { box-shadow:0 11px 23px rgba(86,93,226,.32); filter:saturate(1.12); }
.subject-card .btn-primary:active { transform:scale(.94); }
.new-badge { box-shadow:0 7px 18px rgba(220,53,69,.22) !important; animation:pjmcBadgePulse 2.4s ease-in-out infinite; }
.zero-badge { background:#eef1f7 !important; color:#66728e !important; border:1px solid rgba(126,142,178,.12); }

/* Lower information and study encouragement panels */
.alert-info {
    color:#34528d !important; border:1px solid rgba(119,157,255,.19) !important;
    background:rgba(232,240,255,.72) !important; -webkit-backdrop-filter:blur(14px); backdrop-filter:blur(14px);
    box-shadow:0 8px 22px rgba(50,80,145,.055); padding:16px 20px !important;
}
.container > .text-center .card {
    border:1px solid rgba(255,255,255,.9) !important; border-radius:25px !important;
    background:linear-gradient(145deg,rgba(255,255,255,.82),rgba(255,255,255,.57)) !important;
    -webkit-backdrop-filter:blur(18px); backdrop-filter:blur(18px);
    box-shadow:0 14px 35px rgba(48,63,119,.07) !important;
}
.container > .text-center .card-body { padding:27px !important; }
.container > .text-center h5 { font-weight:800; letter-spacing:-.2px; }
.container > .text-center p { line-height:1.8; }
hr { border-color:rgba(129,145,186,.22) !important; opacity:1; }

/* Touch ripple injected on tap/click */
.pjmc-ripple {
    position:absolute; pointer-events:none; border-radius:50%;
    transform:scale(0); opacity:.36; background:rgba(107,126,255,.45);
    animation:pjmcRipple .58s ease-out forwards; z-index:4;
}
.filter-empty {
    display:none; padding:24px; margin:0 0 22px; text-align:center;
    color:#687797; border:1px solid rgba(255,255,255,.88); border-radius:20px;
    background:rgba(255,255,255,.68); box-shadow:0 10px 26px rgba(42,61,117,.05);
}
.filter-empty.show { display:block; animation:pjmcFadeUp .22s ease both; }

@keyframes pjmcOrbFloat { from { transform:translate3d(0,-8px,0) scale(.95); } to { transform:translate3d(22px,18px,0) scale(1.08); } }
@keyframes pjmcBannerIn { from { opacity:0; transform:translateY(14px) scale(.99); } to { opacity:1; transform:translateY(0) scale(1); } }
@keyframes pjmcFadeUp { from { opacity:0; transform:translateY(12px); } to { opacity:1; transform:translateY(0); } }
@keyframes pjmcBadgePulse { 0%,100% { transform:scale(1); } 50% { transform:scale(1.045); } }
@keyframes pjmcRipple { to { transform:scale(1); opacity:0; } }

@media(max-width:768px) {
    .dashboard-topbar { margin-bottom:14px; }
    .dashboard-back-btn { gap:10px; padding:8px 13px 8px 8px; border-radius:16px; }
    .dashboard-back-icon { width:40px; height:40px; flex-basis:40px; border-radius:13px; }
    .dashboard-back-copy strong { font-size:12px; }
    .dashboard-back-copy small { font-size:10px; }
    .container.py-4 { padding-left:15px; padding-right:15px; }
    .banner { border-radius:23px !important; margin-bottom:20px !important; }
    .subject-toolbar { padding:15px; gap:14px; border-radius:19px; }
    .subject-search { flex-basis:100%; max-width:none; }
    .subject-card { min-height:260px; border-radius:22px !important; }
    .subject-card .card-body { padding:23px 15px 20px !important; }
    .subject-card .fa-4x { width:78px; height:78px; border-radius:25px; font-size:1.9rem !important; }
    .subject-card h4 { font-size:17px; overflow-wrap:anywhere; }
    .subject-card .btn-primary { padding:9px 16px; }
}
@media(max-width:420px) {
    .banner h2 { font-size:21px !important; }
    .subject-card { min-height:246px; }
    .new-badge, .zero-badge { padding:6px 9px !important; font-size:10px !important; }
}
@media(hover:none) {
    .subject-card:hover { transform:none !important; }
    .subject-card:active { transform:scale(.975) !important; }
}
@media(prefers-reduced-motion:reduce) {
    *, *::before, *::after { animation-duration:.01ms !important; animation-iteration-count:1 !important; scroll-behavior:auto !important; transition-duration:.01ms !important; }
}

</style>

<style id="pjmc-card-water-wave-style">
/* Poore subject card par paani ki lehar.
   Card ke apne ::before/::after (upar ki patti, glow) use me hain,
   isliye lehar alag div layers se banti hai. Paani ~90% tak chadhta hai,
   upar ~10% khali rehta hai jisme tez lehar chalti hai. */
.subject-card{
    overflow:hidden;
    touch-action:manipulation;
    -webkit-tap-highlight-color:transparent;
}
.subject-card .pjmc-wave-layer{
    position:absolute;
    left:0;
    top:100%;
    width:200%;
    height:200%;
    z-index:0;
    pointer-events:none;
    background-repeat:repeat-x,no-repeat;
    background-size:25% 6%,100% 95%;
    background-position:0 0,0 100%;
    transition:top .45s cubic-bezier(.22,.75,.28,1);
    will-change:top,transform;
}
.subject-card .pjmc-wave-layer.pjmc-wave-back{
    opacity:.6;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 14' preserveAspectRatio='none'%3E%3Cpath d='M0 7 C12.5 14 37.5 14 50 7 S87.5 0 100 7 V14 H0 Z' fill='%2366e6ff'/%3E%3C/svg%3E"),linear-gradient(180deg,#66e6ff 0%,#2fa8ff 100%);
}
.subject-card .pjmc-wave-layer.pjmc-wave-front{
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 14' preserveAspectRatio='none'%3E%3Cpath d='M0 7 C12.5 0 37.5 0 50 7 S87.5 14 100 7 V14 H0 Z' fill='%2300d7ff'/%3E%3C/svg%3E"),linear-gradient(180deg,#00d7ff 0%,#168cff 45%,#006cff 100%);
}
.subject-card.pjmc-wave-active .pjmc-wave-layer.pjmc-wave-back{
    top:1%;
    animation:pjmcCardWaveBack .75s linear infinite;
}
.subject-card.pjmc-wave-active .pjmc-wave-layer.pjmc-wave-front{
    top:-1%;
    animation:pjmcCardWaveFront .95s linear infinite;
}
/* card ka text paani ke upar saaf dikhe */
.subject-card.pjmc-wave-active h4,
.subject-card.pjmc-wave-active p,
.subject-card.pjmc-wave-active .text-dark,
.subject-card.pjmc-wave-active .text-muted{
    color:#fff!important;
}
@keyframes pjmcCardWaveFront{
    0%{transform:translate(0,0)}
    50%{transform:translate(-25%,-1.5%)}
    100%{transform:translate(-50%,0)}
}
@keyframes pjmcCardWaveBack{
    0%{transform:translate(-50%,0)}
    50%{transform:translate(-25%,1.5%)}
    100%{transform:translate(0,0)}
}
</style>

</head>


<body>


<div class="container py-4">

<!--=======================================================
BACK TO DASHBOARD
=======================================================-->
<div class="dashboard-topbar">
    <a href="/student/dashboard.php" class="dashboard-back-btn" aria-label="Back to Student Dashboard">
        <span class="dashboard-back-icon" aria-hidden="true">
            <i class="fa-solid fa-arrow-left"></i>
        </span>
        <span class="dashboard-back-copy">
            <strong>Back to Dashboard</strong>
            <small>मुख्य डैशबोर्ड पर वापस जाएँ</small>
        </span>
        <i class="fa-solid fa-chevron-left dashboard-back-chevron" aria-hidden="true"></i>
    </a>
</div>


<!--=======================================================
BANNER
========================================================-->

<div class="banner mb-4">

<div class="banner-content">

<h2>

📚

<?php

echo $totalHomework;

?>

होमवर्क उपलब्ध

</h2>


<p class="mb-0">

स्वागत है

<b>

<?php

echo htmlspecialchars(
    $student['student_name']
);

?>

</b>

&nbsp; | &nbsp;

Class

<b>

<?php

echo htmlspecialchars(
    $class
);

?>

</b>

</p>

</div>

</div>


<!--=======================================================
PREMIUM SUBJECT TOOLBAR
========================================================-->
<div class="subject-toolbar" aria-label="Subject tools">
    <div class="subject-toolbar-title">
        <div class="subject-toolbar-icon" aria-hidden="true">
            <i class="fa-solid fa-graduation-cap"></i>
        </div>
        <div>
            <strong>अपना विषय चुनें</strong>
            <small>होमवर्क देखने के लिए किसी कार्ड पर टैप करें</small>
        </div>
    </div>
    <label class="subject-search" for="subjectSearch">
        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
        <input type="search" id="subjectSearch" placeholder="विषय खोजें…" autocomplete="off" aria-label="विषय खोजें">
    </label>
</div>

<!--=======================================================
SUBJECTS
========================================================-->

<div class="row">


<?php


for (
    $i = 0;
    $i < count($subjects);
    $i++
) {


    /*
    =====================================================
    SUBJECT COUNT

    Multiple class supported.
    =====================================================
    */

    $countStmt = $conn->prepare("

        SELECT COUNT(*)

        FROM homework

        WHERE FIND_IN_SET(

            ?,

            REPLACE(
                TRIM(class),
                ' ',
                ''
            )

        ) > 0

        AND subject = ?

    ");


    $countStmt->execute([

        $class,

        $subjects[$i]

    ]);


    $total =
        (int)$countStmt->fetchColumn();

?>

<div
    class="col-xl-3
           col-lg-3
           col-md-6
           mb-4"
>

<a
    href="subject.php?subject=<?php

        echo urlencode(
            $subjects[$i]
        );

    ?>"
    style="
        text-decoration:none;
    "
>


<div class="card subject-card">

<div class="card-body text-center">


<!--===================================================
BADGE
====================================================-->

<div class="mb-3">

<?php

if ($total > 0) {

?>

<span class="new-badge">

<i class="fa-solid fa-bell"></i>

NEW

<span>

<?php

echo $total;

?>

</span>

</span>

<?php

} else {

?>

<span
    class="
        badge
        bg-secondary
        zero-badge
    "
>

0 Homework

</span>

<?php

}

?>

</div>


<!--===================================================
ICON
====================================================-->

<div class="mb-3">

<i
    class="
        fa-solid
        <?php
        echo $icons[$i];
        ?>
        fa-4x
        text-primary
    "
></i>

</div>


<!--===================================================
SUBJECT
====================================================-->

<h4 class="fw-bold text-dark">

<?php

echo htmlspecialchars(
    $subjects[$i]
);

?>

</h4>


<!--===================================================
COUNT
====================================================-->

<p class="text-muted">

<?php

echo $total;

?>

Homework

</p>


<!--===================================================
BUTTON
====================================================-->

<div class="btn btn-primary">

<i class="fa-solid fa-arrow-right"></i>

Open

</div>


</div>

</div>

</a>

</div>


<?php

}

?>

</div>

<div id="subjectFilterEmpty" class="filter-empty" role="status" aria-live="polite">
    <i class="fa-solid fa-magnifying-glass mb-2" style="font-size:24px;color:#7b83ef"></i>
    <div class="fw-bold">कोई विषय नहीं मिला</div>
    <small>दूसरा विषय नाम लिखकर खोजें।</small>
</div>

<!--=======================================================
INFORMATION
========================================================-->

<hr class="my-4">


<div class="alert alert-info rounded-4">

<i class="fa-solid fa-circle-info"></i>

&nbsp;

किसी विषय पर क्लिक करके अपना होमवर्क देखें।

</div>


<!--=======================================================
STUDY MESSAGE
========================================================-->

<div class="text-center mt-5">

<div
    class="
        card
        border-0
        shadow-sm
        rounded-4
    "
>

<div class="card-body">

<h5 class="text-primary">

<i
    class="
        fa-solid
        fa-book-open-reader
    "
></i>

पढ़ाई में नियमित रहें

</h5>


<p class="text-muted mb-0">

प्रतिदिन अपना होमवर्क पूरा करें
और समय पर जमा करें।

</p>

</div>

</div>

</div>


</div>


<!--=======================================================
BOOTSTRAP JS
========================================================-->

<script
src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>


<script>

/*
=========================================================
NEW BADGE ANIMATION
=========================================================
*/

setInterval(function(){

    document
    .querySelectorAll(
        ".new-badge"
    )
    .forEach(function(badge){

        badge.style.transform =
            "scale(1.08)";

        setTimeout(function(){

            badge.style.transform =
                "scale(1)";

        },300);

    });

},2000);


/*
=========================================================
CARD HOVER
=========================================================
*/

document
.querySelectorAll(
    ".subject-card"
)
.forEach(function(card){

    card.addEventListener(
        "mouseenter",
        function(){

            this.style.boxShadow =
                "0 15px 35px rgba(13,110,253,.22)";

        }
    );


    card.addEventListener(
        "mouseleave",
        function(){

            this.style.boxShadow =
                "0 5px 20px rgba(0,0,0,.08)";

        }
    );

});

</script>

<script>
/* Premium touch feedback and client-side subject search only. */
(function () {
    'use strict';
    var search = document.getElementById('subjectSearch');
    var emptyState = document.getElementById('subjectFilterEmpty');
    var cards = Array.prototype.slice.call(document.querySelectorAll('.subject-card'));

    if (search) {
        search.addEventListener('input', function () {
            var query = (search.value || '').trim().toLocaleLowerCase();
            var shown = 0;
            cards.forEach(function (card) {
                var wrapper = card.closest('.col-xl-3, .col-lg-3, .col-md-6') || card.parentElement.parentElement;
                var match = card.textContent.toLocaleLowerCase().indexOf(query) !== -1;
                wrapper.style.display = match ? '' : 'none';
                if (match) shown++;
            });
            if (emptyState) emptyState.classList.toggle('show', shown === 0);
        });
    }

    function addRipple(event) {
        var card = event.currentTarget;
        var rect = card.getBoundingClientRect();
        var x = event.clientX;
        var y = event.clientY;
        if (!Number.isFinite(x) || !Number.isFinite(y) || (x === 0 && y === 0)) {
            x = rect.left + rect.width / 2;
            y = rect.top + rect.height / 2;
        }
        var size = Math.max(rect.width, rect.height) * 1.15;
        var ripple = document.createElement('span');
        ripple.className = 'pjmc-ripple';
        ripple.setAttribute('aria-hidden', 'true');
        ripple.style.width = size + 'px';
        ripple.style.height = size + 'px';
        ripple.style.left = (x - rect.left - size / 2) + 'px';
        ripple.style.top = (y - rect.top - size / 2) + 'px';
        card.appendChild(ripple);
        window.setTimeout(function () {
            if (ripple.parentNode) ripple.parentNode.removeChild(ripple);
        }, 650);
    }

    cards.forEach(function (card) {
        card.style.position = 'relative';
        card.style.overflow = 'hidden';
        card.addEventListener('click', addRipple, { passive: true });
    });
})();
</script>


<!--=======================================================
BOTTOM NAV
========================================================-->

<?php

require_once __DIR__ . '/../bottom_nav.php';

?>


<script id="pjmc-card-water-wave-script">
(function(){
    'use strict';
    if (window.__PJMC_CARD_WAVE__) return;
    window.__PJMC_CARD_WAVE__ = true;

    var cards = Array.prototype.slice.call(document.querySelectorAll('.subject-card'));
    var pressed = [];

    function addLayer(card, cls){
        var layer = document.createElement('span');
        layer.className = 'pjmc-wave-layer ' + cls;
        layer.setAttribute('aria-hidden', 'true');
        card.insertBefore(layer, card.firstChild);
    }

    function press(card){
        card.classList.add('pjmc-wave-active');
        if (pressed.indexOf(card) === -1) pressed.push(card);
    }
    function release(card){
        card.classList.remove('pjmc-wave-active');
        var i = pressed.indexOf(card);
        if (i !== -1) pressed.splice(i, 1);
    }
    function releaseAll(){
        pressed.slice().forEach(release);
    }

    cards.forEach(function(card){
        addLayer(card, 'pjmc-wave-back');
        addLayer(card, 'pjmc-wave-front');

        card.addEventListener('pointerdown', function(e){
            if (e.isPrimary === false) return;
            if (e.pointerType === 'mouse' && e.button !== 0) return;
            press(card);
        }, {passive:true});

        card.addEventListener('pointerleave', function(e){
            if (e.pointerType === 'mouse') release(card);
        });
    });

    document.addEventListener('pointerup', releaseAll, true);
    document.addEventListener('pointercancel', releaseAll, true);
    window.addEventListener('blur', releaseAll);
})();
</script>

</body>

</html>