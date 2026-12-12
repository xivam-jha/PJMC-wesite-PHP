<?php

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);

/*
=========================================================
PJMC STUDENT ERP
Premium 3D Folder Library
File: student/study/folders.php
=========================================================
*/

if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
    session_start();
}

if (!isset($_SESSION['student_id'])) {
    header('Location: ../login.php');
    exit;
}

require_once '../../config.php';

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

    header('Location: ../login.php');
    exit;
}

$class = $student['class'];

/* =====================================================
   GET SUBJECT
===================================================== */

$subject = isset($_GET['subject']) && is_string($_GET['subject'])
    ? trim($_GET['subject'])
    : '';

if ($subject === '') {
    header('Location: index.php');
    exit;
}

/* =====================================================
   LOAD FOLDERS

   Original class permissions, grouping and sorting
   remain unchanged.
===================================================== */

$stmt = $conn->prepare("
    SELECT
        folder_name,
        COUNT(*) AS total

    FROM study_material

    WHERE subject = ?
      AND FIND_IN_SET(?, class)
      AND folder_name IS NOT NULL
      AND folder_name <> ''

    GROUP BY folder_name

    ORDER BY folder_name ASC
");

$stmt->execute([
    $subject,
    $class
]);

$folders = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalFolders = count($folders);

$totalFiles = 0;

foreach ($folders as $folder) {
    $totalFiles += (int) $folder['total'];
}

/* =====================================================
   HTML ESCAPE
===================================================== */

function pjmcFolderEscape($value) {

    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/* =====================================================
   SUBJECT THEMES

   Matching Digital Bookshelf colors.
===================================================== */

$themes = [

    'Mathematics' => [
        '#3269d2', '#80aaff', '#17418d', 'π'
    ],

    'Science' => [
        '#168b78', '#72d5b9', '#075e51', 'F = ma'
    ],

    'English' => [
        '#9365c8', '#c5a0ee', '#633a9a', 'Aa'
    ],

    'Hindi' => [
        '#d58a31', '#f5be71', '#a15c17', 'अ आ इ'
    ],

    'Social Science' => [
        '#537ca8', '#9abfdf', '#315477', 'Society'
    ],

    'Maithili' => [
        '#bd6187', '#efa9c5', '#8e365e', 'मैथिली'
    ],

    'Physics' => [
        '#4e58bd', '#999fee', '#303984', 'E = mc²'
    ],

    'Chemistry' => [
        '#159aaa', '#75d8df', '#086775', 'H₂O'
    ],

    'Biology' => [
        '#639b42', '#a7d681', '#3b6c24', 'DNA'
    ],

    'History' => [
        '#a37b5b', '#d9b89a', '#745039', 'History'
    ],

    'Geography' => [
        '#168c91', '#83d2d0', '#0d5c64', 'Earth'
    ],

    'Political Science' => [
        '#425875', '#8da7c8', '#26384f', 'Rights'
    ],

    'Economics' => [
        '#b18b35', '#e8cc79', '#7e6020', 'Demand & Supply'
    ],

    'Business Studies' => [
        '#69788e', '#aebed2', '#414f65', 'Plan. Build.'
    ],

    'Accountancy' => [
        '#a94d63', '#df91a3', '#763044', 'Assets & Equity'
    ]
];

$theme = $themes[$subject]
    ?? ['#3269d2', '#80aaff', '#17418d', 'PJMC'];

list($accent, $light, $dark, $mark) = $theme;

/* =====================================================
   REALISTIC 3D FOLDER SVG

   - Glossy folder surface
   - Multiple paper layers
   - Pawan Jha Mathematics branding
   - Subject-specific formula
   - Unique SVG gradient IDs
===================================================== */

function pjmcFolderArt($index, $theme, $empty = false) {

    list($accent, $light, $dark, $mark) = $theme;

    $id = 'sf-art-' . (int) $index;

    ob_start();

?>

<svg
    class="sf-folder-art"
    viewBox="0 0 160 122"
    aria-hidden="true"
    focusable="false"
>

    <defs>

        <linearGradient
            id="<?= $id ?>-back"
            x1="0%"
            y1="0%"
            x2="100%"
            y2="100%"
        >

            <stop stop-color="<?= $light ?>"/>

            <stop offset="1" stop-color="<?= $dark ?>"/>

        </linearGradient>

        <linearGradient
            id="<?= $id ?>-front"
            x1="0%"
            y1="0%"
            x2="15%"
            y2="100%"
        >

            <stop stop-color="<?= $light ?>"/>

            <stop offset=".46" stop-color="<?= $accent ?>"/>

            <stop offset="1" stop-color="<?= $dark ?>"/>

        </linearGradient>

        <linearGradient
            id="<?= $id ?>-paper"
            x1="0%"
            y1="0%"
            x2="100%"
            y2="100%"
        >

            <stop stop-color="#fffef9"/>

            <stop offset="1" stop-color="#eee8d9"/>

        </linearGradient>

    </defs>

    <!-- FOLDER SHADOW -->

    <ellipse
        cx="80"
        cy="113"
        rx="60"
        ry="6"
        fill="<?= $dark ?>"
        opacity=".12"
    />

    <!-- BACK FOLDER -->

    <path

        d="M15 36
           Q15 27 24 27
           H53
           L66 37
           H137
           Q145 37 145 46
           V101
           H15 Z"

        fill="url(#<?= $id ?>-back)"

        stroke="<?= $light ?>"

        stroke-width=".8"
    />

    <?php if (!$empty) { ?>

    <!-- MOVING PAPER STACK -->

    <g class="sf-papers">

        <!-- BACK PAPER -->

        <rect

            x="43"
            y="16"
            width="73"
            height="81"
            rx="5"

            fill="#ccd6e4"

            transform="rotate(9 79 56)"
        />

        <!-- MIDDLE PAPER -->

        <rect

            x="32"
            y="20"
            width="79"
            height="79"
            rx="5"

            fill="#e4e9f0"

            transform="rotate(-7 71 58)"
        />

        <!-- BRANDED FRONT PAPER -->

        <g transform="rotate(-3 80 60)">

            <rect

                x="37"
                y="14"
                width="84"
                height="85"
                rx="4"

                fill="url(#<?= $id ?>-paper)"

                stroke="#d4d0c4"
            />

            <!-- GOLDEN PAPER BORDER -->

            <rect

                x="42"
                y="19"
                width="74"
                height="75"
                rx="2"

                fill="none"

                stroke="#b59b65"

                opacity=".45"
            />

            <!-- PAWAN JHA BRANDING -->

            <text

                x="79"
                y="30"

                text-anchor="middle"

                font-family="Georgia,serif"

                font-style="italic"

                font-size="10"

                font-weight="bold"

                fill="#34445d"
            >

                Pawan Jha

            </text>

            <text

                x="79"
                y="40"

                text-anchor="middle"

                font-family="Arial,sans-serif"

                font-size="5.5"

                letter-spacing="1"

                fill="#8c7952"
            >

                MATHEMATICS

            </text>

            <path
                d="M48 45 H110"
                stroke="#b59b65"
                stroke-width=".7"
            />

            <!-- SUBJECT FORMULA -->

            <text

                x="79"
                y="56"

                text-anchor="middle"

                font-family="Georgia,serif"

                font-size="8"

                fill="<?= $dark ?>"
            >

                <?= pjmcFolderEscape($mark) ?>

            </text>

            <!-- DOCUMENT LINES -->

            <path

                d="M48 65 H107
                   M48 71 H99
                   M48 77 H106"

                stroke="#b9bfca"

                stroke-width="1.2"

                stroke-linecap="round"
            />

        </g>

    </g>

    <?php } ?>

    <!-- MOVING FRONT FOLDER -->

    <g class="sf-front">

        <path

            d="M10 56
               Q9 50 18 50
               H144
               Q152 50 150 58
               L139 101
               Q137 108 129 108
               H28
               Q20 108 18 100 Z"

            fill="url(#<?= $id ?>-front)"

            stroke="<?= $light ?>"

            stroke-width=".9"
        />

        <!-- GLOSSY TOP HIGHLIGHT -->

        <path

            d="M18 53 H143"

            stroke="#fff"

            stroke-opacity=".65"

            stroke-linecap="round"
        />

        <path

            d="M27 102 H130"

            stroke="#fff"

            stroke-opacity=".15"

            stroke-linecap="round"
        />

        <!-- PJMC FOLDER LABEL -->

        <rect

            x="54"
            y="72"
            width="52"
            height="19"
            rx="4"

            fill="#fff"

            opacity=".9"
        />

        <text

            x="80"
            y="85"

            text-anchor="middle"

            fill="<?= $dark ?>"

            font-family="Arial,sans-serif"

            font-size="10"

            font-weight="bold"

            letter-spacing="2"
        >

            PJMC

        </text>

    </g>

</svg>

<?php

    return ob_get_clean();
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
    <?= pjmcFolderEscape($subject) ?> Folders | PJMC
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
   PREMIUM FOLDER THEME
===================================================== */

body {

    margin:0;

    background:#edf1f7;

    font-family:Arial,sans-serif;

    -webkit-tap-highlight-color:transparent;
}

#pjmcFolderLibrary {

    --sf-accent:<?= $accent ?>;
    --sf-light:<?= $light ?>;
    --sf-dark:<?= $dark ?>;

    --sf-text:#26374e;
    --sf-muted:#65758b;
    --sf-surface:#f4f7fc;

    --sf-shadow:
        7px 7px 16px rgba(158,173,194,.32),
        -7px -7px 16px rgba(255,255,255,.94);

    --sf-inset:
        inset 3px 3px 7px #dbe3ef,
        inset -3px -3px 7px #fff;

    min-height:100vh;

    color:var(--sf-text);

    padding-bottom:
        calc(110px + env(safe-area-inset-bottom,0px));
}

#pjmcFolderLibrary * {

    box-sizing:border-box;
}

#pjmcFolderLibrary [hidden] {

    display:none!important;
}

