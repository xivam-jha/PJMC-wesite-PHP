<?php

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);

/*
=========================================================
PJMC STUDENT ERP
Premium Gallery - Album Library

File: student/gallery/index.php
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
    SELECT *
    FROM students
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$student_id]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {

    $_SESSION = [];

    if (ini_get("session.use_cookies")) {

        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }

    session_destroy();

    header("Location: ../login.php");
    exit;
}

/* =====================================================
   HTML ESCAPE
===================================================== */

$escape = static function ($value) {

    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
};

/* =====================================================
   STUDENT PHOTO
===================================================== */

$photo = "../../uploads/students/default.png";

if (!empty($student['photo'])) {

    $file =
        "../../uploads/students/" .
        $student['photo'];

    if (is_file($file)) {

        $photo = $file;
    }
}

/* =====================================================
   ALBUMS WITH FILE COUNT

   Existing visibility and permissions preserved.
   File counts are retrieved in the same query.
===================================================== */

$albums = $conn->prepare("
    SELECT
        ga.*,

        (
            SELECT COUNT(*)
            FROM gallery_files gf
            WHERE gf.album_id = ga.id
        ) AS total_files

    FROM gallery_albums ga

    WHERE
        ga.visibility = 'all'

        OR (
            ga.visibility = 'class'

            AND EXISTS (
                SELECT 1
                FROM gallery_classes gc
                WHERE gc.album_id = ga.id
                  AND gc.class = ?
            )
        )

        OR (
            ga.visibility = 'student'

            AND EXISTS (
                SELECT 1
                FROM gallery_permissions gp
                WHERE gp.album_id = ga.id
                  AND gp.student_id = ?
            )
        )

    ORDER BY
        ga.display_order ASC,
        ga.id ASC
");

$albums->execute([
    $student['class'],
    $student_id
]);

$albumRows = $albums->fetchAll(PDO::FETCH_ASSOC);

$totalAlbums = count($albumRows);

$totalGalleryFiles = 0;

foreach ($albumRows as $album) {

    $totalGalleryFiles +=
        (int)$album['total_files'];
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

<title>Student Gallery | PJMC</title>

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
   PJMC GALLERY THEME
===================================================== */

:root {

    --ga-background: #edf1f7;

    --ga-surface: #f3f6fb;

    --ga-primary: #2563eb;

    --ga-text: #23344c;

    --ga-muted: #78879b;

    --ga-border:
        rgba(255, 255, 255, .95);

    --ga-shadow:
        7px 7px 16px rgba(164, 177, 197, .34),
        -7px -7px 16px rgba(255, 255, 255, .95);

    --ga-inset:
        inset 3px 3px 7px #dce3ee,
        inset -3px -3px 7px #ffffff;
}

body {

    margin: 0;

    background: var(--ga-background);

    font-family: Arial, sans-serif;

    -webkit-tap-highlight-color: transparent;
}

#pjmcGalleryLibrary {

    min-height: 100vh;

    color: var(--ga-text);

    padding-bottom:
        calc(110px + env(safe-area-inset-bottom, 0px));
}

#pjmcGalleryLibrary * {

    box-sizing: border-box;
}

#pjmcGalleryLibrary [hidden] {

    display: none !important;
}

/* =====================================================
   PREMIUM HEADER
===================================================== */

.ga-header {

    position: sticky;

    top: 0;

    z-index: 90;

    background:
        rgba(237, 241, 247, .94);

    backdrop-filter: blur(22px);

    -webkit-backdrop-filter: blur(22px);

    border-bottom:
        1px solid rgba(255, 255, 255, .85);
}

.ga-header-inner {

    max-width: 1280px;

    margin: auto;

    padding: 17px 22px;

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 15px;
}

.ga-heading {

    margin: 0;

    font-size: 26px;

    font-weight: 800;

    letter-spacing: -.9px;
}

.ga-header-icon {

    width: 49px;

    height: 49px;

    flex-shrink: 0;

    border-radius: 17px;

    display: flex;

    align-items: center;

    justify-content: center;

    background: var(--ga-surface);

    color: var(--ga-primary);

    font-size: 21px;

    border: 1px solid var(--ga-border);

    box-shadow: var(--ga-shadow);
}

/* =====================================================
   PAGE CONTAINER
===================================================== */

.ga-container {

    max-width: 1280px;

    margin: auto;

    padding: 24px 22px;
}

