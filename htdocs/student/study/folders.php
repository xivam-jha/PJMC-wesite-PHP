
<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() == PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
    session_start();
}

if (!isset($_SESSION['student_id'])) {
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

/*=========================================
STUDENT DETAILS
=========================================*/

$stmt = $conn->prepare("
    SELECT class, student_name
    FROM students
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$_SESSION['student_id']]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    session_destroy();
    header("Location:../login.php");
    exit;
}

$class = $student['class'];

/*=========================================
GET SUBJECT
=========================================*/

$subject = trim($_GET['subject'] ?? '');

if ($subject == "") {
    header("Location:index.php");
    exit;
}

/*=========================================
LOAD FOLDERS
=========================================*/

$stmt = $conn->prepare("
    SELECT
        folder_name,
        COUNT(*) AS total
    FROM study_material
    WHERE
        subject = ?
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

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1">

<meta name="theme-color" content="#eef3fb">

<title>
    <?php echo htmlspecialchars($subject, ENT_QUOTES, 'UTF-8'); ?>
    Folders | PJMC Student App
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

/*=========================================
BASE DESIGN
=========================================*/

* {
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    margin: 0;
    overflow-x: hidden;
    color: #172554;
    font-family: system-ui, -apple-system, "Segoe UI", sans-serif;

    background:
        radial-gradient(
            circle at 10% 10%,
            rgba(147, 197, 253, 0.35),
            transparent 35%
        ),
        radial-gradient(
            circle at 90% 30%,
            rgba(196, 181, 253, 0.25),
            transparent 35%
        ),
        linear-gradient(135deg, #f4f7ff, #edf3fc 55%, #f8faff);
}

.page-container {
    padding-top: 25px;
    padding-bottom: 30px;
}

/*=========================================
PREMIUM PAGE HEADER
=========================================*/

.page-header {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 28px;
    padding: 19px;

    border: 1px solid rgba(255,255,255,.85);
    border-radius: 22px;

    background: rgba(255,255,255,.66);
    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);

    box-shadow: 0 10px 30px rgba(30,64,175,.07);
}

.header-icon {
    display: grid;
    place-items: center;
    flex-shrink: 0;

    width: 54px;
    height: 54px;
    border-radius: 17px;

    color: #fff;
    font-size: 23px;

    background: linear-gradient(135deg,#fbbf24,#f59e0b);
    box-shadow: 0 7px 18px rgba(245,158,11,.24);
}

.header-content {
    min-width: 0;
}

.header-content h2 {
    margin: 0 0 4px;
    color: #172554;
    font-size: clamp(20px,4vw,27px);
    font-weight: 800;
    overflow-wrap: anywhere;
}

.header-content p {
    margin: 0;
    color: #64748b;
    font-size: 13px;
}

/*=========================================
FOLDER CARDS
=========================================*/

.folder-card-link {
    display: block;
    height: 100%;
    color: inherit;
    text-decoration: none;
    -webkit-tap-highlight-color: transparent;
}

.folder-card {
    position: relative;
    height: 100%;
    overflow: hidden;

    border: 1px solid rgba(255,255,255,.9);
    border-radius: 22px;

    background: rgba(255,255,255,.72);
    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);

    box-shadow: 0 7px 24px rgba(15,23,42,.055);

    transition:
        transform .25s ease,
        box-shadow .25s ease,
        border-color .25s ease;
}

.folder-card::before {
    content: "";
    position: absolute;
    top: 0;
    left: 15%;
    right: 15%;
    height: 2px;

    background: linear-gradient(
        90deg,
        transparent,
        rgba(96,165,250,.65),
        transparent
    );
}

.folder-card .card-body {
    position: relative;
    padding: 27px 14px;
}

.folder-icon-wrap {
    display: grid;
    place-items: center;

    width: 78px;
    height: 78px;
    margin: 0 auto 17px;

    border: 1px solid rgba(255,255,255,.95);
    border-radius: 24px;

    color: #f59e0b;
    font-size: 37px;

    background: linear-gradient(
        145deg,
        rgba(255,255,255,.97),
        rgba(254,243,199,.75)
    );

    box-shadow:
        0 9px 24px rgba(245,158,11,.12),
        inset 0 1px 3px #fff;

    transition: transform .25s ease;
}

.folder-card h5 {
    color: #1e293b;
    font-size: 16px;
    font-weight: 750;
    overflow-wrap: anywhere;
}

.file-count {
    color: #64748b;
    font-size: 13px;
}

.open-folder-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;

    padding: 9px 13px;
    border: 1px solid rgba(134,239,172,.6);
    border-radius: 30px;

    color: #166534;
    background: rgba(220,252,231,.85);

    font-size: 12px;
    font-weight: 750;
}