/* =====================================================
   STICKY GLASS HEADER
===================================================== */

.sf-header {

    position:sticky;

    top:0;

    z-index:90;

    background:
        rgba(237,241,247,.95);

    backdrop-filter:blur(18px);

    -webkit-backdrop-filter:blur(18px);

    border-bottom:1px solid #fff;
}

.sf-header-inner {

    max-width:1200px;

    margin:auto;

    padding:15px 22px;

    display:flex;

    align-items:center;

    gap:14px;
}

.sf-back,
.sf-header-icon {

    width:46px;

    height:46px;

    flex-shrink:0;

    display:grid;

    place-items:center;

    border-radius:15px;

    background:var(--sf-surface);

    color:var(--sf-dark);

    border:1px solid #fff;

    box-shadow:var(--sf-shadow);

    text-decoration:none;
}

.sf-back:active {

    transform:scale(.95);

    box-shadow:var(--sf-inset);
}

.sf-header-info {

    flex:1;

    min-width:0;
}

.sf-header-info h1 {

    margin:0;

    font-size:23px;

    font-weight:800;

    overflow-wrap:anywhere;
}

.sf-header-info p {

    margin:4px 0 0;

    font-size:12px;

    color:var(--sf-muted);
}

/* =====================================================
   MAIN CONTAINER
===================================================== */