/* =====================================================
   STUDENT PROFILE CARD
===================================================== */

.ga-profile {

    position: relative;

    display: flex;

    align-items: center;

    gap: 17px;

    min-width: 0;

    overflow: hidden;

    padding: 22px;

    margin-bottom: 28px;

    border-radius: 27px;

    background:
        linear-gradient(
            140deg,
            #f9fbff,
            #e8eef7
        );

    border: 1px solid var(--ga-border);

    box-shadow: var(--ga-shadow);
}

.ga-profile::before {

    content: "";

    position: absolute;

    width: 220px;

    height: 220px;

    border-radius: 50%;

    top: -145px;

    right: -45px;

    background:
        rgba(133, 172, 235, .10);

    pointer-events: none;
}

.ga-avatar {

    position: relative;

    display: flex;

    align-items: center;

    justify-content: center;

    width: 70px;

    height: 70px;

    flex-shrink: 0;

    border-radius: 23px;

    background:
        linear-gradient(
            145deg,
            #e0e9f7,
            #ccd9ec
        );

    color: #7891b1;

    font-size: 27px;

    border: 3px solid #ffffff;

    box-shadow:
        4px 4px 10px #ced8e6;

    overflow: hidden;
}

.ga-avatar img {

    position: absolute;

    inset: 0;

    width: 100%;

    height: 100%;

    display: block;

    object-fit: cover;
}

.ga-student-info {

    position: relative;

    flex: 1;

    min-width: 0;
}

.ga-student-name {

    font-size: 20px;

    font-weight: 750;

    line-height: 1.35;

    overflow-wrap: anywhere;

    margin: 0;
}

.ga-student-class {

    font-size: 13px;

    color: #728197;

    margin-top: 5px;

    overflow-wrap: anywhere;
}

.ga-profile-count {

    position: relative;

    min-width: 68px;

    flex-shrink: 0;

    padding: 9px 13px;

    text-align: center;

    border-radius: 17px;

    background: #edf2fa;

    box-shadow: var(--ga-inset);
}

.ga-count-value {

    font-size: 25px;

    font-weight: 800;

    color: var(--ga-primary);

    line-height: 1.2;

    font-variant-numeric: tabular-nums;
}

.ga-count-label {

    font-size: 11px;

    color: #76859a;

    margin-top: 4px;
}

/* =====================================================
   ALBUM SEARCH
===================================================== */

.ga-search {

    display: flex;

    align-items: center;

    gap: 13px;

    padding: 0 17px;

    height: 52px;

    margin-bottom: 28px;

    border-radius: 17px;

    background: #eaf0f7;

    box-shadow: var(--ga-inset);

    border: 1px solid rgba(255,255,255,.6);

    transition:
        box-shadow .2s,
        border-color .2s;
}

.ga-search:focus-within {

    border-color: #a2bff2;

    box-shadow:
        var(--ga-inset),
        0 0 0 3px rgba(37,99,235,.07);
}

.ga-search-icon {

    color: #8293a9;

    font-size: 16px;
}

.ga-search input {

    flex: 1;

    width: 100%;

    min-width: 0;

    border: none;

    outline: none;

    background: transparent;

    color: var(--ga-text);

    font-size: 14px;

    padding: 0;

    height: 100%;
}

.ga-search input::placeholder {

    color: #8998ab;
}

.ga-search input::-webkit-search-cancel-button {

    display: none;
}

.ga-clear-search {

    display: flex;

    align-items: center;

    justify-content: center;

    width: 29px;

    height: 29px;

    flex-shrink: 0;

    border: 0;

    border-radius: 10px;

    background: #dce5f2;

    color: #637792;

    cursor: pointer;
}

.ga-clear-search:active {

    transform: scale(.9);
}

/* =====================================================
   SECTION HEADING
===================================================== */

.ga-section-heading {

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 12px;

    margin-bottom: 20px;
}

.ga-section-title {

    margin: 0;

    font-size: 21px;

    font-weight: 800;

    letter-spacing: -.4px;
}

.ga-section-total {

    color: #7e8ca0;

    font-size: 12px;

    font-weight: 600;

    text-align: right;
}

/* =====================================================
   ALBUM GRID
===================================================== */

.ga-grid {

    display: grid;

    grid-template-columns:
        repeat(auto-fill, minmax(260px, 1fr));

    gap: 25px;

    align-items: stretch;
}

/* =====================================================
   ALBUM CARD
===================================================== */

