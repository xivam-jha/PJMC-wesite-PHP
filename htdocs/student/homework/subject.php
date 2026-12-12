<?php

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);

/*
=========================================================
PJMC STUDENT ERP
Premium Homework Assignment Diary

File: student/homework/subject.php
=========================================================
*/

/* STUDENT SESSION */

if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
    session_start();
}

if (!isset($_SESSION['student_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once("../../config.php");

$studentId = (int)$_SESSION['student_id'];

/* STUDENT DETAILS */

$stmt = $conn->prepare("
    SELECT class, student_name
    FROM students
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$studentId]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    $_SESSION = [];
    session_destroy();

    header("Location: ../login.php");
    exit;
}

$class = trim((string)$student['class']);

/* SUBJECT */

$subject = isset($_GET['subject']) &&
           is_string($_GET['subject'])
    ? trim($_GET['subject'])
    : '';

if ($subject === '') {
    header("Location: index.php");
    exit;
}

$isOther = strcasecmp($subject, 'Other') === 0;

/*
=========================================================
LOAD HOMEWORK

Multiple class support preserved.
Other includes all subjects except:
Mathematics, Science and Social Science.
=========================================================
*/

if ($isOther) {

    $stmt = $conn->prepare("
        SELECT *
        FROM homework

        WHERE FIND_IN_SET(
            ?,
            REPLACE(TRIM(class), ' ', '')
        ) > 0

        AND subject NOT IN (
            'Mathematics',
            'Science',
            'Social Science'
        )

        ORDER BY
            created_at DESC,
            id DESC
    ");

    $stmt->execute([$class]);

} else {

    $stmt = $conn->prepare("
        SELECT *
        FROM homework

        WHERE FIND_IN_SET(
            ?,
            REPLACE(TRIM(class), ' ', '')
        ) > 0

        AND subject = ?

        ORDER BY
            created_at DESC,
            id DESC
    ");

    $stmt->execute([
        $class,
        $subject
    ]);
}

$homeworks = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   HTML ESCAPE
===================================================== */

function pjmcHwSubjectEscape($value) {

    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/* =====================================================
   HOMEWORK STATISTICS
===================================================== */

$totalHomework = count($homeworks);

$totalPdf = 0;
$totalText = 0;

foreach ($homeworks as $homework) {

    if (trim((string)($homework['pdf_file'] ?? '')) !== '') {
        $totalPdf++;
    } else {
        $totalText++;
    }
}

/* =====================================================
   SUBJECT THEMES

   Matching Homework Diary index.php
===================================================== */

$themes = [

    'mathematics' => [
        '#3269d2',
        '#80aaff',
        '#17418d',
        'a² + b² = c²'
    ],

    'science' => [
        '#168b78',
        '#72d5b9',
        '#075e51',
        'F = ma'
    ],

    'social science' => [
        '#537ca8',
        '#9abfdf',
        '#315477',
        'Our World'
    ],

    'other' => [
        '#9365c8',
        '#c5a0ee',
        '#633a9a',
        'Keep Learning'
    ]
];

$theme = $themes[strtolower($subject)]
    ?? $themes['other'];

list(
    $accent,
    $light,
    $dark,
    $formula
) = $theme;

/* =====================================================
   DATE HELPERS
===================================================== */

function pjmcHwDateTimestamp($value) {

    $value = trim((string)$value);

    if (
        $value === '' ||
        strpos($value, '0000-00-00') === 0
    ) {
        return false;
    }

    return strtotime($value);
}

?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width,initial-scale=1,viewport-fit=cover"
>

<meta name="theme-color" content="#edf1f7">

<title>
    <?= pjmcHwSubjectEscape($subject) ?> Homework | PJMC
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

/* =====================================================
   PREMIUM HOMEWORK THEME
===================================================== */

body {
    margin:0;
    background:#edf1f7;
    font-family:system-ui,-apple-system,"Segoe UI",Arial,sans-serif;
    -webkit-tap-highlight-color:transparent;
}

#pjmcHomeworkSubject {

    --hs-bg:#edf1f7;
    --hs-surface:#f4f7fc;
    --hs-text:#26374e;
    --hs-muted:#65758b;

    --hs-accent:<?= $accent ?>;
    --hs-light:<?= $light ?>;
    --hs-dark:<?= $dark ?>;
    --hs-tint:<?= $light ?>30;

    --hs-shadow:
        7px 7px 17px rgba(158,173,194,.32),
        -7px -7px 17px rgba(255,255,255,.94);

    --hs-inset:
        inset 3px 3px 7px #dbe3ef,
        inset -3px -3px 7px #fff;

    min-height:100vh;
    color:var(--hs-text);

    padding-bottom:
        calc(105px + env(safe-area-inset-bottom,0px));
}

#pjmcHomeworkSubject * {
    box-sizing:border-box;
}

#pjmcHomeworkSubject [hidden] {
    display:none!important;
}

/* =====================================================
   STICKY GLASS HEADER
===================================================== */

.hs-header {

    position:sticky;
    top:0;
    z-index:90;

    background:rgba(237,241,247,.95);

    backdrop-filter:blur(18px);
    -webkit-backdrop-filter:blur(18px);

    border-bottom:1px solid #fff;
}

.hs-header-inner {

    max-width:1180px;

    margin:auto;
    padding:15px 22px;

    display:flex;
    align-items:center;
    gap:14px;
}

.hs-back,
.hs-header-icon {

    width:46px;
    height:46px;

    flex-shrink:0;

    display:grid;
    place-items:center;

    background:var(--hs-surface);

    border:1px solid #fff;
    border-radius:15px;

    color:var(--hs-dark);
    box-shadow:var(--hs-shadow);

    text-decoration:none;

    transition:transform .18s;
}

.hs-back:hover {
    color:var(--hs-dark);
}

.hs-back:active {
    transform:scale(.94);
    box-shadow:var(--hs-inset);
}

.hs-header-info {
    flex:1;
    min-width:0;
}

.hs-header-title {

    margin:0;

    font-size:23px;
    font-weight:800;
    line-height:1.3;

    overflow-wrap:anywhere;
}

.hs-header-subtitle {

    color:var(--hs-muted);
    font-size:12px;
    margin-top:4px;
}

/* MAIN CONTAINER */

.hs-container {

    max-width:1180px;

    margin:auto;
    padding:24px 22px;
}

/* =====================================================
   HOMEWORK DIARY SUMMARY
===================================================== */

.hs-summary {

    position:relative;

    display:flex;
    align-items:center;
    gap:20px;

    padding:24px;
    margin-bottom:25px;

    border-radius:27px;
    border:1px solid #fff;

    background:
        radial-gradient(
            ellipse at 90% 40%,
            var(--hs-tint),
            transparent 70%
        ),
        linear-gradient(
            145deg,
            #fafcff,
            #e8eef7
        );

    box-shadow:var(--hs-shadow);

    overflow:hidden;
}

.hs-summary-info {

    flex:1;
    min-width:0;
}

.hs-summary-label {

    color:var(--hs-muted);

    font-size:14px;
    font-weight:600;
}

.hs-summary-total {

    margin:5px 0;

    color:var(--hs-dark);

    font-size:45px;
    font-weight:850;
    line-height:1.2;

    font-variant-numeric:tabular-nums;
}

.hs-summary-meta {

    display:flex;
    flex-wrap:wrap;
    align-items:center;

    gap:9px;

    margin-top:10px;

    color:var(--hs-muted);

    font-size:12px;
}

.hs-summary-meta span {

    display:inline-flex;
    align-items:center;
    gap:5px;
}

.hs-summary-meta i {
    color:var(--hs-accent);
}

.hs-summary-art {

    width:145px;
    flex-shrink:0;
}

.hs-summary-art svg {

    display:block;
    width:100%;
    height:auto;
}

/* =====================================================
   PREMIUM SEARCH
===================================================== */

.hs-search {

    display:flex;
    align-items:center;

    gap:12px;

    height:51px;
    padding:0 15px;

    margin-bottom:23px;

    border:1px solid #fff;
    border-radius:17px;

    background:#e9eef6;

    box-shadow:var(--hs-inset);

    color:var(--hs-muted);
}

.hs-search:focus-within {
    border-color:var(--hs-light);
}

.hs-search input {

    flex:1;
    min-width:0;

    height:100%;

    border:0;
    outline:0;

    background:transparent;

    color:var(--hs-text);

    font-size:14px;
}

.hs-search input::placeholder {
    color:#78879b;
}

.hs-search input::-webkit-search-cancel-button {
    display:none;
}

.hs-clear-search {

    display:grid;
    place-items:center;

    width:30px;
    height:30px;

    border:0;
    border-radius:10px;

    background:#dce5f1;
    color:#52647c;

    cursor:pointer;
}

/* =====================================================
   SECTION HEADER
===================================================== */

.hs-section-heading {

    display:flex;
    align-items:center;
    justify-content:space-between;

    gap:10px;

    margin-bottom:17px;
}

.hs-section-heading h2 {

    margin:0;

    font-size:21px;
    font-weight:800;
}

.hs-result-count {

    color:var(--hs-muted);

    font-size:12px;
    font-variant-numeric:tabular-nums;
}

/* =====================================================
   PDF / TEXT FILTERS
===================================================== */

.hs-filters {

    display:flex;
    flex-wrap:wrap;
    gap:9px;

    margin-bottom:22px;
}

.hs-filter {

    display:inline-flex;
    align-items:center;
    justify-content:center;

    gap:7px;

    padding:9px 15px;

    min-height:38px;

    border:1px solid #fff;
    border-radius:12px;

    background:var(--hs-surface);

    color:#61728a;

    box-shadow:
        3px 3px 7px #d7e0ec,
        -3px -3px 7px #fff;

    font-size:12px;
    font-weight:650;

    cursor:pointer;

    transition:
        transform .18s,
        background .18s;
}

.hs-filter.is-active {

    color:var(--hs-dark);
    background:var(--hs-tint);

    border-color:var(--hs-light);

    box-shadow:
        inset 2px 2px 5px #d5dfed,
        inset -2px -2px 5px #fff;
}

.hs-filter:active {
    transform:scale(.96);
}

/* =====================================================
   HOMEWORK GRID
===================================================== */

.hs-grid {

    display:grid;

    grid-template-columns:
        repeat(2,minmax(0,1fr));

    gap:22px;

    align-items:stretch;
}

/* =====================================================
   PREMIUM ASSIGNMENT CARD
===================================================== */

.homework-card {

    position:relative;

    display:flex;
    flex-direction:column;

    min-width:0;

    padding:20px;

    border:1px solid #fff;
    border-radius:24px;

    background:
        linear-gradient(
            145deg,
            #fafcff,
            #eff3f9
        );

    box-shadow:var(--hs-shadow);

    transition:
        transform .22s,
        box-shadow .22s;

    isolation:isolate;
}

@media(hover:hover) and (pointer:fine) {

    .homework-card:hover {

        transform:translateY(-3px);

        box-shadow:
            9px 11px 23px rgba(158,173,194,.37),
            -6px -6px 15px #fff;
    }
}

/* =====================================================
   CARD HEADING
===================================================== */

.hs-card-heading {

    display:flex;
    align-items:flex-start;

    gap:13px;
}

/* =====================================================
   REALISTIC CALENDAR DATE TILE
===================================================== */

.hs-date-tile {

    position:relative;

    width:61px;
    min-height:70px;

    flex-shrink:0;

    display:flex;
    flex-direction:column;

    align-items:center;
    justify-content:center;

    padding:10px 5px 6px;

    overflow:hidden;

    border:1px solid #fff;
    border-radius:14px;

    background:
        linear-gradient(
            145deg,
            #ffffff,
            var(--hs-tint)
        );

    box-shadow:
        4px 4px 9px #d5dfed,
        -4px -4px 9px #fff;
}

.hs-date-tile::before {

    content:"";

    position:absolute;

    top:0;
    left:0;
    right:0;

    height:5px;

    background:
        linear-gradient(
            90deg,
            var(--hs-light),
            var(--hs-accent)
        );
}

.hs-date-day {

    font-size:25px;
    font-weight:850;
    line-height:1.1;

    color:var(--hs-dark);

    font-variant-numeric:tabular-nums;
}

.hs-date-month {

    margin-top:3px;

    color:var(--hs-dark);

    font-size:10px;
    font-weight:750;

    letter-spacing:.8px;
    text-transform:uppercase;
}

.hs-date-year {

    margin-top:3px;

    color:var(--hs-muted);
    font-size:9px;
}

.hs-date-tile > i {

    font-size:25px;

    color:var(--hs-accent);
}

/* =====================================================
   HOMEWORK TITLE AND METADATA
===================================================== */

.hs-card-info {

    flex:1;
    min-width:0;
    padding-top:2px;
}

.homework-title {

    margin:0;

    font-size:18px;
    font-weight:750;
    line-height:1.45;

    overflow-wrap:anywhere;
}

.hs-card-meta {

    display:flex;
    flex-wrap:wrap;
    align-items:center;

    gap:8px 10px;

    margin-top:8px;

    color:var(--hs-muted);

    font-size:11px;
}

.hs-class-label,
.hs-subject-label {

    display:inline-flex;
    align-items:center;
    gap:5px;

    overflow-wrap:anywhere;
}

.hs-subject-label {

    color:var(--hs-dark);

    font-weight:650;
}

/* =====================================================
   PDF / TEXT LABEL
===================================================== */

.hs-file-type {

    display:inline-flex;
    align-items:center;

    gap:5px;

    padding:5px 8px;

    border-radius:7px;

    font-size:10px;
    font-weight:800;

    white-space:nowrap;
}

.hs-file-type.is-pdf {

    color:#b33946;
    background:#f9e5e8;
}

.hs-file-type.is-text {

    color:#356d54;
    background:#e4f2e9;
}

/* =====================================================
   REALISTIC NOTEBOOK PAPER

   Cream paper with red margin and blue lines.
===================================================== */

.description-box {

    position:relative;

    flex:1;

    min-width:0;

    margin-top:18px;

    padding:14px 13px 16px 25px;

    border:1px solid #eee8db;

    border-radius:12px;

    color:#354965;

    background:
        repeating-linear-gradient(
            180deg,
            transparent 0,
            transparent 25px,
            rgba(151,176,210,.26) 25px,
            rgba(151,176,210,.26) 26px
        ),
        linear-gradient(
            90deg,
            #f5f0e4,
            #fffdf6 10%,
            #fdfbf5
        );

    background-position:0 14px,0 0;

    box-shadow:
        inset 3px 0 7px rgba(90,70,30,.035),
        0 3px 8px rgba(55,75,105,.04);

    overflow:hidden;
}

.description-box::before {

    content:"";

    position:absolute;

    top:0;
    bottom:0;
    left:15px;

    width:1px;

    background:rgba(210,105,115,.40);

    pointer-events:none;
}

.hs-description-text {

    position:relative;

    font-size:14px;
    line-height:26px;

    white-space:pre-wrap;
    overflow-wrap:anywhere;
}

.hs-no-description {

    color:#7c8797;

    font-style:italic;
}

/* =====================================================
   DUE DATE
===================================================== */

.hs-card-footer {

    display:flex;
    flex-wrap:wrap;
    align-items:center;
    justify-content:space-between;

    gap:13px;

    margin-top:auto;

    padding-top:18px;
}

.hs-due-date {

    display:flex;
    align-items:center;
    gap:8px;

    color:#866a35;

    min-width:0;
}

.hs-due-icon {

    display:grid;
    place-items:center;

    width:34px;
    height:34px;

    flex-shrink:0;

    border:1px solid #fff9eb;
    border-radius:10px;

    background:#f5eddb;

    color:#91703a;

    font-size:13px;
}

.hs-due-text {

    display:flex;
    flex-direction:column;

    gap:2px;

    min-width:0;
}

.hs-due-label {

    color:var(--hs-muted);

    font-size:10px;
}

.hs-due-value {

    font-size:12px;
    font-weight:750;

    overflow-wrap:anywhere;
}

.hs-no-due {

    color:var(--hs-muted);

    font-size:11px;
}

/* =====================================================
   PREMIUM VIEW HOMEWORK BUTTON
===================================================== */

.hs-view-btn {

    position:relative;

    display:inline-flex;
    align-items:center;
    justify-content:center;

    gap:9px;

    min-height:44px;

    padding:12px 16px;

    border:1px solid rgba(255,255,255,.35);
    border-radius:13px;

    background:
        linear-gradient(
            135deg,
            var(--hs-accent),
            var(--hs-dark)
        );

    color:#fff;

    font-size:12px;
    font-weight:750;

    box-shadow:
        0 5px 12px rgba(40,65,110,.18),
        inset 0 1px 0 rgba(255,255,255,.25);

    text-decoration:none;

    transition:
        transform .18s,
        filter .18s;

    overflow:hidden;

    touch-action:manipulation;
}

.hs-view-btn:hover {

    color:#fff;

    filter:brightness(1.06);
}

.hs-view-btn:active {

    transform:scale(.96);
}

.hs-view-btn .hs-view-arrow {

    font-size:11px;

    margin-left:3px;
}

/* =====================================================
   LIGHT TOUCH RIPPLE
===================================================== */

.hs-ripple {

    position:absolute;

    width:15px;
    height:15px;

    z-index:3;

    border-radius:50%;

    background:rgba(255,255,255,.45);

    pointer-events:none;

    transform:
        translate(-50%,-50%)
        scale(0);

    animation:
        hsRipple .48s ease-out forwards;
}

@keyframes hsRipple {

    to {

        transform:
            translate(-50%,-50%)
            scale(24);

        opacity:0;
    }
}

/* =====================================================
   PREMIUM EMPTY NOTEBOOK
===================================================== */

.hs-empty {

    grid-column:1/-1;

    max-width:530px;
    width:100%;

    justify-self:center;

    padding:32px 22px;

    text-align:center;

    border:1px solid #fff;
    border-radius:28px;

    background:
        linear-gradient(
            145deg,
            #fafcff,
            #eaf0f8
        );

    box-shadow:var(--hs-shadow);
}

.hs-empty-art {

    width:155px;

    margin:0 auto 15px;
}

.hs-empty-art svg {

    display:block;

    width:100%;
    height:auto;
}

.hs-empty h3 {

    margin:0 0 10px;

    font-size:21px;
    font-weight:800;
}

.hs-empty p {

    font-size:13px;
    line-height:1.75;

    margin:0;

    color:var(--hs-muted);
}

.hs-empty-quote {

    margin:20px 0;

    color:var(--hs-dark);

    font-size:13px;
    font-weight:650;
    line-height:1.7;
}

.hs-empty-brand {

    color:var(--hs-dark);

    font-family:Georgia,serif;

    font-size:17px;
    font-style:italic;
    font-weight:bold;
}

.hs-empty-brand small {

    display:block;

    margin-top:4px;

    color:#917a4b;

    font-family:Arial,sans-serif;

    font-size:8px;
    font-style:normal;

    letter-spacing:2px;
}

.hs-empty-search-icon {

    display:grid;
    place-items:center;

    width:70px;
    height:70px;

    margin:0 auto 18px;

    border-radius:22px;

    background:#e9eef6;

    color:var(--hs-accent);

    box-shadow:var(--hs-inset);

    font-size:27px;
}

/* =====================================================
   BACK TO SUBJECTS
===================================================== */

.hs-bottom {

    display:flex;
    justify-content:center;

    margin-top:28px;
}

.hs-back-link {

    display:inline-flex;

    align-items:center;
    justify-content:center;

    gap:9px;

    padding:13px 20px;

    border:1px solid #fff;
    border-radius:14px;

    background:var(--hs-surface);

    color:var(--hs-dark);

    box-shadow:var(--hs-shadow);

    font-size:13px;
    font-weight:700;

    text-decoration:none;

    transition:transform .18s;
}

.hs-back-link:hover {

    color:var(--hs-dark);
}

.hs-back-link:active {

    transform:scale(.97);

    box-shadow:var(--hs-inset);
}

/* =====================================================
   PAGE ENTRY ANIMATION

   Runs once, not continuously.
===================================================== */

@keyframes hsEnter {

    from {

        opacity:0;
        transform:translateY(7px);
    }

    to {

        opacity:1;
        transform:translateY(0);
    }
}

.hs-summary,
.hs-grid {

    animation:
        hsEnter .28s ease-out both;
}

/* =====================================================
   MOBILE RESPONSIVE
===================================================== */

@media(max-width:720px) {

    .hs-header-inner {

        padding:12px 14px;

        gap:11px;
    }

    .hs-header-title {

        font-size:19px;
    }

    .hs-header-subtitle {

        font-size:11px;
    }

    .hs-back,
    .hs-header-icon {

        width:42px;
        height:42px;

        border-radius:14px;
    }

    .hs-container {

        padding:19px 13px;
    }

    .hs-summary {

        padding:18px 15px;

        gap:9px;

        margin-bottom:22px;

        border-radius:23px;
    }

    .hs-summary-label {

        font-size:12px;
    }

    .hs-summary-total {

        font-size:39px;
    }

    .hs-summary-meta {

        font-size:11px;
    }

    .hs-summary-art {

        width:110px;
    }

    .hs-search {

        height:48px;

        margin-bottom:20px;
    }

    .hs-section-heading h2 {

        font-size:19px;
    }

    .hs-filters {

        gap:8px;
    }

    .hs-filter {

        padding:8px 13px;

        min-height:36px;

        font-size:11px;
    }

    .hs-grid {

        grid-template-columns:1fr;

        gap:17px;
    }

    .homework-card {

        padding:15px;

        border-radius:21px;
    }

    .hs-card-heading {

        gap:11px;
    }

    .hs-date-tile {

        width:53px;
        min-height:65px;

        border-radius:12px;
    }

    .hs-date-day {

        font-size:23px;
    }

    .hs-date-month {

        font-size:9px;
    }

    .homework-title {

        font-size:16px;
    }

    .hs-card-meta {

        font-size:10px;

        gap:7px;
    }

    .description-box {

        margin-top:15px;

        padding:11px 11px 15px 22px;
    }

    .description-box::before {

        left:13px;
    }

    .hs-description-text {

        font-size:13px;
    }

    .hs-card-footer {

        padding-top:15px;

        gap:10px;
    }

    .hs-view-btn {

        padding:11px 13px;

        font-size:11px;

        min-height:42px;
    }

    .hs-due-icon {

        width:30px;
        height:30px;

        border-radius:9px;
    }

    .hs-due-value {

        font-size:11px;
    }

    .hs-empty {

        padding:28px 17px;

        border-radius:24px;
    }
}

/* EXTRA SMALL MOBILE */

@media(max-width:350px) {

    .hs-header-icon {

        display:none;
    }

    .hs-summary-art {

        width:92px;
    }

    .hs-card-footer {

        align-items:stretch;

        flex-direction:column;
    }

    .hs-view-btn {

        width:100%;
    }

    .hs-summary-meta {

        gap:6px;
    }
}

/* =====================================================
   ACCESSIBILITY
===================================================== */

#pjmcHomeworkSubject a:focus-visible,
#pjmcHomeworkSubject button:focus-visible {

    outline:2px solid var(--hs-accent);
    outline-offset:3px;
}

@media(prefers-reduced-motion:reduce) {

    #pjmcHomeworkSubject * {

        animation:none!important;
        transition:none!important;
    }

    .hs-ripple {

        display:none!important;
    }
}

