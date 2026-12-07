<?php
/*
===========================================================
PJMC GAMES — INDEX.PHP
===========================================================

FIXED:
1. Topper / Champions Slider
2. Student Profile

SCROLL:
3. Games / Categories Grid

FLOW:
Bihar Board → Class → Subject → Question Start
CBSE        → Class → Subject → Question Start

Others → Direct Game

NO LEVEL SELECTION
===========================================================
*/


/* =========================================================
   SESSION
========================================================= */

if (session_status() === PHP_SESSION_NONE) {

    session_name('PJMC_STUDENT_SESSION');

    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30,
        'path' => '/',
        'secure' => (
            !empty($_SERVER['HTTPS']) &&
            $_SERVER['HTTPS'] !== 'off'
        ),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}


/* =========================================================
   CONFIG
========================================================= */

$config = __DIR__ . '/../../config.php';

if (file_exists($config)) {
    require_once $config;
}


/* =========================================================
   STUDENT
========================================================= */

$studentId =
    (int)($_SESSION['student_id'] ?? 0);

$studentName =
    trim((string)(
        $_SESSION['student_name'] ??
        'Student'
    ));

$studentPhoto =
    trim((string)(
        $_SESSION['student_photo'] ??
        ''
    ));

$studentBoard =
    trim((string)(
        $_SESSION['board'] ??
        $_SESSION['student_board'] ??
        ''
    ));

$studentClass =
    trim((string)(
        $_SESSION['class'] ??
        $_SESSION['student_class'] ??
        $_SESSION['class_name'] ??
        ''
    ));


/* =========================================================
   GET STUDENT FROM DATABASE
========================================================= */

if (
    $studentId > 0 &&
    isset($conn) &&
    $conn instanceof PDO
) {

    try {

        $stmt = $conn->prepare("
            SELECT
                id,
                student_name,
                admission_no,
                photo
            FROM students
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $studentId
        ]);

        $student =
            $stmt->fetch(PDO::FETCH_ASSOC);

        if ($student) {

            if (
                !empty($student['student_name'])
            ) {
                $studentName =
                    $student['student_name'];
            }

            if (
                !empty($student['photo'])
            ) {
                $studentPhoto =
                    $student['photo'];
            }

        }

    } catch (Throwable $e) {

        // Dashboard should not break
        // if student query fails.

    }

}


/* =========================================================
   PHOTO
========================================================= */

$photoUrl = '';

if ($studentPhoto !== '') {

    $photoFile = basename(str_replace('\\', '/', $studentPhoto));

    /*
     * Student photos in different versions of the student panel may be
     * stored as:
     *   filename.jpg
     *   uploads/students/filename.jpg
     *   ../uploads/students/filename.jpg
     *   absolute URL
     *
     * Try the real file first, then safe web paths.
     */
    $photoCandidates = [];

    if (preg_match('/^https?:\/\//i', $studentPhoto)) {
        $photoCandidates[] = $studentPhoto;
    } else {
        $diskCandidates = [
            __DIR__ . '/../uploads/students/' . $photoFile,
            __DIR__ . '/../uploads/' . $photoFile,
            __DIR__ . '/../../uploads/students/' . $photoFile,
            __DIR__ . '/../../uploads/' . $photoFile,
            __DIR__ . '/' . ltrim($studentPhoto, '/'),
            dirname(__DIR__) . '/' . ltrim($studentPhoto, '/')
        ];

        foreach ($diskCandidates as $candidate) {
            if (is_file($candidate)) {
                $relative = str_replace(
                    '\\',
                    '/',
                    str_replace(__DIR__ . '/', '', $candidate)
                );

                $photoCandidates[] = $relative;
                break;
            }
        }

        if (!$photoCandidates && $studentPhoto !== '') {
            if (strpos($studentPhoto, '../') === 0 || strpos($studentPhoto, '/') === 0) {
                $photoCandidates[] = $studentPhoto;
            } else {
                $photoCandidates[] = '../uploads/students/' . $photoFile;
            }
        }
    }

    if (!empty($photoCandidates[0])) {
        $photoUrl = $photoCandidates[0];
    }

}


/* =========================================================
   INITIAL
========================================================= */

$studentInitial = 'S';

if ($studentName !== '') {

    $studentInitial =
        strtoupper(
            mb_substr(
                $studentName,
                0,
                1,
                'UTF-8'
            )
        );

}


/* =========================================================
   CATEGORIES
========================================================= */

$categories = [

    [
        'id' => 'bihar_board',
        'name' => 'Bihar Board',
        'sub' => 'Class 6 to 10',
        'icon' => 'B',
        'class' => true
    ],

    [
        'id' => 'cbse',
        'name' => 'CBSE',
        'sub' => 'Class 6 to 10',
        'icon' => 'C',
        'class' => true
    ],

    [
        'id' => 'kv',
        'name' => 'KV',
        'sub' => 'Kendriya Vidyalaya',
        'icon' => 'K',
        'class' => false
    ],

    [
        'id' => 'navodaya',
        'name' => 'Navodaya',
        'sub' => 'JNV Challenge',
        'icon' => 'N',
        'class' => false
    ],

    [
        'id' => 'sainik',
        'name' => 'Sainik School',
        'sub' => 'Sainik Challenge',
        'icon' => 'S',
        'class' => false
    ],

    [
        'id' => 'nmms',
        'name' => 'NMMS',
        'sub' => 'Scholarship Challenge',
        'icon' => 'N',
        'class' => false
    ],

    [
        'id' => 'bihar_gk',
        'name' => 'Bihar GK',
        'sub' => 'Know Bihar',
        'icon' => 'G',
        'class' => false
    ],

    [
        'id' => 'general',
        'name' => 'General',
        'sub' => 'General Knowledge',
        'icon' => 'G',
        'class' => false
    ],

    [
        'id' => 'speed_math',
        'name' => 'Speed Math',
        'sub' => 'Fast Mathematics',
        'icon' => 'M',
        'class' => false
    ],

    [
        'id' => 'science',
        'name' => 'Science Challenge',
        'sub' => 'Science Questions',
        'icon' => 'S',
        'class' => false
    ],

    [
        'id' => 'mind_games',
        'name' => 'Mind Games',
        'sub' => 'Think & Solve',
        'icon' => 'M',
        'class' => false
    ]

];


/* =========================================================
   CLASSES
========================================================= */

$classes = [
    6,
    7,
    8,
    9,
    10
];


/* =========================================================
   SUBJECTS
========================================================= */

$subjects = [

    [
        'id' => 'mathematics',
        'name' => 'Mathematics',
        'icon' => 'M'
    ],

    [
        'id' => 'science',
        'name' => 'Science',
        'icon' => 'S'
    ],

    [
        'id' => 'hindi',
        'name' => 'Hindi',
        'icon' => 'H'
    ],

    [
        'id' => 'english',
        'name' => 'English',
        'icon' => 'E'
    ],

    [
        'id' => 'maithili',
        'name' => 'Maithili',
        'icon' => 'म'
    ],

    [
        'id' => 'social_science',
        'name' => 'Social Science',
        'icon' => 'SS'
    ],

    [
        'id' => 'sanskrit',
        'name' => 'Sanskrit',
        'icon' => 'S'
    ]

];

?>
<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width,initial-scale=1.0,maximum-scale=1.0,user-scalable=no"
>

<title>PJMC Games</title>


<style>

/* =========================================================
   RESET
========================================================= */

*{
    margin:0;
    padding:0;
    box-sizing:border-box;
    -webkit-tap-highlight-color:transparent;
}

html,
body{
    width:100%;
    height:100%;
}

body{

    font-family:
        Inter,
        "Segoe UI",
        Arial,
        sans-serif;

    background:#f4f7fb;

    color:#111827;

    overflow:hidden;

}


/* =========================================================
   ROOT
========================================================= */

:root{

    --blue:#2563eb;
    --blue2:#1d4ed8;

    --purple:#7c3aed;

    --text:#111827;
    --muted:#64748b;

    --line:#e5e7eb;

    --white:#ffffff;

    --shadow:
        0 12px 35px
        rgba(15,23,42,.08);

}


/* =========================================================
   APP
========================================================= */

.app{

    width:100%;
    height:100vh;

    display:flex;
    flex-direction:column;

}


/* =========================================================
   LOCKED TOP
========================================================= */

.locked-top{

    flex:none;

    position:relative;

    z-index:50;

    background:#ffffff;

    box-shadow:
        0 8px 28px
        rgba(15,23,42,.08);

}


/* =========================================================
   HEADER
========================================================= */

.header{

    height:62px;

    display:flex;

    align-items:center;

    justify-content:space-between;

    padding:
        0 24px;

    border-bottom:
        1px solid var(--line);

}


.brand{

    display:flex;
    align-items:center;
    gap:11px;

}


.brand-logo{

    width:39px;
    height:39px;

    border-radius:12px;

    background:
        linear-gradient(
            135deg,
            #2563eb,
            #7c3aed
        );

    color:#fff;

    display:flex;
    align-items:center;
    justify-content:center;

    font-size:18px;
    font-weight:950;

    box-shadow:
        0 7px 18px
        rgba(37,99,235,.25);

}


.brand-text{

    font-size:19px;
    font-weight:950;

    letter-spacing:-.5px;

}


.brand-text span{

    color:var(--blue);

}


.header-right{

    display:flex;
    align-items:center;
    gap:10px;

}


.coins{

    height:34px;

    padding:
        0 12px;

    border-radius:10px;

    background:#fff7ed;

    border:
        1px solid #fed7aa;

    color:#c2410c;

    display:flex;
    align-items:center;

    font-size:10px;
    font-weight:900;

}


.mini-photo{

    width:38px;
    height:38px;

    border-radius:50%;

    overflow:hidden;

    background:#eff6ff;

    color:var(--blue);

    border:
        2px solid #dbeafe;

    display:flex;
    align-items:center;
    justify-content:center;

    font-size:14px;
    font-weight:950;

}


.mini-photo img{

    width:100%;
    height:100%;

    object-fit:cover;

}


/* =========================================================
   CHAMPION SLIDER
========================================================= */

.champion-area{

    padding:
        11px 24px 10px;

}


.champion{

    height:108px;

    position:relative;

    overflow:hidden;

    border-radius:20px;

    background:
        linear-gradient(
            115deg,
            #0f172a 0%,
            #172554 48%,
            #1e40af 100%
        );

    box-shadow:
        0 14px 32px
        rgba(30,64,175,.20);

}


.champion::before{

    content:"";

    position:absolute;

    width:180px;
    height:180px;

    right:-70px;
    top:-90px;

    border-radius:50%;

    background:
        rgba(255,255,255,.07);

}


.champion::after{

    content:"";

    position:absolute;

    width:120px;
    height:120px;

    right:100px;
    bottom:-80px;

    border-radius:50%;

    background:
        rgba(255,255,255,.05);

}


.champion-track{

    width:100%;
    height:100%;

    position:relative;

}


.champion-slide{

    position:absolute;

    inset:0;

    display:flex;

    align-items:center;

    padding:
        12px 58px;

    opacity:0;

    transform:
        translateX(22px);

    transition:
        opacity .4s ease,
        transform .4s ease;

    pointer-events:none;

}


.champion-slide.active{

    opacity:1;

    transform:
        translateX(0);

    pointer-events:auto;

}


.champion-photo{

    width:70px;
    height:70px;

    flex:none;

    border-radius:20px;

    overflow:hidden;

    background:
        linear-gradient(
            135deg,
            #dbeafe,
            #ffffff
        );

    border:
        3px solid
        rgba(255,255,255,.88);

    display:flex;
    align-items:center;
    justify-content:center;

    color:#1d4ed8;

    font-size:22px;
    font-weight:950;

    box-shadow:
        0 7px 20px
        rgba(0,0,0,.20);

}


.champion-photo img{

    width:100%;
    height:100%;

    object-fit:cover;

}


.champion-info{

    min-width:0;

    margin-left:14px;

}


.champion-kicker{

    color:#bfdbfe;

    font-size:8px;

    text-transform:uppercase;

    letter-spacing:1.1px;

    font-weight:950;

}


.champion-name{

    margin-top:2px;

    color:#ffffff;

    font-size:17px;

    font-weight:950;

    white-space:nowrap;

    overflow:hidden;

    text-overflow:ellipsis;

}


.champion-detail{

    margin-top:4px;

    color:#dbeafe;

    font-size:9px;

}


.champion-score{

    margin-left:auto;

    flex:none;

    text-align:right;

}


.champion-score strong{

    display:block;

    color:#ffffff;

    font-size:23px;

    font-weight:950;

}


.champion-score span{

    color:#bfdbfe;

    font-size:8px;

    text-transform:uppercase;

    font-weight:850;

}


.slider-button{

    position:absolute;

    top:50%;

    transform:translateY(-50%);

    z-index:5;

    width:33px;
    height:33px;

    border-radius:50%;

    border:
        1px solid
        rgba(255,255,255,.25);

    background:
        rgba(255,255,255,.12);

    color:#ffffff;

    font-size:20px;

    cursor:pointer;

    display:flex;
    align-items:center;
    justify-content:center;

}