.ga-album-card {

    position: relative;

    display: flex;

    flex-direction: column;

    min-width: 0;

    padding: 10px;

    border-radius: 24px;

    border: 1px solid var(--ga-border);

    background:
        linear-gradient(
            145deg,
            #f8faff,
            #edf2f8
        );

    color: var(--ga-text);

    text-decoration: none;

    box-shadow: var(--ga-shadow);

    cursor: pointer;

    transition:
        transform .24s ease,
        box-shadow .24s ease;
}

@media (hover: hover) {

    .ga-album-card:hover {

        color: var(--ga-text);

        transform: translateY(-5px);

        box-shadow:
            9px 12px 24px rgba(155,171,195,.38),
            -6px -6px 14px rgba(255,255,255,.95);
    }

    .ga-album-card:hover .ga-cover-image {

        transform: scale(1.045);
    }

    .ga-album-card:hover .ga-open-arrow {

        background: #2563eb;

        color: #ffffff;

        transform: translate(2px, -2px);
    }
}

.ga-album-card:active {

    transform: scale(.975);

    box-shadow:
        3px 3px 9px rgba(164,177,197,.32),
        -3px -3px 9px #ffffff;
}

.ga-album-card:focus-visible {

    outline: 2px solid #78a4ff;

    outline-offset: 4px;
}

/* =====================================================
   STACKED PHOTO ALBUM EFFECT
===================================================== */

.ga-cover-stack {

    position: relative;

    margin-top: 8px;

    margin-bottom: 1px;
}

.ga-cover-stack::before {

    content: "";

    position: absolute;

    top: -8px;

    left: 13px;

    right: 13px;

    height: 34px;

    border-radius: 14px;

    background: #cbd8e9;

    border: 1px solid #f8fbff;
}

.ga-cover-stack::after {

    content: "";

    position: absolute;

    top: -4px;

    left: 6px;

    right: 6px;

    height: 32px;

    border-radius: 15px;

    background: #e0e8f3;

    border: 1px solid #ffffff;
}

/* =====================================================
   ALBUM COVER
===================================================== */

.ga-cover {

    position: relative;

    z-index: 1;

    width: 100%;

    aspect-ratio: 4 / 3;

    overflow: hidden;

    border-radius: 17px;

    isolation: isolate;

    background:
        linear-gradient(
            145deg,
            #dce7f8,
            #c5d5eb
        );
}

.ga-cover-placeholder {

    position: absolute;

    inset: 0;

    display: flex;

    justify-content: center;

    align-items: center;

    color: #8ca4c3;

    font-size: 42px;
}

.ga-cover-image {

    position: absolute;

    inset: 0;

    display: block;

    width: 100%;

    height: 100%;

    object-fit: cover;

    transition: transform .4s ease;
}

.ga-cover-shade {

    position: absolute;

    inset: 0;

    pointer-events: none;

    background:
        linear-gradient(
            180deg,
            transparent 50%,
            rgba(10, 20, 40, .24)
        );
}

/* =====================================================
   GLASS FILE COUNT
===================================================== */

.ga-cover-count {

    position: absolute;

    z-index: 2;

    bottom: 10px;

    right: 10px;

    display: flex;

    align-items: center;

    gap: 6px;

    padding: 7px 11px;

    border-radius: 12px;

    background:
        rgba(20, 30, 48, .58);

    backdrop-filter: blur(12px);

    -webkit-backdrop-filter: blur(12px);

    border:
        1px solid rgba(255,255,255,.25);

    color: #ffffff;

    font-size: 11px;

    font-weight: 700;

    white-space: nowrap;
}

/* =====================================================
   ALBUM INFORMATION
===================================================== */

.ga-album-info {

    flex: 1;

    display: flex;

    flex-direction: column;

    min-width: 0;

    padding: 14px 5px 4px;
}

.ga-album-title {

    font-size: 17px;

    font-weight: 750;

    line-height: 1.4;

    margin: 0;

    overflow-wrap: anywhere;

    display: -webkit-box;

    -webkit-line-clamp: 2;

    -webkit-box-orient: vertical;

    overflow: hidden;
}

.ga-album-description {

    font-size: 12px;

    line-height: 1.6;

    color: #7a899c;

    margin: 7px 0 0;

    overflow-wrap: anywhere;

    display: -webkit-box;

    -webkit-line-clamp: 2;

    -webkit-box-orient: vertical;

    overflow: hidden;
}