/* =====================================================
   SMART HOMEWORK TRACKER
===================================================== */
.hs-tracker {
    padding:19px;
    margin:0 0 23px;
    border:1px solid #fff;
    border-radius:23px;
    background:linear-gradient(145deg,#fafcff,#eff3f9);
    box-shadow:var(--hs-shadow);
}
.hs-tracker-top {display:flex;align-items:center;gap:14px;justify-content:space-between;}
.hs-tracker-title {font-size:16px;font-weight:750;margin:0 0 6px;}
.hs-tracker-progress {font-size:28px;font-weight:850;color:var(--hs-dark);line-height:1.2;}
.hs-tracker-detail {font-size:12px;color:var(--hs-muted);margin-top:5px;}
.hs-tracker-ring {width:76px;height:76px;flex:none;}
.hs-tracker-ring svg {display:block;width:100%;height:100%;}
.hs-tracker-ring-value {transition:stroke-dashoffset .24s ease;}
.hs-tracker-counts {display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:16px;}
.hs-status-count, .hs-status-option {
    min-width:0;border:1px solid #fff;border-radius:12px;
    background:#f0f4fa;color:var(--hs-muted);padding:9px 4px;
    display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;
    font-size:11px;font-weight:650;text-align:center;line-height:1.35;
    box-shadow:3px 3px 7px #d7e0ec,-3px -3px 7px #fff;
    touch-action:manipulation;overflow-wrap:anywhere;
}
.hs-status-count strong {font-size:22px;line-height:1.1;font-variant-numeric:tabular-nums;}
.hs-status-count[data-status-filter="completed"], .hs-status-option[data-status="completed"].is-active {color:#236c47;background:#e5f3e9;}
.hs-status-count[data-status-filter="pending"], .hs-status-option[data-status="pending"].is-active {color:#536d90;background:#e7edf7;}
.hs-status-count[data-status-filter="later"], .hs-status-option[data-status="later"].is-active {color:#89611e;background:#fff0d8;}
.hs-status-count.is-active,.hs-status-option.is-active {border-color:currentColor;box-shadow:var(--hs-inset);}
.hs-status-count:active,.hs-status-option:active {transform:scale(.97);}
.hs-status-option i {font-size:15px;}
.hs-status-option:disabled {opacity:.65;cursor:not-allowed;}
.hs-status-control {display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;padding-top:13px;margin-top:15px;border-top:1px solid #dfe6f0;}
.hs-status-filters {display:flex;gap:8px;flex-wrap:wrap;margin-bottom:17px;}
.hs-status-filters .hs-filter {flex:1 1 auto;}
.hs-storage-warning {margin:10px 0 0;font-size:12px;color:#9c4c24;line-height:1.5;}
@media(max-width:720px) {
    .hs-tracker {padding:15px;border-radius:20px;margin-bottom:20px;}
    .hs-tracker-ring {width:66px;height:66px;}
    .hs-status-control {gap:6px;}
    .hs-status-option {font-size:10px;min-height:51px;}
}
@media(prefers-reduced-motion:reduce) {.hs-tracker-ring-value {transition:none;}}

</style>

</head>

<body>

<main id="pjmcHomeworkSubject" data-student-id="<?= $studentId ?>">

    <!-- =============================================
         STICKY HEADER
    ============================================== -->

    <header class="hs-header">

        <div class="hs-header-inner">

            <a
                href="index.php"
                class="hs-back"
                aria-label="Back to homework subjects" data-hs-aria="back"
            >

                <i class="fa-solid fa-arrow-left"></i>

            </a>

            <div class="hs-header-info">

                <h1 class="hs-header-title">

                    <span id="hsSubjectName"><?= pjmcHwSubjectEscape($subject) ?></span>

                </h1>

                <div class="hs-header-subtitle">

                    <span data-hs-i18n="homeworkClass">Homework · Class</span>
                    <?= pjmcHwSubjectEscape($class) ?>

                </div>

            </div>

            <div
                class="hs-header-icon"
                aria-hidden="true"
            >

                <i class="fa-solid fa-book-open"></i>

            </div>

        </div>

    </header>

    <div class="hs-container">

        <!-- =========================================
             HOMEWORK DIARY SUMMARY
        ========================================== -->

        <section class="hs-summary">

            <div class="hs-summary-info">

                <div class="hs-summary-label">

                    <span data-hs-i18n="available">Available Homework</span>

                </div>

                <div class="hs-summary-total">

                    <?= $totalHomework ?>

                </div>

                <div class="hs-summary-meta">

                    <span>

                        <i class="fa-solid fa-file-pdf"></i>

                        <?= $totalPdf ?> PDF

                    </span>

                    <span aria-hidden="true">·</span>

                    <span>

                        <i class="fa-regular fa-file-lines"></i>

                        <?= $totalText ?> <span data-hs-i18n="text">Text</span>

                    </span>

                </div>

            </div>

            <!-- REALISTIC NOTEBOOK ART -->

            <div
                class="hs-summary-art"
                aria-hidden="true"
                translate="no"
            >

                <svg viewBox="0 0 145 150">

                    <defs>

                        <linearGradient
                            id="hsDiaryCover"
                            x1="0%"
                            y1="0%"
                            x2="100%"
                            y2="100%"
                        >

                            <stop stop-color="<?= $light ?>"/>

                            <stop
                                offset=".5"
                                stop-color="<?= $accent ?>"
                            />

                            <stop
                                offset="1"
                                stop-color="<?= $dark ?>"
                            />

                        </linearGradient>

                        <linearGradient
                            id="hsDiaryPaper"
                            x1="0%"
                            y1="0%"
                            x2="100%"
                            y2="100%"
                        >

                            <stop stop-color="#fffef8"/>

                            <stop
                                offset="1"
                                stop-color="#eee7d7"
                            />

                        </linearGradient>

                    </defs>

                    <!-- SHADOW -->

                    <ellipse
                        cx="73"
                        cy="140"
                        rx="53"
                        ry="6"
                        fill="<?= $dark ?>"
                        opacity=".13"
                    />

                    <g transform="rotate(-7 73 72)">

                        <!-- BACK COVER -->

                        <rect
                            x="31"
                            y="15"
                            width="99"
                            height="119"
                            rx="8"
                            fill="<?= $dark ?>"
                        />

                        <!-- GLOSSY COVER -->

                        <rect
                            x="27"
                            y="10"
                            width="99"
                            height="119"
                            rx="7"
                            fill="url(#hsDiaryCover)"
                        />

                        <!-- CREAM PAPER -->

                        <rect
                            x="33"
                            y="14"
                            width="87"
                            height="109"
                            rx="4"
                            fill="url(#hsDiaryPaper)"
                        />

                        <!-- RED MARGIN -->

                        <path
                            d="M46 15 V122"
                            stroke="#d89199"
                            stroke-width="1"
                        />

                        <!-- RULED LINES -->

                        <path
                            d="M35 27 H118
                               M35 41 H118
                               M35 55 H118
                               M35 69 H118
                               M35 83 H118
                               M35 97 H118
                               M35 111 H118"

                            stroke="#bfcde1"
                            stroke-width=".8"
                        />

                        <!-- METALLIC RINGS -->

                        <?php for (
                            $ring = 22;
                            $ring <= 116;
                            $ring += 15
                        ) { ?>

                            <path

                                d="M33 <?= $ring ?>

                                   C13 <?= $ring - 5 ?>

                                   13 <?= $ring + 7 ?>

                                   33 <?= $ring + 4 ?>"

                                stroke="#77889e"
                                stroke-width="3.5"
                                fill="none"
                                stroke-linecap="round"
                            />

                            <path

                                d="M31 <?= $ring - 1 ?>

                                   C20 <?= $ring - 3 ?>

                                   20 <?= $ring + 4 ?>

                                   31 <?= $ring + 2 ?>"

                                stroke="#e1e7ef"
                                stroke-width="1"
                                fill="none"
                            />

                        <?php } ?>

                        <!-- PAWAN JHA BRANDING -->

                        <text
                            x="83"
                            y="34"
                            text-anchor="middle"
                            font-family="Georgia,serif"
                            font-style="italic"
                            font-weight="bold"
                            font-size="12"
                            fill="#34445d"
                        >

                            Pawan Jha

                        </text>

                        <text
                            x="83"
                            y="45"
                            text-anchor="middle"
                            font-size="5.5"
                            letter-spacing=".9"
                            fill="#917a4b"
                        >

                            MATHEMATICS

                        </text>

                        <path
                            d="M53 51 H112"
                            stroke="#b99e67"
                            stroke-width=".7"
                        />

                        <text
                            x="83"
                            y="67"
                            text-anchor="middle"
                            font-family="Georgia,serif"
                            font-weight="bold"
                            font-size="11"
                            fill="<?= $dark ?>"
                        >

                            Homework

                        </text>

                        <!-- SUBJECT FORMULA -->

                        <text
                            x="83"
                            y="90"
                            text-anchor="middle"
                            font-family="Georgia,serif"
                            font-style="italic"

                            font-size="<?= strlen($formula) > 13
                                ? '8'
                                : '10' ?>"

                            fill="<?= $dark ?>"
                        >

                            <?= pjmcHwSubjectEscape($formula) ?>

                        </text>

                        <text
                            x="83"
                            y="115"
                            text-anchor="middle"
                            font-size="7"
                            letter-spacing="2"
                            font-weight="bold"
                            fill="#917a4b"
                        >

                            PJMC

                        </text>

                    </g>

                </svg>

            </div>

        </section>

        <section class="hs-tracker" id="hsTracker" hidden>
            <div class="hs-tracker-top">
                <div>
                    <h2 class="hs-tracker-title" data-hs-i18n="progress">Homework Progress</h2>
                    <div class="hs-tracker-progress" id="hsProgressPercent">0%</div>
                    <div class="hs-tracker-detail" id="hsProgressDetail" aria-live="polite"></div>
                </div>
                <div class="hs-tracker-ring" aria-hidden="true">
                    <svg viewBox="0 0 88 88">
                        <circle cx="44" cy="44" r="34" fill="none" stroke="#dfe7f0" stroke-width="8"/>
                        <circle id="hsProgressRing" class="hs-tracker-ring-value" cx="44" cy="44" r="34" fill="none" stroke="<?= $accent ?>" stroke-width="8" stroke-linecap="round" pathLength="100" stroke-dasharray="100 100" stroke-dashoffset="100" transform="rotate(-90 44 44)"/>
                        <path d="M30 44 L40 54 L59 34" fill="none" stroke="<?= $accent ?>" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
            </div>
            <div class="hs-tracker-counts">
                <?php foreach (['completed'=>'Completed','pending'=>'Pending','later'=>'Later'] as $state=>$stateLabel) { ?>
                    <button type="button" class="hs-status-count" data-status-filter="<?= $state ?>" aria-pressed="false">
                        <strong data-hs-count="<?= $state ?>">0</strong>
                        <span data-hs-i18n="<?= $state ?>"><?= $stateLabel ?></span>
                    </button>
                <?php } ?>
            </div>
            <p class="hs-storage-warning" id="hsStorageWarning" data-hs-i18n="storageError" role="status" hidden>Homework progress could not be saved on this device.</p>
        </section>

        <?php if ($totalHomework > 0) { ?>

            <!-- =====================================
                 SEARCH HOMEWORK
            ====================================== -->

            <?php if ($totalHomework > 1) { ?>

                <div
                    class="hs-search"
                    id="hsSearchBox"
                    hidden
                >

                    <i
                        class="fa-solid fa-magnifying-glass"
                        aria-hidden="true"
                    ></i>

                    <input
                        type="search"
                        id="hsSearchInput"
                        placeholder="Search homework" data-hs-placeholder="search"
                        aria-label="Search homework" data-hs-aria="search"
                        autocomplete="off"
                        spellcheck="false"
                    >

                    <button
                        type="button"
                        class="hs-clear-search"
                        id="hsClearSearch"
                        aria-label="Clear search" data-hs-aria="clearSearch"
                        hidden
                    >

                        <i class="fa-solid fa-xmark"></i>

                    </button>

                </div>

            <?php } ?>

            <!-- =====================================
                 SECTION HEADER
            ====================================== -->

            <div class="hs-section-heading">

                <h2>

                    <span data-hs-i18n="assignments">Assignments</span>

                </h2>

                <span
                    class="hs-result-count"
                    id="hsResultCount"
                    aria-live="polite"
                >

                    <?= $totalHomework ?>

                    <?= $totalHomework === 1
                        ? 'assignment'
                        : 'assignments' ?>

                </span>

            </div>

            <!-- =====================================
                 HOMEWORK FILTERS
            ====================================== -->

            <?php if ($totalPdf > 0 && $totalText > 0) { ?>

                <div
                    class="hs-filters"
                    id="hsFilters"
                    hidden
                >

                    <button
                        type="button"
                        class="hs-filter is-active"
                        data-filter="all"
                        aria-pressed="true"
                    >

                        <span data-hs-i18n="all">All</span>

                    </button>

                    <button
                        type="button"
                        class="hs-filter"
                        data-filter="pdf"
                        aria-pressed="false"
                    >

                        <i class="fa-solid fa-file-pdf"></i>

                        PDF

                    </button>

                    <button
                        type="button"
                        class="hs-filter"
                        data-filter="text"
                        aria-pressed="false"
                    >

                        <i class="fa-regular fa-file-lines"></i>

                        <span data-hs-i18n="text">Text</span>

                    </button>

                </div>

            <?php } ?>

        <?php } ?>

        <?php if ($totalHomework > 0) { ?>
            <div class="hs-status-filters" id="hsStatusFilters" role="group" data-hs-aria="statusFilter" aria-label="Homework status filter" hidden>
                <?php foreach (['all'=>'All','pending'=>'Pending','later'=>'Later','completed'=>'Completed'] as $state=>$stateLabel) { ?>
                    <button type="button" class="hs-filter<?= $state === 'all' ? ' is-active' : '' ?>" data-status-filter="<?= $state ?>" aria-pressed="<?= $state === 'all' ? 'true' : 'false' ?>" data-hs-i18n="<?= $state ?>"><?= $stateLabel ?></button>
                <?php } ?>
            </div>
        <?php } ?>

        <!-- =========================================
             HOMEWORK ASSIGNMENT CARDS
        ========================================== -->

        <div class="hs-grid">

            <?php if ($totalHomework > 0) { ?>

                <?php foreach ($homeworks as $row) {

                    $homeworkId = (int)$row['id'];

                    $title = (string)(
                        $row['title'] ?? ''
                    );

                    $rowSubject = (string)(
                        $row['subject'] ?? $subject
                    );

                    $rowClass = (string)(
                        $row['class'] ?? $class
                    );

                    $description = trim(
                        (string)(
                            $row['description'] ?? ''
                        )
                    );

                    $hasPdf = trim(
                        (string)(
                            $row['pdf_file'] ?? ''
                        )
                    ) !== '';

                    $createdTimestamp =
                        pjmcHwDateTimestamp(
                            $row['created_at'] ?? ''
                        );

                    $dueTimestamp =
                        pjmcHwDateTimestamp(
                            $row['due_date'] ?? ''
                        );

                    $searchText =
                        $title . ' ' .
                        $rowSubject . ' ' .
                        $description . ' ' .
                        $rowClass;

                    if ($createdTimestamp !== false) {

                        $searchText .= ' ' .
                            date(
                                'd M Y',
                                $createdTimestamp
                            );
                    }

                    if ($dueTimestamp !== false) {

                        $searchText .= ' ' .
                            date(
                                'd M Y',
                                $dueTimestamp
                            );
                    }

                ?>

                    <article

                        class="homework-card"
                        data-homework-id="<?= $homeworkId ?>"

                        data-type="<?= $hasPdf
                            ? 'pdf'
                            : 'text' ?>"

                        data-search="<?= pjmcHwSubjectEscape(
                            $searchText
                        ) ?>"
                    >

                        <!-- =========================
                             CARD HEADING
                        ========================== -->

                        <div class="hs-card-heading">

                            <!-- DATE CALENDAR TILE -->

                            <?php if ($createdTimestamp !== false) { ?>

                                <time

                                    class="hs-date-tile"

                                    datetime="<?= date(
                                        'Y-m-d',
                                        $createdTimestamp
                                    ) ?>"

                                    aria-label="<?= date(
                                        'd M Y',
                                        $createdTimestamp
                                    ) ?>"
                                >

                                    <span class="hs-date-day">

                                        <?= date(
                                            'd',
                                            $createdTimestamp
                                        ) ?>

                                    </span>

                                    <span class="hs-date-month">

                                        <?= date(
                                            'M',
                                            $createdTimestamp
                                        ) ?>

                                    </span>

                                    <span class="hs-date-year">

                                        <?= date(
                                            'Y',
                                            $createdTimestamp
                                        ) ?>

                                    </span>

                                </time>

                            <?php } else { ?>

                                <div
                                    class="hs-date-tile"
                                    aria-hidden="true"
                                >

                                    <i class="fa-solid fa-book-open"></i>

                                </div>

                            <?php } ?>

                            <!-- HOMEWORK DETAILS -->

                            <div class="hs-card-info">

                                <h3 class="homework-title">

                                    <?= pjmcHwSubjectEscape(
                                        $title
                                    ) ?>

                                </h3>

                                <div class="hs-card-meta">

                                    <?php if ($isOther) { ?>

                                        <span class="hs-subject-label">

                                            <i class="fa-solid fa-book"></i>

                                            <?= pjmcHwSubjectEscape(
                                                $rowSubject
                                            ) ?>

                                        </span>

                                    <?php } ?>

                                  
                                    <?php if ($hasPdf) { ?>

                                        <span class="hs-file-type is-pdf">

                                            <i class="fa-solid fa-file-pdf"></i>

                                            PDF

                                        </span>

                                    <?php } else { ?>

                                        <span class="hs-file-type is-text">

                                            <i class="fa-regular fa-file-lines"></i>

                                            <span data-hs-i18n="text">TEXT</span>

                                        </span>

                                    <?php } ?>

                                </div>

                            </div>

                        </div>

                        <!-- =========================
                             REAL NOTEBOOK DESCRIPTION
                        ========================== -->

                        <div class="description-box">

                            <?php if ($description !== '') { ?>

                                <div class="hs-description-text"><?= pjmcHwSubjectEscape($description) ?></div>

                            <?php } else { ?>

                                <div class="hs-description-text hs-no-description" data-hs-i18n="noDescription">कोई विवरण उपलब्ध नहीं।</div>

                            <?php } ?>

                        </div>

                        <!-- =========================
                             DUE DATE AND VIEW BUTTON
                        ========================== -->

                        <div class="hs-card-footer">

                            <?php if ($dueTimestamp !== false) { ?>

                                <div class="hs-due-date">

                                    <div
                                        class="hs-due-icon"
                                        aria-hidden="true"
                                    >

                                        <i class="fa-regular fa-calendar"></i>

                                    </div>

                                    <div class="hs-due-text">

                                        <span class="hs-due-label">

                                            <span data-hs-i18n="lastDate">Last Date</span>

                                        </span>

                                        <time

                                            class="hs-due-value"

                                            datetime="<?= date(
                                                'Y-m-d',
                                                $dueTimestamp
                                            ) ?>"
                                        >

                                            <?= date(
                                                'd M Y',
                                                $dueTimestamp
                                            ) ?>

                                        </time>

                                    </div>

                                </div>

                            <?php } else { ?>

                                <span class="hs-no-due">

                                    <i class="fa-regular fa-calendar"></i>

                                    <span data-hs-i18n="noDue">No Due Date</span>

                                </span>

                            <?php } ?>

                            <!-- ORIGINAL HOMEWORK ROUTE -->

                            <a

                                href="view.php?id=<?= $homeworkId ?>"

                                class="hs-view-btn hs-ripple-target"
                            >

                                <i class="fa-solid fa-eye"></i>

                                <span data-hs-i18n="view">View Homework</span>

                                <i class="fa-solid fa-arrow-right hs-view-arrow"></i>

                            </a>

                        </div>

                        <div class="hs-status-control" role="group" data-hs-aria="status" aria-label="Homework status" hidden>
                            <?php foreach ([
                                'pending'=>['fa-regular fa-circle','Pending'],
                                'later'=>['fa-regular fa-clock','Later'],
                                'completed'=>['fa-regular fa-circle-check','Completed']
                            ] as $state=>$details) { ?>
                                <button type="button" class="hs-status-option" data-status="<?= $state ?>" aria-pressed="false">
                                    <i class="<?= $details[0] ?>" aria-hidden="true"></i>
                                    <span data-hs-i18n="<?= $state ?>"><?= $details[1] ?></span>
                                </button>
                            <?php } ?>
                        </div>

                    </article>

                <?php } ?>

                <!-- =================================
                     EMPTY SEARCH RESULT
                ================================== -->

                <section

                    class="hs-empty"

                    id="hsSearchEmpty"

                    role="status"

                    hidden
                >

                    <div class="hs-empty-search-icon">

                        <i class="fa-solid fa-magnifying-glass"></i>

                    </div>

                    <h3>

                        <span data-hs-i18n="notFound">No homework found</span>

                    </h3>

                    <p>

                        <span data-hs-i18n="trySearch">Try another search or filter.</span>

                    </p>

                </section>

            <?php } else { ?>

                <!-- =================================
                     NO HOMEWORK - EMPTY NOTEBOOK
                ================================== -->

                <section class="hs-empty">

                    <div
                        class="hs-empty-art"
                        aria-hidden="true"
                    >

                        <svg viewBox="0 0 180 145">

                            <ellipse
                                cx="91"
                                cy="135"
                                rx="72"
                                ry="6"
                                fill="<?= $dark ?>"
                                opacity=".12"
                            />

                            <!-- NOTEBOOK COVER -->

                            <rect
                                x="12"
                                y="16"
                                width="156"
                                height="111"
                                rx="9"
                                fill="<?= $dark ?>"
                            />

                            <!-- LEFT PAGE -->

                            <path

                                d="M17 13
                                   Q54 4 89 16
                                   V119
                                   Q54 107 17 117
                                   Z"

                                fill="#fffdf5"

                                stroke="#d9d6ca"
                            />

                            <!-- RIGHT PAGE -->

                            <path

                                d="M91 16
                                   Q128 4 163 13
                                   V117
                                   Q128 107 91 119
                                   Z"

                                fill="#fffdf5"

                                stroke="#d9d6ca"
                            />

                            <!-- CENTER FOLD -->

                            <path
                                d="M90 16 V119"
                                stroke="#c5c3b9"
                                stroke-width="2"
                            />

                            <!-- RULED LINES -->

                            <g
                                stroke="#c5d3e5"
                                stroke-width=".7"
                            >

                                <path
                                    d="M24 32 Q56 27 82 36
                                       M24 48 Q56 43 82 52
                                       M24 64 Q56 59 82 68
                                       M24 80 Q56 75 82 84
                                       M24 96 Q56 91 82 100"
                                />

                                <path
                                    d="M98 36 Q126 27 156 32
                                       M98 52 Q126 43 156 48
                                       M98 68 Q126 59 156 64
                                       M98 84 Q126 75 156 80
                                       M98 100 Q126 91 156 96"
                                />

                            </g>

                            <!-- METALLIC RINGS -->

                            <?php for (
                                $ring = 23;
                                $ring <= 111;
                                $ring += 15
                            ) { ?>

                                <ellipse

                                    cx="90"

                                    cy="<?= $ring ?>"

                                    rx="8"
                                    ry="3.5"

                                    fill="none"

                                    stroke="#8594a8"

                                    stroke-width="2.7"
                                />

                            <?php } ?>

                            <!-- PJMC BRAND -->

                            <rect
                                x="105"
                                y="48"
                                width="45"
                                height="25"
                                rx="4"
                                fill="#fffdf5"
                            />

                            <text
                                x="127.5"
                                y="63"
                                text-anchor="middle"
                                font-size="10"
                                font-weight="bold"
                                letter-spacing="2"
                                fill="<?= $dark ?>"
                            >

                                PJMC

                            </text>

                        </svg>

                    </div>

                    <h3>

                        <span data-hs-i18n="empty">होमवर्क उपलब्ध नहीं</span>

                    </h3>

                    <p>

                        <span data-hs-i18n="emptyDetail">अभी इस विषय में कोई होमवर्क उपलब्ध नहीं है। नया होमवर्क यहाँ दिखाई देगा।</span>

                    </p>

                    <div class="hs-empty-quote">

                        <span data-hs-i18n="quote">नियमित अध्ययन ही सफलता की सबसे मजबूत नींव है।</span>

                    </div>

                    <div
                        class="hs-empty-brand"
                        translate="no"
                    >

                        Pawan Jha

                        <small>

                            MATHEMATICS

                        </small>

                    </div>

                </section>

            <?php } ?>

        </div>

        <!-- =========================================
             BACK TO HOMEWORK SUBJECTS
        ========================================== -->

        <div class="hs-bottom">

            <a
                href="index.php"
                class="hs-back-link"
            >

                <i class="fa-solid fa-arrow-left"></i>

                <span data-hs-i18n="back">Back to Subjects</span>

            </a>

        </div>

    </div>

</main>

<!-- BOOTSTRAP -->

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
></script>

<!-- ==================================================
     HOMEWORK DIARY ENGINE
=================================================== -->

<script>

(function () {

    "use strict";

    const root = document.getElementById(
        "pjmcHomeworkSubject"
    );

    if (!root) {
        return;
    }

    const cards = Array.from(

        root.querySelectorAll(".homework-card")
    );

    const searchBox =
        document.getElementById("hsSearchBox");

    const searchInput =
        document.getElementById("hsSearchInput");

    const clearButton =
        document.getElementById("hsClearSearch");

    const filterBar =
        document.getElementById("hsFilters");

    const filterButtons = Array.from(

        root.querySelectorAll(".hs-filter[data-filter]")
    );

    const resultCount =
        document.getElementById("hsResultCount");

    const emptyState =
        document.getElementById("hsSearchEmpty");

    let activeFilter = "all";
    let activeStatus = "all";
    let language = "en";
    let storageError = false;
    const statusValues = ["pending", "later", "completed"];
    const storagePrefix = "pjmc_homework_v1:" + root.dataset.studentId + ":";
    const tracker = document.getElementById("hsTracker");
    const statusFilters = document.getElementById("hsStatusFilters");
    const statusFilterButtons = Array.from(root.querySelectorAll("[data-status-filter]"));
    const progressPercent = document.getElementById("hsProgressPercent");
    const progressDetail = document.getElementById("hsProgressDetail");
    const progressRing = document.getElementById("hsProgressRing");
    const warning = document.getElementById("hsStorageWarning");
    const subjectName = document.getElementById("hsSubjectName");
    const originalSubject = subjectName ? subjectName.textContent.trim() : "";
    const labels = {
        en: {
            progress:"Homework Progress", completed:"Completed", pending:"Pending", later:"Later", all:"All",
            homeworkClass:"Homework · Class", available:"Available Homework", assignments:"Assignments", assignment:"assignment", assignmentPlural:"assignments",
            search:"Search homework", clearSearch:"Clear search", back:"Back to Subjects", text:"Text", lastDate:"Last Date", noDue:"No Due Date", view:"View Homework",
            noDescription:"No description available.", notFound:"No homework found", trySearch:"Try another search or filter.", empty:"No homework available",
            emptyDetail:"New homework for this subject will appear here.", quote:"Regular study is the foundation of success.",
            status:"Homework status", statusFilter:"Homework status filter", storageError:"Progress could not be saved on this device. Try again.",
            progressDetail:(done,total)=>done+" of "+total+" completed", subjects:{mathematics:"Mathematics",science:"Science","social science":"Social Science",other:"Other"}
        },
        hi: {
            progress:"गृहकार्य की प्रगति", completed:"पूरा हो गया", pending:"बाकी है", later:"बाद में करेंगे", all:"सभी",
            homeworkClass:"गृहकार्य · कक्षा", available:"उपलब्ध गृहकार्य", assignments:"गृहकार्य", assignment:"गृहकार्य", assignmentPlural:"गृहकार्य",
            search:"गृहकार्य खोजें", clearSearch:"खोज हटाएँ", back:"विषयों पर लौटें", text:"लिखित", lastDate:"अंतिम तिथि", noDue:"अंतिम तिथि नहीं", view:"गृहकार्य देखें",
            noDescription:"कोई विवरण उपलब्ध नहीं।", notFound:"कोई गृहकार्य नहीं मिला", trySearch:"दूसरी खोज या फ़िल्टर आज़माएँ।", empty:"गृहकार्य उपलब्ध नहीं",
            emptyDetail:"इस विषय का नया गृहकार्य यहाँ दिखाई देगा।", quote:"नियमित अध्ययन ही सफलता की सबसे मजबूत नींव है।",
            status:"गृहकार्य की स्थिति", statusFilter:"गृहकार्य की स्थिति का फ़िल्टर", storageError:"इस डिवाइस पर प्रगति सेव नहीं हो सकी। फिर प्रयास करें।",
            progressDetail:(done,total)=>total+" में से "+done+" पूरे", subjects:{mathematics:"गणित",science:"विज्ञान","social science":"सामाजिक विज्ञान",other:"अन्य"}
        },
        mai: {
            progress:"गृहकार्यक प्रगति", completed:"पूरा भऽ गेल", pending:"बाकी अछि", later:"बादमे करब", all:"सभ",
            homeworkClass:"गृहकार्य · कक्षा", available:"उपलब्ध गृहकार्य", assignments:"गृहकार्य", assignment:"गृहकार्य", assignmentPlural:"गृहकार्य",
            search:"गृहकार्य खोजू", clearSearch:"खोज हटाउ", back:"विषयसभ पर घुरू", text:"लिखित", lastDate:"अंतिम तिथि", noDue:"अंतिम तिथि नहि", view:"गृहकार्य देखू",
            noDescription:"कोनो विवरण उपलब्ध नहि अछि।", notFound:"कोनो गृहकार्य नहि भेटल", trySearch:"दोसर खोज वा फ़िल्टर आजमाउ।", empty:"गृहकार्य उपलब्ध नहि अछि",
            emptyDetail:"एहि विषयक नव गृहकार्य एतय देखायत।", quote:"नियमित अध्ययन सफलताक मजबूत आधार अछि।",
            status:"गृहकार्यक स्थिति", statusFilter:"गृहकार्यक स्थिति अनुसार फ़िल्टर", storageError:"एहि डिवाइस पर प्रगति सेव नहि भेल। फेर प्रयास करू।",
            progressDetail:(done,total)=>total+" मे सँ "+done+" पूरा", subjects:{mathematics:"गणित",science:"विज्ञान","social science":"सामाजिक विज्ञान",other:"अन्य"}
        }
    };

    function readLanguage() {
        try {
            const primary = localStorage.getItem("pjmc_language");
            const fallback = localStorage.getItem("studentLoginLanguage");
            if (["en","hi","mai"].includes(primary)) return primary;
            if (["en","hi","mai"].includes(fallback)) return fallback;
        } catch (_) {}
        return ["en","hi","mai"].includes(language) ? language : "en";
    }

    function translatePage() {
        language = readLanguage();
        const t = labels[language];
        document.documentElement.lang = language;
        root.querySelectorAll("[data-hs-i18n]").forEach(function (element) {
            const key = element.dataset.hsI18n;
            if (typeof t[key] === "string") element.textContent = t[key];
        });
        root.querySelectorAll("[data-hs-placeholder]").forEach(function (element) {
            element.placeholder = t[element.dataset.hsPlaceholder];
        });
        root.querySelectorAll("[data-hs-aria]").forEach(function (element) {
            element.setAttribute("aria-label", t[element.dataset.hsAria]);
        });
        const subject = t.subjects[originalSubject.toLowerCase()] || originalSubject;
        if (subjectName) subjectName.textContent = subject;
        document.title = subject + " · " + t.assignments + " | PJMC";
    }

    function loadStatus(card) {
        try {
            const saved = localStorage.getItem(storagePrefix + card.dataset.homeworkId);
            return statusValues.includes(saved) ? saved : "pending";
        } catch (_) {
            storageError = true;
            return "pending";
        }
    }

    function refreshTracker() {
        const totals = {pending:0,later:0,completed:0};
        cards.forEach(function (card) {
            const state = statusValues.includes(card.dataset.status) ? card.dataset.status : "pending";
            totals[state]++;
            card.querySelectorAll(".hs-status-option").forEach(function (button) {
                const selected = button.dataset.status === state;
                button.classList.toggle("is-active", selected);
                button.setAttribute("aria-pressed", String(selected));
            });
        });
        root.querySelectorAll("[data-hs-count]").forEach(function (el) {
            el.textContent = totals[el.dataset.hsCount];
        });
        const percent = cards.length ? Math.round(totals.completed / cards.length * 100) : 0;
        progressPercent.textContent = percent + "%";
        progressDetail.textContent = labels[language].progressDetail(totals.completed, cards.length);
        progressRing.setAttribute("stroke-dashoffset", String(100 - percent));
        warning.hidden = !storageError;
        statusFilterButtons.forEach(function (button) {
            const selected = button.dataset.statusFilter === activeStatus;
            button.classList.toggle("is-active", selected);
            button.setAttribute("aria-pressed", String(selected));
        });
    }

    function restoreTracker() {
        storageError = false;
        cards.forEach(function (card) { card.dataset.status = loadStatus(card); });
        translatePage();
        refreshTracker();
        applyFilters();
    }

    function initTracker() {
        cards.forEach(function (card) {
            const controls = card.querySelector(".hs-status-control");
            if (!controls) return;
            controls.hidden = false;
            controls.addEventListener("click", function (event) {
                const button = event.target.closest(".hs-status-option");
                if (!button || !controls.contains(button)) return;
                const state = button.dataset.status;
                if (!statusValues.includes(state)) return;
                try {
                    const key = storagePrefix + card.dataset.homeworkId;
                    if (state === "pending") localStorage.removeItem(key);
                    else localStorage.setItem(key, state);
                    restoreTracker();
                } catch (_) {
                    storageError = true;
                    refreshTracker();
                }
            });
        });
        statusFilterButtons.forEach(function (button) {
            button.addEventListener("click", function () {
                const next = button.dataset.statusFilter;
                activeStatus = button.classList.contains("hs-status-count") && activeStatus === next ? "all" : next;
                refreshTracker();
                applyFilters();
            });
        });
        if (statusFilters) statusFilters.hidden = false;
        tracker.hidden = false;
        restoreTracker();
        window.addEventListener("storage", function (event) {
            if (!event.key || event.key === "pjmc_language" || event.key === "studentLoginLanguage" || event.key.startsWith(storagePrefix)) restoreTracker();
        });
        window.addEventListener("focus", restoreTracker);
        document.addEventListener("visibilitychange", function () {
            if (!document.hidden) restoreTracker();
        });
    }

    const reducedMotion = window.matchMedia(

        "(prefers-reduced-motion: reduce)"
    );

    /* ================================================
       NORMALIZE SEARCH
    ================================================ */

    function normalize(value) {

        return String(value || "")

            .normalize("NFKC")

            .toLocaleLowerCase()

            .trim();
    }

    /* ================================================
       LOCAL SEARCH INDEX

       No AJAX or additional server request.
    ================================================ */

    const searchIndex = cards.map(function (card) {

        return {

            element: card,

            text: normalize(card.dataset.search),

            type: card.dataset.type

        };
    });

    /* ================================================
       APPLY SEARCH AND FILTER
    ================================================ */

    function applyFilters() {

        if (!cards.length) {
            return;
        }

        const query = searchInput

            ? normalize(searchInput.value)

            : "";

        const words = query

            ? query.split(/\s+/)

            : [];

        let visibleCount = 0;

        searchIndex.forEach(function (item) {

            const matchesSearch = words.every(

                function (word) {

                    return item.text.includes(word);
                }
            );

            const matchesType =

                activeFilter === "all" ||

                item.type === activeFilter;

            const visible =

                matchesSearch && matchesType &&
                (activeStatus === "all" || item.element.dataset.status === activeStatus);

            item.element.hidden = !visible;

            if (visible) {

                visibleCount++;
            }
        });

        if (resultCount) {

            resultCount.textContent =

                visibleCount +

                (
                    " " + labels[language][visibleCount === 1 ? "assignment" : "assignmentPlural"]
                );
        }

        if (emptyState) {

            emptyState.hidden =
                visibleCount !== 0;
        }

        if (searchInput && clearButton) {

            clearButton.hidden =

                searchInput.value.length === 0;
        }
    }

    /* ================================================
       SEARCH EVENTS
    ================================================ */

    if (searchBox && searchInput) {

        searchBox.hidden = false;

        searchInput.addEventListener(

            "input",

            applyFilters
        );

        searchInput.addEventListener(

            "keydown",

            function (event) {

                if (event.key === "Escape") {

                    searchInput.value = "";

                    applyFilters();
                }

                if (event.key === "Enter") {

                    event.preventDefault();

                    searchInput.blur();
                }
            }
        );

        if (clearButton) {

            clearButton.addEventListener(

                "click",

                function () {

                    searchInput.value = "";

                    applyFilters();

                    searchInput.focus();
                }
            );
        }
    }

    /* ================================================
       PDF / TEXT FILTER EVENTS
    ================================================ */

    if (filterBar) {

        filterBar.hidden = false;

        filterButtons.forEach(function (button) {

            button.addEventListener(

                "click",

                function () {

                    activeFilter =
                        button.dataset.filter;

                    filterButtons.forEach(

                        function (item) {

                            const selected =
                                item === button;

                            item.classList.toggle(

                                "is-active",

                                selected
                            );

                            item.setAttribute(

                                "aria-pressed",

                                String(selected)
                            );
                        }
                    );

                    applyFilters();
                }
            );
        });
    }

    /* ================================================
       LIGHT TOUCH RIPPLE

       Navigation is not intercepted.
    ================================================ */

    root.querySelectorAll(

        ".hs-ripple-target"

    ).forEach(function (target) {

        target.addEventListener(

            "pointerdown",

            function (event) {

                if (

                    reducedMotion.matches ||

                    !event.isPrimary ||

                    (
                        event.pointerType === "mouse" &&
                        event.button !== 0
                    )

                ) {

                    return;
                }

                const rect =
                    target.getBoundingClientRect();

                const ripple =
                    document.createElement("span");

                ripple.className = "hs-ripple";

                ripple.setAttribute(
                    "aria-hidden",
                    "true"
                );

                ripple.style.left =

                    (
                        event.clientX - rect.left
                    ) + "px";

                ripple.style.top =

                    (
                        event.clientY - rect.top
                    ) + "px";

                target.appendChild(ripple);

                ripple.addEventListener(

                    "animationend",

                    function () {

                        ripple.remove();
                    },

                    {
                        once:true
                    }
                );

                setTimeout(function () {

                    ripple.remove();

                }, 650);
            },

            {
                passive:true
            }
        );
    });

    /* ================================================
       RESTORE AFTER BACK NAVIGATION
    ================================================ */

    window.addEventListener(

        "pageshow",

        function () {

            root.querySelectorAll(

                ".hs-ripple"

            ).forEach(function (ripple) {

                ripple.remove();
            });

            restoreTracker();
        }
    );

    initTracker();

})();

</script>

<!-- ==================================================
     EXISTING COMMON BOTTOM NAVIGATION
=================================================== -->

<?php

require_once __DIR__ . '/../bottom_nav.php';

?>

</body>
</html>
