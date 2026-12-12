<?php

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);

/*
=========================================================
PJMC STUDENT ERP
Premium Digital Document Library

Study Material - File Listing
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
   LOAD STUDENT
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
   GET SUBJECT AND FOLDER
===================================================== */

$subject = isset($_GET['subject']) &&
           is_string($_GET['subject'])
    ? trim($_GET['subject'])
    : '';

$folder = isset($_GET['folder']) &&
          is_string($_GET['folder'])
    ? trim($_GET['folder'])
    : '';

if ($subject === '' || $folder === '') {
    header("Location: index.php");
    exit;
}

/* =====================================================
   LOAD STUDY MATERIALS

   Existing class permissions preserved.
===================================================== */

$stmt = $conn->prepare("
    SELECT *
    FROM study_material
    WHERE subject = ?
      AND folder_name = ?
      AND FIND_IN_SET(?, class)
    ORDER BY created_at DESC
");

$stmt->execute([
    $subject,
    $folder,
    $class
]);

$materials = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalMaterials = count($materials);

$totalVideos = 0;

/* =====================================================
   HTML ESCAPE
===================================================== */

function pjmcMaterialEscape($value) {

    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/* =====================================================
   SAFE VIDEO LINKS
===================================================== */

function pjmcMaterialVideoUrl($value) {

    $url = trim((string)$value);

    if ($url === '') {
        return '';
    }

    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return '';
    }

    $scheme = strtolower(
        (string)parse_url($url, PHP_URL_SCHEME)
    );

    if (!in_array($scheme, ['http', 'https'], true)) {
        return '';
    }

    return $url;
}

foreach ($materials as $material) {

    if (
        pjmcMaterialVideoUrl(
            $material['video_link'] ?? ''
        ) !== ''
    ) {
        $totalVideos++;
    }
}

/* =====================================================
   SUBJECT COLORS

   Matches PJMC Digital Bookshelf.
===================================================== */

$subjectThemes = [

    'Mathematics'      => ['#3269d2', '#80aaff', '#17418d'],
    'Science'          => ['#168b78', '#72d5b9', '#075e51'],
    'English'          => ['#9365c8', '#c5a0ee', '#633a9a'],
    'Hindi'            => ['#d58a31', '#f5be71', '#a15c17'],
    'Social Science'   => ['#537ca8', '#9abfdf', '#315477'],
    'Maithili'         => ['#bd6187', '#efa9c5', '#8e365e'],
    'Physics'          => ['#4e58bd', '#999fee', '#303984'],
    'Chemistry'        => ['#159aaa', '#75d8df', '#086775'],
    'Biology'          => ['#639b42', '#a7d681', '#3b6c24'],
    'History'          => ['#a37b5b', '#d9b89a', '#745039'],
    'Geography'        => ['#168c91', '#83d2d0', '#0d5c64'],
    'Political Science'=> ['#425875', '#8da7c8', '#26384f'],
    'Economics'        => ['#b18b35', '#e8cc79', '#7e6020'],
    'Business Studies' => ['#69788e', '#aebed2', '#414f65'],
    'Accountancy'      => ['#a94d63', '#df91a3', '#763044']
];

$theme = $subjectThemes[$subject]
    ?? ['#3269d2', '#80aaff', '#17418d'];

$themeColor = $theme[0];
$themeLight = $theme[1];
$themeDark  = $theme[2];

/* =====================================================
   PDF FILE SIZE

   Optional local file information.
   No additional network request.
===================================================== */

function pjmcMaterialFileSize($filename) {

    $filename = (string)$filename;

    if (
        $filename === '' ||
        basename($filename) !== $filename
    ) {
        return '';
    }

    $path = __DIR__ .
        '/../../uploads/study/' .
        $filename;

    if (!is_file($path)) {
        return '';
    }

    $bytes = @filesize($path);

    if ($bytes === false) {
        return '';
    }

    if ($bytes >= 1048576) {

        return number_format(
            $bytes / 1048576,
            2
        ) . ' MB';
    }

    if ($bytes >= 1024) {

        return number_format(
            $bytes / 1024,
            1
        ) . ' KB';
    }

    return $bytes . ' B';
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
    <?= pjmcMaterialEscape($folder) ?> | PJMC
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
   PJMC PREMIUM THEME
===================================================== */

:root {

    --ml-bg: #edf1f7;
    --ml-surface: #f4f7fc;
    --ml-text: #26374e;
    --ml-muted: #718198;

    --ml-accent: <?= $themeColor ?>;
    --ml-light: <?= $themeLight ?>;
    --ml-dark: <?= $themeDark ?>;

    --ml-shadow:
        7px 7px 17px rgba(158,173,194,.32),
        -7px -7px 17px rgba(255,255,255,.94);

    --ml-inset:
        inset 3px 3px 7px #dbe3ef,
        inset -3px -3px 7px #ffffff;
}

body {
    margin: 0;
    background: var(--ml-bg);
    font-family: Arial, sans-serif;
    -webkit-tap-highlight-color: transparent;
}

body.ml-popup-open {
    overflow: hidden;
}

#pjmcMaterialLibrary {
    min-height: 100vh;
    color: var(--ml-text);

    padding-bottom:
        calc(110px + env(safe-area-inset-bottom,0px));
}

#pjmcMaterialLibrary *,
#materialDownloadOverlay * {
    box-sizing: border-box;
}

#pjmcMaterialLibrary [hidden],
#materialDownloadOverlay[hidden] {
    display: none !important;
}

/* =====================================================
   STICKY HEADER
===================================================== */

.ml-header {

    position: sticky;
    top: 0;
    z-index: 90;

    background: rgba(237,241,247,.95);

    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);

    border-bottom: 1px solid rgba(255,255,255,.9);
}

.ml-header-inner {

    max-width: 1180px;
    margin: auto;
    padding: 15px 20px;

    display: flex;
    align-items: center;
    gap: 15px;
}

.ml-back {

    width: 46px;
    height: 46px;
    flex-shrink: 0;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 16px;
    border: 1px solid #fff;

    background: var(--ml-surface);
    color: var(--ml-accent);

    box-shadow: var(--ml-shadow);
    text-decoration: none;

    transition: transform .18s;
}

