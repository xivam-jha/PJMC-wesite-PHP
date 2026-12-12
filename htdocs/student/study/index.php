<?php

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);

/*
=========================================================
PJMC STUDENT ERP
Digital Bookshelf 2.1
Pawan Jha Mathematics Edition

File: student/study/index.php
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

$student_id = (int)$_SESSION['student_id'];

/* =====================================================
   STUDENT DETAILS
===================================================== */

$stmt = $conn->prepare("
    SELECT class, student_name
    FROM students
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$student_id]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    $_SESSION = [];
    session_destroy();

    header("Location: ../login.php");
    exit;
}

$class = $student['class'];

/* =====================================================
   HTML ESCAPE
===================================================== */

function pjmcStudyEscape($value) {

    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/* =====================================================
   SUBJECT CONFIGURATION

   Individual book design and inside-page content.
===================================================== */

$subjects = [

    "Mathematics" => [
        "color" => "#3269d2",
        "light" => "#80aaff",
        "dark"  => "#17418d",
        "art"   => "mathematics",
        "page"  => "a² + b² = c²",
        "quote" => "Learn. Think. Solve.",
        "mode"  => "text"
    ],

    "Science" => [
        "color" => "#168b78",
        "light" => "#72d5b9",
        "dark"  => "#075e51",
        "art"   => "science",
        "page"  => "F = ma",
        "quote" => "Discover the world.",
        "mode"  => "text"
    ],

    "English" => [
        "color" => "#9365c8",
        "light" => "#c5a0ee",
        "dark"  => "#633a9a",
        "art"   => "english",
        "page"  => "Aa",
        "quote" => "Words create worlds.",
        "mode"  => "text"
    ],

    "Hindi" => [
        "color" => "#d58a31",
        "light" => "#f5be71",
        "dark"  => "#a15c17",
        "art"   => "hindi",
        "page"  => "अ आ इ",
        "quote" => "ज्ञान ही प्रकाश है।",
        "mode"  => "text"
    ],

    "Social Science" => [
        "color" => "#537ca8",
        "light" => "#9abfdf",
        "dark"  => "#315477",
        "art"   => "social",
        "page"  => "",
        "quote" => "Understand society.",
        "mode"  => "art"
    ],

    "Maithili" => [
        "color" => "#bd6187",
        "light" => "#efa9c5",
        "dark"  => "#8e365e",
        "art"   => "maithili",
        "page"  => "मैथिली",
        "quote" => "विद्या जीवनक प्रकाश अछि।",
        "mode"  => "text"
    ],

    "Physics" => [
        "color" => "#4e58bd",
        "light" => "#999fee",
        "dark"  => "#303984",
        "art"   => "physics",
        "page"  => "E = mc²",
        "quote" => "Explore the universe.",
        "mode"  => "text"
    ],

    "Chemistry" => [
        "color" => "#159aaa",
        "light" => "#75d8df",
        "dark"  => "#086775",
        "art"   => "chemistry",
        "page"  => "H₂O",
        "quote" => "The science of matter.",
        "mode"  => "text"
    ],

    "Biology" => [
        "color" => "#639b42",
        "light" => "#a7d681",
        "dark"  => "#3b6c24",
        "art"   => "biology",
        "page"  => "",
        "quote" => "Discover life.",
        "mode"  => "art"
    ],

    "History" => [
        "color" => "#a37b5b",
        "light" => "#d9b89a",
        "dark"  => "#745039",
        "art"   => "history",
        "page"  => "",
        "quote" => "Learn from the past.",
        "mode"  => "art"
    ],

    "Geography" => [
        "color" => "#168c91",
        "light" => "#83d2d0",
        "dark"  => "#0d5c64",
        "art"   => "geography",
        "page"  => "",
        "quote" => "Explore our planet.",
        "mode"  => "art"
    ],

    "Political Science" => [
        "color" => "#425875",
        "light" => "#8da7c8",
        "dark"  => "#26384f",
        "art"   => "political",
        "page"  => "",
        "quote" => "Rights and responsibilities.",
        "mode"  => "art"
    ],

    "Economics" => [
        "color" => "#b18b35",
        "light" => "#e8cc79",
        "dark"  => "#7e6020",
        "art"   => "economics",
        "page"  => "",
        "quote" => "Every choice matters.",
        "mode"  => "art"
    ],

    "Business Studies" => [
        "color" => "#69788e",
        "light" => "#aebed2",
        "dark"  => "#414f65",
        "art"   => "business",
        "page"  => "",
        "quote" => "Think. Plan. Build.",
        "mode"  => "art"
    ],

    "Accountancy" => [
        "color" => "#a94d63",
        "light" => "#df91a3",
        "dark"  => "#763044",
        "art"   => "accountancy",
        "page"  => "Assets = Liabilities + Equity",
        "quote" => "Every number counts.",
        "mode"  => "equation"
    ]
];

/* =====================================================
   SUBJECT SVG ARTWORK
===================================================== */

function pjmcSubjectArtwork($type) {

    $artworks = [

        "mathematics" => '
            <g fill="currentColor"
               stroke="none"
               font-family="Georgia,serif"
               font-size="28"
               font-weight="bold"
               text-anchor="middle">

                <text x="30" y="43">π</text>
                <text x="69" y="43">√</text>
                <text x="30" y="78">+</text>
                <text x="69" y="78">×</text>
            </g>
        ',

        "science" => '
            <path d="M36 17 H64
                     M41 17 V40
                     L23 73
                     Q17 86 31 88
                     H69
                     Q83 86 77 73
                     L59 40 V17"/>

            <path d="M32 62 H68"/>

            <circle cx="44" cy="70" r="4"/>
            <circle cx="59" cy="78" r="3"/>
            <circle cx="51" cy="29" r="3"/>
        ',

        "english" => '
            <text x="50" y="65"
                  fill="currentColor"
                  stroke="none"
                  font-family="Georgia,serif"
                  font-size="48"
                  text-anchor="middle">Aa</text>

            <path d="M24 77 H76"/>
        ',

        "hindi" => '
            <text x="50" y="68"
                  fill="currentColor"
                  stroke="none"
                  font-size="54"
                  font-weight="bold"
                  text-anchor="middle">अ</text>

            <path d="M24 82 H76"/>
        ',

        "social" => '
            <circle cx="50" cy="50" r="34"/>
            <ellipse cx="50" cy="50" rx="16" ry="34"/>

            <path d="M16 50 H84
                     M23 31 H77
                     M23 69 H77
                     M50 16 V84"/>
        ',

        "maithili" => '
            <text x="50" y="66"
                  fill="currentColor"
                  stroke="none"
                  font-size="49"
                  font-weight="bold"
                  text-anchor="middle">म</text>

            <path d="M25 80 H75"/>
        ',

        "physics" => '
            <ellipse cx="50" cy="50" rx="39" ry="15"/>

            <ellipse cx="50" cy="50" rx="39" ry="15"
                     transform="rotate(60 50 50)"/>

            <ellipse cx="50" cy="50" rx="39" ry="15"
                     transform="rotate(120 50 50)"/>

            <circle cx="50" cy="50" r="6"
                    fill="currentColor"/>
        ',

        "chemistry" => '
            <path d="M50 19
                     L79 35
                     V67
                     L50 83
                     L21 67
                     V35 Z"/>

            <path d="M50 19 V50
                     M21 35 L50 50
                     L79 35
                     M50 50 V83"/>

            <circle cx="50" cy="19" r="6"/>
            <circle cx="79" cy="35" r="6"/>
            <circle cx="79" cy="67" r="6"/>
            <circle cx="50" cy="83" r="6"/>
            <circle cx="21" cy="67" r="6"/>
            <circle cx="21" cy="35" r="6"/>
            <circle cx="50" cy="50" r="6"/>
        ',

        "biology" => '
            <path d="M29 12
                     C29 43 71 56 71 88

                     M71 12
                     C71 43 29 56 29 88"/>

            <path d="M31 22 H69
                     M36 34 H64
                     M45 45 H55
                     M45 55 H55
                     M36 66 H64
                     M31 78 H69"/>
        ',

        "history" => '
            <path d="M15 43
                     L50 18
                     L85 43 Z"/>

            <path d="M19 84 H81
                     M15 90 H85
                     M24 48 V79
                     M41 48 V79
                     M59 48 V79
                     M76 48 V79"/>

            <path d="M21 48 H79
                     M21 79 H79"/>
        ',

        "geography" => '
            <circle cx="50" cy="48" r="35"/>

            <path d="M19 64
                     L38 34
                     L53 54
                     L66 40
                     L82 64"/>

            <path d="M31 45 L38 34 L45 45"/>

            <path d="M26 73
                     Q50 82 74 73"/>

            <circle cx="64" cy="28" r="5"/>
        ',

        "political" => '
            <path d="M21 43
                     Q50 2 79 43"/>

            <path d="M50 15 V8
                     H67 V19 H50"/>

            <path d="M15 43 H85
                     V50 H15 Z"/>

            <path d="M22 50 V80
                     M36 50 V80
                     M50 50 V80
                     M64 50 V80
                     M78 50 V80

                     M15 80 H85
                     M11 88 H89"/>
        ',

        "economics" => '
            <path d="M15 13 V85 H88"/>

            <path d="M24 23 L78 75"
                  stroke-width="4"/>

            <path d="M24 75 L78 23"
                  stroke-width="4"/>

            <circle cx="51" cy="49"
                    r="4"
                    fill="currentColor"/>

            <path d="M51 49 V85
                     M15 49 H51"
                  stroke-dasharray="4 4"/>

            <g fill="currentColor"
               stroke="none"
               font-family="Georgia"
               font-size="12">

                <text x="78" y="18">S</text>
                <text x="80" y="80">D</text>
            </g>
        ',

        "business" => '
            <rect x="12" y="33"
                  width="76" height="50" rx="8"/>

            <path d="M36 33 V23
                     Q36 18 42 18
                     H58
                     Q64 18 64 23
                     V33"/>

            <path d="M12 51
                     Q50 68 88 51"/>

            <rect x="43" y="52"
                  width="14" height="12" rx="2"/>
        ',

        "accountancy" => '
            <rect x="24" y="11"
                  width="52" height="78" rx="7"/>

            <rect x="33" y="20"
                  width="34" height="17" rx="3"/>

            <path d="M35 49 H40
                     M48 49 H53
                     M61 49 H66

                     M35 62 H40
                     M48 62 H53
                     M61 62 H66

                     M35 75 H40
                     M48 75 H53
                     M61 75 H66"/>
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
   FETCH ALL MATERIAL COUNTS IN ONE QUERY
===================================================== */

$subjectNames = array_keys($subjects);

$countParts = [];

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
    FROM study_material
    WHERE FIND_IN_SET(?, class)
";

$countStmt = $conn->prepare($countSql);

$countParams = $subjectNames;
$countParams[] = $class;

$countStmt->execute($countParams);

$countRow = $countStmt->fetch(PDO::FETCH_ASSOC);

$materialCounts = [];
$totalMaterials = 0;
$availableSubjects = 0;

foreach ($subjectNames as $index => $subject) {

    $total = (int)($countRow['subject_' . $index] ?? 0);

    $materialCounts[$subject] = $total;

    $totalMaterials += $total;

    if ($total > 0) {
        $availableSubjects++;
    }
}

$totalSubjects = count($subjects);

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

<title>Study Materials | PJMC</title>

<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>

<link
    rel="stylesheet"
    href="../assets/css/student.css"
>

<style>

/* =====================================================
   DIGITAL BOOKSHELF THEME
===================================================== */

body {
    margin: 0;
    background: #edf1f7 !important;
    background-attachment: scroll !important;
    -webkit-tap-highlight-color: transparent;
}

#pjmcBookshelf {

    --bsf-bg: #edf1f7;
    --bsf-surface: #f4f7fc;
    --bsf-text: #26374e;
    --bsf-muted: #78879b;
    --bsf-primary: #2563eb;

    --bsf-shadow:
        7px 7px 17px rgba(158,173,194,.32),
        -7px -7px 17px rgba(255,255,255,.94);

    --bsf-inset:
        inset 3px 3px 7px #dbe3ef,
        inset -3px -3px 7px #fff;

    min-height: 100vh;
    color: var(--bsf-text);
    font-family: Arial, sans-serif;

    padding-bottom:
        calc(105px + env(safe-area-inset-bottom,0px));
}

#pjmcBookshelf * {
    box-sizing: border-box;
}

#pjmcBookshelf [hidden] {
    display: none !important;
}