.slider-button:hover{

    background:
        rgba(255,255,255,.22);

}


.slider-prev{

    left:11px;

}


.slider-next{

    right:11px;

}


.slider-dots{

    position:absolute;

    left:50%;
    bottom:6px;

    transform:translateX(-50%);

    display:flex;
    gap:4px;

    z-index:8;

}


.slider-dot{

    width:5px;
    height:5px;

    border-radius:20px;

    background:
        rgba(255,255,255,.35);

    transition:.25s;

}


.slider-dot.active{

    width:15px;

    background:#ffffff;

}


/* =========================================================
   PROFILE
========================================================= */

.profile-area{

    padding:
        0 24px 12px;

}


.profile-card{

    min-height:67px;

    padding:
        9px 13px;

    display:flex;
    align-items:center;

    border-radius:17px;

    background:#ffffff;

    border:
        1px solid var(--line);

    box-shadow:
        0 7px 24px
        rgba(15,23,42,.055);

}


.profile-photo{

    width:49px;
    height:49px;

    flex:none;

    border-radius:14px;

    overflow:hidden;

    background:#eff6ff;

    color:var(--blue);

    display:flex;
    align-items:center;
    justify-content:center;

    font-size:18px;
    font-weight:950;

}


.profile-photo img{

    width:100%;
    height:100%;

    object-fit:cover;

}


.profile-data{

    min-width:0;

    margin-left:11px;

}


.profile-label{

    color:#94a3b8;

    font-size:8px;

    font-weight:900;

    letter-spacing:.8px;

}


.profile-name{

    margin-top:2px;

    color:#111827;

    font-size:15px;

    font-weight:950;

    white-space:nowrap;

    overflow:hidden;

    text-overflow:ellipsis;

}


.profile-meta{

    margin-top:3px;

    color:#64748b;

    font-size:9px;

}


.ready{

    margin-left:auto;

    display:flex;

    align-items:center;

    gap:6px;

    color:#15803d;

    font-size:8px;

    font-weight:900;

    text-transform:uppercase;

}


.ready-dot{

    width:7px;
    height:7px;

    border-radius:50%;

    background:#22c55e;

    box-shadow:
        0 0 0 4px #dcfce7;

}


/* =========================================================
   SCROLL ONLY
========================================================= */

.scroll-content{

    flex:1;

    min-height:0;

    overflow-y:auto;

    overflow-x:hidden;

    padding:
        20px 24px 45px;

}


.scroll-content::-webkit-scrollbar{

    width:7px;

}


.scroll-content::-webkit-scrollbar-track{

    background:transparent;

}


.scroll-content::-webkit-scrollbar-thumb{

    background:#cbd5e1;

    border-radius:20px;

}


/* =========================================================
   SECTION TITLE
========================================================= */

.section-title{

    font-size:21px;

    font-weight:950;

    letter-spacing:-.5px;

}


.section-subtitle{

    margin-top:4px;

    color:#64748b;

    font-size:11px;

}


/* =========================================================
   CATEGORY GRID
========================================================= */

.category-grid{

    margin-top:16px;

    display:grid;

    grid-template-columns:
        repeat(4,minmax(0,1fr));

    gap:14px;

}


.category-card{

    position:relative;

    min-height:175px;

    overflow:hidden;

    border-radius:20px;

    padding:18px;

    background:
        linear-gradient(
            145deg,
            #ffffff,
            #f8fafc
        );

    border:
        1px solid #e2e8f0;

    box-shadow:
        0 9px 25px
        rgba(15,23,42,.055);

    cursor:pointer;

    transition:
        transform .22s ease,
        box-shadow .22s ease,
        border-color .22s ease;

}


.category-card::before{

    content:"";

    position:absolute;

    width:105px;
    height:105px;

    right:-45px;
    bottom:-45px;

    border-radius:50%;

    background:
        rgba(37,99,235,.055);

}


.category-card:hover{

    transform:
        translateY(-4px);

    border-color:#bfdbfe;

    box-shadow:
        0 17px 38px
        rgba(15,23,42,.10);

}


.category-icon{

    width:52px;
    height:52px;

    border-radius:16px;

    color:#ffffff;

    display:flex;
    align-items:center;
    justify-content:center;

    font-size:19px;
    font-weight:950;

    background:
        linear-gradient(
            135deg,
            #2563eb,
            #4f46e5
        );

    box-shadow:
        0 9px 18px
        rgba(37,99,235,.20);

}


.category-card:nth-child(2)
.category-icon{

    background:
        linear-gradient(
            135deg,
            #7c3aed,
            #9333ea
        );

}


.category-card:nth-child(3)
.category-icon{

    background:
        linear-gradient(
            135deg,
            #0891b2,
            #0369a1
        );

}


.category-card:nth-child(4)
.category-icon{

    background:
        linear-gradient(
            135deg,
            #059669,
            #047857
        );

}


.category-card:nth-child(5)
.category-icon{

    background:
        linear-gradient(
            135deg,
            #475569,
            #1e293b
        );

}


.category-card:nth-child(6)
.category-icon{

    background:
        linear-gradient(
            135deg,
            #db2777,
            #9d174d
        );

}


.category-card:nth-child(7)
.category-icon{

    background:
        linear-gradient(
            135deg,
            #ea580c,
            #c2410c
        );

}


.category-card:nth-child(8)
.category-icon{

    background:
        linear-gradient(
            135deg,
            #4f46e5,
            #3730a3
        );

}


.category-card:nth-child(9)
.category-icon{

    background:
        linear-gradient(
            135deg,
            #16a34a,
            #166534
        );

}


.category-card:nth-child(10)
.category-icon{

    background:
        linear-gradient(
            135deg,
            #0284c7,
            #075985
        );

}


.category-card:nth-child(11)
.category-icon{

    background:
        linear-gradient(
            135deg,
            #9333ea,
            #581c87
        );

}


.category-name{

    margin-top:15px;

    font-size:15px;

    font-weight:950;

}


.category-description{

    margin-top:5px;

    color:#64748b;

    font-size:10px;

    line-height:1.45;

}


.category-action{

    margin-top:12px;

    color:#2563eb;

    font-size:9px;

    font-weight:950;

    letter-spacing:.4px;

}


/* =========================================================
   MODAL
========================================================= */

.modal{

    position:fixed;

    inset:0;

    z-index:500;

    display:none;

    align-items:center;
    justify-content:center;

    padding:18px;

    background:
        rgba(15,23,42,.62);

    backdrop-filter:
        blur(7px);

}


.modal.show{

    display:flex;

}


.modal-box{

    width:
        min(500px,100%);

    max-height:
        min(700px,92vh);

    overflow:auto;

    padding:22px;

    border-radius:24px;

    background:#ffffff;

    box-shadow:
        0 30px 90px
        rgba(0,0,0,.28);

    animation:
        modalShow .22s ease;

}


@keyframes modalShow{

    from{

        opacity:0;

        transform:
            translateY(15px)
            scale(.97);

    }

    to{

        opacity:1;

        transform:
            translateY(0)
            scale(1);

    }

}


.modal-header{

    display:flex;

    align-items:center;

    justify-content:space-between;

}


.modal-title{

    font-size:20px;

    font-weight:950;

}


.modal-subtitle{

    margin-top:4px;

    color:#64748b;

    font-size:10px;

}


.close-button{

    width:35px;
    height:35px;

    border:0;

    border-radius:50%;

    background:#f1f5f9;

    color:#334155;

    cursor:pointer;

    font-size:20px;

}


.class-grid{

    margin-top:20px;

    display:grid;

    grid-template-columns:
        repeat(5,1fr);

    gap:11px;

}


.class-card{

    min-height:100px;

    border:
        1px solid #e2e8f0;

    background:#ffffff;

    border-radius:17px;

    display:flex;

    flex-direction:column;

    align-items:center;

    justify-content:center;

    cursor:pointer;

    transition:.18s;

}


.class-card:hover{

    transform:
        translateY(-3px);

    border-color:#93c5fd;

    background:#eff6ff;

}


.class-number{

    width:48px;
    height:48px;

    border-radius:14px;

    display:flex;

    align-items:center;
    justify-content:center;

    background:#eff6ff;

    color:#2563eb;

    font-size:18px;

    font-weight:950;

}


.class-text{

    margin-top:7px;

    color:#334155;

    font-size:9px;

    font-weight:900;

}


/* =========================================================
   SUBJECT GRID
========================================================= */

.subject-grid{

    margin-top:20px;

    display:grid;

    grid-template-columns:
        repeat(2,1fr);

    gap:11px;

}


.subject-card{

    min-height:78px;

    padding:13px;

    border:
        1px solid #e2e8f0;

    border-radius:16px;

    background:#ffffff;

    display:flex;

    align-items:center;

    gap:11px;

    cursor:pointer;

    transition:.18s;

}


.subject-card:hover{

    border-color:#93c5fd;

    background:#f8fbff;

    transform:
        translateY(-2px);

}


.subject-icon{

    width:42px;
    height:42px;

    flex:none;

    border-radius:12px;

    background:#eff6ff;

    color:#2563eb;

    display:flex;

    align-items:center;
    justify-content:center;

    font-size:12px;

    font-weight:950;

}


.subject-name{

    font-size:12px;

    font-weight:900;

}


/* =========================================================
   START SCREEN
========================================================= */

.start-screen{

    text-align:center;

    padding:
        10px 3px 3px;

}


.start-icon{

    width:68px;
    height:68px;

    margin:auto;

    border-radius:20px;

    background:
        linear-gradient(
            135deg,
            #2563eb,
            #7c3aed
        );

    color:#ffffff;

    display:flex;
    align-items:center;
    justify-content:center;

    font-size:25px;

    font-weight:950;

    box-shadow:
        0 13px 28px
        rgba(37,99,235,.25);

}


.start-title{

    margin-top:15px;

    font-size:21px;

    font-weight:950;

}


.start-details{

    margin-top:6px;

    color:#64748b;

    font-size:11px;

}


.start-button{

    width:100%;

    height:46px;

    margin-top:20px;

    border:0;

    border-radius:13px;

    background:
        linear-gradient(
            135deg,
            #2563eb,
            #4f46e5
        );

    color:#ffffff;

    font-size:12px;

    font-weight:950;

    cursor:pointer;

    box-shadow:
        0 10px 22px
        rgba(37,99,235,.22);

}


/* =========================================================
   MOBILE
========================================================= */

@media(max-width:1050px){

    .category-grid{

        grid-template-columns:
            repeat(3,1fr);

    }

}


@media(max-width:760px){

    .header{

        padding:
            0 14px;

    }

    .champion-area{

        padding:
            9px 14px 8px;

    }

    .profile-area{

        padding:
            0 14px 10px;

    }

    .scroll-content{

        padding:
            17px 14px 40px;

    }

    .category-grid{

        grid-template-columns:
            repeat(2,1fr);

        gap:10px;

    }

    .category-card{

        min-height:160px;

        padding:15px;

    }

    .champion{

        height:99px;

    }

    .champion-slide{

        padding:
            10px 48px;

    }

    .champion-photo{

        width:60px;
        height:60px;

        border-radius:17px;

    }

    .champion-name{

        font-size:14px;

    }

    .champion-score strong{

        font-size:20px;

    }

    .ready{

        display:none;

    }

}


@media(max-width:450px){

    .brand-text{

        font-size:16px;

    }

    .coins{

        display:none;

    }

    .category-name{

        font-size:13px;

    }

    .category-description{

        font-size:9px;

    }

    .category-icon{

        width:47px;
        height:47px;

    }

    .class-grid{

        grid-template-columns:
            repeat(3,1fr);

    }

    .subject-grid{

        grid-template-columns:
            1fr;

    }

    .modal-box{

        padding:18px;

    }

}


/* =========================================================
   VERY SMALL SCREEN
========================================================= */

@media(max-width:350px){

    .category-grid{

        grid-template-columns:
            1fr;

    }

}


/* Dynamic topper container: no hard-coded cards. */
.dynamic-topper-empty{display:none;}


/* =========================================================
   PJMC PREMIUM UI PACK
   Visual-only enhancement: existing functions preserved.
   ========================================================= */

:root{
    --premium-bg:#eef3fb;
    --premium-card:rgba(255,255,255,.88);
    --premium-border:rgba(148,163,184,.22);
    --premium-shadow:
        0 18px 45px rgba(15,23,42,.08),
        0 4px 14px rgba(15,23,42,.045);
    --premium-shadow-hover:
        0 24px 55px rgba(15,23,42,.13),
        0 8px 22px rgba(37,99,235,.08);
}

html{
    scroll-behavior:smooth;
}