.ml-back:hover {
    color: var(--ml-accent);
}

.ml-back:active {
    transform: scale(.93);
    box-shadow: var(--ml-inset);
}

.ml-header-info {
    flex: 1;
    min-width: 0;
}

.ml-header-title {

    margin: 0;

    font-size: 21px;
    font-weight: 800;

    overflow-wrap: anywhere;
}

.ml-header-subtitle {

    color: var(--ml-muted);
    font-size: 12px;
    margin-top: 4px;
}

.ml-header-icon {

    width: 44px;
    height: 44px;
    flex-shrink: 0;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 15px;

    color: var(--ml-accent);
    background: var(--ml-surface);

    box-shadow: var(--ml-shadow);

    border: 1px solid #fff;

    font-size: 19px;
}

/* =====================================================
   MAIN CONTAINER
===================================================== */

.ml-container {

    max-width: 1180px;
    margin: auto;
    padding: 24px 20px;
}

/* =====================================================
   PREMIUM FOLDER SUMMARY
===================================================== */

.ml-folder-summary {

    position: relative;

    display: flex;
    align-items: center;

    gap: 22px;

    padding: 26px;
    margin-bottom: 26px;

    border-radius: 28px;
    border: 1px solid #fff;

    background:
        linear-gradient(
            145deg,
            #fafcff,
            #e9eff8
        );

    box-shadow: var(--ml-shadow);

    overflow: hidden;
}

.ml-folder-summary::before {

    content: "";

    position: absolute;

    right: -70px;
    top: -100px;

    width: 230px;
    height: 230px;

    background: var(--ml-light);

    opacity: .08;
    border-radius: 50%;

    pointer-events: none;
}

/* =====================================================
   REALISTIC 3D FOLDER ART
===================================================== */

.ml-folder-art {

    position: relative;

    width: 113px;
    flex-shrink: 0;
}

.ml-folder-art svg {

    width: 100%;
    height: auto;
    display: block;
}

.ml-folder-details {
    position: relative;
    flex: 1;
    min-width: 0;
}

.ml-folder-title {

    margin: 0;

    font-size: 26px;
    font-weight: 800;
    line-height: 1.3;

    overflow-wrap: anywhere;
}

.ml-folder-meta {

    display: flex;
    flex-wrap: wrap;
    align-items: center;

    gap: 10px;

    color: var(--ml-muted);
    font-size: 13px;

    margin-top: 12px;
}

