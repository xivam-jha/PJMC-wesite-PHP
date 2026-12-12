<?php

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);

/*
=========================================================
PJMC STUDENT ERP
Premium Digital Homework Diary

File: student/homework/index.php
=========================================================
*/

/* =====================================================
   STUDENT SESSION
===================================================== */

if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
    session_start();
}

if (!isset($_SESSION['student_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once("../../config.php");

$studentId = (int) $_SESSION['student_id'];

/* =====================================================
   STUDENT DETAILS
===================================================== */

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

$studentName = (string)$student['student_name'];

/* =====================================================
   HTML ESCAPE
===================================================== */

function pjmcHomeworkEscape($value) {

    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/* =====================================================
   SUBJECT NOTEBOOK CONFIGURATION
===================================================== */

$subjects = [

    "Mathematics" => [

        "color" => "#3269d2",
        "light" => "#80aaff",
        "dark"  => "#17418d",

        "icon"  => "mathematics",

        "formula" => "a² + b² = c²",

        "message" => "Learn. Think. Solve.",

        "search" => "गणित maths math"
    ],

    "Science" => [

        "color" => "#168b78",
        "light" => "#72d5b9",
        "dark"  => "#075e51",

        "icon"  => "science",

        "formula" => "F = ma",

        "message" => "Observe. Discover. Learn.",

        "search" => "विज्ञान science"
    ],

    "Social Science" => [

        "color" => "#537ca8",
        "light" => "#9abfdf",
        "dark"  => "#315477",

        "icon"  => "social",

        "formula" => "Our World",

        "message" => "Understand the world.",

        "search" => "सामाजिक विज्ञान समाज sst social"
    ],

    "Other" => [

        "color" => "#9365c8",
        "light" => "#c5a0ee",
        "dark"  => "#633a9a",

        "icon"  => "other",

        "formula" => "Keep Learning",

        "message" => "Small steps, great results.",

        "search" => "अन्य other"
    ]
];

/* =====================================================
   SUBJECT SVG ARTWORK
===================================================== */

function pjmcHomeworkArtwork($type) {

    $artworks = [

        "mathematics" => '

            <g fill="currentColor"
               stroke="none"
               font-family="Georgia,serif"
               font-size="30"
               font-weight="bold"
               text-anchor="middle">

                <text x="29" y="40">π</text>
                <text x="72" y="40">√</text>
                <text x="29" y="78">+</text>
                <text x="72" y="78">×</text>

            </g>

            <path d="M50 12 V88 M12 49 H88"
                  opacity=".28"
                  stroke-width="1"/>

        ',

        "science" => '

            <path d="M34 13 H66
                     M40 13 V39
                     L20 76
                     Q14 89 29 90
                     H71
                     Q86 89 80 76
                     L60 39 V13"/>

            <path d="M29 61 H71"/>

            <circle cx="40" cy="71" r="4"/>
            <circle cx="60" cy="79" r="4"/>
            <circle cx="52" cy="54" r="3"/>

            <circle cx="49" cy="26" r="3"/>

        ',

        "social" => '

            <circle cx="50" cy="50" r="35"/>

            <ellipse cx="50" cy="50"
                     rx="17" ry="35"/>

            <path d="M15 50 H85
                     M23 29 H77
                     M23 71 H77
                     M50 15 V85"/>

        ',

        "other" => '

            <rect x="17"
                  y="13"
                  width="59"
                  height="74"
                  rx="6"/>

            <path d="M29 31 H63
                     M29 43 H63
                     M29 55 H53
                     M29 67 H45"/>

            <path d="M52 72
                     L78 46
                     L89 57
                     L63 83
                     L48 87 Z"/>

            <path d="M72 52 L83 63"/>

        '
    ];

    return '

        <svg
            viewBox="0 0 100 100"
            fill="none"
            stroke="currentColor"
            stroke-width="3"
            stroke-linecap="round"
            stroke-linejoin="round"
            aria-hidden="true"
            focusable="false"
        >

            ' . ($artworks[$type] ?? '') . '

        </svg>
    ';
}

/* =====================================================
   TOTAL HOMEWORK AND SUBJECT COUNTS

   Existing multiple-class support preserved.

   Example:
   homework.class = 8,9,10
   Student class = 8
===================================================== */

$subjectNames = array_keys($subjects);

$countParts = [
    "COUNT(*) AS total_homework"
];

foreach ($subjectNames as $index => $subject) {

    $countParts[] = "

        COUNT(
            CASE
                WHEN subject = ?
                THEN 1
            END
        ) AS subject_" . $index;
}

$countSql = "

    SELECT " . implode(", ", $countParts) . "

    FROM homework

    WHERE FIND_IN_SET(

        ?,

        REPLACE(
            TRIM(class),
            ' ',
            ''
        )

    ) > 0
";

$countStmt = $conn->prepare($countSql);

$countParams = $subjectNames;

$countParams[] = $class;

$countStmt->execute($countParams);

$countRow = $countStmt->fetch(PDO::FETCH_ASSOC);

$totalHomework = (int)(
    $countRow['total_homework'] ?? 0
);

$homeworkCounts = [];

$availableSubjects = 0;

foreach ($subjectNames as $index => $subject) {

    $total = (int)(
        $countRow['subject_' . $index] ?? 0
    );

    $homeworkCounts[$subject] = $total;

    if ($total > 0) {
        $availableSubjects++;
    }
}

$totalSubjects = count($subjects);

?>

<!DOCTYPE html>

<html lang="hi">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width,initial-scale=1,viewport-fit=cover"
>

<meta name="theme-color" content="#edf1f7">

<title>Homework | PJMC</title>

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
   PJMC HOMEWORK THEME
===================================================== */

body {

    margin:0;

    background:#edf1f7;

    font-family:
        system-ui,
        -apple-system,
        "Segoe UI",
        Arial,
        sans-serif;

    -webkit-tap-highlight-color:transparent;
}

#pjmcHomeworkDiary {

    --hw-background:#edf1f7;
    --hw-surface:#f4f7fc;
    --hw-text:#26374e;
    --hw-muted:#65758b;
    --hw-blue:#3269d2;

    --hw-shadow:
        7px 7px 17px rgba(158,173,194,.32),
        -7px -7px 17px rgba(255,255,255,.94);

    --hw-inset:
        inset 3px 3px 7px #dbe3ef,
        inset -3px -3px 7px #ffffff;

    min-height:100vh;

    color:var(--hw-text);

    padding-bottom:
        calc(105px + env(safe-area-inset-bottom,0px));
}

#pjmcHomeworkDiary * {

    box-sizing:border-box;
}

#pjmcHomeworkDiary [hidden] {

    display:none!important;
}

/* =====================================================
   STICKY HEADER
===================================================== */

.hw-header {

    position:sticky;

    top:0;

    z-index:90;

    background:rgba(237,241,247,.95);

    backdrop-filter:blur(18px);

    -webkit-backdrop-filter:blur(18px);

    border-bottom:1px solid #fff;
}

.hw-header-inner {

    display:flex;

    align-items:center;

    gap:14px;

    max-width:1200px;

    margin:auto;

    padding:15px 22px;
}

.hw-back,
.hw-header-icon {

    display:grid;

    place-items:center;

    width:46px;

    height:46px;

    flex-shrink:0;

    border-radius:15px;

    background:var(--hw-surface);

    color:var(--hw-blue);

    border:1px solid #fff;

    box-shadow:var(--hw-shadow);

    text-decoration:none;
}

.hw-back:active {

    transform:scale(.94);

    box-shadow:var(--hw-inset);
}

.hw-header-info {

    flex:1;

    min-width:0;
}

.hw-header-title {

    margin:0;

    font-size:24px;

    font-weight:800;

    letter-spacing:-.5px;
}

.hw-student {

    color:var(--hw-muted);

    font-size:12px;

    margin-top:4px;

    overflow-wrap:anywhere;
}

/* =====================================================
   MAIN CONTAINER
===================================================== */

.hw-container {

    max-width:1200px;

    margin:auto;

    padding:24px 22px;
}

/* =====================================================
   PREMIUM HOMEWORK SUMMARY
===================================================== */

.hw-summary {

    position:relative;

    display:flex;

    align-items:center;

    gap:20px;

    padding:25px;

    margin-bottom:25px;

    border-radius:28px;

    border:1px solid #fff;

    background:

        radial-gradient(
            ellipse at 90% 35%,
            rgba(128,170,255,.16),
            transparent 65%
        ),

        linear-gradient(
            145deg,
            #fafcff,
            #e8eef7
        );

    box-shadow:var(--hw-shadow);

    overflow:hidden;
}

.hw-summary-info {

    flex:1;

    min-width:0;
}

.hw-summary-label {

    font-size:14px;

    font-weight:600;

    color:var(--hw-muted);
}

.hw-total {

    font-size:48px;

    font-weight:850;

    line-height:1.2;

    margin-top:5px;

    color:#285ebc;

    font-variant-numeric:tabular-nums;
}

.hw-summary-meta {

    display:flex;

    flex-wrap:wrap;

    gap:7px;

    margin-top:10px;

    font-size:12px;

    color:var(--hw-muted);
}

.hw-summary-meta i {

    color:var(--hw-blue);
}

.hw-summary-art {

    width:160px;

    flex-shrink:0;
}

.hw-summary-art svg {

    display:block;

    width:100%;

    height:auto;
}

/* =====================================================
   RECENTLY OPENED
===================================================== */

.hw-recent-section {

    margin-bottom:24px;
}

.hw-small-heading {

    font-size:15px;

    font-weight:750;

    margin:0 0 12px;
}

.hw-recent-card {

    display:flex;

    align-items:center;

    gap:13px;

    min-width:0;

    padding:13px;

    border-radius:20px;

    border:1px solid #fff;

    background:var(--hw-surface);

    color:var(--hw-text);

    box-shadow:var(--hw-shadow);

    text-decoration:none;
}

.hw-recent-icon {

    width:44px;

    height:52px;

    flex-shrink:0;

    display:grid;

    place-items:center;

    border-radius:5px 9px 9px 5px;

    color:#fff;

    background:#3269d2;

    box-shadow:
        inset 5px 0 rgba(0,0,0,.13),
        4px 4px 8px rgba(0,0,0,.12);
}

.hw-recent-info {

    flex:1;

    min-width:0;
}

.hw-recent-title {

    font-size:15px;

    font-weight:750;

    overflow-wrap:anywhere;
}

.hw-recent-count {

    font-size:12px;

    color:var(--hw-muted);

    margin-top:4px;
}

.hw-recent-arrow {

    display:grid;

    place-items:center;

    width:35px;

    height:35px;

    border-radius:11px;

    background:#e5ecf8;

    color:var(--hw-blue);
}

/* =====================================================
   COMPACT SUBJECT SEARCH
===================================================== */

.hw-search {

    display:flex;

    align-items:center;

    gap:11px;

    height:50px;

    padding:0 15px;

    margin-bottom:23px;

    border-radius:16px;

    background:#e9eef6;

    border:1px solid #fff;

    box-shadow:var(--hw-inset);

    color:#74859d;
}

.hw-search:focus-within {

    border-color:#98b9ee;
}

.hw-search input {

    flex:1;

    min-width:0;

    height:100%;

    border:0;

    outline:0;

    background:transparent;

    color:var(--hw-text);

    font-size:14px;
}

.hw-search input::-webkit-search-cancel-button {

    display:none;
}

.hw-clear {

    width:30px;

    height:30px;

    border:0;

    border-radius:10px;

    background:#dce5f1;

    color:#52647c;

    cursor:pointer;
}

/* =====================================================
   SUBJECT SECTION
===================================================== */

.hw-section-heading {

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:10px;

    margin-bottom:18px;
}

.hw-section-title {

    margin:0;

    font-size:21px;

    font-weight:800;
}

.hw-section-count {

    color:var(--hw-muted);

    font-size:12px;
}

/* =====================================================
   HOMEWORK NOTEBOOK GRID
===================================================== */

.hw-grid {

    display:grid;

    grid-template-columns:
        repeat(4,minmax(0,1fr));

    gap:22px;

    align-items:stretch;
}

/* =====================================================
   SUBJECT CARD
===================================================== */

.hw-subject {

    position:relative;

    isolation:isolate;

    display:flex;

    flex-direction:column;

    min-width:0;

    padding:15px;

    border:1px solid #fff;

    border-radius:25px;

    background:

        linear-gradient(
            145deg,
            #fafcff,
            #edf2f8
        );

    color:var(--hw-text);

    text-decoration:none;

    box-shadow:var(--hw-shadow);

    cursor:pointer;

    touch-action:manipulation;

    transition:
        transform .22s ease,
        box-shadow .22s ease;

    overflow:hidden;
}

.hw-subject:active {

    transform:scale(.98);
}

/* =====================================================
   NOTEBOOK SCENE
===================================================== */

.hw-notebook-scene {

    position:relative;

    display:flex;

    align-items:center;

    justify-content:center;

    height:190px;

    margin-bottom:10px;

    perspective:900px;

    border-radius:17px;

    background:

        radial-gradient(
            ellipse at center,
            var(--book-glow),
            transparent 73%
        );
}

.hw-notebook-scene::after {

    content:"";

    position:absolute;

    left:50%;

    bottom:12px;

    width:95px;

    height:13px;

    border-radius:50%;

    background:var(--book-dark);

    opacity:.15;

    filter:blur(6px);

    transform:translateX(-50%);

    z-index:-1;
}

/* =====================================================
   REALISTIC NOTEBOOK STRUCTURE
===================================================== */

.hw-notebook {

    position:relative;

    width:111px;

    height:151px;

    flex-shrink:0;

    transform-style:preserve-3d;

    transform:rotate(-6deg);

    transition:
        transform .34s cubic-bezier(.2,.75,.3,1);
}

/* BACK COVER */

.hw-notebook-back {

    position:absolute;

    inset:5px -5px -5px 1px;

    border-radius:5px 11px 11px 5px;

    background:var(--book-dark);

    box-shadow:
        6px 8px 12px rgba(25,40,65,.20);
}

/* PAPER EDGES */

.hw-notebook-pages {

    position:absolute;

    inset:4px -2px -2px 4px;

    border-radius:4px 8px 8px 4px;

    background:

        repeating-linear-gradient(
            0deg,
            #d2d4d9 0,
            #d2d4d9 1px,
            #fffdf6 1px,
            #fffdf6 3px
        );

    border-right:1px solid #d9d5cc;
}

/* =====================================================
   REAL NOTEBOOK INSIDE PAPER
===================================================== */

.hw-notebook-paper {

    position:absolute;

    inset:3px 0 0 3px;

    display:flex;

    flex-direction:column;

    align-items:center;

    justify-content:center;

    gap:5px;

    padding:10px 6px 8px 14px;

    overflow:hidden;

    border-radius:4px 8px 8px 4px;

    background:

        repeating-linear-gradient(
            180deg,
            transparent 0,
            transparent 14px,
            rgba(147,174,208,.42) 14px,
            rgba(147,174,208,.42) 15px
        ),

        linear-gradient(
            90deg,
            #e5dfd1,
            #fffdf5 16%,
            #fbf8ee
        );

    box-shadow:
        inset 4px 0 7px rgba(50,40,20,.08);
}

/* NOTEBOOK RED MARGIN */

.hw-notebook-paper::before {

    content:"";

    position:absolute;

    top:0;

    bottom:0;

    left:10px;

    width:1px;

    background:rgba(203,98,108,.55);
}

/* PAGE WATERMARK */

.hw-notebook-paper::after {

    content:"PJMC";

    position:absolute;

    top:50%;

    left:50%;

    font:700 24px Georgia,serif;

    color:var(--book-color);

    opacity:.035;

    transform:
        translate(-50%,-50%)
        rotate(-30deg);

    pointer-events:none;
}

/* =====================================================
   PAWAN JHA MATHEMATICS BRANDING
===================================================== */

.hw-page-brand {

    position:relative;

    font-family:
        Georgia,
        "Times New Roman",
        serif;

    font-size:12px;

    font-weight:bold;

    font-style:italic;

    color:#34445d;

    white-space:nowrap;
}

.hw-page-brand-small {

    color:#917a4b;

    font-size:5.5px;

    font-weight:700;

    letter-spacing:1px;

    text-align:center;
}

.hw-page-divider {

    width:75%;

    height:1px;

    background:

        linear-gradient(
            90deg,
            transparent,
            #b69c65,
            transparent
        );

    flex-shrink:0;
}

.hw-page-heading {

    color:var(--book-dark);

    font:700 10px Georgia,serif;

    text-align:center;
}

/* STUDENT NAME AND CLASS */

.hw-page-student {

    width:100%;

    color:#53647c;

    font-size:6.5px;

    line-height:1.45;

    text-align:center;
}

.hw-page-student-name {

    display:block;

    max-width:100%;

    overflow:hidden;

    text-overflow:ellipsis;

    white-space:nowrap;

    font-weight:700;
}

/* SUBJECT FORMULA */

.hw-page-formula {

    color:var(--book-dark);

    font-family:Georgia,serif;

    font-size:12px;

    font-style:italic;

    font-weight:600;

    line-height:1.2;

    text-align:center;
}

.hw-page-message {

    color:#65758b;

    font-family:Georgia,serif;

    font-size:7px;

    font-style:italic;

    line-height:1.3;

    text-align:center;
}

.hw-page-footer {

    color:#967f50;

    font:700 6px Georgia,serif;

    letter-spacing:2px;
}

/* =====================================================
   MOVING NOTEBOOK COVER
===================================================== */

.hw-notebook-cover {

    position:absolute;

    inset:0;

    border-radius:5px 10px 10px 5px;

    transform-origin:left center;

    transform-style:preserve-3d;

    transition:
        transform .34s cubic-bezier(.2,.75,.25,1);
}

.hw-cover-front,
.hw-cover-inside {

    position:absolute;

    inset:0;

    border-radius:inherit;

    backface-visibility:hidden;

    -webkit-backface-visibility:hidden;
}

/* =====================================================
   GLOSSY FRONT COVER
===================================================== */

.hw-cover-front {

    display:flex;

    flex-direction:column;

    align-items:center;

    justify-content:center;

    gap:7px;

    overflow:hidden;

    padding:9px 8px 9px 13px;

    color:#fff;

    background:

        linear-gradient(
            125deg,
            var(--book-light),
            var(--book-color) 48%,
            var(--book-dark)
        );

    box-shadow:

        inset 1px 2px 3px rgba(255,255,255,.55),

        inset -2px -2px 4px rgba(0,0,0,.12);
}

/* COVER SHINE */

.hw-cover-front::before {

    content:"";

    position:absolute;

    top:0;

    left:0;

    width:100%;

    height:50%;

    background:

        linear-gradient(
            145deg,
            rgba(255,255,255,.17),
            transparent
        );

    pointer-events:none;
}

/* COVER BORDER */

.hw-cover-front::after {

    content:"";

    position:absolute;

    inset:9px 8px 9px 14px;

    border:1px solid rgba(255,255,255,.38);

    border-radius:4px;

    pointer-events:none;
}

/* HOMEWORK LABEL */

.hw-cover-heading {

    position:relative;

    z-index:1;

    padding:5px 7px;

    border-radius:4px;

    background:rgba(255,255,255,.92);

    color:var(--book-dark);

    font-size:8px;

    font-weight:800;

    letter-spacing:.7px;
}

/* SUBJECT SYMBOL */

.hw-cover-art {

    position:relative;

    z-index:1;

    width:58px;

    height:58px;

    color:#fff;

    filter:
        drop-shadow(0 2px 2px rgba(0,0,0,.14));
}

.hw-cover-art svg {

    display:block;

    width:100%;

    height:100%;
}

.hw-cover-subject {

    width:100%;

    text-align:center;

    font-size:8px;

    font-weight:700;

    letter-spacing:.5px;

    line-height:1.3;

    text-transform:uppercase;

    overflow-wrap:anywhere;
}

.hw-cover-brand {

    font-family:Georgia,serif;

    font-size:7px;

    letter-spacing:2px;

    font-weight:700;

    color:rgba(255,255,255,.9);
}

/* =====================================================
   INSIDE COVER
===================================================== */

.hw-cover-inside {

    display:flex;

    flex-direction:column;

    align-items:center;

    justify-content:center;

    gap:7px;

    transform:rotateY(180deg);

    color:#f7e3ae;

    background:

        linear-gradient(
            130deg,
            var(--book-dark),
            var(--book-color),
            var(--book-dark)
        );

    border:1px solid rgba(255,255,255,.25);
}

.hw-cover-inside::before {

    content:"";

    position:absolute;

    inset:9px;

    border:1px solid rgba(250,225,160,.36);

    border-radius:5px;
}

.hw-inside-monogram {

    display:grid;

    place-items:center;

    width:31px;

    height:31px;

    border-radius:50%;

    border:1px solid #ead19b;

    font:20px Georgia,serif;
}

.hw-inside-brand {

    font-size:9px;

    font-weight:700;

    letter-spacing:2px;
}

/* =====================================================
   REALISTIC METALLIC SPIRAL RINGS
===================================================== */

.hw-spirals {

    position:absolute;

    left:-8px;

    top:10px;

    bottom:10px;

    width:20px;

    display:flex;

    flex-direction:column;

    justify-content:space-between;

    pointer-events:none;

    transform:translateZ(5px);
}

.hw-ring {

    position:relative;

    width:19px;

    height:10px;

    border:3px solid #7b8b9f;

    border-top-color:#e0e7ef;

    border-left-color:#aebccc;

    border-right-color:#64758b;

    border-radius:50%;

    box-shadow:

        0 1px 2px rgba(35,45,65,.22),

        inset 0 1px 1px rgba(255,255,255,.65);
}

/* =====================================================
   NOTEBOOK OPENING ANIMATION

   No continuous background animation.
===================================================== */

.hw-subject.is-opening {

    z-index:5;
}

.hw-subject.is-opening .hw-notebook {

    transform:
        translateX(26%)
        rotate(0deg)
        scale(.76);
}

.hw-subject.is-opening .hw-notebook-cover {

    transform:rotateY(-155deg);
}

/* =====================================================
   SUBJECT DETAILS
===================================================== */

.hw-subject-info {

    display:flex;

    flex-direction:column;

    flex:1;

    min-width:0;

    padding:4px 2px 2px;
}

.hw-subject-title {

    font-size:17px;

    font-weight:750;

    line-height:1.4;

    margin:0;

    overflow-wrap:anywhere;
}

.hw-subject-bottom {

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:8px;

    margin-top:auto;

    padding-top:10px;
}

/* REAL HOMEWORK COUNT */

.hw-subject-count {

    display:flex;

    align-items:center;

    flex-wrap:wrap;

    gap:5px;

    font-size:12px;

    font-weight:650;

    color:var(--book-dark);
}

.hw-availability-dot {

    width:6px;

    height:6px;

    flex-shrink:0;

    border-radius:50%;

    background:#b1bdce;
}

.hw-subject.has-homework
.hw-availability-dot {

    background:#26966d;
}

.hw-subject:not(.has-homework)
.hw-subject-count {

    color:var(--hw-muted);
}

/* OPEN SUBJECT ARROW */

.hw-open-arrow {

    display:grid;

    place-items:center;

    width:34px;

    height:34px;

    flex-shrink:0;

    border-radius:11px;

    background:var(--book-glow);

    color:var(--book-dark);

    border:1px solid #fff;

    transition:
        background .2s,
        color .2s;
}

.hw-subject.is-opening .hw-open-arrow {

    background:var(--book-dark);

    color:#fff;
}

/* =====================================================
   DESKTOP HOVER
===================================================== */

@media (hover:hover) and (pointer:fine) {

    .hw-subject:hover {

        color:var(--hw-text);

        transform:translateY(-4px);

        box-shadow:

            10px 12px 24px rgba(158,173,194,.36),

            -6px -6px 15px #fff;
    }

    .hw-subject:hover:not(.is-opening)
    .hw-notebook {

        transform:
            translateY(-4px)
            rotate(-3deg);
    }

    .hw-subject:hover .hw-open-arrow {

        background:var(--book-dark);

        color:#fff;
    }
}

/* =====================================================
   SEARCH EMPTY STATE
===================================================== */

.hw-empty {

    grid-column:1/-1;

    text-align:center;

    padding:35px 20px;

    border-radius:24px;

    border:1px solid #fff;

    background:var(--hw-surface);

    box-shadow:var(--hw-shadow);
}

.hw-empty-icon {

    display:grid;

    place-items:center;

    width:68px;

    height:68px;

    margin:0 auto 17px;

    border-radius:21px;

    background:#e9eff8;

    color:#7793bf;

    font-size:26px;

    box-shadow:var(--hw-inset);
}

.hw-empty h3 {

    font-size:17px;

    margin:0;
}

/* =====================================================
   STUDY MESSAGE
===================================================== */

.hw-message {

    position:relative;

    text-align:center;

    padding:24px 20px;

    margin-top:27px;

    border-radius:23px;

    border:1px solid #fff;

    background:

        linear-gradient(
            145deg,
            #fafcff,
            #e9eef7
        );

    box-shadow:var(--hw-shadow);
}

.hw-message-quote {

    font-size:15px;

    font-weight:600;

    line-height:1.7;

    color:#3e587f;
}

.hw-message-line {

    width:55px;

    height:1px;

    margin:12px auto;

    background:

        linear-gradient(
            90deg,
            transparent,
            #b99e67,
            transparent
        );
}

.hw-message-brand {

    color:#415674;

    font-family:Georgia,serif;

    font-style:italic;

    font-size:15px;

    font-weight:700;
}

.hw-message-brand small {

    display:block;

    margin-top:3px;

    font-family:Arial,sans-serif;

    font-size:8px;

    font-style:normal;

    font-weight:600;

    letter-spacing:2px;

    color:#87734e;
}

/* =====================================================
   SMOOTH PAGE ENTRY
===================================================== */

@keyframes hwEnter {

    from {

        opacity:0;

        transform:translateY(6px);
    }

    to {

        opacity:1;

        transform:translateY(0);
    }
}

.hw-summary,
.hw-grid {

    animation:hwEnter .26s ease-out both;
}

/* =====================================================
   TABLET RESPONSIVE
===================================================== */

@media(max-width:950px) {

    .hw-grid {

        grid-template-columns:
            repeat(2,minmax(0,1fr));

        gap:18px;
    }
}

/* =====================================================
   MOBILE RESPONSIVE
===================================================== */

@media(max-width:650px) {

    .hw-header-inner {

        padding:12px 14px;

        gap:10px;
    }

    .hw-header-title {

        font-size:21px;
    }

    .hw-student {

        font-size:11px;
    }

    .hw-back,
    .hw-header-icon {

        width:42px;

        height:42px;

        border-radius:14px;
    }

    .hw-container {

        padding:19px 13px;
    }

    .hw-summary {

        padding:18px 14px;

        gap:8px;

        border-radius:23px;

        margin-bottom:22px;
    }

    .hw-summary-label {

        font-size:12px;
    }

    .hw-total {

        font-size:40px;
    }

    .hw-summary-meta {

        font-size:10px;

        gap:5px;
    }

    .hw-summary-art {

        width:115px;
    }

    .hw-search {

        height:47px;

        margin-bottom:20px;
    }

    .hw-section-title {

        font-size:19px;
    }

    .hw-grid {

        grid-template-columns:
            repeat(2,minmax(0,1fr));

        gap:14px;
    }

    .hw-subject {

        padding:10px;

        border-radius:20px;
    }

    .hw-notebook-scene {

        height:153px;

        margin-bottom:8px;

        border-radius:13px;
    }

    .hw-notebook {

        width:91px;

        height:124px;
    }

    .hw-cover-front {

        gap:5px;

        padding:7px 7px 7px 11px;
    }

    .hw-cover-heading {

        font-size:6.5px;

        padding:4px 6px;
    }

    .hw-cover-art {

        width:46px;

        height:46px;
    }

    .hw-cover-subject {

        font-size:7px;

        letter-spacing:.2px;
    }

    .hw-cover-brand {

        font-size:6px;
    }

    .hw-spirals {

        left:-7px;

        top:9px;

        bottom:9px;

        width:17px;
    }

    .hw-ring {

        width:17px;

        height:8px;

        border-width:2.5px;
    }

    .hw-notebook-paper {

        padding:6px 3px 6px 10px;

        gap:3px;
    }

    .hw-notebook-paper::before {

        left:7px;
    }

    .hw-page-brand {

        font-size:10px;
    }

    .hw-page-brand-small {

        font-size:4.5px;

        letter-spacing:.5px;
    }

    .hw-page-heading {

        font-size:8px;
    }

    .hw-page-student {

        font-size:5.8px;
    }

    .hw-page-formula {

        font-size:10px;
    }

    .hw-page-message {

        font-size:6px;
    }

    .hw-page-footer {

        font-size:5px;
    }

    .hw-subject-title {

        font-size:14px;
    }

    .hw-subject-count {

        font-size:10px;

        gap:4px;
    }

    .hw-open-arrow {

        width:28px;

        height:28px;

        border-radius:9px;

        font-size:11px;
    }

    .hw-message {

        padding:20px 14px;
    }

    .hw-message-quote {

        font-size:13px;
    }
}

/* =====================================================
   EXTRA SMALL MOBILE
===================================================== */

@media(max-width:340px) {

    .hw-container {

        padding-left:9px;

        padding-right:9px;
    }

    .hw-grid {

        gap:10px;
    }

    .hw-subject {

        padding:8px;
    }

    .hw-notebook-scene {

        height:135px;
    }

    .hw-notebook {

        width:82px;

        height:112px;
    }

    .hw-cover-art {

        width:39px;

        height:39px;
    }

    .hw-subject-title {

        font-size:12px;
    }

    .hw-subject-count {

        font-size:9px;
    }

    .hw-header-icon {

        display:none;
    }

    .hw-summary-art {

        width:95px;
    }

    .hw-page-brand {

        font-size:9px;
    }
}

/* =====================================================
   ACCESSIBILITY
===================================================== */

#pjmcHomeworkDiary a:focus-visible,
#pjmcHomeworkDiary button:focus-visible {

    outline:2px solid #3269d2;

    outline-offset:4px;
}

