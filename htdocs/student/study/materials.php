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
LOAD STUDENT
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
GET SUBJECT & FOLDER
=========================================*/

$subject=trim($_GET['subject'] ?? '');
$folder=trim($_GET['folder'] ?? '');

if($subject=="" || $folder==""){
    header("Location:index.php");
    exit;
}

/*=========================================
LOAD MATERIALS
=========================================*/

$stmt=$conn->prepare("
SELECT *
FROM study_material
WHERE
subject=?
AND folder_name=?
AND FIND_IN_SET(?,class)
ORDER BY created_at DESC
");

$stmt->execute([
    $subject,
    $folder,
    $class
]);

$materials=$stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width,initial-scale=1">

<title>
<?php echo htmlspecialchars($folder); ?>
</title>

<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet">

<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">


<style>

/*=========================================
BODY
=========================================*/

body{

    background:#eef3fb;

}


/*=========================================
MATERIAL CARD
=========================================*/

.material-card{

    border:none;

    border-radius:18px;

    box-shadow:
        0 5px 15px rgba(0,0,0,.08);

    transition:.3s;

}

.material-card:hover{

    transform:translateY(-5px);

}


/*=========================================
PREMIUM DOWNLOAD OVERLAY
=========================================*/

#materialDownloadOverlay{

    position:fixed;

    inset:0;

    display:none;

    align-items:center;

    justify-content:center;

    padding:18px;

    background:
        rgba(7,16,35,.74);

    backdrop-filter:blur(9px);

    -webkit-backdrop-filter:blur(9px);

    z-index:999999;

    animation:
        overlayFade .25s ease;

}


/*=========================================
PREMIUM POPUP
=========================================*/

.material-download-popup{

    width:100%;

    max-width:420px;

    position:relative;

    padding:27px 23px 22px;

    text-align:center;

    border-radius:29px;

    background:
        rgba(255,255,255,.98);

    border:
        1px solid rgba(255,255,255,.9);

    box-shadow:

        0 30px 80px rgba(0,0,0,.35),

        0 8px 30px
        rgba(13,110,253,.12);

    animation:
        popupShow .4s
        cubic-bezier(.18,.89,.32,1.28);

}


/*=========================================
TOP LINE
=========================================*/

.popup-top-line{

    width:58px;

    height:5px;

    margin:
        0 auto 18px;

    border-radius:20px;

    background:
        linear-gradient(
            90deg,
            #0d6efd,
            #6610f2
        );

}


/*=========================================
CLOSE BUTTON
=========================================*/

.material-popup-close{

    position:absolute;

    top:13px;

    right:13px;

    width:38px;

    height:38px;

    border:none;

    border-radius:50%;

    display:flex;

    align-items:center;

    justify-content:center;

    background:#f1f3f7;

    color:#667085;

    font-size:16px;

    cursor:pointer;

    transition:.25s;

}

.material-popup-close:hover{

    background:#ffe6e6;

    color:#dc3545;

    transform:rotate(90deg);

}


/*=========================================
ICON
=========================================*/

.material-popup-icon{

    width:72px;

    height:72px;

    margin:
        0 auto 13px;

    border-radius:50%;

    display:flex;

    align-items:center;

    justify-content:center;

    background:
        linear-gradient(
            135deg,
            #e8f1ff,
            #f0e9ff
        );

    box-shadow:
        0 10px 28px
        rgba(13,110,253,.12);

}

.material-popup-icon i{

    font-size:32px;

    background:
        linear-gradient(
            135deg,
            #0d6efd,
            #6610f2
        );

    -webkit-background-clip:text;

    -webkit-text-fill-color:transparent;

}


/*=========================================
TITLE
=========================================*/

.material-popup-title{

    font-size:22px;

    font-weight:800;

    color:#172033;

    margin-bottom:7px;

}


/*=========================================
MESSAGE
=========================================*/

.material-popup-message{

    font-size:14px;

    line-height:1.65;

    color:#667085;

    margin-bottom:12px;

}


/*=========================================
PREMIUM CIRCULAR DOWNLOAD PROGRESS
=========================================*/

.circular-loader{

    width:142px;

    height:142px;

    margin:10px auto 17px;

    position:relative;

    display:flex;

    align-items:center;

    justify-content:center;

}

.progress-ring{

    width:142px;

    height:142px;

    transform:rotate(-90deg);

    overflow:visible;

}

.progress-ring-track,
.progress-ring-value{

    fill:none;

    stroke-width:10;

}

.progress-ring-track{

    stroke:#edf1f7;

}

