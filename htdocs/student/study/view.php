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
GET MATERIAL ID
=========================================*/

$id=isset($_GET['id']) ? (int)$_GET['id'] : 0;

if($id<=0){
    die("Invalid Material ID");
}


/*=========================================
LOAD STUDENT
=========================================*/

$stmt=$conn->prepare("
SELECT class
FROM students
WHERE id=?
LIMIT 1
");

$stmt->execute([
    $_SESSION['student_id']
]);

$student=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$student){

    session_destroy();

    header("Location:../login.php");

    exit;
}

$class=$student['class'];


/*=========================================
LOAD MATERIAL
=========================================*/

$stmt=$conn->prepare("
SELECT *
FROM study_material
WHERE id=?
LIMIT 1
");

$stmt->execute([$id]);

$material=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$material){

    die("Study Material Not Found");

}


/*=========================================
CHECK CLASS PERMISSION
=========================================*/

$allowedClasses=
    array_map(
        'trim',
        explode(
            ",",
            $material['class']
        )
    );

if(!in_array($class,$allowedClasses)){

    die("Access Denied");

}


/*=========================================
FILE PATH
=========================================*/

$file=
    "../../uploads/study/"
    .$material['file_name'];


/*=========================================
CHECK FILE
=========================================*/

if(
    empty($material['file_name'])
    ||
    !file_exists($file)
){

    die("PDF File Not Found");

}


/*=========================================
PDF URL
=========================================*/

$pdfUrl=
    "../../uploads/study/"
    .rawurlencode(
        $material['file_name']
    );


/*=========================================
SAVE VIEW LOG
=========================================*/

$ip=
    $_SERVER['REMOTE_ADDR']
    ?? '';

$userAgent=
    $_SERVER['HTTP_USER_AGENT']
    ?? '';

$log=$conn->prepare("
INSERT INTO study_material_views
(
    material_id,
    student_id,
    ip_address,
    user_agent
)
VALUES
(
    ?,?,?,?
)
");

$log->execute([

    $material['id'],

    $_SESSION['student_id'],

    $ip,

    $userAgent

]);

?>

<!DOCTYPE html>

<html lang="hi">

<head>

<meta charset="UTF-8">

<meta
name="viewport"
content="width=device-width,initial-scale=1"
>

<title>

<?php

echo htmlspecialchars(
    $material['title']
);

?>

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
BODY
=========================================*/

body{

    margin:0;

    min-height:100vh;

    background:#eef3fb;

    font-family:
        system-ui,
        -apple-system,
        BlinkMacSystemFont,
        "Segoe UI",
        sans-serif;

}


/*=========================================
LOADING PAGE
=========================================*/

.material-page{

    min-height:100vh;

    display:flex;

    align-items:center;

    justify-content:center;

    padding:20px;

}


/*=========================================
PREMIUM CARD
=========================================*/

.material-loading-card{

    width:100%;

    max-width:420px;

    background:#fff;

    border-radius:30px;

    padding:30px 23px 25px;

    text-align:center;

    box-shadow:
        0 25px 70px
        rgba(0,0,0,.14);

}


/*=========================================
TOP LINE
=========================================*/

.top-line{

    width:58px;

    height:5px;

    margin:
        0 auto 20px;

    border-radius:50px;

    background:
        linear-gradient(
            90deg,
            #0d6efd,
            #6610f2
        );

}


/*=========================================
ICON
=========================================*/

.material-icon{

    width:78px;

    height:78px;

    margin:
        0 auto 15px;

    border-radius:50%;

    display:flex;

    align-items:center;

    justify-content:center;

    background:
        linear-gradient(
            135deg,
            #e7f0ff,
            #f0e9ff
        );

    box-shadow:
        0 12px 30px
        rgba(13,110,253,.12);

}


.material-icon i{

    font-size:34px;

    color:#0d6efd;

}


/*=========================================
TITLE
=========================================*/

.material-title{

    font-size:22px;

    font-weight:800;

    color:#172033;

    margin-bottom:8px;

}


/*=========================================
MESSAGE
=========================================*/

.material-message{

    color:#667085;

    font-size:14px;

    line-height:1.65;

    margin-bottom:18px;

}


/*=========================================
CIRCLE
=========================================*/

.circular-loader{

    width:118px;

    height:118px;

    margin:
        0 auto 18px;

    position:relative;

}


/* BACKGROUND */

.circular-loader::before{

    content:"";

    position:absolute;

    inset:0;

    border-radius:50%;

    border:
        9px solid #edf1f7;

}


/* ROTATING */

.circular-loader::after{

    content:"";

    position:absolute;

    inset:0;

    border-radius:50%;

    border:
        9px solid transparent;

    border-top-color:#0d6efd;

    border-right-color:#6610f2;

    animation:
        rotateLoader 1s linear infinite;

}


/* CENTER */

.loader-center{

    position:absolute;

    inset:0;

    z-index:2;

    display:flex;

    flex-direction:column;

    align-items:center;

    justify-content:center;

}


.loader-center i{

    color:#0d6efd;

    font-size:21px;

    margin-bottom:5px;

}


.loader-center span{

    color:#667085;

    font-size:11px;

    font-weight:700;

}


/*=========================================
WARNING
=========================================*/

.material-warning{

    background:#fff8e6;

    border:
        1px solid #ffe1a1;

    color:#8a6500;

    border-radius:14px;

    padding:11px 12px;

    font-size:12.5px;

    line-height:1.55;

    margin-bottom:15px;

}


.material-warning div + div{

    margin-top:6px;

}


/*=========================================
OK BUTTON
=========================================*/

.material-ok{

    width:100%;

    border:0;

    border-radius:15px;

    padding:14px 18px;

    background:
        linear-gradient(
            135deg,
            #0d6efd,
            #6610f2
        );

    color:#fff;

    font-size:15px;

    font-weight:700;

    box-shadow:
        0 9px 25px
        rgba(13,110,253,.25);

    cursor:pointer;

    transition:.25s;

}


.material-ok:hover{

    transform:translateY(-2px);

}


.material-ok:active{

    transform:scale(.98);

}


/*=========================================
PDF IFRAME
=========================================*/

#pdfFrame{

    position:fixed;

    inset:0;

    width:100%;

    height:100%;

    border:0;

    display:none;

    background:#fff;

}


