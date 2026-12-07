<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

session_name('PJMC_STUDENT_SESSION');
session_start();

if(!isset($_SESSION['student_id'])){
    header("Location:login.php");
    exit;
}

require_once("../config.php");

$studentId=$_SESSION['student_id'];

/*=========================================
LOAD STUDENT
=========================================*/

$stmt=$conn->prepare("
SELECT
student_name,
class,
document_upload_permission
FROM students
WHERE id=?
LIMIT 1
");

$stmt->execute([$studentId]);

if($stmt->rowCount()==0){
    die("Student Not Found");
}

$student=$stmt->fetch(PDO::FETCH_ASSOC);

/*=========================================
TOTAL STORAGE
=========================================*/

$stmt=$conn->prepare("
SELECT IFNULL(SUM(file_size),0)
FROM documents
WHERE student_id=?
");

$stmt->execute([$studentId]);

$totalStorage=$stmt->fetchColumn();

/*=========================================
FORMAT SIZE
=========================================*/

function formatSize($bytes){

    if($bytes>=1073741824){
        return round($bytes/1073741824,2)." GB";
    }

    if($bytes>=1048576){
        return round($bytes/1048576,2)." MB";
    }

    if($bytes>=1024){
        return round($bytes/1024,2)." KB";
    }

    return $bytes." B";

}

?>
<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>My Documents</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

body{
background:#f4f7fb;
}

.header{
background:linear-gradient(135deg,#0d6efd,#2563eb);
color:#fff;
padding:22px;
border-radius:0 0 20px 20px;
}

.card-box{
background:#fff;
border-radius:18px;
padding:20px;
box-shadow:0 5px 18px rgba(0,0,0,.08);
margin-top:20px;
}

.folder-card{

background:#fff;

border-radius:18px;

padding:25px;

text-align:center;

cursor:pointer;

transition:.3s;

box-shadow:0 5px 18px rgba(0,0,0,.08);

}

.folder-card:hover{

transform:translateY(-5px);

}

.folder-icon{

font-size:50px;

color:#ffc107;

margin-bottom:15px;

}

.storage{

font-size:28px;

font-weight:bold;

color:#0d6efd;

}

</style>

<style id="pjmc-docs-glass-style">
/* ===== PREMIUM GLASS LOOK (visual only) ===== */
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
.header{
    background:linear-gradient(135deg,rgba(13,110,253,.82),rgba(99,85,232,.78))!important;
    -webkit-backdrop-filter:blur(16px) saturate(150%);
    backdrop-filter:blur(16px) saturate(150%);
    border:1px solid rgba(255,255,255,.35);
    border-top:0;
    border-radius:0 0 26px 26px!important;
    box-shadow:0 14px 34px rgba(50,80,180,.22),inset 0 -1px 0 rgba(255,255,255,.25);
}
.card-box,.folder-card{
    border:1px solid rgba(255,255,255,.78)!important;
    background:rgba(255,255,255,.58)!important;
    -webkit-backdrop-filter:blur(18px) saturate(150%);
    backdrop-filter:blur(18px) saturate(150%);
    box-shadow:0 14px 34px rgba(38,60,115,.11),inset 0 1px 0 rgba(255,255,255,.95)!important;
}
.card-box{border-radius:24px!important}
.folder-card{
    position:relative;
    isolation:isolate;
    height:100%;
    border-radius:24px!important;
    transition:transform .22s ease,box-shadow .22s ease!important;
}
.folder-card:hover{transform:translateY(-4px);box-shadow:0 20px 44px rgba(38,70,140,.20),inset 0 1px 0 #fff!important}
.folder-card:active{transform:scale(.97)}
.folder-card>.folder-icon,.folder-card>h5,.folder-card>p,.folder-card>.badge{position:relative;z-index:1}
.folder-card .folder-icon i{filter:drop-shadow(0 6px 10px rgba(40,70,140,.18));transition:color .2s ease}
.folder-card h5{font-weight:800;overflow-wrap:anywhere}
.folder-card .badge{border-radius:999px;padding:6px 11px;border:1px solid rgba(255,255,255,.7)}
.storage{background:linear-gradient(90deg,#0d6efd,#6955e8);-webkit-background-clip:text;background-clip:text;color:transparent!important}

/* folder cards: link block + mobile me ek row me 2 cards */
.folder-grid{--bs-gutter-x:.8rem;--bs-gutter-y:.8rem}
.folder-grid>[class*="col-"]{margin-bottom:0!important}
.folder-grid>[class*="col-"]>a{display:block;height:100%}
@media(max-width:575.98px){
    .folder-grid{--bs-gutter-x:.65rem;--bs-gutter-y:.65rem}
    .folder-card{padding:18px 8px!important;border-radius:20px!important}
    .folder-icon{font-size:36px!important;margin-bottom:9px!important}
    .folder-card h5{font-size:.95rem}
    .folder-card p{font-size:.78rem}
    .folder-card .badge{font-size:.68rem;padding:5px 9px}
}
@supports not ((backdrop-filter:blur(1px)) or (-webkit-backdrop-filter:blur(1px))){
    .card-box,.folder-card{background:rgba(255,255,255,.88)!important}
}
</style>
<style id="pjmc-card-water-wave-style">
/* Poore subject card par paani ki lehar.
   Card ke apne ::before/::after (upar ki patti, glow) use me hain,
   isliye lehar alag div layers se banti hai. Paani ~90% tak chadhta hai,
   upar ~10% khali rehta hai jisme tez lehar chalti hai. */
.folder-card{
    overflow:hidden;
    touch-action:manipulation;
    -webkit-tap-highlight-color:transparent;
}
.folder-card .pjmc-wave-layer{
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
.folder-card .pjmc-wave-layer.pjmc-wave-back{
    opacity:.6;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 14' preserveAspectRatio='none'%3E%3Cpath d='M0 7 C12.5 14 37.5 14 50 7 S87.5 0 100 7 V14 H0 Z' fill='%2366e6ff'/%3E%3C/svg%3E"),linear-gradient(180deg,#66e6ff 0%,#2fa8ff 100%);
}
.folder-card .pjmc-wave-layer.pjmc-wave-front{
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 14' preserveAspectRatio='none'%3E%3Cpath d='M0 7 C12.5 0 37.5 0 50 7 S87.5 14 100 7 V14 H0 Z' fill='%2300d7ff'/%3E%3C/svg%3E"),linear-gradient(180deg,#00d7ff 0%,#168cff 45%,#006cff 100%);
}
.folder-card.pjmc-wave-active .pjmc-wave-layer.pjmc-wave-back{
    top:1%;
    animation:pjmcFolderWaveBack .75s linear infinite;
}
.folder-card.pjmc-wave-active .pjmc-wave-layer.pjmc-wave-front{
    top:-1%;
    animation:pjmcFolderWaveFront .95s linear infinite;
}
/* card ka text paani ke upar saaf dikhe */
.folder-card.pjmc-wave-active h5,
.folder-card.pjmc-wave-active h4,
.folder-card.pjmc-wave-active p,
.folder-card.pjmc-wave-active .text-dark,
.folder-card.pjmc-wave-active .text-muted,
.folder-card.pjmc-wave-active .folder-icon i{
    color:#fff!important;
}
@keyframes pjmcFolderWaveFront{
    0%{transform:translate(0,0)}
    50%{transform:translate(-25%,-1.5%)}
    100%{transform:translate(-50%,0)}
}
@keyframes pjmcFolderWaveBack{
    0%{transform:translate(-50%,0)}
    50%{transform:translate(-25%,1.5%)}
    100%{transform:translate(0,0)}
}
</style>
<style id="pjmc-dashboard-water-wave-style">
/* Paani ~90% tak bharta hai. Upar ~10% khali rehta hai jisme tez lehar
   chalti rehti hai aur lehar ki chotti (crest) 100% ko chhuti hai. */
.pjmc-wave-target{
    position:relative;
    isolation:isolate;
    overflow:hidden;
    touch-action:manipulation;
    -webkit-tap-highlight-color:transparent;
}
.pjmc-wave-target::before,
.pjmc-wave-target::after{
    content:"";
    position:absolute;
    left:0;
    top:100%;
    width:200%;
    height:200%;
    pointer-events:none;
    background-repeat:repeat-x,no-repeat;
    background-size:25% 6%,100% 95%;
    background-position:0 0,0 100%;
    transition:top .45s cubic-bezier(.22,.75,.28,1);
    will-change:top,transform;
}
/* peeche wali lehar (halki, ulti disha) */
.pjmc-wave-target::before{
    z-index:-2;
    opacity:.6;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 14' preserveAspectRatio='none'%3E%3Cpath d='M0 7 C12.5 14 37.5 14 50 7 S87.5 0 100 7 V14 H0 Z' fill='%2366e6ff'/%3E%3C/svg%3E"),linear-gradient(180deg,#66e6ff 0%,#2fa8ff 100%);
}
/* aage wali lehar (gehri) */
.pjmc-wave-target::after{
    z-index:-1;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 14' preserveAspectRatio='none'%3E%3Cpath d='M0 7 C12.5 0 37.5 0 50 7 S87.5 14 100 7 V14 H0 Z' fill='%2300d7ff'/%3E%3C/svg%3E"),linear-gradient(180deg,#00d7ff 0%,#168cff 45%,#006cff 100%);
}
.pjmc-wave-target.pjmc-wave-active::before{
    top:1%;
    animation:pjmcWaveBack .75s linear infinite;
}
.pjmc-wave-target.pjmc-wave-active::after{
    top:-1%;
    animation:pjmcWaveFront .95s linear infinite;
}
.pjmc-wave-target.pjmc-wave-active.pjmc-wave-active.pjmc-wave-active.pjmc-wave-active,
.pjmc-wave-target.pjmc-wave-active.pjmc-wave-active.pjmc-wave-active.pjmc-wave-active i{
    color:#fff!important;
}
/* translateX(-50%) = ek poora cycle, isliye loop bina jhatke chalta hai.
   Y me halka uchhal lehar ko upar-neeche karta hai. */
@keyframes pjmcWaveFront{
    0%{transform:translate(0,0)}
    50%{transform:translate(-25%,-1.5%)}
    100%{transform:translate(-50%,0)}
}
@keyframes pjmcWaveBack{
    0%{transform:translate(-50%,0)}
    50%{transform:translate(-25%,1.5%)}
    100%{transform:translate(0,0)}
}
@media(prefers-reduced-motion:reduce){
    .pjmc-wave-target::before,
    .pjmc-wave-target::after{
        transition:none;
        animation:none!important;
    }
}
</style>

</head>

<body>

<div class="header">

<div class="container">

<h2>

<i class="fa-solid fa-folder-open"></i>

My Documents

</h2>

<p class="mb-0">

Welcome,

<b><?php echo htmlspecialchars($student['student_name']); ?></b>

</p>

</div>

</div>

<div class="container py-4">

<div class="card-box">

<div class="row">

<div class="col-md-6">

<h4>

Storage Used

</h4>

<div class="storage">

<?php echo formatSize($totalStorage); ?>

</div>

</div>

<div class="col-md-6 text-end">

<?php if($student['document_upload_permission']==1){ ?>

<a
href="upload_document.php"
class="btn btn-primary btn-lg">

<i class="fa-solid fa-cloud-arrow-up"></i>

Upload Document

</a>

<?php }else{ ?>

<span class="btn btn-danger btn-lg">

Upload Disabled

</span>

<?php } ?>

</div>

</div>

</div>
<div class="card-box mt-3">
    <div class="d-flex align-items-start">
        <div class="me-3">
            <i class="fa-solid fa-shield-halved text-success" style="font-size:40px;"></i>
        </div>

        <div>
            <h5 class="text-success mb-2">
                आपकी गोपनीयता हमारी प्राथमिकता है❤️❤️❤️
            </h5>

            <p class="mb-0 text-muted">
                आपके द्वारा अपलोड किए गए सभी दस्तावेज़ सुरक्षित सर्वर पर संग्रहीत किए जाते हैं।
                आपकी अनुमति के बिना कोई अन्य छात्र आपके निजी दस्तावेज को नही देख सकते आपको आवश्यक होने पर आप इन्हें एक्सेस कर सकते हैं।
            </p>
        </div>
    </div>
</div>
<div class="row mt-4 folder-grid">
<?php

/*=========================================
CATEGORY COUNT
=========================================*/

$folderStmt=$conn->prepare("

SELECT

document_categories.id,

document_categories.category_name,

COUNT(documents.id) total

FROM document_categories

LEFT JOIN documents

ON documents.category_id=document_categories.id

AND documents.student_id=?

GROUP BY document_categories.id

ORDER BY document_categories.category_name ASC

");

$folderStmt->execute([$studentId]);

?>

<?php

while($folder=$folderStmt->fetch(PDO::FETCH_ASSOC)){

$icon="fa-folder";

$color="#ffc107";

switch(strtolower($folder['category_name'])){

case "identity":
$icon="fa-id-card";
$color="#0d6efd";
break;

case "education":
$icon="fa-graduation-cap";
$color="#198754";
break;

case "certificates":
$icon="fa-award";
$color="#fd7e14";
break;

case "photos":
$icon="fa-image";
$color="#dc3545";
break;

case "assignments":
$icon="fa-book";
$color="#6f42c1";
break;

case "notices":
$icon="fa-bullhorn";
$color="#20c997";
break;

default:
$icon="fa-folder";
$color="#ffc107";

}

?>

<div class="col-6 col-md-4 col-lg-3">

<a

href="folder.php?category=<?php echo $folder['id']; ?>"

style="text-decoration:none;color:#222;">

<div class="folder-card">

<div class="folder-icon">

<i

class="fa-solid <?php echo $icon; ?>"

style="color:<?php echo $color; ?>;">

</i>

</div>

<h5>

<?php echo htmlspecialchars($folder['category_name']); ?>

</h5>

<p class="text-muted mb-2">

<?php echo $folder['total']; ?>

Document<?php echo ($folder['total']!=1)?"s":""; ?>

</p>

<?php

if($folder['total']>0){

?>

<span class="badge bg-success">

Available

</span>

<?php

}else{

?>

<span class="badge bg-secondary">

Empty

</span>

<?php

}

?>

</div>

</a>

</div>

<?php

}

?>

</div>

<div class="card-box">

<h5>

<i class="fa-solid fa-circle-info text-primary"></i>

Document Guidelines

</h5>

<ul class="mb-0">

<li>Maximum Upload Size : <b>3 MB</b></li>

<li>Allowed Files : PDF, JPG, JPEG, PNG</li>

<li>Keep your documents clear and readable.</li>

<li>Do not upload duplicate documents.</li>

</ul>

</div>
<?php

/*=========================================
TOTAL DOCUMENTS
=========================================*/

$totalStmt=$conn->prepare("
SELECT COUNT(*)
FROM documents
WHERE student_id=?
");

$totalStmt->execute([$studentId]);

$totalDocuments=$totalStmt->fetchColumn();

?>

<?php if($totalDocuments==0){ ?>

<div class="card-box text-center">

<div style="font-size:80px;color:#c7c7c7;">

<i class="fa-solid fa-folder-open"></i>

</div>

<h3 class="mt-3">

अभी कोई दस्तावेज़ उपलब्ध नहीं है

</h3>

<p class="text-muted mt-3">

आपके खाते में अभी तक कोई दस्तावेज़ उपलब्ध नहीं है।

<br>

जैसे ही आप या संस्थान कोई दस्तावेज़ अपलोड करेगा,

वह यहाँ दिखाई देगा।

</p>

<?php if($student['document_upload_permission']==1){ ?>

<a
href="upload_document.php"
class="btn btn-primary btn-lg mt-3">

<i class="fa-solid fa-cloud-arrow-up"></i>

पहला दस्तावेज़ अपलोड करें

</a>

<?php } ?>

</div>

<?php } ?>

<div class="text-center mt-4 mb-5">

<a
href="dashboard.php"
class="btn btn-secondary btn-lg">

<i class="fa-solid fa-house"></i>

डैशबोर्ड पर वापस जाएँ

</a>

</div>

</div>


<script id="pjmc-card-water-wave-script">
(function(){
    'use strict';
    if (window.__PJMC_FOLDER_WAVE__) return;
    window.__PJMC_FOLDER_WAVE__ = true;

    var cards = Array.prototype.slice.call(document.querySelectorAll('.folder-card'));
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
<script id="pjmc-dashboard-water-wave-script">
(function(){
    'use strict';

    if (window.__PJMC_DASHBOARD_WATER_WAVE__) return;
    window.__PJMC_DASHBOARD_WATER_WAVE__ = true;

    const selector = ['a.btn','button.btn'].join(',');

    const controls = Array.from(document.querySelectorAll(selector));
    const pressedControls = new Set();

    function press(control){
        if (!control || control.disabled) return;
        control.classList.add('pjmc-wave-target','pjmc-wave-active');
        pressedControls.add(control);
    }

    function release(control){
        if (!control) return;
        control.classList.remove('pjmc-wave-active');
        pressedControls.delete(control);
    }

    function releaseAll(){
        pressedControls.forEach(function(control){
            control.classList.remove('pjmc-wave-active');
        });
        pressedControls.clear();
    }

    controls.forEach(function(control){
        control.classList.add('pjmc-wave-target');

        control.addEventListener('pointerdown',function(event){
            if (event.isPrimary === false) return;
            if (event.pointerType === 'mouse' && event.button !== 0) return;
            press(control);
        },{passive:true});

        control.addEventListener('pointerleave',function(event){
            if (event.pointerType === 'mouse') release(control);
        });

        control.addEventListener('keydown',function(event){
            if ((event.key === ' ' || event.key === 'Enter') && !event.repeat){
                press(control);
            }
        });

        control.addEventListener('keyup',function(event){
            if (event.key === ' ' || event.key === 'Enter') release(control);
        });

        control.addEventListener('blur',function(){
            release(control);
        });
    });

    /* Release safely even when the pointer is lifted outside the control. */
    document.addEventListener('pointerup',releaseAll,true);
    document.addEventListener('pointercancel',releaseAll,true);
    window.addEventListener('blur',releaseAll);
})();
</script>

<!-- Common Fixed Bottom Navigation -->
<?php require_once __DIR__ . '/bottom_nav.php'; ?>


<script src="/student/global-language.js"></script>
</body>

</html>