body{
    background:
        radial-gradient(circle at 10% 0%,rgba(96,165,250,.10),transparent 30%),
        radial-gradient(circle at 92% 8%,rgba(167,139,250,.10),transparent 28%),
        linear-gradient(180deg,#f7faff 0%,#eef3fb 100%);
    -webkit-font-smoothing:antialiased;
    text-rendering:optimizeLegibility;
}

/* ---------------- Header ---------------- */

.header{
    background:
        linear-gradient(
            180deg,
            rgba(255,255,255,.96),
            rgba(248,250,252,.90)
        );
    backdrop-filter:blur(16px);
}

.brand-logo{
    position:relative;
    isolation:isolate;
    box-shadow:
        0 10px 24px rgba(37,99,235,.25),
        inset 0 1px 0 rgba(255,255,255,.38);
}

.brand-logo::after{
    content:"";
    position:absolute;
    inset:-4px;
    border-radius:14px;
    background:linear-gradient(
        135deg,
        rgba(59,130,246,.0),
        rgba(139,92,246,.25)
    );
    z-index:-1;
    filter:blur(10px);
}

/* ---------------- Topper Slider ---------------- */

.champion-area{
    padding-top:12px;
}

.champion{
    border:1px solid rgba(255,255,255,.16);
    background:
        radial-gradient(circle at 18% 10%,rgba(96,165,250,.22),transparent 28%),
        radial-gradient(circle at 88% 8%,rgba(168,85,247,.20),transparent 25%),
        linear-gradient(120deg,#0b1020 0%,#111b3a 45%,#1d4ed8 100%);
    box-shadow:
        0 22px 55px rgba(15,23,42,.20),
        0 8px 28px rgba(37,99,235,.13),
        inset 0 1px 0 rgba(255,255,255,.10);
}

.champion::before{
    width:220px;
    height:220px;
    right:-90px;
    top:-125px;
    background:radial-gradient(
        circle,
        rgba(255,255,255,.14) 0%,
        rgba(255,255,255,.02) 65%,
        transparent 72%
    );
}

.champion::after{
    width:170px;
    height:170px;
    right:80px;
    bottom:-125px;
    background:radial-gradient(
        circle,
        rgba(255,255,255,.09) 0%,
        transparent 68%
    );
}

.champion-track{
    min-width:0;
}

.champion-slide{
    padding:10px 58px;
    gap:0;
    backdrop-filter:blur(5px);
}

.champion-slide::after{
    content:"";
    position:absolute;
    left:24px;
    right:24px;
    bottom:0;
    height:1px;
    background:linear-gradient(
        90deg,
        transparent,
        rgba(255,255,255,.10),
        transparent
    );
}

.champion-photo{
    width:72px;
    height:72px;
    border-radius:22px;
    border:3px solid rgba(255,255,255,.94);
    background:
        linear-gradient(145deg,#dbeafe,#ffffff 58%,#e9d5ff);
    box-shadow:
        0 12px 28px rgba(0,0,0,.24),
        0 0 0 5px rgba(255,255,255,.06);
}

.champion-photo img{
    image-rendering:auto;
}

.champion-info{
    margin-left:15px;
    padding-right:10px;
}

.champion-kicker{
    display:inline-flex;
    align-items:center;
    gap:5px;
    padding:4px 8px;
    border-radius:999px;
    background:rgba(255,255,255,.08);
    border:1px solid rgba(255,255,255,.10);
    color:#dbeafe;
    font-size:8px;
    letter-spacing:1px;
    backdrop-filter:blur(5px);
}

.champion-name{
    margin-top:6px;
    font-size:18px;
    line-height:1.1;
    letter-spacing:-.3px;
    text-shadow:0 2px 12px rgba(0,0,0,.18);
}

.champion-detail{
    margin-top:5px;
    color:#cbd5e1;
    font-size:9px;
    line-height:1.35;
}

.champion-score{
    padding-left:10px;
}

.champion-score strong{
    font-size:26px;
    line-height:1;
    letter-spacing:-1px;
    text-shadow:0 3px 15px rgba(0,0,0,.22);
}

.champion-score span{
    margin-top:4px;
    display:block;
    font-size:7px;
    letter-spacing:1px;
}

/* arrows */
.slider-button{
    border:1px solid rgba(255,255,255,.18);
    background:rgba(255,255,255,.10);
    box-shadow:
        0 7px 18px rgba(0,0,0,.12),
        inset 0 1px 0 rgba(255,255,255,.10);
    backdrop-filter:blur(9px);
    transition:
        transform .18s ease,
        background .18s ease,
        box-shadow .18s ease;
}

.slider-button:hover{
    background:rgba(255,255,255,.18);
    transform:translateY(-50%) scale(1.05);
    box-shadow:0 10px 24px rgba(0,0,0,.16);
}

.slider-button:active{
    transform:translateY(-50%) scale(.96);
}

.slider-dots{
    bottom:7px;
}

.slider-dot{
    box-shadow:0 2px 8px rgba(0,0,0,.12);
}

/* ---------------- Profile ---------------- */

.profile-area{
    padding-top:2px;
}

.profile-card{
    position:relative;
    overflow:hidden;
    border:1px solid rgba(148,163,184,.18);
    background:
        linear-gradient(
            135deg,
            rgba(255,255,255,.97),
            rgba(248,250,252,.92)
        );
    box-shadow:var(--premium-shadow);
}

.profile-card::before{
    content:"";
    position:absolute;
    width:150px;
    height:150px;
    right:-75px;
    top:-75px;
    border-radius:50%;
    background:radial-gradient(
        circle,
        rgba(59,130,246,.11),
        transparent 68%
    );
}

.profile-photo{
    border:2px solid #fff;
    box-shadow:
        0 9px 22px rgba(37,99,235,.12),
        0 0 0 4px rgba(37,99,235,.05);
}

.profile-name{
    letter-spacing:-.2px;
}

.ready{
    padding:7px 10px;
    border-radius:999px;
    background:#f0fdf4;
    border:1px solid #bbf7d0;
}

/* ---------------- Scroll Area ---------------- */

.scroll-content{
    background:
        linear-gradient(
            180deg,
            rgba(248,250,252,.60),
            rgba(238,243,251,.84)
        );
}

.section-title{
    letter-spacing:-.65px;
}

.section-subtitle{
    color:#64748b;
}

/* ---------------- Game Cards ---------------- */

.category-card{
    isolation:isolate;
    border:1px solid rgba(148,163,184,.22);
    background:
        linear-gradient(
            145deg,
            rgba(255,255,255,.97),
            rgba(248,250,252,.92)
        );
    box-shadow:var(--premium-shadow);
    transition:
        transform .22s cubic-bezier(.2,.8,.2,1),
        box-shadow .22s cubic-bezier(.2,.8,.2,1),
        border-color .22s ease;
}

.category-card::before{
    width:145px;
    height:145px;
    right:-70px;
    bottom:-75px;
    background:
        radial-gradient(
            circle,
            rgba(59,130,246,.11),
            transparent 68%
        );
    transition:transform .35s ease;
}

.category-card::after{
    content:"";
    position:absolute;
    left:-35px;
    top:-40px;
    width:95px;
    height:95px;
    border-radius:50%;
    background:radial-gradient(
        circle,
        rgba(255,255,255,.95),
        transparent 68%
    );
    z-index:-1;
}

.category-card:hover{
    transform:translateY(-7px);
    border-color:rgba(96,165,250,.45);
    box-shadow:var(--premium-shadow-hover);
}

.category-card:hover::before{
    transform:scale(1.25);
}

.category-card:active{
    transform:translateY(-1px) scale(.985);
}

.category-icon{
    border:1px solid rgba(255,255,255,.16);
    box-shadow:
        0 12px 25px rgba(37,99,235,.16),
        inset 0 1px 0 rgba(255,255,255,.20);
}

.category-name{
    letter-spacing:-.15px;
}

.category-action{
    display:inline-flex;
    align-items:center;
    min-height:24px;
    padding:0 9px;
    border-radius:999px;
    background:#eff6ff;
    border:1px solid #dbeafe;
}

/* ---------------- Modals ---------------- */

.modal{
    background:rgba(2,6,23,.68);
    backdrop-filter:blur(10px);
}

.modal-box{
    border:1px solid rgba(255,255,255,.65);
    background:
        linear-gradient(
            145deg,
            rgba(255,255,255,.98),
            rgba(248,250,252,.96)
        );
    box-shadow:
        0 35px 100px rgba(0,0,0,.28),
        0 12px 35px rgba(37,99,235,.10);
}

.close-button{
    box-shadow:0 4px 12px rgba(15,23,42,.07);
    transition:.18s ease;
}

.close-button:hover{
    transform:rotate(6deg) scale(1.04);
}

/* Class cards */
.class-card{
    background:
        linear-gradient(145deg,#ffffff,#f8fbff);
    border-color:#e2e8f0;
    box-shadow:
        0 8px 22px rgba(15,23,42,.05);
}

.class-card:hover{
    background:linear-gradient(145deg,#eff6ff,#ffffff);
    box-shadow:0 12px 28px rgba(37,99,235,.10);
}

.class-number{
    box-shadow:
        0 8px 18px rgba(37,99,235,.10),
        inset 0 1px 0 rgba(255,255,255,.9);
}

/* Subject cards */
.subject-card{
    background:
        linear-gradient(145deg,#ffffff,#f8fbff);
    box-shadow:0 8px 22px rgba(15,23,42,.05);
}

.subject-card:hover{
    box-shadow:0 12px 28px rgba(37,99,235,.10);
}

.subject-icon{
    box-shadow:0 8px 16px rgba(37,99,235,.08);
}

/* Start modal */
.start-icon{
    box-shadow:
        0 16px 32px rgba(37,99,235,.22),
        inset 0 1px 0 rgba(255,255,255,.25);
}

.start-button{
    position:relative;
    overflow:hidden;
    box-shadow:
        0 13px 28px rgba(37,99,235,.25),
        inset 0 1px 0 rgba(255,255,255,.18);
    transition:
        transform .18s ease,
        box-shadow .18s ease;
}

.start-button::before{
    content:"";
    position:absolute;
    inset:0;
    background:linear-gradient(
        110deg,
        transparent 0%,
        rgba(255,255,255,.20) 42%,
        transparent 65%
    );
    transform:translateX(-110%);
    animation:pjmcShine 3.8s infinite;
}

.start-button:hover{
    transform:translateY(-2px);
    box-shadow:
        0 17px 35px rgba(37,99,235,.30),
        inset 0 1px 0 rgba(255,255,255,.20);
}

.start-button:active{
    transform:translateY(0) scale(.985);
}

@keyframes pjmcShine{
    0%,55%{transform:translateX(-110%)}
    75%,100%{transform:translateX(110%)}
}

/* ---------------- Mobile premium layout ---------------- */

@media(max-width:760px){

    body{
        background:
            linear-gradient(180deg,#f8fbff 0%,#eef3fb 100%);
    }

    .header{
        min-height:58px;
    }

    .brand-logo{
        width:35px;
        height:35px;
    }

    .mini-photo{
        width:36px;
        height:36px;
    }

    .champion-area{
        padding:8px 10px 7px;
    }

    .champion{
        height:108px;
        border-radius:18px;
    }

    .champion-slide{
        padding:9px 42px;
    }

    .champion-photo{
        width:58px;
        height:58px;
        border-radius:17px;
    }

    .champion-info{
        margin-left:10px;
        padding-right:6px;
    }

    .champion-kicker{
        font-size:6.5px;
        padding:3px 6px;
        letter-spacing:.72px;
    }

    .champion-name{
        margin-top:5px;
        font-size:13px;
    }

    .champion-detail{
        margin-top:4px;
        font-size:7.5px;
    }

    .champion-score{
        padding-left:4px;
    }

    .champion-score strong{
        font-size:18px;
    }

    .champion-score span{
        font-size:6px;
    }

    .slider-button{
        width:29px;
        height:29px;
        font-size:18px;
    }

    .profile-area{
        padding-left:10px;
        padding-right:10px;
    }

    .profile-card{
        min-height:66px;
        border-radius:16px;
    }

    .profile-name{
        font-size:14px;
    }

    .scroll-content{
        padding:15px 10px 34px;
    }

    .section-title{
        font-size:19px;
    }

    .section-subtitle{
        font-size:9.5px;
    }

    .category-grid{
        gap:10px;
    }

    .category-card{
        min-height:153px;
        padding:13px;
        border-radius:17px;
    }

    .category-icon{
        width:45px;
        height:45px;
        border-radius:14px;
    }

    .category-name{
        margin-top:11px;
        font-size:12px;
    }

    .category-description{
        margin-top:4px;
        font-size:8.5px;
    }

    .category-action{
        margin-top:8px;
        font-size:7.5px;
        min-height:22px;
    }

    .modal{
        padding:9px;
    }

    .modal-box{
        max-height:89vh;
        border-radius:21px;
        padding:17px;
    }

    .class-card{
        min-height:82px;
        border-radius:15px;
    }

    .subject-card{
        min-height:70px;
        border-radius:14px;
    }
}

@media(max-width:390px){

    .champion{
        height:102px;
    }

    .champion-slide{
        padding-left:37px;
        padding-right:37px;
    }

    .champion-photo{
        width:54px;
        height:54px;
        border-radius:16px;
    }

    .champion-name{
        font-size:12.5px;
    }

    .champion-score strong{
        font-size:17px;
    }

    .category-card{
        min-height:147px;
    }
}

@media(prefers-reduced-motion:reduce){
    *,
    *::before,
    *::after{
        animation-duration:.001ms !important;
        animation-iteration-count:1 !important;
        scroll-behavior:auto !important;
        transition-duration:.001ms !important;
    }
}


/* =========================================================
   TOPPER SLIDER — EXTRA PREMIUM GLOW
   CSS ONLY — NO PHP / JS / FLOW CHANGED
   ========================================================= */

.champion{
    position:relative;
    isolation:isolate;
    overflow:hidden;
    background:
        radial-gradient(circle at 12% 18%,
            rgba(59,130,246,.26) 0%,
            transparent 28%),
        radial-gradient(circle at 88% 8%,
            rgba(168,85,247,.24) 0%,
            transparent 25%),
        radial-gradient(circle at 52% 110%,
            rgba(37,99,235,.22) 0%,
            transparent 38%),
        linear-gradient(122deg,
            #060b18 0%,
            #0b1530 38%,
            #11245a 72%,
            #1747c8 100%);
    border:1px solid rgba(255,255,255,.20);
    box-shadow:
        0 20px 55px rgba(15,23,42,.24),
        0 8px 28px rgba(37,99,235,.20),
        inset 0 1px 0 rgba(255,255,255,.12);
}

/* moving light sweep */
.champion::before{
    width:320px;
    height:320px;
    right:-135px;
    top:-190px;
    background:
        radial-gradient(circle,
            rgba(255,255,255,.19) 0%,
            rgba(96,165,250,.08) 34%,
            transparent 68%);
    animation: topperGlowPulse 4.8s ease-in-out infinite alternate;
    pointer-events:none;
}

.champion::after{
    width:230px;
    height:230px;
    right:12%;
    bottom:-180px;
    background:
        radial-gradient(circle,
            rgba(129,140,248,.18) 0%,
            rgba(255,255,255,.03) 42%,
            transparent 70%);
    animation: topperGlowFloat 6s ease-in-out infinite alternate;
    pointer-events:none;
}

.champion-track{
    position:relative;
    z-index:2;
}

.champion-slide{
    position:absolute;
    z-index:2;
    padding-left:62px;
    padding-right:62px;
}

.champion-slide::before{
    content:"";
    position:absolute;
    left:-35%;
    top:0;
    width:34%;
    height:100%;
    background:
        linear-gradient(
            105deg,
            transparent,
            rgba(255,255,255,.17),
            transparent
        );
    transform:skewX(-18deg);
    animation: topperSweep 5.8s linear infinite;
    pointer-events:none;
}

.champion-photo{
    position:relative;
    z-index:3;
    width:76px;
    height:76px;
    border-radius:23px;
    border:3px solid rgba(255,255,255,.98);
    background:
        linear-gradient(145deg,#dbeafe,#ffffff 52%,#ede9fe);
    box-shadow:
        0 12px 30px rgba(0,0,0,.30),
        0 0 0 4px rgba(255,255,255,.07),
        0 0 24px rgba(96,165,250,.22);
}

.champion-photo::after{
    content:"";
    position:absolute;
    inset:-6px;
    border-radius:27px;
    border:1px solid rgba(147,197,253,.32);
    box-shadow:
        0 0 16px rgba(96,165,250,.28);
    pointer-events:none;
}

.champion-photo img{
    position:relative;
    z-index:1;
    width:100%;
    height:100%;
    object-fit:cover;
    border-radius:19px;
}

.champion-info{
    position:relative;
    z-index:3;
    margin-left:16px;
    min-width:0;
}

.champion-kicker{
    display:inline-flex;
    align-items:center;
    max-width:100%;
    padding:4px 9px;
    border-radius:999px;
    background:rgba(255,255,255,.09);
    border:1px solid rgba(255,255,255,.14);
    box-shadow:
        inset 0 1px 0 rgba(255,255,255,.10),
        0 5px 14px rgba(0,0,0,.10);
    color:#dbeafe;
    letter-spacing:1px;
    font-size:8px;
    text-shadow:0 1px 5px rgba(0,0,0,.25);
}

.champion-name{
    position:relative;
    margin-top:7px;
    font-size:20px;
    line-height:1.05;
    letter-spacing:-.4px;
    text-shadow:
        0 2px 12px rgba(0,0,0,.25),
        0 0 18px rgba(255,255,255,.05);
}

.champion-detail{
    margin-top:5px;
    color:#dbeafe;
    font-size:9px;
    line-height:1.35;
    text-shadow:0 1px 7px rgba(0,0,0,.20);
}

.champion-score{
    position:relative;
    z-index:3;
    padding:8px 4px 7px 13px;
    min-width:72px;
    border-left:1px solid rgba(255,255,255,.12);
}

.champion-score strong{
    font-size:28px;
    line-height:.95;
    letter-spacing:-1.2px;
    color:#ffffff;
    text-shadow:
        0 2px 15px rgba(0,0,0,.30),
        0 0 18px rgba(147,197,253,.22);
}

.champion-score span{
    display:block;
    margin-top:6px;
    color:#bfdbfe;
    font-size:7px;
    letter-spacing:1.1px;
}

/* arrows */
.slider-button{
    z-index:10;
    width:35px;
    height:35px;
    border:1px solid rgba(255,255,255,.23);
    background:rgba(255,255,255,.10);
    box-shadow:
        0 8px 20px rgba(0,0,0,.17),
        inset 0 1px 0 rgba(255,255,255,.13),
        0 0 14px rgba(96,165,250,.08);
    backdrop-filter:blur(10px);
}

.slider-button:hover{
    background:rgba(255,255,255,.19);
    box-shadow:
        0 10px 24px rgba(0,0,0,.20),
        0 0 18px rgba(96,165,250,.14),
        inset 0 1px 0 rgba(255,255,255,.15);
}

.slider-dot{
    box-shadow:0 0 8px rgba(255,255,255,.18);
}

/* subtle premium entrance */
.champion-slide.active .champion-photo{
    animation: topperPhotoIn .55s ease both;
}

.champion-slide.active .champion-name{
    animation: topperTextIn .55s .04s ease both;
}

.champion-slide.active .champion-score{
    animation: topperScoreIn .55s .08s ease both;
}

@keyframes topperPhotoIn{
    from{
        opacity:0;
        transform:translateX(-12px) scale(.94);
    }
    to{
        opacity:1;
        transform:translateX(0) scale(1);
    }
}

@keyframes topperTextIn{
    from{
        opacity:0;
        transform:translateX(10px);
    }
    to{
        opacity:1;
        transform:translateX(0);
    }
}

@keyframes topperScoreIn{
    from{
        opacity:0;
        transform:translateX(10px) scale(.94);
    }
    to{
        opacity:1;
        transform:translateX(0) scale(1);
    }
}

@keyframes topperGlowPulse{
    from{transform:scale(.94) translate3d(0,0,0);opacity:.72}
    to{transform:scale(1.08) translate3d(-8px,7px,0);opacity:1}
}

@keyframes topperGlowFloat{
    from{transform:translate3d(0,0,0) scale(.94);opacity:.55}
    to{transform:translate3d(-16px,-10px,0) scale(1.08);opacity:.9}
}

@keyframes topperSweep{
    0%{left:-38%;opacity:0}
    10%{opacity:1}
    55%{left:110%;opacity:.75}
    100%{left:110%;opacity:0}
}

/* mobile */
@media(max-width:760px){
    .champion{
        height:106px;
        border-radius:18px;
        box-shadow:
            0 16px 38px rgba(15,23,42,.20),
            0 6px 22px rgba(37,99,235,.16),
            inset 0 1px 0 rgba(255,255,255,.11);
    }

    .champion-slide{
        padding:8px 41px;
    }

    .champion-photo{
        width:58px;
        height:58px;
        border-radius:17px;
    }

    .champion-photo img{
        border-radius:13px;
    }

    .champion-info{
        margin-left:10px;
        padding-right:4px;
    }

    .champion-kicker{
        max-width:100%;
        padding:3px 6px;
        font-size:6px;
        letter-spacing:.7px;
        white-space:nowrap;
        overflow:hidden;
        text-overflow:ellipsis;
    }

    .champion-name{
        margin-top:5px;
        font-size:13px;
    }

    .champion-detail{
        margin-top:3px;
        font-size:7px;
    }

    .champion-score{
        min-width:55px;
        padding-left:7px;
    }

    .champion-score strong{
        font-size:18px;
        letter-spacing:-.5px;
    }

    .champion-score span{
        margin-top:3px;
        font-size:5.5px;
        letter-spacing:.7px;
    }

    .slider-button{
        width:29px;
        height:29px;
        font-size:18px;
    }
}

@media(max-width:380px){
    .champion{
        height:100px;
    }

    .champion-slide{
        padding-left:37px;
        padding-right:37px;
    }

    .champion-photo{
        width:53px;
        height:53px;
    }

    .champion-name{
        font-size:12px;
    }

    .champion-detail{
        font-size:6.5px;
    }

    .champion-score strong{
        font-size:16px;
    }
}



/* =========================================================
   PJMC PREMIUM MOBILE REDESIGN — STEP 1
   UI ONLY: existing PHP + game flow + topper API preserved.
========================================================= */
:root{
    --bg:#07153d;
    --bg2:#102d73;
    --glass:rgba(9,25,67,.78);
    --glass2:rgba(255,255,255,.10);
    --gold:#ffd34d;
    --cyan:#42e8ff;
    --pink:#ff4fa3;
    --purple:#8b5cf6;
    --green:#35e58a;
}

html,body{background:linear-gradient(145deg,#04112f 0%,#0a2462 48%,#17104d 100%);}
body{color:#fff;overflow:hidden;}

.locked-top{
    background:rgba(4,16,48,.88);
    border-bottom:1px solid rgba(255,255,255,.09);
    box-shadow:0 10px 35px rgba(0,0,0,.28);
    backdrop-filter:blur(18px);
}
.header{
    height:70px;
    padding:0 20px;
    border-bottom:1px solid rgba(255,255,255,.08);
}
.brand{gap:10px;}
.brand-logo{
    width:44px;height:44px;border-radius:15px;
    background:linear-gradient(135deg,#12cfff,#6247ff 55%,#ff4fa3);
    box-shadow:0 8px 28px rgba(41,205,255,.28);
    font-size:0;
}
.brand-logo::before{content:'🎮';font-size:25px;}
.brand-text{font-size:23px;color:#fff;letter-spacing:-.8px;}
.brand-text span{color:#ffd34d;}
.coins{display:none;}
.mini-photo{width:42px;height:42px;border:2px solid rgba(255,255,255,.55);box-shadow:0 0 0 4px rgba(66,232,255,.08);background:#17357f;color:#fff;}

.champion-area{padding:14px 20px 0;}
.champion{
    height:142px;
    border:1px solid rgba(103,232,255,.35);
    border-radius:26px;
    background:linear-gradient(135deg,rgba(17,52,131,.94),rgba(39,12,91,.92));
    box-shadow:0 18px 45px rgba(0,0,0,.30),inset 0 1px 0 rgba(255,255,255,.13);
    overflow:hidden;
}
.champion::before{
    content:'';position:absolute;inset:auto auto -70px -40px;width:170px;height:170px;border-radius:50%;
    background:rgba(66,232,255,.16);filter:blur(8px);
}
.champion::after{
    content:'🏆';position:absolute;right:18px;top:8px;font-size:33px;opacity:.18;transform:rotate(12deg);
}
.champion-slide{padding:14px 48px;gap:12px;}
.champion-photo{width:68px;height:68px;border-radius:22px;border:2px solid rgba(255,211,77,.75);background:linear-gradient(135deg,#183f9a,#7c3aed);box-shadow:0 8px 22px rgba(0,0,0,.25);}
.champion-photo img{border-radius:18px;}
.champion-kicker{background:linear-gradient(90deg,#ffd34d,#fff0a5);color:#352300;border:0;border-radius:999px;font-size:7px;padding:4px 8px;}
.champion-name{font-size:17px;color:#fff;margin-top:6px;}
.champion-detail{font-size:8px;color:#bdefff;}
.champion-score strong{font-size:25px;color:#ffd34d;text-shadow:0 3px 18px rgba(255,211,77,.3);}
.champion-score span{color:#bdefff;}
.slider-button{width:31px;height:31px;background:rgba(255,255,255,.10);border:1px solid rgba(255,255,255,.18);}
.slider-dots{bottom:7px;}
.slider-dot{background:rgba(255,255,255,.25);}
.slider-dot.active{background:#ffd34d;}

.profile-area{padding:14px 20px 0;}
.profile-card{display:none;}
.hero-card{
    position:relative;min-height:170px;overflow:hidden;border-radius:28px;padding:22px;
    background:linear-gradient(120deg,#173d91 0%,#17348a 42%,#4b187e 100%);
    border:1px solid rgba(114,231,255,.35);
    box-shadow:0 18px 45px rgba(0,0,0,.28),inset 0 1px 0 rgba(255,255,255,.13);
}
.hero-card::before{content:'';position:absolute;width:190px;height:190px;border-radius:50%;right:-70px;top:-80px;background:rgba(66,232,255,.16);}
.hero-card::after{content:'🏆';position:absolute;right:20px;bottom:-6px;font-size:92px;opacity:.22;filter:drop-shadow(0 10px 20px rgba(0,0,0,.3));}
.hero-eyebrow{font-size:10px;font-weight:900;color:#8deeff;text-transform:uppercase;letter-spacing:1.8px;}
.hero-name{margin-top:5px;font-size:27px;font-weight:950;color:#fff;letter-spacing:-1px;}
.hero-name span{color:#ffd34d;}
.hero-quote{margin-top:10px;max-width:74%;font-size:12px;line-height:1.5;color:#e8f7ff;}
.hero-pill{display:inline-flex;margin-top:14px;padding:7px 11px;border-radius:999px;background:rgba(255,255,255,.10);border:1px solid rgba(255,255,255,.13);font-size:8px;font-weight:900;color:#fff;}
.hero-mascot{position:absolute;right:35px;bottom:14px;font-size:62px;filter:drop-shadow(0 8px 12px rgba(0,0,0,.3));}

.scroll-content{padding:18px 20px 45px;background:transparent;}
.section-title{font-size:25px;color:#fff;letter-spacing:-.8px;}
.section-subtitle{color:#a9c7ee;font-size:10px;}
.game-toolbar{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-top:14px;}
.game-search{flex:1;height:40px;border-radius:14px;border:1px solid rgba(255,255,255,.15);background:rgba(255,255,255,.08);color:#fff;outline:0;padding:0 14px;font-size:11px;box-shadow:inset 0 1px 0 rgba(255,255,255,.08);}
.game-search::placeholder{color:#9eb8df;}
.game-search:focus{border-color:#42e8ff;box-shadow:0 0 0 3px rgba(66,232,255,.08);}

.category-grid{margin-top:14px;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;}
.category-card{
    min-height:145px;padding:15px;border:1px solid rgba(255,255,255,.16);border-radius:22px;
    background:linear-gradient(145deg,rgba(255,255,255,.13),rgba(255,255,255,.045));
    box-shadow:0 12px 30px rgba(0,0,0,.22),inset 0 1px 0 rgba(255,255,255,.08);
    color:#fff;
}
.category-card::before{width:130px;height:130px;right:-55px;bottom:-55px;background:rgba(255,255,255,.07);}
.category-card:hover{transform:translateY(-3px);border-color:rgba(255,255,255,.32);box-shadow:0 18px 38px rgba(0,0,0,.28);}
.category-icon{width:52px;height:52px;border-radius:18px;background:linear-gradient(135deg,#08d5ff,#3157ff);box-shadow:0 10px 24px rgba(49,87,255,.28);font-size:20px;}
.category-name{margin-top:13px;font-size:15px;color:#fff;}
.category-description{margin-top:4px;color:#b7cbea;font-size:9px;}
.category-action{margin-top:10px;color:#ffd34d;font-size:8px;letter-spacing:.7px;}
.category-action{display:none !important;}
.category-icon{display:none !important;}
.category-card:nth-child(2) .category-icon{background:linear-gradient(135deg,#00d7ff,#1672ff);}
.category-card:nth-child(3) .category-icon{background:linear-gradient(135deg,#35e58a,#009f77);}
.category-card:nth-child(4) .category-icon{background:linear-gradient(135deg,#b05cff,#6030ff);}
.category-card:nth-child(5) .category-icon{background:linear-gradient(135deg,#ff4fa3,#8f2cff);}
.category-card:nth-child(6) .category-icon{background:linear-gradient(135deg,#20d8dd,#087cae);}
.category-card:nth-child(7) .category-icon{background:linear-gradient(135deg,#ffd34d,#ff8a24);}
.category-card:nth-child(8) .category-icon{background:linear-gradient(135deg,#5c9cff,#3452ff);}
.category-card:nth-child(9) .category-icon{background:linear-gradient(135deg,#ff6a4d,#d91f54);}
.category-card:nth-child(10) .category-icon{background:linear-gradient(135deg,#9b5cff,#4d2dff);}
.category-card:nth-child(11) .category-icon{background:linear-gradient(135deg,#35e58a,#09a55d);}

.pjmc-bottom-nav{display:none;}

@media(min-width:761px){
    .header{height:76px;padding:0 34px;}
    .brand-text{font-size:25px;}
    .champion-area{padding:18px 34px 0;}
    .profile-area{padding:18px 34px 0;}
    .hero-card{min-height:190px;padding:28px;}
    .hero-name{font-size:32px;}
    .scroll-content{padding:24px 34px 60px;}
    .category-grid{grid-template-columns:repeat(4,minmax(0,1fr));gap:15px;}
    .category-card{min-height:175px;}
}

@media(max-width:760px){
    .pjmc-bottom-nav{
        position:fixed;display:grid;grid-template-columns:repeat(5,1fr);left:10px;right:10px;bottom:10px;height:70px;z-index:450;
        border-radius:24px;background:rgba(5,19,58,.94);border:1px solid rgba(120,220,255,.20);backdrop-filter:blur(18px);box-shadow:0 16px 45px rgba(0,0,0,.38);
        padding:7px 4px;
    }
    .pjmc-bottom-nav button{border:0;background:transparent;color:#8fa9d2;font-size:8px;font-weight:900;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;border-radius:17px;}
    .pjmc-bottom-nav button:first-child{background:linear-gradient(135deg,#087dff,#663cff);color:#fff;box-shadow:0 7px 20px rgba(45,102,255,.32);}
    .pjmc-bottom-nav .nav-icon{font-size:20px;line-height:1;}
    .scroll-content{padding-bottom:100px;}
}

@media(max-width:380px){
    .header{padding:0 12px;height:64px;}
    .brand-logo{width:39px;height:39px;}
    .brand-text{font-size:18px;}
    .champion-area,.profile-area{padding-left:12px;padding-right:12px;}
    .champion{height:135px;}
    .champion-slide{padding-left:39px;padding-right:39px;}
    .hero-card{min-height:158px;padding:17px;}
    .hero-name{font-size:22px;}
    .hero-quote{font-size:10px;}
    .hero-mascot{right:22px;font-size:50px;}
    .scroll-content{padding-left:12px;padding-right:12px;}
    .section-title{font-size:22px;}
    .category-grid{gap:9px;}
    .category-card{min-height:132px;padding:12px;border-radius:19px;}
    .category-icon{width:45px;height:45px;border-radius:15px;}
    .category-name{font-size:13px;margin-top:10px;}
    .category-description{font-size:8px;}
}


/* =========================================================
   STEP 2 — FIXED HEADER + NORMAL PAGE SCROLL
========================================================= */
html, body {
    min-height:100%;
    height:auto;
    overflow-x:hidden;
    overflow-y:auto;
}
body {
    overflow-y:auto !important;
}
.app {
    height:auto;
    min-height:100vh;
    display:block;
}
.locked-top {
    position:relative;
    padding-top:70px;
}
.header {
    position:fixed !important;
    top:0;
    left:0;
    right:0;
    width:100%;
    z-index:1000 !important;
    background:rgba(4,16,48,.94);
    backdrop-filter:blur(18px);
    -webkit-backdrop-filter:blur(18px);
}
.scroll-content {
    overflow:visible !important;
    min-height:auto;
    flex:none;
}
@media(max-width:760px){
    .locked-top { padding-top:64px; }
    .header { height:64px; }
}
@media(max-width:380px){
    .locked-top { padding-top:64px; }
    .header { height:64px; }
}


/* STEP 2 FINAL — HEADER TRULY LOCKED, PAGE SCROLLS */
html {
    height:auto !important;
    min-height:100%;
    overflow-x:hidden !important;
    overflow-y:auto !important;
}
body {
    height:auto !important;
    min-height:100vh !important;
    margin:0 !important;
    overflow-x:hidden !important;
    overflow-y:auto !important;
    position:relative !important;
}
.app {
    height:auto !important;
    min-height:100vh !important;
    overflow:visible !important;
}
.locked-top {
    position:relative !important;
    padding-top:70px !important;
}
.header {
    position:fixed !important;
    top:0 !important;
    left:0 !important;
    right:0 !important;
    width:100% !important;
    height:70px !important;
    margin:0 !important;
    z-index:99999 !important;
    transform:none !important;
}
.scroll-content {
    height:auto !important;
    max-height:none !important;
    overflow:visible !important;
}
@media (max-width:760px){
    .locked-top { padding-top:64px !important; }
    .header { height:64px !important; }
}
@media (max-width:380px){
    .locked-top { padding-top:64px !important; }
    .header { height:64px !important; }
}


/* =========================================================
   STEP 1 — TRUE FIXED HEADER
   Header is outside the filtered/scrolling content.
========================================================= */
html, body {
    margin: 0 !important;
    min-height: 100% !important;
    overflow-x: hidden !important;
    overflow-y: auto !important;
}
body {
    position: relative !important;
}
.header {
    position: fixed !important;
    top: 0 !important;
    left: 0 !important;
    right: 0 !important;
    width: 100% !important;
    height: 70px !important;
    margin: 0 !important;
    z-index: 999999 !important;
    transform: none !important;
}
.app {
    min-height: 100vh !important;
    height: auto !important;
    overflow: visible !important;
    padding-top: 70px !important;
}
.locked-top {
    padding-top: 0 !important;
    overflow: visible !important;
}
.scroll-content {
    height: auto !important;
    max-height: none !important;
    overflow: visible !important;
}
@media (max-width:760px){
    .header { height: 64px !important; }
    .app { padding-top: 64px !important; }
}
@media (max-width:380px){
    .header { height: 64px !important; }
    .app { padding-top: 64px !important; }
}

/* =========================================================
   IMAGE BACKGROUNDS — STEP 3
   Images are stored in games/images/
========================================================= */
.header{
    background-image:
        linear-gradient(90deg,rgba(4,16,48,.90),rgba(7,35,92,.70),rgba(20,10,70,.88)),
        url('images/header.jpg') !important;
    background-size:cover !important;
    background-position:center !important;
    background-repeat:no-repeat !important;
}
.champion{
    background-image:
        linear-gradient(90deg,rgba(8,28,82,.88),rgba(22,19,80,.68)),
        url('images/champion.jpg') !important;
    background-size:cover !important;
    background-position:center !important;
    background-repeat:no-repeat !important;
}
.category-card{
    position:relative !important;
    overflow:hidden !important;
    background-size:cover !important;
    background-position:center !important;
    background-repeat:no-repeat !important;
}
.category-card::after{
    content:'' !important;
    position:absolute !important;
    inset:0 !important;
    z-index:0 !important;
    pointer-events:none !important;
    background:linear-gradient(90deg,rgba(5,15,45,.90) 0%,rgba(5,15,45,.58) 48%,rgba(5,15,45,.28) 100%) !important;
}
.category-card > *{
    position:relative !important;
    z-index:2 !important;
}
.category-card:nth-child(1){background-image:url('images/bihar-board.jpg') !important;}
.category-card:nth-child(2){background-image:url('images/cbse.jpg') !important;}
.category-card:nth-child(3){background-image:url('images/kv.jpg') !important;}
.category-card:nth-child(4){background-image:url('images/navodaya.jpg') !important;}
.category-card:nth-child(5){background-image:url('images/sainik.jpg') !important;}
.category-card:nth-child(6){background-image:url('images/nmms.jpg') !important;}
.category-card:nth-child(7){background-image:url('images/bihar-gk.jpg') !important;}
.category-card:nth-child(8){background-image:url('images/general.jpg') !important;}
.category-card:nth-child(9){background-image:url('images/speed-math.jpg') !important;}
.category-card:nth-child(10){background-image:url('images/science.jpg') !important;}
.category-card:nth-child(11){background-image:url('images/mind-games.jpg') !important;}

/* FINAL CARD IMAGE FIT — clean image-only card artwork, no letter/icon */
.category-card{
    background-size:100% 100% !important;
    background-position:center center !important;
    background-repeat:no-repeat !important;
}
.category-card::before{display:none !important;}
.category-card::after{
    background:linear-gradient(90deg,rgba(4,13,42,.78) 0%,rgba(4,13,42,.40) 55%,rgba(4,13,42,.18) 100%) !important;
}


/* PURE IMAGE-ONLY GAME CARDS */
.category-card > .category-name,
.category-card > .category-description,
.category-card > .category-action,
.category-card > .category-icon {
    display:none !important;
}
.category-card::before,
.category-card::after {
    display:none !important;
    content:none !important;
}
.category-card {
    padding:0 !important;
    background-size:100% 100% !important;
    background-position:center center !important;
    background-repeat:no-repeat !important;
}


/* =========================================================
   PREMIUM CLASS + SUBJECT SELECTION — CSS ONLY
   -------------------------------------------------------
   Visual upgrade only. No PHP, no JavaScript, no flow,
   no history, no parameter and no API change.
   Existing markup and onclick handlers are untouched:
       selectClass(...)   selectSubject(...)
========================================================= */

/* ---------- Modal shell (Class + Subject popups) ---------- */

.modal{
    background:rgba(2,8,26,.76) !important;
    backdrop-filter:blur(14px);
    -webkit-backdrop-filter:blur(14px);
}

.modal-box{
    border-radius:28px !important;
    border:1px solid rgba(120,220,255,.24) !important;
    background:
        radial-gradient(circle at 10% -5%,rgba(66,232,255,.18),transparent 36%),
        radial-gradient(circle at 95% 4%,rgba(168,85,247,.20),transparent 34%),
        linear-gradient(152deg,#0a1c4a 0%,#0a1436 52%,#1a0f47 100%) !important;
    box-shadow:
        0 38px 95px rgba(0,0,0,.55),
        0 12px 32px rgba(37,99,235,.18),
        inset 0 1px 0 rgba(255,255,255,.10) !important;
    color:#ffffff;
}

.modal-header{
    padding-bottom:14px;
    border-bottom:1px solid rgba(255,255,255,.08);
}

.modal-title{
    color:#ffffff;
    letter-spacing:-.5px;
}

.modal-subtitle{
    color:#9fc0e8;
    font-size:10px;
    letter-spacing:.3px;
}

.close-button{
    background:rgba(255,255,255,.10);
    color:#e8f4ff;
    border:1px solid rgba(255,255,255,.18);
    box-shadow:0 6px 16px rgba(0,0,0,.28);
    transition:
        transform .2s ease,
        background .2s ease;
}

.close-button:hover{
    background:rgba(255,255,255,.20);
    transform:rotate(90deg) scale(1.06);
}

.close-button:active{
    transform:rotate(90deg) scale(.92);
}


/* =========================================================
   PREMIUM CLASS CARDS
========================================================= */

.class-grid{
    margin-top:18px;
    grid-template-columns:repeat(5,minmax(0,1fr));
    gap:12px;
}

.class-card{
    position:relative;
    overflow:hidden;
    min-height:122px;
    padding:14px 8px;
    border-radius:22px;
    border:1px solid rgba(255,255,255,.15);
    background:
        linear-gradient(160deg,
            rgba(255,255,255,.15),
            rgba(255,255,255,.04));
    box-shadow:
        0 14px 30px rgba(0,0,0,.30),
        inset 0 1px 0 rgba(255,255,255,.12);
    transition:
        transform .24s cubic-bezier(.2,.8,.2,1),
        box-shadow .24s ease,
        border-color .24s ease,
        background .24s ease;
}

.class-card::before{
    content:"";
    position:absolute;
    width:125px;
    height:125px;
    right:-54px;
    top:-60px;
    border-radius:50%;
    background:rgba(255,255,255,.09);
    transition:transform .4s ease;
    pointer-events:none;
}

.class-card::after{
    position:absolute;
    left:11px;
    bottom:9px;
    font-size:15px;
    opacity:.38;
    filter:drop-shadow(0 4px 8px rgba(0,0,0,.35));
    pointer-events:none;
}

.class-card:nth-child(1)::after{content:'📘';}
.class-card:nth-child(2)::after{content:'📗';}
.class-card:nth-child(3)::after{content:'📙';}
.class-card:nth-child(4)::after{content:'📐';}
.class-card:nth-child(5)::after{content:'🎓';}

.class-card:hover{
    transform:translateY(-6px);
    border-color:rgba(120,220,255,.45);
    background:
        linear-gradient(160deg,
            rgba(255,255,255,.22),
            rgba(255,255,255,.06));
    box-shadow:
        0 22px 46px rgba(0,0,0,.38),
        0 0 24px rgba(66,232,255,.14),
        inset 0 1px 0 rgba(255,255,255,.16);
}

.class-card:hover::before{
    transform:scale(1.3);
}

.class-card:active{
    transform:translateY(-1px) scale(.95);
    box-shadow:
        0 10px 22px rgba(0,0,0,.30),
        inset 0 1px 0 rgba(255,255,255,.12);
}

.class-number{
    position:relative;
    z-index:2;
    width:58px;
    height:58px;
    border-radius:19px;
    font-size:24px;
    color:#ffffff;
    border:1px solid rgba(255,255,255,.20);
    background:linear-gradient(135deg,#08d5ff,#3157ff);
    box-shadow:
        0 12px 24px rgba(0,0,0,.32),
        inset 0 1px 0 rgba(255,255,255,.24);
    letter-spacing:-.5px;
}

.class-card:nth-child(1) .class-number{
    background:linear-gradient(135deg,#24d6ff,#1f5bff);
}

.class-card:nth-child(2) .class-number{
    background:linear-gradient(135deg,#35e58a,#059f77);
}

.class-card:nth-child(3) .class-number{
    background:linear-gradient(135deg,#ffd34d,#ff8a24);
}

.class-card:nth-child(4) .class-number{
    background:linear-gradient(135deg,#b05cff,#5f2dff);
}

.class-card:nth-child(5) .class-number{
    background:linear-gradient(135deg,#ff6fae,#d91f7a);
}

.class-text{
    position:relative;
    z-index:2;
    margin-top:10px;
    color:#d6e8ff;
    font-size:8.5px;
    font-weight:950;
    letter-spacing:1.2px;
}


/* =========================================================
   PREMIUM SUBJECT CARDS
========================================================= */

.subject-grid{
    margin-top:18px;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:12px;
}

.subject-card{
    position:relative;
    overflow:hidden;
    min-height:82px;
    padding:14px;
    border-radius:20px;
    border:1px solid rgba(255,255,255,.15);
    background:
        linear-gradient(150deg,
            rgba(255,255,255,.15),
            rgba(255,255,255,.04));
    box-shadow:
        0 14px 30px rgba(0,0,0,.28),
        inset 0 1px 0 rgba(255,255,255,.12);
    transition:
        transform .24s cubic-bezier(.2,.8,.2,1),
        box-shadow .24s ease,
        border-color .24s ease,
        background .24s ease;
}

.subject-card::before{
    content:"";
    position:absolute;
    width:120px;
    height:120px;
    right:-58px;
    bottom:-62px;
    border-radius:50%;
    background:rgba(255,255,255,.08);
    transition:transform .4s ease;
    pointer-events:none;
}

.subject-card:hover{
    transform:translateY(-5px);
    border-color:rgba(120,220,255,.45);
    background:
        linear-gradient(150deg,
            rgba(255,255,255,.22),
            rgba(255,255,255,.06));
    box-shadow:
        0 20px 42px rgba(0,0,0,.36),
        0 0 22px rgba(66,232,255,.12),
        inset 0 1px 0 rgba(255,255,255,.16);
}

.subject-card:hover::before{
    transform:scale(1.3);
}

.subject-card:active{
    transform:translateY(-1px) scale(.97);
    box-shadow:
        0 10px 20px rgba(0,0,0,.28),
        inset 0 1px 0 rgba(255,255,255,.12);
}

/*
 * The existing single-letter icon text is kept in the HTML
 * (PHP untouched) and only visually replaced by a premium
 * subject symbol.
 */
.subject-icon{
    position:relative;
    z-index:2;
    width:46px;
    height:46px;
    border-radius:15px;
    font-size:0 !important;
    color:#ffffff;
    border:1px solid rgba(255,255,255,.20);
    background:linear-gradient(135deg,#08d5ff,#3157ff);
    box-shadow:
        0 11px 22px rgba(0,0,0,.30),
        inset 0 1px 0 rgba(255,255,255,.22);
}

.subject-icon::before{
    font-size:21px;
    line-height:1;
    filter:drop-shadow(0 3px 6px rgba(0,0,0,.30));
}

.subject-card:nth-child(1) .subject-icon{
    background:linear-gradient(135deg,#24d6ff,#1f5bff);
}
.subject-card:nth-child(1) .subject-icon::before{content:'🔢';}

.subject-card:nth-child(2) .subject-icon{
    background:linear-gradient(135deg,#35e58a,#059f77);
}
.subject-card:nth-child(2) .subject-icon::before{content:'🔬';}

.subject-card:nth-child(3) .subject-icon{
    background:linear-gradient(135deg,#ffb457,#f0662b);
}
.subject-card:nth-child(3) .subject-icon::before{content:'📖';}

.subject-card:nth-child(4) .subject-icon{
    background:linear-gradient(135deg,#7aa8ff,#3452ff);
}
.subject-card:nth-child(4) .subject-icon::before{content:'🔤';}

.subject-card:nth-child(5) .subject-icon{
    background:linear-gradient(135deg,#ff6fae,#c71f74);
}
.subject-card:nth-child(5) .subject-icon::before{content:'✍️';}

.subject-card:nth-child(6) .subject-icon{
    background:linear-gradient(135deg,#20d8dd,#0672a6);
}
.subject-card:nth-child(6) .subject-icon::before{content:'🌍';}

.subject-card:nth-child(7) .subject-icon{
    background:linear-gradient(135deg,#b05cff,#5f2dff);
}
.subject-card:nth-child(7) .subject-icon::before{content:'🕉️';}

.subject-name{
    position:relative;
    z-index:2;
    color:#ffffff;
    font-size:13px;
    font-weight:950;
    letter-spacing:-.2px;
}


/* =========================================================
   RESPONSIVE — CLASS + SUBJECT
========================================================= */

@media(max-width:760px){

    .modal-box{
        padding:18px !important;
        border-radius:24px !important;
    }

    .class-grid{
        grid-template-columns:repeat(3,minmax(0,1fr));
        gap:10px;
    }

    .class-card{
        min-height:108px;
        border-radius:19px;
    }

    .class-number{
        width:50px;
        height:50px;
        border-radius:17px;
        font-size:21px;
    }

    .class-text{
        margin-top:8px;
        font-size:8px;
    }

    .subject-grid{
        grid-template-columns:repeat(2,minmax(0,1fr));
        gap:10px;
    }

    .subject-card{
        min-height:76px;
        padding:12px;
        border-radius:18px;
        gap:10px;
    }

    .subject-icon{
        width:42px;
        height:42px;
        border-radius:14px;
    }

    .subject-icon::before{
        font-size:19px;
    }

    .subject-name{
        font-size:12px;
    }
}

@media(max-width:430px){

    .class-grid{
        grid-template-columns:repeat(3,minmax(0,1fr));
        gap:9px;
    }

    .class-card{
        min-height:98px;
        padding:11px 6px;
    }

    .class-number{
        width:45px;
        height:45px;
        border-radius:15px;
        font-size:19px;
    }

    .class-card::after{
        font-size:13px;
        left:9px;
        bottom:7px;
    }

    .subject-grid{
        grid-template-columns:1fr;
        gap:9px;
    }

    .subject-card{
        min-height:68px;
    }
}

@media(max-width:340px){

    .class-grid{
        grid-template-columns:repeat(2,minmax(0,1fr));
    }
}

</style>

</head>


<body>


<!-- =======================================================
     FIXED HEADER
======================================================= -->

<header class="header">


    <div class="brand">


        <div class="brand-logo">
            P
        </div>


        <div class="brand-text">
            PJMC <span>Games</span>
        </div>


    </div>


    <div class="header-right">


        <div class="coins">
            Coins&nbsp; 0
        </div>


        <div class="mini-photo">

<?php if ($photoUrl !== ''): ?>

            <img
                src="<?php
                    echo htmlspecialchars(
                        $photoUrl,
                        ENT_QUOTES,
                        'UTF-8'
                    );
                ?>"
                alt="Student"
            >

<?php else: ?>

            <?php
            echo htmlspecialchars(
                $studentInitial,
                ENT_QUOTES,
                'UTF-8'
            );
            ?>

<?php endif; ?>

        </div>


    </div>


</header>


<div class="app">

<!-- =======================================================
     LOCKED TOP CONTENT
======================================================= -->

<div class="locked-top">

<!-- =======================================================
     TOPPER SLIDER
======================================================= -->

<div class="champion-area">


<div class="champion">


<button
    type="button"
    class="slider-button slider-prev"
    onclick="previousChampion()"
>
    ‹
</button>


<div
    class="champion-track"
    id="championTrack"
>

    <!-- Topper cards are created only after real API/database results. -->

    </div>


<button
    type="button"
    class="slider-button slider-next"
    onclick="nextChampion()"
>
    ›
</button>


<div
    class="slider-dots"
    id="sliderDots"
></div>


</div>

</div>



<!-- =======================================================
     PREMIUM WELCOME HERO
======================================================= -->

<div class="profile-area">
    <div class="hero-card">
        <div class="hero-eyebrow">PJMC GAMES • STUDENT ZONE</div>
        <div class="hero-name">Hello, <span><?php echo htmlspecialchars($studentName, ENT_QUOTES, 'UTF-8'); ?></span> 👋</div>
        <div class="hero-quote">Keep playing, keep learning. <strong>“Discipline today leads to success tomorrow.”</strong></div>
        <div class="hero-mascot">🧑‍🎓</div>
    </div>
</div>


<!-- =======================================================
     ONLY THIS PART SCROLLS
======================================================= -->

<main class="scroll-content">


<div class="section-title">
    Choose Your Game
</div>


<div class="section-subtitle">
    Select a category and start your challenge
</div>

<div class="game-toolbar">
    <input
        type="search"
        id="gameSearch"
        class="game-search"
        placeholder="🔎  Search games..."
        autocomplete="off"
    >
</div>

<div class="category-grid">


<?php foreach ($categories as $category): ?>


<div
    class="category-card"
    data-category-name="<?php echo htmlspecialchars(strtolower($category['name'].' '.$category['sub']), ENT_QUOTES, 'UTF-8'); ?>"
    onclick="selectCategory(
        '<?php
            echo htmlspecialchars(
                $category['id'],
                ENT_QUOTES,
                'UTF-8'
            );
        ?>',
        '<?php
            echo htmlspecialchars(
                $category['name'],
                ENT_QUOTES,
                'UTF-8'
            );
        ?>',
        <?php
            echo $category['class']
                ? 'true'
                : 'false';
        ?>
    )"
>


<div class="category-name">

    <?php
    echo htmlspecialchars(
        $category['name'],
        ENT_QUOTES,
        'UTF-8'
    );
    ?>

</div>


<div class="category-description">

    <?php
    echo htmlspecialchars(
        $category['sub'],
        ENT_QUOTES,
        'UTF-8'
    );
    ?>

</div>


<div class="category-action">

<?php if ($category['class']): ?>

    SELECT CLASS →

<?php else: ?>

    PLAY NOW →

<?php endif; ?>

</div>


</div>


<?php endforeach; ?>


</div>


</main>


</div>



<!-- MOBILE BOTTOM NAVIGATION -->
<div class="pjmc-bottom-nav" aria-label="Mobile navigation">
    <button type="button"><span class="nav-icon">⌂</span>Home</button>
    <button type="button"><span class="nav-icon">♙</span>My Profile</button>
    <button type="button"><span class="nav-icon">▥</span>My Results</button>
    <button type="button"><span class="nav-icon">🏆</span>Leaderboard</button>
    <button type="button"><span class="nav-icon">?</span>Help</button>
</div>

<!-- =======================================================
     CLASS MODAL
======================================================= -->

<div
    class="modal"
    id="classModal"
    onclick="outsideClose(event,'classModal')"
>


<div class="modal-box">


<div class="modal-header">


<div>

    <div
        class="modal-title"
        id="classModalTitle"
    >
        Select Class
    </div>

    <div class="modal-subtitle">
        Choose your class to continue
    </div>

</div>


<button
    type="button"
    class="close-button"
    onclick="closeModal('classModal')"
>
    ×
</button>


</div>


<div class="class-grid">


<?php foreach ($classes as $class): ?>


<div
    class="class-card"
    onclick="selectClass(
        <?php echo $class; ?>
    )"
>


<div class="class-number">

    <?php echo $class; ?>

</div>


<div class="class-text">
    CLASS <?php echo $class; ?>
</div>


</div>


<?php endforeach; ?>


</div>


</div>

</div>



<!-- =======================================================
     SUBJECT MODAL
======================================================= -->

<div
    class="modal"
    id="subjectModal"
    onclick="outsideClose(event,'subjectModal')"
>


<div class="modal-box">


<div class="modal-header">


<div>

    <div
        class="modal-title"
        id="subjectModalTitle"
    >
        Select Subject
    </div>

    <div class="modal-subtitle">
        Choose a subject to continue
    </div>

</div>


<button
    type="button"
    class="close-button"
    onclick="closeModal('subjectModal')"
>
    ×
</button>


</div>


<div class="subject-grid">


<?php foreach ($subjects as $subject): ?>


<div
    class="subject-card"
    onclick="selectSubject(
        '<?php
            echo htmlspecialchars(
                $subject['id'],
                ENT_QUOTES,
                'UTF-8'
            );
        ?>',
        '<?php
            echo htmlspecialchars(
                $subject['name'],
                ENT_QUOTES,
                'UTF-8'
            );
        ?>'
    )"
>


<div class="subject-icon">

    <?php
    echo htmlspecialchars(
        $subject['icon'],
        ENT_QUOTES,
        'UTF-8'
    );
    ?>

</div>


<div class="subject-name">

    <?php
    echo htmlspecialchars(
        $subject['name'],
        ENT_QUOTES,
        'UTF-8'
    );
    ?>

</div>


</div>


<?php endforeach; ?>


</div>


</div>

</div>



<!-- =======================================================
     START GAME MODAL
======================================================= -->

<div
    class="modal"
    id="startModal"
    onclick="outsideClose(event,'startModal')"
>


<div class="modal-box">


<div class="start-screen">


<div
    class="start-icon"
    id="startIcon"
>
    G
</div>


<div
    class="start-title"
    id="startTitle"
>
    Game Start
</div>


<div
    class="start-details"
    id="startDetails"
>
    Get ready for the challenge
</div>


<button
    type="button"
    class="start-button"
    onclick="startGame()"
>
    START GAME
</button>


</div>


</div>

</div>



<script>

/* =========================================================
   VARIABLES
========================================================= */

let selectedCategory = '';

let selectedCategoryName = '';

let selectedClass = '';

let selectedSubject = '';


/* =========================================================
   TOPPER DATA
========================================================= */

/*
 * Bihar Board + Class 6-10
 * CBSE + Class 6-10
 * Other categories
 */

const championGames = [
    { key:'overall', label:'Overall Champion', game:'Overall Champion', detail:'All Games • Highest Performance' },
    { key:'kv', label:'KV Champion', game:'KV', detail:'Kendriya Vidyalaya' },
    { key:'navodaya', label:'Navodaya Champion', game:'Navodaya', detail:'JNV Challenge' },
    { key:'sainik', label:'Sainik School Champion', game:'Sainik School', detail:'Sainik School Challenge' },
    { key:'nmms', label:'NMMS Champion', game:'NMMS', detail:'Scholarship Challenge' },
    { key:'bihar_gk', label:'Bihar GK Champion', game:'Bihar GK', detail:'Know Bihar' },
    { key:'general', label:'General Champion', game:'General', detail:'General Knowledge' },
    { key:'speed_math', label:'Speed Math Champion', game:'Speed Math', detail:'Fast Mathematics' },
    { key:'science', label:'Science Champion', game:'Science Challenge', detail:'Science Challenge' },
    { key:'mind_games', label:'Mind Games Champion', game:'Mind Games', detail:'Think & Solve' }
];

const topperSubjects = [
    {id:'mathematics',name:'Mathematics'},
    {id:'science',name:'Science'},
    {id:'hindi',name:'Hindi'},
    {id:'english',name:'English'},
    {id:'maithili',name:'Maithili'},
    {id:'social_science',name:'Social Science'},
    {id:'sanskrit',name:'Sanskrit'}
];

const topperBoards = [
    {id:'bihar_board',name:'Bihar Board'},
    {id:'cbse',name:'CBSE'}
];

/* =========================================================
   CHAMPION SLIDER
========================================================= */

let championIndex = 0;

let championSlides = [];

let championTimer = null;


/* =========================================================
   CREATE CHAMPION SLIDES
========================================================= */

function createChampionSlides(){
    const track = document.getElementById('championTrack');
    if(!track) return;

    // Absolutely empty at first. No placeholder topper card.
    track.innerHTML = '';
    championSlides = [];
    createDots();
}

function addChampionSlide(item, data){
    const track = document.getElementById('championTrack');
    if(!track || !data || !data.success || !data.student_name) return;

    const slide = document.createElement('div');
    slide.className = 'champion-slide';
    slide.dataset.game = item.game || '';

    const photo = data.student_photo
        ? `<img src="${escapeHtml(data.student_photo)}" alt="Student" onerror="this.style.display='none'">`
        : `<span>${escapeHtml((data.student_name || 'S').trim().charAt(0).toUpperCase())}</span>`;

    const title = item.label || 'Champion';
    const detail = item.detail || '';
    const score = data.score ?? '—';
    const percent = data.percentage !== undefined && data.percentage !== null
        ? ` • ${escapeHtml(String(data.percentage))}%`
        : '';

    slide.innerHTML = `
        <div class="champion-photo">${photo}</div>
        <div class="champion-info">
            <div class="champion-kicker">${escapeHtml(title)}</div>
            <div class="champion-name">${escapeHtml(data.student_name)}</div>
            <div class="champion-detail">${escapeHtml(detail)}${percent}</div>
        </div>
        <div class="champion-score">
            <strong>${escapeHtml(String(score))}</strong>
            <span>Score</span>
        </div>
    `;

    track.appendChild(slide);
    championSlides.push(slide);
}

function addSubjectTopper(item, data){
    const subjectName = item.subjectName || item.subject || 'Subject';
    addChampionSlide({
        label: `${item.boardName} • Class ${item.classNo} • ${subjectName}`,
        game: subjectName,
        detail: `${item.boardName} • Class ${item.classNo} • ${subjectName}`
    }, data);
}

/* =========================================================
   DOTS
========================================================= */

function createDots(){

    const dots =
        document.getElementById(
            'sliderDots'
        );

    dots.innerHTML = '';


    championSlides.forEach(
        function(slide,index){

            const dot =
                document.createElement(
                    'span'
                );

            dot.className =
                'slider-dot' +
                (
                    index === 0
                    ? ' active'
                    : ''
                );

            dot.onclick =
                function(){

                    showChampion(index);

                };

            dots.appendChild(dot);

        }
    );

}


/* =========================================================
   SHOW CHAMPION
========================================================= */

function showChampion(index){

    if(!championSlides.length){
        return;
    }


    if(index < 0){

        index =
            championSlides.length - 1;

    }


    if(
        index >=
        championSlides.length
    ){

        index = 0;

    }


    championIndex = index;


    championSlides.forEach(
        function(slide,i){

            slide.classList.toggle(
                'active',
                i === championIndex
            );

        }
    );


    document
        .querySelectorAll(
            '.slider-dot'
        )
        .forEach(
            function(dot,i){

                dot.classList.toggle(
                    'active',
                    i === championIndex
                );

            }
        );

}


function nextChampion(){

    showChampion(
        championIndex + 1
    );

}


function previousChampion(){

    showChampion(
        championIndex - 1
    );

}


/* =========================================================
   TOPPER API
========================================================= */

/*
 * Existing:
 * student/get_top_performer.php
 *
 * Game name based topper.
 */

async function loadChampionData(){
    const requests = [];

    // Overall + non-class categories.
    championGames.forEach(item => requests.push({type:'game', item}));

    // Bihar Board + CBSE: every class and every subject.
    topperBoards.forEach(board => {
        for(let cls=6; cls<=10; cls++){
            topperSubjects.forEach(subject => {
                requests.push({
                    type:'subject',
                    boardId:board.id,
                    boardName:board.name,
                    classNo:cls,
                    subjectId:subject.id,
                    subjectName:subject.name
                });
            });
        }
    });

    const results = await Promise.all(requests.map(async req => {
        try{
            let url = 'get_top_performer.php?';
            if(req.type === 'game'){
                url += 'key=' + encodeURIComponent(req.item.key) +
                       '&game_name=' + encodeURIComponent(req.item.game);
            }else{
                url += 'board=' + encodeURIComponent(req.boardId) +
                       '&class=' + encodeURIComponent(req.classNo) +
                       '&subject=' + encodeURIComponent(req.subjectId);
            }

            const response = await fetch(url, {
                credentials:'same-origin',
                cache:'no-store'
            });
            if(!response.ok) return null;
            const data = await response.json();
            if(!data || data.success !== true || !data.student_name) return null;
            return {req,data};
        }catch(e){
            return null;
        }
    }));

    // Only successful database results become cards.
    results.filter(Boolean).forEach(({req,data}) => {
        if(req.type === 'subject') addSubjectTopper(req,data);
        else addChampionSlide(req.item,data);
    });

    if(championSlides.length){
        championSlides.forEach((slide,i)=>slide.classList.toggle('active',i===0));
        createDots();
        showChampion(0);
        startChampionTimer();
    }else{
        // Keep the slider empty when the database has no result.
        const track=document.getElementById('championTrack');
        if(track) track.innerHTML='';
        const dots=document.getElementById('sliderDots');
        if(dots) dots.innerHTML='';
        clearInterval(championTimer);
    }
}

/* =========================================================
   UPDATE TOPPER SLIDE
========================================================= */

function updateChampionSlide(
    slide,
    data
){

    const name =
        slide.querySelector(
            '.champion-name'
        );

    const detail =
        slide.querySelector(
            '.champion-detail'
        );

    const score =
        slide.querySelector(
            '.champion-score strong'
        );

    const photo =
        slide.querySelector(
            '.champion-photo'
        );


    if(name){

        name.textContent =
            data.student_name ||
            'Champion';

    }


    if(score){

        score.textContent =
            data.score ??
            '—';

    }


    if(detail){

        let extra =
            data.percentage !== undefined
            ? ' • ' +
              data.percentage +
              '%'
            : '';

        detail.textContent =
            slide
                .querySelector(
                    '.champion-kicker'
                )
                ?.textContent
            || ''
            ;

        if(
            data.attempt_date
        ){

            detail.textContent +=
                ' • Latest Champion';

        }

    }


    if(photo){

        if(
            data.student_photo
        ){

            photo.innerHTML = '';

            const img =
                document.createElement(
                    'img'
                );

            img.src =
                data.student_photo;

            img.alt =
                data.student_name ||
                'Champion';

            img.onerror =
                function(){

                    photo.innerHTML =
                        '<span>★</span>';

                };

            photo.appendChild(img);

        }

        else{

            photo.innerHTML =
                '<span>★</span>';

        }

    }

}


/* =========================================================
   AUTO SLIDER
========================================================= */

function startChampionTimer(){

    clearInterval(
        championTimer
    );

    championTimer =
        setInterval(
            function(){

                nextChampion();

            },
            5000
        );

}


document
    .querySelector(
        '.champion'
    )
    ?.addEventListener(
        'mouseenter',
        function(){

            clearInterval(
                championTimer
            );

        }
    );


document
    .querySelector(
        '.champion'
    )
    ?.addEventListener(
        'mouseleave',
        function(){

            startChampionTimer();

        }
    );


/* =========================================================
   GAME NAVIGATION HISTORY — INDEX ONLY
   Never changes the existing game flow. Browser Back closes
   the current game-selection layer in the correct order.
========================================================= */

(function(){
    try {
        const state = history.state || {};

        if (!state.pjmcGamesRoot) {
            history.replaceState(
                { pjmcGamesRoot: true, level: 'home' },
                '',
                window.location.href
            );
        }
    } catch (e) {}
})();

function pjmcPushGameState(level, extra){
    try {
        history.pushState(
            Object.assign(
                {
                    pjmcGamesRoot: true,
                    level: level
                },
                extra || {}
            ),
            '',
            window.location.href
        );
    } catch (e) {}
}

/*
 * Collapse this tab's Games-page history down to a single clean
 * "home" entry. Call this right before navigating away to
 * play.php (never while a modal push is still needed on THIS
 * page) so play.php/result.php can rely on an exact, predictable
 * number of history entries when they compute how far back to
 * jump on Exit / after Submit.
 */
function pjmcCollapseHistoryToHome(){
    try {
        history.replaceState(
            { pjmcGamesRoot: true, level: 'home' },
            '',
            window.location.href
        );
    } catch (e) {}
}

function pjmcShowState(level){
    if (level === 'home') {
        closeModal('classModal', true);
        closeModal('subjectModal', true);
        closeModal('startModal', true);
        return;
    }

    if (level === 'class') {
        closeModal('subjectModal', true);
        closeModal('startModal', true);
        document.getElementById('classModal')?.classList.add('show');
        document.body.style.overflow = 'hidden';
        return;
    }

    if (level === 'subject') {
        closeModal('startModal', true);
        document.getElementById('subjectModal')?.classList.add('show');
        document.body.style.overflow = 'hidden';
        return;
    }

    if (level === 'start') {
        closeModal('classModal', true);
        closeModal('subjectModal', true);
        document.getElementById('startModal')?.classList.add('show');
        document.body.style.overflow = 'hidden';
    }
}

window.addEventListener('popstate', function(event){
    const state = event.state || { pjmcGamesRoot: true, level: 'home' };
    if (!state.pjmcGamesRoot) {
        history.replaceState(
            { pjmcGamesRoot: true, level: 'home' },
            '',
            window.location.href
        );
        pjmcShowState('home');
        return;
    }
    pjmcShowState(state.level || 'home');
});

/* =========================================================
   CATEGORY CLICK
========================================================= */

function selectCategory(
    id,
    name,
    needsClass
){

    selectedCategory =
        id;

    selectedCategoryName =
        name;


    sessionStorage.setItem(
        'pjmc_game_category',
        id
    );


    sessionStorage.setItem(
        'pjmc_game_category_name',
        name
    );

    /*
     * ONLY Bihar Board & CBSE
     * show Class Popup.
     */

    if(needsClass){

        document.getElementById(
            'classModalTitle'
        ).textContent =
            name +
            ' — Select Class';

        /*
         * Push the history entry for the EXACT screen we are
         * about to show (Class Modal). Push must happen right
         * next to the matching openModal call so Back always
         * lands one real screen at a time — never two skipped
         * at once.
         */
        pjmcPushGameState('class', {
            category: id,
            categoryName: name
        });

        openModal(
            'classModal'
        );

        return;

    }


    /*
     * ALL OTHER CATEGORIES
     * DIRECT GAME
     */

    selectedClass = '';

    selectedSubject = '';


    openStartScreen(
        name,
        '',
        id
    );

}


/* =========================================================
   CLASS CLICK
========================================================= */

function selectClass(classNumber){

    selectedClass =
        String(classNumber);


    sessionStorage.setItem(
        'pjmc_game_class',
        selectedClass
    );

    closeModal(
        'classModal',
        true
    );


    document.getElementById(
        'subjectModalTitle'
    ).textContent =
        selectedCategoryName +
        ' • Class ' +
        classNumber;

    /*
     * Push the entry for the screen we are about to show
     * (Subject Modal) — same rule as above.
     */
    pjmcPushGameState('subject', {
        category: selectedCategory,
        classNumber: selectedClass
    });

    openModal(
        'subjectModal'
    );

}


/* =========================================================
   SUBJECT CLICK
========================================================= */

function selectSubject(
    subjectId,
    subjectName
){

    selectedSubject =
        subjectId;


    sessionStorage.setItem(
        'pjmc_game_subject',
        subjectId
    );


    sessionStorage.setItem(
        'pjmc_game_subject_name',
        subjectName
    );

    closeModal(
        'subjectModal',
        true
    );

    /*
     * Bihar Board / CBSE: subject click starts the real game.
     * No extra Start Game popup and no level selection.
     */
    const playUrl =
        'play.php?board=' +
        encodeURIComponent(selectedCategory) +
        '&class=' +
        encodeURIComponent(selectedClass) +
        '&subject=' +
        encodeURIComponent(subjectId);

    /*
     * We are LEAVING this page for the test screen — not opening
     * another modal on this page — so collapse this tab's Games
     * history back to a single clean "home" entry first. This is
     * what guarantees Exit/Back from the test always lands on the
     * games grid, never on a re-opened Class/Subject popup.
     */
    pjmcCollapseHistoryToHome();

    window.location.href = playUrl;

}


/* =========================================================
   START SCREEN
========================================================= */

function openStartScreen(
    title,
    details,
    gameKey
){

    selectedCategory =
        selectedCategory ||
        gameKey;


    document.getElementById(
        'startTitle'
    ).textContent =
        title;


    document.getElementById(
        'startDetails'
    ).textContent =
        details ||
        'Get ready for the challenge';


    document.getElementById(
        'startIcon'
    ).textContent =
        getGameIcon(
            selectedCategory
        );


    sessionStorage.setItem(
        'pjmc_game_key',
        gameKey
    );

    pjmcPushGameState('start', {
        category: selectedCategory || gameKey,
        gameKey: gameKey
    });


    openModal(
        'startModal'
    );

}


/* =========================================================
   GAME ICON
========================================================= */

function getGameIcon(id){

    const icons = {

        bihar_board:'B',
        cbse:'C',
        kv:'K',
        navodaya:'N',
        sainik:'S',
        nmms:'N',
        bihar_gk:'G',
        general:'G',
        speed_math:'M',
        science:'S',
        mind_games:'M'

    };

    return icons[id] || 'G';

}


/* =========================================================
   START GAME
========================================================= */

function startGame(){

    const gameKey =
        sessionStorage.getItem(
            'pjmc_game_key'
        ) || selectedCategory;

    /*
     * We are about to leave the page (below), so close the
     * modal without letting it trigger its own history.back() —
     * pjmcCollapseHistoryToHome() handles the history cleanup.
     */
    closeModal(
        'startModal',
        true
    );

    /*
     * All non-class categories go directly to play.php.
     * No class popup and no level selection.
     */
    /*
     * IMPORTANT:
     * For Bihar Board / CBSE the selected Board + Class + Subject
     * must travel to play.php. Otherwise save_result.php cannot know
     * which class/subject produced the result, and the topper query
     * cannot find it.
     */
    let params = new URLSearchParams();

    params.set('category', gameKey);

    const board =
        sessionStorage.getItem('pjmc_game_category') ||
        selectedCategory || '';

    const className =
        sessionStorage.getItem('pjmc_game_class') ||
        selectedClass || '';

    const subject =
        sessionStorage.getItem('pjmc_game_subject_name') ||
        selectedSubject || '';

    if (board) params.set('board', board);
    if (className) params.set('class', className);
    if (subject) params.set('subject', subject);

    const playUrl =
        'play.php?' + params.toString();

    /*
     * Leaving this page for the test screen — collapse history
     * back to a single clean "home" entry first (same reasoning
     * as selectSubject()).
     */
    pjmcCollapseHistoryToHome();

    window.location.href = playUrl;

}


/* =========================================================
   MODAL
========================================================= */

function openModal(id){

    const modal =
        document.getElementById(id);

    if(modal){

        modal.classList.add(
            'show'
        );

        document.body.style.overflow =
            'hidden';

    }

}


function closeModal(id, fromHistory){

    const modal =
        document.getElementById(id);

    if(modal){

        modal.classList.remove(
            'show'
        );

    }

    /*
     * When the user taps the X/close control, consume the
     * matching navigation state so Browser Back never reopens
     * an already-closed selection screen.
     */
    if (!fromHistory) {
        try {
            const current = history.state || {};
            const level = current.level || 'home';

            if (current.pjmcGamesRoot && level !== 'home') {
                history.back();
                return;
            }
        } catch (e) {}
    }


    /*
     * Main app remains locked correctly.
     */

    document.body.style.overflow =
        'hidden';

}


function outsideClose(
    event,
    id
){

    if(
        event.target.id === id
    ){

        closeModal(id);

    }

}


/* =========================================================
   ESCAPE
========================================================= */

document.addEventListener(
    'keydown',
    function(event){

        if(
            event.key ===
            'Escape'
        ){

            closeModal(
                'classModal'
            );

            closeModal(
                'subjectModal'
            );

            closeModal(
                'startModal'
            );

        }

    }
);


/* =========================================================
   TOAST
========================================================= */

function showToast(message){

    const old =
        document.getElementById(
            'gameToast'
        );

    if(old){
        old.remove();
    }


    const toast =
        document.createElement(
            'div'
        );

    toast.id =
        'gameToast';

    toast.textContent =
        message;


    Object.assign(
        toast.style,
        {

            position:'fixed',

            left:'50%',

            bottom:'24px',

            transform:
                'translateX(-50%)',

            zIndex:'2000',

            background:'#111827',

            color:'#ffffff',

            padding:'11px 17px',

            borderRadius:'12px',

            fontSize:'11px',

            fontWeight:'800',

            boxShadow:
                '0 15px 35px rgba(0,0,0,.20)'

        }
    );


    document.body.appendChild(
        toast
    );


    setTimeout(
        function(){

            toast.remove();

        },
        1800
    );

}


/* =========================================================
   HTML ESCAPE
========================================================= */

function escapeHtml(value){

    return String(value)
        .replace(
            /&/g,
            '&amp;'
        )
        .replace(
            /</g,
            '&lt;'
        )
        .replace(
            />/g,
            '&gt;'
        )
        .replace(
            /"/g,
            '&quot;'
        )
        .replace(
            /'/g,
            '&#039;'
        );

}




/* =========================================================
   GAME SEARCH — UI ONLY
========================================================= */
document.addEventListener('DOMContentLoaded', function(){
    const search = document.getElementById('gameSearch');
    if(!search) return;
    search.addEventListener('input', function(){
        const q = this.value.trim().toLowerCase();
        document.querySelectorAll('.category-card').forEach(function(card){
            const text = card.dataset.categoryName || card.textContent.toLowerCase();
            card.style.display = (!q || text.includes(q)) ? '' : 'none';
        });
    });
});

/* =========================================================
   INIT
========================================================= */

document.addEventListener(
    'DOMContentLoaded',
    function(){

        createChampionSlides();

        loadChampionData();

    }
);

</script>


</body>

</html>