.sf-container {

    max-width:1200px;

    margin:auto;

    padding:24px 22px;
}

/* =====================================================
   FOLDER SUMMARY
===================================================== */

.sf-summary {

    display:flex;

    align-items:center;

    padding:23px 16px;

    margin-bottom:25px;

    background:
        linear-gradient(
            145deg,
            #fafcff,
            #e8eef7
        );

    border:1px solid #fff;

    border-radius:26px;

    box-shadow:var(--sf-shadow);
}

.sf-stat {

    flex:1;

    min-width:0;

    text-align:center;
}

.sf-stat+.sf-stat {

    border-left:1px solid #d9e1ed;
}

.sf-stat i {

    color:var(--sf-dark);

    font-size:17px;
}

.sf-stat-value {

    color:var(--sf-dark);

    font-size:29px;

    font-weight:800;

    font-variant-numeric:tabular-nums;
}

.sf-stat-label {

    color:var(--sf-muted);

    font-size:12px;
}

/* =====================================================
   SEARCH BAR
===================================================== */

.sf-search {

    display:flex;

    align-items:center;

    gap:12px;

    height:50px;

    padding:0 15px;

    margin-bottom:24px;

    background:#e9eef6;

    border:1px solid #fff;

    border-radius:17px;

    box-shadow:var(--sf-inset);

    color:var(--sf-muted);
}

.sf-search:focus-within {

    border-color:var(--sf-light);
}

.sf-search input {

    min-width:0;

    flex:1;

    height:100%;

    border:0;

    outline:0;

    background:transparent;

    font-size:14px;

    color:var(--sf-text);
}

.sf-search input::-webkit-search-cancel-button {

    display:none;
}