/* =====================================================
   ALBUM VISIBILITY
===================================================== */

.ga-visibility {

    display: flex;

    align-items: center;

    gap: 6px;

    margin-top: 12px;

    color: #7587a1;

    font-size: 11px;

    font-weight: 600;
}

.ga-visibility i {

    color: #6988b3;

    font-size: 11px;
}

/* =====================================================
   OPEN ALBUM
===================================================== */

.ga-open-row {

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 6px;

    margin-top: auto;

    padding-top: 15px;

    padding-bottom: 3px;
}

.ga-open-text {

    font-size: 13px;

    font-weight: 700;

    color: var(--ga-primary);
}

.ga-open-arrow {

    display: flex;

    justify-content: center;

    align-items: center;

    width: 35px;

    height: 35px;

    flex-shrink: 0;

    border-radius: 12px;

    background: #e4ecfb;

    color: var(--ga-primary);

    border: 1px solid rgba(255,255,255,.9);

    box-shadow:
        3px 3px 7px #d8e1ee,
        -3px -3px 7px #ffffff;

    transition:
        background .2s,
        color .2s,
        transform .2s;
}

/* =====================================================
   EMPTY STATE
===================================================== */

.ga-empty {

    grid-column: 1 / -1;

    padding: 55px 20px;

    text-align: center;

    border-radius: 27px;

    background: var(--ga-surface);

    border: 1px solid var(--ga-border);

    box-shadow: var(--ga-shadow);
}

.ga-empty-icon {

    display: flex;

    align-items: center;

    justify-content: center;

    width: 86px;

    height: 86px;

    margin: 0 auto 22px;

    border-radius: 27px;

    background: #eaf0f8;

    color: #7495c8;

    font-size: 33px;

    box-shadow: var(--ga-inset);
}

.ga-empty-title {

    font-size: 18px;

    font-weight: 750;

    margin: 0 0 9px;
}

.ga-empty-message {

    font-size: 13px;

    color: var(--ga-muted);

    line-height: 1.6;

    margin: 0;
}

/* =====================================================
   MOBILE RESPONSIVE
===================================================== */

@media (max-width: 650px) {

    .ga-header-inner {

        padding: 13px 16px;
    }

    .ga-heading {

        font-size: 23px;
    }

    .ga-header-icon {

        width: 43px;

        height: 43px;

        font-size: 18px;

        border-radius: 14px;
    }

    .ga-container {

        padding: 19px 14px;
    }

    .ga-profile {

        padding: 16px 13px;

        gap: 11px;

        border-radius: 23px;

        margin-bottom: 23px;
    }

    .ga-avatar {

        width: 57px;

        height: 57px;

        border-radius: 19px;

        font-size: 23px;
    }

    .ga-student-name {

        font-size: 16px;
    }

    .ga-student-class {

        font-size: 12px;
    }

    .ga-profile-count {

        min-width: 55px;

        padding: 8px;

        border-radius: 14px;
    }

    .ga-count-value {

        font-size: 22px;
    }

    .ga-count-label {

        font-size: 10px;
    }

    .ga-search {

        height: 48px;

        margin-bottom: 23px;
    }

    .ga-section-title {

        font-size: 19px;
    }

    .ga-section-total {

        font-size: 11px;
    }

    .ga-grid {

        grid-template-columns:
            repeat(2, minmax(0, 1fr));

        gap: 14px;
    }

    .ga-album-card {

        padding: 6px;

        border-radius: 19px;
    }

    .ga-cover-stack {

        margin-top: 6px;
    }

    .ga-cover-stack::before {

        top: -6px;

        left: 10px;

        right: 10px;
    }

    .ga-cover-stack::after {

        top: -3px;

        left: 5px;

        right: 5px;
    }

    .ga-cover {

        border-radius: 13px;

        aspect-ratio: 4 / 3;
    }

    .ga-cover-placeholder {

        font-size: 30px;
    }

    .ga-cover-count {

        bottom: 6px;

        right: 6px;

        padding: 5px 7px;

        border-radius: 9px;

        font-size: 10px;
    }

    .ga-album-info {

        padding: 11px 4px 3px;
    }

    .ga-album-title {

        font-size: 14px;
    }

    .ga-album-description {

        font-size: 11px;
    }

    .ga-visibility {

        font-size: 10px;

        margin-top: 9px;
    }

    .ga-open-row {

        padding-top: 12px;
    }

    .ga-open-text {

        font-size: 11px;
    }

    .ga-open-arrow {

        width: 29px;

        height: 29px;

        border-radius: 10px;

        font-size: 11px;
    }

    .ga-empty {

        padding: 42px 15px;
    }
}