/*=========================================
COMING SOON GLASS CARD
=========================================*/

.coming-soon-glass {
    position: relative;
    isolation: isolate;
    overflow: hidden;

    width: 100%;
    max-width: 560px;
    margin: 20px auto 28px;
    padding: 38px 26px;

    text-align: center;

    border: 1px solid rgba(255,255,255,.9);
    border-radius: 28px;

    background: linear-gradient(
        135deg,
        rgba(255,255,255,.84),
        rgba(220,235,255,.54),
        rgba(255,255,255,.72)
    );

    backdrop-filter: blur(24px);
    -webkit-backdrop-filter: blur(24px);

    box-shadow:
        0 20px 55px rgba(37,99,235,.10),
        inset 0 1px 1px rgba(255,255,255,.98);

    animation: glassAppear .65s ease both;
}

.coming-soon-glass::before {
    content: "";
    position: absolute;
    z-index: -1;

    top: -95px;
    right: -75px;

    width: 220px;
    height: 220px;
    border-radius: 50%;

    background: rgba(96,165,250,.20);
    filter: blur(38px);
    pointer-events: none;
}

.coming-soon-glass::after {
    content: "";
    position: absolute;
    z-index: -1;

    bottom: -110px;
    left: -75px;

    width: 220px;
    height: 220px;
    border-radius: 50%;

    background: rgba(167,139,250,.18);
    filter: blur(38px);
    pointer-events: none;
}

/* ICON */

.glass-icon-wrap {
    position: relative;
    width: 100px;
    height: 100px;
    margin: 0 auto 22px;
}

.glass-icon {
    display: grid;
    place-items: center;

    width: 100%;
    height: 100%;

    border: 1px solid rgba(255,255,255,.98);
    border-radius: 30px;

    color: #2563eb;
    font-size: 43px;

    background: linear-gradient(
        145deg,
        rgba(255,255,255,.97),
        rgba(219,234,254,.76)
    );

    box-shadow:
        0 12px 28px rgba(37,99,235,.16),
        inset 0 1px 4px white;

    animation: iconFloat 3s ease-in-out infinite;
}

.icon-sparkle {
    position: absolute;
    color: #f59e0b;
    font-size: 23px;
    pointer-events: none;

    animation: sparkleGlow 1.8s ease-in-out infinite;
}

.sparkle-one {
    top: 0;
    right: -9px;
}

.sparkle-two {
    bottom: 3px;
    left: -12px;
    animation-delay: .8s;
}

/* LABEL */

.coming-soon-label {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;

    padding: 8px 13px;

    border: 1px solid rgba(37,99,235,.13);
    border-radius: 30px;

    color: #2563eb;
    background: rgba(37,99,235,.08);

    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1px;
}

.status-dot {
    flex-shrink: 0;
    width: 7px;
    height: 7px;

    border-radius: 50%;
    background: #22c55e;

    box-shadow: 0 0 10px rgba(34,197,94,.7);
}

/* TEXT */

.coming-title {
    margin: 19px 0 12px;
    color: #172554;

    font-size: clamp(28px,5vw,37px);
    font-weight: 850;
    letter-spacing: -.8px;
}

.coming-title span {
    color: #2563eb;
}

.coming-description {
    max-width: 390px;
    margin: 0 auto;

    color: #53627a;
    font-size: 14px;
    line-height: 1.95;
}

.coming-description strong {
    color: #334155;
    font-weight: 750;
}