.progress-ring-value{

    stroke:url(#downloadGradient);

    stroke-linecap:round;

    stroke-dasharray:389.56;

    stroke-dashoffset:275;

    transition:stroke-dashoffset .55s ease;

    filter:
        drop-shadow(0 4px 8px rgba(13,110,253,.18));

}

.progress-ring-glow{

    fill:none;

    stroke:url(#downloadGradient);

    stroke-width:2.5;

    stroke-linecap:round;

    stroke-dasharray:389.56;

    stroke-dashoffset:275;

    opacity:.22;

    filter:
        blur(2px);

    transition:stroke-dashoffset .18s ease-out;

}

.loader-center{

    position:absolute;

    inset:18px;

    z-index:2;

    display:flex;

    flex-direction:column;

    align-items:center;

    justify-content:center;

    border-radius:50%;

    background:
        radial-gradient(circle at 35% 28%, #ffffff 0%, #f7faff 52%, #eef4ff 100%);

    box-shadow:
        inset 0 2px 10px rgba(255,255,255,.9),
        0 10px 26px rgba(13,110,253,.10);

}

.progress-percent{

    font-size:28px;

    line-height:1;

    font-weight:900;

    letter-spacing:-.8px;

    color:#172033;

}

.progress-unit{

    font-size:11px;

    font-weight:800;

    color:#667085;

    margin-top:4px;

}

.progress-success-icon{

    display:none;

    width:42px;

    height:42px;

    border-radius:50%;

    align-items:center;

    justify-content:center;

    background:
        linear-gradient(135deg,#16a34a,#22c55e);

    color:#fff;

    font-size:20px;

    box-shadow:0 8px 18px rgba(34,197,94,.25);

}

.progress-file-size{

    margin-top:8px;

    font-size:11px;

    font-weight:700;

    color:#7b8496;

    min-height:16px;

}


/*=========================================
WARNING
=========================================*/

.material-popup-warning{

    display:block;

    text-align:center;

    background:#fff8e6;

    border:
        1px solid #ffe1a1;

    color:#8a6500;

    border-radius:13px;

    padding:
        10px 11px;

    font-size:12.5px;

    line-height:1.5;

    margin-top:3px;

    margin-bottom:13px;

}


/*=========================================
OK BUTTON
=========================================*/

.material-popup-ok{

    width:100%;

    border:none;

    border-radius:14px;

    padding:
        13px 18px;

    background:
        linear-gradient(
            135deg,
            #0d6efd,
            #6610f2
        );

    color:#fff;

    font-size:15px;

    font-weight:700;

    cursor:pointer;

    box-shadow:
        0 8px 22px
        rgba(13,110,253,.27);

    transition:.25s;

}

.material-popup-ok:hover{

    transform:translateY(-2px);

    box-shadow:
        0 12px 27px
        rgba(13,110,253,.34);

}

.material-popup-ok:active{

    transform:scale(.98);

}


/*=========================================
ANIMATIONS
=========================================*/

@keyframes overlayFade{

    from{

        opacity:0;

    }

    to{

        opacity:1;

    }

}


@keyframes popupShow{

    from{

        opacity:0;

        transform:
            scale(.88)
            translateY(18px);

    }

    to{

        opacity:1;

        transform:
            scale(1)
            translateY(0);

    }

}


/*=========================================
MOBILE
=========================================*/

@media(max-width:480px){

    .material-download-popup{

        max-width:360px;

        padding:
            25px 18px 20px;

        border-radius:25px;

    }


    .material-popup-title{

        font-size:20px;

    }


    .material-popup-message{

        font-size:14px;

    }


    .circular-loader{

        width:118px;

        height:118px;

    }

    .progress-ring{

        width:118px;

        height:118px;

    }

    .progress-percent{

        font-size:24px;

    }

}

</style>

</head>


<body>


<div class="container mt-4">


<h2 class="mb-4">

<i class="fa-solid fa-folder-open text-warning"></i>

<?php echo htmlspecialchars($subject); ?>

/

<?php echo htmlspecialchars($folder); ?>

</h2>


<div class="row">


<?php

if(count($materials)==0){

?>

<div class="col-12">

<div class="alert alert-warning text-center">

<i class="fa-solid fa-folder-open"></i>

No Study Material Available.

</div>

</div>

<?php

}else{

foreach($materials as $row){

?>


<div class="col-lg-6 mb-4">


<div class="card material-card h-100">


<div class="card-body">


<h5 class="card-title">

<i class="fa-solid fa-file-pdf text-danger"></i>

<?php

echo htmlspecialchars(
    $row['title']
);

?>

</h5>


<?php if(!empty($row['description'])){ ?>

<p class="text-muted">

<?php

echo nl2br(
    htmlspecialchars(
        $row['description']
    )
);

?>

</p>

<?php } ?>


<table class="table table-sm">


<tr>

<th width="120">
Subject
</th>

<td>

<?php

echo htmlspecialchars(
    $row['subject']
);

?>

</td>

</tr>


<tr>

<th>
Folder
</th>

<td>

<?php

echo htmlspecialchars(
    $row['folder_name']
);

?>

</td>

</tr>


<tr>

<th>
Uploaded
</th>

<td>

<?php

echo !empty($row['created_at'])

? date(
    "d M Y",
    strtotime(
        $row['created_at']
    )
)

: "-";

?>

</td>

</tr>


</table>


<div class="d-flex flex-wrap gap-2 mt-3">


<!--=========================================
ORIGINAL DOWNLOAD

IMPORTANT:
download attribute रखा गया है।

इसलिए browser/App का original
download behavior नहीं बदलेगा।
=========================================-->

<a

href="../../uploads/study/<?php echo urlencode($row['file_name']); ?>"

download

class="btn btn-success material-download-btn">

<i class="fa-solid fa-download"></i>

Download

</a>


<?php if(!empty($row['video_link'])){ ?>


<a

href="<?php echo htmlspecialchars($row['video_link']); ?>"

target="_blank"

class="btn btn-danger">

<i class="fa-brands fa-youtube"></i>

Watch Video

</a>


<?php } ?>


</div>


</div>

</div>

</div>


<?php

}

}

?>


</div>


<hr class="mt-4">


<div class="text-center">


<a

href="folders.php?subject=<?php echo urlencode($subject); ?>"

class="btn btn-secondary">

<i class="fa-solid fa-arrow-left"></i>

Back to Folders

</a>


</div>


</div>


<!--=========================================
PREMIUM DOWNLOAD POPUP
=========================================-->

<div id="materialDownloadOverlay">


<div class="material-download-popup">


<!-- CLOSE -->

<button

type="button"

class="material-popup-close"

id="materialPopupClose"

aria-label="Close">

<i class="fa-solid fa-xmark"></i>

</button>


<!-- TOP LINE -->

<div class="popup-top-line"></div>


<!-- ICON -->

<div class="material-popup-icon">

<i class="fa-solid fa-file-pdf"></i>

</div>


<!-- TITLE -->

<div class="material-popup-title" id="downloadTitle">

Material Download हो रहा है

</div>


<!-- MESSAGE -->

<div class="material-popup-message" id="downloadMessage">

Download पूरा होने तक कृपया इस पेज को बंद न करें।

</div>


<!-- PREMIUM CIRCULAR REAL-TIME PROGRESS -->

<div class="circular-loader" id="circularLoader">

<svg class="progress-ring" viewBox="0 0 142 142" aria-hidden="true">

<defs>

<linearGradient id="downloadGradient" x1="0%" y1="0%" x2="100%" y2="100%">

<stop offset="0%" stop-color="#0d6efd"></stop>

<stop offset="55%" stop-color="#4f46e5"></stop>

<stop offset="100%" stop-color="#8b5cf6"></stop>

</linearGradient>

</defs>

<circle
class="progress-ring-track"
cx="71"
cy="71"
r="62"
></circle>

<circle
class="progress-ring-glow"
id="progressRingGlow"
cx="71"
cy="71"
r="62"
></circle>

<circle
class="progress-ring-value"
id="progressRingValue"
cx="71"
cy="71"
r="62"
></circle>

</svg>

<div class="loader-center">

<div class="progress-success-icon" id="progressSuccessIcon">
<i class="fa-solid fa-check"></i>
</div>

<div class="progress-percent" id="progressPercent">0%</div>

<div class="progress-unit" id="progressUnit">Downloading</div>

<div class="progress-file-size" id="progressFileSize">Preparing...</div>

</div>

</div>


<!--=====================================
WARNING
======================================-->

<div

class="material-popup-warning"

id="downloadWarning">


<div>

<i class="fa-solid fa-triangle-exclamation"></i>

कृपया बार-बार Download पर क्लिक न करें।

</div>


<div style="margin-top:6px;">

<i class="fa-solid fa-rotate"></i>

कृपया पेज को Reload या App से Exit न करें।

</div>


</div>


<!--=====================================
OK BUTTON
======================================-->

<button

type="button"

class="material-popup-ok"

id="materialPopupOk">

<i class="fa-solid fa-check me-2"></i>

OK

</button>


</div>

</div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>


<script>

/*=========================================
CARD HOVER EFFECT
=========================================*/

document.querySelectorAll(
    ".material-card"
).forEach(function(card){


    card.addEventListener(
        "mouseenter",
        function(){

            this.style.boxShadow =
                "0 10px 25px rgba(13,110,253,.20)";

        }
    );


    card.addEventListener(
        "mouseleave",
        function(){

            this.style.boxShadow =
                "0 5px 15px rgba(0,0,0,.08)";

        }
    );


});


/*=========================================
NATIVE DOWNLOAD POPUP
=========================================*/

(function(){

const overlay=document.getElementById("materialDownloadOverlay");
const closeButton=document.getElementById("materialPopupClose");
const okButton=document.getElementById("materialPopupOk");
const downloadButtons=document.querySelectorAll(".material-download-btn");
const progressRing=document.getElementById("progressRingValue");
const progressGlow=document.getElementById("progressRingGlow");
const progressPercent=document.getElementById("progressPercent");
const progressUnit=document.getElementById("progressUnit");
const progressFileSize=document.getElementById("progressFileSize");
const successIcon=document.getElementById("progressSuccessIcon");
const downloadTitle=document.getElementById("downloadTitle");
const downloadMessage=document.getElementById("downloadMessage");

let popupOpen=false;
let statusTimer=null;
const CIRCUMFERENCE=389.56;

function resetPopup(){
    if(statusTimer){
        clearTimeout(statusTimer);
        statusTimer=null;
    }

    progressRing.style.strokeDashoffset="275";
    progressGlow.style.strokeDashoffset="275";
    progressRing.style.transition="none";
    progressGlow.style.transition="none";

    progressPercent.textContent="↓";
    progressPercent.style.display="block";
    progressPercent.style.fontSize="30px";
    progressPercent.style.color="#0d6efd";

    progressUnit.textContent="Starting";
    progressFileSize.textContent="Download शुरू किया जा रहा है...";

    successIcon.style.display="none";
    downloadTitle.textContent="Material Download हो रहा है";
    downloadMessage.textContent="आपके App/Browser का original download system इस्तेमाल किया जा रहा है।";

    closeButton.style.display="flex";
    okButton.style.display="none";
}

function showStarted(){
    progressRing.style.transition="stroke-dashoffset .55s ease";
    progressGlow.style.transition="stroke-dashoffset .55s ease";
    progressRing.style.strokeDashoffset="90";
    progressGlow.style.strokeDashoffset="90";

    progressPercent.textContent="✓";
    progressPercent.style.fontSize="30px";
    progressPercent.style.color="#16a34a";
    progressUnit.textContent="Download Started";
    progressFileSize.textContent="स्क्रीन पर कही भी टच न करें...";

    downloadTitle.textContent="Download Started";
    downloadMessage.textContent="PDF खुलने तक कृपया प्रतीक्षा करें...";

    statusTimer=setTimeout(function(){
        closeButton.style.display="none";
        okButton.style.display="block";
    },1800);
}

function openPopup(){
    resetPopup();
    overlay.style.display="flex";
    document.body.style.overflow="hidden";
    popupOpen=true;

    setTimeout(function(){
        if(popupOpen){
            showStarted();
        }
    },250);
}

downloadButtons.forEach(function(button){

    button.addEventListener("click",function(){

        /*
         * IMPORTANT:
         * preventDefault() नहीं लगाया गया है।
         * इसलिए original <a href="..." download>
         * behavior पूरी तरह active रहेगा।
         * इससे Android App/WebView का पुराना
         * PDF/download handling नहीं टूटेगा।
         */

        if(popupOpen){
            return;
        }

        openPopup();
    });

});

okButton.addEventListener("click",function(){
    closePopup();
});

closeButton.addEventListener("click",function(){
    closePopup();
});

overlay.addEventListener("click",function(event){
    if(event.target===overlay){
        closePopup();
    }
});

document.addEventListener("keydown",function(event){
    if(event.key==="Escape" && popupOpen){
        closePopup();
    }
});

function closePopup(){

    if(statusTimer){
        clearTimeout(statusTimer);
        statusTimer=null;
    }

    overlay.style.display="none";
    document.body.style.overflow="";
    popupOpen=false;
    resetPopup();
}

})();
</script>


<!-- Common Fixed Bottom Navigation -->

<?php

require_once __DIR__ . '/../bottom_nav.php';

?>


<script src="/student/global-language.js"></script>


</body>

</html>