/* =====================================================
   EXTRA SMALL MOBILE
===================================================== */

@media (max-width: 340px) {

    .ga-grid {

        grid-template-columns: 1fr;
    }

    .ga-cover {

        aspect-ratio: 16 / 10;
    }

    .ga-album-title {

        font-size: 16px;
    }

    .ga-student-name {

        font-size: 14px;
    }
}

/* =====================================================
   LARGE DESKTOP
===================================================== */

@media (min-width: 1200px) {

    .ga-grid {

        grid-template-columns:
            repeat(4, minmax(0, 1fr));
    }

    .ga-profile {

        padding: 25px;
    }
}

/* =====================================================
   SMOOTH PAGE ENTRY
===================================================== */

@keyframes gaPageEnter {

    from {

        opacity: 0;

        transform: translateY(7px);
    }

    to {

        opacity: 1;

        transform: translateY(0);
    }
}

.ga-profile,
.ga-section-heading,
.ga-grid {

    animation:
        gaPageEnter .28s ease-out both;
}

.ga-grid {

    animation-delay: .04s;
}

/* =====================================================
   ACCESSIBILITY
===================================================== */

@media (prefers-reduced-motion: reduce) {

    #pjmcGalleryLibrary * {

        animation: none !important;

        transition: none !important;
    }
}

</style>

</head>

<body>

