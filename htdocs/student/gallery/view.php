<?php

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);

/*
=========================================================
PJMC STUDENT ERP
Student Gallery - Album View
File: student/gallery/view.php
=========================================================
*/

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

/* STUDENT DETAILS */

$studentStmt = $conn->prepare("
    SELECT id, student_name, class, photo
    FROM students
    WHERE id = ?
    LIMIT 1
");

$studentStmt->execute([$student_id]);

$student = $studentStmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    $_SESSION = [];
    session_destroy();

    header("Location: ../login.php");
    exit;
}

/* ALBUM ID */

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: index.php");
    exit;
}

$album_id = (int)$_GET['id'];

/* EXISTING GALLERY TRACKING */

try {

    $conn->exec("
        CREATE TABLE IF NOT EXISTS gallery_view_history (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id INT NOT NULL,
            album_id INT NOT NULL,
            opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_student_id (student_id),
            KEY idx_album_id (album_id),
            KEY idx_opened_at (opened_at)
        ) ENGINE=InnoDB
        DEFAULT CHARSET=utf8mb4
        COLLATE=utf8mb4_unicode_ci
    ");

} catch (Throwable $e) {
    // Gallery will remain available.
}

/* ALBUM PERMISSION */

$stmt = $conn->prepare("
    SELECT ga.*
    FROM gallery_albums ga
    WHERE ga.id = ?
    AND (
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
    )
    LIMIT 1
");

$stmt->execute([
    $album_id,
    $student['class'],
    $student_id
]);

$album = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$album) {
    header("Location: index.php");
    exit;
}

/* SAVE ALBUM OPEN RECORD */

try {

    $viewLog = $conn->prepare("
        INSERT INTO gallery_view_history
        (student_id, album_id, opened_at)
        VALUES (?, ?, NOW())
    ");

    $viewLog->execute([
        $student_id,
        $album_id
    ]);

} catch (Throwable $e) {
    // Tracking failure must not block the gallery.
}

/* GALLERY FILES */

$files = $conn->prepare("
    SELECT *
    FROM gallery_files
    WHERE album_id = ?
    ORDER BY display_order ASC, id ASC
");

$files->execute([$album_id]);

$galleryFiles = $files->fetchAll(PDO::FETCH_ASSOC);

$photoCount = 0;
$videoCount = 0;

foreach ($galleryFiles as $item) {

    if ($item['file_type'] === 'photo') {
        $photoCount++;
    } else {
        $videoCount++;
    }
}

$galleryEscape = static function ($value) {

    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
};

?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1, viewport-fit=cover"
>

<title><?= $galleryEscape($album['title']) ?></title>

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

    --pg-bg: #edf1f7;
    --pg-surface: #f2f5fa;
    --pg-primary: #2563eb;
    --pg-text: #202d42;
    --pg-muted: #8490a4;

    --pg-shadow:
        7px 7px 16px rgba(163, 177, 198, .35),
        -7px -7px 16px rgba(255, 255, 255, .95);
}

body {

    margin: 0;
    background: var(--pg-bg);
    font-family: Arial, sans-serif;

    -webkit-tap-highlight-color: transparent;
}

body.pg-scroll-lock {

    overflow: hidden;
}

#pjmcGalleryPage {

    color: var(--pg-text);
    min-height: 100vh;

    padding-bottom:
        calc(110px + env(safe-area-inset-bottom, 0px));
}

#pjmcGalleryPage * {

    box-sizing: border-box;
}

/* =====================================================
   HEADER
===================================================== */

.pg-header {

    position: sticky;
    top: 0;
    z-index: 90;

    background: rgba(237, 241, 247, .94);

    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);

    padding: 15px 18px;

    border-bottom:
        1px solid rgba(255, 255, 255, .85);
}

.pg-header-inner {

    max-width: 1250px;
    margin: auto;

    display: flex;
    align-items: center;
    gap: 16px;
}

.pg-back {

    width: 46px;
    height: 46px;

    flex-shrink: 0;

    border: 0;
    border-radius: 16px;

    background: var(--pg-surface);
    color: var(--pg-primary);

    display: flex;
    align-items: center;
    justify-content: center;

    box-shadow: var(--pg-shadow);

    text-decoration: none;

    transition:
        transform .18s,
        box-shadow .18s;
}

.pg-back:active {

    transform: scale(.94);

    box-shadow:
        inset 3px 3px 7px #d4dbe7,
        inset -3px -3px 7px #fff;
}

.pg-header-title {

    font-size: 19px;
    font-weight: 750;

    margin: 0;
}

.pg-header-subtitle {

    margin-top: 3px;

    font-size: 12px;
    color: var(--pg-muted);
}

/* =====================================================
   ALBUM INFORMATION
===================================================== */

.pg-container {

    max-width: 1250px;
    margin: auto;

    padding: 22px 18px;
}

.pg-album {

    padding: 24px;

    margin-bottom: 26px;

    border-radius: 26px;

    background: linear-gradient(
        145deg,
        #f8faff,
        #e9eff8
    );

    border: 1px solid rgba(255,255,255,.9);

    box-shadow: var(--pg-shadow);
}

.pg-album-title {

    font-size: clamp(22px, 4vw, 30px);
    font-weight: 800;

    overflow-wrap: anywhere;

    margin: 0;
}