.ml-folder-meta span {

    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.ml-folder-meta i {
    color: var(--ml-accent);
}

/* =====================================================
   SEARCH BAR
===================================================== */

.ml-search {

    display: flex;
    align-items: center;

    height: 52px;

    gap: 12px;
    padding: 0 16px;

    margin-bottom: 24px;

    border-radius: 18px;

    background: #e9eef6;

    border: 1px solid rgba(255,255,255,.9);

    box-shadow: var(--ml-inset);
}

.ml-search:focus-within {
    border-color: var(--ml-light);
}

.ml-search > i {
    color: #8495ad;
}

.ml-search input {

    width: 100%;
    height: 100%;

    flex: 1;
    min-width: 0;

    border: 0;
    outline: 0;
    background: transparent;

    padding: 0;

    color: var(--ml-text);
    font-size: 14px;
}

.ml-search input::placeholder {
    color: #8998ab;
}

.ml-search input::-webkit-search-cancel-button {
    display: none;
}

.ml-clear-search {

    width: 30px;
    height: 30px;

    display: flex;
    align-items: center;
    justify-content: center;

    border: 0;
    border-radius: 10px;

    background: #dce5f1;
    color: #64758d;

    cursor: pointer;
}

/* =====================================================
   SECTION HEADER
===================================================== */

.ml-section-header {

    display: flex;
    align-items: center;
    justify-content: space-between;

    gap: 12px;

    margin-bottom: 19px;
}

.ml-section-title {

    margin: 0;

    font-size: 21px;
    font-weight: 800;
}

.ml-section-count {

    font-size: 12px;
    color: var(--ml-muted);

    font-variant-numeric: tabular-nums;
}

/* =====================================================
   MATERIAL GRID
===================================================== */

.ml-material-grid {

    display: grid;

    grid-template-columns:
        repeat(2,minmax(0,1fr));

    gap: 22px;

    align-items: stretch;
}

/* =====================================================
   DOCUMENT CARD
===================================================== */

.material-card {

    display: flex;
    flex-direction: column;

    min-width: 0;

    padding: 20px;

    border-radius: 25px;
    border: 1px solid #fff;

    background:
        linear-gradient(
            145deg,
            #fafcff,
            #eff3f9
        );

    box-shadow: var(--ml-shadow);

    transition:
        transform .2s,
        box-shadow .2s;
}

@media (hover:hover) {

    .material-card:hover {

        transform: translateY(-3px);

        box-shadow:
            9px 11px 23px rgba(158,173,194,.36),
            -6px -6px 15px #fff;
    }
}

.ml-document-heading {

    display: flex;
    align-items: flex-start;

    gap: 15px;
}

/* =====================================================
   REALISTIC PDF ICON
===================================================== */

.ml-pdf-art {

    position: relative;

    width: 65px;
    height: 80px;

    flex-shrink: 0;
}

.ml-pdf-art svg {

    display: block;
    width: 100%;
    height: 100%;

    filter:
        drop-shadow(
            3px 5px 5px rgba(45,60,90,.14)
        );
}

.ml-document-info {

    flex: 1;
    min-width: 0;

    padding-top: 3px;
}

.ml-document-title {

    margin: 0;

    color: var(--ml-text);

    font-size: 17px;
    font-weight: 750;
    line-height: 1.45;

    overflow-wrap: anywhere;
}

/* =====================================================
   FILE INFORMATION
===================================================== */

.ml-document-meta {

    display: flex;
    flex-wrap: wrap;
    align-items: center;

    gap: 7px 13px;

    margin-top: 9px;

    color: var(--ml-muted);
    font-size: 11px;
}

.ml-document-meta span {

    display: inline-flex;

    align-items: center;

    gap: 5px;
}

.ml-document-meta i {
    color: #8298b7;
}

.ml-document-description {

    margin: 15px 0 0;

    color: #65758d;

    font-size: 13px;
    line-height: 1.7;

    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

/* =====================================================
   DOWNLOAD AND VIDEO BUTTONS
===================================================== */

.ml-actions {

    display: flex;

    flex-wrap: wrap;
    align-items: stretch;

    gap: 10px;

    margin-top: auto;
    padding-top: 19px;
}

.ml-action {

    display: flex;

    align-items: center;
    justify-content: center;

    gap: 9px;

    flex: 1 1 125px;

    min-height: 46px;

    padding: 12px 14px;

    border-radius: 15px;

    font-size: 13px;
    font-weight: 700;

    text-decoration: none;

    transition:
        transform .18s,
        filter .18s,
        box-shadow .18s;
}

.ml-action:active {
    transform: scale(.965);
}

.ml-download {

    color: #ffffff;

    background:
        linear-gradient(
            135deg,
            var(--ml-accent),
            var(--ml-dark)
        );

    border: 1px solid rgba(255,255,255,.25);

    box-shadow:
        0 5px 12px rgba(40,70,120,.20),
        inset 0 1px 0 rgba(255,255,255,.25);
}

.ml-download:hover {
    color: #fff;
    filter: brightness(1.06);
}

.ml-watch {

    color: #bd3e49;

    border: 1px solid #fff;

    background:
        linear-gradient(
            145deg,
            #fff5f6,
            #f4e2e6
        );

    box-shadow:
        4px 4px 9px #dce1e9,
        -4px -4px 9px #fff;
}

.ml-watch:hover {
    color: #a72d39;
}

.ml-watch i {

    font-size: 16px;
}

/* =====================================================
   EMPTY STATE
===================================================== */

.ml-empty {

    grid-column: 1 / -1;

    padding: 48px 20px;

    border-radius: 27px;
    border: 1px solid #fff;

    text-align: center;

    background: var(--ml-surface);

    box-shadow: var(--ml-shadow);
}

.ml-empty-icon {

    width: 78px;
    height: 78px;

    display: flex;
    align-items: center;
    justify-content: center;

    margin: 0 auto 20px;

    border-radius: 24px;

    background: #eaf0f8;
    color: var(--ml-accent);

    box-shadow: var(--ml-inset);

    font-size: 30px;
}

.ml-empty-title {

    margin: 0 0 8px;

    font-size: 17px;
    font-weight: 750;
}

.ml-empty-message {

    margin: 0;

    color: var(--ml-muted);

    font-size: 13px;
    line-height: 1.6;
}

/* =====================================================
   BACK TO FOLDERS
===================================================== */

.ml-bottom-back {

    display: flex;
    justify-content: center;

    margin-top: 30px;
}

.ml-back-link {

    display: inline-flex;
    align-items: center;

    gap: 9px;

    padding: 13px 19px;

    border-radius: 15px;
    border: 1px solid #fff;

    background: var(--ml-surface);
    color: var(--ml-accent);

    box-shadow: var(--ml-shadow);

    text-decoration: none;

    font-size: 13px;
    font-weight: 700;
}

.ml-back-link:hover {
    color: var(--ml-accent);
}

.ml-back-link:active {
    box-shadow: var(--ml-inset);
}

/* =====================================================
   PREMIUM DOWNLOAD OVERLAY

   Soft blurred background.
   No harsh black dim.
===================================================== */

#materialDownloadOverlay {

    position: fixed;
    inset: 0;

    z-index: 999999;

    display: flex;
    align-items: center;
    justify-content: center;

    padding: 20px;

    background: rgba(182,195,214,.53);

    backdrop-filter: blur(13px);
    -webkit-backdrop-filter: blur(13px);

    opacity: 0;

    transition: opacity .22s ease;

    overscroll-behavior: contain;
}

#materialDownloadOverlay.ml-visible {
    opacity: 1;
}

/* =====================================================
   NEUMORPHISM DOWNLOAD POPUP
===================================================== */

.material-download-popup {

    position: relative;

    width: 100%;
    max-width: 365px;

    max-height: 90vh;
    max-height: 90dvh;

    overflow: auto;

    padding: 30px 23px 23px;

    border-radius: 30px;

    background:
        linear-gradient(
            145deg,
            #f8faff,
            #eaf0f8
        );

    border: 1px solid rgba(255,255,255,.95);

    box-shadow:
        14px 18px 42px rgba(80,98,128,.25),
        -8px -8px 22px rgba(255,255,255,.55);

    text-align: center;

    transform: scale(.94) translateY(10px);

    transition:
        transform .24s cubic-bezier(.2,.75,.3,1);
}

#materialDownloadOverlay.ml-visible
.material-download-popup {

    transform: scale(1) translateY(0);
}

/* =====================================================
   POPUP CLOSE
===================================================== */

.material-popup-close {

    position: absolute;
    top: 13px;
    right: 13px;

    width: 35px;
    height: 35px;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 12px;
    border: 1px solid #fff;

    background: #eef2f8;
    color: #75849b;

    box-shadow:
        3px 3px 7px #d7dfeb,
        -3px -3px 7px #fff;

    cursor: pointer;

    transition: transform .18s;
}

.material-popup-close:active {
    transform: scale(.9);
}

/* =====================================================
   DOWNLOAD ANIMATION

   Indeterminate animation.
   Does not simulate actual file progress.
===================================================== */

.circular-loader {

    position: relative;

    width: 145px;
    height: 145px;

    margin: 6px auto 23px;

    display: flex;
    align-items: center;
    justify-content: center;
}

.progress-ring {

    position: absolute;

    inset: 0;

    width: 100%;
    height: 100%;

    animation:
        mlDownloadSpin 1.6s linear infinite;
}

.progress-ring-track {

    fill: none;

    stroke: #dbe3f0;
    stroke-width: 8;
}