.sf-clear {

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

.sf-section {

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:12px;

    margin-bottom:20px;
}

.sf-section h2 {

    margin:0;

    font-size:21px;

    font-weight:800;
}

.sf-section-right {

    display:flex;

    align-items:center;

    gap:10px;
}

.sf-result-count {

    font-size:12px;

    color:var(--sf-muted);

    white-space:nowrap;
}

/* =====================================================
   GRID / LIST VIEW SWITCH
===================================================== */

.sf-view-switch {

    display:flex;

    gap:3px;

    padding:4px;

    background:#e6ecf4;

    border-radius:13px;

    box-shadow:var(--sf-inset);
}

.sf-view-switch button {

    width:35px;

    height:35px;

    border:0;

    border-radius:10px;

    background:transparent;

    color:#687b93;

    cursor:pointer;
}

.sf-view-switch button.is-active {

    color:var(--sf-dark);

    background:#fafcff;

    box-shadow:
        2px 2px 6px #cbd6e6,
        -2px -2px 6px #fff;
}

/* =====================================================
   FOLDER GRID
===================================================== */

.sf-grid {

    display:grid;

    grid-template-columns:
        repeat(4,minmax(0,1fr));

    gap:22px;
}

/* =====================================================
   PREMIUM FOLDER CARD
===================================================== */

.folder-card-link {

    display:flex;

    flex-direction:column;

    min-width:0;

    position:relative;

    isolation:isolate;

    overflow:hidden;

    border:1px solid #fff;

    border-radius:24px;

    padding:14px;

    background:
        linear-gradient(
            145deg,
            #fafcff,
            #edf2f8
        );

    color:var(--sf-text);

    text-decoration:none;

    box-shadow:var(--sf-shadow);

    transition:
        transform .22s ease,
        box-shadow .22s ease;

    touch-action:manipulation;
}

.folder-card-link:active {

    transform:scale(.975);
}

/* =====================================================
   FOLDER SCENE
===================================================== */

.sf-scene {

    height:166px;

    display:grid;

    place-items:center;

    border-radius:16px;

    background:
        radial-gradient(
            ellipse at center,
            <?= $light ?>32,
            transparent 72%
        );
}

.sf-folder-art {

    width:100%;

    max-width:172px;

    height:auto;

    display:block;

    overflow:visible;
}

/* =====================================================
   FOLDER OPENING ANIMATION
===================================================== */

.sf-papers,
.sf-front {

    transform-box:fill-box;

    transition:
        transform .28s
        cubic-bezier(.2,.75,.3,1);
}

.sf-front {

    transform-origin:center bottom;
}

.folder-card-link.is-opening .sf-papers {

    transform:translateY(-12px);
}

.folder-card-link.is-opening .sf-front {

    transform:
        translateY(3px)
        scaleY(.91);
}

.folder-card-link.is-opening {

    z-index:2;
}

/* =====================================================
   FOLDER INFORMATION
===================================================== */

.sf-card-info {

    flex:1;

    min-width:0;

    display:flex;

    flex-direction:column;

    padding:8px 3px 2px;
}

.sf-card-title {

    margin:0;

    font-size:16px;

    font-weight:750;

    line-height:1.4;

    overflow-wrap:anywhere;
}

.sf-card-bottom {

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:8px;

    margin-top:auto;

    padding-top:12px;
}

.sf-file-count {

    display:flex;

    align-items:center;

    gap:6px;

    font-size:12px;

    color:var(--sf-muted);
}

.sf-arrow {

    width:34px;

    height:34px;

    flex-shrink:0;

    display:grid;

    place-items:center;

    border-radius:11px;

    background:<?= $light ?>35;

    color:var(--sf-dark);

    border:1px solid #fff;

    transition:
        background .2s,
        color .2s;
}

.folder-card-link.is-opening .sf-arrow {

    background:var(--sf-dark);

    color:#fff;
}

/* =====================================================
   DESKTOP HOVER
===================================================== */

@media (hover:hover) and (pointer:fine) {

    .folder-card-link:hover {

        color:var(--sf-text);

        transform:translateY(-3px);

        box-shadow:
            9px 12px 22px rgba(158,173,194,.36),
            -6px -6px 15px #fff;
    }

    .folder-card-link:hover:not(.is-opening) .sf-papers {

        transform:translateY(-3px);
    }

    .folder-card-link:hover .sf-arrow {

        background:var(--sf-dark);

        color:#fff;
    }
}

/* =====================================================
   COMPACT LIST VIEW
===================================================== */

.sf-grid.is-list {

    grid-template-columns:1fr;

    gap:13px;
}

.sf-grid.is-list .folder-card-link {

    flex-direction:row;

    align-items:center;

    gap:14px;

    padding:10px 14px;

    border-radius:20px;
}

.sf-grid.is-list .sf-scene {

    width:92px;

    height:78px;

    flex-shrink:0;
}

.sf-grid.is-list .sf-card-info {

    padding:0;
}

.sf-grid.is-list .sf-card-bottom {

    padding-top:5px;
}

.sf-grid.is-list .sf-card-title {

    font-size:16px;
}

.sf-grid.is-list
.folder-card-link.is-opening
.sf-papers {

    transform:translateY(-8px);
}

/* =====================================================
   PREMIUM COMING SOON / EMPTY STATE
===================================================== */

.sf-empty {

    grid-column:1/-1;

    width:100%;

    max-width:530px;

    justify-self:center;

    text-align:center;

    padding:35px 22px;

    border:1px solid #fff;

    border-radius:28px;

    background:
        linear-gradient(
            145deg,
            #fafcff,
            #eaf0f8
        );

    box-shadow:var(--sf-shadow);
}

.sf-empty-art {

    width:145px;

    margin:0 auto 14px;
}

.sf-empty h3 {

    font-size:24px;

    font-weight:800;

    margin:0 0 10px;
}

.sf-empty p {

    color:var(--sf-muted);

    font-size:14px;

    line-height:1.7;

    margin:0;
}

.sf-empty-brand {

    font:italic 16px Georgia,serif;

    color:var(--sf-dark);

    margin-top:21px;
}

.sf-empty-brand small {

    display:block;

    font:700 9px Arial,sans-serif;

    letter-spacing:2px;

    margin-top:4px;
}

/* =====================================================
   BACK TO SUBJECTS
===================================================== */

.sf-bottom {

    display:flex;

    justify-content:center;

    margin-top:30px;
}

.sf-back-link {

    display:inline-flex;

    align-items:center;

    justify-content:center;

    gap:9px;

    padding:13px 20px;

    border:1px solid #fff;

    border-radius:15px;

    background:var(--sf-surface);

    color:var(--sf-dark);

    font-size:13px;

    font-weight:700;

    text-decoration:none;

    box-shadow:var(--sf-shadow);

    position:relative;

    overflow:hidden;
}

.sf-back-link:active {

    box-shadow:var(--sf-inset);
}

/* =====================================================
   PREMIUM RIPPLE
===================================================== */

.sf-ripple {

    position:absolute;

    z-index:3;

    border-radius:50%;

    background:<?= $light ?>50;

    pointer-events:none;

    transform:scale(0);

    animation:sfRipple .42s ease-out forwards;
}

@keyframes sfRipple {

    to {

        transform:scale(1);

        opacity:0;
    }
}

/* =====================================================
   PAGE ENTRY
===================================================== */

@keyframes sfEnter {

    from {

        opacity:0;

        transform:translateY(6px);
    }

    to {

        opacity:1;

        transform:translateY(0);
    }
}

.sf-summary,
.sf-grid {

    animation:
        sfEnter .26s ease-out both;
}

/* =====================================================
   ACCESSIBILITY
===================================================== */

#pjmcFolderLibrary a:focus-visible,
#pjmcFolderLibrary button:focus-visible {

    outline:2px solid var(--sf-dark);

    outline-offset:3px;
}