@media(prefers-reduced-motion:reduce) {

    #pjmcHomeworkDiary * {

        animation:none!important;

        transition:none!important;
    }
}

</style>

</head>

<body>

<main id="pjmcHomeworkDiary">

    <!-- =============================================
         STICKY HEADER
    ============================================== -->

    <header class="hw-header">

        <div class="hw-header-inner">

            <a

                href="/student/dashboard.php"

                class="hw-back"

                aria-label="Back to Dashboard"
            >

                <i class="fa-solid fa-arrow-left"></i>

            </a>

            <div class="hw-header-info">

                <h1 class="hw-header-title">

                    Homework

                </h1>

                <div class="hw-student">

                    <?= pjmcHomeworkEscape(
                        $studentName
                    ) ?>

                    ·

                    Class <?= pjmcHomeworkEscape(
                        $class
                    ) ?>

                </div>

            </div>

            <div

                class="hw-header-icon"

                aria-hidden="true"
            >

                <i class="fa-solid fa-book-open"></i>

            </div>

        </div>

    </header>

    <div class="hw-container">

        <!-- =========================================
             PREMIUM HOMEWORK SUMMARY
        ========================================== -->

        <section class="hw-summary">

            <div class="hw-summary-info">

                <div class="hw-summary-label">

                    उपलब्ध होमवर्क

                </div>

                <div class="hw-total">

                    <?= $totalHomework ?>

                </div>

                <div class="hw-summary-meta">

                    <span>

                        <i class="fa-solid fa-book"></i>

                        <?= $totalSubjects ?> Subjects

                    </span>

                    <span aria-hidden="true">·</span>

                    <span>

                        <?= $availableSubjects ?>

                        Available

                    </span>

                </div>

            </div>

            <!-- PREMIUM DIARY ILLUSTRATION -->

            <div

                class="hw-summary-art"

                aria-hidden="true"
            >

                <svg viewBox="0 0 160 155">

                    <defs>

                        <linearGradient
                            id="hwHeroCover"
                            x1="0%"
                            y1="0%"
                            x2="100%"
                            y2="100%"
                        >

                            <stop stop-color="#85adf4"/>

                            <stop
                                offset=".5"
                                stop-color="#3269d2"
                            />

                            <stop
                                offset="1"
                                stop-color="#17418d"
                            />

                        </linearGradient>

                        <linearGradient
                            id="hwHeroPaper"
                            x1="0%"
                            y1="0%"
                            x2="100%"
                            y2="100%"
                        >

                            <stop stop-color="#fffef8"/>

                            <stop
                                offset="1"
                                stop-color="#eee8da"
                            />

                        </linearGradient>

                    </defs>

                    <!-- SHADOW -->

                    <ellipse

                        cx="80"
                        cy="143"

                        rx="58"
                        ry="7"

                        fill="#45638f"

                        opacity=".15"
                    />

                    <g transform="rotate(-8 80 76)">

                        <!-- NOTEBOOK BACK -->

                        <rect

                            x="33"
                            y="15"

                            width="104"
                            height="124"

                            rx="9"

                            fill="#17418d"
                        />

                        <!-- NOTEBOOK COVER -->

                        <rect

                            x="29"
                            y="10"

                            width="104"
                            height="124"

                            rx="8"

                            fill="url(#hwHeroCover)"
                        />

                        <!-- PAGE -->

                        <rect

                            x="35"
                            y="15"

                            width="91"
                            height="114"

                            rx="5"

                            fill="url(#hwHeroPaper)"
                        />

                        <!-- PAGE MARGIN -->

                        <path

                            d="M50 16 V128"

                            stroke="#d9979d"

                            stroke-width="1"
                        />

                        <!-- NOTEBOOK RULED LINES -->

                        <path

                            d="M37 28 H124
                               M37 42 H124
                               M37 56 H124
                               M37 70 H124
                               M37 84 H124
                               M37 98 H124
                               M37 112 H124"

                            stroke="#c7d4e6"

                            stroke-width=".8"
                        />

                        <!-- METALLIC RINGS -->

                        <?php for (
                            $ring = 24;
                            $ring <= 122;
                            $ring += 14
                        ) { ?>

                            <path

                                d="M35 <?= $ring ?>

                                   C16 <?= $ring - 5 ?>

                                   16 <?= $ring + 7 ?>

                                   35 <?= $ring + 4 ?>"

                                stroke="#738398"

                                stroke-width="3.5"

                                stroke-linecap="round"

                                fill="none"
                            />

                            <path

                                d="M33 <?= $ring - 1 ?>

                                   C21 <?= $ring - 3 ?>

                                   21 <?= $ring + 4 ?>

                                   33 <?= $ring + 3 ?>"

                                stroke="#e1e7ef"

                                stroke-width="1"

                                fill="none"
                            />

                        <?php } ?>

                        <!-- PAGE BRANDING -->

                        <text

                            x="87"
                            y="38"

                            font-family="Georgia,serif"

                            font-style="italic"

                            font-weight="bold"

                            font-size="12"

                            text-anchor="middle"

                            fill="#34445d"
                        >

                            Pawan Jha

                        </text>

                        <text

                            x="87"
                            y="48"

                            font-size="5.5"

                            font-weight="bold"

                            letter-spacing="1"

                            text-anchor="middle"

                            fill="#917a4b"
                        >

                            MATHEMATICS

                        </text>

                        <text

                            x="87"
                            y="67"

                            font-family="Georgia,serif"

                            font-size="12"

                            font-weight="bold"

                            text-anchor="middle"

                            fill="#3269d2"
                        >

                            Homework

                        </text>

                        <!-- HOMEWORK CHECKLIST ART -->

                        <g

                            stroke="#547cac"

                            stroke-width="1.5"

                            fill="none"

                            stroke-linejoin="round"

                            stroke-linecap="round"
                        >

                            <rect
                                x="58"
                                y="78"
                                width="9"
                                height="9"
                                rx="2"
                            />

                            <path d="M59 82 L62 85 L67 77"/>

                            <path d="M73 82 H113"/>

                            <rect
                                x="58"
                                y="94"
                                width="9"
                                height="9"
                                rx="2"
                            />

                            <path d="M59 98 L62 101 L67 93"/>

                            <path d="M73 98 H109"/>

                        </g>

                        <text

                            x="87"
                            y="120"

                            font-size="7"

                            font-weight="bold"

                            letter-spacing="2"

                            text-anchor="middle"

                            fill="#917a4b"
                        >

                            PJMC

                        </text>

                    </g>

                </svg>

            </div>

        </section>

        <!-- =========================================
             RECENTLY OPENED
        ========================================== -->

        <section

            class="hw-recent-section"

            id="hwRecentSection"

            hidden
        >

            <h2 class="hw-small-heading">

                Recently Opened

            </h2>

            <a

                href="#"

                class="hw-recent-card"

                id="hwRecentCard"
            >

                <div

                    class="hw-recent-icon"

                    id="hwRecentIcon"
                >

                    <i class="fa-solid fa-book"></i>

                </div>

                <div class="hw-recent-info">

                    <div

                        class="hw-recent-title"

                        id="hwRecentTitle"
                    ></div>

                    <div

                        class="hw-recent-count"

                        id="hwRecentCount"
                    ></div>

                </div>

                <div class="hw-recent-arrow">

                    <i class="fa-solid fa-arrow-right"></i>

                </div>

            </a>

        </section>

        <!-- =========================================
             SUBJECT SEARCH
        ========================================== -->

        <div

            class="hw-search"

            id="hwSearchBox"

            hidden
        >

            <i class="fa-solid fa-magnifying-glass"></i>

            <input

                type="search"

                id="subjectSearch"

                placeholder="विषय खोजें"

                aria-label="विषय खोजें"

                autocomplete="off"

                spellcheck="false"
            >

            <button

                type="button"

                class="hw-clear"

                id="hwClearSearch"

                aria-label="Clear search"

                hidden
            >

                <i class="fa-solid fa-xmark"></i>

            </button>

        </div>

        <!-- =========================================
             SUBJECT SECTION
        ========================================== -->

        <div class="hw-section-heading">

            <h2 class="hw-section-title">

                Subjects

            </h2>

            <span

                class="hw-section-count"

                id="hwSectionCount"

                aria-live="polite"
            >

                <?= $totalSubjects ?> Subjects

            </span>

        </div>

        <!-- =========================================
             DIGITAL HOMEWORK NOTEBOOKS
        ========================================== -->

        <div class="hw-grid">

            <?php foreach (
                $subjects as $subject => $design
            ) {

                $total = $homeworkCounts[$subject] ?? 0;

                $color = $design['color'];

                $light = $design['light'];

                $dark = $design['dark'];

            ?>

                <a

                    href="subject.php?subject=<?= urlencode($subject) ?>"

                    class="hw-subject <?= $total > 0
                        ? 'has-homework'
                        : '' ?>"

                    data-subject="<?= pjmcHomeworkEscape($subject) ?>"

                    data-search="<?= pjmcHomeworkEscape(
                        $subject . ' ' . $design['search']
                    ) ?>"

                    data-count="<?= $total ?>"

                    data-color="<?= $color ?>"

                    data-light="<?= $light ?>"

                    style="

                        --book-color:<?= $color ?>;

                        --book-light:<?= $light ?>;

                        --book-dark:<?= $dark ?>;

                        --book-glow:<?= $light ?>38;
                    "

                    aria-label="<?= pjmcHomeworkEscape(
                        $subject . ', ' . $total . ' homework'
                    ) ?>"
                >

                    <!-- =============================
                         REALISTIC NOTEBOOK
                    ============================== -->

                    <div

                        class="hw-notebook-scene"

                        aria-hidden="true"

                        translate="no"
                    >

                        <div class="hw-notebook">

                            <!-- BACK COVER -->

                            <div class="hw-notebook-back"></div>

                            <!-- REAL PAPER EDGES -->

                            <div class="hw-notebook-pages"></div>

                            <!-- =====================
                                 INSIDE NOTEBOOK PAGE
                            ====================== -->

                            <div class="hw-notebook-paper">

                                <div class="hw-page-brand">

                                    Pawan Jha

                                </div>

                                <div class="hw-page-brand-small">

                                    MATHEMATICS

                                </div>

                                <div class="hw-page-divider"></div>

                                <div class="hw-page-heading">

                                    Homework Diary

                                </div>

                                <!-- STUDENT DETAILS -->

                                <div class="hw-page-student">

                                    <span class="hw-page-student-name">

                                        <?= pjmcHomeworkEscape(
                                            $studentName
                                        ) ?>

                                    </span>

                                    Class <?= pjmcHomeworkEscape(
                                        $class
                                    ) ?>

                                </div>

                                <!-- SUBJECT FORMULA -->

                                <div class="hw-page-formula">

                                    <?= pjmcHomeworkEscape(
                                        $design['formula']
                                    ) ?>

                                </div>

                                <!-- SUBJECT MESSAGE -->

                                <div class="hw-page-message">

                                    <?= pjmcHomeworkEscape(
                                        $design['message']
                                    ) ?>

                                </div>

                                <div class="hw-page-footer">

                                    PJMC

                                </div>

                            </div>

                            <!-- =====================
                                 OPENING COVER
                            ====================== -->

                            <div class="hw-notebook-cover">

                                <!-- FRONT COVER -->

                                <div class="hw-cover-front">

                                    <div class="hw-cover-heading">

                                        HOMEWORK

                                    </div>

                                    <div class="hw-cover-art">

                                        <?= pjmcHomeworkArtwork(
                                            $design['icon']
                                        ) ?>

                                    </div>

                                    <div class="hw-cover-subject">

                                        <?= pjmcHomeworkEscape(
                                            $subject
                                        ) ?>

                                    </div>

                                    <div class="hw-cover-brand">

                                        PJMC

                                    </div>

                                </div>

                                <!-- INSIDE COVER -->

                                <div class="hw-cover-inside">

                                    <div class="hw-inside-monogram">

                                        π

                                    </div>

                                    <div class="hw-inside-brand">

                                        PJMC

                                    </div>

                                </div>

                            </div>

                            <!-- METALLIC SPIRAL RINGS -->

                            <div class="hw-spirals">

                                <?php for (
                                    $ring = 0;
                                    $ring < 7;
                                    $ring++
                                ) { ?>

                                    <span class="hw-ring"></span>

                                <?php } ?>

                            </div>

                        </div>

                    </div>

                    <!-- =============================
                         SUBJECT INFORMATION
                    ============================== -->

                    <div class="hw-subject-info">

                        <h3 class="hw-subject-title">

                            <?= pjmcHomeworkEscape(
                                $subject
                            ) ?>

                        </h3>

                        <div class="hw-subject-bottom">

                            <div class="hw-subject-count">

                                <span

                                    class="hw-availability-dot"

                                    aria-hidden="true"
                                ></span>

                                <span>

                                    <?= $total ?>

                                </span>

                                <span>

                                    Homework

                                </span>

                            </div>

                            <div

                                class="hw-open-arrow"

                                aria-hidden="true"
                            >

                                <i class="fa-solid fa-arrow-right"></i>

                            </div>

                        </div>

                    </div>

                </a>

            <?php } ?>

            <!-- =====================================
                 SEARCH EMPTY STATE
            ====================================== -->

            <div

                class="hw-empty"

                id="subjectFilterEmpty"

                role="status"

                hidden
            >

                <div class="hw-empty-icon">

                    <i class="fa-solid fa-magnifying-glass"></i>

                </div>

                <h3>

                    कोई विषय नहीं मिला।

                </h3>

            </div>

        </div>

        <!-- =========================================
             STUDY MESSAGE
        ========================================== -->

        <section class="hw-message">

            <div class="hw-message-quote">

                आज का अभ्यास, कल की सफलता।

            </div>

            <div class="hw-message-line"></div>

            <div

                class="hw-message-brand"

                translate="no"
            >

                Pawan Jha

                <small>

                    MATHEMATICS Classes

                </small>

            </div>

        </section>

    </div>