.progress-ring-value {

    fill: none;

    stroke: url(#downloadGradient);

    stroke-width: 8;
    stroke-linecap: round;

    stroke-dasharray: 145 245;

    filter:
        drop-shadow(
            0 2px 3px rgba(37,99,235,.15)
        );
}

.loader-center {

    position: absolute;
    inset: 18px;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 50%;

    background:
        radial-gradient(
            circle at 32% 24%,
            #ffffff,
            #eef3fb 68%,
            #e2eaf6
        );

    border: 1px solid #fff;

    box-shadow:
        5px 5px 12px #d6dfed,
        -5px -5px 12px #fff;
}

.ml-download-symbol {

    width: 50px;
    height: 50px;

    color: var(--ml-accent);
}

.ml-download-symbol svg {

    display: block;

    width: 100%;
    height: 100%;
}

.ml-download-arrow {

    animation:
        mlArrowMove 1.2s ease-in-out infinite;
}

@keyframes mlDownloadSpin {

    from {
        transform: rotate(-90deg);
    }

    to {
        transform: rotate(270deg);
    }
}

@keyframes mlArrowMove {

    0%,100% {
        transform: translateY(-3px);
    }

    50% {
        transform: translateY(4px);
    }
}

/* =====================================================
   POPUP INFORMATION
===================================================== */

.material-popup-title {

    margin: 0 0 8px;

    font-size: 21px;
    font-weight: 800;

    color: var(--ml-text);
}

.ml-popup-filename {

    max-height: 65px;
    overflow: auto;

    color: #4d6180;

    font-size: 14px;
    font-weight: 700;

    line-height: 1.5;

    overflow-wrap: anywhere;
}

.ml-popup-filesize {

    color: var(--ml-muted);

    font-size: 12px;

    margin-top: 4px;
}

.material-popup-message {

    color: #718198;

    font-size: 13px;
    line-height: 1.65;

    margin: 15px 0;
}

/* =====================================================
   MINIMAL WARNING
===================================================== */

.material-popup-warning {

    display: flex;
    align-items: center;
    justify-content: center;

    gap: 7px;

    padding: 11px;

    border-radius: 13px;

    color: #8b733e;
    background: #f5efdf;

    border: 1px solid #fff9eb;

    font-size: 11px;
    line-height: 1.5;

    margin-bottom: 16px;
}

/* =====================================================
   POPUP OK BUTTON
===================================================== */

.material-popup-ok {

    width: 100%;

    min-height: 46px;

    padding: 12px 16px;

    border-radius: 15px;
    border: 1px solid #fff;

    background:
        linear-gradient(
            145deg,
            #f4f7fc,
            #e1e9f6
        );

    color: var(--ml-accent);

    box-shadow:
        5px 5px 10px #d2dceb,
        -5px -5px 10px #fff;

    font-size: 14px;
    font-weight: 750;

    cursor: pointer;

    transition: transform .18s;
}

.material-popup-ok:active {

    transform: scale(.98);

    box-shadow: var(--ml-inset);
}

/* =====================================================
   MOBILE RESPONSIVE
===================================================== */

@media (max-width:650px) {

    .ml-header-inner {
        padding: 13px 15px;
        gap: 11px;
    }

    .ml-header-title {
        font-size: 18px;
    }

    .ml-header-subtitle {
        font-size: 11px;
    }

    .ml-back {
        width: 41px;
        height: 41px;
        border-radius: 14px;
    }

    .ml-header-icon {
        width: 39px;
        height: 39px;
        border-radius: 13px;
        font-size: 17px;
    }

    .ml-container {
        padding: 20px 13px;
    }

    .ml-folder-summary {

        padding: 17px 14px;
        gap: 13px;

        margin-bottom: 23px;

        border-radius: 23px;
    }

    .ml-folder-art {
        width: 83px;
    }

    .ml-folder-title {
        font-size: 21px;
    }

    .ml-folder-meta {
        font-size: 11px;
        gap: 7px 10px;
        margin-top: 8px;
    }

    .ml-search {
        height: 48px;
        margin-bottom: 21px;
    }

    .ml-section-title {
        font-size: 19px;
    }

    .ml-material-grid {
        grid-template-columns: 1fr;
        gap: 16px;
    }

    .material-card {
        padding: 16px;
        border-radius: 21px;
    }

    .ml-document-heading {
        gap: 12px;
    }

    .ml-pdf-art {
        width: 53px;
        height: 67px;
    }

    .ml-document-title {
        font-size: 15px;
    }

    .ml-document-meta {
        font-size: 10px;
        gap: 6px 10px;
    }

    .ml-document-description {
        font-size: 12px;
        margin-top: 11px;
    }

    .ml-actions {
        padding-top: 15px;
        gap: 9px;
    }

    .ml-action {

        min-height: 43px;

        border-radius: 13px;

        padding: 10px;

        font-size: 12px;
    }

    .material-download-popup {

        max-width: 340px;

        padding: 28px 20px 21px;

        border-radius: 27px;
    }

    .circular-loader {

        width: 125px;
        height: 125px;

        margin-bottom: 20px;
    }

    .loader-center {
        inset: 16px;
    }

    .ml-download-symbol {
        width: 42px;
        height: 42px;
    }

    .material-popup-title {
        font-size: 19px;
    }
}

@media (max-width:340px) {

    .ml-folder-art {
        width: 65px;
    }

    .ml-folder-title {
        font-size: 18px;
    }

    .ml-header-title {
        font-size: 16px;
    }

    .ml-action {
        flex-basis: 100%;
    }
}

/* =====================================================
   LIGHT ENTRY ANIMATION
===================================================== */

@keyframes mlPageEnter {

    from {
        opacity: 0;
        transform: translateY(6px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.ml-folder-summary,
.ml-material-grid {

    animation: mlPageEnter .28s ease-out both;
}

/* =====================================================
   ACCESSIBILITY
===================================================== */

.ml-action:focus-visible,
.ml-back:focus-visible,
.ml-back-link:focus-visible,
.material-popup-close:focus-visible,
.material-popup-ok:focus-visible,
.ml-clear-search:focus-visible {

    outline: 2px solid var(--ml-accent);
    outline-offset: 4px;
}

/* Stop loader when popup is not active. */

#materialDownloadOverlay:not(.ml-visible)
.progress-ring,

#materialDownloadOverlay:not(.ml-visible)
.ml-download-arrow {

    animation-play-state: paused;
}

@media (prefers-reduced-motion:reduce) {

    #pjmcMaterialLibrary *,
    #materialDownloadOverlay,
    #materialDownloadOverlay * {

        transition: none !important;
        animation: none !important;
    }
}

</style>

</head>

<body>

<!-- ==================================================
     MATERIAL LIBRARY
=================================================== -->

<main id="pjmcMaterialLibrary">

    <!-- STICKY HEADER -->

    <header class="ml-header">

        <div class="ml-header-inner">

            <a
                href="folders.php?subject=<?= urlencode($subject) ?>"
                class="ml-back"
                aria-label="Back to folders"
            >

                <i class="fa-solid fa-arrow-left"></i>

            </a>

            <div class="ml-header-info">

                <h1 class="ml-header-title">

                    <?= pjmcMaterialEscape($subject) ?>

                </h1>

                <div class="ml-header-subtitle">

                    Study Materials

                </div>

            </div>

            <div
                class="ml-header-icon"
                aria-hidden="true"
            >

                <i class="fa-solid fa-folder-open"></i>

            </div>

        </div>

    </header>

    <div class="ml-container">

        <!-- =========================================
             FOLDER SUMMARY
        ========================================== -->

        <section class="ml-folder-summary">

            <div
                class="ml-folder-art"
                aria-hidden="true"
            >

                <svg viewBox="0 0 110 90">

                    <defs>

                        <linearGradient
                            id="mlFolderBack"
                            x1="0%"
                            y1="0%"
                            x2="100%"
                            y2="100%"
                        >

                            <stop
                                offset="0%"
                                stop-color="<?= $themeLight ?>"
                            />

                            <stop
                                offset="100%"
                                stop-color="<?= $themeColor ?>"
                            />

                        </linearGradient>

                        <linearGradient
                            id="mlFolderFront"
                            x1="0%"
                            y1="0%"
                            x2="0%"
                            y2="100%"
                        >

                            <stop
                                offset="0%"
                                stop-color="<?= $themeLight ?>"
                            />

                            <stop
                                offset="48%"
                                stop-color="<?= $themeColor ?>"
                            />

                            <stop
                                offset="100%"
                                stop-color="<?= $themeDark ?>"
                            />

                        </linearGradient>

                        <linearGradient
                            id="mlFolderPaper"
                            x1="0%"
                            y1="0%"
                            x2="0%"
                            y2="100%"
                        >

                            <stop
                                offset="0%"
                                stop-color="#ffffff"
                            />

                            <stop
                                offset="100%"
                                stop-color="#dfe5ee"
                            />

                        </linearGradient>

                    </defs>

                    <ellipse
                        cx="55"
                        cy="82"
                        rx="44"
                        ry="5"
                        fill="<?= $themeDark ?>"
                        opacity=".14"
                    />

                    <!-- BACK FOLDER -->

                    <path

                        d="M10 23
                           Q10 14 19 14
                           H42
                           L51 23
                           H91
                           Q99 23 99 31
                           V72
                           H10 Z"

                        fill="url(#mlFolderBack)"
                    />

                    <!-- DOCUMENTS -->

                    <rect
                        x="28"
                        y="16"
                        width="55"
                        height="53"
                        rx="5"
                        fill="#d0dbe9"
                        transform="rotate(8 55 42)"
                    />

                    <rect
                        x="25"
                        y="25"
                        width="59"
                        height="50"
                        rx="5"
                        fill="url(#mlFolderPaper)"
                    />

                    <path

                        d="M34 35 H73
                           M34 43 H65
                           M34 51 H70"

                        stroke="#b0bfd4"
                        stroke-width="2"
                        stroke-linecap="round"
                    />

                    <!-- FRONT FOLDER -->

                    <path

                        d="M7 40
                           Q6 35 13 35
                           H99
                           Q105 35 103 42
                           L95 73
                           Q93 79 87 79
                           H20
                           Q14 79 12 73 Z"

                        fill="url(#mlFolderFront)"

                        stroke="rgba(255,255,255,.55)"
                    />

                    <path
                        d="M14 37 H98"
                        stroke="#ffffff"
                        stroke-opacity=".6"
                        stroke-linecap="round"
                    />

                    <rect
                        x="44"
                        y="53"
                        width="23"
                        height="10"
                        rx="3"
                        fill="#ffffff"
                        opacity=".18"
                    />

                </svg>

            </div>

            <div class="ml-folder-details">

                <h2 class="ml-folder-title">

                    <?= pjmcMaterialEscape($folder) ?>

                </h2>

                <div class="ml-folder-meta">

                    <span>

                        <i class="fa-regular fa-file-lines"></i>

                        <?= $totalMaterials ?>

                        <?= $totalMaterials === 1
                            ? 'Material'
                            : 'Materials' ?>

                    </span>

                    <?php if ($totalVideos > 0) { ?>

                        <span>

                            <i class="fa-solid fa-video"></i>

                            <?= $totalVideos ?>

                            <?= $totalVideos === 1
                                ? 'Video'
                                : 'Videos' ?>

                        </span>

                    <?php } ?>

                </div>

            </div>

        </section>

        <!-- =========================================
             MATERIAL SEARCH
        ========================================== -->

        <?php if ($totalMaterials > 1) { ?>

            <div
                class="ml-search"
                id="mlSearchBox"
                hidden
            >

                <i class="fa-solid fa-magnifying-glass"></i>

                <input

                    type="search"

                    id="mlSearchInput"

                    placeholder="Search materials"

                    aria-label="Search materials"

                    autocomplete="off"

                    spellcheck="false"
                >

                <button

                    type="button"

                    class="ml-clear-search"

                    id="mlClearSearch"

                    aria-label="Clear search"

                    hidden
                >

                    <i class="fa-solid fa-xmark"></i>

                </button>

            </div>

        <?php } ?>

        <!-- =========================================
             SECTION HEADER
        ========================================== -->

        <div class="ml-section-header">

            <h2 class="ml-section-title">

                Materials

            </h2>

            <span

                class="ml-section-count"

                id="mlSectionCount"

                aria-live="polite"
            >

                <?= $totalMaterials ?>

                <?= $totalMaterials === 1
                    ? 'file'
                    : 'files' ?>

            </span>

        </div>

        <!-- =========================================
             MATERIAL GRID
        ========================================== -->

        <div class="ml-material-grid">

            <?php if (empty($materials)) { ?>

                <div class="ml-empty">

                    <div class="ml-empty-icon">

                        <i class="fa-regular fa-folder-open"></i>

                    </div>

                    <h3 class="ml-empty-title">

                        No Study Material Available

                    </h3>

                    <p class="ml-empty-message">

                        New materials will appear here.

                    </p>

                </div>

            <?php } else { ?>

                <?php foreach ($materials as $row) {

                    $title = (string)($row['title'] ?? '');

                    $description = trim(
                        (string)($row['description'] ?? '')
                    );

                    $fileName =
                        (string)($row['file_name'] ?? '');

                    /*
                       Original download URL preserved.
                    */

                    $downloadUrl =
                        "../../uploads/study/" .
                        urlencode($fileName);

                    $fileSize =
                        pjmcMaterialFileSize($fileName);

                    $videoUrl =
                        pjmcMaterialVideoUrl(
                            $row['video_link'] ?? ''
                        );

                    $timestamp = !empty($row['created_at'])
                        ? strtotime($row['created_at'])
                        : false;

                    $uploadedDate = $timestamp
                        ? date("d M Y", $timestamp)
                        : '';

                ?>

                    <!-- MATERIAL CARD -->

                    <article

                        class="material-card"

                        data-search="<?= pjmcMaterialEscape(
                            $title . ' ' .
                            $description . ' ' .
                            $fileName
                        ) ?>"
                    >

                        <div class="ml-document-heading">

                            <!-- REALISTIC PDF ICON -->

                            <div
                                class="ml-pdf-art"
                                aria-hidden="true"
                            >

                                <svg viewBox="0 0 65 80">

                                    <!-- BACK PAGE -->

                                    <path

                                        d="M12 7
                                           H42
                                           L58 23
                                           V73
                                           Q58 77 54 77
                                           H12
                                           Q8 77 8 73
                                           V11
                                           Q8 7 12 7Z"

                                        fill="#c9d3e1"
                                    />

                                    <!-- FRONT PAGE -->

                                    <path

                                        d="M9 3
                                           H40
                                           L55 18
                                           V69
                                           Q55 74 50 74
                                           H9
                                           Q4 74 4 69
                                           V8
                                           Q4 3 9 3Z"

                                        fill="#fbfcff"

                                        stroke="#cdd6e3"
                                    />

                                    <!-- FOLDED CORNER -->

                                    <path

                                        d="M40 3
                                           V15
                                           Q40 18 43 18
                                           H55Z"

                                        fill="#d7e0ed"
                                    />

                                    <!-- DOCUMENT LINES -->

                                    <path

                                        d="M13 25 H39
                                           M13 31 H45
                                           M13 37 H35"

                                        stroke="#b1bfd2"

                                        stroke-width="2.3"

                                        stroke-linecap="round"
                                    />

                                    <!-- PDF LABEL SHADOW -->

                                    <rect

                                        x="10"

                                        y="47"

                                        width="49"

                                        height="23"

                                        rx="5"

                                        fill="#9d2c38"

                                        opacity=".25"
                                    />

                                    <!-- PDF LABEL -->

                                    <rect

                                        x="7"

                                        y="44"

                                        width="51"

                                        height="23"

                                        rx="5"

                                        fill="#d44955"
                                    />

                                    <path

                                        d="M12 46 H53"

                                        stroke="#ffffff"

                                        opacity=".35"

                                        stroke-linecap="round"
                                    />

                                    <text

                                        x="32.5"

                                        y="59.5"

                                        text-anchor="middle"

                                        fill="#ffffff"

                                        font-size="13"

                                        font-family="Arial,sans-serif"

                                        font-weight="bold"
                                    >

                                        PDF

                                    </text>

                                </svg>

                            </div>

                            <!-- DOCUMENT INFORMATION -->

                            <div class="ml-document-info">

                                <h3 class="ml-document-title">

                                    <?= pjmcMaterialEscape($title) ?>

                                </h3>

                                <div class="ml-document-meta">

                                    <?php if ($uploadedDate !== '') { ?>

                                        <span>

                                            <i class="fa-regular fa-calendar"></i>

                                            <?= pjmcMaterialEscape(
                                                $uploadedDate
                                            ) ?>

                                        </span>

                                    <?php } ?>

                                    <?php if ($fileSize !== '') { ?>

                                        <span>

                                            <i class="fa-regular fa-file"></i>

                                            <?= pjmcMaterialEscape(
                                                $fileSize
                                            ) ?>

                                        </span>

                                    <?php } ?>

                                </div>

                            </div>

                        </div>

                        <!-- MATERIAL DESCRIPTION -->

                        <?php if ($description !== '') { ?>

                            <p class="ml-document-description"><?= pjmcMaterialEscape($description) ?></p>

                        <?php } ?>

                        <!-- =================================
                             ORIGINAL DOWNLOAD ACTION
                        ================================== -->

                        <div class="ml-actions">

                            <a

                                href="<?= pjmcMaterialEscape(
                                    $downloadUrl
                                ) ?>"

                                download

                                class="ml-action ml-download material-download-btn"

                                data-title="<?= pjmcMaterialEscape(
                                    $title
                                ) ?>"

                                data-filename="<?= pjmcMaterialEscape(
                                    $fileName
                                ) ?>"

                                data-filesize="<?= pjmcMaterialEscape(
                                    $fileSize
                                ) ?>"
                            >

                                <i class="fa-solid fa-download"></i>

                                Download

                            </a>

                            <!-- OPTIONAL VIDEO -->

                            <?php if ($videoUrl !== '') { ?>

                                <a

                                    href="<?= pjmcMaterialEscape(
                                        $videoUrl
                                    ) ?>"

                                    target="_blank"

                                    rel="noopener noreferrer"

                                    class="ml-action ml-watch"
                                >

                                    <i class="fa-brands fa-youtube"></i>

                                    Watch Video

                                </a>

                            <?php } ?>

                        </div>

                    </article>

                <?php } ?>

                <!-- SEARCH EMPTY STATE -->

                <div

                    class="ml-empty"

                    id="mlSearchEmpty"

                    role="status"

                    hidden
                >

                    <div class="ml-empty-icon">

                        <i class="fa-solid fa-magnifying-glass"></i>

                    </div>

                    <h3 class="ml-empty-title">

                        No materials found

                    </h3>

                    <p class="ml-empty-message">

                        Try another search.

                    </p>

                </div>

            <?php } ?>

        </div>

        <!-- BACK TO FOLDERS -->

        <div class="ml-bottom-back">

            <a

                href="folders.php?subject=<?= urlencode($subject) ?>"

                class="ml-back-link"
            >

                <i class="fa-solid fa-arrow-left"></i>

                Back to Folders

            </a>

        </div>

    </div>

