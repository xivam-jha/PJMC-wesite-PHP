<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . "/../../config.php";

function h($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

/* =========================================================
   QUICK COUNTS
========================================================= */

$counts = [
    'slides'  => 0,
    'notices' => 0,
    'courses' => 0,
    'results' => 0,
    'reviews' => 0,
    'website_gallery' => 0
];

try {
    $counts['slides'] = (int)$conn->query("
        SELECT COUNT(*)
        FROM website_slides
    ")->fetchColumn();
} catch (Throwable $e) {}

try {
    $counts['notices'] = (int)$conn->query("
        SELECT COUNT(*)
        FROM website_notices
    ")->fetchColumn();
} catch (Throwable $e) {}

try {
    $counts['courses'] = (int)$conn->query("
        SELECT COUNT(*)
        FROM website_courses
    ")->fetchColumn();
} catch (Throwable $e) {}

try {
    $counts['results'] = (int)$conn->query("
        SELECT COUNT(*)
        FROM website_results
    ")->fetchColumn();
} catch (Throwable $e) {}

try {
    $counts['reviews'] = (int)$conn->query("
        SELECT COUNT(*)
        FROM reviews
        WHERE status = 'pending'
    ")->fetchColumn();
} catch (Throwable $e) {}

try {
    $counts['website_gallery'] = (int)$conn->query("
        SELECT COUNT(*)
        FROM website_gallery
    ")->fetchColumn();
} catch (Throwable $e) {}

?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>Website Manager | PJMC Admin</title>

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

*{
    box-sizing:border-box;
}

body{
    margin:0;
    font-family:Poppins,Arial,sans-serif;
    color:#172033;
    background:#f5f8fc;
}

.page{
    width:min(1250px,100%);
    margin:auto;
    padding:24px 15px 55px;
}

/* =========================================================
   HERO
========================================================= */

.hero{
    position:relative;
    overflow:hidden;
    padding:30px;
    border-radius:28px;
    color:#fff;
    background:
        radial-gradient(
            circle at 88% 8%,
            rgba(56,189,248,.20),
            transparent 28%
        ),
        linear-gradient(
            135deg,
            #0f2f75,
            #2563eb
        );
    box-shadow:0 24px 65px rgba(37,99,235,.18);
}

.hero:after{
    content:"";
    position:absolute;
    width:240px;
    height:240px;
    right:-90px;
    bottom:-120px;
    border-radius:50%;
    background:rgba(255,255,255,.07);
}

.hero-inner{
    position:relative;
    z-index:1;
}

.badge-top{
    display:inline-flex;
    align-items:center;
    gap:7px;
    padding:7px 12px;
    border-radius:999px;
    color:#dbeafe;
    background:rgba(255,255,255,.10);
    border:1px solid rgba(255,255,255,.15);
    font-size:10px;
    font-weight:800;
}

.hero h1{
    margin:11px 0 7px;
    font-size:clamp(28px,5vw,42px);
    line-height:1.1;
    font-weight:800;
}

.hero p{
    max-width:760px;
    margin:0;
    color:#dbeafe;
    font-size:12px;
    line-height:1.7;
}

.hero-actions{
    display:flex;
    flex-wrap:wrap;
    gap:10px;
    margin-top:20px;
}

.hero-btn{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:8px;
    min-height:44px;
    padding:10px 15px;
    border-radius:13px;
    text-decoration:none;
    font-size:11px;
    font-weight:800;
    transition:.2s;
}

.hero-btn:hover{
    transform:translateY(-2px);
}

.hero-btn.primary{
    color:#1d4ed8;
    background:#fff;
}

.hero-btn.secondary{
    color:#fff;
    background:rgba(255,255,255,.12);
    border:1px solid rgba(255,255,255,.18);
}

/* =========================================================
   STATS
========================================================= */

.stats{
    display:grid;
    grid-template-columns:repeat(5,1fr);
    gap:12px;
    margin-top:18px;
}

.stat{
    padding:15px;
    border:1px solid #e5eaf2;
    border-radius:17px;
    background:#fff;
    box-shadow:0 9px 25px rgba(15,23,42,.05);
}

.stat-label{
    color:#64748b;
    font-size:9px;
    font-weight:700;
}

.stat-value{
    margin-top:5px;
    font-size:20px;
    font-weight:800;
}

.stat-value.pending{
    color:#d97706;
}

/* =========================================================
   SECTION
========================================================= */

.section{
    margin-top:25px;
}

.section-head{
    display:flex;
    justify-content:space-between;
    align-items:flex-end;
    gap:15px;
    margin-bottom:13px;
}

.section-head h2{
    margin:0;
    font-size:20px;
    font-weight:800;
}

.section-head p{
    margin:4px 0 0;
    color:#64748b;
    font-size:10px;
}

/* =========================================================
   CARDS
========================================================= */

.grid{
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:15px;
}

.card{
    display:flex;
    flex-direction:column;
    min-height:178px;
    padding:19px;
    border:1px solid #e4eaf2;
    border-radius:20px;
    background:#fff;
    color:#172033;
    text-decoration:none;
    box-shadow:0 10px 28px rgba(15,23,42,.05);
    transition:.22s ease;
}

.card:hover{
    color:#172033;
    transform:translateY(-4px);
    border-color:rgba(37,99,235,.18);
    box-shadow:0 17px 38px rgba(37,99,235,.09);
}

.card-top{
    display:flex;
    align-items:flex-start;
    justify-content:space-between;
    gap:12px;
}

.icon{
    width:49px;
    height:49px;
    flex:0 0 49px;
    display:flex;
    align-items:center;
    justify-content:center;
    border-radius:15px;
    font-size:20px;
}

.icon.blue{color:#2563eb;background:#eff6ff;}
.icon.purple{color:#7c3aed;background:#f5f3ff;}
.icon.orange{color:#ea580c;background:#fff7ed;}
.icon.green{color:#16a34a;background:#f0fdf4;}
.icon.gold{color:#ca8a04;background:#fefce8;}
.icon.cyan{color:#0891b2;background:#ecfeff;}
.icon.red{color:#dc2626;background:#fef2f2;}

.arrow{
    width:33px;
    height:33px;
    display:flex;
    align-items:center;
    justify-content:center;
    border-radius:10px;
    color:#64748b;
    background:#f8fafc;
    font-size:11px;
    transition:.2s;
}

.card:hover .arrow{
    color:#fff;
    background:#2563eb;
}

.card h3{
    margin:16px 0 5px;
    font-size:15px;
    font-weight:800;
}

.card p{
    margin:0;
    color:#64748b;
    font-size:10px;
    line-height:1.65;
}

.card-footer{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:8px;
    margin-top:auto;
    padding-top:13px;
}

.status{
    display:inline-flex;
    align-items:center;
    gap:6px;
    color:#16a34a;
    font-size:9px;
    font-weight:800;
}

.count{
    min-width:27px;
    height:25px;
    padding:0 7px;
    display:flex;
    align-items:center;
    justify-content:center;
    border-radius:999px;
    color:#475569;
    background:#f1f5f9;
    font-size:9px;
    font-weight:800;
}

/* =========================================================
   MOBILE
========================================================= */

@media(max-width:1050px){
    .grid{
        grid-template-columns:repeat(2,minmax(0,1fr));
    }

    .stats{
        grid-template-columns:repeat(3,1fr);
    }
}

@media(max-width:650px){

    .page{
        padding:15px 10px 40px;
    }

    .hero{
        padding:22px 20px;
        border-radius:21px;
    }

    .hero-actions{
        flex-direction:column;
    }

    .hero-btn{
        width:100%;
    }

    .stats{
        grid-template-columns:repeat(2,1fr);
    }

    .grid{
        grid-template-columns:1fr;
        gap:12px;
    }

    .card{
        min-height:155px;
        padding:17px;
    }

}

</style>

</head>

<body>

<div class="page">

    <!-- =====================================================
         HERO
    ===================================================== -->

    <section class="hero">

        <div class="hero-inner">

            <span class="badge-top">

                <i class="fa-solid fa-globe"></i>

                PJMC WEBSITE CONTROL CENTER

            </span>

            <h1>
                Website Manager
            </h1>

            <p>
                Homepage की important चीज़ें एक ही जगह से manage करें।
                Text, slides, notices, admission, courses, results,
                gallery, reviews, contact और social links अब अलग-अलग
                control panels से manage किए जा सकते हैं।
            </p>

            <div class="hero-actions">

                <a
                    href="../../index.php"
                    target="_blank"
                    rel="noopener"
                    class="hero-btn primary"
                >

                    <i class="fa-solid fa-up-right-from-square"></i>

                    View Live Website

                </a>

                <a
                    href="/admin/dashboard.php"
                    class="hero-btn secondary"
                >

                    <i class="fa-solid fa-arrow-left"></i>

                    Admin Dashboard

                </a>

            </div>

        </div>

    </section>


    <!-- =====================================================
         STATS
    ===================================================== -->

    <section class="stats">

        <div class="stat">
            <div class="stat-label">HERO SLIDES</div>
            <div class="stat-value">
                <?php echo $counts['slides']; ?>
            </div>
        </div>

        <div class="stat">
            <div class="stat-label">NOTICES</div>
            <div class="stat-value">
                <?php echo $counts['notices']; ?>
            </div>
        </div>

        <div class="stat">
            <div class="stat-label">COURSES</div>
            <div class="stat-value">
                <?php echo $counts['courses']; ?>
            </div>
        </div>

        <div class="stat">
            <div class="stat-label">RESULTS</div>
            <div class="stat-value">
                <?php echo $counts['results']; ?>
            </div>
        </div>

        <div class="stat">
            <div class="stat-label">PENDING REVIEWS</div>
            <div class="stat-value pending">
                <?php echo $counts['reviews']; ?>
            </div>
        </div>

    </section>


    <!-- =====================================================
         HOMEPAGE
    ===================================================== -->

    <section class="section">

        <div class="section-head">

            <div>
                <h2>Homepage Control</h2>
                <p>Homepage के major content modules</p>
            </div>

        </div>


        <div class="grid">


            <a
                href="homepage.php"
                class="card"
            >

                <div class="card-top">

                    <span class="icon blue">
                        <i class="fa-solid fa-house"></i>
                    </span>

                    <span class="arrow">
                        <i class="fa-solid fa-arrow-right"></i>
                    </span>

                </div>

                <h3>Homepage Settings</h3>

                <p>
                    Homepage title, subtitle, description और
                    general settings manage करें।
                </p>

                <div class="card-footer">

                    <span class="status">
                        <i class="fa-solid fa-circle-check"></i>
                        Available
                    </span>

                </div>

            </a>


            <a
                href="slides.php"
                class="card"
            >

                <div class="card-top">

                    <span class="icon purple">
                        <i class="fa-solid fa-images"></i>
                    </span>

                    <span class="arrow">
                        <i class="fa-solid fa-arrow-right"></i>
                    </span>

                </div>

                <h3>Hero / Slides</h3>

                <p>
                    Hero image, heading, subtitle, description और
                    button manage करें।
                </p>

                <div class="card-footer">

                    <span class="status">
                        <i class="fa-solid fa-circle-check"></i>
                        Available
                    </span>

                    <span class="count">
                        <?php echo $counts['slides']; ?>
                    </span>

                </div>

            </a>


            <a
                href="notices.php"
                class="card"
            >

                <div class="card-top">

                    <span class="icon orange">
                        <i class="fa-solid fa-bullhorn"></i>
                    </span>

                    <span class="arrow">
                        <i class="fa-solid fa-arrow-right"></i>
                    </span>

                </div>

                <h3>Notice Manager</h3>

                <p>
                    Homepage notice add, edit, show, hide और delete करें।
                </p>

                <div class="card-footer">

                    <span class="status">
                        <i class="fa-solid fa-circle-check"></i>
                        Available
                    </span>

                    <span class="count">
                        <?php echo $counts['notices']; ?>
                    </span>

                </div>

            </a>


            <a
                href="admission.php"
                class="card"
            >

                <div class="card-top">

                    <span class="icon red">
                        <i class="fa-solid fa-user-plus"></i>
                    </span>

                    <span class="arrow">
                        <i class="fa-solid fa-arrow-right"></i>
                    </span>

                </div>

                <h3>Admission Manager</h3>

                <p>
                    Admission popup title, message और button
                    settings बदलें। Admission हमेशा रहेगा।
                </p>

                <div class="card-footer">

                    <span class="status">
                        <i class="fa-solid fa-circle-check"></i>
                        Available
                    </span>

                </div>

            </a>


            <a
                href="courses.php"
                class="card"
            >

                <div class="card-top">

                    <span class="icon green">
                        <i class="fa-solid fa-book-open"></i>
                    </span>

                    <span class="arrow">
                        <i class="fa-solid fa-arrow-right"></i>
                    </span>

                </div>

                <h3>Courses Manager</h3>

                <p>
                    Course title, description, icon, order,
                    featured और visibility control करें।
                </p>

                <div class="card-footer">

                    <span class="status">
                        <i class="fa-solid fa-circle-check"></i>
                        Available
                    </span>

                    <span class="count">
                        <?php echo $counts['courses']; ?>
                    </span>

                </div>

            </a>


            <a
                href="results.php"
                class="card"
            >

                <div class="card-top">

                    <span class="icon gold">
                        <i class="fa-solid fa-trophy"></i>
                    </span>

                    <span class="arrow">
                        <i class="fa-solid fa-arrow-right"></i>
                    </span>

                </div>

                <h3>Results Manager</h3>

                <p>
                    Student name, class, percentage, photo,
                    featured और order manage करें।
                </p>

                <div class="card-footer">

                    <span class="status">
                        <i class="fa-solid fa-circle-check"></i>
                        Available
                    </span>

                    <span class="count">
                        <?php echo $counts['results']; ?>
                    </span>

                </div>

            </a>


            <a
                href="/admin/gallery/index.php"
                class="card"
            >

                <div class="card-top">

                    <span class="icon cyan">
                        <i class="fa-solid fa-images"></i>
                    </span>

                    <span class="arrow">
                        <i class="fa-solid fa-arrow-right"></i>
                    </span>

                </div>

                <h3>Gallery</h3>

                <p>
                    Existing gallery albums, photos और videos
                    manage करें।
                </p>

                <div class="card-footer">

                    <span class="status">
                        <i class="fa-solid fa-circle-check"></i>
                        Existing System
                    </span>

                </div>

            </a>


            <a
                href="gallery.php"
                class="card"
            >

                <div class="card-top">

                    <span class="icon cyan">
                        <i class="fa-solid fa-photo-film"></i>
                    </span>

                    <span class="arrow">
                        <i class="fa-solid fa-arrow-right"></i>
                    </span>

                </div>

                <h3>Website Gallery</h3>

                <p>
                    Public homepage की photos को Add, Edit,
                    Show / Hide, Delete और Order करें।
                </p>

                <div class="card-footer">

                    <span class="status">
                        <i class="fa-solid fa-circle-check"></i>
                        Website Control
                    </span>

                    <span class="count">
                        <?php echo $counts['website_gallery']; ?>
                    </span>

                </div>

            </a>


            <a
                href="/admin/reviews/index.php"
                class="card"
            >

                <div class="card-top">

                    <span class="icon purple">
                        <i class="fa-solid fa-star"></i>
                    </span>

                    <span class="arrow">
                        <i class="fa-solid fa-arrow-right"></i>
                    </span>

                </div>

                <h3>Reviews</h3>

                <p>
                    Student reviews approve, reject और delete करें।
                </p>

                <div class="card-footer">

                    <span class="status">
                        <i class="fa-solid fa-circle-check"></i>
                        Available
                    </span>

                    <span class="count">
                        <?php echo $counts['reviews']; ?>
                    </span>

                </div>

            </a>

        </div>

    </section>


    <!-- =====================================================
         CONTACT & SOCIAL
    ===================================================== -->

    <section class="section">

        <div class="section-head">

            <div>
                <h2>Contact & Communication</h2>
                <p>Visitors के लिए contact और social controls</p>
            </div>

        </div>


        <div class="grid">


            <a
                href="contact.php"
                class="card"
            >

                <div class="card-top">

                    <span class="icon cyan">
                        <i class="fa-solid fa-address-card"></i>
                    </span>

                    <span class="arrow">
                        <i class="fa-solid fa-arrow-right"></i>
                    </span>

                </div>

                <h3>Contact Manager</h3>

                <p>
                    Phone, WhatsApp, email, address, timing और
                    Google Maps link manage करें।
                </p>

                <div class="card-footer">

                    <span class="status">
                        <i class="fa-solid fa-circle-check"></i>
                        Available
                    </span>

                </div>

            </a>


            <a
                href="social.php"
                class="card"
            >

                <div class="card-top">

                    <span class="icon green">
                        <i class="fa-solid fa-share-nodes"></i>
                    </span>

                    <span class="arrow">
                        <i class="fa-solid fa-arrow-right"></i>
                    </span>

                </div>

                <h3>Social / WhatsApp</h3>

                <p>
                    WhatsApp, Facebook, Instagram, YouTube और
                    Telegram links manage करें।
                </p>

                <div class="card-footer">

                    <span class="status">
                        <i class="fa-solid fa-circle-check"></i>
                        Available
                    </span>

                </div>

            </a>


            <a
                href="../../index.php#contact"
                target="_blank"
                rel="noopener"
                class="card"
            >

                <div class="card-top">

                    <span class="icon orange">
                        <i class="fa-solid fa-map-location-dot"></i>
                    </span>

                    <span class="arrow">
                        <i class="fa-solid fa-arrow-right"></i>
                    </span>

                </div>

                <h3>Live Contact Preview</h3>

                <p>
                    Homepage का current contact section
                    सीधे खोलकर देखें।
                </p>

                <div class="card-footer">

                    <span class="status">
                        <i class="fa-solid fa-up-right-from-square"></i>
                        Open Preview
                    </span>

                </div>

            </a>


        </div>

    </section>


    <!-- =====================================================
         INFO
    ===================================================== -->

    <section class="section">

        <div
            style="
                padding:18px 20px;
                border:1px solid #dbeafe;
                border-radius:18px;
                background:linear-gradient(135deg,#eff6ff,#f8fbff);
            "
        >

            <div
                style="
                    display:flex;
                    gap:12px;
                    align-items:flex-start;
                "
            >

                <div
                    style="
                        width:40px;
                        height:40px;
                        flex:0 0 40px;
                        display:flex;
                        align-items:center;
                        justify-content:center;
                        border-radius:11px;
                        background:#dbeafe;
                        color:#2563eb;
                    "
                >

                    <i class="fa-solid fa-lightbulb"></i>

                </div>

                <div>

                    <strong
                        style="
                            display:block;
                            font-size:13px;
                        "
                    >
                        Website Manager Control Center
                    </strong>

                    <p
                        style="
                            margin:4px 0 0;
                            color:#64748b;
                            font-size:10px;
                            line-height:1.7;
                        "
                    >
                        किसी setting को बदलने के बाद Live Website खोलकर
                        तुरंत result check कर सकते हैं।
                    </p>

                </div>

            </div>

        </div>

    </section>


</div>

</body>
</html>