<main id="pjmcGalleryLibrary">

    <!-- =============================================
         HEADER
    ============================================== -->

    <header class="ga-header">

        <div class="ga-header-inner">

            <h1 class="ga-heading">

                Gallery

            </h1>

            <div
                class="ga-header-icon"
                aria-hidden="true"
            >

                <i class="fa-regular fa-images"></i>

            </div>

        </div>

    </header>

    <div class="ga-container">

        <!-- =========================================
             STUDENT PROFILE
        ========================================== -->

        <section class="ga-profile">

            <div class="ga-avatar">

                <i
                    class="fa-solid fa-user"
                    aria-hidden="true"
                ></i>

                <?php if (is_file($photo)) { ?>

                    <img

                        src="<?= $escape($photo) ?>"

                        alt="Student Photo"

                        class="ga-safe-image"

                        decoding="async"

                        draggable="false"
                    >

                <?php } ?>

            </div>

            <div class="ga-student-info">

                <h2 class="ga-student-name">

                    <?= $escape($student['student_name']) ?>

                </h2>

                <div class="ga-student-class">

                    Class <?= $escape($student['class']) ?>

                </div>

            </div>

            <div class="ga-profile-count">

                <div class="ga-count-value">

                    <?= $totalAlbums ?>

                </div>

                <div class="ga-count-label">

                    <?= $totalAlbums === 1 ? 'Album' : 'Albums' ?>

                </div>

            </div>

        </section>

        <!-- =========================================
             ALBUM SEARCH
        ========================================== -->

        <?php if ($totalAlbums > 1) { ?>

            <div
                class="ga-search"
                id="gaSearchBox"
                hidden
            >

                <i
                    class="fa-solid fa-magnifying-glass ga-search-icon"
                    aria-hidden="true"
                ></i>

                <input

                    type="search"

                    id="gaSearchInput"

                    placeholder="Search albums"

                    aria-label="Search albums"

                    autocomplete="off"

                    spellcheck="false"
                >

                <button

                    type="button"

                    id="gaClearSearch"

                    class="ga-clear-search"

                    aria-label="Clear search"

                    hidden
                >

                    <i class="fa-solid fa-xmark"></i>

                </button>

            </div>

        <?php } ?>

        <!-- =========================================
             ALBUM SECTION
        ========================================== -->

        <div class="ga-section-heading">

            <h2 class="ga-section-title">

                Albums

            </h2>

            <span
                class="ga-section-total"
                id="gaSectionTotal"
                aria-live="polite"
            >

                <?= $totalGalleryFiles ?>

                <?= $totalGalleryFiles === 1 ? 'file' : 'files' ?>

            </span>

        </div>

        <!-- =========================================
             ALBUM GRID
        ========================================== -->

        <div
            class="ga-grid"
            id="gaAlbumGrid"
        >

            <?php if (!empty($albumRows)) { ?>

                <?php foreach ($albumRows as $album) {

                    /* =============================
                       COVER IMAGE
                    ============================= */

                    $cover =
                        "../../uploads/gallery/default.jpg";

                    if (!empty($album['cover_image'])) {

                        $file =
                            "../../uploads/gallery/" .
                            $album['cover_image'];

                        if (is_file($file)) {

                            $cover = $file;
                        }
                    }

                    /* =============================
                       ALBUM DETAILS
                    ============================= */

                    $albumId =
                        (int)$album['id'];

                    $albumTitle =
                        (string)$album['title'];

                    $albumDescription =
                        trim(
                            (string)($album['description'] ?? '')
                        );

                    $totalFiles =
                        (int)$album['total_files'];

                    /* =============================
                       VISIBILITY LABEL
                    ============================= */

                    $visibility =
                        $album['visibility'];

                    $visibilityLabel = '';

                    $visibilityIcon =
                        'fa-solid fa-users';

                    switch ($visibility) {

                        case 'all':

                            $visibilityLabel =
                                'All students';

                            $visibilityIcon =
                                'fa-solid fa-users';

                            break;

                        case 'class':

                            $visibilityLabel =
                                'Your class';

                            $visibilityIcon =
                                'fa-solid fa-graduation-cap';

                            break;

                        case 'student':

                            $visibilityLabel =
                                'Personal album';

                            $visibilityIcon =
                                'fa-solid fa-user';

                            break;
                    }

                ?>

                <!-- =================================
                     CLICKABLE ALBUM CARD
                ================================== -->

                <a

                    href="view.php?id=<?= $albumId ?>"

                    class="ga-album-card"

                    data-files="<?= $totalFiles ?>"

                    data-search="<?= $escape(
                        $albumTitle . ' ' . $albumDescription
                    ) ?>"

                    aria-label="<?= $escape(
                        'Open album: ' . $albumTitle
                    ) ?>"
                >

                    <!-- STACKED COVER -->

                    <div class="ga-cover-stack">

                        <div class="ga-cover">

                            <div
                                class="ga-cover-placeholder"
                                aria-hidden="true"
                            >

                                <i class="fa-regular fa-images"></i>

                            </div>

                            <?php if (is_file($cover)) { ?>

                                <img

                                    src="<?= $escape($cover) ?>"

                                    class="ga-cover-image ga-safe-image"

                                    alt="<?= $escape($albumTitle) ?>"

                                    loading="lazy"

                                    decoding="async"

                                    draggable="false"
                                >

                            <?php } ?>

                            <div class="ga-cover-shade"></div>

                            <!-- FILE COUNT -->

                            <span class="ga-cover-count">

                                <i class="fa-regular fa-image"></i>

                                <?= $totalFiles ?>

                                <?= $totalFiles === 1 ? 'file' : 'files' ?>

                            </span>

                        </div>

                    </div>

                    <!-- ALBUM INFORMATION -->

                    <div class="ga-album-info">

                        <h3 class="ga-album-title">

                            <?= $escape($albumTitle) ?>

                        </h3>

                        <?php if ($albumDescription !== '') { ?>

                            <p class="ga-album-description">

                                <?= $escape($albumDescription) ?>

                            </p>

                        <?php } ?>

                        <?php if ($visibilityLabel !== '') { ?>

                            <div class="ga-visibility">

                                <i
                                    class="<?= $escape($visibilityIcon) ?>"
                                    aria-hidden="true"
                                ></i>

                                <?= $escape($visibilityLabel) ?>

                            </div>

                        <?php } ?>

                        <!-- OPEN ALBUM -->

                        <div class="ga-open-row">

                            <span class="ga-open-text">

                                Open album

                            </span>

                            <span
                                class="ga-open-arrow"
                                aria-hidden="true"
                            >

                                <i class="fa-solid fa-arrow-up-right-from-square"></i>

                            </span>

                        </div>

                    </div>

                </a>

                <?php } ?>

                <!-- SEARCH EMPTY STATE -->

                <div
                    class="ga-empty"
                    id="gaSearchEmpty"
                    hidden
                >

                    <div class="ga-empty-icon">

                        <i class="fa-solid fa-magnifying-glass"></i>

                    </div>

                    <h3 class="ga-empty-title">

                        No albums found

                    </h3>

                    <p class="ga-empty-message">

                        Try another search.

                    </p>

                </div>

            <?php } else { ?>

                <!-- EMPTY GALLERY -->

                <div class="ga-empty">

                    <div class="ga-empty-icon">

                        <i class="fa-regular fa-folder-open"></i>

                    </div>

                    <h3 class="ga-empty-title">

                        No albums yet

                    </h3>

                    <p class="ga-empty-message">

                        अभी कोई Gallery Album उपलब्ध नहीं है।

                    </p>

                </div>

            <?php } ?>

        </div>

    </div>