/*=========================================
ANIMATION
=========================================*/

@keyframes rotateLoader{

    from{

        transform:rotate(0deg);

    }

    to{

        transform:rotate(360deg);

    }

}


/*=========================================
MOBILE
=========================================*/

@media(max-width:480px){

    .material-loading-card{

        max-width:360px;

        padding:
            27px 18px 22px;

        border-radius:26px;

    }


    .material-title{

        font-size:20px;

    }


    .circular-loader{

        width:108px;

        height:108px;

    }

}

</style>

</head>


<body>


<!--=========================================
LOADING / POPUP PAGE
=========================================-->

<div
class="material-page"
id="materialPage"
>


<div class="material-loading-card">


<div class="top-line"></div>


<!-- ICON -->

<div class="material-icon">

<i class="fa-solid fa-file-pdf"></i>

</div>


<!-- TITLE -->

<div class="material-title">

Material खुल रहा है

</div>


<!-- MESSAGE -->

<div class="material-message">

कृपया Material खुलने तक प्रतीक्षा करें।

</div>


<!-- CIRCLE -->

<div class="circular-loader">


<div class="loader-center">

<i class="fa-solid fa-book-open"></i>

<span>Loading...</span>

</div>


</div>


<!-- WARNING -->

<div class="material-warning">


<div>

<i class="fa-solid fa-triangle-exclamation"></i>

कृपया बार-बार Material खोलने के लिए क्लिक न करें।

</div>


<div>

<i class="fa-solid fa-rotate"></i>

कृपया पेज को Reload या App से Exit न करें।

</div>


</div>


<!-- OK -->

<button
type="button"
class="material-ok"
id="openMaterialBtn"
>

<i class="fa-solid fa-folder-open me-2"></i>

OK, Material खोलें

</button>


</div>

</div>


<!--=========================================
PDF FRAME
=========================================-->

<iframe
id="pdfFrame"
title="Study Material"
></iframe>


<script>

/*=========================================
PDF URL
=========================================*/

const pdfUrl =
<?php echo json_encode($pdfUrl); ?>;


/*=========================================
ELEMENTS
=========================================*/

const openButton =
    document.getElementById(
        "openMaterialBtn"
    );

const materialPage =
    document.getElementById(
        "materialPage"
    );

const pdfFrame =
    document.getElementById(
        "pdfFrame"
    );


/*=========================================
OPEN MATERIAL
=========================================*/

openButton.addEventListener(
    "click",
    function(){

        /*
         * Button को तुरंत disable करें
         * ताकि double click न हो।
         */

        openButton.disabled=true;


        openButton.innerHTML=
            '<i class="fa-solid fa-spinner fa-spin me-2"></i>'
            +
            'Material खुल रहा है...';


        /*
         * Loading page हटाओ
         */

        materialPage.style.display="none";


        /*
         * PDF iframe दिखाओ
         */

        pdfFrame.style.display="block";


        /*
         * PDF load करो
         */

        pdfFrame.src=pdfUrl;

    }
);


/*=========================================
PREVENT ACCIDENTAL RELOAD MESSAGE
=========================================*/

window.addEventListener(
    "beforeunload",
    function(event){

        /*
         * केवल तब warning दें जब
         * PDF खोलने की प्रक्रिया चल रही हो।
         */

        if(
            pdfFrame.style.display !== "block"
        ){

            event.preventDefault();

        }

    }
);

</script>


<script src="/student/global-language.js"></script>

</body>

</html>