/* =====================================================
   TABLET RESPONSIVE
===================================================== */

@media(max-width:1000px) {

    .sf-grid {

        grid-template-columns:
            repeat(3,minmax(0,1fr));

        gap:18px;
    }
}

/* =====================================================
   MOBILE RESPONSIVE
===================================================== */

@media(max-width:650px) {

    .sf-header-inner {

        padding:12px 14px;

        gap:10px;
    }

    .sf-header-info h1 {

        font-size:20px;
    }

    .sf-back,
    .sf-header-icon {

        width:42px;

        height:42px;

        border-radius:14px;
    }

    .sf-container {

        padding:20px 13px;
    }

    .sf-summary {

        padding:17px 10px;

        border-radius:22px;

        margin-bottom:22px;
    }

    .sf-stat-value {

        font-size:25px;
    }

    .sf-stat-label {

        font-size:11px;
    }

    .sf-grid {

        grid-template-columns:
            repeat(2,minmax(0,1fr));

        gap:13px;
    }

    .folder-card-link {

        padding:10px;

        border-radius:20px;
    }

    .sf-scene {

        height:125px;

        border-radius:13px;
    }

    .sf-folder-art {

        max-width:138px;
    }

    .sf-card-title {

        font-size:14px;
    }

    .sf-file-count {

        font-size:11px;

        gap:4px;
    }

    .sf-arrow {

        width:29px;

        height:29px;

        border-radius:9px;

        font-size:11px;
    }

    .sf-section h2 {

        font-size:19px;
    }

    .sf-result-count {

        font-size:11px;
    }

    .sf-empty {

        padding:30px 16px;

        border-radius:24px;
    }
}

/* =====================================================
   EXTRA SMALL MOBILE
===================================================== */

@media(max-width:340px) {

    .sf-container {

        padding:17px 10px;
    }

    .sf-grid {

        gap:10px;
    }

    .sf-scene {

        height:108px;
    }

    .sf-card-title {

        font-size:13px;
    }

    .sf-header-icon {

        display:none;
    }
}

/* =====================================================
   REDUCED MOTION
===================================================== */

@media(prefers-reduced-motion:reduce) {

    #pjmcFolderLibrary * {

        animation:none!important;

        transition:none!important;
    }
}

</style>

</head>

<body>

