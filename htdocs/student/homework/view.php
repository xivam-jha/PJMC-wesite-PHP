<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

/*
=========================================================
PJMC STUDENT ERP
Homework - View
File: student/homework/view.php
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

$studentId = (int) $_SESSION['student_id'];

/*
=========================================================
HOMEWORK ID
=========================================================
*/

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id <= 0) {
    header("Location: index.php");
    exit;
}

/*
=========================================================
LOAD HOMEWORK
=========================================================
*/

$stmt = $conn->prepare("
    SELECT *
    FROM homework
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$id]);

$homework = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$homework) {
    http_response_code(404);
    die("Homework Not Found");
}

/*
=========================================================
CHECK STUDENT CLASS
=========================================================
*/

$stmt = $conn->prepare("
    SELECT class
    FROM students
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$studentId]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    http_response_code(403);
    die("Student Not Found");
}

/*
 * Support both a single class (e.g. 8) and multiple classes
 * stored as a comma-separated list (e.g. 8,9,10), consistent
 * with the homework list page's FIND_IN_SET class filtering.
 */
$studentClass = trim((string)($student['class'] ?? ''));
$homeworkClassValue = trim((string)($homework['class'] ?? ''));
$homeworkClassList = preg_split('/\s*,\s*/', $homeworkClassValue, -1, PREG_SPLIT_NO_EMPTY);
$homeworkClassList = array_map('trim', $homeworkClassList ?: []);

if ($studentClass === '' || !in_array($studentClass, $homeworkClassList, true)) {
    http_response_code(403);
    die("You are not authorized to view this homework.");
}

/*
=========================================================
SAVE HOMEWORK VIEW
=========================================================
*/

$ip = $_SERVER['REMOTE_ADDR'] ?? '';

