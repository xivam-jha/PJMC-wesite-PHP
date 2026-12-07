<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()==PHP_SESSION_NONE){
    session_name('PJMC_STUDENT_SESSION');
session_start();
}

if(!isset($_SESSION['student_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

/*=========================================
STUDENT DETAILS
=========================================*/

$stmt=$conn->prepare("
SELECT class,student_name
FROM students
WHERE id=?
LIMIT 1
");

$stmt->execute([$_SESSION['student_id']]);

$student=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$student){
    session_destroy();
    header("Location:../login.php");
    exit;
}

$class=$student['class'];

/*=========================================
SUBJECT LIST
=========================================*/

$subjects=[
    "Mathematics",
    "Science",
    "English",
    "Hindi",
    "Social Science",
    "Maithili",
    "Physics",
    "Chemistry",
    "Biology",
    "History",
    "Geography",
    "Political Science",
    "Economics",
    "Business Studies",
    "Accountancy"
];

?>
<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>

Study Materials

</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link rel="stylesheet" href="../assets/css/student.css">

<style>

body{

background:#eef3fb;

}

.subject-card{

border:none;

border-radius:18px;

box-shadow:0 5px 15px rgba(0,0,0,.08);

transition:.3s;

cursor:pointer;

}

.subject-card:hover{

transform:translateY(-5px);

}

</style>

<style id="pjmc-study-glass-style">
/* ===== PREMIUM GLASS LOOK (visual only, PHP/links untouched) ===== */
body{
    min-height:100vh;
    background:
        radial-gradient(ellipse at 8% 4%,rgba(115,153,255,.26),transparent 36%),
        radial-gradient(ellipse at 94% 24%,rgba(174,134,255,.20),transparent 34%),
        radial-gradient(ellipse at 50% 100%,rgba(88,210,205,.16),transparent 38%),
        linear-gradient(145deg,#f5f8ff 0%,#edf2ff 48%,#f7f4ff 100%)!important;
    background-attachment:fixed!important;
    -webkit-tap-highlight-color:transparent;
}
.main-content{position:relative;z-index:1}

.subject-card{
    position:relative;
    isolation:isolate;
    height:100%;
    border:1px solid rgba(255,255,255,.75)!important;
    border-radius:24px!important;
    background:rgba(255,255,255,.55)!important;
    -webkit-backdrop-filter:blur(18px) saturate(150%);
    backdrop-filter:blur(18px) saturate(150%);
    box-shadow:0 14px 34px rgba(38,60,115,.12),inset 0 1px 0 rgba(255,255,255,.95)!important;
    transition:transform .22s ease,box-shadow .22s ease!important;
}
.subject-card:hover{
    transform:translateY(-4px);
    box-shadow:0 20px 44px rgba(38,70,140,.20),inset 0 1px 0 #fff!important;
}
.subject-card:active{transform:scale(.97)}
.subject-card .card-body{position:relative;z-index:1}
.subject-card .fa-folder-open{
    filter:drop-shadow(0 6px 10px rgba(40,70,140,.18));
    transition:color .2s ease;
}
.subject-card h5{font-weight:800;letter-spacing:-.01em;overflow-wrap:anywhere}
.subject-card .badge{
    border:1px solid rgba(255,255,255,.7);
    border-radius:999px;
    padding:6px 11px;
    box-shadow:0 4px 10px rgba(40,60,110,.08);
}

/* header + information panel in glass too */
.container-fluid>.d-flex>div>h2{font-weight:800;letter-spacing:-.02em;color:#1a2850}
.container-fluid>.card{
    border:1px solid rgba(255,255,255,.75)!important;
    border-radius:22px!important;
    background:rgba(255,255,255,.58)!important;
    -webkit-backdrop-filter:blur(18px) saturate(145%);
    backdrop-filter:blur(18px) saturate(145%);
    box-shadow:0 12px 30px rgba(38,60,115,.10),inset 0 1px 0 rgba(255,255,255,.95)!important;
}
.container-fluid hr{opacity:.3}

/* ===== MOBILE: ek row me 2 cards ===== */
.subject-grid{--bs-gutter-x:.8rem;--bs-gutter-y:.8rem}
.subject-grid>[class*="col-"]{margin-bottom:0!important}
.subject-grid>[class*="col-"]>a{display:block;height:100%}
@media(max-width:575.98px){
    .container-fluid{padding-left:12px;padding-right:12px}
    .subject-grid{--bs-gutter-x:.65rem;--bs-gutter-y:.65rem}
    .subject-card{border-radius:20px!important}
    .subject-card .card-body{padding:16px 8px!important}
    .subject-card .fa-folder-open{font-size:2.1rem!important;margin-bottom:.55rem!important}
    .subject-card h5{font-size:.95rem;margin-bottom:.25rem}
    .subject-card p{font-size:.78rem}
    .subject-card .badge{font-size:.68rem;padding:5px 9px}
}
@supports not ((backdrop-filter:blur(1px)) or (-webkit-backdrop-filter:blur(1px))){
    .subject-card,.container-fluid>.card{background:rgba(255,255,255,.86)!important}
}
</style>
<style id="pjmc-card-water-wave-style">
/* Poore subject card par paani ki lehar.
   Card ke apne ::before/::after (upar ki patti, glow) use me hain,
   isliye lehar alag div layers se banti hai. Paani ~90% tak chadhta hai,
   upar ~10% khali rehta hai jisme tez lehar chalti hai. */
.subject-card{
    overflow:hidden;
    touch-action:manipulation;
    -webkit-tap-highlight-color:transparent;
}
.subject-card .pjmc-wave-layer{
    position:absolute;
    left:0;
    top:100%;
    width:200%;
    height:200%;
    z-index:0;
    pointer-events:none;
    background-repeat:repeat-x,no-repeat;
    background-size:25% 6%,100% 95%;
    background-position:0 0,0 100%;
    transition:top .45s cubic-bezier(.22,.75,.28,1);
    will-change:top,transform;
}
.subject-card .pjmc-wave-layer.pjmc-wave-back{
    opacity:.6;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 14' preserveAspectRatio='none'%3E%3Cpath d='M0 7 C12.5 14 37.5 14 50 7 S87.5 0 100 7 V14 H0 Z' fill='%2366e6ff'/%3E%3C/svg%3E"),linear-gradient(180deg,#66e6ff 0%,#2fa8ff 100%);
}
.subject-card .pjmc-wave-layer.pjmc-wave-front{
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 14' preserveAspectRatio='none'%3E%3Cpath d='M0 7 C12.5 0 37.5 0 50 7 S87.5 14 100 7 V14 H0 Z' fill='%2300d7ff'/%3E%3C/svg%3E"),linear-gradient(180deg,#00d7ff 0%,#168cff 45%,#006cff 100%);
}
.subject-card.pjmc-wave-active .pjmc-wave-layer.pjmc-wave-back{
    top:1%;
    animation:pjmcCardWaveBack .75s linear infinite;
}
.subject-card.pjmc-wave-active .pjmc-wave-layer.pjmc-wave-front{
    top:-1%;
    animation:pjmcCardWaveFront .95s linear infinite;
}
/* card ka text paani ke upar saaf dikhe */
.subject-card.pjmc-wave-active h4,
.subject-card.pjmc-wave-active p,
.subject-card.pjmc-wave-active .text-dark,
.subject-card.pjmc-wave-active .text-muted,
.subject-card.pjmc-wave-active .fa-folder-open{
    color:#fff!important;
}
@keyframes pjmcCardWaveFront{
    0%{transform:translate(0,0)}
    50%{transform:translate(-25%,-1.5%)}
    100%{transform:translate(-50%,0)}
}
@keyframes pjmcCardWaveBack{
    0%{transform:translate(-50%,0)}
    50%{transform:translate(-25%,1.5%)}
    100%{transform:translate(0,0)}
}
</style>

</head>

<body>


<div class="main-content">


<div class="container-fluid mt-4">

<div class="d-flex justify-content-between align-items-center mb-4">

<div>

<h2>

<i class="fa-solid fa-book-open text-primary"></i>

Study Materials

</h2>

<p class="text-muted">

Welcome,

<b><?php echo htmlspecialchars($student['student_name']); ?></b>

| Class <?php echo htmlspecialchars($class); ?>

</p>

</div>

</div>

<div class="row subject-grid">
<?php

$colors=[
"primary",
"success",
"warning",
"danger",
"info",
"secondary"
];

$countStmt=$conn->prepare("
SELECT COUNT(*)
FROM study_material
WHERE FIND_IN_SET(?, class)
AND subject=?
");

$i=0;

foreach($subjects as $subject){

$countStmt->execute([
$class,
$subject
]);

$total=$countStmt->fetchColumn();

$color=$colors[$i % count($colors)];

?>

<div class="col-6 col-md-4 col-xl-3">

<a
href="folders.php?subject=<?php echo urlencode($subject); ?>"
style="text-decoration:none;">

<div class="card subject-card">

<div class="card-body text-center">

<i class="fa-solid fa-folder-open fa-3x text-<?php echo $color; ?> mb-3"></i>

<h5 class="text-dark">

<?php echo htmlspecialchars($subject); ?>

</h5>

<p class="text-muted mb-0">

<?php echo $total; ?>

Materials

</p>

<?php if($total>0){ ?>

<span class="badge bg-success mt-2">

Available

</span>

<?php }else{ ?>

<span class="badge bg-secondary mt-2">

No Material

</span>

<?php } ?>

</div>

</div>

</a>

</div>

<?php

$i++;

}

?>

</div>

<hr class="my-4">

<div class="card shadow-sm">

<div class="card-body">

<h5>

<i class="fa-solid fa-circle-info text-primary"></i>

Information

</h5>

<p class="mb-0">

Only study materials available for your class are shown here.
Click any subject to view its folders and files.

</p>

</div>

</div>
</div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>

/*=========================
CARD HOVER EFFECT
=========================*/

document.querySelectorAll(".subject-card").forEach(function(card){

card.addEventListener("mouseenter",function(){

this.style.boxShadow="0 20px 44px rgba(38,70,140,.20), inset 0 1px 0 #fff";

});

card.addEventListener("mouseleave",function(){

this.style.boxShadow="";

});

});

</script>


<script id="pjmc-card-water-wave-script">
(function(){
    'use strict';
    if (window.__PJMC_CARD_WAVE__) return;
    window.__PJMC_CARD_WAVE__ = true;

    var cards = Array.prototype.slice.call(document.querySelectorAll('.subject-card'));
    var pressed = [];

    function addLayer(card, cls){
        var layer = document.createElement('span');
        layer.className = 'pjmc-wave-layer ' + cls;
        layer.setAttribute('aria-hidden', 'true');
        card.insertBefore(layer, card.firstChild);
    }

    function press(card){
        card.classList.add('pjmc-wave-active');
        if (pressed.indexOf(card) === -1) pressed.push(card);
    }
    function release(card){
        card.classList.remove('pjmc-wave-active');
        var i = pressed.indexOf(card);
        if (i !== -1) pressed.splice(i, 1);
    }
    function releaseAll(){
        pressed.slice().forEach(release);
    }

    cards.forEach(function(card){
        addLayer(card, 'pjmc-wave-back');
        addLayer(card, 'pjmc-wave-front');

        card.addEventListener('pointerdown', function(e){
            if (e.isPrimary === false) return;
            if (e.pointerType === 'mouse' && e.button !== 0) return;
            press(card);
        }, {passive:true});

        card.addEventListener('pointerleave', function(e){
            if (e.pointerType === 'mouse') release(card);
        });
    });

    document.addEventListener('pointerup', releaseAll, true);
    document.addEventListener('pointercancel', releaseAll, true);
    window.addEventListener('blur', releaseAll);
})();
</script>

<!-- Common Fixed Bottom Navigation -->
<?php require_once __DIR__ . '/../bottom_nav.php'; ?>


<script src="/student/global-language.js"></script>
</body>

</html>