.pg-album-description {

    color: #68788e;

    font-size: 14px;
    line-height: 1.65;

    margin: 10px 0 0;

    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.pg-album-stats {

    display: flex;
    flex-wrap: wrap;

    gap: 10px;

    margin-top: 18px;
}

.pg-stat {

    display: inline-flex;
    align-items: center;
    gap: 8px;

    padding: 9px 14px;

    border-radius: 14px;

    background: #edf2f9;

    box-shadow:
        inset 2px 2px 5px #dce3ef,
        inset -2px -2px 5px #fff;

    font-size: 12px;
    font-weight: 700;

    color: #506581;
}

.pg-stat i {

    color: var(--pg-primary);
}

/* =====================================================
   GALLERY GRID
===================================================== */

.pg-grid {

    display: grid;

    grid-template-columns:
        repeat(auto-fill, minmax(235px, 1fr));

    gap: 20px;

    align-items: start;
}

.pg-card {

    min-width: 0;

    border-radius: 22px;

    background: var(--pg-surface);

    border: 1px solid rgba(255,255,255,.9);

    box-shadow: var(--pg-shadow);
}

.pg-photo-button {

    position: relative;

    display: block;

    width: 100%;

    padding: 0;

    border: 0;

    border-radius: 21px 21px 0 0;

    overflow: hidden;

    cursor: pointer;

    background: #dfe7f2;
}

.pg-gallery-img {

    display: block;

    width: 100%;

    aspect-ratio: 1.15;

    object-fit: cover;

    transition: transform .35s ease;
}

@media (hover: hover) {

    .pg-photo-button:hover .pg-gallery-img {

        transform: scale(1.055);
    }
}

.pg-photo-button:active .pg-gallery-img {

    transform: scale(.97);
}

.pg-expand-icon {

    position: absolute;

    right: 10px;
    bottom: 10px;

    width: 36px;
    height: 36px;

    border-radius: 12px;

    background: rgba(255,255,255,.78);

    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);

    color: #223753;

    display: flex;
    justify-content: center;
    align-items: center;

    box-shadow:
        0 3px 12px rgba(0,0,0,.15);

    pointer-events: none;
}

/* =====================================================
   FILE INFORMATION
===================================================== */

.pg-file-info {

    padding: 14px;
}

.pg-file-title {

    font-size: 13px;
    font-weight: 700;

    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}

.pg-file-date {

    font-size: 11px;

    color: var(--pg-muted);

    margin-top: 7px;

    display: flex;
    align-items: center;
    gap: 6px;
}

/* =====================================================
   PREMIUM VIDEO PLAYER
===================================================== */

.pg-player {

    position: relative;

    background: #111722;

    border-radius: 21px 21px 0 0;

    overflow: hidden;
}

.pg-video-stage {

    position: relative;

    display: flex;
    align-items: center;
    justify-content: center;

    background: #080b11;

    aspect-ratio: 16 / 10;
}

.pg-video {

    display: block;

    width: 100%;
    height: 100%;

    object-fit: contain;
}

.pg-center-play {

    position: absolute;

    width: 60px;
    height: 60px;

    border: 1px solid rgba(255,255,255,.35);

    border-radius: 50%;

    background: rgba(255,255,255,.19);

    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);

    color: #fff;

    font-size: 21px;

    display: flex;
    align-items: center;
    justify-content: center;

    cursor: pointer;

    transition:
        opacity .2s,
        transform .2s;
}

.pg-center-play:active {

    transform: scale(.9);
}

.pg-player.pg-playing .pg-center-play {

    opacity: 0;
    pointer-events: none;
}

.pg-video-controls {

    padding: 9px 12px 12px;

    color: white;

    background:
        linear-gradient(145deg, #182131, #101722);
}

.pg-seek {

    display: block;

    width: 100%;

    height: 16px;

    accent-color: #73a5ff;

    cursor: pointer;
}

.pg-control-row {

    display: flex;

    align-items: center;

    gap: 8px;

    margin-top: 5px;
}

.pg-video-btn {

    width: 34px;
    height: 34px;

    border: none;
    border-radius: 11px;

    background: rgba(255,255,255,.08);

    color: white;

    display: flex;

    align-items: center;
    justify-content: center;

    cursor: pointer;
}

.pg-video-btn:active {

    transform: scale(.93);
}

.pg-video-time {

    flex: 1;

    min-width: 0;

    font-size: 10px;

    font-variant-numeric: tabular-nums;

    color: #d7dfed;

    white-space: nowrap;
}

.pg-video-controls[hidden],
.pg-center-play[hidden] {

    display: none !important;
}

/* VIDEO FULLSCREEN PREVIEW */

.pg-player.pg-fullscreen {

    position: fixed;

    inset: 0;

    width: 100%;
    height: 100%;

    height: 100dvh;

    z-index: 99999;

    border-radius: 0;

    background: #000;

    display: flex;
    flex-direction: column;

    padding-top: env(safe-area-inset-top, 0px);
    padding-bottom: env(safe-area-inset-bottom, 0px);
}

.pg-player.pg-fullscreen .pg-video-stage {

    flex: 1;

    min-height: 0;

    aspect-ratio: auto;
}

.pg-player.pg-fullscreen .pg-video-controls {

    flex-shrink: 0;

    padding: 12px 18px 18px;
}

.pg-player.pg-fullscreen .pg-video-time {

    font-size: 13px;
}

/* =====================================================
   PHOTO VIEWER
===================================================== */

.pg-viewer {

    position: fixed;

    inset: 0;

    width: 100%;
    height: 100%;

    height: 100dvh;

    z-index: 99999;

    display: flex;
    flex-direction: column;

    background: rgba(8, 13, 23, .96);

    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);

    opacity: 0;

    transition: opacity .22s ease;

    overflow: hidden;
}

.pg-viewer[hidden] {

    display: none !important;
}

.pg-viewer.pg-visible {

    opacity: 1;
}

.pg-viewer-header {

    position: relative;

    z-index: 5;

    flex-shrink: 0;

    display: flex;

    align-items: center;
    justify-content: space-between;

    padding: 16px 18px;

    padding-top:
        calc(16px + env(safe-area-inset-top, 0px));

    color: #fff;
}