</main>

<!-- BOOTSTRAP -->

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
></script>

<!-- ==================================================
     PJMC HOMEWORK DIARY ENGINE
=================================================== -->

<script>

(function () {

    "use strict";

    const root =
        document.getElementById(
            "pjmcHomeworkDiary"
        );

    if (!root) {
        return;
    }

    /* ================================================
       DOM ELEMENTS
    ================================================ */

    const cards = Array.from(

        root.querySelectorAll(".hw-subject")
    );

    const searchBox =
        document.getElementById("hwSearchBox");

    const search =
        document.getElementById("subjectSearch");

    const clear =
        document.getElementById("hwClearSearch");

    const empty =
        document.getElementById("subjectFilterEmpty");

    const sectionCount =
        document.getElementById("hwSectionCount");

    const recentSection =
        document.getElementById("hwRecentSection");

    const recentCard =
        document.getElementById("hwRecentCard");

    const recentIcon =
        document.getElementById("hwRecentIcon");

    const recentTitle =
        document.getElementById("hwRecentTitle");

    const recentCount =
        document.getElementById("hwRecentCount");

    /* ================================================
       STUDENT-SPECIFIC LOCAL STORAGE
    ================================================ */

    const recentKey =
        "pjmc.homework.<?= $studentId ?>.recent";

    function readStorage(key) {

        try {

            return localStorage.getItem(key);

        } catch (error) {

            return null;
        }
    }

    function writeStorage(key, value) {

        try {

            localStorage.setItem(key, value);

        } catch (error) {

            // Storage failure does not affect homework.
        }
    }

    /* ================================================
       REDUCED MOTION SUPPORT
    ================================================ */

    const reducedMotion = window.matchMedia(

        "(prefers-reduced-motion: reduce)"
    );

    /* ================================================
       SUBJECT SEARCH
    ================================================ */

    function normalize(value) {

        return String(value || "")

            .normalize("NFKC")

            .toLocaleLowerCase()

            .trim();
    }

    function filterSubjects() {

        const words = normalize(search.value)

            .split(/\s+/)

            .filter(Boolean);

        let visibleCount = 0;

        cards.forEach(function (card) {

            const text =
                normalize(card.dataset.search);

            const matches =
                words.every(function (word) {

                    return text.includes(word);
                });

            card.hidden = !matches;

            if (matches) {

                visibleCount++;
            }
        });

        clear.hidden =
            search.value.length === 0;

        empty.hidden =
            visibleCount !== 0;

        sectionCount.textContent =

            visibleCount +

            (
                visibleCount === 1
                    ? " Subject"
                    : " Subjects"
            );
    }

    search.addEventListener(

        "input",

        filterSubjects
    );

    search.addEventListener(

        "keydown",

        function (event) {

            if (event.key === "Escape") {

                search.value = "";

                filterSubjects();
            }

            if (event.key === "Enter") {

                event.preventDefault();

                search.blur();
            }
        }
    );

    clear.addEventListener(

        "click",

        function () {

            search.value = "";

            filterSubjects();

            search.focus();
        }
    );

    /* ================================================
       RECENTLY OPENED SUBJECT
    ================================================ */

    function showRecentSubject() {

        const subject =
            readStorage(recentKey);

        if (!subject) {

            recentSection.hidden = true;

            return;
        }

        const card = cards.find(

            function (item) {

                return item.dataset.subject === subject;
            }
        );

        if (!card) {

            recentSection.hidden = true;

            return;
        }

        recentTitle.textContent =
            card.dataset.subject;

        recentCount.textContent =

            (
                Number(card.dataset.count) || 0
            )

            + " Homework";

        recentCard.href = card.href;

        recentIcon.style.background =

            "linear-gradient(135deg," +

            card.dataset.light +

            "," +

            card.dataset.color +

            ")";

        recentSection.hidden = false;
    }

    /* ================================================
       NOTEBOOK OPENING ANIMATION
    ================================================ */

    const NOTEBOOK_OPEN_DURATION = 520;

    let navigating = false;

    let navigationTimer = null;

    cards.forEach(function (card) {

        card.addEventListener(

            "click",

            function (event) {

                /*
                   Preserve browser new-tab and
                   modified-click behavior.
                */

                if (

                    event.defaultPrevented ||

                    event.ctrlKey ||

                    event.metaKey ||

                    event.shiftKey ||

                    event.altKey ||

                    (
                        typeof event.button === "number" &&
                        event.button !== 0
                    )

                ) {

                    return;
                }

                /* Prevent duplicate navigation. */

                if (navigating) {

                    event.preventDefault();

                    return;
                }

                /* Remember selected subject. */

                writeStorage(

                    recentKey,

                    card.dataset.subject
                );

                /*
                   Users who prefer reduced motion
                   navigate immediately.
                */

                if (reducedMotion.matches) {

                    return;
                }

                event.preventDefault();

                navigating = true;

                const destination =
                    card.href;

                card.classList.add(

                    "is-opening"
                );

                navigationTimer = setTimeout(

                    function () {

                        navigationTimer = null;

                        window.location.href =
                            destination;
                    },

                    NOTEBOOK_OPEN_DURATION
                );
            }
        );
    });

    /* ================================================
       PREVENT CONFLICTING RECENT NAVIGATION
    ================================================ */

    recentCard.addEventListener(

        "click",

        function (event) {

            if (navigating) {

                event.preventDefault();
            }
        }
    );

    /* ================================================
       RESET NOTEBOOK AFTER BACK
    ================================================ */

    function resetNavigation() {

        if (navigationTimer !== null) {

            clearTimeout(navigationTimer);

            navigationTimer = null;
        }

        navigating = false;

        cards.forEach(function (card) {

            card.classList.remove(

                "is-opening"
            );
        });
    }

    /* ================================================
       INITIALIZE
    ================================================ */

    searchBox.hidden = false;

    filterSubjects();

    showRecentSubject();

    /* ================================================
       PAGE RESTORE
    ================================================ */

    window.addEventListener(

        "pagehide",

        resetNavigation
    );

    window.addEventListener(

        "pageshow",

        function () {

            resetNavigation();

            filterSubjects();

            showRecentSubject();
        }
    );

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