<main id="pjmcFolderLibrary">

    <!-- =============================================
         STICKY HEADER
    ============================================== -->

    <header class="sf-header">

        <div class="sf-header-inner">

            <a

                href="index.php"

                class="sf-back"

                aria-label="Back to subjects"
            >

                <i class="fa-solid fa-arrow-left"></i>

            </a>

            <div class="sf-header-info">

                <h1>

                    <?= pjmcFolderEscape($subject) ?>

                </h1>

                <p>

                    Class <?= pjmcFolderEscape($class) ?>

                </p>

            </div>

            <div

                class="sf-header-icon"

                aria-hidden="true"
            >

                <i class="fa-solid fa-book-open"></i>

            </div>

        </div>

    </header>

    <div class="sf-container">

        <!-- =========================================
             FOLDER STATISTICS
        ========================================== -->

        <section

            class="sf-summary"

            aria-label="Folder overview"
        >

            <div class="sf-stat">

                <i

                    class="fa-regular fa-folder"

                    aria-hidden="true"
                ></i>

                <div class="sf-stat-value">

                    <?= $totalFolders ?>

                </div>

                <div class="sf-stat-label">

                    Folders

                </div>

            </div>

            <div class="sf-stat">

                <i

                    class="fa-regular fa-file-lines"

                    aria-hidden="true"
                ></i>

                <div class="sf-stat-value">

                    <?= $totalFiles ?>

                </div>

                <div class="sf-stat-label">

                    Study Materials

                </div>

            </div>

        </section>

        <!-- =========================================
             SEARCH FOLDERS
        ========================================== -->

        <?php if ($totalFolders > 1) { ?>

            <div

                class="sf-search"

                id="sfSearchBox"

                hidden
            >

                <i

                    class="fa-solid fa-magnifying-glass"

                    aria-hidden="true"
                ></i>

                <input

                    type="search"

                    id="sfSearchInput"

                    placeholder="Search folders"

                    aria-label="Search folders"

                    autocomplete="off"

                    spellcheck="false"
                >

                <button

                    type="button"

                    id="sfClear"

                    class="sf-clear"

                    aria-label="Clear search"

                    hidden
                >

                    <i class="fa-solid fa-xmark"></i>

                </button>

            </div>

        <?php } ?>

        <!-- =========================================
             SECTION HEADER AND VIEW CONTROLS
        ========================================== -->

        <?php if ($totalFolders > 0) { ?>

            <div class="sf-section">

                <h2>

                    Folders

                </h2>

                <div class="sf-section-right">

                    <span

                        class="sf-result-count"

                        id="sfResultCount"

                        aria-live="polite"
                    >

                        <?= $totalFolders ?>

                        <?= $totalFolders === 1
                            ? 'folder'
                            : 'folders' ?>

                    </span>

                    <div

                        class="sf-view-switch"

                        id="sfViewSwitch"

                        hidden
                    >

                        <button

                            type="button"

                            id="sfGridButton"

                            class="is-active"

                            aria-label="Grid view"

                            aria-pressed="true"
                        >

                            <i class="fa-solid fa-table-cells-large"></i>

                        </button>

                        <button

                            type="button"

                            id="sfListButton"

                            aria-label="List view"

                            aria-pressed="false"
                        >

                            <i class="fa-solid fa-list"></i>

                        </button>

                    </div>

                </div>

            </div>

        <?php } ?>

        <!-- =========================================
             PREMIUM FOLDER LIBRARY
        ========================================== -->

        <div class="sf-grid" id="sfGrid">

            <?php if (!$folders) { ?>

                <!-- =============================
                     COMING SOON
                ============================== -->

                <section class="sf-empty">

                    <div class="sf-empty-art">

                        <?= pjmcFolderArt(
                            0,
                            $theme,
                            true
                        ) ?>

                    </div>

                    <h3>

                        Coming Soon!

                    </h3>

                    <p>

                        इस विषय के लिए अभी Study Materials उपलब्ध नहीं हैं।

                    </p>

                    <div

                        class="sf-empty-brand"

                        translate="no"
                    >

                        Pawan Jha

                        <small>

                            MATHEMATICS

                        </small>

                    </div>

                </section>

            <?php } else { ?>

                <?php foreach ($folders as $index => $folder) {

                    $name =
                        (string) $folder['folder_name'];

                    $total =
                        (int) $folder['total'];

                    /*
                       Original folder destination.
                    */

                    $url =
                        'materials.php?subject=' .
                        urlencode($subject) .
                        '&folder=' .
                        urlencode($name);

                ?>

                    <!-- =============================
                         CLICKABLE 3D FOLDER CARD
                    ============================== -->

                    <a

                        href="<?= pjmcFolderEscape($url) ?>"

                        class="folder-card-link sf-ripple-target"

                        data-name="<?= pjmcFolderEscape($name) ?>"

                        aria-label="<?= pjmcFolderEscape(
                            $name . ', ' . $total . ' files'
                        ) ?>"
                    >

                        <!-- 3D FOLDER ART -->

                        <div

                            class="sf-scene"

                            translate="no"
                        >

                            <?= pjmcFolderArt(
                                $index + 1,
                                $theme
                            ) ?>

                        </div>

                        <!-- FOLDER INFORMATION -->

                        <div class="sf-card-info">

                            <h3 class="sf-card-title">

                                <?= pjmcFolderEscape($name) ?>

                            </h3>

                            <div class="sf-card-bottom">

                                <span class="sf-file-count">

                                    <i

                                        class="fa-regular fa-file-lines"

                                        aria-hidden="true"
                                    ></i>

                                    <?= $total ?>

                                    <?= $total === 1
                                        ? 'File'
                                        : 'Files' ?>

                                </span>

                                <span

                                    class="sf-arrow"

                                    aria-hidden="true"
                                >

                                    <i class="fa-solid fa-arrow-right"></i>

                                </span>

                            </div>

                        </div>

                    </a>

                <?php } ?>

                <!-- =============================
                     SEARCH EMPTY STATE
                ============================== -->

                <div

                    class="sf-empty"

                    id="sfSearchEmpty"

                    role="status"

                    hidden
                >

                    <div class="sf-empty-art">

                        <?= pjmcFolderArt(
                            0,
                            $theme,
                            true
                        ) ?>

                    </div>

                    <h3>

                        No folders found

                    </h3>

                    <p>

                        Try another search.

                    </p>

                </div>

            <?php } ?>

        </div>

        <!-- =========================================
             BACK TO SUBJECTS
        ========================================== -->

        <div class="sf-bottom">

            <a

                href="index.php"

                class="sf-back-link sf-ripple-target"
            >

                <i class="fa-solid fa-arrow-left"></i>

                Back to Subjects

            </a>

        </div>

    </div>

