<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

/*
=========================================================
PJMC STUDENT ERP
Homework - Subject

File:
student/homework/subject.php
=========================================================
*/


/*
=========================================================
STUDENT SESSION
=========================================================
*/

if (session_status() === PHP_SESSION_NONE) {

    session_name('PJMC_STUDENT_SESSION');

    session_start();

}


/*
=========================================================
LOGIN CHECK
=========================================================
*/

if (!isset($_SESSION['student_id'])) {

    header("Location: ../login.php");

    exit;

}


/*
=========================================================
DATABASE
=========================================================
*/

require_once("../../config.php");


/*
=========================================================
STUDENT
=========================================================
*/

$studentId =
    (int)$_SESSION['student_id'];


$stmt = $conn->prepare("

    SELECT
        class,
        student_name

    FROM students

    WHERE id = ?

    LIMIT 1

");


$stmt->execute([

    $studentId

]);


$student =
    $stmt->fetch(
        PDO::FETCH_ASSOC
    );


if (!$student) {

    session_destroy();

    header("Location: ../login.php");

    exit;

}


$class =
    trim(
        (string)$student['class']
    );


/*
=========================================================
SUBJECT
=========================================================
*/

$subject =
    trim(
        $_GET['subject'] ?? ''
    );


if ($subject === '') {

    header("Location: index.php");

    exit;

}


/*
=========================================================
LOAD HOMEWORK
=========================================================

IMPORTANT:

1. Multiple class supported

Example:

8,9,10

Student class:

8

=> homework दिखेगा


2. Other supported

Admin में अगर Other चुनकर
other_subject = Hindi किया गया है,

database में subject = Hindi होगा।

इसलिए:

subject=Other

पर Mathematics, Science,
Social Science को छोड़कर बाकी
सभी subjects दिखाए जाएंगे।

=========================================================
*/


if (
    strcasecmp(
        $subject,
        'Other'
    ) === 0
) {


    /*
    =====================================================
    OTHER SUBJECTS
    =====================================================
    */

    $stmt = $conn->prepare("

        SELECT *

        FROM homework

        WHERE FIND_IN_SET(

            ?,

            REPLACE(
                TRIM(class),
                ' ',
                ''
            )

        ) > 0

        AND subject NOT IN (

            'Mathematics',
            'Science',
            'Social Science'

        )

        ORDER BY
            created_at DESC,
            id DESC

    ");


    $stmt->execute([

        $class

    ]);


} else {


    /*
    =====================================================
    NORMAL SUBJECT
    =====================================================
    */

    $stmt = $conn->prepare("

        SELECT *

        FROM homework

        WHERE FIND_IN_SET(

            ?,

            REPLACE(
                TRIM(class),
                ' ',
                ''
            )

        ) > 0

        AND subject = ?

        ORDER BY
            created_at DESC,
            id DESC

    ");


    $stmt->execute([

        $class,

        $subject

    ]);

}


$homeworks =
    $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );


?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width,initial-scale=1"
>


<title>

<?php

echo htmlspecialchars(
    $subject
);

?>

Homework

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

body{

    background:#eef3fb;

}


/*=========================================================
SUBJECT HEADER
=========================================================*/

.subject-header{

    position:relative;

    overflow:hidden;

    background:
    linear-gradient(
        135deg,
        #0d6efd,
        #6610f2
    );

    color:#fff;

    border-radius:22px;

    padding:25px;

    margin-bottom:25px;

    box-shadow:
    0 10px 30px
    rgba(13,110,253,.22);

}


.subject-header::before{

    content:"";

    position:absolute;

    width:220px;

    height:220px;

    border-radius:50%;

    right:-80px;

    top:-130px;

    background:
    rgba(255,255,255,.10);

}


.subject-header-content{

    position:relative;

    z-index:2;

}


/*=========================================================
HOMEWORK CARD
=========================================================*/

.homework-card{

    border:none;

    border-radius:20px;

    box-shadow:
    0 5px 20px
    rgba(0,0,0,.08);

    transition:.3s;

    overflow:hidden;

}


.homework-card:hover{

    transform:
    translateY(-4px);

    box-shadow:
    0 15px 35px
    rgba(13,110,253,.20);

}


/*=========================================================
BADGES
=========================================================*/

.class-badge{

    display:inline-flex;

    align-items:center;

    gap:5px;

    padding:7px 11px;

    border-radius:10px;

    color:#0d6efd;

    background:#eaf2ff;

    font-size:11px;

    font-weight:800;

}


.subject-badge{

    display:inline-flex;

    align-items:center;

    gap:5px;

    padding:7px 11px;

    border-radius:10px;

    color:#4338ca;

    background:#eef2ff;

    font-size:11px;

    font-weight:800;

}


.pdf-badge{

    padding:7px 11px;

    border-radius:10px;

    font-size:11px;

    font-weight:800;

}


/*=========================================================
DESCRIPTION
=========================================================*/

.description-box{

    padding:16px;

    border-radius:15px;

    background:#f8faff;

    border:1px solid #e8edf5;

}


/*=========================================================
EMPTY
=========================================================*/

.empty-card{

    border:none;

    border-radius:22px;

    background:#fff;

    box-shadow:
    0 8px 25px
    rgba(0,0,0,.08);

    padding:60px 30px;

    text-align:center;

}


/*=========================================================
MOBILE
=========================================================*/

@media(max-width:768px){

    .subject-header{

        padding:20px;

        border-radius:18px;

    }


    .subject-header h2{

        font-size:22px;

    }


    .homework-card{

        border-radius:18px;

    }


    .homework-card
    .card-body{

        padding:18px !important;

    }


    .homework-title{

        font-size:19px;

    }

}



/* =========================================================
   PREMIUM GLASS UI + TOUCH FEEDBACK (visual-only layer)
   Existing PHP, queries, routes, and homework actions stay intact.
========================================================= */
:root {
    --glass-ink: #17223b;
    --glass-blue: #2764f5;
    --glass-purple: #7651e8;
    --glass-border: rgba(255,255,255,.76);
    --glass-shadow: 0 18px 48px rgba(36, 56, 110, .10);
}

html {
    scroll-behavior: smooth;
    -webkit-tap-highlight-color: transparent;
}

body {
    color: var(--glass-ink);
    background:
        radial-gradient(ellipse at 7% 4%, rgba(93, 131, 255, .18), transparent 32rem),
        radial-gradient(ellipse at 95% 16%, rgba(167, 109, 255, .15), transparent 29rem),
        radial-gradient(ellipse at 48% 100%, rgba(94, 202, 255, .10), transparent 35rem),
        linear-gradient(135deg, #f7f9ff 0%, #eef3fc 48%, #f8f5ff 100%);
    background-attachment: fixed;
    min-height: 100vh;
    overflow-x: hidden;
}

.container.py-4 {
    position: relative;
    isolation: isolate;
}

.subject-header {
    border: 1px solid rgba(255,255,255,.40);
    background:
        radial-gradient(circle at 88% 8%, rgba(255,255,255,.25), transparent 17rem),
        linear-gradient(128deg, rgba(25, 105, 245, .94), rgba(105, 65, 220, .91));
    -webkit-backdrop-filter: blur(22px) saturate(145%);
    backdrop-filter: blur(22px) saturate(145%);
    box-shadow: 0 22px 55px rgba(54, 83, 190, .24), inset 0 1px 0 rgba(255,255,255,.24);
    isolation: isolate;
    animation: glassHeaderIn .72s cubic-bezier(.2,.75,.25,1) both, glassHeaderGlow 6s ease-in-out 1s infinite;
}

.subject-header::before {
    pointer-events: none;
    border: 1px solid rgba(255,255,255,.17);
    box-shadow: 0 0 45px rgba(255,255,255,.07);
}

.subject-header::after {
    content: "";
    position: absolute;
    z-index: 1;
    top: -35%;
    left: -65%;
    width: 42%;
    height: 170%;
    pointer-events: none;
    transform: skewX(-22deg);
    background: linear-gradient(90deg, transparent, rgba(255,255,255,.19), transparent);
    animation: glassShine 8s ease-in-out 1s infinite;
}

.subject-header-content { z-index: 2; }

.homework-card,
.empty-card {
    position: relative;
    isolation: isolate;
    overflow: hidden;
    border: 1px solid var(--glass-border) !important;
    background: linear-gradient(145deg, rgba(255,255,255,.88), rgba(255,255,255,.67)) !important;
    -webkit-backdrop-filter: blur(24px) saturate(135%);
    backdrop-filter: blur(24px) saturate(135%);
    box-shadow: var(--glass-shadow), inset 0 1px 0 rgba(255,255,255,.88);
    transition: transform .26s cubic-bezier(.2,.75,.25,1), box-shadow .26s ease, border-color .26s ease, background .26s ease;
    transform: translateZ(0);
    will-change: transform;
}

.homework-card::before,
.empty-card::before {
    content: "";
    position: absolute;
    inset: 0 0 auto 0;
    height: 1px;
    pointer-events: none;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,.98), transparent);
    z-index: 1;
}

.homework-card > .card-body,
.empty-card > * {
    position: relative;
    z-index: 2;
}

.homework-card {
    animation: glassCardIn .62s cubic-bezier(.2,.75,.25,1) both;
    animation-delay: calc(var(--card-index, 0) * 65ms);
}

.homework-card:hover {
    transform: translateY(-5px) scale(1.004);
    border-color: rgba(123, 151, 255, .55) !important;
    box-shadow: 0 24px 54px rgba(47, 83, 179, .16), 0 0 0 1px rgba(255,255,255,.6) inset;
}

.homework-card:active,
.homework-card.is-pressed {
    transform: scale(.988);
    box-shadow: 0 10px 25px rgba(47,83,179,.14), inset 0 1px 0 rgba(255,255,255,.9);
}

.class-badge,
.subject-badge,
.pdf-badge {
    border: 1px solid rgba(255,255,255,.82);
    box-shadow: 0 4px 12px rgba(42,67,125,.06), inset 0 1px 0 rgba(255,255,255,.75);
    -webkit-backdrop-filter: blur(10px);
    backdrop-filter: blur(10px);
    transition: transform .2s ease, box-shadow .2s ease;
}

.subject-badge { background: rgba(224,231,255,.78); }
.class-badge { background: rgba(219,234,254,.80); }

.description-box {
    position: relative;
    overflow: hidden;
    background: rgba(247,250,255,.72);
    border: 1px solid rgba(255,255,255,.9);
    -webkit-backdrop-filter: blur(16px);
    backdrop-filter: blur(16px);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.9), 0 8px 22px rgba(44,65,120,.045);
}