</main>

<!-- ==================================================
     GALLERY JAVASCRIPT
=================================================== -->

<script>

(function () {

    "use strict";

    /* =================================================
       SAFE IMAGE FALLBACK
    ================================================= */

    const safeImages = document.querySelectorAll(

        "#pjmcGalleryLibrary .ga-safe-image"
    );

    safeImages.forEach(function (image) {

        function showPlaceholder() {

            image.hidden = true;
        }

        image.addEventListener(

            "error",

            showPlaceholder
        );

        if (
            image.complete &&
            image.naturalWidth === 0
        ) {

            showPlaceholder();
        }

    });

    /* =================================================
       LOCAL ALBUM SEARCH
    ================================================= */

    const searchBox =
        document.getElementById("gaSearchBox");

    const searchInput =
        document.getElementById("gaSearchInput");

    const clearButton =
        document.getElementById("gaClearSearch");

    const searchEmpty =
        document.getElementById("gaSearchEmpty");

    const sectionTotal =
        document.getElementById("gaSectionTotal");

    const cards = Array.from(

        document.querySelectorAll(".ga-album-card")
    );

    const allFileCount = cards.reduce(

        function (total, card) {

            return total +
                (Number(card.dataset.files) || 0);
        },

        0
    );

    /* =================================================
       NORMALIZE SEARCH TEXT
    ================================================= */

    function normalizeText(value) {

        return String(value || "")

            .normalize("NFKC")

            .toLocaleLowerCase()

            .trim();
    }

    /* =================================================
       SEARCH INDEX

       No API or database request is required.
    ================================================= */

    const searchableAlbums = cards.map(

        function (card) {

            return {

                element: card,

                text: normalizeText(
                    card.dataset.search
                ),

                files:
                    Number(card.dataset.files) || 0

            };
        }
    );

    /* =================================================
       FILTER ALBUMS
    ================================================= */

    function filterAlbums() {

        if (!searchInput) {

            return;
        }

        const query = normalizeText(

            searchInput.value
        );

        const words = query

            ? query.split(/\s+/)

            : [];

        let visibleAlbums = 0;

        searchableAlbums.forEach(

            function (album) {

                const matches = words.every(

                    function (word) {

                        return album.text.includes(word);
                    }
                );

                album.element.hidden =
                    !matches;

                if (matches) {

                    visibleAlbums++;
                }
            }
        );

        if (clearButton) {

            clearButton.hidden =
                searchInput.value.length === 0;
        }

        if (searchEmpty) {

            searchEmpty.hidden =
                visibleAlbums !== 0;
        }

        if (sectionTotal) {

            if (query) {

                sectionTotal.textContent =

                    visibleAlbums +

                    (
                        visibleAlbums === 1

                            ? " album"

                            : " albums"
                    );

            } else {

                sectionTotal.textContent =

                    allFileCount +

                    (
                        allFileCount === 1

                            ? " file"

                            : " files"
                    );
            }
        }
    }

    /* =================================================
       SEARCH EVENTS
    ================================================= */

    if (searchInput && searchBox) {

        searchBox.hidden = false;

        searchInput.addEventListener(

            "input",

            filterAlbums
        );

        searchInput.addEventListener(

            "keydown",

            function (event) {

                if (event.key === "Escape") {

                    searchInput.value = "";

                    filterAlbums();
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

                    filterAlbums();

                    searchInput.focus();
                }
            );
        }

        filterAlbums();

        /*
          Restore the filtered list if the student
          returns from an opened album.
        */

        window.addEventListener(

            "pageshow",

            filterAlbums
        );
    }

})();

</script>

<!-- BOOTSTRAP -->

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
></script>

<!-- ==================================================
     PJMC COMMON BOTTOM NAVIGATION
=================================================== -->

<?php

require_once __DIR__ . '/../bottom_nav.php';

?>

</body>

</html>