<?php
/*
=========================================================
PJMC STUDENT PORTAL
PREMIUM STUDENT ART GALLERY

File:
student/website_art.php

Uses the SAME website Student Art data:
website_student_art + students

Only ACTIVE artwork is shown.
No admin functions are changed here.
=========================================================
*/

error_reporting(E_ALL);
ini_set('display_errors', '1');

/* =========================================================
   STUDENT SESSION
========================================================= */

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

/* =========================================================
   LOGIN CHECK
========================================================= */

if (empty($_SESSION['student_id'])) {
    header("Location: login.php");
    exit;
}

require_once("../config.php");

date_default_timezone_set('Asia/Kolkata');

$studentId = (int)$_SESSION['student_id'];

/* =========================================================
   CURRENT STUDENT
========================================================= */

$studentStmt = $conn->prepare("
    SELECT
        id,
        student_name,
        class,
        section,
        photo
    FROM students
    WHERE id = ?
    LIMIT 1
");

$studentStmt->execute([$studentId]);

$currentStudent = $studentStmt->fetch(PDO::FETCH_ASSOC);

if (!$currentStudent) {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit;
}

/* =========================================================
   CURRENT STUDENT PHOTO
========================================================= */

$currentStudentPhoto = "assets/images/default-student.png";

if (!empty($currentStudent['photo'])) {

    $studentPhotoPath =
        "../uploads/students/" .
        basename((string)$currentStudent['photo']);

    if (is_file($studentPhotoPath)) {
        $currentStudentPhoto = $studentPhotoPath;
    }
}

/* =========================================================
   LIVE STUDENT ART
   SAME SOURCE AS WEBSITE HOMEPAGE
========================================================= */

$artworks = [];

try {

    $artStmt = $conn->query(
        "
        SELECT
            a.id,
            a.student_id,
            a.image_name,
            a.title,
            a.about_art,
            a.inspiration,
            a.dream,
            a.student_note,
            a.sort_order,
            a.is_active,
            COALESCE(a.admin_like_adjustment, 0) AS admin_like_adjustment,
            COALESCE(a.admin_reaction_love_adjustment, 0) AS admin_reaction_love_adjustment,
            COALESCE(a.admin_reaction_wow_adjustment, 0) AS admin_reaction_wow_adjustment,
            COALESCE(a.admin_reaction_creative_adjustment, 0) AS admin_reaction_creative_adjustment,
            COALESCE(a.admin_reaction_inspiring_adjustment, 0) AS admin_reaction_inspiring_adjustment,
            COALESCE(a.admin_reaction_clap_adjustment, 0) AS admin_reaction_clap_adjustment,

            (
                SELECT COUNT(*)
                FROM student_art_likes l
                WHERE l.art_id = a.id
            ) AS student_like_count,

            (
                SELECT COUNT(*)
                FROM student_art_likes l
                WHERE l.art_id = a.id
                  AND l.student_id = " . $studentId . "
            ) AS liked_by_me,

            (
                SELECT COUNT(*)
                FROM student_art_reactions r
                WHERE r.art_id = a.id
                  AND r.reaction = 'love'
            ) AS reaction_love,

            (
                SELECT COUNT(*)
                FROM student_art_reactions r
                WHERE r.art_id = a.id
                  AND r.reaction = 'wow'
            ) AS reaction_wow,

            (
                SELECT COUNT(*)
                FROM student_art_reactions r
                WHERE r.art_id = a.id
                  AND r.reaction = 'creative'
            ) AS reaction_creative,

            (
                SELECT COUNT(*)
                FROM student_art_reactions r
                WHERE r.art_id = a.id
                  AND r.reaction = 'inspiring'
            ) AS reaction_inspiring,

            (
                SELECT COUNT(*)
                FROM student_art_reactions r
                WHERE r.art_id = a.id
                  AND r.reaction = 'clap'
            ) AS reaction_clap,

            (
                SELECT reaction
                FROM student_art_reactions r
                WHERE r.art_id = a.id
                  AND r.student_id = " . $studentId . "
                LIMIT 1
            ) AS my_reaction,

            s.student_name,
            s.class,
            s.section,
            s.photo

        FROM website_student_art a

        INNER JOIN students s
            ON s.id = a.student_id

        WHERE a.is_active = 1
          AND (
                a.approval_status = 'approved'
                OR a.approval_status IS NULL
              )

        ORDER BY
            a.sort_order ASC,
            a.id DESC

        LIMIT 100
        "
    );

    $artworks = $artStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    error_log(
        "Student Website Art Gallery Error: " .
        $e->getMessage()
    );

    $artworks = [];
}

/* =========================================================
   PREPARE ARTWORKS FOR JAVASCRIPT
========================================================= */

$galleryItems = [];

foreach ($artworks as $art) {

    $imageName = trim(
        (string)($art['image_name'] ?? '')
    );

    if ($imageName === '') {
        continue;
    }

    $artUrl =
        "../uploads/student-art/" .
        basename($imageName);

    $artStudentPhoto =
        trim((string)($art['photo'] ?? ''));

    if ($artStudentPhoto !== '') {

        $artStudentPhotoUrl =
            "../uploads/students/" .
            basename($artStudentPhoto);

        if (!is_file($artStudentPhotoUrl)) {
            $artStudentPhotoUrl =
                "assets/images/default-student.png";
        }

    } else {

        $artStudentPhotoUrl =
            "assets/images/default-student.png";
    }

    $classValue =
        trim((string)($art['class'] ?? ''));

    $sectionValue =
        trim((string)($art['section'] ?? ''));

    $classText = $classValue;

    if ($sectionValue !== '') {
        $classText .= " • " . $sectionValue;
    }

    $galleryItems[] = [
        'id' => (int)$art['id'],
        'image' => $artUrl,
        'student_photo' => $artStudentPhotoUrl,
        'student_name' => trim((string)($art['student_name'] ?? 'Student')),
        'student_class' => $classText,
        'title' => trim((string)($art['title'] ?? '')),
        'about' => trim((string)($art['about_art'] ?? '')),
        'inspiration' => trim((string)($art['inspiration'] ?? '')),
        'dream' => trim((string)($art['dream'] ?? '')),
        'note' => trim((string)($art['student_note'] ?? '')),
        'like_count' => max(0, (int)($art['student_like_count'] ?? 0) + (int)($art['admin_like_adjustment'] ?? 0)),
        'liked_by_me' => ((int)($art['liked_by_me'] ?? 0) > 0),
        'reaction_counts' => [
            'love' => (int)($art['reaction_love'] ?? 0),
            'wow' => (int)($art['reaction_wow'] ?? 0),
            'creative' => (int)($art['reaction_creative'] ?? 0),
            'inspiring' => (int)($art['reaction_inspiring'] ?? 0),
            'clap' => (int)($art['reaction_clap'] ?? 0)
        ],
        'admin_reaction_adjustments' => [
            'love' => (int)($art['admin_reaction_love_adjustment'] ?? 0),
            'wow' => (int)($art['admin_reaction_wow_adjustment'] ?? 0),
            'creative' => (int)($art['admin_reaction_creative_adjustment'] ?? 0),
            'inspiring' => (int)($art['admin_reaction_inspiring_adjustment'] ?? 0),
            'clap' => (int)($art['admin_reaction_clap_adjustment'] ?? 0)
        ],
        'my_reaction' => trim((string)($art['my_reaction'] ?? ''))
    ];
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

<meta
    name="theme-color"
    content="#08152f"
>

<title>PJMC Student Art Gallery</title>

<link
    rel="preconnect"
    href="https://fonts.googleapis.com"
>

<link
    rel="preconnect"
    href="https://fonts.gstatic.com"
    crossorigin
>

<link
    href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap"
    rel="stylesheet"
>

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>

<style>

:root{
    --navy:#08152f;
    --navy2:#0d234d;
    --blue:#2563eb;
    --sky:#38bdf8;
    --purple:#7c3aed;
    --pink:#ec4899;
    --gold:#f59e0b;
    --green:#22c55e;

    --white:#ffffff;
    --soft:#f5f8ff;
    --text:#10203e;
    --muted:#6b7890;

    --shadow:
        0 24px 70px rgba(8,21,47,.14);

    --radius:26px;
}

*{
    box-sizing:border-box;
}

html{
    scroll-behavior:smooth;
}

body{
    margin:0;
    min-height:100vh;
    font-family:Poppins,Arial,sans-serif;
    color:var(--text);
    background:
        radial-gradient(
            circle at 10% 0%,
            rgba(56,189,248,.16),
            transparent 28%
        ),
        radial-gradient(
            circle at 100% 20%,
            rgba(124,58,237,.12),
            transparent 30%
        ),
        linear-gradient(
            180deg,
            #f7faff 0%,
            #eef4ff 100%
        );
    padding-bottom:30px;
}

body.no-scroll{
    overflow:hidden;
}

/* =========================================================
   TOP HERO
========================================================= */

.hero{
    position:relative;
    overflow:hidden;
    width:min(1180px,calc(100% - 28px));
    margin:14px auto 0;
    padding:25px;
    border-radius:32px;
    background:
        radial-gradient(
            circle at 90% 5%,
            rgba(56,189,248,.22),
            transparent 28%
        ),
        radial-gradient(
            circle at 15% 100%,
            rgba(124,58,237,.18),
            transparent 28%
        ),
        linear-gradient(
            135deg,
            #07132d,
            #10285b 55%,
            #1e3a8a
        );
    color:#fff;
    box-shadow:
        0 28px 70px rgba(8,21,47,.24);
}

.hero::before,
.hero::after{
    content:"";
    position:absolute;
    border-radius:50%;
    pointer-events:none;
}

.hero::before{
    width:230px;
    height:230px;
    right:-90px;
    top:-120px;
    border:1px solid rgba(255,255,255,.13);
    box-shadow:
        0 0 0 18px rgba(255,255,255,.03),
        0 0 0 38px rgba(255,255,255,.025);
}

.hero::after{
    width:170px;
    height:170px;
    left:-90px;
    bottom:-110px;
    background:
        radial-gradient(
            circle,
            rgba(56,189,248,.16),
            transparent 70%
        );
}

.hero-inner{
    position:relative;
    z-index:2;
}

.hero-top{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:15px;
}

.back-btn{
    display:inline-flex;
    align-items:center;
    gap:8px;
    min-height:42px;
    padding:9px 14px;
    border-radius:13px;
    color:#fff;
    text-decoration:none;
    font-size:12px;
    font-weight:800;
    background:rgba(255,255,255,.09);
    border:1px solid rgba(255,255,255,.16);
    transition:.25s ease;
    backdrop-filter:blur(12px);
    -webkit-backdrop-filter:blur(12px);
}

.back-btn:hover{
    color:#fff;
    transform:translateY(-2px);
    background:rgba(255,255,255,.14);
}

.hero-badge{
    display:inline-flex;
    align-items:center;
    gap:8px;
    padding:8px 12px;
    border-radius:999px;
    font-size:10px;
    font-weight:800;
    letter-spacing:.45px;
    color:#fef3c7;
    background:rgba(245,158,11,.14);
    border:1px solid rgba(245,158,11,.25);
    box-shadow:
        0 0 24px rgba(245,158,11,.08);
    animation:badgePulse 2.5s ease-in-out infinite;
}

@keyframes badgePulse{
    0%,100%{
        transform:translateY(0);
    }
    50%{
        transform:translateY(-2px);
    }
}

.hero-content{
    display:grid;
    grid-template-columns:minmax(0,1fr) 180px;
    gap:20px;
    align-items:center;
    margin-top:20px;
}

.hero-title{
    margin:0;
    font-size:clamp(27px,5vw,42px);
    line-height:1.08;
    font-weight:800;
    letter-spacing:-1px;
}

.hero-title span{
    background:
        linear-gradient(
            90deg,
            #fff,
            #bfdbfe,
            #fef3c7
        );
    -webkit-background-clip:text;
    background-clip:text;
    color:transparent;
}

.hero-subtitle{
    margin:10px 0 0;
    max-width:720px;
    font-size:13px;
    line-height:1.75;
    color:#dbeafe;
}

.student-mini{
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    padding:17px;
    border-radius:23px;
    background:rgba(255,255,255,.08);
    border:1px solid rgba(255,255,255,.15);
    box-shadow:
        inset 0 1px 0 rgba(255,255,255,.08),
        0 14px 35px rgba(0,0,0,.10);
    backdrop-filter:blur(14px);
    -webkit-backdrop-filter:blur(14px);
}

.student-mini img{
    width:72px;
    height:72px;
    border-radius:50%;
    object-fit:cover;
    padding:3px;
    background:linear-gradient(135deg,#60a5fa,#c084fc,#f9a8d4);
    box-shadow:
        0 0 0 3px rgba(255,255,255,.10),
        0 12px 28px rgba(0,0,0,.22);
}

.student-mini strong{
    margin-top:9px;
    font-size:13px;
    text-align:center;
    line-height:1.3;
}

.student-mini small{
    margin-top:4px;
    font-size:10px;
    color:#dbeafe;
    text-align:center;
}

/* =========================================================
   STATS
========================================================= */

.stats{
    width:min(1180px,calc(100% - 28px));
    margin:16px auto 0;
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:14px;
}

.stat-card{
    position:relative;
    overflow:hidden;
    padding:18px;
    border-radius:22px;
    background:rgba(255,255,255,.76);
    border:1px solid rgba(255,255,255,.90);
    box-shadow:
        0 16px 36px rgba(37,99,235,.08);
    backdrop-filter:blur(12px);
    -webkit-backdrop-filter:blur(12px);
}

.stat-card::before{
    content:"";
    position:absolute;
    width:80px;
    height:80px;
    right:-25px;
    top:-25px;
    border-radius:50%;
    background:rgba(37,99,235,.06);
}

.stat-icon{
    width:44px;
    height:44px;
    display:grid;
    place-items:center;
    border-radius:14px;
    color:#fff;
    font-size:18px;
    background:
        linear-gradient(135deg,#2563eb,#7c3aed);
    box-shadow:
        0 10px 22px rgba(37,99,235,.22);
}

.stat-card:nth-child(2) .stat-icon{
    background:
        linear-gradient(135deg,#ec4899,#8b5cf6);
}

.stat-card:nth-child(3) .stat-icon{
    background:
        linear-gradient(135deg,#0ea5e9,#06b6d4);
}

.stat-value{
    margin-top:11px;
    font-size:23px;
    font-weight:800;
    line-height:1;
}

.stat-label{
    margin-top:5px;
    font-size:11px;
    color:var(--muted);
    font-weight:600;
}

/* =========================================================
   GALLERY WRAPPER
========================================================= */

.gallery-wrap{
    width:min(1180px,calc(100% - 28px));
    margin:26px auto 0;
}

.gallery-head{
    display:flex;
    align-items:flex-end;
    justify-content:space-between;
    gap:15px;
    margin-bottom:16px;
}

.gallery-kicker{
    display:inline-flex;
    align-items:center;
    gap:7px;
    color:#2563eb;
    font-size:10px;
    font-weight:800;
    letter-spacing:1px;
    text-transform:uppercase;
}

.gallery-kicker i{
    animation:kickerSpin 3s linear infinite;
}

@keyframes kickerSpin{
    to{
        transform:rotate(360deg);
    }
}

.gallery-title{
    margin:5px 0 0;
    font-size:25px;
    line-height:1.15;
    font-weight:800;
}

.gallery-desc{
    margin:6px 0 0;
    font-size:12px;
    color:var(--muted);
    line-height:1.65;
}

.gallery-count{
    flex:none;
    padding:9px 12px;
    border-radius:12px;
    color:#1d4ed8;
    background:#eff6ff;
    font-size:11px;
    font-weight:800;
}

/* =========================================================
   ART GRID
========================================================= */

.art-grid{
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:16px;
}

.art-card{
    position:relative;
    overflow:hidden;
    border-radius:23px;
    background:#fff;
    border:1px solid rgba(15,23,42,.06);
    box-shadow:
        0 16px 45px rgba(15,23,42,.08);
    cursor:pointer;
    transition:
        transform .28s ease,
        box-shadow .28s ease;
}

.art-card:hover{
    transform:translateY(-6px);
    box-shadow:
        0 24px 60px rgba(15,23,42,.14);
}

.art-image-wrap{
    position:relative;
    aspect-ratio:1/1;
    overflow:hidden;
    background:#edf3ff;
}

.art-image-wrap::after{
    content:"";
    position:absolute;
    inset:0;
    background:
        linear-gradient(
            180deg,
            rgba(2,6,23,.02),
            rgba(2,6,23,.25)
        );
    pointer-events:none;
}

.art-image{
    width:100%;
    height:100%;
    object-fit:cover;
    display:block;
    transition:
        transform .5s ease,
        filter .35s ease;
}

.art-card:hover .art-image{
    transform:scale(1.045);
}

.art-badge{
    position:absolute;
    left:11px;
    top:11px;
    z-index:3;
    display:inline-flex;
    align-items:center;
    gap:6px;
    padding:7px 9px;
    border-radius:999px;
    color:#fff;
    background:rgba(8,21,47,.68);
    border:1px solid rgba(255,255,255,.17);
    backdrop-filter:blur(10px);
    -webkit-backdrop-filter:blur(10px);
    font-size:9px;
    font-weight:800;
}

.art-view{
    position:absolute;
    right:11px;
    top:11px;
    z-index:3;
    width:38px;
    height:38px;
    display:grid;
    place-items:center;
    border-radius:50%;
    color:#fff;
    background:rgba(8,21,47,.62);
    border:1px solid rgba(255,255,255,.18);
    backdrop-filter:blur(10px);
    -webkit-backdrop-filter:blur(10px);
    box-shadow:0 8px 20px rgba(0,0,0,.15);
}

.art-info{
    padding:15px;
}

.art-title{
    margin:0;
    font-size:15px;
    line-height:1.35;
    font-weight:800;
    color:var(--text);
}

.art-student{
    display:flex;
    align-items:center;
    gap:9px;
    margin-top:11px;
}

.art-student img{
    width:36px;
    height:36px;
    flex:none;
    border-radius:50%;
    object-fit:cover;
    border:2px solid #fff;
    box-shadow:
        0 5px 14px rgba(15,23,42,.10);
}

.art-student-text{
    min-width:0;
}

.art-student-text strong{
    display:block;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
    font-size:11px;
    font-weight:800;
}

.art-student-text small{
    display:block;
    margin-top:2px;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
    font-size:9px;
    color:var(--muted);
}

.art-open-line{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    margin-top:13px;
    padding-top:11px;
    border-top:1px solid #eef2f7;
    color:#2563eb;
    font-size:9px;
    font-weight:800;
}

/* =========================================================
   EMPTY STATE
========================================================= */

.empty-state{
    padding:55px 20px;
    text-align:center;
    border-radius:26px;
    background:rgba(255,255,255,.82);
    border:1px dashed #cdd8e8;
    box-shadow:0 14px 35px rgba(15,23,42,.05);
}

.empty-icon{
    width:76px;
    height:76px;
    margin:0 auto 15px;
    display:grid;
    place-items:center;
    border-radius:50%;
    color:#2563eb;
    background:#eff6ff;
    font-size:30px;
}

.empty-state h3{
    margin:0;
    font-size:19px;
    font-weight:800;
}

.empty-state p{
    max-width:470px;
    margin:7px auto 0;
    color:var(--muted);
    font-size:12px;
    line-height:1.6;
}

/* =========================================================
   PREMIUM ART VIEWER
========================================================= */

.art-modal{
    position:fixed;
    inset:0;
    z-index:100000;
    display:none;
    padding:14px;
    background:
        radial-gradient(
            circle at 20% 0%,
            rgba(56,189,248,.08),
            transparent 30%
        ),
        radial-gradient(
            circle at 100% 100%,
            rgba(124,58,237,.10),
            transparent 30%
        ),
        rgba(2,6,23,.90);
    backdrop-filter:blur(14px);
    -webkit-backdrop-filter:blur(14px);
    opacity:0;
    transition:opacity .25s ease;
}

.art-modal.show{
    display:flex;
    opacity:1;
    align-items:center;
    justify-content:center;
}

.art-dialog{
    position:relative;
    width:min(1080px,100%);
    max-height:calc(100vh - 28px);
    overflow:hidden;
    border-radius:30px;
    background:
        linear-gradient(
            145deg,
            rgba(255,255,255,.98),
            rgba(239,246,255,.98)
        );
    box-shadow:
        0 40px 120px rgba(0,0,0,.42);
    transform:translateY(18px) scale(.95);
    transition:transform .32s cubic-bezier(.2,.8,.2,1);
}

.art-modal.show .art-dialog{
    transform:translateY(0) scale(1);
}

.modal-close{
    position:absolute;
    z-index:20;
    top:13px;
    right:13px;
    width:42px;
    height:42px;
    border:1px solid rgba(255,255,255,.48);
    border-radius:50%;
    color:#fff;
    background:rgba(8,21,47,.56);
    backdrop-filter:blur(10px);
    -webkit-backdrop-filter:blur(10px);
    cursor:pointer;
    display:grid;
    place-items:center;
    font-size:17px;
    box-shadow:0 8px 22px rgba(0,0,0,.15);
}

.modal-close:active{
    transform:scale(.92);
}

.modal-layout{
    display:grid;
    grid-template-columns:minmax(0,1.05fr) minmax(320px,.95fr);
    min-height:590px;
    max-height:calc(100vh - 28px);
}

/* LEFT */

.viewer-side{
    position:relative;
    display:flex;
    align-items:center;
    justify-content:center;
    padding:44px 60px;
    overflow:hidden;
    background:
        radial-gradient(
            circle at 50% 40%,
            rgba(96,165,250,.14),
            transparent 42%
        ),
        linear-gradient(
            145deg,
            #07132d,
            #0d234d
        );
}

.viewer-side::before{
    content:"";
    position:absolute;
    width:370px;
    height:370px;
    border-radius:50%;
    background:
        conic-gradient(
            from 0deg,
            rgba(56,189,248,.20),
            rgba(124,58,237,.22),
            rgba(236,72,153,.16),
            rgba(245,158,11,.14),
            rgba(56,189,248,.20)
        );
    filter:blur(12px);
    animation:artAura 8s linear infinite;
}

@keyframes artAura{
    to{
        transform:rotate(360deg);
    }
}

.viewer-inner{
    position:relative;
    z-index:2;
    width:100%;
    max-width:510px;
}

.viewer-image-shell{
    position:relative;
    width:100%;
    height:480px;
    display:flex;
    align-items:center;
    justify-content:center;
    padding:14px;
    border-radius:26px;
    background:
        linear-gradient(
            135deg,
            rgba(255,255,255,.09),
            rgba(255,255,255,.025)
        );
    border:1px solid rgba(255,255,255,.12);
    box-shadow:
        inset 0 1px 0 rgba(255,255,255,.08),
        0 24px 60px rgba(0,0,0,.26);
}

.viewer-image{
    max-width:100%;
    max-height:100%;
    width:auto;
    height:auto;
    object-fit:contain;
    border-radius:18px;
    display:block;
    box-shadow:
        0 22px 55px rgba(0,0,0,.30);
    user-select:none;
    -webkit-user-drag:none;
    cursor:zoom-in;
}

.viewer-hint{
    position:absolute;
    left:50%;
    bottom:22px;
    transform:translateX(-50%);
    display:inline-flex;
    align-items:center;
    gap:7px;
    padding:8px 11px;
    border-radius:999px;
    color:#fff;
    background:rgba(8,21,47,.64);
    border:1px solid rgba(255,255,255,.14);
    backdrop-filter:blur(10px);
    -webkit-backdrop-filter:blur(10px);
    font-size:9px;
    font-weight:700;
    white-space:nowrap;
}

.nav-btn{
    position:absolute;
    z-index:5;
    top:50%;
    transform:translateY(-50%);
    width:48px;
    height:48px;
    display:grid;
    place-items:center;
    border:1px solid rgba(255,255,255,.16);
    border-radius:50%;
    color:#fff;
    background:rgba(255,255,255,.10);
    backdrop-filter:blur(12px);
    -webkit-backdrop-filter:blur(12px);
    cursor:pointer;
    box-shadow:0 12px 25px rgba(0,0,0,.18);
    transition:.2s ease;
}

.nav-btn:hover{
    background:rgba(255,255,255,.16);
    transform:translateY(-50%) scale(1.04);
}

.nav-btn:active{
    transform:translateY(-50%) scale(.94);
}

.nav-prev{
    left:12px;
}

.nav-next{
    right:12px;
}

.viewer-counter{
    position:absolute;
    top:14px;
    left:50%;
    transform:translateX(-50%);
    z-index:5;
    padding:8px 11px;
    border-radius:999px;
    color:#fff;
    background:rgba(8,21,47,.55);
    border:1px solid rgba(255,255,255,.13);
    backdrop-filter:blur(9px);
    -webkit-backdrop-filter:blur(9px);
    font-size:10px;
    font-weight:800;
}

/* RIGHT */

.info-side{
    display:flex;
    flex-direction:column;
    overflow:auto;
    background:#f8fbff;
}

.info-head{
    padding:26px 25px 18px;
    border-bottom:1px solid #e7eef8;
}

.info-badge{
    display:inline-flex;
    align-items:center;
    gap:7px;
    padding:7px 10px;
    border-radius:999px;
    color:#1d4ed8;
    background:#eff6ff;
    font-size:9px;
    font-weight:800;
    letter-spacing:.5px;
}

.info-head h2{
    margin:11px 0 5px;
    font-size:25px;
    line-height:1.18;
    font-weight:800;
}

.info-head p{
    margin:0;
    color:#748197;
    font-size:11px;
    line-height:1.6;
}

.author-box{
    display:flex;
    align-items:center;
    gap:11px;
    margin:17px 25px 0;
    padding:12px;
    border-radius:17px;
    background:#fff;
    border:1px solid #e7edf6;
    box-shadow:0 10px 24px rgba(15,23,42,.05);
}

.author-box img{
    width:48px;
    height:48px;
    border-radius:50%;
    object-fit:cover;
    border:2px solid #fff;
    box-shadow:0 7px 18px rgba(15,23,42,.10);
}

.author-box strong{
    display:block;
    font-size:12px;
    font-weight:800;
}

.author-box small{
    display:block;
    margin-top:3px;
    font-size:9px;
    color:#738095;
}

.info-content{
    padding:18px 25px 25px;
}

.info-grid{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:11px;
}

.info-card{
    padding:14px;
    border-radius:17px;
    background:#fff;
    border:1px solid #e7edf6;
    box-shadow:0 10px 24px rgba(15,23,42,.04);
}

.info-card.full{
    grid-column:1 / -1;
}

.info-card span{
    display:block;
    margin-bottom:5px;
    font-size:9px;
    color:#7a879b;
    font-weight:800;
    text-transform:uppercase;
    letter-spacing:.4px;
}

.info-card h3{
    margin:0;
    font-size:14px;
    line-height:1.45;
    font-weight:800;
}

.info-card p{
    margin:0;
    color:#56647a;
    font-size:11px;
    line-height:1.65;
    white-space:pre-line;
}

.info-note{
    background:
        linear-gradient(
            135deg,
            #eff6ff,
            #f5f3ff
        );
}

.info-note p{
    color:#475569;
}

/* =========================================================
   DOTS
========================================================= */

.dots{
    display:flex;
    align-items:center;
    justify-content:center;
    flex-wrap:wrap;
    gap:6px;
    padding:14px 18px 0;
}

.dot{
    width:7px;
    height:7px;
    padding:0;
    border:0;
    border-radius:50%;
    background:#cbd5e1;
    cursor:pointer;
    transition:.2s ease;
}

.dot.active{
    width:22px;
    border-radius:999px;
    background:#2563eb;
}

/* =========================================================
   FULLSCREEN IMAGE
========================================================= */

.fullscreen{
    position:fixed;
    inset:0;
    z-index:100001;
    display:none;
    align-items:center;
    justify-content:center;
    padding:18px;
    background:rgba(0,0,0,.95);
    backdrop-filter:blur(8px);
    -webkit-backdrop-filter:blur(8px);
}

.fullscreen.show{
    display:flex;
}

.fullscreen img{
    max-width:96vw;
    max-height:94vh;
    object-fit:contain;
    border-radius:14px;
    box-shadow:
        0 30px 100px rgba(0,0,0,.50);
    user-select:none;
    -webkit-user-drag:none;
}

.fullscreen-close{
    position:absolute;
    right:14px;
    top:14px;
    width:44px;
    height:44px;
    border:1px solid rgba(255,255,255,.16);
    border-radius:50%;
    color:#fff;
    background:rgba(255,255,255,.10);
    display:grid;
    place-items:center;
    cursor:pointer;
    font-size:17px;
}

/* =========================================================
   MOBILE
========================================================= */

@media(max-width:950px){

    .art-grid{
        grid-template-columns:repeat(2,minmax(0,1fr));
    }

    .modal-layout{
        grid-template-columns:1fr;
        min-height:0;
        max-height:calc(100vh - 28px);
    }

    .viewer-side{
        padding:48px 48px 24px;
    }

    .viewer-image-shell{
        height:min(52vh,430px);
    }

    .info-side{
        max-height:44vh;
    }

}

@media(max-width:700px){

    body{
        padding-bottom:18px;
    }

    .hero,
    .stats,
    .gallery-wrap{
        width:min(100%,calc(100% - 18px));
    }

    .hero{
        padding:19px;
        border-radius:25px;
        margin-top:9px;
    }

    .hero-content{
        grid-template-columns:1fr;
    }

    .student-mini{
        flex-direction:row;
        justify-content:flex-start;
        gap:11px;
        padding:12px;
    }

    .student-mini img{
        width:58px;
        height:58px;
    }

    .student-mini strong{
        margin-top:0;
        text-align:left;
    }

    .student-mini small{
        text-align:left;
    }

    .stats{
        grid-template-columns:1fr 1fr 1fr;
        gap:9px;
    }

    .stat-card{
        padding:13px 10px;
        border-radius:18px;
    }

    .stat-icon{
        width:37px;
        height:37px;
        border-radius:11px;
        font-size:15px;
    }

    .stat-value{
        margin-top:8px;
        font-size:18px;
    }

    .stat-label{
        font-size:8px;
    }

    .gallery-head{
        align-items:flex-start;
    }

    .gallery-title{
        font-size:21px;
    }

    .gallery-desc{
        font-size:10px;
    }

    .art-grid{
        grid-template-columns:repeat(2,minmax(0,1fr));
        gap:11px;
    }

    .art-card{
        border-radius:18px;
    }

    .art-info{
        padding:11px;
    }

    .art-title{
        font-size:11px;
    }

    .art-student{
        margin-top:8px;
        gap:7px;
    }

    .art-student img{
        width:30px;
        height:30px;
    }

    .art-student-text strong{
        font-size:9px;
    }

    .art-student-text small{
        font-size:7px;
    }

    .art-open-line{
        margin-top:9px;
        padding-top:9px;
        font-size:7px;
    }

    .art-badge{
        left:7px;
        top:7px;
        padding:5px 7px;
        font-size:7px;
    }

    .art-view{
        right:7px;
        top:7px;
        width:31px;
        height:31px;
        font-size:11px;
    }

    .art-modal{
        padding:7px;
    }

    .art-dialog{
        border-radius:22px;
        max-height:calc(100vh - 14px);
    }

    .modal-layout{
        max-height:calc(100vh - 14px);
    }

    .viewer-side{
        padding:52px 34px 20px;
    }

    .viewer-image-shell{
        height:39vh;
        min-height:230px;
        padding:9px;
        border-radius:19px;
    }

    .viewer-image{
        border-radius:13px;
    }

    .nav-btn{
        width:40px;
        height:40px;
        font-size:14px;
    }

    .nav-prev{
        left:6px;
    }

    .nav-next{
        right:6px;
    }

    .info-head{
        padding:19px 17px 13px;
    }

    .info-head h2{
        font-size:20px;
    }

    .author-box{
        margin:13px 17px 0;
    }

    .info-content{
        padding:13px 17px 19px;
    }

    .info-grid{
        grid-template-columns:1fr;
    }

    .info-card.full{
        grid-column:auto;
    }

    .info-card{
        padding:12px;
    }

    .gallery-count{
        padding:7px 9px;
        font-size:9px;
    }

}

/* =========================================================
   VERY SMALL
========================================================= */

@media(max-width:400px){

    .art-grid{
        gap:9px;
    }

    .art-info{
        padding:9px;
    }

    .art-title{
        font-size:10px;
    }

    .gallery-title{
        font-size:19px;
    }

}

/* =========================================================
   REDUCED MOTION
========================================================= */

@media(prefers-reduced-motion:reduce){

    *,
    *::before,
    *::after{
        animation-duration:.01ms !important;
        animation-iteration-count:1 !important;
        transition-duration:.01ms !important;
        scroll-behavior:auto !important;
    }

}



/* =========================================================
   ART SOCIAL ACTIONS
========================================================= */
.art-social{
    padding:15px 25px 18px;
    border-bottom:1px solid #e7eef8;
    background:#ffffff;
}

.art-social-top{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    margin-bottom:12px;
}

.like-btn{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:8px;
    min-width:120px;
    min-height:42px;
    padding:9px 15px;
    border:1px solid #dbe5f1;
    border-radius:13px;
    background:#f8fbff;
    color:#334155;
    font-size:12px;
    font-weight:800;
    cursor:pointer;
    transition:.18s ease;
}

.like-btn:hover{
    transform:translateY(-1px);
    border-color:#c7d5e6;
}

.like-btn.liked{
    color:#e11d48;
    border-color:#fecdd3;
    background:#fff1f2;
}

.like-btn:disabled,
.reaction-btn:disabled{
    opacity:.6;
    cursor:wait;
    transform:none;
}

.like-count{
    display:none !important;
}

.engagement-total{
    margin-left:auto;
    min-width:48px;
    text-align:right;
    font-size:24px;
    line-height:1;
    font-weight:900;
    color:#10203e;
}

.reaction-title{
    margin:0 0 8px;
    font-size:10px;
    font-weight:900;
    letter-spacing:.04em;
    text-transform:uppercase;
    color:#64748b;
}

.reaction-list{
    display:flex;
    flex-wrap:wrap;
    gap:7px;
}

.reaction-btn{
    display:inline-flex;
    align-items:center;
    gap:6px;
    min-height:34px;
    padding:7px 10px;
    border:1px solid #e2e8f0;
    border-radius:999px;
    background:#f8fafc;
    color:#475569;
    cursor:pointer;
    font-size:11px;
    font-weight:800;
    transition:.18s ease;
}

.reaction-btn:hover{
    transform:translateY(-1px);
    background:#fff;
}

.reaction-btn.active{
    border-color:#c4b5fd;
    background:#f5f3ff;
    color:#6d28d9;
}

.reaction-btn .reaction-count{
    min-width:14px;
    text-align:center;
    color:#64748b;
}

@media(max-width:720px){
    .art-social{
        padding:13px 16px 16px;
    }
    .art-social-top{
        align-items:stretch;
        flex-direction:column;
    }
    .like-btn{
        width:100%;
    }
}

</style>

</head>

<body>

<!-- =========================================================
     HERO
========================================================= -->

<section class="hero">

    <div class="hero-inner">

        <div class="hero-top">

            <div class="hero-badge">

                <i class="fa-solid fa-palette"></i>

                PJMC CREATIVE CORNER

            </div>

            <a
                href="dashboard.php"
                class="back-btn"
            >

                <i class="fa-solid fa-arrow-left"></i>

                Dashboard

            </a>

        </div>

        <div class="hero-content">

            <div>

                <h1 class="hero-title">

                    <span>Our Students' Art</span>

                </h1>

                <p class="hero-subtitle">

                    Drawings, paintings, ideas, dreams and creativity
                    created by the students of Pawan Jha Mathematics Classes.

                </p>

            </div>

            <div class="student-mini">

                <img
                    src="<?php echo htmlspecialchars($currentStudentPhoto, ENT_QUOTES, 'UTF-8'); ?>"
                    alt="Student"
                >

                <div>

                    <strong>

                        <?php
                        echo htmlspecialchars(
                            (string)($currentStudent['student_name'] ?? 'Student'),
                            ENT_QUOTES,
                            'UTF-8'
                        );
                        ?>

                    </strong>

                    <small>

                        <?php

                        $miniClass =
                            trim((string)($currentStudent['class'] ?? ''));

                        if (!empty($currentStudent['section'])) {
                            $miniClass .=
                                " • " .
                                trim((string)$currentStudent['section']);
                        }

                        echo htmlspecialchars(
                            $miniClass,
                            ENT_QUOTES,
                            'UTF-8'
                        );

                        ?>

                    </small>

                </div>

            </div>

        </div>

    </div>

</section>


<!-- =========================================================
     STATS
========================================================= -->

<section class="stats">

    <div class="stat-card">

        <div class="stat-icon">

            <i class="fa-solid fa-palette"></i>

        </div>

        <div
            class="stat-value"
            id="artCount"
        >
            <?php echo count($galleryItems); ?>
        </div>

        <div class="stat-label">

            Artworks

        </div>

    </div>

    <div class="stat-card">

        <div class="stat-icon">

            <i class="fa-solid fa-wand-magic-sparkles"></i>

        </div>

        <div class="stat-value">

            Creative

        </div>

        <div class="stat-label">

            Ideas & Dreams

        </div>

    </div>

    <div class="stat-card">

        <div class="stat-icon">

            <i class="fa-solid fa-heart"></i>

        </div>

        <div class="stat-value">

            PJMC

        </div>

        <div class="stat-label">

            Student Creativity

        </div>

    </div>

</section>



<!-- ADD MY ART -->
<div style="width:min(1180px,calc(100% - 28px));margin:16px auto 0;display:flex;justify-content:flex-end;">
    <a
        href="add_my_art.php"
        style="display:inline-flex;align-items:center;gap:8px;padding:10px 15px;border-radius:12px;background:linear-gradient(135deg,#2563eb,#7c3aed);color:#fff;text-decoration:none;font-size:11px;font-weight:800;box-shadow:0 10px 25px rgba(37,99,235,.18);"
    >
        <i class="fa-solid fa-plus"></i> Add My Art
    </a>
</div>

<!-- =========================================================
     GALLERY
========================================================= -->

<main class="gallery-wrap">

    <div class="gallery-head">

        <div>

            <div class="gallery-kicker">

                <i class="fa-solid fa-sparkles"></i>

                Student Creativity

            </div>

            <h2 class="gallery-title">

                Creative Wall

            </h2>

            <p class="gallery-desc">

                किसी भी artwork पर tap करके
                पूरा artwork और student की details देखें।

            </p>

        </div>

        <div class="gallery-count">

            <?php echo count($galleryItems); ?> Artworks

        </div>

    </div>


    <?php if (!empty($galleryItems)): ?>

        <div
            class="art-grid"
            id="artGrid"
        >

            <?php foreach ($galleryItems as $index => $item): ?>

                <article
                    class="art-card"
                    data-index="<?php echo $index; ?>"
                    tabindex="0"
                    role="button"
                    aria-label="Open artwork"
                >

                    <div class="art-image-wrap">

                        <span class="art-badge">

                            <i class="fa-solid fa-star"></i>

                            PJMC ART

                        </span>

                        <span class="art-view">

                            <i class="fa-solid fa-expand"></i>

                        </span>

                        <img
                            class="art-image"
                            src="<?php
                            echo htmlspecialchars(
                                $item['image'],
                                ENT_QUOTES,
                                'UTF-8'
                            );
                            ?>"
                            alt="<?php
                            echo htmlspecialchars(
                                $item['title'] !== ''
                                    ? $item['title']
                                    : 'Student Artwork',
                                ENT_QUOTES,
                                'UTF-8'
                            );
                            ?>"
                            loading="lazy"
                            draggable="false"
                        >

                    </div>


                    <div class="art-info">

                        <h3 class="art-title">

                            <?php

                            echo htmlspecialchars(
                                $item['title'] !== ''
                                    ? $item['title']
                                    : 'Untitled Artwork',
                                ENT_QUOTES,
                                'UTF-8'
                            );

                            ?>

                        </h3>


                        <div class="art-student">

                            <img
                                src="<?php
                                echo htmlspecialchars(
                                    $item['student_photo'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                );
                                ?>"
                                alt="Student"
                                loading="lazy"
                            >

                            <div class="art-student-text">

                                <strong>

                                    <?php

                                    echo htmlspecialchars(
                                        $item['student_name'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    );

                                    ?>

                                </strong>

                                <small>

                                    <?php

                                    echo htmlspecialchars(
                                        $item['student_class'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    );

                                    ?>

                                </small>

                            </div>

                        </div>


                        <div class="art-open-line">

                            <span>

                                <i class="fa-solid fa-hand-pointer"></i>

                                Tap to explore

                            </span>

                            <span>

                                <i class="fa-solid fa-arrow-right"></i>

                            </span>

                        </div>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="empty-state">

            <div class="empty-icon">

                <i class="fa-solid fa-palette"></i>

            </div>

            <h3>

                Art Gallery Coming Soon

            </h3>

            <p>

                अभी कोई active student artwork उपलब्ध नहीं है।
                Admin द्वारा artwork publish होते ही यहाँ दिखाई देगा।

            </p>

        </div>

    <?php endif; ?>

</main>


<!-- =========================================================
     ART MODAL
========================================================= -->

<div
    class="art-modal"
    id="artModal"
    aria-hidden="true"
>

    <div
        class="art-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalArtTitle"
    >

        <button
            type="button"
            class="modal-close"
            id="modalClose"
            aria-label="Close artwork"
        >

            <i class="fa-solid fa-xmark"></i>

        </button>


        <div class="modal-layout">

            <!-- =================================================
                 VIEWER
            ================================================== -->

            <section class="viewer-side">

                <div class="viewer-inner">

                    <div class="viewer-image-shell">

                        <div
                            class="viewer-counter"
                            id="viewerCounter"
                        >
                            1 / 1
                        </div>

                        <button
                            type="button"
                            class="nav-btn nav-prev"
                            id="prevBtn"
                            aria-label="Previous artwork"
                        >

                            <i class="fa-solid fa-chevron-left"></i>

                        </button>

                        <img
                            src=""
                            id="viewerImage"
                            class="viewer-image"
                            alt="Student Artwork"
                            draggable="false"
                        >

                        <button
                            type="button"
                            class="nav-btn nav-next"
                            id="nextBtn"
                            aria-label="Next artwork"
                        >

                            <i class="fa-solid fa-chevron-right"></i>

                        </button>

                        <div class="viewer-hint">

                            <i class="fa-solid fa-expand"></i>

                            Tap image for full view

                        </div>

                    </div>

                    <div
                        class="dots"
                        id="dots"
                    ></div>

                </div>

            </section>


            <!-- =================================================
                 INFO
            ================================================== -->

            <section class="info-side">

                <div class="info-head">

                    <div class="info-badge">

                        <i class="fa-solid fa-star"></i>

                        PJMC CREATIVE CORNER

                    </div>

                    <h2 id="modalArtTitle">

                        Artwork

                    </h2>

                    <p>

                        Student creativity • Ideas • Dreams • Inspiration

                    </p>

                </div>


                <div class="author-box">

                    <img
                        src=""
                        id="authorPhoto"
                        alt="Student"
                    >

                    <div>

                        <strong id="authorName">

                            Student

                        </strong>

                        <small id="authorClass">

                            Class

                        </small>

                    </div>

                </div>




                <div class="art-social" id="artSocial">
                    <div class="art-social-top">
                        <button
                            type="button"
                            class="like-btn"
                            id="artLikeBtn"
                        >
                            <i class="fa-solid fa-heart"></i>
                            <span id="artLikeLabel">Like</span>
                        </button>

                        <strong class="engagement-total" id="artReactionTotal">0</strong>
                    </div>

                    <div class="reaction-title">React to this artwork</div>

                    <div class="reaction-list" id="reactionList">
                        <button type="button" class="reaction-btn" data-reaction="love">❤️ <span>Love</span> <span class="reaction-count" data-count="love">0</span></button>
                        <button type="button" class="reaction-btn" data-reaction="wow">😮 <span>Wow</span> <span class="reaction-count" data-count="wow">0</span></button>
                        <button type="button" class="reaction-btn" data-reaction="creative">🎨 <span>Creative</span> <span class="reaction-count" data-count="creative">0</span></button>
                        <button type="button" class="reaction-btn" data-reaction="inspiring">✨ <span>Inspiring</span> <span class="reaction-count" data-count="inspiring">0</span></button>
                        <button type="button" class="reaction-btn" data-reaction="clap">👏 <span>Clap</span> <span class="reaction-count" data-count="clap">0</span></button>
                    </div>
                </div>

                <div class="info-content">

                    <div class="info-grid">

                        <div class="info-card">

                            <span>

                                Artwork

                            </span>

                            <h3 id="artTitleValue">

                                —

                            </h3>

                        </div>


                        <div class="info-card">

                            <span>

                                About My Art

                            </span>

                            <p id="aboutValue">

                                —

                            </p>

                        </div>


                        <div class="info-card">

                            <span>

                                My Inspiration

                            </span>

                            <p id="inspirationValue">

                                —

                            </p>

                        </div>


                        <div class="info-card">

                            <span>

                                My Dream

                            </span>

                            <p id="dreamValue">

                                —

                            </p>

                        </div>


                        <div class="info-card full info-note">

                            <span>

                                A Little Note

                            </span>

                            <p id="noteValue">

                                —

                            </p>

                        </div>

                    </div>

                </div>

            </section>

        </div>

    </div>

</div>


<!-- =========================================================
     FULL IMAGE
========================================================= -->

<div
    class="fullscreen"
    id="fullscreen"
    aria-hidden="true"
>

    <button
        type="button"
        class="fullscreen-close"
        id="fullscreenClose"
        aria-label="Close full image"
    >

        <i class="fa-solid fa-xmark"></i>

    </button>

    <img
        src=""
        id="fullscreenImage"
        alt="Full Artwork"
        draggable="false"
    >

</div>


<script>

/* =========================================================
   PHP DATA
========================================================= */

const ARTWORKS =
    <?php
    echo json_encode(
        $galleryItems,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT
    );
    ?>;


/* =========================================================
   ELEMENTS
========================================================= */

const artModal =
    document.getElementById("artModal");

const viewerImage =
    document.getElementById("viewerImage");

const fullscreen =
    document.getElementById("fullscreen");

const fullscreenImage =
    document.getElementById("fullscreenImage");

const modalClose =
    document.getElementById("modalClose");

const fullscreenClose =
    document.getElementById("fullscreenClose");

const prevBtn =
    document.getElementById("prevBtn");

const nextBtn =
    document.getElementById("nextBtn");

const viewerCounter =
    document.getElementById("viewerCounter");

const dots =
    document.getElementById("dots");

const modalArtTitle =
    document.getElementById("modalArtTitle");

const artTitleValue =
    document.getElementById("artTitleValue");

const authorPhoto =
    document.getElementById("authorPhoto");

const authorName =
    document.getElementById("authorName");

const authorClass =
    document.getElementById("authorClass");

const aboutValue =
    document.getElementById("aboutValue");

const inspirationValue =
    document.getElementById("inspirationValue");

const dreamValue =
    document.getElementById("dreamValue");

const noteValue =
    document.getElementById("noteValue");

const artLikeBtn =
    document.getElementById("artLikeBtn");

const artLikeLabel =
    document.getElementById("artLikeLabel");

const artReactionTotal =
    document.getElementById("artReactionTotal");

const reactionButtons =
    document.querySelectorAll(".reaction-btn");


/* =========================================================
   STATE
========================================================= */

let currentIndex = 0;

/* =========================================================
   BROWSER HISTORY FOR ART VIEW / FULLSCREEN
   Back button flow:
   Dashboard -> Art Gallery -> Art View -> Fullscreen
   Back = Art View -> Back = Art Gallery -> Back = Dashboard
========================================================= */

let handlingPopState = false;

if(!window.history.state || window.history.state.pjmcArtGallery !== true){
    window.history.replaceState(
        { pjmcArtGallery: true, view: "gallery" },
        "",
        window.location.pathname + window.location.search
    );
}

function getArtHistoryState(){
    return window.history.state || {};
}

function pushArtModalHistory(index){
    const art = ARTWORKS[index];
    if(!art){ return; }
    window.history.pushState(
        { pjmcArtGallery:true, view:"modal", index:index, artId:Number(art.id) },
        "",
        "#art-" + encodeURIComponent(String(art.id))
    );
}

function pushFullscreenHistory(index){
    const art = ARTWORKS[index];
    if(!art){ return; }
    window.history.pushState(
        { pjmcArtGallery:true, view:"fullscreen", index:index, artId:Number(art.id) },
        "",
        "#art-fullscreen-" + encodeURIComponent(String(art.id))
    );
}

function replaceCurrentArtHistory(){
    const art = ARTWORKS[currentIndex];
    if(!art){ return; }
    const state = getArtHistoryState();
    if(state.pjmcArtGallery !== true){ return; }

    if(state.view === "modal") {
        window.history.replaceState(
            { pjmcArtGallery:true, view:"modal", index:currentIndex, artId:Number(art.id) },
            "",
            "#art-" + encodeURIComponent(String(art.id))
        );
    } else if(state.view === "fullscreen") {
        window.history.replaceState(
            { pjmcArtGallery:true, view:"fullscreen", index:currentIndex, artId:Number(art.id) },
            "",
            "#art-fullscreen-" + encodeURIComponent(String(art.id))
        );
    }
}

function closeArtModalUI(){
    artModal.classList.remove("show");
    artModal.setAttribute("aria-hidden","true");
    document.body.classList.remove("no-scroll");
    setTimeout(function(){
        if(!artModal.classList.contains("show")){ artModal.style.display = "none"; }
    },260);
}

function closeFullscreenUI(){
    fullscreen.classList.remove("show");
    fullscreen.setAttribute("aria-hidden","true");
}

window.addEventListener("popstate", function(event){
    const state = event.state || {};
    handlingPopState = true;
    try{
        if(state.pjmcArtGallery === true && state.view === "fullscreen"){
            if(typeof state.index === "number" && ARTWORKS[state.index]){ showArtwork(state.index); }
            if(!artModal.classList.contains("show")){
                artModal.style.display = "flex";
                requestAnimationFrame(function(){ artModal.classList.add("show"); });
            }
            artModal.setAttribute("aria-hidden","false");
            document.body.classList.add("no-scroll");
            fullscreenImage.src = ARTWORKS[currentIndex].image;
            fullscreen.classList.add("show");
            fullscreen.setAttribute("aria-hidden","false");
        } else if(state.pjmcArtGallery === true && state.view === "modal"){
            if(fullscreen.classList.contains("show")){ closeFullscreenUI(); }
            if(typeof state.index === "number" && ARTWORKS[state.index]){ showArtwork(state.index); }
            if(!artModal.classList.contains("show")){
                artModal.style.display = "flex";
                requestAnimationFrame(function(){ artModal.classList.add("show"); });
            }
            artModal.setAttribute("aria-hidden","false");
            document.body.classList.add("no-scroll");
        } else {
            closeFullscreenUI();
            closeArtModalUI();
        }
    } finally {
        handlingPopState = false;
    }
});

let touchStartX = 0;
let touchStartY = 0;

/* =========================================================
   SAFE TEXT

/* =========================================================
   SAFE TEXT
========================================================= */

function safeText(value, fallback = "—"){

    const text =
        String(value ?? "").trim();

    return text !== ""
        ? text
        : fallback;
}


/* =========================================================
   CREATE DOTS
========================================================= */

function buildDots(){

    if(!dots){
        return;
    }

    dots.innerHTML = "";

    ARTWORKS.forEach(
        function(_, index){

            const dot =
                document.createElement("button");

            dot.type = "button";

            dot.className =
                "dot" +
                (
                    index === currentIndex
                    ? " active"
                    : ""
                );

            dot.setAttribute(
                "aria-label",
                "Open artwork " + (index + 1)
            );

            dot.addEventListener(
                "click",
                function(event){

                    event.stopPropagation();

                    showArtwork(index);
                    replaceCurrentArtHistory();

                }
            );

            dots.appendChild(dot);

        }
    );
}


/* =========================================================
   UPDATE DOTS
========================================================= */

function updateDots(){

    if(!dots){
        return;
    }

    dots
        .querySelectorAll(".dot")
        .forEach(
            function(dot, index){

                dot.classList.toggle(
                    "active",
                    index === currentIndex
                );

            }
        );
}


/* =========================================================
   SHOW ARTWORK
========================================================= */

function showArtwork(index){

    if(!ARTWORKS.length){
        return;
    }

    if(index < 0){
        index = ARTWORKS.length - 1;
    }

    if(index >= ARTWORKS.length){
        index = 0;
    }

    currentIndex = index;

    const art =
        ARTWORKS[currentIndex];

    viewerImage.src =
        art.image;

    viewerImage.alt =
        safeText(
            art.title,
            "Student Artwork"
        );

    fullscreenImage.src =
        art.image;

    modalArtTitle.textContent =
        safeText(
            art.title,
            "Untitled Artwork"
        );

    artTitleValue.textContent =
        safeText(
            art.title,
            "Untitled Artwork"
        );

    authorPhoto.src =
        safeText(
            art.student_photo,
            "assets/images/default-student.png"
        );

    authorName.textContent =
        safeText(
            art.student_name,
            "Student"
        );

    authorClass.textContent =
        safeText(
            art.student_class,
            "PJMC Student"
        );

    aboutValue.textContent =
        safeText(
            art.about,
            "—"
        );

    inspirationValue.textContent =
        safeText(
            art.inspiration,
            "—"
        );

    dreamValue.textContent =
        safeText(
            art.dream,
            "—"
        );

    noteValue.textContent =
        safeText(
            art.note,
            "—"
        );

    updateSocialUI(art);

    viewerCounter.textContent =
        (
            currentIndex + 1
        )
        +
        " / "
        +
        ARTWORKS.length;

    updateDots();

}




/* =========================================================
   SOCIAL UI
========================================================= */
function updateSocialUI(art){
    if(!art){
        return;
    }

    if(artLikeBtn){
        const liked = !!art.liked_by_me;
        artLikeBtn.classList.toggle("liked", liked);
        artLikeBtn.setAttribute("aria-pressed", liked ? "true" : "false");
    }

    if(artLikeLabel){
        artLikeLabel.textContent =
            art.liked_by_me ? "Liked" : "Like";
    }

    const counts = art.reaction_counts || {};
    const adjustments = art.admin_reaction_adjustments || {};
    let totalReactions = 0;

    reactionButtons.forEach(function(button){
        const type = button.dataset.reaction || "";
        const active = (art.my_reaction || "") === type;
        const countNode = button.querySelector("[data-count]");

        const finalCount = Math.max(
            0,
            Number(counts[type] || 0) +
            Number(adjustments[type] || 0)
        );

        totalReactions += finalCount;

        button.classList.toggle("active", active);
        button.setAttribute("aria-pressed", active ? "true" : "false");

        if(countNode){
            countNode.textContent = String(finalCount);
        }
    });

    // ONE number only: final likes + final reactions.
    if(artReactionTotal){
        const finalLikes = Math.max(0, Number(art.like_count || 0));
        artReactionTotal.textContent = String(finalLikes + totalReactions);
    }
}

async function sendSocialRequest(url, artId, extra = {}){
    const body = new URLSearchParams();
    body.set("art_id", String(artId));

    Object.keys(extra).forEach(function(key){
        body.set(key, String(extra[key] ?? ""));
    });

    const response = await fetch(url, {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
            "X-Requested-With": "XMLHttpRequest"
        },
        body: body.toString(),
        credentials: "same-origin"
    });

    let data;

    try{
        data = await response.json();
    }catch(error){
        throw new Error("Server returned an invalid response.");
    }

    if(!response.ok || !data.success){
        throw new Error(data.message || "Request failed.");
    }

    return data;
}

if(artLikeBtn){
    artLikeBtn.addEventListener("click", async function(event){
        event.preventDefault();
        event.stopPropagation();

        const art = ARTWORKS[currentIndex];
        if(!art){
            return;
        }

        artLikeBtn.disabled = true;

        try{
            const data = await sendSocialRequest(
                "art_like.php",
                art.id
            );

            art.like_count = Number(data.like_count || 0);
            art.liked_by_me = !!data.liked;
            updateSocialUI(art);

        }catch(error){
            alert(error.message || "Like update नहीं हो सका.");
        }finally{
            artLikeBtn.disabled = false;
        }
    });
}

reactionButtons.forEach(function(button){
    button.addEventListener("click", async function(event){
        event.preventDefault();
        event.stopPropagation();

        const art = ARTWORKS[currentIndex];
        if(!art){
            return;
        }

        const reaction = button.dataset.reaction || "";

        reactionButtons.forEach(function(item){
            item.disabled = true;
        });

        try{
            const data = await sendSocialRequest(
                "art_reaction.php",
                art.id,
                { reaction: reaction }
            );

            art.my_reaction = data.my_reaction || "";
            art.reaction_counts = data.reaction_counts || {};
            art.admin_reaction_adjustments =
                art.admin_reaction_adjustments || {};
            updateSocialUI(art);

        }catch(error){
            alert(error.message || "Reaction update नहीं हो सका.");
        }finally{
            reactionButtons.forEach(function(item){
                item.disabled = false;
            });
        }
    });
});


/* =========================================================
   OPEN MODAL
========================================================= */

function openArtModal(index){

    if(!ARTWORKS.length){
        return;
    }

    if(artModal.classList.contains("show") || fullscreen.classList.contains("show")){
        showArtwork(index);
        replaceCurrentArtHistory();
        return;
    }

    showArtwork(index);
    pushArtModalHistory(currentIndex);

    artModal.style.display = "flex";

    requestAnimationFrame(
        function(){

            artModal.classList.add("show");

        }
    );

    artModal.setAttribute(
        "aria-hidden",
        "false"
    );

    document.body.classList.add(
        "no-scroll"
    );

}


/* =========================================================
   CLOSE MODAL
========================================================= */

function closeArtModal(){

    if(!handlingPopState){
        const state = getArtHistoryState();

        if(fullscreen.classList.contains("show") && state.pjmcArtGallery === true && state.view === "fullscreen"){
            closeFullscreen();
            return;
        }

        if(state.pjmcArtGallery === true && state.view === "modal"){
            window.history.back();
            return;
        }
    }

    closeArtModalUI();

}

/* =========================================================
   NEXT
========================================================= */

function nextArtwork(){

    if(!ARTWORKS.length){
        return;
    }

    showArtwork(
        currentIndex + 1
    );

    replaceCurrentArtHistory();

}


/* =========================================================
   PREVIOUS
========================================================= */

function previousArtwork(){

    if(!ARTWORKS.length){
        return;
    }

    showArtwork(
        currentIndex - 1
    );

    replaceCurrentArtHistory();

}


/* =========================================================
   FULLSCREEN
========================================================= */

function openFullscreen(){

    if(!ARTWORKS.length){
        return;
    }

    if(fullscreen.classList.contains("show")){
        return;
    }

    fullscreenImage.src =
        ARTWORKS[currentIndex].image;

    pushFullscreenHistory(currentIndex);

    fullscreen.classList.add("show");

    fullscreen.setAttribute(
        "aria-hidden",
        "false"
    );

}


function closeFullscreen(){

    if(!handlingPopState){
        const state = getArtHistoryState();

        if(state.pjmcArtGallery === true && state.view === "fullscreen"){
            window.history.back();
            return;
        }
    }

    closeFullscreenUI();

}


/* =========================================================
   CARD EVENTS
========================================================= */

document
    .querySelectorAll(".art-card")
    .forEach(
        function(card){

            function open(){

                const index =
                    parseInt(
                        card.dataset.index,
                        10
                    );

                openArtModal(index);

            }

            card.addEventListener(
                "click",
                open
            );

            card.addEventListener(
                "keydown",
                function(event){

                    if(
                        event.key === "Enter" ||
                        event.key === " "
                    ){

                        event.preventDefault();

                        open();

                    }

                }
            );

        }
    );


/* =========================================================
   BUTTONS
========================================================= */

if(modalClose){

    modalClose.addEventListener(
        "click",
        closeArtModal
    );

}

if(nextBtn){

    nextBtn.addEventListener(
        "click",
        function(event){

            event.stopPropagation();

            nextArtwork();

        }
    );

}

if(prevBtn){

    prevBtn.addEventListener(
        "click",
        function(event){

            event.stopPropagation();

            previousArtwork();

        }
    );

}

if(viewerImage){

    viewerImage.addEventListener(
        "click",
        function(event){

            event.stopPropagation();

            openFullscreen();

        }
    );

}


/* =========================================================
   MODAL BACKDROP
========================================================= */

if(artModal){

    artModal.addEventListener(
        "click",
        function(event){

            if(
                event.target === artModal
            ){

                closeArtModal();

            }

        }
    );

}


/* =========================================================
   FULLSCREEN
========================================================= */

if(fullscreenImage){

    fullscreenImage.addEventListener(
        "click",
        function(event){

            event.stopPropagation();

        }
    );

}

if(fullscreenClose){

    fullscreenClose.addEventListener(
        "click",
        closeFullscreen
    );

}

if(fullscreen){

    fullscreen.addEventListener(
        "click",
        function(event){

            if(
                event.target === fullscreen
            ){

                closeFullscreen();

            }

        }
    );

}


/* =========================================================
   TOUCH SWIPE
========================================================= */

if(viewerImage){

    viewerImage.addEventListener(
        "touchstart",
        function(event){

            if(
                !event.touches ||
                !event.touches.length
            ){
                return;
            }

            touchStartX =
                event.touches[0].clientX;

            touchStartY =
                event.touches[0].clientY;

        },
        {
            passive:true
        }
    );

    viewerImage.addEventListener(
        "touchend",
        function(event){

            if(
                !event.changedTouches ||
                !event.changedTouches.length
            ){
                return;
            }

            const endX =
                event.changedTouches[0].clientX;

            const endY =
                event.changedTouches[0].clientY;

            const diffX =
                endX - touchStartX;

            const diffY =
                endY - touchStartY;

            if(
                Math.abs(diffX) > 55 &&
                Math.abs(diffX) > Math.abs(diffY)
            ){

                if(diffX < 0){

                    nextArtwork();

                }else{

                    previousArtwork();

                }

            }

        },
        {
            passive:true
        }
    );

}


/* =========================================================
   DIALOG SWIPE
========================================================= */

const viewerSide =
    document.querySelector(".viewer-side");

if(viewerSide){

    viewerSide.addEventListener(
        "touchstart",
        function(event){

            if(
                !event.touches ||
                !event.touches.length
            ){
                return;
            }

            touchStartX =
                event.touches[0].clientX;

            touchStartY =
                event.touches[0].clientY;

        },
        {
            passive:true
        }
    );

    viewerSide.addEventListener(
        "touchend",
        function(event){

            if(
                !event.changedTouches ||
                !event.changedTouches.length
            ){
                return;
            }

            const endX =
                event.changedTouches[0].clientX;

            const endY =
                event.changedTouches[0].clientY;

            const diffX =
                endX - touchStartX;

            const diffY =
                endY - touchStartY;

            if(
                Math.abs(diffX) > 65 &&
                Math.abs(diffX) > Math.abs(diffY)
            ){

                if(diffX < 0){

                    nextArtwork();

                }else{

                    previousArtwork();

                }

            }

        },
        {
            passive:true
        }
    );

}


/* =========================================================
   KEYBOARD
========================================================= */

document.addEventListener(
    "keydown",
    function(event){

        if(
            artModal.classList.contains("show")
        ){

            if(event.key === "Escape"){

                closeFullscreen();

                closeArtModal();

            }
            else if(event.key === "ArrowRight"){

                nextArtwork();

            }
            else if(event.key === "ArrowLeft"){

                previousArtwork();

            }
            else if(event.key === "Enter"){

                if(
                    document.activeElement ===
                    viewerImage
                ){

                    openFullscreen();

                }

            }

        }

        if(
            fullscreen.classList.contains("show") &&
            event.key === "Escape"
        ){

            closeFullscreen();

        }

    }
);


/* =========================================================
   FALLBACK IMAGE
========================================================= */

document
    .querySelectorAll("img")
    .forEach(
        function(img){

            img.addEventListener(
                "error",
                function(){

                    if(
                        img.classList.contains("art-image")
                    ){

                        img.style.visibility =
                            "hidden";

                    }

                }
            );

        }
    );


/* =========================================================
   INIT
========================================================= */

buildDots();

if(ARTWORKS.length){

    showArtwork(0);

}

</script>

</body>

</html>