</main>

<!-- ==================================================
     PREMIUM DOWNLOAD POPUP
=================================================== -->

<div

    id="materialDownloadOverlay"

    role="dialog"

    aria-modal="true"

    aria-labelledby="downloadTitle"

    aria-describedby="downloadMessage"

    hidden
>

    <div class="material-download-popup">

        <!-- CLOSE BUTTON -->

        <button

            type="button"

            class="material-popup-close"

            id="materialPopupClose"

            aria-label="Close"
        >

            <i class="fa-solid fa-xmark"></i>

        </button>

        <!-- =========================================
             PREMIUM DOWNLOAD LOADER
        ========================================== -->

        <div

            class="circular-loader"

            id="circularLoader"

            aria-hidden="true"
        >

            <svg

                class="progress-ring"

                viewBox="0 0 142 142"
            >

                <defs>

                    <linearGradient

                        id="downloadGradient"

                        x1="0%"

                        y1="0%"

                        x2="100%"

                        y2="100%"
                    >

                        <stop

                            offset="0%"

                            stop-color="<?= $themeLight ?>"
                        />

                        <stop

                            offset="100%"

                            stop-color="<?= $themeColor ?>"
                        />

                    </linearGradient>

                </defs>

                <circle

                    class="progress-ring-track"

                    cx="71"

                    cy="71"

                    r="62"
                />

                <circle

                    class="progress-ring-value"

                    id="progressRingValue"

                    cx="71"

                    cy="71"

                    r="62"
                />

            </svg>

            <!-- DOWNLOAD SYMBOL -->

            <div class="loader-center">

                <div class="ml-download-symbol">

                    <svg

                        viewBox="0 0 64 64"

                        fill="none"

                        stroke="currentColor"

                        stroke-width="4.5"

                        stroke-linecap="round"

                        stroke-linejoin="round"
                    >

                        <g class="ml-download-arrow">

                            <path d="M32 9 V39"/>

                            <path d="M20 27 L32 39 L44 27"/>

                        </g>

                        <path d="M12 44 V50
                                 Q12 54 16 54
                                 H48
                                 Q52 54 52 50
                                 V44"/>

                    </svg>

                </div>

            </div>

        </div>

        <!-- =========================================
             DOWNLOAD STATUS
        ========================================== -->

        <h2

            class="material-popup-title"

            id="downloadTitle"

            aria-live="polite"
        >

            Download requested

        </h2>

        <div

            class="ml-popup-filename"

            id="mlPopupFileName"
        ></div>

        <div

            class="ml-popup-filesize"

            id="mlPopupFileSize"

            hidden
        ></div>

        <p

            class="material-popup-message"

            id="downloadMessage"
        >

            PDF खुलने तक कृपया प्रतीक्षा करें।

        </p>

        <!-- DOWNLOAD WARNING -->

        <div class="material-popup-warning">

            <i class="fa-solid fa-circle-info"></i>

            कृपया बार-बार Download पर क्लिक न करें।

        </div>

        <!-- OK BUTTON -->

        <button

            type="button"

            class="material-popup-ok"

            id="materialPopupOk"
        >

            OK

        </button>

    </div>