.homework-card hr {
    border-color: rgba(113,131,174,.18);
    opacity: 1;
}

.homework-card .btn,
.empty-card .btn,
.container > .mb-4 .btn {
    position: relative;
    isolation: isolate;
    overflow: hidden;
    min-height: 44px;
    padding: 11px 17px;
    border-radius: 14px;
    font-weight: 750;
    letter-spacing: .1px;
    -webkit-tap-highlight-color: transparent;
    box-shadow: 0 7px 17px rgba(30,78,180,.13), inset 0 1px 0 rgba(255,255,255,.20);
    transition: transform .18s cubic-bezier(.2,.75,.25,1), box-shadow .2s ease, filter .2s ease;
}

.homework-card .btn-primary,
.empty-card .btn-primary,
.container > .mb-4 .btn-primary {
    border: 1px solid rgba(255,255,255,.22);
    background: linear-gradient(125deg, #2875f5, #6652e8);
}

.homework-card .btn:hover,
.empty-card .btn:hover,
.container > .mb-4 .btn:hover {
    filter: brightness(1.045);
    transform: translateY(-2px);
    box-shadow: 0 12px 24px rgba(39, 80, 184, .20), inset 0 1px 0 rgba(255,255,255,.25);
}

.homework-card .btn:active,
.empty-card .btn:active,
.container > .mb-4 .btn:active,
.homework-card .btn.is-pressed,
.empty-card .btn.is-pressed,
.container > .mb-4 .btn.is-pressed {
    transform: scale(.965);
    filter: brightness(.98);
    box-shadow: 0 4px 10px rgba(39,80,184,.16), inset 0 1px 2px rgba(0,0,0,.07);
}

.touch-ripple-target {
    position: relative;
    overflow: hidden;
    touch-action: manipulation;
    -webkit-tap-highlight-color: transparent;
}

.touch-ripple {
    position: absolute;
    z-index: 5;
    display: block;
    width: 14px;
    height: 14px;
    border-radius: 50%;
    pointer-events: none;
    transform: translate(-50%, -50%) scale(0);
    background: radial-gradient(circle, rgba(91,133,255,.24), rgba(145,117,255,.12) 62%, transparent 72%);
    animation: touchRipple .62s ease-out forwards;
}

.homework-card .btn .touch-ripple,
.empty-card .btn .touch-ripple,
.container > .mb-4 .btn .touch-ripple {
    background: radial-gradient(circle, rgba(255,255,255,.64), rgba(255,255,255,.20) 58%, transparent 74%);
}

.empty-card { padding: 60px 30px; }

/* Keep touch devices responsive without relying on hover. */
@media (hover: none) {
    .homework-card:hover {
        transform: none;
        box-shadow: var(--glass-shadow), inset 0 1px 0 rgba(255,255,255,.88);
    }
    .homework-card:active { transform: scale(.988); }
    .homework-card .btn:hover,
    .empty-card .btn:hover,
    .container > .mb-4 .btn:hover { transform: none; }
}

@keyframes glassHeaderIn {
    from { opacity: 0; transform: translateY(-12px) scale(.985); }
    to { opacity: 1; transform: translateY(0) scale(1); }
}

@keyframes glassHeaderGlow {
    0%, 100% { box-shadow: 0 22px 55px rgba(54,83,190,.22), inset 0 1px 0 rgba(255,255,255,.24); }
    50% { box-shadow: 0 25px 62px rgba(91,73,209,.29), inset 0 1px 0 rgba(255,255,255,.30); }
}

@keyframes glassShine {
    0%, 16% { left: -65%; opacity: 0; }
    24% { opacity: 1; }
    42%, 100% { left: 140%; opacity: 0; }
}

@keyframes glassCardIn {
    from { opacity: 0; transform: translateY(17px) scale(.985); }
    to { opacity: 1; transform: translateY(0) scale(1); }
}

@keyframes touchRipple {
    to { opacity: 0; transform: translate(-50%, -50%) scale(18); }
}

@media (max-width: 768px) {
    .subject-header { border-radius: 20px; }
    .homework-card { border-radius: 20px; }
    .homework-card .btn, .empty-card .btn { min-height: 46px; }
    .description-box { padding: 14px; }
}

@media (prefers-reduced-motion: reduce) {
    html { scroll-behavior: auto; }
    .subject-header, .homework-card { animation: none !important; }
    .subject-header::after { animation: none !important; }
    .homework-card, .empty-card, .btn, .class-badge, .subject-badge { transition: none !important; }
    .touch-ripple { display: none !important; }
}

</style>

</head>


<body>


<div class="container py-4">


<!--=======================================================
BACK BUTTON
========================================================-->

<div class="mb-4">

<a
    href="index.php"
    class="btn btn-secondary"
>

<i class="fa-solid fa-arrow-left"></i>

Back

</a>

</div>


<!--=======================================================
HEADER
========================================================-->

<div class="subject-header">

<div class="subject-header-content">

<div
    class="
        d-flex
        justify-content-between
        align-items-center
        gap-3
        flex-wrap
    "
>


<div>

<h2 class="mb-1">

<?php

if (
    strcasecmp(
        $subject,
        'Other'
    ) === 0
) {

?>

📚 Other Homework

<?php

} else {

?>

📚

<?php

echo htmlspecialchars(
    $subject
);

?>

Homework

<?php

}

?>

</h2>


<p class="mb-0">

Class

<strong>

<?php

echo htmlspecialchars(
    $class
);

?>

</strong>

के लिए उपलब्ध Homework

</p>

</div>


<div>

<span
    class="
        badge
        bg-light
        text-primary
        fs-6
        px-3
        py-2
    "
>

<?php

echo count(
    $homeworks
);

?>

Homework

</span>

</div>


</div>

</div>

</div>


<!--=======================================================
HOMEWORK LIST
========================================================-->

<?php

if (
    count($homeworks) > 0
) {


    foreach (
        $homeworks
        as $row
    ) {

?>


<!--=====================================================
HOMEWORK CARD
======================================================-->

<div class="card homework-card mb-4">

<div class="card-body p-4">


<!--===================================================
TOP
====================================================-->

<div
    class="
        d-flex
        justify-content-between
        align-items-start
        gap-3
        flex-wrap
    "
>


<div>

<h4
    class="
        homework-title
        fw-bold
        mb-2
    "
>

<i
    class="
        fa-solid
        fa-book-open
        text-primary
    "
></i>

<?php

echo htmlspecialchars(
    $row['title']
);

?>

</h4>


<div class="d-flex flex-wrap gap-2">


<span class="subject-badge">

<i class="fa-solid fa-book"></i>

<?php

echo htmlspecialchars(
    $row['subject']
);

?>

</span>


<span class="class-badge">

<i class="fa-solid fa-users"></i>

Class

<?php

echo htmlspecialchars(
    $row['class']
);

?>

</span>


<?php

if (
    $row['pdf_file'] != ''
) {

?>

<span
    class="
        badge
        bg-danger
        pdf-badge
    "
>

<i class="fa-solid fa-file-pdf"></i>

PDF

</span>

<?php

} else {

?>

<span
    class="
        badge
        bg-success
        pdf-badge
    "
>

<i class="fa-solid fa-file-lines"></i>

TEXT

</span>

<?php

}

?>

</div>

</div>


<!--===================================================
DUE DATE
====================================================-->

<div>

<?php

if (
    !empty(
        $row['due_date']
    )
) {

?>

<span
    class="
        badge
        bg-warning
        text-dark
        p-2
    "
>

<i class="fa-solid fa-calendar-days"></i>

Last Date:

<?php

echo date(
    "d M Y",
    strtotime(
        $row['due_date']
    )
);

?>

</span>

<?php

} else {

?>

<span
    class="
        badge
        bg-light
        text-secondary
        p-2
    "
>

No Due Date

</span>

<?php

}

?>

</div>


</div>


<hr>


<!--===================================================
DESCRIPTION
====================================================-->

<div class="description-box mb-4">

<?php

if (
    trim(
        $row['description']
    ) != ''
) {

    echo nl2br(
        htmlspecialchars(
            $row['description']
        )
    );

} else {

?>

<span class="text-muted">

कोई विवरण उपलब्ध नहीं।

</span>

<?php

}

?>

</div>


<!--===================================================
BUTTONS
====================================================-->

<div
    class="
        d-flex
        gap-2
        flex-wrap
    "
>


<a
    href="view.php?id=<?php

        echo (int)$row['id'];

    ?>"
    class="btn btn-primary"
>

<i class="fa-solid fa-eye"></i>

View Homework

</a>


<?php

if (
    $row['pdf_file'] != ''
) {

?>

<?php

}

?>


</div>


</div>

</div>


<?php

    }

} else {

?>


<!--=======================================================
NO HOMEWORK
========================================================-->

<div class="empty-card">


<div
    style="
        font-size:70px;
    "
>

📚

</div>


<h2 class="mt-3 text-primary">

होमवर्क उपलब्ध नहीं

</h2>


<p class="lead mt-3">

😊 इस समय

<?php

if (
    strcasecmp(
        $subject,
        'Other'
    ) === 0
) {

?>

Other category में

<?php

} else {

?>

इस विषय के लिए

<?php

}

?>

<b>

कोई नया होमवर्क जारी नहीं किया गया है।

</b>

</p>


<hr>


<p class="text-muted">

शिक्षक द्वारा नया होमवर्क जारी होते ही
वह यहाँ स्वतः दिखाई देगा।

</p>


<div
    class="
        alert
        alert-warning
        mt-4
        rounded-4
    "
>

🌟

<b>

"नियमित अध्ययन ही सफलता की
सबसे मजबूत नींव है।"

</b>

<br><br>

📘 तब तक अपनी पुरानी पढ़ाई दोहराएँ
और अगले होमवर्क के लिए तैयार रहें।

</div>


<a
    href="index.php"
    class="
        btn
        btn-primary
        btn-lg
        mt-3
    "
>

<i class="fa-solid fa-arrow-left"></i>

वापस जाएँ

</a>


</div>


<?php

}

?>

</div>


<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>


<script>
/* =========================================================
   PREMIUM CARD + TOUCH FEEDBACK
   Visual effects only. Navigation and actions remain unchanged.
========================================================= */
(function () {
    'use strict';

    const cards = document.querySelectorAll('.homework-card');
    const targets = document.querySelectorAll(
        '.homework-card, .homework-card .btn, .empty-card .btn, .container > .mb-4 .btn'
    );

    cards.forEach(function (card, index) {
        card.style.setProperty('--card-index', String(Math.min(index, 8)));
    });

    targets.forEach(function (target) {
        target.classList.add('touch-ripple-target');
    });

    let pressedTarget = null;
    let pressTimer = null;

    document.addEventListener('pointerdown', function (event) {
        const target = event.target.closest(
            '.homework-card .btn, .empty-card .btn, .container > .mb-4 .btn, .homework-card'
        );
        if (!target) return;

        if (pressedTarget) pressedTarget.classList.remove('is-pressed');
        pressedTarget = target;
        target.classList.add('is-pressed');
        window.clearTimeout(pressTimer);
        pressTimer = window.setTimeout(function () {
            if (pressedTarget) pressedTarget.classList.remove('is-pressed');
            pressedTarget = null;
        }, 700);

        const rect = target.getBoundingClientRect();
        const ripple = document.createElement('span');
        ripple.className = 'touch-ripple';
        ripple.setAttribute('aria-hidden', 'true');
        ripple.style.left = (event.clientX - rect.left) + 'px';
        ripple.style.top = (event.clientY - rect.top) + 'px';
        target.appendChild(ripple);
        ripple.addEventListener('animationend', function () {
            ripple.remove();
        }, { once: true });
        window.setTimeout(function () {
            if (ripple.isConnected) ripple.remove();
        }, 900);
    }, { passive: true });

    function releasePress() {
        window.clearTimeout(pressTimer);
        if (pressedTarget) pressedTarget.classList.remove('is-pressed');
        pressedTarget = null;
    }

    document.addEventListener('pointerup', releasePress, { passive: true });
    document.addEventListener('pointercancel', releasePress, { passive: true });
    window.addEventListener('blur', releasePress);
})();
</script>


<!--=======================================================
BOTTOM NAV
========================================================-->

<?php

require_once __DIR__ . '/../bottom_nav.php';

?>


</body>

</html>