.pg-counter {

    padding: 10px 18px;

    border-radius: 30px;

    background: rgba(255,255,255,.10);

    border: 1px solid rgba(255,255,255,.13);

    font-size: 13px;
    font-weight: 700;

    font-variant-numeric: tabular-nums;
}

.pg-glass-btn {

    width: 44px;
    height: 44px;

    border-radius: 15px;

    border: 1px solid rgba(255,255,255,.2);

    background: rgba(255,255,255,.12);

    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);

    display: flex;
    align-items: center;
    justify-content: center;

    color: white;

    cursor: pointer;

    transition:
        transform .18s,
        background .18s;
}

.pg-glass-btn:active {

    transform: scale(.91);

    background: rgba(255,255,255,.23);
}

/* =====================================================
   TOUCH & ZOOM AREA
===================================================== */

.pg-viewer-content {

    position: relative;

    flex: 1;

    min-height: 0;

    display: flex;
}

.pg-image-stage {

    position: absolute;

    inset: 0;

    display: flex;

    align-items: center;
    justify-content: center;

    overflow: hidden;

    touch-action: none;

    user-select: none;
    -webkit-user-select: none;
}

.pg-preview-image {

    display: block;

    width: auto;
    height: auto;

    max-width: 100%;
    max-height: 100%;

    object-fit: contain;

    border-radius: 6px;

    transform-origin: center;

    -webkit-user-drag: none;

    will-change: transform;

    cursor: zoom-in;
}

.pg-preview-image.pg-zoomed {

    cursor: grab;
}

.pg-viewer-nav {

    position: absolute;

    top: 50%;

    transform: translateY(-50%);

    z-index: 5;
}

.pg-prev {

    left: 12px;
}

.pg-next {

    right: 12px;
}

.pg-viewer-nav[hidden] {

    display: none !important;
}

.pg-viewer-footer {

    flex-shrink: 0;

    text-align: center;

    padding: 15px 24px;

    padding-bottom:
        calc(18px + env(safe-area-inset-bottom, 0px));

    color: #fff;
}

.pg-preview-title {

    font-size: 14px;

    font-weight: 600;

    overflow-wrap: anywhere;

    max-height: 48px;

    overflow: hidden;
}

.pg-preview-date {

    margin-top: 5px;

    color: rgba(255,255,255,.55);

    font-size: 12px;
}

/* =====================================================
   EMPTY ALBUM
===================================================== */

.pg-empty {

    grid-column: 1 / -1;

    text-align: center;

    border-radius: 28px;

    padding: 48px 20px;

    background: var(--pg-surface);

    box-shadow: var(--pg-shadow);
}

.pg-empty-icon {

    width: 82px;
    height: 82px;

    margin: 0 auto 22px;

    display: flex;

    align-items: center;
    justify-content: center;

    border-radius: 25px;

    color: var(--pg-primary);

    font-size: 32px;

    box-shadow:
        inset 4px 4px 9px #d7e0ed,
        inset -4px -4px 9px #fff;
}

.pg-empty h4 {

    font-size: 18px;
    font-weight: 700;
}

.pg-empty p {

    font-size: 13px;

    color: var(--pg-muted);

    margin-bottom: 0;
}

/* =====================================================
   MOBILE RESPONSIVE
===================================================== */

@media (max-width: 600px) {

    .pg-header {

        padding: 12px 15px;
    }

    .pg-container {

        padding: 18px 13px;
    }

    .pg-album {

        padding: 20px;

        border-radius: 23px;
    }

    .pg-grid {

        grid-template-columns:
            repeat(2, minmax(0, 1fr));

        gap: 12px;
    }

    .pg-card {

        border-radius: 17px;
    }

    .pg-photo-button {

        border-radius: 16px 16px 0 0;
    }

    .pg-gallery-img {

        aspect-ratio: 1 / 1;
    }

    .pg-file-info {

        padding: 10px;
    }

    .pg-file-title {

        font-size: 12px;
    }

    .pg-file-date {

        font-size: 10px;
    }

    .pg-expand-icon {

        width: 30px;
        height: 30px;

        font-size: 12px;

        right: 7px;
        bottom: 7px;
    }

    .pg-video-card {

        grid-column: 1 / -1;
    }

    .pg-player {

        border-radius: 16px 16px 0 0;
    }

    .pg-viewer-nav {

        width: 36px;
        height: 44px;

        border-radius: 13px;

        background: rgba(0,0,0,.25);
    }

    .pg-prev {

        left: 7px;
    }

    .pg-next {

        right: 7px;
    }
}

/* ACCESSIBILITY */

.pg-back:focus-visible,
.pg-photo-button:focus-visible,
.pg-video-btn:focus-visible,
.pg-glass-btn:focus-visible {

    outline: 2px solid #7daaff;

    outline-offset: 3px;
}

@media (prefers-reduced-motion: reduce) {

    #pjmcGalleryPage *,
    .pg-viewer,
    .pg-viewer * {

        animation-duration: .01ms !important;
        transition-duration: .01ms !important;
    }
}

</style>

</head>

<body>