.coming-divider {
    width: 65px;
    height: 3px;
    margin: 23px auto;

    border-radius: 10px;
    background: linear-gradient(90deg,#60a5fa,#818cf8);
}

.coming-footer {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 9px;

    color: #64748b;
    font-size: 12px;
    font-weight: 650;
}

.coming-footer i {
    color: #6366f1;
    font-size: 16px;
}

/*=========================================
BUTTONS
=========================================*/

.glass-back-btn {
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;

    margin-top: 25px;
    padding: 13px 24px;

    overflow: hidden;
    border: 1px solid rgba(255,255,255,.45);
    border-radius: 16px;

    color: #fff;
    background: linear-gradient(135deg,#2563eb,#4f46e5);

    box-shadow: 0 8px 22px rgba(37,99,235,.23);

    font-size: 13px;
    font-weight: 750;
    text-decoration: none;

    transition: transform .2s ease, box-shadow .2s ease;
    -webkit-tap-highlight-color: transparent;
}

.glass-back-btn:hover {
    color: #fff;
    transform: translateY(-2px);
    box-shadow: 0 12px 27px rgba(37,99,235,.32);
}

.glass-back-btn:active {
    transform: scale(.96);
}

.bottom-back-wrap {
    margin-top: 28px;
    padding-top: 22px;

    border-top: 1px solid rgba(148,163,184,.22);
    text-align: center;
}

.subject-back-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;

    padding: 12px 22px;

    border: 1px solid rgba(255,255,255,.9);
    border-radius: 15px;

    color: #334155;
    background: rgba(255,255,255,.75);

    box-shadow: 0 6px 18px rgba(15,23,42,.06);

    font-size: 13px;
    font-weight: 700;
    text-decoration: none;

    transition: .2s ease;
}

.subject-back-btn:hover {
    color: #2563eb;
    transform: translateY(-2px);
}

/*=========================================
RIPPLE EFFECT
=========================================*/

.ripple-target {
    position: relative;
    overflow: hidden;
    isolation: isolate;
}

.ripple-wave {
    position: absolute;
    z-index: 5;

    border-radius: 50%;
    background: rgba(96,165,250,.27);

    transform: scale(0);
    animation: rippleAnimation .55s ease-out forwards;
    pointer-events: none;
}

/*=========================================
ANIMATIONS
=========================================*/

@keyframes glassAppear {
    from {
        opacity: 0;
        transform: translateY(15px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes iconFloat {
    0%,100% {
        transform: translateY(0);
    }

    50% {
        transform: translateY(-6px);
    }
}

@keyframes sparkleGlow {
    0%,100% {
        opacity: .55;
        transform: scale(.85) rotate(0deg);
    }

    50% {
        opacity: 1;
        transform: scale(1.15) rotate(15deg);
    }
}

@keyframes rippleAnimation {
    to {
        transform: scale(1);
        opacity: 0;
    }
}

/*=========================================
RESPONSIVE DESIGN
=========================================*/

@media (hover:hover) and (pointer:fine) {

    .folder-card-link:hover .folder-card {
        transform: translateY(-5px);

        border-color: rgba(147,197,253,.7);

        box-shadow: 0 14px 32px rgba(37,99,235,.13);
    }

    .folder-card-link:hover .folder-icon-wrap {
        transform: scale(1.05);
    }

}

@media (max-width:480px) {

    .page-container {
        padding-top: 18px;
    }

    .page-header {
        padding: 15px;
        gap: 12px;
        border-radius: 19px;
    }

    .header-icon {
        width: 47px;
        height: 47px;
        border-radius: 15px;
        font-size: 20px;
    }

    .header-content p {
        font-size: 12px;
    }

    .folder-card {
        border-radius: 19px;
    }

    .folder-card .card-body {
        padding: 22px 9px;
    }

    .folder-icon-wrap {
        width: 65px;
        height: 65px;
        border-radius: 20px;
        font-size: 31px;
    }

    .folder-card h5 {
        font-size: 14px;
    }

    .open-folder-badge {
        gap: 5px;
        padding: 8px 9px;
        font-size: 10px;
    }

    .coming-soon-glass {
        padding: 30px 18px;
        border-radius: 23px;
    }

    .glass-icon-wrap {
        width: 84px;
        height: 84px;
    }

    .glass-icon {
        border-radius: 25px;
        font-size: 36px;
    }

    .coming-description {
        font-size: 13px;
    }

    .glass-back-btn {
        padding: 12px 19px;
    }

}

@media (prefers-reduced-motion:reduce) {

    .coming-soon-glass,
    .glass-icon,
    .icon-sparkle,
    .folder-card,
    .folder-icon-wrap,
    .glass-back-btn,
    .subject-back-btn {
        animation: none !important;
        transition: none !important;
    }

}

</style>

</head>

<body>

<div class="container page-container">

    <!-- PAGE HEADER -->

    <div class="page-header">

        <div class="header-icon">
            <i class="fa-solid fa-folder-open"></i>
        </div>

        <div class="header-content">

            <h2>
                <?php
                echo htmlspecialchars(
                    $subject,
                    ENT_QUOTES,
                    'UTF-8'
                );
                ?>
                Folders
            </h2>

            <p>
                Explore your study materials and notes
            </p>

        </div>

    </div>


    <!-- FOLDERS -->

    <div class="row">

        <?php if (count($folders) == 0) { ?>

            <!-- COMING SOON GLASS CARD -->

            <div class="col-12">

                <div class="coming-soon-glass">

                    <div class="glass-icon-wrap">

                        <div class="glass-icon">
                            <i class="fa-solid fa-folder-open"></i>
                        </div>

                        <span class="icon-sparkle sparkle-one">✦</span>
                        <span class="icon-sparkle sparkle-two">✧</span>

                    </div>

                    <div class="coming-soon-label">

                        <span class="status-dot"></span>

                        STUDY MATERIAL UPDATE

                    </div>

                    <h3 class="coming-title">
                        Coming <span>Soon!</span>
                    </h3>

                    <p class="coming-description">

                        इस विषय के लिए स्टडी मटेरियल
                        बहुत जल्द जोड़ा जाएगा।

                        <br>

                        <strong>
                            नए Notes और Study Materials
                        </strong>

                        के लिए जुड़े रहें।

                    </p>

                    <div class="coming-divider"></div>

                    <div class="coming-footer">

                        <i class="fa-solid fa-book-open"></i>

                        <span>
                            Learn More • Achieve More
                        </span>

                    </div>

                    <a
                        href="index.php"
                        class="glass-back-btn ripple-target"
                    >

                        <i class="fa-solid fa-arrow-left"></i>

                        <span>Back to Subjects</span>

                    </a>

                </div>

            </div>

        <?php } else { ?>

            <?php foreach ($folders as $folder) { ?>

                <div class="col-xl-3 col-lg-4 col-md-6 col-sm-6 col-6 mb-4">

                    <a
                        href="materials.php?subject=<?php echo urlencode($subject); ?>&folder=<?php echo urlencode($folder['folder_name']); ?>"
                        class="folder-card-link"
                    >

                        <div class="card folder-card ripple-target">

                            <div class="card-body text-center">

                                <div class="folder-icon-wrap">

                                    <i class="fa-solid fa-folder"></i>

                                </div>

                                <h5>

                                    <?php
                                    echo htmlspecialchars(
                                        $folder['folder_name'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    );
                                    ?>

                                </h5>

                                <p class="file-count mb-3">

                                    <i class="fa-solid fa-file-lines me-1"></i>

                                    <?php echo (int) $folder['total']; ?>

                                    Files

                                </p>

                                <span class="open-folder-badge">

                                    <i class="fa-solid fa-arrow-up-right-from-square"></i>

                                    Open Folder

                                </span>

                            </div>

                        </div>

                    </a>

                </div>

            <?php } ?>

        <?php } ?>

    </div>


    <!-- BACK TO SUBJECTS -->

    <div class="bottom-back-wrap">

        <a
            href="index.php"
            class="subject-back-btn ripple-target"
        >

            <i class="fa-solid fa-arrow-left"></i>

            Back to Subjects

        </a>

    </div>

</div>


<!-- BOOTSTRAP JS -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>


<!-- CARD HOVER + RIPPLE TOUCH EFFECT -->

<script>

(function () {

    "use strict";

    document.querySelectorAll(".folder-card").forEach(function (card) {

        card.addEventListener("mouseenter", function () {
            this.style.boxShadow =
                "0 14px 32px rgba(37,99,235,.13)";
        });

        card.addEventListener("mouseleave", function () {
            this.style.boxShadow =
                "0 7px 24px rgba(15,23,42,.055)";
        });

    });


    document.querySelectorAll(".ripple-target").forEach(function (element) {

        element.addEventListener("pointerdown", function (event) {

            if (window.matchMedia(
                "(prefers-reduced-motion: reduce)"
            ).matches) {
                return;
            }

            const rect = element.getBoundingClientRect();

            const size = Math.max(rect.width, rect.height) * 1.5;

            const ripple = document.createElement("span");

            ripple.className = "ripple-wave";

            ripple.style.width = size + "px";
            ripple.style.height = size + "px";

            ripple.style.left =
                (event.clientX - rect.left - size / 2) + "px";

            ripple.style.top =
                (event.clientY - rect.top - size / 2) + "px";

            element.appendChild(ripple);

            ripple.addEventListener("animationend", function () {
                ripple.remove();
            });

        });

    });

})();

</script>


<!-- COMMON FIXED BOTTOM NAVIGATION -->

<?php require_once __DIR__ . '/../bottom_nav.php'; ?>


<!-- GLOBAL LANGUAGE SCRIPT -->

<script src="/student/global-language.js"></script>

</body>
</html>