/* =====================================================
   STICKY HEADER
===================================================== */

.bsf-header {
    position: sticky;
    top: 0;
    z-index: 90;

    background: rgba(237,241,247,.94);

    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);

    border-bottom: 1px solid rgba(255,255,255,.9);
}

.bsf-header-inner {
    max-width: 1280px;
    margin: auto;

    display: flex;
    align-items: center;
    justify-content: space-between;

    gap: 14px;
    padding: 17px 22px;
}

.bsf-header-info {
    min-width: 0;
    flex: 1;
}

.bsf-heading {
    font-size: 25px;
    font-weight: 800;
    letter-spacing: -.6px;
    margin: 0;
    color: var(--bsf-text);
}

.bsf-student {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 5px;

    margin-top: 5px;

    font-size: 12px;
    line-height: 1.4;
    color: var(--bsf-muted);

    overflow-wrap: anywhere;
}

.bsf-header-icon {
    flex-shrink: 0;

    width: 49px;
    height: 49px;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 17px;
    color: var(--bsf-primary);
    background: var(--bsf-surface);
    box-shadow: var(--bsf-shadow);

    font-size: 22px;
    border: 1px solid #fff;
}

/* =====================================================
   MAIN CONTAINER
===================================================== */

.bsf-container {
    max-width: 1280px;
    margin: auto;
    padding: 24px 22px;
}

/* =====================================================
   STATISTICS
===================================================== */