$check = $conn->prepare("
    SELECT id
    FROM homework_views
    WHERE homework_id = ?
      AND student_id = ?
      AND action = 'view'
    LIMIT 1
");

$check->execute([$id, $studentId]);

if (!$check->fetch(PDO::FETCH_ASSOC)) {

    $save = $conn->prepare("
        INSERT INTO homework_views
        (
            homework_id,
            student_id,
            action,
            ip_address
        )
        VALUES (?, ?, ?, ?)
    ");

    $save->execute([
        $id,
        $studentId,
        'view',
        $ip
    ]);
}

/*
=========================================================
SAFE DISPLAY VALUES
=========================================================
*/

$title = htmlspecialchars(
    $homework['title'] ?? '',
    ENT_QUOTES,
    'UTF-8'
);

$subject = htmlspecialchars(
    $homework['subject'] ?? '',
    ENT_QUOTES,
    'UTF-8'
);

$class = htmlspecialchars(
    (string)($homework['class'] ?? ''),
    ENT_QUOTES,
    'UTF-8'
);

$description = trim($homework['description'] ?? '');

$pdfFile = basename($homework['pdf_file'] ?? '');

$hasPdf = $pdfFile !== '';

$pdfUrl = '../../uploads/homework/' . rawurlencode($pdfFile);

$downloadUrl = 'download.php?id=' . (int)$homework['id'];

$dueDate = '';

if (!empty($homework['due_date'])) {
    $timestamp = strtotime($homework['due_date']);

    if ($timestamp !== false) {
        $dueDate = date('d M Y', $timestamp);
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1"
>

<title>View Homework | PJMC Student ERP</title>

<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>

<style>

/* =========================================
   PAGE
========================================= */

body {
    background: #eef3fb;
    color: #172033;
    font-family: Arial, sans-serif;
}

.homework-card {
    border: none;
    border-radius: 20px;
    box-shadow: 0 8px 25px rgba(0, 0, 0, .08);
    transition: transform .3s, box-shadow .3s;
}

.homework-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 15px 35px rgba(13, 110, 253, .15);
}

.homework-description {
    overflow-wrap: anywhere;
    line-height: 1.8;
}

/* =========================================
   PREMIUM GLASS DOWNLOAD POPUP
========================================= */

.download-overlay {
    position: fixed;
    inset: 0;
    z-index: 99999;

    display: none;
    align-items: center;
    justify-content: center;

    padding: 16px;

    background: rgba(7, 13, 32, .76);

    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
}

.download-overlay.active {
    display: flex;
    -webkit-animation: overlayFade .25s ease both;
    animation: overlayFade .25s ease both;
}

.download-glass {
    position: relative;
    width: 100%;
    max-width: 450px;
    max-height: 92vh;
    overflow-y: auto;

    padding: 28px;

    color: #fff;

    border: 1px solid rgba(255, 255, 255, .24);
    border-radius: 26px;

    background:
        radial-gradient(
            circle at top right,
            rgba(102, 126, 234, .28),
            transparent 42%
        ),
        linear-gradient(
            145deg,
            rgba(255, 255, 255, .17),
            rgba(255, 255, 255, .055)
        );

    box-shadow:
        0 25px 80px rgba(0, 0, 0, .42),
        inset 0 1px 0 rgba(255, 255, 255, .12);

}

/* Start the card entrance animation only when the hidden overlay becomes visible. */
.download-overlay.active .download-glass {
    -webkit-animation: glassEnter .35s ease both;
    animation: glassEnter .35s ease both;
}

.download-icon {
    width: 72px;
    height: 72px;

    display: flex;
    align-items: center;
    justify-content: center;

    margin: 0 auto 18px;

    border-radius: 23px;

    color: #fff;
    font-size: 30px;

    background: linear-gradient(135deg, #4776e6, #8e54e9);

    box-shadow: 0 8px 30px rgba(93, 92, 230, .38);
}

.download-file-name {
    max-width: 100%;
    overflow-wrap: anywhere;
    color: rgba(255, 255, 255, .68);
    font-size: 13px;
}

.download-progress-track {
    width: 100%;
    height: 11px;

    margin: 22px 0 12px;

    overflow: hidden;
    border-radius: 20px;

    background: rgba(255, 255, 255, .15);
}

.download-progress-fill {
    width: 0;
    height: 100%;

    border-radius: inherit;

    background: linear-gradient(
        90deg,
        #49eacb,
        #63a4ff,
        #b58cff
    );

    box-shadow: 0 0 15px rgba(99, 164, 255, .45);

    transition: width .15s linear;
}

/* Native Android DownloadManager: animated indeterminate progress */
.download-overlay.native-download-mode.indeterminate .download-progress-fill {
    width: 42%;
    background: linear-gradient(
        90deg,
        rgba(73, 234, 203, .35),
        #49eacb,
        #63a4ff,
        #b58cff,
        rgba(181, 140, 255, .35)
    );
    background-size: 220% 100%;
    -webkit-animation: nativeProgressSlide 1.35s ease-in-out infinite,
                       nativeProgressGlow 1.5s ease-in-out infinite alternate;
    animation: nativeProgressSlide 1.35s ease-in-out infinite,
               nativeProgressGlow 1.5s ease-in-out infinite alternate;
}

.download-overlay.native-download-mode .download-icon i {
    -webkit-animation: nativeCloudFloat 1.5s ease-in-out infinite;
    animation: nativeCloudFloat 1.5s ease-in-out infinite;
}

.download-overlay.native-download-mode .download-icon {
    -webkit-animation: nativeIconGlow 1.6s ease-in-out infinite alternate;
    animation: nativeIconGlow 1.6s ease-in-out infinite alternate;
}

@-webkit-keyframes nativeProgressSlide {
    0%   { -webkit-transform: translateX(-115%); transform: translateX(-115%); background-position: 0% 50%; }
    50%  { -webkit-transform: translateX(75%); transform: translateX(75%); background-position: 100% 50%; }
    100% { -webkit-transform: translateX(240%); transform: translateX(240%); background-position: 0% 50%; }
}

@keyframes nativeProgressSlide {
    0%   { transform: translateX(-115%); background-position: 0% 50%; }
    50%  { transform: translateX(75%); background-position: 100% 50%; }
    100% { transform: translateX(240%); background-position: 0% 50%; }
}

@-webkit-keyframes nativeProgressGlow {
    from { opacity: .72; -webkit-filter: brightness(.95); filter: brightness(.95); }
    to   { opacity: 1; -webkit-filter: brightness(1.25); filter: brightness(1.25); }
}

@keyframes nativeProgressGlow {
    from { opacity: .72; filter: brightness(.95); }
    to   { opacity: 1; filter: brightness(1.25); }
}

@-webkit-keyframes nativeCloudFloat {
    0%, 100% { -webkit-transform: translateY(0) scale(1); transform: translateY(0) scale(1); }
    50%      { -webkit-transform: translateY(-4px) scale(1.06); transform: translateY(-4px) scale(1.06); }
}

@keyframes nativeCloudFloat {
    0%, 100% { transform: translateY(0) scale(1); }
    50%      { transform: translateY(-4px) scale(1.06); }
}

@-webkit-keyframes nativeIconGlow {
    from { box-shadow: 0 8px 24px rgba(93, 92, 230, .3); }
    to   { box-shadow: 0 8px 38px rgba(99, 164, 255, .72); }
}

@keyframes nativeIconGlow {
    from { box-shadow: 0 8px 24px rgba(93, 92, 230, .3); }
    to   { box-shadow: 0 8px 38px rgba(99, 164, 255, .72); }
}

.download-percent {
    font-size: 22px;
    font-weight: 800;
}

.download-status {
    color: #c9d7ff;
    font-size: 12px;
    text-align: right;
}

.download-stats {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    margin-top: 22px;
}

.download-stat {
    min-width: 0;
    padding: 14px;

    border: 1px solid rgba(255, 255, 255, .13);
    border-radius: 16px;

    background: rgba(255, 255, 255, .075);
}

.download-stat small {
    display: block;
    margin-bottom: 7px;

    color: rgba(255, 255, 255, .66);
    font-size: 11px;
}

.download-stat strong {
    display: block;
    overflow-wrap: anywhere;

    color: #fff;
    font-size: 14px;
    font-weight: 700;
}

.download-cancel {
    width: 100%;
    margin-top: 22px;
    padding: 12px;

    color: #fff;

    border: 1px solid rgba(255, 255, 255, .25);
    border-radius: 14px;

    background: rgba(255, 255, 255, .08);

    transition: background .2s;
}

.download-cancel:hover {
    background: rgba(255, 255, 255, .16);
}

.download-cancel:disabled {
    opacity: .5;
    cursor: not-allowed;
}

.download-note {
    margin-top: 12px;
    color: rgba(255, 255, 255, .58);
    font-size: 11px;
    text-align: center;
}

/* Repeated-click lock: button remains tappable so the explanatory popup can open. */
.download-button-processing {
    opacity: .88;
    border-color: rgba(99, 164, 255, .65) !important;
    box-shadow: 0 0 0 2px rgba(99, 164, 255, .12), 0 8px 22px rgba(46, 111, 230, .18) !important;
}
.download-button-processing .fa-spinner {
    animation: downloadLockSpin .9s linear infinite;
}
@keyframes downloadLockSpin { to { transform: rotate(360deg); } }
@-webkit-keyframes downloadLockSpin { to { -webkit-transform: rotate(360deg); transform: rotate(360deg); } }

.download-already-overlay { z-index: 100001; }
.download-already-overlay .download-icon {
    background: linear-gradient(135deg, #2388ff, #3d5afe);
    box-shadow: 0 8px 30px rgba(35, 136, 255, .42);
}
.download-already-copy {
    margin: 0;
    color: rgba(255,255,255,.88);
    font-size: 14px;
    line-height: 1.7;
    text-align: center;
}
.download-already-tip {
    margin-top: 12px;
    padding: 12px 14px;
    border: 1px solid rgba(99,164,255,.28);
    border-radius: 14px;
    color: #dce8ff;
    background: rgba(61,90,254,.12);
    font-size: 12px;
    line-height: 1.6;
    text-align: center;
}

@-webkit-keyframes overlayFade {
    from { opacity: 0; }
    to { opacity: 1; }
}

@keyframes overlayFade {
    from { opacity: 0; }
    to { opacity: 1; }
}

@-webkit-keyframes glassEnter {
    from { opacity: 0; -webkit-transform: translateY(16px) scale(.97); transform: translateY(16px) scale(.97); }
    to   { opacity: 1; -webkit-transform: translateY(0) scale(1); transform: translateY(0) scale(1); }
}

@keyframes glassEnter {
    from {
        opacity: 0;
        -webkit-transform: translateY(16px) scale(.97);
        transform: translateY(16px) scale(.97);
    }
    to {
        opacity: 1;
        -webkit-transform: translateY(0) scale(1);
        transform: translateY(0) scale(1);
    }
}

@media (max-width: 420px) {
    .download-glass {
        padding: 22px;
        border-radius: 22px;
    }

    .download-stat {
        padding: 12px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .download-overlay,
    .download-glass {
        animation: none;
    }

    .download-progress-fill {
        transition: none;
    }
}



/* =========================================================
   PJMC PREMIUM GLASS LAYER — VISUAL-ONLY ENHANCEMENTS
   Existing PHP, access checks, download lock, progress logic,
   and Bottom Navigation are intentionally preserved.
   ========================================================= */
:root {
    --pjmc-glass-border: rgba(255,255,255,.72);
    --pjmc-glass-surface: rgba(255,255,255,.68);
    --pjmc-glass-shadow: 0 22px 60px rgba(31,48,89,.12);
    --pjmc-blue: #376cf6;
    --pjmc-violet: #7958e8;
}

html { scroll-behavior: smooth; }
body {
    min-height: 100vh;
    background:
        radial-gradient(ellipse at 7% 4%, rgba(115,153,255,.22), transparent 34%),
        radial-gradient(ellipse at 94% 22%, rgba(174,134,255,.18), transparent 33%),
        radial-gradient(ellipse at 50% 100%, rgba(88,210,205,.12), transparent 36%),
        linear-gradient(145deg, #f5f8ff 0%, #edf2ff 48%, #f7f4ff 100%);
    background-attachment: fixed;
    color: #17233e;
    -webkit-tap-highlight-color: transparent;
}

body::before,
body::after {
    content: "";
    position: fixed;
    width: 230px;
    height: 230px;
    border-radius: 50%;
    pointer-events: none;
    filter: blur(2px);
    opacity: .45;
    z-index: 0;
}
body::before {
    top: 16%;
    left: -145px;
    background: radial-gradient(circle, rgba(101,143,255,.22), rgba(101,143,255,0));
}
body::after {
    right: -150px;
    bottom: 8%;
    background: radial-gradient(circle, rgba(161,112,250,.20), rgba(161,112,250,0));
}

.container.py-4 {
    position: relative;
    z-index: 1;
    width: min(100% - 8px, 920px);
    max-width: 920px;
    padding-top: 24px !important;
    padding-bottom: 38px !important;
    animation: pjmcPageEnter .48s cubic-bezier(.2,.7,.2,1) both;
}

.homework-card {
    position: relative;
    overflow: hidden;
    border: 1px solid var(--pjmc-glass-border) !important;
    border-radius: 28px !important;
    background: var(--pjmc-glass-surface) !important;
    -webkit-backdrop-filter: blur(22px) saturate(145%);
    backdrop-filter: blur(22px) saturate(145%);
    box-shadow: var(--pjmc-glass-shadow), inset 0 1px 0 rgba(255,255,255,.9) !important;
    transition: transform .22s ease, box-shadow .22s ease, border-color .22s ease;
}
.homework-card::before {
    content: "";
    position: absolute;
    top: 0;
    left: 10%;
    right: 10%;
    height: 1px;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,.98), transparent);
    pointer-events: none;
}
.homework-card:hover {
    transform: translateY(-2px);
    border-color: rgba(255,255,255,.95) !important;
    box-shadow: 0 28px 68px rgba(39,69,132,.15), inset 0 1px 0 #fff !important;
}
.homework-card .card-body { position: relative; z-index: 1; }
.homework-card h2 {
    color: #1a2850;
    font-size: clamp(1.45rem, 4vw, 2rem);
    letter-spacing: -.035em;
    line-height: 1.25;
    overflow-wrap: anywhere;
}
.homework-card hr {
    opacity: .5;
    border-color: rgba(91,113,163,.25);
    margin: 1.15rem 0;
}

/* Frosted subject/class/deadline badges */
.homework-card .badge {
    border: 1px solid rgba(255,255,255,.62);
    border-radius: 12px;
    padding: 8px 12px;
    font-size: 11px;
    letter-spacing: .01em;
    box-shadow: 0 5px 12px rgba(34,51,92,.045);
}
.homework-card .badge.bg-primary {
    background: rgba(74,115,242,.12) !important;
    color: #3158c8 !important;
}
.homework-card .badge.bg-success {
    background: rgba(35,165,116,.12) !important;
    color: #157a58 !important;
}
.homework-card .badge.bg-warning {
    background: rgba(255,196,64,.22) !important;
    color: #805409 !important;
}

/* Homework content becomes a light frosted panel */
.homework-description {
    margin-top: 6px;
    padding: clamp(16px, 3.2vw, 23px) !important;
    border: 1px solid rgba(255,255,255,.88) !important;
    border-radius: 20px !important;
    background: rgba(255,255,255,.56) !important;
    box-shadow: inset 0 1px 0 rgba(255,255,255,.8), 0 8px 25px rgba(49,70,120,.045);
    color: #35425e;
    line-height: 1.85;
}
.homework-description h5 {
    display: flex;
    align-items: center;
    gap: 9px;
    color: #263761;
    font-weight: 800;
}
.homework-description h5 i {
    width: 34px;
    height: 34px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    color: #fff !important;
    background: linear-gradient(135deg, var(--pjmc-blue), var(--pjmc-violet));
    box-shadow: 0 7px 17px rgba(77,105,222,.24);
}
.homework-card .alert.alert-danger {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 13px 16px;
    border: 1px solid rgba(255,255,255,.8) !important;
    border-radius: 16px;
    color: #b33249;
    background: linear-gradient(135deg, rgba(255,235,240,.86), rgba(255,247,249,.7)) !important;
    box-shadow: 0 8px 20px rgba(178,50,73,.06);
    font-weight: 750;
}
.homework-card .alert.alert-danger i { font-size: 19px; }

/* Premium glass buttons with tactile response */
.container.py-4 > a.btn,
.homework-card .btn {
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 46px;
    padding: 11px 18px;
    border: 1px solid rgba(255,255,255,.68) !important;
    border-radius: 15px !important;
    font-size: 13px;
    font-weight: 800;
    letter-spacing: .005em;
    text-decoration: none;
    overflow: hidden;
    isolation: isolate;
    transition: transform .16s ease, box-shadow .2s ease, filter .2s ease;
    -webkit-tap-highlight-color: transparent;
}
.container.py-4 > a.btn-secondary,
.homework-card .btn-secondary {
    color: #455575 !important;
    background: rgba(255,255,255,.64) !important;
    box-shadow: 6px 6px 14px rgba(65,82,124,.10), -5px -5px 13px rgba(255,255,255,.8);
}
.homework-card .btn-primary {
    color: #fff !important;
    background: linear-gradient(135deg, #3979f6, #6955e8) !important;
    box-shadow: 0 10px 22px rgba(68,101,224,.25), inset 0 1px 0 rgba(255,255,255,.28);
}
.homework-card .btn-success {
    color: #fff !important;
    background: linear-gradient(135deg, #12a879, #087c69) !important;
    box-shadow: 0 10px 22px rgba(14,150,111,.22), inset 0 1px 0 rgba(255,255,255,.28);
}
.container.py-4 > a.btn:active,
.homework-card .btn:active,
.download-cancel:active {
    transform: scale(.965);
    filter: brightness(.97);
}
.container.py-4 > a.btn:hover,
.homework-card .btn:hover {
    filter: brightness(1.035);
}
.homework-card .btn-primary:hover { box-shadow: 0 13px 27px rgba(68,101,224,.31); }
.homework-card .btn-success:hover { box-shadow: 0 13px 27px rgba(14,150,111,.29); }

/* Make both glass dialogs blend with the page without changing their logic */
.download-glass {
    border-color: rgba(255,255,255,.3);
    background:
        radial-gradient(circle at 15% 0%, rgba(95,143,255,.19), transparent 38%),
        radial-gradient(circle at 100% 95%, rgba(174,123,255,.15), transparent 42%),
        linear-gradient(145deg, rgba(30,43,76,.94), rgba(12,20,40,.96));
    -webkit-backdrop-filter: blur(28px) saturate(150%);
    backdrop-filter: blur(28px) saturate(150%);
}
.download-cancel {
    position: relative;
    overflow: hidden;
    isolation: isolate;
    font-weight: 800;
    -webkit-tap-highlight-color: transparent;
}
.download-already-overlay .download-glass {
    border-color: rgba(105,162,255,.55);
}

/* Ripple created on pointer/touch down */
.glass-touch-target { position: relative; overflow: hidden; isolation: isolate; }
.touch-ripple {
    position: absolute;
    z-index: 0;
    display: block;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    pointer-events: none;
    background: rgba(255,255,255,.52);
    transform: scale(0);
    animation: pjmcTouchRipple .58s ease-out forwards;
}
@keyframes pjmcTouchRipple {
    to { transform: scale(16); opacity: 0; }
}
@-webkit-keyframes pjmcTouchRipple {
    to { -webkit-transform: scale(16); transform: scale(16); opacity: 0; }
}
@keyframes pjmcPageEnter {
    from { opacity: 0; transform: translateY(8px); }
    to { opacity: 1; transform: translateY(0); }
}
@-webkit-keyframes pjmcPageEnter {
    from { opacity: 0; -webkit-transform: translateY(8px); transform: translateY(8px); }
    to { opacity: 1; -webkit-transform: translateY(0); transform: translateY(0); }
}

@media (max-width: 576px) {
    .container.py-4 { width: 100%; padding: 16px 12px 30px !important; }
    .homework-card { border-radius: 23px !important; }
    .homework-card .card-body { padding: 20px !important; }
    .homework-card h2 { font-size: 1.45rem; }
    .homework-card .btn { min-height: 45px; padding: 10px 13px; }
    .homework-description { border-radius: 17px !important; }
    .download-glass { padding: 22px; }
}
@media (prefers-reduced-motion: reduce) {
    .container.py-4, .homework-card, .container.py-4 > a.btn,
    .homework-card .btn, .touch-ripple {
        animation: none !important;
        transition: none !important;
    }
}

</style>

<style id="pjmc-dashboard-water-wave-style">
/* Paani ~90% tak bharta hai. Upar ~10% khali rehta hai jisme tez lehar
   chalti rehti hai aur lehar ki chotti (crest) 100% ko chhuti hai. */
.pjmc-wave-target{
    position:relative;
    isolation:isolate;
    overflow:hidden;
    touch-action:manipulation;
    -webkit-tap-highlight-color:transparent;
}
.pjmc-wave-target::before,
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
.pjmc-wave-target::before{
    z-index:-2;
    opacity:.6;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 14' preserveAspectRatio='none'%3E%3Cpath d='M0 7 C12.5 14 37.5 14 50 7 S87.5 0 100 7 V14 H0 Z' fill='%2366e6ff'/%3E%3C/svg%3E"),linear-gradient(180deg,#66e6ff 0%,#2fa8ff 100%);
}
/* aage wali lehar (gehri) */
.pjmc-wave-target::after{
    z-index:-1;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 14' preserveAspectRatio='none'%3E%3Cpath d='M0 7 C12.5 0 37.5 0 50 7 S87.5 14 100 7 V14 H0 Z' fill='%2300d7ff'/%3E%3C/svg%3E"),linear-gradient(180deg,#00d7ff 0%,#168cff 45%,#006cff 100%);
}
.pjmc-wave-target.pjmc-wave-active::before{
    top:1%;
    animation:pjmcWaveBack .75s linear infinite;
}
.pjmc-wave-target.pjmc-wave-active::after{
    top:-1%;
    animation:pjmcWaveFront .95s linear infinite;
}
.pjmc-wave-target.pjmc-wave-active.pjmc-wave-active.pjmc-wave-active.pjmc-wave-active,
.pjmc-wave-target.pjmc-wave-active.pjmc-wave-active.pjmc-wave-active.pjmc-wave-active i{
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
    .pjmc-wave-target::before,
    .pjmc-wave-target::after{
        transition:none;
        animation:none!important;
    }
}
</style>

</head>

<body>

<div class="container py-4">

    <!-- BACK BUTTON -->

    <a
        href="javascript:history.back()"
        class="btn btn-secondary mb-4"
    >
        <i class="fa-solid fa-arrow-left"></i>
        Back
    </a>

    <!-- HOMEWORK CARD -->

    <div class="card homework-card">

        <div class="card-body p-4">

            <h2 class="fw-bold mb-3">
                <?= $title ?>
            </h2>

            <hr>

            <!-- HOMEWORK INFO -->

            <div class="mb-3 d-flex gap-2 flex-wrap">

                <span class="badge bg-primary">
                    <?= $subject ?>
                </span>

                <span class="badge bg-success">
                    Class <?= $class ?>
                </span>

                <?php if ($dueDate !== ''): ?>

                    <span class="badge bg-warning text-dark">
                        Last Date: <?= htmlspecialchars($dueDate, ENT_QUOTES, 'UTF-8') ?>
                    </span>

                <?php endif; ?>

            </div>

            <!-- DESCRIPTION -->

            <div class="alert alert-light border homework-description">

                <h5>
                    <i class="fa-solid fa-file-lines text-primary"></i>
                    Homework
                </h5>

                <hr>

                <?php if ($description !== ''): ?>

                    <?= nl2br(htmlspecialchars($description, ENT_QUOTES, 'UTF-8')) ?>

                <?php else: ?>

                    <span class="text-muted">
                        No Description Available.
                    </span>

                <?php endif; ?>

            </div>

            <!-- PDF SECTION -->

            <?php if ($hasPdf): ?>

                <div class="alert alert-danger">

                    <i class="fa-solid fa-file-pdf"></i>
                    Homework PDF Available

                </div>

                <div class="d-flex gap-2 flex-wrap">

                    <!-- VIEW PDF -->

                

                    <!-- DOWNLOAD PDF -->

                    <button
                        type="button"
                        id="downloadPdfBtn"
                        class="btn btn-success"
                        data-download-url="<?= htmlspecialchars($downloadUrl, ENT_QUOTES, 'UTF-8') ?>"
                        data-file-name="<?= htmlspecialchars($pdfFile, ENT_QUOTES, 'UTF-8') ?>"
                        data-lock-key="student-<?= (int)$studentId ?>-homework-<?= (int)$homework['id'] ?>"
                        aria-busy="false"
                    >
                        <i class="fa-solid fa-download"></i>
                        Download PDF
                    </button>

                </div>

            <?php else: ?>

                <div class="alert alert-warning">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    No PDF is available for this homework.
                </div>

            <?php endif; ?>

      

        </div>

    </div>

</div>

<!-- =========================================
     PREMIUM GLASS DOWNLOAD POPUP
========================================= -->

<div
    class="download-overlay"
    id="downloadOverlay"
    role="dialog"
    aria-modal="true"
    aria-labelledby="downloadTitle"
    aria-hidden="true"
>

    <div class="download-glass">

        <div class="download-icon" id="downloadIcon">
            <i class="fa-solid fa-cloud-arrow-down"></i>
        </div>

        <h4
            class="text-center fw-bold mb-2"
            id="downloadTitle"
        >
            Downloading PDF
        </h4>

        <p
            class="text-center download-file-name mb-3"
            id="downloadFileName"
        >
            Preparing your file...
        </p>

        <!-- PROGRESS BAR -->

        <div
            class="download-progress-track"
            role="progressbar"
            aria-label="PDF download progress"
            aria-valuemin="0"
            aria-valuemax="100"
            aria-valuenow="0"
            id="downloadProgressTrack"
        >

            <div
                class="download-progress-fill"
                id="downloadProgressFill"
            ></div>

        </div>

        <div class="d-flex justify-content-between align-items-center gap-2">

            <strong
                class="download-percent"
                id="downloadPercent"
            >
                0%
            </strong>

            <span
                class="download-status"
                id="downloadStatus"
                aria-live="polite"
            >
                Connecting...
            </span>

        </div>

        <!-- DOWNLOAD STATISTICS -->

        <div class="download-stats">

            <div class="download-stat">

                <small>
                    <i class="fa-solid fa-file-arrow-down"></i>
                    Downloaded
                </small>

                <strong id="downloadSize">
                    0 B / --
                </strong>

            </div>

            <div class="download-stat">

                <small>
                    <i class="fa-solid fa-gauge-high"></i>
                    Internet Speed
                </small>

                <strong id="downloadSpeed">
                    0 KB/s
                </strong>

            </div>

            <div class="download-stat">

                <small>
                    <i class="fa-regular fa-clock"></i>
                    Time Remaining
                </small>

                <strong id="downloadEta">
                    Calculating...
                </strong>

            </div>

            <div class="download-stat">

                <small>
                    <i class="fa-solid fa-file-pdf"></i>
                    File Type
                </small>

                <strong>
                    PDF Document
                </strong>

            </div>

        </div>

        <button
            type="button"
            class="download-cancel"
            id="downloadCancel"
        >
            <i class="fa-solid fa-xmark"></i>
            Cancel Download
        </button>

        <p class="download-note">
            Please keep this page open until your download is ready.
        </p>

    </div>

</div>

<!-- =========================================
     DUPLICATE DOWNLOAD LOCK NOTICE
========================================= -->
<div
    class="download-overlay download-already-overlay"
    id="downloadAlreadyOverlay"
    role="alertdialog"
    aria-modal="true"
    aria-labelledby="downloadAlreadyTitle"
    aria-hidden="true"
>
    <div class="download-glass">
        <div class="download-icon">
            <i class="fa-solid fa-circle-info"></i>
        </div>

        <h4 class="text-center fw-bold mb-3" id="downloadAlreadyTitle">
            PDF Already In Progress
        </h4>

        <p class="download-already-copy">
            यह PDF पहले से प्रोसेस में है। डाउनलोड दुबारा शुरू करने के लिए 5 मिनट प्रतीक्षा करें।
        </p>

        <div class="download-already-tip">
            <i class="fa-solid fa-circle-down"></i>
            🧿ऊपर नीले गोले को क्लिक करके Downloaded PDFs आइकन को खोलें और <strong>Download PDF</strong> की स्थिति देखकर चेक करें।
        </div>

        <button type="button" class="download-cancel" id="downloadAlreadyClose">
            <i class="fa-solid fa-check"></i> ठीक है😊
        </button>
    </div>
</div>

<!-- BOOTSTRAP JS -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- =========================================
     DOWNLOAD MANAGER
========================================= -->

<script>

(() => {

    'use strict';

    const button = document.getElementById('downloadPdfBtn');
    const overlay = document.getElementById('downloadOverlay');

    if (!button || !overlay) {
        return;
    }

    const $ = id => document.getElementById(id);

    let controller = null;
    let running = false;
    let completed = false;
    let objectUrl = null;
    let nativePollTimer = null;
    let nativeLastBytes = null;
    let nativeLastSampleAt = 0;
    let nativeSpeed = 0;

    // A per-student/per-homework lock prevents repeated taps from queuing duplicate downloads.
    const downloadLockStorageKey = 'pjmc:homework-download-lock:' +
        (button.dataset.lockKey || button.dataset.downloadUrl || 'homework');
    const DOWNLOAD_LOCK_TTL_MS = 5 * 60 * 1000; // fallback expiry if the app closes before status can be read
    const originalDownloadButtonHtml = button.innerHTML;
    const alreadyOverlay = document.getElementById('downloadAlreadyOverlay');
    const alreadyCloseButton = document.getElementById('downloadAlreadyClose');
    let inMemoryLockExpiresAt = 0;
    let lastLockRefreshAt = 0;

    function readDownloadLock() {
        let stored = null;
        try {
            const raw = window.localStorage.getItem(downloadLockStorageKey);
            if (raw) stored = JSON.parse(raw);
        } catch (e) {
            // In-memory fallback keeps the lock effective if storage is unavailable.
        }

        if (stored && Number(stored.expiresAt) > Date.now()) {
            inMemoryLockExpiresAt = Number(stored.expiresAt);
            return stored;
        }

        if (stored) {
            try { window.localStorage.removeItem(downloadLockStorageKey); } catch (e) {}
        }

        if (inMemoryLockExpiresAt > Date.now()) {
            return { expiresAt: inMemoryLockExpiresAt, status: 'in-progress' };
        }

        inMemoryLockExpiresAt = 0;
        return null;
    }

    function writeDownloadLock(status) {
        const lock = {
            status: String(status || 'in-progress'),
            startedAt: Date.now(),
            expiresAt: Date.now() + DOWNLOAD_LOCK_TTL_MS
        };
        inMemoryLockExpiresAt = lock.expiresAt;
        lastLockRefreshAt = Date.now();
        try { window.localStorage.setItem(downloadLockStorageKey, JSON.stringify(lock)); } catch (e) {}
    }

    function refreshDownloadLock(status) {
        // Refresh at most every 15 seconds while Android confirms active download status.
        if (Date.now() - lastLockRefreshAt >= 15000) {
            writeDownloadLock(status || 'in-progress');
        }
    }

    function restoreDownloadButton() {
        button.classList.remove('download-button-processing');
        button.setAttribute('aria-busy', 'false');
        button.innerHTML = originalDownloadButtonHtml;
    }

    function markDownloadButtonProcessing() {
        button.classList.add('download-button-processing');
        button.setAttribute('aria-busy', 'true');
        button.innerHTML = '<i class="fa-solid fa-spinner"></i> PDF Processing…';
        // Intentionally do not disable the button: a second tap must explain the active lock.
    }

    function releaseDownloadLock() {
        inMemoryLockExpiresAt = 0;
        lastLockRefreshAt = 0;
        try { window.localStorage.removeItem(downloadLockStorageKey); } catch (e) {}
        restoreDownloadButton();
    }

    function closeAlreadyProcessingPopup() {
        if (!alreadyOverlay) return;
        alreadyOverlay.classList.remove('active');
        alreadyOverlay.setAttribute('aria-hidden', 'true');
    }

    function showAlreadyProcessingPopup() {
        if (!alreadyOverlay) {
            window.alert('यह PDF पहले से प्रोसेस में है। ऊपर नीले Download आइकन को खोलकर Download PDF की स्थिति देखें।');
            return;
        }
        alreadyOverlay.classList.add('active');
        alreadyOverlay.setAttribute('aria-hidden', 'false');
        if (alreadyCloseButton) alreadyCloseButton.focus();
    }

    if (alreadyCloseButton) {
        alreadyCloseButton.addEventListener('click', closeAlreadyProcessingPopup);
    }
    if (alreadyOverlay) {
        alreadyOverlay.addEventListener('click', function(event) {
            if (event.target === alreadyOverlay) closeAlreadyProcessingPopup();
        });
    }

    /*
    =========================================
    FORMAT FILE SIZE
    =========================================
    */

    function formatBytes(bytes) {

        if (!Number.isFinite(bytes) || bytes < 0) {
            return '--';
        }

        if (bytes < 1024) {
            return bytes + ' B';
        }

        const units = ['KB', 'MB', 'GB', 'TB'];

        let value = bytes / 1024;
        let index = 0;

        while (value >= 1024 && index < units.length - 1) {
            value /= 1024;
            index++;
        }

        return value.toFixed(2) + ' ' + units[index];
    }

    /*
    =========================================
    FORMAT TIME
    =========================================
    */

    function formatTime(seconds) {

        if (!Number.isFinite(seconds) || seconds < 0) {
            return 'Calculating...';
        }

        seconds = Math.ceil(seconds);

        if (seconds < 60) {
            return seconds + ' sec';
        }

        const minutes = Math.floor(seconds / 60);
        const remaining = seconds % 60;

        if (minutes < 60) {
            return minutes + 'm ' + remaining + 's';
        }

        const hours = Math.floor(minutes / 60);

        return hours + 'h ' +
            (minutes % 60) + 'm';
    }


    /*
    =========================================
    NATIVE ANDROID DOWNLOAD DETAILS
    =========================================
    The Android bridge reads real DownloadManager byte counts/status.
    Browser downloads continue using the Fetch stream progress below.
    */

    function stopNativeProgressPolling() {
        if (nativePollTimer !== null) {
            window.clearInterval(nativePollTimer);
            nativePollTimer = null;
        }
    }

    function startNativeProgressPolling() {
        stopNativeProgressPolling();
        nativeLastBytes = null;
        nativeLastSampleAt = Date.now();
        nativeSpeed = 0;

        const poll = () => {
            if (!window.AndroidBridge ||
                typeof window.AndroidBridge.getHomeworkDownloadProgress !== 'function') {
                $('downloadStatus').textContent = 'App update required for live details';
                $('downloadSize').textContent = 'Waiting for app…';
                $('downloadSpeed').textContent = 'Not available';
                $('downloadEta').textContent = 'Not available';
                return;
            }

            let p;
            try {
                p = JSON.parse(window.AndroidBridge.getHomeworkDownloadProgress());
            } catch (e) {
                $('downloadStatus').textContent = 'Reading download status…';
                return;
            }

            if (!p || !p.available) {
                $('downloadStatus').textContent = 'Connecting to Android…';
                $('downloadSize').textContent = '0 B / --';
                $('downloadSpeed').textContent = nativeSpeed > 0 ? formatBytes(nativeSpeed) + '/s' : 'Calculating…';
                $('downloadEta').textContent = 'Waiting for download';
                $('downloadPercent').textContent = '…';
                overlay.classList.add('indeterminate');
                return;
            }

            const downloaded = Math.max(0, Number(p.downloaded) || 0);
            const total = Math.max(0, Number(p.total) || 0);
            const now = Date.now();
            const elapsed = Math.max(0.001, (now - nativeLastSampleAt) / 1000);

            if (nativeLastBytes !== null && downloaded >= nativeLastBytes) {
                const instantSpeed = (downloaded - nativeLastBytes) / elapsed;
                nativeSpeed = nativeSpeed === 0
                    ? instantSpeed
                    : (nativeSpeed * 0.55) + (instantSpeed * 0.45);
            }

            nativeLastBytes = downloaded;
            nativeLastSampleAt = now;

            $('downloadSize').textContent = formatBytes(downloaded) + ' / ' +
                (total > 0 ? formatBytes(total) : 'Size unknown');

            $('downloadSpeed').textContent = nativeSpeed > 0
                ? formatBytes(nativeSpeed) + '/s'
                : (p.status === 'running' ? 'Measuring…' : 'Waiting…');

            if (total > 0) {
                const percent = p.status === 'successful'
                    ? 100
                    : Math.max(0, Math.min(99, Math.floor((downloaded / total) * 100)));
                overlay.classList.remove('indeterminate');
                setProgress(percent);
                $('downloadPercent').textContent = percent + '%';
                $('downloadEta').textContent = p.status === 'successful'
                    ? 'Completed'
                    : (nativeSpeed > 0 && total > downloaded
                        ? formatTime((total - downloaded) / nativeSpeed)
                        : (total <= downloaded ? 'Finishing…' : 'Calculating…'));
            } else {
                overlay.classList.add('indeterminate');
                $('downloadPercent').textContent = '…';
                $('downloadEta').textContent = 'Calculating…';
            }

            if (p.status === 'pending' || p.status === 'running' || p.status === 'paused') {
                refreshDownloadLock('native-' + p.status);
            }

            switch (p.status) {
                case 'pending':
                    $('downloadStatus').textContent = 'Queued…';
                    $('downloadTitle').textContent = 'Preparing Download';
                    break;
                case 'running':
                    $('downloadStatus').textContent = 'Downloading securely…';
                    $('downloadTitle').textContent = 'Downloading PDF';
                    break;
                case 'paused':
                    $('downloadStatus').textContent = 'Download paused';
                    $('downloadTitle').textContent = 'Download Paused';
                    break;
                case 'successful':
                    stopNativeProgressPolling();
                    releaseDownloadLock();
                    overlay.classList.remove('indeterminate');
                    setProgress(100);
                    $('downloadPercent').textContent = '100%';
                    $('downloadEta').textContent = 'Completed';
                    $('downloadSpeed').textContent = '—';
                    $('downloadStatus').textContent = '100% Complete';
                    $('downloadTitle').textContent = 'Download Complete!';
                    $('downloadIcon').innerHTML = '<i class="fa-solid fa-circle-check"></i>';
                    $('downloadCancel').innerHTML = '<i class="fa-solid fa-check"></i> Close';
                    break;
                case 'failed':
                    stopNativeProgressPolling();
                    releaseDownloadLock();
                    overlay.classList.remove('indeterminate');
                    $('downloadTitle').textContent = 'Download Failed';
                    $('downloadStatus').textContent = 'Please retry';
                    $('downloadIcon').innerHTML = '<i class="fa-solid fa-triangle-exclamation"></i>';
                    $('downloadEta').textContent = '—';
                    $('downloadSpeed').textContent = '—';
                    $('downloadFileName').textContent = (p.reason && Number(p.reason) !== 0)
                        ? ("Download failed (Android error " + p.reason + ") — " + $('downloadFileName').textContent)
                        : $('downloadFileName').textContent;
                    $('downloadCancel').innerHTML = 'Close';
                    button.disabled = false;
                    break;
                default:
                    $('downloadStatus').textContent = 'Checking download…';
            }
        };

        poll();
        nativePollTimer = window.setInterval(poll, 700);
    }

    /*
    =========================================
    PROGRESS
    =========================================
    */

    function setProgress(percent) {

        percent = Math.max(0, Math.min(100, percent));

        $('downloadProgressFill').style.width = percent + '%';

        $('downloadPercent').textContent = percent + '%';

        $('downloadProgressTrack').setAttribute(
            'aria-valuenow',
            String(percent)
        );
    }

    /*
    =========================================
    OPEN / CLOSE POPUP
    =========================================
    */

    function openPopup() {

        overlay.classList.add('active');

        overlay.setAttribute('aria-hidden', 'false');
    }

    function closePopup() {

        overlay.classList.remove('active');
        overlay.classList.remove('native-download-mode');
        overlay.classList.remove('indeterminate');
        stopNativeProgressPolling();

        overlay.setAttribute('aria-hidden', 'true');
    }

    /*
    =========================================
    RESET UI
    =========================================
    */

    function resetPopup() {

        stopNativeProgressPolling();
        overlay.classList.remove('native-download-mode');
        overlay.classList.remove('indeterminate');
        nativeLastBytes = null;
        nativeLastSampleAt = 0;
        nativeSpeed = 0;
        completed = false;

        setProgress(0);

        $('downloadSize').textContent = '0 B / --';

        $('downloadSpeed').textContent = '0 KB/s';

        $('downloadEta').textContent = 'Calculating...';

        $('downloadStatus').textContent = 'Connecting...';

        $('downloadTitle').textContent = 'Downloading PDF';

        $('downloadIcon').innerHTML =
            '<i class="fa-solid fa-cloud-arrow-down"></i>';

        $('downloadCancel').innerHTML =
            '<i class="fa-solid fa-xmark"></i> Cancel Download';

        $('downloadCancel').disabled = false;
    }

    /*
    =========================================
    STATUS ERROR
    =========================================
    */

    function showError(message) {

        $('downloadTitle').textContent = 'Download Failed';

        $('downloadStatus').textContent = 'Please retry';

        $('downloadIcon').innerHTML =
            '<i class="fa-solid fa-triangle-exclamation"></i>';

        $('downloadEta').textContent = '--';

        $('downloadFileName').textContent = message;

        $('downloadCancel').innerHTML = 'Close';

        console.error('PJMC PDF Download:', message);
    }

    /*
    =========================================
    CANCEL / CLOSE
    =========================================
    */

    $('downloadCancel').addEventListener('click', () => {

        if (controller && running) {

            controller.abort();

            return;
        }

        closePopup();
    });

    /*
    =========================================
    DOWNLOAD BUTTON
    =========================================
    */

    // Restore lock UI after page reload and continue checking native progress when available.
    const startupLock = readDownloadLock();
    if (startupLock) {
        markDownloadButtonProcessing();
        if (window.AndroidBridge && typeof window.AndroidBridge.getHomeworkDownloadProgress === 'function') {
            startNativeProgressPolling();
        }
    }

    button.addEventListener('click', async () => {

        const activeLock = readDownloadLock();
        if (activeLock) {
            markDownloadButtonProcessing();
            showAlreadyProcessingPopup();
            // If progress was hidden earlier, resume checking before allowing another request.
            if (window.AndroidBridge && nativePollTimer === null &&
                typeof window.AndroidBridge.getHomeworkDownloadProgress === 'function') {
                startNativeProgressPolling();
            }
            return;
        }

        writeDownloadLock('starting');
        markDownloadButtonProcessing();

        // PJMC Android WebView: show the premium glass popup first, then
        // pass the URL to WebView's DownloadListener / Android DownloadManager.
        // The app's existing completion handler remains responsible for opening the PDF.
        if (window.AndroidBridge) {
            const nativeDownloadUrl = button.dataset.downloadUrl;
            const nativeFileName = button.dataset.fileName || 'homework.pdf';

            if (!nativeDownloadUrl) {
                return;
            }

            resetPopup();
            openPopup();
            overlay.classList.add('native-download-mode', 'indeterminate');

            $('downloadFileName').textContent = nativeFileName;
            $('downloadTitle').textContent = 'Preparing Secure Download';
            $('downloadPercent').textContent = '…';
            $('downloadSize').textContent = '0 B / --';
            $('downloadSpeed').textContent = 'Calculating…';
            $('downloadEta').textContent = 'Waiting for download';
            $('downloadStatus').textContent = 'Starting download…';
            $('downloadProgressFill').style.width = '42%';
            $('downloadCancel').innerHTML = '<i class="fa-solid fa-eye-slash"></i> Hide Progress';
            $('downloadCancel').disabled = false;
            // The button remains tappable; any repeat tap is caught by the lock popup.

            // Clear any previous download ID so the popup only shows this new file.
            try {
                if (typeof window.AndroidBridge.resetHomeworkDownloadProgress === 'function') {
                    window.AndroidBridge.resetHomeworkDownloadProgress();
                }
            } catch (e) {
                // Older app builds may not include this optional bridge method.
            }

            // Start live polling; the Android bridge supplies real DownloadManager values.
            startNativeProgressPolling();

            // Let WebView paint the popup before its download listener is invoked.
            window.requestAnimationFrame(() => {
                window.requestAnimationFrame(() => {
                    window.setTimeout(() => {
                        $('downloadTitle').textContent = 'Downloading PDF';
                        $('downloadStatus').textContent = 'Waiting for Android…';
                        window.location.href = nativeDownloadUrl;
                    }, 850);
                });
            });

            return;
        }

        if (running) {
            return;
        }

        running = true;

        controller = new AbortController();

        resetPopup();

        openPopup();

        const fileName =
            button.dataset.fileName || 'homework.pdf';

        const downloadUrl =
            button.dataset.downloadUrl;

        $('downloadFileName').textContent = fileName;

        let received = 0;
        let total = 0;

        try {

            /*
            =========================================
            REQUEST PDF
            =========================================
            */

            const response = await fetch(downloadUrl, {

                method: 'GET',

                credentials: 'same-origin',

                cache: 'no-store',

                signal: controller.signal

            });

            if (!response.ok) {

                if (response.status === 403) {
                    throw new Error(
                        'Access denied. Please check your student account.'
                    );
                }

                if (response.status === 404) {
                    throw new Error(
                        'PDF file was not found on the server.'
                    );
                }

                if (response.status === 401) {
                    throw new Error(
                        'Your session may have expired. Please log in again.'
                    );
                }

                throw new Error(
                    'Server error: HTTP ' + response.status
                );
            }

            /*
            =========================================
            CHECK RESPONSE TYPE
            =========================================
            */

            const contentType =
                response.headers.get('Content-Type') || '';

            if (
                !contentType.toLowerCase().includes('application/pdf')
            ) {

                throw new Error(
                    'The server did not return a PDF. Please log in again if your session expired.'
                );
            }

            if (!response.body) {

                throw new Error(
                    'Streaming is not supported by this browser.'
                );
            }

            /*
            =========================================
            CONTENT LENGTH
            =========================================
            */

            total = Number(
                response.headers.get('Content-Length')
            ) || 0;

            const reader = response.body.getReader();

            const chunks = [];

            let lastBytes = 0;
            let lastTime = performance.now();
            let speed = 0;

            $('downloadStatus').textContent = 'Downloading...';

            /*
            =========================================
            READ DOWNLOAD STREAM
            =========================================
            */

            while (true) {

                const result = await reader.read();

                if (result.done) {
                    break;
                }

                chunks.push(result.value);

                received += result.value.byteLength;

                const now = performance.now();

                const elapsed = (now - lastTime) / 1000;

                /*
                =========================================
                SPEED CALCULATION
                =========================================
                */

                if (elapsed >= 0.25) {

                    const instantSpeed =
                        (received - lastBytes) / elapsed;

                    speed = speed === 0
                        ? instantSpeed
                        : speed * 0.65 +
                          instantSpeed * 0.35;

                    lastBytes = received;

                    lastTime = now;
                }

                /*
                =========================================
                PROGRESS PERCENTAGE
                =========================================
                */

                if (total > 0) {

                    const percent = Math.min(
                        99,
                        Math.floor((received / total) * 100)
                    );

                    setProgress(percent);

                } else {

                    $('downloadPercent').textContent = '...';

                    $('downloadProgressFill').style.width =
                        '100%';

                    $('downloadProgressTrack').setAttribute(
                        'aria-valuenow',
                        '0'
                    );
                }

                /*
                =========================================
                DOWNLOAD SIZE
                =========================================
                */

                $('downloadSize').textContent =
                    formatBytes(received) + ' / ' +
                    (total > 0
                        ? formatBytes(total)
                        : 'Unknown');

                /*
                =========================================
                INTERNET SPEED
                =========================================
                */

                $('downloadSpeed').textContent =
                    formatBytes(speed) + '/s';

                /*
                =========================================
                ESTIMATED TIME
                =========================================
                */

                if (total > 0 && speed > 0) {

                    const remainingBytes =
                        Math.max(0, total - received);

                    $('downloadEta').textContent =
                        formatTime(remainingBytes / speed);

                } else {

                    $('downloadEta').textContent =
                        'Calculating...';
                }

            }

            /*
            =========================================
            BUILD PDF FILE
            =========================================
            */

            const blob = new Blob(chunks, {
                type: 'application/pdf'
            });

            if (blob.size === 0) {

                throw new Error(
                    'The downloaded PDF is empty.'
                );
            }

            if (total > 0 && blob.size !== total) {

                throw new Error(
                    'The downloaded file is incomplete. Please try again.'
                );
            }

            /*
            =========================================
            DOWNLOAD COMPLETE
            =========================================
            */

            setProgress(100);

            $('downloadSize').textContent =
                formatBytes(blob.size) + ' / ' +
                formatBytes(blob.size);

            $('downloadEta').textContent = 'Completed';

            $('downloadStatus').textContent =
                '100% Complete';

            $('downloadTitle').textContent =
                'Download Complete!';

            $('downloadIcon').innerHTML =
                '<i class="fa-solid fa-circle-check"></i>';

            completed = true;

            /*
            =========================================
            SAVE FILE
            =========================================
            */

            objectUrl = URL.createObjectURL(blob);

            const link = document.createElement('a');

            link.href = objectUrl;

            link.download = fileName;

            link.style.display = 'none';

            document.body.appendChild(link);

            link.click();

            link.remove();

            $('downloadCancel').innerHTML =
                '<i class="fa-solid fa-check"></i> Close';

            $('downloadStatus').textContent =
                'File ready';

            /*
            =========================================
            RELEASE MEMORY
            =========================================
            */

            const urlToRevoke = objectUrl;

            objectUrl = null;

            setTimeout(() => {

                URL.revokeObjectURL(urlToRevoke);

            }, 60000);

        } catch (error) {

            /*
            =========================================
            CANCELLED
            =========================================
            */

            if (error.name === 'AbortError') {

                $('downloadTitle').textContent =
                    'Download Cancelled';

                $('downloadStatus').textContent =
                    'Cancelled';

                $('downloadIcon').innerHTML =
                    '<i class="fa-solid fa-circle-xmark"></i>';

                $('downloadEta').textContent = '--';

                $('downloadCancel').innerHTML = 'Close';

            } else {

                showError(error.message);

            }

        } finally {

            running = false;

            controller = null;

            // Browser downloads release the lock after success, cancellation or error.
            releaseDownloadLock();

        }

    });

    /*
    =========================================
    ESC KEY CLOSES COMPLETED POPUP
    =========================================
    */

    document.addEventListener('keydown', event => {

        if (event.key === 'Escape' && alreadyOverlay && alreadyOverlay.classList.contains('active')) {
            closeAlreadyProcessingPopup();
            return;
        }

        if (
            event.key === 'Escape' &&
            overlay.classList.contains('active') &&
            !running
        ) {

            closePopup();
        }

    });

})();
</script>


<!-- Premium tactile feedback: visual-only, download handling remains above. -->
<script>
(function () {
    'use strict';
    document.addEventListener('pointerdown', function (event) {
        const target = event.target && event.target.closest
            ? event.target.closest('a.btn, button.btn, .download-cancel')
            : null;
        if (!target || target.disabled) return;

        target.classList.add('glass-touch-target');
        const rect = target.getBoundingClientRect();
        const ripple = document.createElement('span');
        ripple.className = 'touch-ripple';
        const size = Math.max(rect.width, rect.height) / 8;
        ripple.style.width = size + 'px';
        ripple.style.height = size + 'px';
        ripple.style.left = (event.clientX - rect.left - size / 2) + 'px';
        ripple.style.top = (event.clientY - rect.top - size / 2) + 'px';
        target.appendChild(ripple);
        ripple.addEventListener('animationend', function () {
            ripple.remove();
        }, { once: true });
        window.setTimeout(function () {
            if (ripple.isConnected) ripple.remove();
        }, 850);
    }, { passive: true });
})();
</script>

<!-- COMMON FIXED BOTTOM NAVIGATION -->

<?php
require_once __DIR__ . '/../bottom_nav.php';
?>

<script id="pjmc-dashboard-water-wave-script">
(function(){
    'use strict';

    if (window.__PJMC_DASHBOARD_WATER_WAVE__) return;
    window.__PJMC_DASHBOARD_WATER_WAVE__ = true;

    const selector = [
        'a.btn',
        'button.btn',
        '.download-cancel'
    ].join(',');

    const controls = Array.from(document.querySelectorAll(selector));
    const pressedControls = new Set();

    function press(control){
        if (!control || control.disabled) return;
        control.classList.add('pjmc-wave-target','pjmc-wave-active');
        pressedControls.add(control);
    }

    function release(control){
        if (!control) return;
        control.classList.remove('pjmc-wave-active');
        pressedControls.delete(control);
    }

    function releaseAll(){
        pressedControls.forEach(function(control){
            control.classList.remove('pjmc-wave-active');
        });
        pressedControls.clear();
    }

    controls.forEach(function(control){
        control.classList.add('pjmc-wave-target');

        control.addEventListener('pointerdown',function(event){
            if (event.isPrimary === false) return;
            if (event.pointerType === 'mouse' && event.button !== 0) return;
            press(control);
        },{passive:true});

        control.addEventListener('pointerleave',function(event){
            if (event.pointerType === 'mouse') release(control);
        });

        control.addEventListener('keydown',function(event){
            if ((event.key === ' ' || event.key === 'Enter') && !event.repeat){
                press(control);
            }
        });

        control.addEventListener('keyup',function(event){
            if (event.key === ' ' || event.key === 'Enter') release(control);
        });

        control.addEventListener('blur',function(){
            release(control);
        });
    });

    /* Release safely even when the pointer is lifted outside the control. */
    document.addEventListener('pointerup',releaseAll,true);
    document.addEventListener('pointercancel',releaseAll,true);
    window.addEventListener('blur',releaseAll);
})();
</script>

</body>
</html>