<main id="pjmcGalleryPage">

    <!-- HEADER -->

    <header class="pg-header">

        <div class="pg-header-inner">

            <a
                href="index.php"
                class="pg-back"
                aria-label="Back"
            >

                <i class="fa-solid fa-arrow-left"></i>

            </a>

            <div>

                <h1 class="pg-header-title">
                    Gallery
                </h1>

                <div class="pg-header-subtitle">
                    PJMC
                </div>

            </div>

        </div>

    </header>

    <div class="pg-container">

        <!-- ALBUM DETAILS -->

        <section class="pg-album">

            <h2 class="pg-album-title">

                <?= $galleryEscape($album['title']) ?>

            </h2>

            <?php if (!empty($album['description'])) { ?>

                <p class="pg-album-description">

                    <?= $galleryEscape($album['description']) ?>

                </p>

            <?php } ?>

            <div class="pg-album-stats">

                <div class="pg-stat">

                    <i class="fa-regular fa-image"></i>

                    <?= $photoCount ?>

                    <?= $photoCount === 1 ? 'Photo' : 'Photos' ?>

                </div>

                <div class="pg-stat">

                    <i class="fa-solid fa-video"></i>

                    <?= $videoCount ?>

                    <?= $videoCount === 1 ? 'Video' : 'Videos' ?>

                </div>

            </div>

        </section>

        <!-- GALLERY FILES -->

        <div class="pg-grid">

            <?php if (!empty($galleryFiles)) { ?>

                <?php foreach ($galleryFiles as $file) {

                    $filePath =
                        "../../uploads/gallery/" .
                        $file['file_name'];

                    $title = pathinfo(
                        $file['file_name'],
                        PATHINFO_FILENAME
                    );

                    $uploadedTimestamp = strtotime(
                        $file['uploaded_at'] ?? ''
                    );

                    $uploadedDate = $uploadedTimestamp
                        ? date("d M Y", $uploadedTimestamp)
                        : '';

                    $isPhoto =
                        $file['file_type'] === 'photo';

                ?>

                <article class="pg-card <?= $isPhoto ? '' : 'pg-video-card' ?>">

                    <?php if ($isPhoto) { ?>

                        <!-- PHOTO -->

                        <button
                            type="button"
                            class="pg-photo-button"
                            data-src="<?= $galleryEscape($filePath) ?>"
                            data-title="<?= $galleryEscape($title) ?>"
                            data-date="<?= $galleryEscape($uploadedDate) ?>"
                            aria-label="<?= $galleryEscape('Open photo: ' . $title) ?>"
                        >

                            <img
                                src="<?= $galleryEscape($filePath) ?>"
                                class="pg-gallery-img"
                                alt="<?= $galleryEscape($title) ?>"
                                loading="lazy"
                                decoding="async"
                                draggable="false"
                            >

                            <span class="pg-expand-icon">

                                <i class="fa-solid fa-expand"></i>

                            </span>

                        </button>

                    <?php } else { ?>

                        <!-- CUSTOM VIDEO PLAYER -->

                        <div class="pg-player">

                            <div class="pg-video-stage">

                                <video
                                    class="pg-video"
                                    src="<?= $galleryEscape($filePath) ?>"
                                    preload="none"
                                    playsinline
                                    controls
                                >

                                    Your browser does not support video playback.

                                </video>

                                <button
                                    type="button"
                                    class="pg-center-play"
                                    aria-label="Play video"
                                    hidden
                                >

                                    <i class="fa-solid fa-play"></i>

                                </button>

                            </div>

                            <div class="pg-video-controls" hidden>

                                <input
                                    type="range"
                                    class="pg-seek"
                                    min="0"
                                    max="1000"
                                    value="0"
                                    aria-label="Video progress"
                                >

                                <div class="pg-control-row">

                                    <button
                                        type="button"
                                        class="pg-video-btn pg-play-btn"
                                        aria-label="Play"
                                    >

                                        <i class="fa-solid fa-play"></i>

                                    </button>

                                    <span class="pg-video-time">

                                        0:00 / 0:00

                                    </span>

                                    <button
                                        type="button"
                                        class="pg-video-btn pg-volume-btn"
                                        aria-label="Mute"
                                    >

                                        <i class="fa-solid fa-volume-high"></i>

                                    </button>

                                    <button
                                        type="button"
                                        class="pg-video-btn pg-full-btn"
                                        aria-label="Fullscreen"
                                    >

                                        <i class="fa-solid fa-expand"></i>

                                    </button>

                                </div>

                            </div>

                        </div>

                    <?php } ?>

                    <div class="pg-file-info">

                        <div
                            class="pg-file-title"
                            title="<?= $galleryEscape($title) ?>"
                        >

                            <?= $galleryEscape($title) ?>

                        </div>

                        <?php if ($uploadedDate !== '') { ?>

                            <div class="pg-file-date">

                                <i class="fa-regular fa-calendar"></i>

                                <?= $galleryEscape($uploadedDate) ?>

                            </div>

                        <?php } ?>

                    </div>

                </article>

                <?php } ?>

            <?php } else { ?>

                <div class="pg-empty">

                    <div class="pg-empty-icon">

                        <i class="fa-regular fa-folder-open"></i>

                    </div>

                    <h4>No Files Found</h4>

                    <p>

                        This album has no photos or videos.

                    </p>

                </div>

            <?php } ?>

        </div>

    </div>

</main>

<!-- ==================================================
     PREMIUM PHOTO VIEWER
=================================================== -->

<div
    id="pgViewer"
    class="pg-viewer"
    role="dialog"
    aria-modal="true"
    aria-label="Photo preview"
    hidden
>

    <div class="pg-viewer-header">

        <div
            class="pg-counter"
            id="pgCounter"
            aria-live="polite"
        >

            1 / 1

        </div>

        <button
            type="button"
            class="pg-glass-btn"
            id="pgClose"
            aria-label="Close photo preview"
        >

            <i class="fa-solid fa-xmark"></i>

        </button>

    </div>

    <div class="pg-viewer-content">

        <div
            class="pg-image-stage"
            id="pgStage"
        >

            <img
                id="pgPreview"
                class="pg-preview-image"
                alt="Gallery Preview"
                draggable="false"
            >

        </div>

        <button
            type="button"
            id="pgPrevious"
            class="pg-glass-btn pg-viewer-nav pg-prev"
            aria-label="Previous photo"
        >

            <i class="fa-solid fa-chevron-left"></i>

        </button>

        <button
            type="button"
            id="pgNext"
            class="pg-glass-btn pg-viewer-nav pg-next"
            aria-label="Next photo"
        >

            <i class="fa-solid fa-chevron-right"></i>

        </button>

    </div>

    <div class="pg-viewer-footer">

        <div
            class="pg-preview-title"
            id="pgPreviewTitle"
        ></div>

        <div
            class="pg-preview-date"
            id="pgPreviewDate"
        ></div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>