.bsf-statistics {

    display: grid;

    grid-template-columns:
        repeat(3,minmax(0,1fr));

    padding: 22px 12px;
    margin-bottom: 26px;

    border-radius: 26px;

    background:
        linear-gradient(145deg,#fafcff,#e8eef7);

    border: 1px solid #fff;
    box-shadow: var(--bsf-shadow);
}

.bsf-stat {
    position: relative;
    min-width: 0;
    text-align: center;
    padding: 3px 8px;
}

.bsf-stat:not(:last-child)::after {
    content: "";
    position: absolute;
    right: 0;
    top: 12%;
    height: 76%;
    width: 1px;
    background: #d9e1ed;
    box-shadow: 1px 0 0 #fff;
}

.bsf-stat-icon {
    color: #7593c3;
    font-size: 17px;
    margin-bottom: 8px;
}

.bsf-stat-value {
    font-size: 29px;
    font-weight: 800;
    line-height: 1.15;
    color: var(--bsf-primary);
    font-variant-numeric: tabular-nums;
}

.bsf-stat-label {
    font-size: 12px;
    color: var(--bsf-muted);
    margin-top: 5px;
    overflow-wrap: anywhere;
}

/* =====================================================
   RECENTLY OPENED
===================================================== */

.bsf-recent-section {
    margin-bottom: 25px;
}

.bsf-small-heading {
    margin: 0 0 12px;
    font-size: 15px;
    font-weight: 750;
    color: var(--bsf-text);
}

.bsf-recent-card {

    display: flex;
    align-items: center;
    gap: 14px;

    padding: 14px;

    border: 1px solid #fff;
    border-radius: 20px;

    background: var(--bsf-surface);
    box-shadow: var(--bsf-shadow);

    color: var(--bsf-text);
    text-decoration: none;

    transition: transform .18s ease;
}

.bsf-recent-card:hover {
    color: var(--bsf-text);
}

.bsf-recent-card:active {
    transform: scale(.98);
}

.bsf-recent-icon {
    width: 47px;
    height: 54px;
    flex-shrink: 0;

    border-radius: 5px 9px 9px 5px;

    color: #fff;

    background:
        linear-gradient(135deg,#7da7ff,#2563eb);

    display: flex;
    align-items: center;
    justify-content: center;

    box-shadow:
        inset 5px 0 0 rgba(0,0,0,.12),
        4px 4px 8px rgba(0,0,0,.13);
}

.bsf-recent-info {
    flex: 1;
    min-width: 0;
}

.bsf-recent-title {
    font-size: 15px;
    font-weight: 750;
    overflow-wrap: anywhere;
}

.bsf-recent-count {
    color: var(--bsf-muted);
    font-size: 12px;
    margin-top: 4px;
}

.bsf-recent-arrow {
    width: 36px;
    height: 36px;

    border-radius: 12px;
    flex-shrink: 0;

    background: #e7edf7;
    color: var(--bsf-primary);

    display: flex;
    align-items: center;
    justify-content: center;

    box-shadow: var(--bsf-inset);
}

/* =====================================================
   SEARCH
===================================================== */

.bsf-search {

    height: 52px;

    display: flex;
    align-items: center;

    gap: 12px;
    padding: 0 16px;

    margin-bottom: 22px;

    background: #e9eef6;
    border-radius: 17px;

    border: 1px solid rgba(255,255,255,.85);
    box-shadow: var(--bsf-inset);
}

.bsf-search:focus-within {
    border-color: #9dbbf0;
}

.bsf-search-icon {
    color: #8495ad;
    font-size: 16px;
}

.bsf-search input {

    width: 100%;
    height: 100%;

    flex: 1;
    min-width: 0;

    outline: none;
    border: none;
    padding: 0;

    background: transparent;
    color: var(--bsf-text);

    font-size: 14px;
}

.bsf-search input::placeholder {
    color: #8998ab;
}

.bsf-search input::-webkit-search-cancel-button {
    display: none;
}

.bsf-clear {
    width: 29px;
    height: 29px;

    display: flex;
    align-items: center;
    justify-content: center;

    border: 0;
    border-radius: 9px;

    color: #64758d;
    background: #dce5f1;

    cursor: pointer;
}

/* =====================================================
   SUBJECT SECTION
===================================================== */

.bsf-section-header {
    display: flex;
    align-items: center;
    justify-content: space-between;

    gap: 12px;
    margin-bottom: 16px;
}

.bsf-section-title {
    margin: 0;
    font-size: 21px;
    font-weight: 800;
    letter-spacing: -.4px;
}

/* =====================================================
   GRID / LIST SWITCH
===================================================== */

.bsf-view-switch {
    display: flex;
    align-items: center;

    gap: 4px;
    padding: 4px;

    border-radius: 13px;

    background: #e6ecf4;
    box-shadow: var(--bsf-inset);
}

.bsf-view-button {
    border: none;

    width: 34px;
    height: 34px;

    background: transparent;
    border-radius: 10px;

    color: #8291a7;
    cursor: pointer;

    transition:
        color .18s,
        background .18s,
        box-shadow .18s;
}

.bsf-view-button.is-active {
    background: #f9fbff;
    color: var(--bsf-primary);

    box-shadow:
        2px 2px 6px #cdd8e8,
        -2px -2px 6px #fff;
}

/* =====================================================
   FILTERS
===================================================== */

.bsf-filters {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 23px;
}

.bsf-filter {
    padding: 9px 15px;

    border-radius: 13px;
    border: 1px solid #fff;

    background: var(--bsf-surface);
    color: #708097;

    font-size: 12px;
    font-weight: 650;

    box-shadow:
        3px 3px 8px #d8e0ec,
        -3px -3px 8px #fff;

    cursor: pointer;
}

.bsf-filter.is-active {
    color: var(--bsf-primary);
    border-color: #adc7f5;
    background: #e6efff;

    box-shadow:
        inset 2px 2px 5px #d2e0f8,
        inset -2px -2px 5px #f8fbff;
}

/* =====================================================
   SUBJECT GRID
===================================================== */

.bsf-grid {
    display: grid;

    grid-template-columns:
        repeat(4,minmax(0,1fr));

    gap: 24px;
    align-items: stretch;
}

/* =====================================================
   PREMIUM SUBJECT CARD
===================================================== */

.bsf-subject {

    position: relative;

    display: flex;
    flex-direction: column;

    min-width: 0;
    padding: 16px;

    border: 1px solid #fff;
    border-radius: 24px;

    background:
        linear-gradient(145deg,#f9fbff,#edf2f8);

    box-shadow: var(--bsf-shadow);

    color: var(--bsf-text);
    text-decoration: none;

    cursor: pointer;

    transition:
        transform .22s ease,
        box-shadow .22s ease;

    isolation: isolate;

    -webkit-tap-highlight-color: transparent;
}

.bsf-subject:active {
    transform: scale(.975);
}

.bsf-subject:focus-visible {
    outline: 2px solid var(--book-color);
    outline-offset: 4px;
}

@media (hover:hover) {

    .bsf-subject:hover {

        color: var(--bsf-text);
        transform: translateY(-4px);

        box-shadow:
            10px 12px 24px rgba(158,173,194,.38),
            -6px -6px 16px #fff;
    }

    .bsf-subject:hover .bsf-book {

        transform:
            rotate(-4deg)
            translateY(-5px);
    }

    .bsf-subject:hover .bsf-subject-arrow {

        color: #fff;
        background: var(--book-color);
    }
}

/* =====================================================
   3D BOOK SCENE
===================================================== */

.bsf-book-scene {

    position: relative;

    display: flex;
    align-items: center;
    justify-content: center;

    height: 176px;
    margin-bottom: 12px;

    perspective: 800px;
    border-radius: 18px;

    background:
        radial-gradient(
            ellipse at center,
            var(--book-glow),
            transparent 70%
        );
}

.bsf-book-scene::after {

    content: "";

    position: absolute;

    bottom: 13px;
    left: 50%;

    width: 105px;
    height: 15px;

    transform: translateX(-50%);

    border-radius: 50%;
    background: var(--book-dark);

    opacity: .15;
    filter: blur(6px);

    pointer-events: none;
    z-index: -1;
}

/* =====================================================
   BOOK STRUCTURE
===================================================== */

.bsf-book {

    position: relative;

    width: 105px;
    height: 139px;

    flex-shrink: 0;

    transform-style: preserve-3d;
    transform: rotate(-5deg);

    transition: transform .3s ease;
}

.bsf-book-back {

    position: absolute;

    inset: 5px -5px -5px 3px;

    border-radius: 4px 9px 9px 4px;

    background: var(--book-dark);

    box-shadow:
        7px 9px 13px rgba(25,40,65,.19);
}

/* REALISTIC PAGE EDGES */

.bsf-book-pages {

    position: absolute;

    inset: 5px -2px -2px 8px;

    border-radius: 3px 7px 7px 3px;

    background:
        repeating-linear-gradient(
            0deg,
            #d4d7dc 0,
            #d4d7dc 1px,
            #fffdf7 1px,
            #fffdf7 3px
        );

    border-right: 1px solid #e0dfda;
}

/* =====================================================
   NEW PREMIUM INSIDE PAGE
   PAWAN JHA MATHEMATICS
===================================================== */

.bsf-book-paper {

    position: absolute;

    inset: 4px 2px 2px 7px;

    display: flex;
    flex-direction: column;

    align-items: center;
    justify-content: center;

    gap: 3px;

    padding: 9px 6px 7px 8px;

    border-radius: 3px 7px 7px 3px;

    overflow: hidden;

    color: #34435b;

    background:
        radial-gradient(
            ellipse at 70% 30%,
            rgba(255,255,255,.5),
            transparent 70%
        ),
        linear-gradient(
            90deg,
            #dcd6c8,
            #f9f5e9 14%,
            #fffdf5 48%,
            #f5efe0
        );

    box-shadow:
        inset 4px 0 6px rgba(65,50,20,.09),
        inset -1px 0 2px rgba(50,40,20,.06);
}

/* PAPER BORDER */

.bsf-book-paper::before {

    content: "";

    position: absolute;

    inset: 4px 4px 4px 6px;

    border: 1px solid rgba(170,141,77,.28);
    border-radius: 2px 4px 4px 2px;

    pointer-events: none;
}

/* PAPER WATERMARK */

.bsf-book-paper::after {

    content: "PJMC";

    position: absolute;

    top: 50%;
    left: 50%;

    transform:
        translate(-50%,-50%)
        rotate(-32deg);

    color: var(--book-color);

    font-family: Georgia,serif;
    font-size: 24px;
    font-weight: bold;
    letter-spacing: 2px;

    opacity: .035;

    pointer-events: none;
}

/* PAGE TOP MARK */

.bsf-page-top {

    position: relative;

    color: #968052;

    font-size: 5px;
    font-weight: 700;

    line-height: 1.15;
    letter-spacing: 2px;

    text-align: center;

    white-space: nowrap;
}

/* GOLDEN DIVIDER */

.bsf-page-gold-line {

    position: relative;

    width: 68%;

    height: 1px;

    flex-shrink: 0;

    background:
        linear-gradient(
            90deg,
            transparent,
            #b39a61,
            transparent
        );
}

/* PAWAN JHA SIGNATURE */

.bsf-page-brand {

    position: relative;

    margin-top: 1px;

    font-family:
        Georgia,
        "Times New Roman",
        serif;

    font-size: 12px;

    line-height: 1.1;

    font-style: italic;
    font-weight: 700;

    text-align: center;

    color: #243956;

    white-space: nowrap;
}

.bsf-page-brand-subtitle {

    position: relative;

    font-family: Georgia,serif;

    font-size: 5px;
    font-weight: 700;

    line-height: 1.2;
    letter-spacing: .9px;

    color: #776540;

    text-align: center;
    white-space: nowrap;
}

/* SUBJECT FORMULA OR ART */

.bsf-page-content {

    position: relative;

    display: flex;

    align-items: center;
    justify-content: center;

    width: 100%;

    flex: 1;

    min-height: 20px;
    max-height: 43px;

    color: var(--book-dark);

    text-align: center;
}

.bsf-page-formula {

    font-family:
        Georgia,
        "Times New Roman",
        serif;

    font-size: 12px;

    font-weight: 600;

    line-height: 1.15;

    text-align: center;

    overflow-wrap: anywhere;
}

.bsf-page-equation {

    font-family: Georgia,serif;

    font-size: 8px;

    line-height: 1.2;
    font-weight: 600;

    text-align: center;
}

.bsf-page-art {

    width: 32px;
    height: 32px;
}

.bsf-page-art svg {

    display: block;

    width: 100%;
    height: 100%;

    stroke-width: 2.5;
}

/* INSIDE PAGE MESSAGE */

.bsf-page-quote {

    position: relative;

    max-width: 100%;

    color: #655e50;

    font-family: Georgia,serif;
    font-style: italic;

    font-size: 7px;

    line-height: 1.2;

    text-align: center;

    overflow-wrap: anywhere;
}

/* FOOTER BRAND */

.bsf-page-footer {

    position: relative;

    display: flex;

    align-items: center;
    justify-content: center;

    gap: 3px;

    font-family: Georgia,serif;

    font-weight: 700;
    font-size: 5px;

    line-height: 1;

    letter-spacing: 1px;

    color: #8a7954;

    white-space: nowrap;
}

.bsf-page-footer-mark {

    display: inline-flex;

    align-items: center;
    justify-content: center;

    width: 9px;
    height: 9px;

    border: 1px solid #ac9662;

    border-radius: 50%;

    font-size: 6px;

    letter-spacing: 0;
}

/* =====================================================
   FRONT COVER
===================================================== */

.bsf-book-cover {

    position: absolute;

    inset: 0;

    transform-origin: left center;
    transform-style: preserve-3d;

    transition:
        transform .32s cubic-bezier(.2,.7,.25,1);

    border-radius: 5px 9px 9px 5px;
}

.bsf-cover-front,
.bsf-cover-inside {

    position: absolute;

    inset: 0;

    border-radius: inherit;

    backface-visibility: hidden;
    -webkit-backface-visibility: hidden;
}

.bsf-cover-front {

    display: flex;
    flex-direction: column;

    align-items: center;
    justify-content: center;

    overflow: hidden;

    color: #fff;

    background:
        linear-gradient(
            135deg,
            var(--book-light),
            var(--book-color) 45%,
            var(--book-dark)
        );

    box-shadow:
        inset 1px 1px 2px rgba(255,255,255,.6),
        inset -2px -2px 3px rgba(0,0,0,.12);
}

/* BOOK SPINE */

.bsf-cover-front::before {

    content: "";

    position: absolute;

    top: 0;
    bottom: 0;
    left: 0;

    width: 10px;

    border-radius: 5px 0 0 5px;

    background:
        linear-gradient(
            90deg,
            var(--book-dark),
            rgba(255,255,255,.18),
            var(--book-dark)
        );

    box-shadow:
        1px 0 3px rgba(0,0,0,.12);
}

/* COVER FRAME */

.bsf-cover-front::after {

    content: "";

    position: absolute;

    inset: 9px 8px 9px 17px;

    border: 1px solid rgba(255,255,255,.36);
    border-radius: 4px;

    pointer-events: none;
}

/* =====================================================
   INSIDE COVER BRANDING
===================================================== */

.bsf-cover-inside {

    display: flex;
    flex-direction: column;

    align-items: center;
    justify-content: center;

    gap: 7px;

    padding: 10px;

    overflow: hidden;

    background:
        linear-gradient(
            115deg,
            var(--book-dark),
            var(--book-color),
            var(--book-dark)
        );

    transform: rotateY(180deg);

    border: 1px solid rgba(255,255,255,.24);
}

.bsf-cover-inside::before {

    content: "";

    position: absolute;

    inset: 7px;

    border: 1px solid rgba(255,235,180,.35);
    border-radius: 4px;

    pointer-events: none;
}

.bsf-inside-logo {

    position: relative;

    width: 29px;
    height: 29px;

    display: flex;

    align-items: center;
    justify-content: center;

    border-radius: 50%;

    border: 1px solid rgba(255,235,180,.75);

    font-family: Georgia,serif;
    font-size: 17px;

    color: #f6e5b8;

    box-shadow:
        inset 0 0 7px rgba(255,230,170,.1);
}

.bsf-inside-pjmc {

    font-family: Georgia,serif;

    font-size: 8px;

    font-weight: 700;
    letter-spacing: 3px;

    color: #f7e8c5;
}

/* =====================================================
   SUBJECT ARTWORK
===================================================== */

.bsf-book-art {

    position: relative;

    z-index: 2;

    width: 63px;
    height: 63px;

    margin-left: 7px;

    color: rgba(255,255,255,.97);

    filter:
        drop-shadow(0 2px 2px rgba(0,0,0,.15));
}

.bsf-book-art svg {

    display: block;

    width: 100%;
    height: 100%;
}

.bsf-book-label {

    position: relative;

    z-index: 2;

    width: 78%;

    margin-top: 8px;
    margin-left: 7px;

    padding: 0 3px;

    color: rgba(255,255,255,.95);

    text-align: center;

    font-size: 8px;
    font-weight: 700;

    line-height: 1.35;
    letter-spacing: .7px;

    text-transform: uppercase;

    overflow-wrap: anywhere;
}

/* =====================================================
   BOOK OPENING ANIMATION
===================================================== */

.bsf-subject.is-opening {

    z-index: 5;
}

.bsf-subject.is-opening .bsf-book {

    transform:
        translateX(27px)
        rotate(0deg)
        scale(1.035);
}

.bsf-subject.is-opening .bsf-book-cover {

    transform: rotateY(-150deg);
}

.bsf-subject.is-opening .bsf-subject-arrow {

    background: var(--book-color);
    color: #fff;
}

/* =====================================================
   SUBJECT DETAILS
===================================================== */

.bsf-subject-info {

    display: flex;
    flex-direction: column;

    flex: 1;
    min-width: 0;
}

.bsf-subject-title {

    font-size: 17px;

    line-height: 1.4;
    font-weight: 750;

    margin: 0;
    color: var(--bsf-text);

    overflow-wrap: anywhere;
}

.bsf-subject-bottom {

    display: flex;
    align-items: center;
    justify-content: space-between;

    gap: 8px;

    margin-top: auto;
    padding-top: 10px;
}

.bsf-material-count {

    display: flex;
    align-items: center;
    flex-wrap: wrap;

    gap: 4px;

    font-size: 12px;

    color: var(--bsf-muted);
}

.bsf-availability-dot {

    width: 6px;
    height: 6px;

    border-radius: 50%;

    flex-shrink: 0;

    background: #b7c1cf;
}

.bsf-subject.has-material .bsf-availability-dot {

    background: #2fba83;
}

.bsf-subject-arrow {

    display: flex;
    align-items: center;
    justify-content: center;

    width: 34px;
    height: 34px;

    border-radius: 11px;

    flex-shrink: 0;

    color: var(--book-color);
    background: var(--book-glow);

    transition:
        background .2s ease,
        color .2s ease;

    border: 1px solid rgba(255,255,255,.85);
}

/* =====================================================
   LIST VIEW
===================================================== */

.bsf-grid.is-list {

    grid-template-columns: 1fr;

    gap: 13px;
}

.bsf-grid.is-list .bsf-subject {

    flex-direction: row;
    align-items: center;

    gap: 15px;

    padding: 12px 15px;

    border-radius: 20px;
}

.bsf-grid.is-list .bsf-book-scene {

    width: 75px;
    height: 83px;

    margin: 0;
    flex-shrink: 0;

    border-radius: 14px;
}

.bsf-grid.is-list .bsf-book {

    transform:
        scale(.49)
        rotate(-5deg);
}

.bsf-grid.is-list .bsf-book-scene::after {

    width: 55px;
    bottom: 2px;
}

.bsf-grid.is-list .bsf-subject-title {

    font-size: 16px;
}

.bsf-grid.is-list .bsf-subject-bottom {

    padding-top: 5px;
}

.bsf-grid.is-list .bsf-subject.is-opening .bsf-book {

    transform:
        translateX(10px)
        scale(.49)
        rotate(0deg);
}

/* =====================================================
   EMPTY STATE
===================================================== */

.bsf-empty {

    grid-column: 1 / -1;

    text-align: center;

    padding: 46px 20px;

    background: var(--bsf-surface);

    border: 1px solid #fff;
    border-radius: 25px;

    box-shadow: var(--bsf-shadow);
}

.bsf-empty-icon {

    display: flex;
    align-items: center;
    justify-content: center;

    width: 75px;
    height: 75px;

    margin: 0 auto 20px;

    border-radius: 23px;

    background: #eaf0f8;

    color: #7693bf;
    font-size: 29px;

    box-shadow: var(--bsf-inset);
}

.bsf-empty-title {

    font-size: 18px;
    font-weight: 750;

    margin-bottom: 8px;
}

.bsf-empty-text {

    font-size: 13px;
    color: var(--bsf-muted);

    margin: 0;
}

/* =====================================================
   TABLET RESPONSIVE
===================================================== */

@media (max-width: 1000px) {

    .bsf-grid {

        grid-template-columns:
            repeat(3,minmax(0,1fr));

        gap: 18px;
    }
}

/* =====================================================
   MOBILE RESPONSIVE
===================================================== */

@media (max-width: 650px) {

    .bsf-header-inner {
        padding: 13px 15px;
    }

    .bsf-heading {
        font-size: 22px;
    }

    .bsf-student {
        font-size: 11px;
    }

    .bsf-header-icon {
        width: 43px;
        height: 43px;
        border-radius: 14px;
        font-size: 19px;
    }

    .bsf-container {
        padding: 20px 13px;
    }

    .bsf-statistics {
        padding: 17px 6px;
        border-radius: 22px;
        margin-bottom: 23px;
    }

    .bsf-stat-value {
        font-size: 25px;
    }

    .bsf-stat-label {
        font-size: 10px;
    }

    .bsf-stat-icon {
        font-size: 14px;
    }

    .bsf-search {
        height: 48px;
    }

    .bsf-section-title {
        font-size: 19px;
    }

    .bsf-grid {

        grid-template-columns:
            repeat(2,minmax(0,1fr));

        gap: 14px;
    }

    .bsf-subject {
        padding: 11px;
        border-radius: 20px;
    }

    .bsf-book-scene {

        height: 149px;
        margin-bottom: 9px;
        border-radius: 14px;
    }

    .bsf-book {
        width: 91px;
        height: 120px;
    }

    .bsf-book-art {
        width: 53px;
        height: 53px;
    }

    .bsf-book-label {
        font-size: 7px;
        letter-spacing: .45px;
    }

    /* MOBILE INSIDE PAGE */

    .bsf-book-paper {

        padding: 7px 4px 5px 6px;

        gap: 2px;
    }

    .bsf-page-brand {
        font-size: 10px;
    }

    .bsf-page-brand-subtitle {
        font-size: 4.5px;
        letter-spacing: .55px;
    }

    .bsf-page-top {
        font-size: 4.5px;
    }

    .bsf-page-formula {
        font-size: 10px;
    }

    .bsf-page-equation {
        font-size: 7px;
    }

    .bsf-page-art {
        width: 27px;
        height: 27px;
    }

    .bsf-page-quote {
        font-size: 6px;
    }

    .bsf-page-footer {
        font-size: 4.5px;
    }

    .bsf-page-footer-mark {
        width: 8px;
        height: 8px;
        font-size: 5px;
    }

    .bsf-subject-title {
        font-size: 14px;
    }

    .bsf-material-count {
        font-size: 10px;
    }

    .bsf-subject-arrow {
        width: 28px;
        height: 28px;
        border-radius: 9px;
        font-size: 11px;
    }

    .bsf-subject-bottom {
        padding-top: 8px;
    }

    .bsf-grid.is-list .bsf-book {

        transform:
            scale(.58)
            rotate(-5deg);
    }

    .bsf-grid.is-list .bsf-subject.is-opening .bsf-book {

        transform:
            translateX(10px)
            scale(.58)
            rotate(0deg);
    }
}

/* =====================================================
   EXTRA SMALL MOBILE
===================================================== */

@media (max-width: 340px) {

    .bsf-container {
        padding-left: 10px;
        padding-right: 10px;
    }

    .bsf-grid {
        gap: 10px;
    }

    .bsf-subject {
        padding: 8px;
    }

    .bsf-book-scene {
        height: 135px;
    }

    .bsf-book {
        width: 82px;
        height: 109px;
    }

    .bsf-book-art {
        width: 47px;
        height: 47px;
    }

    .bsf-subject-title {
        font-size: 12px;
    }

    .bsf-material-count {
        font-size: 9px;
    }

    .bsf-page-brand {
        font-size: 9px;
    }

    .bsf-page-brand-subtitle {
        font-size: 4px;
    }

    .bsf-page-formula {
        font-size: 9px;
    }

    .bsf-page-art {
        width: 23px;
        height: 23px;
    }

    .bsf-page-quote {
        font-size: 5.5px;
    }
}

/* =====================================================
   LIGHT PAGE ENTRY
===================================================== */

@keyframes bsfEnter {

    from {
        opacity: 0;
        transform: translateY(6px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.bsf-statistics,
.bsf-grid {

    animation:
        bsfEnter .28s ease-out both;
}

/* =====================================================
   ACCESSIBILITY
===================================================== */

.bsf-filter:focus-visible,
.bsf-view-button:focus-visible,
.bsf-recent-card:focus-visible,
.bsf-clear:focus-visible {

    outline: 2px solid #80a7f5;
    outline-offset: 3px;
}

@media (prefers-reduced-motion: reduce) {

    #pjmcBookshelf * {

        animation: none !important;
        transition: none !important;
    }
}

</style>

</head>

<body>

<div class="main-content">

<main id="pjmcBookshelf">

    <!-- HEADER -->

    <header class="bsf-header">

        <div class="bsf-header-inner">

            <div class="bsf-header-info">

                <h1 class="bsf-heading">
                    Study Materials
                </h1>

                <div class="bsf-student">

                    <span>

                        <?= pjmcStudyEscape(
                            $student['student_name']
                        ) ?>

                    </span>

                    <span aria-hidden="true">·</span>

                    <span>

                        Class <?= pjmcStudyEscape($class) ?>

                    </span>

                </div>

            </div>

            <div class="bsf-header-icon"
                 aria-hidden="true">

                <i class="fa-solid fa-book-open"></i>

            </div>

        </div>

    </header>

    <div class="bsf-container">

        <!-- STATISTICS -->

        <section class="bsf-statistics"
                 aria-label="Study overview">

            <div class="bsf-stat">

                <div class="bsf-stat-icon">

                    <i class="fa-solid fa-book"></i>

                </div>

                <div class="bsf-stat-value">

                    <?= $totalSubjects ?>

                </div>

                <div class="bsf-stat-label">
                    Subjects
                </div>

            </div>

            <div class="bsf-stat">

                <div class="bsf-stat-icon">

                    <i class="fa-regular fa-file-lines"></i>

                </div>

                <div class="bsf-stat-value">

                    <?= $totalMaterials ?>

                </div>

                <div class="bsf-stat-label">
                    Materials
                </div>

            </div>

            <div class="bsf-stat">

                <div class="bsf-stat-icon">

                    <i class="fa-regular fa-circle-check"></i>

                </div>

                <div class="bsf-stat-value">

                    <?= $availableSubjects ?>

                </div>

                <div class="bsf-stat-label">
                    Available
                </div>

            </div>

        </section>

        <!-- RECENTLY OPENED -->

        <section class="bsf-recent-section"
                 id="bsfRecentSection"
                 hidden>

            <h2 class="bsf-small-heading">
                Recently Opened
            </h2>

            <a class="bsf-recent-card"
               id="bsfRecentCard"
               href="#">

                <div class="bsf-recent-icon"
                     id="bsfRecentIcon">

                    <i class="fa-solid fa-book-open"></i>

                </div>

                <div class="bsf-recent-info">

                    <div class="bsf-recent-title"
                         id="bsfRecentTitle"></div>

                    <div class="bsf-recent-count"
                         id="bsfRecentCount"></div>

                </div>

                <div class="bsf-recent-arrow">

                    <i class="fa-solid fa-arrow-right"></i>

                </div>

            </a>

        </section>

        <!-- SEARCH -->

        <div class="bsf-search"
             id="bsfSearchBox"
             hidden>

            <i class="fa-solid fa-magnifying-glass bsf-search-icon"></i>

            <input
                type="search"
                id="bsfSearchInput"
                placeholder="Search subjects"
                aria-label="Search subjects"
                autocomplete="off"
                spellcheck="false"
            >

            <button
                type="button"
                class="bsf-clear"
                id="bsfClearSearch"
                aria-label="Clear search"
                hidden
            >

                <i class="fa-solid fa-xmark"></i>

            </button>

        </div>

        <!-- SUBJECT HEADER -->

        <div class="bsf-section-header">

            <h2 class="bsf-section-title">
                Your Subjects
            </h2>

            <div class="bsf-view-switch"
                 id="bsfViewSwitch"
                 hidden>

                <button
                    type="button"
                    class="bsf-view-button is-active"
                    id="bsfGridButton"
                    aria-label="Grid view"
                    aria-pressed="true"
                >

                    <i class="fa-solid fa-table-cells-large"></i>

                </button>

                <button
                    type="button"
                    class="bsf-view-button"
                    id="bsfListButton"
                    aria-label="List view"
                    aria-pressed="false"
                >

                    <i class="fa-solid fa-list"></i>

                </button>

            </div>

        </div>

        <!-- FILTERS -->

        <div class="bsf-filters"
             id="bsfFilters"
             hidden>

            <button
                type="button"
                class="bsf-filter is-active"
                data-filter="all"
                aria-pressed="true"
            >
                All Subjects
            </button>

            <button
                type="button"
                class="bsf-filter"
                data-filter="available"
                aria-pressed="false"
            >
                Available
            </button>

        </div>

        <!-- DIGITAL BOOKSHELF -->

        <div class="bsf-grid"
             id="bsfSubjectGrid">

            <?php foreach ($subjects as $subject => $design) {

                $total = $materialCounts[$subject] ?? 0;

                $color = $design['color'];
                $light = $design['light'];
                $dark = $design['dark'];

            ?>

                <a

                    href="folders.php?subject=<?= urlencode($subject) ?>"

                    class="bsf-subject <?= $total > 0 ? 'has-material' : '' ?>"

                    data-subject="<?= pjmcStudyEscape($subject) ?>"

                    data-count="<?= (int)$total ?>"

                    data-color="<?= pjmcStudyEscape($color) ?>"

                    data-light="<?= pjmcStudyEscape($light) ?>"

                    style="
                        --book-color:<?= pjmcStudyEscape($color) ?>;
                        --book-light:<?= pjmcStudyEscape($light) ?>;
                        --book-dark:<?= pjmcStudyEscape($dark) ?>;
                        --book-glow:<?= pjmcStudyEscape($light) ?>38;
                    "

                    aria-label="<?= pjmcStudyEscape(
                        $subject . ', ' . $total . ' materials'
                    ) ?>"
                >

                    <!-- 3D BOOK -->

                    <div class="bsf-book-scene"
                         aria-hidden="true">

                        <div class="bsf-book">

                            <!-- BACK COVER -->

                            <div class="bsf-book-back"></div>

                            <!-- PAGE EDGES -->

                            <div class="bsf-book-pages"></div>

                            <!-- =========================
                                 NEW BRANDED INSIDE PAGE
                            ========================== -->

                            <div class="bsf-book-paper"
                                 translate="no">

                                <div class="bsf-page-top">

                                    PJMC

                                </div>

                                <div class="bsf-page-gold-line"></div>

                                <div class="bsf-page-brand">

                                    Pawan Jha

                                </div>

                                <div class="bsf-page-brand-subtitle">

                                    MATHEMATICS

                                </div>

                                <!-- SUBJECT CONTENT -->

                                <div class="bsf-page-content">

                                    <?php if ($design['mode'] === 'art') { ?>

                                        <div class="bsf-page-art">

                                            <?= pjmcSubjectArtwork(
                                                $design['art']
                                            ) ?>

                                        </div>

                                    <?php } elseif ($design['mode'] === 'equation') { ?>

                                        <div class="bsf-page-equation">

                                            Assets

                                            <br>

                                            =

                                            <br>

                                            Liabilities + Equity

                                        </div>

                                    <?php } else { ?>

                                        <div class="bsf-page-formula">

                                            <?= pjmcStudyEscape(
                                                $design['page']
                                            ) ?>

                                        </div>

                                    <?php } ?>

                                </div>

                                <!-- SUBJECT MESSAGE -->

                                <div class="bsf-page-quote">

                                    <?= pjmcStudyEscape(
                                        $design['quote']
                                    ) ?>

                                </div>

                                <div class="bsf-page-gold-line"></div>

                                <!-- PAGE FOOTER -->

                                <div class="bsf-page-footer">

                                    <span class="bsf-page-footer-mark">

                                        π

                                    </span>

                                    PJMC

                                </div>

                            </div>

                            <!-- MOVING COVER -->

                            <div class="bsf-book-cover">

                                <!-- FRONT COVER -->

                                <div class="bsf-cover-front">

                                    <div class="bsf-book-art">

                                        <?= pjmcSubjectArtwork(
                                            $design['art']
                                        ) ?>

                                    </div>

                                    <div class="bsf-book-label">

                                        <?= pjmcStudyEscape(
                                            $subject
                                        ) ?>

                                    </div>

                                </div>

                                <!-- INSIDE COVER -->

                                <div class="bsf-cover-inside"
                                     translate="no">

                                    <div class="bsf-inside-logo">

                                        π

                                    </div>

                                    <div class="bsf-inside-pjmc">

                                        PJMC

                                    </div>

                                </div>

                            </div>

                        </div>

                    </div>

                    <!-- SUBJECT INFORMATION -->

                    <div class="bsf-subject-info">

                        <h3 class="bsf-subject-title">

                            <?= pjmcStudyEscape($subject) ?>

                        </h3>

                        <div class="bsf-subject-bottom">

                            <div class="bsf-material-count">

                                <span
                                    class="bsf-availability-dot"
                                    aria-hidden="true"
                                ></span>

                                <span><?= (int)$total ?></span>

                                <span>

                                    <?= $total === 1
                                        ? 'Material'
                                        : 'Materials' ?>

                                </span>

                            </div>

                            <div class="bsf-subject-arrow"
                                 aria-hidden="true">

                                <i class="fa-solid fa-arrow-right"></i>

                            </div>

                        </div>

                    </div>

                </a>

            <?php } ?>

            <!-- EMPTY STATE -->

            <div class="bsf-empty"
                 id="bsfEmpty"
                 role="status"
                 hidden>

                <div class="bsf-empty-icon">

                    <i class="fa-solid fa-book-open"></i>

                </div>

                <h3 class="bsf-empty-title"
                    id="bsfEmptyTitle">

                    No subjects found

                </h3>

                <p class="bsf-empty-text"
                   id="bsfEmptyText">

                    Try another search.

                </p>

            </div>

        </div>

    </div>

</main>

</div>

<!-- BOOTSTRAP -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- ==================================================
     DIGITAL BOOKSHELF ENGINE
=================================================== -->

<script>

(function () {

    "use strict";

    const root =
        document.getElementById("pjmcBookshelf");

    if (!root) {
        return;
    }

    /* ================================================
       STUDENT-SPECIFIC STORAGE
    ================================================ */

    const storagePrefix =
        "pjmc.bookshelf.<?= (int)$student_id ?>.";

    const recentKey =
        storagePrefix + "recent";

    const layoutKey =
        storagePrefix + "layout";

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
            // Bookshelf remains usable.
        }
    }

    /* ================================================
       DOM ELEMENTS
    ================================================ */

    const grid =
        document.getElementById("bsfSubjectGrid");

    const cards = Array.from(
        root.querySelectorAll(".bsf-subject")
    );

    const searchBox =
        document.getElementById("bsfSearchBox");

    const searchInput =
        document.getElementById("bsfSearchInput");

    const clearSearch =
        document.getElementById("bsfClearSearch");

    const filters =
        document.getElementById("bsfFilters");

    const filterButtons = Array.from(
        root.querySelectorAll(".bsf-filter")
    );

    const viewSwitch =
        document.getElementById("bsfViewSwitch");

    const gridButton =
        document.getElementById("bsfGridButton");

    const listButton =
        document.getElementById("bsfListButton");

    const empty =
        document.getElementById("bsfEmpty");

    const emptyTitle =
        document.getElementById("bsfEmptyTitle");

    const emptyText =
        document.getElementById("bsfEmptyText");

    const recentSection =
        document.getElementById("bsfRecentSection");

    const recentCard =
        document.getElementById("bsfRecentCard");

    const recentIcon =
        document.getElementById("bsfRecentIcon");

    const recentTitle =
        document.getElementById("bsfRecentTitle");

    const recentCount =
        document.getElementById("bsfRecentCount");

    let activeFilter = "all";

    let activeNavigation = false;

    let navigationTimer = null;

    const reduceMotion = window.matchMedia(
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
       SEARCH AND FILTER
    ================================================ */

    function applyFilters() {

        const query =
            normalize(searchInput.value);

        const words =
            query ? query.split(/\s+/) : [];

        let visibleCount = 0;

        cards.forEach(function (card) {

            const subject =
                normalize(card.dataset.subject);

            const total =
                Number(card.dataset.count) || 0;

            const matchesSearch =
                words.every(function (word) {

                    return subject.includes(word);
                });

            const matchesFilter =

                activeFilter === "all" ||

                (
                    activeFilter === "available" &&
                    total > 0
                );

            const visible =
                matchesSearch && matchesFilter;

            card.hidden = !visible;

            if (visible) {
                visibleCount++;
            }
        });

        clearSearch.hidden =
            searchInput.value.length === 0;

        empty.hidden =
            visibleCount !== 0;

        if (visibleCount === 0) {

            if (query) {

                emptyTitle.textContent =
                    "No subjects found";

                emptyText.textContent =
                    "Try another search.";

            } else {

                emptyTitle.textContent =
                    "No materials available";

                emptyText.textContent =
                    "New materials will appear here.";
            }
        }
    }

    /* ================================================
       SEARCH EVENTS
    ================================================ */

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

    clearSearch.addEventListener(
        "click",
        function () {

            searchInput.value = "";

            applyFilters();

            searchInput.focus();
        }
    );

    /* ================================================
       FILTER BUTTONS
    ================================================ */

    filterButtons.forEach(function (button) {

        button.addEventListener(
            "click",
            function () {

                activeFilter =
                    button.dataset.filter;

                filterButtons.forEach(function (item) {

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
                });

                applyFilters();
            }
        );
    });

    /* ================================================
       GRID / LIST VIEW
    ================================================ */

    function setLayout(layout, save = true) {

        const isList =
            layout === "list";

        grid.classList.toggle(
            "is-list",
            isList
        );

        gridButton.classList.toggle(
            "is-active",
            !isList
        );

        listButton.classList.toggle(
            "is-active",
            isList
        );

        gridButton.setAttribute(
            "aria-pressed",
            String(!isList)
        );

        listButton.setAttribute(
            "aria-pressed",
            String(isList)
        );

        if (save) {

            writeStorage(
                layoutKey,
                isList ? "list" : "grid"
            );
        }
    }

    gridButton.addEventListener(
        "click",
        function () {
            setLayout("grid");
        }
    );

    listButton.addEventListener(
        "click",
        function () {
            setLayout("list");
        }
    );

    setLayout(
        readStorage(layoutKey) || "grid",
        false
    );

    /* ================================================
       RECENTLY OPENED
    ================================================ */

    function showRecentSubject() {

        const subject =
            readStorage(recentKey);

        if (!subject) {

            recentSection.hidden = true;

            return;
        }

        const card =
            cards.find(function (item) {

                return item.dataset.subject === subject;
            });

        if (!card) {

            recentSection.hidden = true;

            return;
        }

        const total =
            Number(card.dataset.count) || 0;

        recentTitle.textContent =
            card.dataset.subject;

        recentCount.textContent =

            total +

            (
                total === 1
                    ? " Material"
                    : " Materials"
            );

        recentCard.href =
            card.href;

        recentIcon.style.background =

            "linear-gradient(135deg," +

            card.dataset.light +

            "," +

            card.dataset.color +

            ")";

        recentSection.hidden = false;
    }

    /* ================================================
       RESET ANIMATION
    ================================================ */

    function resetNavigation() {

        if (navigationTimer !== null) {

            clearTimeout(navigationTimer);

            navigationTimer = null;
        }

        activeNavigation = false;

        cards.forEach(function (card) {

            card.classList.remove(
                "is-opening"
            );
        });
    }

    /* ================================================
       BOOK OPENING ANIMATION

       Existing duration preserved.
    ================================================ */

    const BOOK_OPEN_DURATION = 320;

    cards.forEach(function (card) {

        card.addEventListener(
            "click",
            function (event) {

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

                if (activeNavigation) {

                    event.preventDefault();

                    return;
                }

                const subject =
                    card.dataset.subject;

                const destination =
                    card.href;

                writeStorage(
                    recentKey,
                    subject
                );

                if (reduceMotion.matches) {

                    return;
                }

                event.preventDefault();

                activeNavigation = true;

                card.classList.add(
                    "is-opening"
                );

                navigationTimer = setTimeout(

                    function () {

                        navigationTimer = null;

                        window.location.href =
                            destination;
                    },

                    BOOK_OPEN_DURATION
                );
            }
        );
    });

    /* ================================================
       INITIALIZE
    ================================================ */

    searchBox.hidden = false;

    filters.hidden = false;

    viewSwitch.hidden = false;

    applyFilters();

    showRecentSubject();

    /* ================================================
       RESTORE AFTER RETURNING
    ================================================ */

    window.addEventListener(
        "pageshow",
        function () {

            resetNavigation();

            showRecentSubject();

            applyFilters();
        }
    );

    window.addEventListener(
        "pagehide",
        resetNavigation
    );

})();

</script>

<!-- ==================================================
     COMMON BOTTOM NAVIGATION
=================================================== -->

<?php

require_once __DIR__ . '/../bottom_nav.php';

?>

<!-- EXISTING GLOBAL LANGUAGE ENGINE -->

<script src="/student/global-language.js"></script>

</body>
</html>