</main>

<!-- BOOTSTRAP -->

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
></script>

<!-- ==================================================
     PREMIUM FOLDER LIBRARY ENGINE
=================================================== -->

<script>

(function () {

    'use strict';

    /* ================================================
       DOM ELEMENTS
    ================================================ */

    const root =
        document.getElementById('pjmcFolderLibrary');

    const grid =
        document.getElementById('sfGrid');

    const cards = Array.from(

        root.querySelectorAll('.folder-card-link')
    );

    const searchBox =
        document.getElementById('sfSearchBox');

    const search =
        document.getElementById('sfSearchInput');

    const clear =
        document.getElementById('sfClear');

    const empty =
        document.getElementById('sfSearchEmpty');

    const result =
        document.getElementById('sfResultCount');

    const viewSwitch =
        document.getElementById('sfViewSwitch');

    const gridButton =
        document.getElementById('sfGridButton');

    const listButton =
        document.getElementById('sfListButton');

    const reducedMotion = window.matchMedia(

        '(prefers-reduced-motion: reduce)'
    );

    /* ================================================
       STUDENT-SPECIFIC LAYOUT PREFERENCE
    ================================================ */

    const layoutKey =
        'pjmc.folders.<?= $studentId ?>.layout';

    let navigationTimer = null;

    let navigating = false;

    /* ================================================
       SEARCH NORMALIZATION
    ================================================ */

    function normalize(value) {

        return String(value || '')

            .normalize('NFKC')

            .toLocaleLowerCase()

            .trim();
    }

    /* ================================================
       LOCAL FOLDER SEARCH
    ================================================ */

    function filterFolders() {

        if (!search) {

            return;
        }

        const words = normalize(search.value)

            .split(/\s+/)

            .filter(Boolean);

        let count = 0;

        cards.forEach(function (card) {

            const name =
                normalize(card.dataset.name);

            const matches =
                words.every(word => name.includes(word));

            card.hidden = !matches;

            if (matches) {

                count++;
            }
        });

        clear.hidden =
            !search.value.length;

        empty.hidden =
            count !== 0;

        result.textContent =

            count +

            (
                count === 1
                    ? ' folder'
                    : ' folders'
            );
    }

    /* ================================================
       SEARCH EVENTS
    ================================================ */

    if (searchBox && search) {

        searchBox.hidden = false;

        search.addEventListener(

            'input',

            filterFolders
        );

        search.addEventListener(

            'keydown',

            function (e) {

                if (e.key === 'Escape') {

                    search.value = '';

                    filterFolders();
                }

                if (e.key === 'Enter') {

                    e.preventDefault();

                    search.blur();
                }
            }
        );

        clear.addEventListener(

            'click',

            function () {

                search.value = '';

                filterFolders();

                search.focus();
            }
        );

        filterFolders();
    }

    /* ================================================
       GRID / LIST VIEW
    ================================================ */

    function setLayout(layout, save = true) {

        if (!viewSwitch) {

            return;
        }

        const list =
            layout === 'list';

        grid.classList.toggle(

            'is-list',

            list
        );

        gridButton.classList.toggle(

            'is-active',

            !list
        );

        listButton.classList.toggle(

            'is-active',

            list
        );

        gridButton.setAttribute(

            'aria-pressed',

            String(!list)
        );

        listButton.setAttribute(

            'aria-pressed',

            String(list)
        );

        if (save) {

            try {

                localStorage.setItem(

                    layoutKey,

                    list ? 'list' : 'grid'
                );

            } catch (e) {

                // Folder library remains usable.
            }
        }
    }

    if (viewSwitch) {

        viewSwitch.hidden = false;

        let layout = 'grid';

        try {

            layout =
                localStorage.getItem(layoutKey) ||
                'grid';

        } catch (e) {}

        setLayout(
            layout,
            false
        );

        gridButton.addEventListener(

            'click',

            () => setLayout('grid')
        );

        listButton.addEventListener(

            'click',

            () => setLayout('list')
        );
    }

    /* ================================================
       TOUCH RIPPLE EFFECT
    ================================================ */

    root.querySelectorAll(

        '.sf-ripple-target'

    ).forEach(function (element) {

        element.addEventListener(

            'pointerdown',

            function (e) {

                if (

                    reducedMotion.matches ||

                    !e.isPrimary ||

                    (
                        e.pointerType === 'mouse' &&
                        e.button !== 0
                    )

                ) {

                    return;
                }

                const rect =
                    element.getBoundingClientRect();

                const size =
                    Math.hypot(
                        rect.width,
                        rect.height
                    ) * 2;

                const ripple =
                    document.createElement('span');

                ripple.className =
                    'sf-ripple';

                ripple.style.width =
                    ripple.style.height =
                    size + 'px';

                ripple.style.left =

                    (
                        e.clientX -
                        rect.left -
                        size / 2
                    ) + 'px';

                ripple.style.top =

                    (
                        e.clientY -
                        rect.top -
                        size / 2
                    ) + 'px';

                element.appendChild(ripple);

                ripple.addEventListener(

                    'animationend',

                    () => ripple.remove(),

                    {
                        once:true
                    }
                );

                /*
                   Cleanup fallback.
                */

                setTimeout(

                    () => ripple.remove(),

                    650
                );

            },

            {
                passive:true
            }
        );
    });

    /* ================================================
       REALISTIC FOLDER OPENING

       Papers move upward and the front folder
       moves slightly downward.

       Original destination remains unchanged.
    ================================================ */

    cards.forEach(function (card) {

        card.addEventListener(

            'click',

            function (e) {

                /*
                   Preserve normal browser behavior
                   for modified clicks.
                */

                if (

                    e.defaultPrevented ||

                    e.ctrlKey ||

                    e.metaKey ||

                    e.shiftKey ||

                    e.altKey ||

                    e.button !== 0

                ) {

                    return;
                }

                /*
                   Avoid duplicate navigation.
                */

                if (navigating) {

                    e.preventDefault();

                    return;
                }

                if (reducedMotion.matches) {

                    return;
                }

                e.preventDefault();

                navigating = true;

                card.classList.add(

                    'is-opening'
                );

                const destination =
                    card.href;

                navigationTimer = setTimeout(

                    function () {

                        navigationTimer = null;

                        window.location.href =
                            destination;
                    },

                    300
                );
            }
        );
    });

    /* ================================================
       RESET ANIMATION WHEN RETURNING
    ================================================ */

    function resetNavigation() {

        if (navigationTimer !== null) {

            clearTimeout(
                navigationTimer
            );

            navigationTimer = null;
        }

        navigating = false;

        cards.forEach(

            card => card.classList.remove(
                'is-opening'
            )
        );

        root.querySelectorAll(

            '.sf-ripple'

        ).forEach(

            ripple => ripple.remove()
        );
    }

    window.addEventListener(

        'pagehide',

        resetNavigation
    );

    window.addEventListener(

        'pageshow',

        function () {

            resetNavigation();

            filterFolders();
        }
    );

})();

</script>

<!-- ==================================================
     COMMON FIXED BOTTOM NAVIGATION
=================================================== -->

<?php

require_once __DIR__ . '/../bottom_nav.php';

?>

<!-- EXISTING GLOBAL LANGUAGE ENGINE -->

<script src="/student/global-language.js"></script>

</body>

</html>