</div>

<!-- BOOTSTRAP -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- ==================================================
     LOCAL MATERIAL SEARCH
=================================================== -->

<script>

(function () {

    "use strict";

    const root =
        document.getElementById("pjmcMaterialLibrary");

    if (!root) {
        return;
    }

    const searchBox =
        document.getElementById("mlSearchBox");

    const searchInput =
        document.getElementById("mlSearchInput");

    const clearButton =
        document.getElementById("mlClearSearch");

    const searchEmpty =
        document.getElementById("mlSearchEmpty");

    const sectionCount =
        document.getElementById("mlSectionCount");

    const cards = Array.from(

        root.querySelectorAll(".material-card")
    );

    if (!searchBox || !searchInput) {
        return;
    }

    /* NORMALIZE SEARCH TEXT */

    function normalize(value) {

        return String(value || "")

            .normalize("NFKC")

            .toLocaleLowerCase()

            .trim();
    }

    const searchIndex = cards.map(function (card) {

        return {

            element: card,

            text: normalize(
                card.dataset.search
            )
        };
    });

    /* FILTER MATERIALS */

    function filterMaterials() {

        const query =
            normalize(searchInput.value);

        const words = query
            ? query.split(/\s+/)
            : [];

        let visibleCount = 0;

        searchIndex.forEach(function (item) {

            const matches =
                words.every(function (word) {

                    return item.text.includes(word);
                });

            item.element.hidden = !matches;

            if (matches) {
                visibleCount++;
            }
        });

        if (clearButton) {

            clearButton.hidden =
                searchInput.value.length === 0;
        }

        if (searchEmpty) {

            searchEmpty.hidden =
                visibleCount !== 0;
        }

        if (sectionCount) {

            sectionCount.textContent =

                visibleCount +

                (
                    visibleCount === 1
                        ? " file"
                        : " files"
                );
        }
    }

    /* SEARCH EVENTS */

    searchBox.hidden = false;

    searchInput.addEventListener(
        "input",
        filterMaterials
    );

    searchInput.addEventListener(

        "keydown",

        function (event) {

            if (event.key === "Escape") {

                searchInput.value = "";

                filterMaterials();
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

                filterMaterials();

                searchInput.focus();
            }
        );
    }

    window.addEventListener(
        "pageshow",
        filterMaterials
    );

    filterMaterials();

})();