(function () {

    "use strict";

    /* =================================================
       GALLERY ELEMENTS
    ================================================= */

    const albumId = <?= (int)$album_id ?>;

    const photos = Array.from(
        document.querySelectorAll(".pg-photo-button")
    );

    const players = Array.from(
        document.querySelectorAll(".pg-player")
    );

    const viewer = document.getElementById("pgViewer");
    const stage = document.getElementById("pgStage");
    const image = document.getElementById("pgPreview");

    const counter = document.getElementById("pgCounter");
    const closeBtn = document.getElementById("pgClose");

    const previousBtn =
        document.getElementById("pgPrevious");

    const nextBtn =
        document.getElementById("pgNext");

    const titleEl =
        document.getElementById("pgPreviewTitle");

    const dateEl =
        document.getElementById("pgPreviewDate");

    const galleryPage =
        document.getElementById("pjmcGalleryPage");

    let current = 0;

    let photoOpen = false;

    let fullPlayer = null;

    let historyClosing = false;

    let closeTimer = null;

    let lastFocused = null;

    let scale = 1;
    let offsetX = 0;
    let offsetY = 0;

    let lastTap = null;

    let imageAnimation = null;

    const maxZoom = 5;

    const pointers = new Map();

    let gesture = null;
    let pinch = null;

    const reduceMotion = window.matchMedia(
        "(prefers-reduced-motion: reduce)"
    ).matches;

    /* =================================================
       SCROLL LOCK
    ================================================= */

    function syncScrollLock() {

        document.body.classList.toggle(
            "pg-scroll-lock",
            photoOpen || fullPlayer !== null
        );

        if ("inert" in galleryPage) {

            galleryPage.inert = photoOpen;
        }
    }

    /* =================================================
       BROWSER / WEBVIEW BACK HISTORY
    ================================================= */

    function getGalleryState() {

        const state = history.state;

        if (!state || !state.pjmcGallery) {

            return null;
        }

        const gallery = state.pjmcGallery;

        return gallery.albumId === albumId
            ? gallery
            : null;
    }

    function writeGalleryState(type, index, replace = false) {

        const state = Object.assign(
            {},
            history.state || {},
            {
                pjmcGallery: {
                    albumId: albumId,
                    type: type,
                    index: index
                }
            }
        );

        try {

            if (replace) {

                history.replaceState(
                    state,
                    "",
                    location.href
                );

            } else {

                history.pushState(
                    state,
                    "",
                    location.href
                );
            }

        } catch (error) {

            // Gallery remains usable without history.
        }
    }

    function closeActivePreview() {

        if (!photoOpen && fullPlayer === null) {

            return false;
        }

        if (historyClosing) {

            return true;
        }

        if (getGalleryState()) {

            historyClosing = true;

            history.back();

        } else {

            hidePhoto();
            hideVideoFullscreen();
        }

        return true;
    }

    window.addEventListener("popstate", function () {

        historyClosing = false;

        const state = getGalleryState();

        if (!state) {

            hidePhoto();
            hideVideoFullscreen();

            return;
        }

        if (state.type === "photo" && photos[state.index]) {

            hideVideoFullscreen();

            openPhoto(
                state.index,
                false
            );

        } else if (
            state.type === "video" &&
            players[state.index]
        ) {

            hidePhoto();

            openVideoFullscreen(
                players[state.index],
                false
            );

        } else {

            hidePhoto();
            hideVideoFullscreen();
        }

    });

    /*
       Optional Android WebView integration:

       Returns true when an active gallery preview
       has handled the Back action.
    */

    window.PJMCGalleryHandleBack = function () {

        return closeActivePreview();
    };

    /* =================================================
       PHOTO TRANSFORM
    ================================================= */

    function clamp(value, min, max) {

        return Math.min(
            max,
            Math.max(min, value)
        );
    }

    function clampPosition() {

        if (scale <= 1) {

            scale = 1;

            offsetX = 0;
            offsetY = 0;

            return;
        }

        const maxX = Math.max(
            0,
            (
                image.offsetWidth * scale -
                stage.clientWidth
            ) / 2
        );

        const maxY = Math.max(
            0,
            (
                image.offsetHeight * scale -
                stage.clientHeight
            ) / 2
        );

        offsetX = clamp(offsetX, -maxX, maxX);
        offsetY = clamp(offsetY, -maxY, maxY);
    }

    function applyTransform(animated = false) {

        clampPosition();

        image.style.transition =
            animated && !reduceMotion
                ? "transform .23s cubic-bezier(.2,.75,.3,1)"
                : "none";

        image.style.transform =
            `translate3d(${offsetX}px, ${offsetY}px, 0) scale(${scale})`;

        image.classList.toggle(
            "pg-zoomed",
            scale > 1
        );
    }

    function resetZoom(animated = false) {

        scale = 1;

        offsetX = 0;
        offsetY = 0;

        applyTransform(animated);
    }

    function zoomAt(targetScale, clientX, clientY, animated) {

        const rect = stage.getBoundingClientRect();

        const pointX =
            clientX - rect.left - rect.width / 2;

        const pointY =
            clientY - rect.top - rect.height / 2;

        const newScale = clamp(
            targetScale,
            1,
            maxZoom
        );

        const ratio = newScale / scale;

        offsetX =
            pointX - (pointX - offsetX) * ratio;

        offsetY =
            pointY - (pointY - offsetY) * ratio;

        scale = newScale;

        applyTransform(animated);
    }

    /* =================================================
       PHOTO DISPLAY
    ================================================= */

    function showPhoto(direction = 0) {

        if (!photos.length) {

            return;
        }

        const photo = photos[current];

        if (!photo) {

            return;
        }

        if (imageAnimation) {

            imageAnimation.cancel();

            imageAnimation = null;
        }

        resetZoom();

        pointers.clear();

        gesture = null;
        pinch = null;
        lastTap = null;

        image.src = photo.dataset.src;

        image.alt =
            photo.dataset.title || "Gallery Photo";

        titleEl.textContent =
            photo.dataset.title || "";

        dateEl.textContent =
            photo.dataset.date || "";

        counter.textContent =
            `${current + 1} / ${photos.length}`;

        previousBtn.hidden = photos.length < 2;
        nextBtn.hidden = photos.length < 2;

        if (!reduceMotion && typeof image.animate === "function") {

            imageAnimation = image.animate(
                [
                    {
                        opacity: 0,
                        translate: `${direction * 24}px 0`
                    },
                    {
                        opacity: 1,
                        translate: "0 0"
                    }
                ],
                {
                    duration: 220,
                    easing: "ease-out"
                }
            );
        }
    }

    function openPhoto(index, addHistory = true) {

        if (!photos[index]) {

            return;
        }

        const wasOpen = photoOpen;

        pauseAllVideos();

        if (closeTimer) {

            clearTimeout(closeTimer);

            closeTimer = null;
        }

        if (!wasOpen) {

            lastFocused = document.activeElement;
        }

        current = index;

        photoOpen = true;

        viewer.hidden = false;

        showPhoto();

        syncScrollLock();

        requestAnimationFrame(function () {

            if (photoOpen) {

                viewer.classList.add("pg-visible");

                closeBtn.focus({
                    preventScroll: true
                });
            }

        });

        if (addHistory) {

            writeGalleryState(
                "photo",
                current,
                wasOpen
            );
        }
    }

    function hidePhoto() {

        if (!photoOpen) {

            return;
        }

        photoOpen = false;

        viewer.classList.remove("pg-visible");

        resetZoom();

        pointers.clear();

        gesture = null;
        pinch = null;

        syncScrollLock();

        closeTimer = setTimeout(function () {

            if (!photoOpen) {

                viewer.hidden = true;

                image.removeAttribute("src");
            }

        }, reduceMotion ? 0 : 230);

        if (lastFocused && lastFocused.isConnected) {

            lastFocused.focus({
                preventScroll: true
            });
        }
    }

    function changePhoto(direction) {

        if (photos.length < 2) {

            return;
        }

        current =
            (
                current +
                direction +
                photos.length
            ) % photos.length;

        showPhoto(direction);

        if (getGalleryState()) {

            writeGalleryState(
                "photo",
                current,
                true
            );
        }
    }

    photos.forEach(function (photo, index) {

        photo.addEventListener("click", function () {

            openPhoto(index);
        });
    });

    previousBtn.addEventListener("click", function () {

        changePhoto(-1);
    });

    nextBtn.addEventListener("click", function () {

        changePhoto(1);
    });

    closeBtn.addEventListener("click", closeActivePreview);

    image.addEventListener("load", function () {

        applyTransform();
    });

    image.addEventListener("dragstart", function (event) {

        event.preventDefault();
    });

    /* =================================================
       MULTI-TOUCH PINCH
    ================================================= */

    function getPointerPair() {

        const list = Array.from(
            pointers.values()
        );

        if (list.length < 2) {

            return null;
        }

        const a = list[0];
        const b = list[1];

        return {

            distance: Math.max(
                1,
                Math.hypot(
                    a.x - b.x,
                    a.y - b.y
                )
            ),

            x: (a.x + b.x) / 2,

            y: (a.y + b.y) / 2

        };
    }

    function startPinch() {

        const pair = getPointerPair();

        if (!pair) {

            return;
        }

        const rect =
            stage.getBoundingClientRect();

        pinch = {

            distance: pair.distance,

            scale: scale,

            offsetX: offsetX,
            offsetY: offsetY,

            x: pair.x - rect.left - rect.width / 2,

            y: pair.y - rect.top - rect.height / 2

        };

        if (gesture) {

            gesture.multi = true;
        }
    }

    stage.addEventListener("pointerdown", function (event) {

        if (
            event.pointerType === "mouse" &&
            event.button !== 0
        ) {

            return;
        }

        if (!photoOpen) {

            return;
        }

        pointers.set(
            event.pointerId,
            {
                x: event.clientX,
                y: event.clientY
            }
        );

        try {

            stage.setPointerCapture(
                event.pointerId
            );

        } catch (error) {}

        if (pointers.size === 1) {

            gesture = {

                startX: event.clientX,
                startY: event.clientY,

                lastX: event.clientX,
                lastY: event.clientY,

                time: Date.now(),

                multi: false,

                moved: false,

                targetImage:
                    event.target === image,

                startScale: scale

            };

        } else if (pointers.size === 2) {

            startPinch();
        }

    });

    stage.addEventListener("pointermove", function (event) {

        if (
            !photoOpen ||
            !pointers.has(event.pointerId)
        ) {

            return;
        }

        pointers.set(
            event.pointerId,
            {
                x: event.clientX,
                y: event.clientY
            }
        );

        if (pointers.size >= 2) {

            const pair = getPointerPair();

            if (!pinch) {

                startPinch();
            }

            if (!pair || !pinch) {

                return;
            }

            const rect =
                stage.getBoundingClientRect();

            const newScale = clamp(

                pinch.scale *
                pair.distance /
                pinch.distance,

                1,
                maxZoom
            );

            const ratio =
                newScale / pinch.scale;

            const midX =
                pair.x - rect.left - rect.width / 2;

            const midY =
                pair.y - rect.top - rect.height / 2;

            offsetX =
                midX -
                (pinch.x - pinch.offsetX) * ratio;

            offsetY =
                midY -
                (pinch.y - pinch.offsetY) * ratio;

            scale = newScale;

            applyTransform();

            return;
        }

        if (!gesture) {

            return;
        }

        const dx =
            event.clientX - gesture.lastX;

        const dy =
            event.clientY - gesture.lastY;

        const totalX =
            event.clientX - gesture.startX;

        const totalY =
            event.clientY - gesture.startY;

        if (Math.hypot(totalX, totalY) > 8) {

            gesture.moved = true;
        }

        if (scale > 1) {

            offsetX += dx;

            offsetY += dy;

            applyTransform();
        }

        gesture.lastX = event.clientX;

        gesture.lastY = event.clientY;

    });

    /* =================================================
       SWIPE AND DOUBLE TAP
    ================================================= */

    stage.addEventListener("pointerup", function (event) {

        if (!pointers.has(event.pointerId)) {

            return;
        }

        pointers.delete(
            event.pointerId
        );

        if (pointers.size > 0) {

            pinch = null;

            const remaining =
                Array.from(pointers.values())[0];

            if (gesture) {

                gesture.multi = true;

                gesture.lastX = remaining.x;
                gesture.lastY = remaining.y;
            }

            if (pointers.size >= 2) {

                startPinch();
            }

            return;
        }

        pinch = null;

        const finished = gesture;

        gesture = null;

        if (!finished || finished.multi) {

            return;
        }

        const dx =
            event.clientX - finished.startX;

        const dy =
            event.clientY - finished.startY;

        const distance =
            Math.hypot(dx, dy);

        const duration =
            Date.now() - finished.time;

        /* HORIZONTAL PHOTO SWIPE */

        if (
            finished.startScale === 1 &&
            scale === 1 &&
            Math.abs(dx) > 50 &&
            Math.abs(dx) > Math.abs(dy) * 1.25
        ) {

            changePhoto(
                dx < 0 ? 1 : -1
            );

            return;
        }

        /* TAP / DOUBLE TAP */

        if (
            !finished.moved &&
            distance < 12 &&
            duration < 350
        ) {

            if (!finished.targetImage && scale === 1) {

                closeActivePreview();

                return;
            }

            const now = Date.now();

            if (
                lastTap &&
                now - lastTap.time < 310 &&
                Math.hypot(
                    event.clientX - lastTap.x,
                    event.clientY - lastTap.y
                ) < 35
            ) {

                if (scale > 1) {

                    resetZoom(true);

                } else {

                    zoomAt(
                        2.5,
                        event.clientX,
                        event.clientY,
                        true
                    );
                }

                lastTap = null;

            } else {

                lastTap = {

                    time: now,

                    x: event.clientX,

                    y: event.clientY

                };
            }
        }

    });

    stage.addEventListener("pointercancel", function () {

        pointers.clear();

        pinch = null;
        gesture = null;
        lastTap = null;
    });

    /* DESKTOP MOUSE WHEEL ZOOM */

    stage.addEventListener("wheel", function (event) {

        if (!photoOpen) {

            return;
        }

        event.preventDefault();

        const factor =
            Math.exp(-event.deltaY * .002);

        zoomAt(
            scale * factor,
            event.clientX,
            event.clientY,
            false
        );

    }, {
        passive: false
    });

    window.addEventListener("resize", function () {

        if (photoOpen) {

            applyTransform();
        }
    });

    /* =================================================
       KEYBOARD NAVIGATION
    ================================================= */

    document.addEventListener("keydown", function (event) {

        if (
            event.key === "Escape" &&
            (photoOpen || fullPlayer)
        ) {

            event.preventDefault();

            closeActivePreview();

            return;
        }

        if (!photoOpen) {

            return;
        }

        if (event.key === "ArrowRight") {

            event.preventDefault();

            changePhoto(1);

        } else if (event.key === "ArrowLeft") {

            event.preventDefault();

            changePhoto(-1);

        } else if (event.key === "Tab") {

            const buttons = [
                closeBtn,
                previousBtn,
                nextBtn
            ].filter(button => !button.hidden);

            const position =
                buttons.indexOf(document.activeElement);

            if (
                event.shiftKey &&
                position <= 0
            ) {

                event.preventDefault();

                buttons[buttons.length - 1].focus();

            } else if (
                !event.shiftKey &&
                (
                    position === -1 ||
                    position === buttons.length - 1
                )
            ) {

                event.preventDefault();

                buttons[0].focus();
            }
        }

    });

    /* =================================================
       VIDEO PLAYER
    ================================================= */

    function formatTime(seconds) {

        if (!Number.isFinite(seconds) || seconds < 0) {

            return "0:00";
        }

        const total = Math.floor(seconds);

        const hours = Math.floor(total / 3600);

        const minutes =
            Math.floor((total % 3600) / 60);

        const secs = total % 60;

        const ss =
            String(secs).padStart(2, "0");

        if (hours > 0) {

            return (
                hours +
                ":" +
                String(minutes).padStart(2, "0") +
                ":" +
                ss
            );
        }

        return minutes + ":" + ss;
    }

    function pauseAllVideos(except = null) {

        players.forEach(function (player) {

            const video =
                player.querySelector("video");

            if (
                video &&
                video !== except &&
                !video.paused
            ) {

                video.pause();
            }
        });
    }

    function openVideoFullscreen(player, addHistory = true) {

        if (fullPlayer === player) {

            return;
        }

        if (fullPlayer) {

            hideVideoFullscreen();
        }

        fullPlayer = player;

        player.classList.add("pg-fullscreen");

        const button =
            player.querySelector(".pg-full-btn");

        button.innerHTML =
            '<i class="fa-solid fa-compress"></i>';

        button.setAttribute(
            "aria-label",
            "Exit fullscreen"
        );

        syncScrollLock();

        if (addHistory) {

            writeGalleryState(
                "video",
                players.indexOf(player)
            );
        }
    }

    function hideVideoFullscreen() {

        if (!fullPlayer) {

            return;
        }

        const player = fullPlayer;

        fullPlayer = null;

        player.classList.remove(
            "pg-fullscreen"
        );

        const button =
            player.querySelector(".pg-full-btn");

        button.innerHTML =
            '<i class="fa-solid fa-expand"></i>';

        button.setAttribute(
            "aria-label",
            "Fullscreen"
        );

        syncScrollLock();
    }

    players.forEach(function (player) {

        const video =
            player.querySelector(".pg-video");

        const controls =
            player.querySelector(".pg-video-controls");

        const centerPlay =
            player.querySelector(".pg-center-play");

        const playBtn =
            player.querySelector(".pg-play-btn");

        const volumeBtn =
            player.querySelector(".pg-volume-btn");

        const fullBtn =
            player.querySelector(".pg-full-btn");

        const seek =
            player.querySelector(".pg-seek");

        const time =
            player.querySelector(".pg-video-time");

        let seeking = false;

        function updatePlayState() {

            const playing =
                !video.paused && !video.ended;

            player.classList.toggle(
                "pg-playing",
                playing
            );

            playBtn.innerHTML = playing

                ? '<i class="fa-solid fa-pause"></i>'

                : '<i class="fa-solid fa-play"></i>';

            playBtn.setAttribute(

                "aria-label",

                playing ? "Pause" : "Play"
            );
        }

        function updateTime() {

            time.textContent =

                formatTime(video.currentTime) +

                " / " +

                formatTime(video.duration);

            const available =

                Number.isFinite(video.duration) &&

                video.duration > 0;

            seek.disabled = !available;

            if (available && !seeking) {

                seek.value = Math.round(

                    video.currentTime /

                    video.duration *

                    1000
                );

            } else if (!available) {

                seek.value = 0;
            }
        }

        function updateVolume() {

            const muted =
                video.muted || video.volume === 0;

            volumeBtn.innerHTML = muted

                ? '<i class="fa-solid fa-volume-xmark"></i>'

                : '<i class="fa-solid fa-volume-high"></i>';

            volumeBtn.setAttribute(

                "aria-label",

                muted ? "Unmute" : "Mute"
            );
        }

        function togglePlay() {

            if (video.paused || video.ended) {

                pauseAllVideos(video);

                if (video.ended) {

                    video.currentTime = 0;
                }

                video.play().catch(function () {

                    updatePlayState();
                });

            } else {

                video.pause();
            }
        }

        centerPlay.addEventListener(
            "click",
            togglePlay
        );

        playBtn.addEventListener(
            "click",
            togglePlay
        );

        video.addEventListener(
            "click",
            togglePlay
        );

        video.addEventListener("play", function () {

            pauseAllVideos(video);

            updatePlayState();
        });

        video.addEventListener(
            "pause",
            updatePlayState
        );

        video.addEventListener(
            "ended",
            updatePlayState
        );

        video.addEventListener(
            "timeupdate",
            updateTime
        );

        video.addEventListener(
            "loadedmetadata",
            updateTime
        );

        video.addEventListener(
            "durationchange",
            updateTime
        );

        video.addEventListener(
            "volumechange",
            updateVolume
        );

        video.addEventListener("error", function () {

            updatePlayState();

            time.textContent =
                "Unable to play video";
        });

        seek.addEventListener("pointerdown", function () {

            seeking = true;
        });

        seek.addEventListener("input", function () {

            if (
                Number.isFinite(video.duration) &&
                video.duration > 0
            ) {

                video.currentTime =

                    Number(seek.value) /

                    1000 *

                    video.duration;

                updateTime();
            }
        });

        seek.addEventListener("change", function () {

            seeking = false;

            updateTime();
        });

        seek.addEventListener("pointerup", function () {

            seeking = false;

            updateTime();
        });

        seek.addEventListener("pointercancel", function () {

            seeking = false;

            updateTime();
        });

        volumeBtn.addEventListener("click", function () {

            if (video.volume === 0) {

                video.volume = 1;

                video.muted = false;

            } else {

                video.muted = !video.muted;
            }

            updateVolume();
        });

        fullBtn.addEventListener("click", function () {

            if (fullPlayer === player) {

                closeActivePreview();

            } else {

                openVideoFullscreen(player);
            }
        });

        /*
           Native controls are retained until the
           custom player has been initialized.
        */

        video.controls = false;

        controls.hidden = false;

        centerPlay.hidden = false;

        updatePlayState();

        updateTime();

        updateVolume();

    });

    /* =================================================
       PAUSE VIDEO WHEN APP / TAB IS HIDDEN
    ================================================= */

    document.addEventListener(
        "visibilitychange",
        function () {

            if (document.hidden) {

                pauseAllVideos();
            }
        }
    );

    /* RESTORE PREVIEW AFTER BROWSER FORWARD / RELOAD */

    const initialState = getGalleryState();

    if (initialState) {

        if (
            initialState.type === "photo" &&
            photos[initialState.index]
        ) {

            openPhoto(
                initialState.index,
                false
            );

        } else if (
            initialState.type === "video" &&
            players[initialState.index]
        ) {

            openVideoFullscreen(
                players[initialState.index],
                false
            );
        }
    }

})();

</script>

<!-- COMMON FIXED BOTTOM NAVIGATION -->

<?php

require_once __DIR__ . '/../bottom_nav.php';

?>

</body>
</html>