</script>

<!-- ==================================================
     ORIGINAL NATIVE DOWNLOAD INTEGRATION

     First download click remains untouched.
     No fetch / blob / AJAX download replacement.
=================================================== -->

<script>

(function () {

    "use strict";

    const root =
        document.getElementById("pjmcMaterialLibrary");

    const overlay =
        document.getElementById("materialDownloadOverlay");

    const closeButton =
        document.getElementById("materialPopupClose");

    const okButton =
        document.getElementById("materialPopupOk");

    const fileNameElement =
        document.getElementById("mlPopupFileName");

    const fileSizeElement =
        document.getElementById("mlPopupFileSize");

    const downloadButtons =
        document.querySelectorAll(".material-download-btn");

    if (!overlay || !closeButton || !okButton) {
        return;
    }

    let popupOpen = false;

    let closeTimer = null;

    let lastFocused = null;

    const reducedMotion = window.matchMedia(

        "(prefers-reduced-motion: reduce)"
    );

    /* ================================================
       OPEN DOWNLOAD POPUP
    ================================================ */

    function openPopup(button) {

        if (popupOpen) {
            return;
        }

        if (closeTimer !== null) {

            clearTimeout(closeTimer);

            closeTimer = null;
        }

        lastFocused = button;

        popupOpen = true;

        const fileName =
            button.dataset.filename ||
            button.dataset.title ||
            "";

        const fileSize =
            button.dataset.filesize || "";

        fileNameElement.textContent = fileName;

        fileSizeElement.textContent = fileSize;

        fileSizeElement.hidden =
            fileSize === "";

        overlay.hidden = false;

        document.body.classList.add(
            "ml-popup-open"
        );

        requestAnimationFrame(function () {

            if (popupOpen) {

                overlay.classList.add(
                    "ml-visible"
                );

                /*
                   Delay disabling background interaction
                   until the original anchor click has
                   completed its default action.
                */

                if (root && "inert" in root) {

                    root.inert = true;
                }

                try {

                    okButton.focus({
                        preventScroll: true
                    });

                } catch (error) {

                    okButton.focus();
                }
            }
        });
    }

    /* ================================================
       CLOSE DOWNLOAD POPUP
    ================================================ */

    function closePopup(immediate = false) {

        if (closeTimer !== null) {

            clearTimeout(closeTimer);

            closeTimer = null;
        }

        popupOpen = false;

        overlay.classList.remove(
            "ml-visible"
        );

        document.body.classList.remove(
            "ml-popup-open"
        );

        if (root && "inert" in root) {

            root.inert = false;
        }

        if (immediate || reducedMotion.matches) {

            overlay.hidden = true;

        } else {

            closeTimer = setTimeout(function () {

                closeTimer = null;

                if (!popupOpen) {

                    overlay.hidden = true;
                }

            }, 240);
        }

        if (
            !immediate &&
            lastFocused &&
            lastFocused.isConnected
        ) {

            try {

                lastFocused.focus({
                    preventScroll: true
                });

            } catch (error) {

                lastFocused.focus();
            }
        }
    }

    /* ================================================
       ORIGINAL DOWNLOAD CLICK

       No preventDefault() on the first valid click.

       Android WebView and browser retain the
       existing <a href="..." download> behavior.
    ================================================ */

    downloadButtons.forEach(function (button) {

        button.addEventListener(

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

                /*
                   Block accidental duplicate requests
                   while the popup is already open.
                */

                if (popupOpen) {

                    event.preventDefault();

                    return;
                }

                /*
                   Original download action continues.
                */

                openPopup(button);
            }
        );
    });

    /* ================================================
       POPUP BUTTONS
    ================================================ */

    closeButton.addEventListener(

        "click",

        function () {

            closePopup();
        }
    );

    okButton.addEventListener(

        "click",

        function () {

            closePopup();
        }
    );

    /* BACKGROUND CLOSE */

    overlay.addEventListener(

        "click",

        function (event) {

            if (event.target === overlay) {

                closePopup();
            }
        }
    );

    /* ================================================
       KEYBOARD HANDLING
    ================================================ */

    document.addEventListener(

        "keydown",

        function (event) {

            if (!popupOpen) {
                return;
            }

            if (event.key === "Escape") {

                event.preventDefault();

                closePopup();

                return;
            }

            /* Keep keyboard focus inside the popup. */

            if (event.key === "Tab") {

                const active =
                    document.activeElement;

                if (event.shiftKey) {

                    if (
                        active === closeButton ||
                        !overlay.contains(active)
                    ) {

                        event.preventDefault();

                        okButton.focus();
                    }

                } else {

                    if (
                        active === okButton ||
                        !overlay.contains(active)
                    ) {

                        event.preventDefault();

                        closeButton.focus();
                    }
                }
            }
        }
    );

    /* ================================================
       OPTIONAL ANDROID BACK SUPPORT

       Native integration can call this function.
    ================================================ */

    window.PJMCMaterialHandleBack = function () {

        if (!popupOpen) {

            return false;
        }

        closePopup();

        return true;
    };

    /* ================================================
       RESET WHEN RETURNING TO THE PAGE
    ================================================ */

    window.addEventListener(

        "pagehide",

        function () {

            if (popupOpen || closeTimer !== null) {

                closePopup(true);
            }
        }
    );

    window.addEventListener(

        "pageshow",

        function (event) {

            if (
                event.persisted &&
                (popupOpen || closeTimer !== null)
            ) {

                closePopup(true);
            }
        }
    );

})();

</script>

<!-- ==================================================
     PJMC COMMON BOTTOM NAVIGATION
=================================================== -->

<?php

require_once __DIR__ . '/../bottom_nav.php';

?>

<!-- EXISTING GLOBAL LANGUAGE ENGINE -->

<script src="/student/global-language.js"></script>

</body>

</html>