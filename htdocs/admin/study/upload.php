<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()===PHP_SESSION_NONE){
    session_start();
}

if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");


/*=========================================
CURRENT SUBJECT
=========================================*/

$subject=isset($_GET['subject'])
    ? trim($_GET['subject'])
    : '';


/*=========================================
SUBJECT LIST
=========================================*/

$subjects=[
    "Mathematics",
    "Science",
    "English",
    "Hindi",
    "Social Science",
    "Computer",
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


/*=========================================
LOAD FOLDERS
=========================================*/

$folders=[];

if($subject!=""){

    $stmt=$conn->prepare("
        SELECT DISTINCT folder_name
        FROM study_material
        WHERE subject=?
        AND folder_name IS NOT NULL
        AND folder_name<>''
        ORDER BY folder_name ASC
    ");

    $stmt->execute([$subject]);

    $folders=$stmt->fetchAll(PDO::FETCH_ASSOC);
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1"
>

<title>
    Upload Study Material
</title>


<!-- BOOTSTRAP -->

<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet"
>


<!-- FONT AWESOME -->

<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>


<!-- ADMIN CSS -->

<link
rel="stylesheet"
href="../assets/css/admin.css"
>


<style>

/*========================================================
GLOBAL
========================================================*/

*{
    box-sizing:border-box;
}


body{

    background:
    radial-gradient(
        circle at top left,
        rgba(13,110,253,.10),
        transparent 35%
    ),
    radial-gradient(
        circle at bottom right,
        rgba(111,66,193,.08),
        transparent 35%
    ),
    #eef3fb;

}


/*========================================================
MAIN WRAPPER
========================================================*/

.upload-wrapper{

    max-width:1250px;

    margin:0 auto;

}


/*========================================================
PREMIUM HEADER
========================================================*/

.premium-header{

    position:relative;

    overflow:hidden;

    border-radius:26px;

    padding:30px;

    color:#fff;

    background:
    linear-gradient(
        135deg,
        #0d6efd 0%,
        #4f46e5 55%,
        #7c3aed 100%
    );

    box-shadow:
    0 15px 45px
    rgba(13,110,253,.25);

}


.premium-header::before{

    content:"";

    position:absolute;

    width:280px;
    height:280px;

    border-radius:50%;

    right:-100px;
    top:-160px;

    background:
    rgba(255,255,255,.10);

}


.premium-header::after{

    content:"";

    position:absolute;

    width:180px;
    height:180px;

    border-radius:50%;

    left:35%;
    bottom:-130px;

    background:
    rgba(255,255,255,.07);

}


.header-content{

    position:relative;

    z-index:2;

}


.header-icon{

    width:65px;
    height:65px;

    display:flex;

    align-items:center;
    justify-content:center;

    border-radius:20px;

    font-size:28px;

    background:
    rgba(255,255,255,.16);

    border:
    1px solid
    rgba(255,255,255,.25);

    box-shadow:
    inset 0 1px 0
    rgba(255,255,255,.20);

}


.header-title{

    font-size:28px;

    font-weight:850;

    margin:0;

}


.header-subtitle{

    margin:5px 0 0;

    font-size:13px;

    opacity:.88;

}


.back-premium{

    display:inline-flex;

    align-items:center;

    gap:8px;

    padding:11px 16px;

    border-radius:14px;

    color:#fff;

    text-decoration:none;

    font-size:13px;

    font-weight:750;

    background:
    rgba(255,255,255,.14);

    border:
    1px solid
    rgba(255,255,255,.22);

    transition:.25s;

}


.back-premium:hover{

    color:#fff;

    background:
    rgba(255,255,255,.25);

    transform:
    translateY(-2px);

}


/*========================================================
MAIN CARD
========================================================*/

.upload-card{

    margin-top:22px;

    border:none;

    border-radius:26px;

    overflow:hidden;

    background:#fff;

    box-shadow:
    0 12px 40px
    rgba(30,60,100,.10);

}


/*========================================================
SECTION
========================================================*/

.form-section{

    padding:25px;

    border-bottom:
    1px solid #edf1f7;

}


.section-heading{

    display:flex;

    align-items:center;

    gap:12px;

    margin-bottom:20px;

}


.section-icon{

    width:42px;
    height:42px;

    display:flex;

    align-items:center;
    justify-content:center;

    border-radius:13px;

    color:#0d6efd;

    background:#eaf2ff;

}


.section-title{

    margin:0;

    color:#1e293b;

    font-size:17px;

    font-weight:850;

}


.section-subtitle{

    margin:3px 0 0;

    color:#94a3b8;

    font-size:11px;

}


/*========================================================
FORM LABEL
========================================================*/

.form-label-premium{

    display:flex;

    align-items:center;

    gap:7px;

    margin-bottom:9px;

    color:#334155;

    font-size:12px;

    font-weight:800;

}


.form-label-premium i{

    color:#0d6efd;

}


/*========================================================
INPUTS
========================================================*/

.form-control,
.form-select{

    min-height:48px;

    border-radius:13px;

    border:1px solid #dbe3ef;

    color:#334155;

    font-size:13px;

    background:#fff;

    transition:.25s;

}


textarea.form-control{

    min-height:120px;

    resize:vertical;

}


.form-control:focus,
.form-select:focus{

    border-color:#0d6efd;

    box-shadow:
    0 0 0 4px
    rgba(13,110,253,.09);

}


/*========================================================
CLASS SELECTOR
========================================================*/

.class-selector{

    padding:14px;

    border-radius:17px;

    border:1px solid #e2e8f0;

    background:#f8fafc;

}


.class-options{

    display:grid;

    grid-template-columns:
    repeat(4,1fr);

    gap:9px;

}


.class-option{

    position:relative;

}


.class-option input{

    position:absolute;

    opacity:0;

    pointer-events:none;

}


.class-option label{

    display:flex;

    align-items:center;

    justify-content:center;

    min-height:43px;

    padding:8px;

    border-radius:11px;

    cursor:pointer;

    color:#475569;

    background:#fff;

    border:1px solid #dbe3ef;

    font-size:11px;

    font-weight:750;

    transition:.22s;

}


.class-option label:hover{

    border-color:#93c5fd;

    color:#0d6efd;

}


.class-option input:checked + label{

    color:#fff;

    border-color:#0d6efd;

    background:
    linear-gradient(
        135deg,
        #0d6efd,
        #4f46e5
    );

    box-shadow:
    0 5px 14px
    rgba(13,110,253,.22);

}


.selected-classes{

    display:flex;

    flex-wrap:wrap;

    gap:7px;

    margin-top:13px;

}


.selected-chip{

    display:inline-flex;

    align-items:center;

    gap:6px;

    padding:7px 10px;

    border-radius:9px;

    color:#1d4ed8;

    background:#dbeafe;

    font-size:10px;

    font-weight:800;

}


/*========================================================
FOLDER BOX
========================================================*/

.folder-box{

    height:100%;

    padding:16px;

    border-radius:17px;

    border:1px solid #e5eaf2;

    background:#fbfdff;

}


.folder-help{

    display:block;

    margin-top:7px;

    color:#94a3b8;

    font-size:10px;

}


/*========================================================
PDF UPLOAD
========================================================*/

.pdf-upload{

    position:relative;

    padding:30px 20px;

    text-align:center;

    border:2px dashed #9bbcf2;

    border-radius:20px;

    background:
    linear-gradient(
        145deg,
        #f8fbff,
        #eef5ff
    );

    cursor:pointer;

    transition:.3s;

}


.pdf-upload:hover,
.pdf-upload.dragover{

    border-color:#0d6efd;

    background:#eaf3ff;

    transform:
    translateY(-2px);

    box-shadow:
    0 10px 25px
    rgba(13,110,253,.10);

}


.pdf-icon{

    width:70px;
    height:70px;

    margin:0 auto 13px;

    display:flex;

    align-items:center;
    justify-content:center;

    border-radius:22px;

    color:#dc3545;

    background:#fff;

    box-shadow:
    0 7px 20px
    rgba(220,53,69,.12);

    font-size:31px;

}


.pdf-title{

    margin:0;

    color:#334155;

    font-size:15px;

    font-weight:850;

}


.pdf-subtitle{

    margin:6px 0 0;

    color:#94a3b8;

    font-size:11px;

}


.pdf-limit{

    display:inline-flex;

    align-items:center;

    gap:6px;

    margin-top:12px;

    padding:6px 10px;

    border-radius:9px;

    color:#475569;

    background:#e2e8f0;

    font-size:10px;

    font-weight:750;

}


.selected-file{

    display:none;

    align-items:center;

    gap:10px;

    margin-top:12px;

    padding:12px;

    border-radius:12px;

    color:#166534;

    background:#ecfdf5;

    border:1px solid #bbf7d0;

    font-size:11px;

    font-weight:750;

}


.selected-file.show{

    display:flex;

}


.file-name{

    overflow:hidden;

    text-overflow:ellipsis;

    white-space:nowrap;

}


/*========================================================
YOUTUBE
========================================================*/

.youtube-box{

    padding:17px;

    border-radius:17px;

    border:1px solid #f1d5d8;

    background:
    linear-gradient(
        145deg,
        #fffafa,
        #fff
    );

}


.youtube-icon{

    color:#dc3545;

}


/*========================================================
BUTTON AREA
========================================================*/

.action-area{

    padding:22px 25px;

    background:#f8fafc;

}


.btn-premium{

    min-height:48px;

    padding:11px 20px;

    border:none;

    border-radius:13px;

    font-size:13px;

    font-weight:800;

    transition:.25s;

}


.btn-upload{

    color:#fff;

    background:
    linear-gradient(
        135deg,
        #0d6efd,
        #4f46e5
    );

    box-shadow:
    0 7px 18px
    rgba(13,110,253,.20);

}


.btn-upload:hover{

    color:#fff;

    transform:
    translateY(-2px);

    box-shadow:
    0 11px 25px
    rgba(13,110,253,.30);

}


.btn-back{

    color:#475569;

    background:#e2e8f0;

}


.btn-reset{

    color:#92400e;

    background:#fef3c7;

}


.btn-reset:hover{

    color:#78350f;

    transform:
    translateY(-2px);

}


/*========================================================
MOBILE
========================================================*/

@media(max-width:768px){

    .premium-header{

        padding:21px;

        border-radius:20px;

    }


    .header-icon{

        width:52px;
        height:52px;

        border-radius:16px;

        font-size:22px;

    }


    .header-title{

        font-size:21px;

    }


    .header-subtitle{

        font-size:11px;

    }


    .upload-card{

        margin-top:15px;

        border-radius:20px;

    }


    .form-section{

        padding:18px;

    }


    .class-options{

        grid-template-columns:
        repeat(3,1fr);

    }


    .action-area{

        padding:18px;

    }


    .btn-premium{

        width:100%;

    }


    .back-premium{

        width:100%;

        justify-content:center;

    }

}


@media(max-width:430px){

    .class-options{

        grid-template-columns:
        repeat(2,1fr);

    }


    .premium-header
    .d-flex{

        align-items:flex-start !important;

    }

}

</style>

</head>


<body>


<?php include("../includes/sidebar.php"); ?>


<div class="main-content">


<?php include("../includes/topbar.php"); ?>


<div class="container-fluid mt-4 pb-5">

<div class="upload-wrapper">


<!--======================================================
PREMIUM HEADER
=======================================================-->

<div class="premium-header">

<div class="header-content">

<div
class="
d-flex
justify-content-between
align-items-center
gap-3
flex-wrap
"
>


<div
class="
d-flex
align-items-center
gap-3
"
>

<div class="header-icon">

<i class="fa-solid fa-cloud-arrow-up"></i>

</div>


<div>

<h1 class="header-title">

Upload Study Material

</h1>


<p class="header-subtitle">

PDF, Notes, Videos और Study Resources
एक ही जगह से upload करें।

</p>

</div>

</div>


<a
href="<?php

echo $subject!=''
    ? 'folders.php?subject='
      .urlencode($subject)
    : 'index.php';

?>"
class="back-premium"
>

<i class="fa-solid fa-arrow-left"></i>

Back

</a>


</div>

</div>

</div>


<!--======================================================
MAIN FORM
=======================================================-->

<div class="upload-card">


<form
action="save.php"
method="POST"
enctype="multipart/form-data"
id="uploadForm"
>


<!--====================================================
BASIC INFORMATION
=====================================================-->

<div class="form-section">


<div class="section-heading">

<div class="section-icon">

<i class="fa-solid fa-layer-group"></i>

</div>


<div>

<h3 class="section-title">

Material Information

</h3>


<p class="section-subtitle">

कक्षा और विषय चुनें

</p>

</div>

</div>


<div class="row g-4">


<!--==================================================
CLASS
===================================================-->

<div class="col-lg-6">


<label class="form-label-premium">

<i class="fa-solid fa-graduation-cap"></i>

Select Class

</label>


<div class="class-selector">


<div class="class-options">


<?php

for(
    $i=1;
    $i<=12;
    $i++
){

?>

<div class="class-option">


<input
type="checkbox"
name="classes[]"
value="<?php echo $i; ?>"
id="class_<?php echo $i; ?>"
>


<label
for="class_<?php echo $i; ?>"
>

Class <?php echo $i; ?>

</label>


</div>

<?php

}

?>

</div>


<div
id="selectedClasses"
class="selected-classes"
></div>


</div>


<small class="folder-help">

<i class="fa-solid fa-circle-info"></i>

एक या एक से अधिक classes चुन सकते हैं।

</small>


</div>


<!--==================================================
SUBJECT
===================================================-->

<div class="col-lg-6">


<label class="form-label-premium">

<i class="fa-solid fa-book"></i>

Subject

</label>


<select
name="subject"
id="subject"
class="form-select"
required
onchange="changeSubject()"
>


<option value="">

Select Subject

</option>


<?php

foreach(
    $subjects
    as $sub
){

?>

<option
value="<?php

echo htmlspecialchars(
    $sub
);

?>"
<?php

echo
($subject==$sub)
    ? 'selected'
    : '';

?>
>

<?php

echo htmlspecialchars(
    $sub
);

?>

</option>

<?php

}

?>


</select>


<small class="folder-help">

<i class="fa-solid fa-circle-info"></i>

Material का सही subject चुनें।

</small>


</div>


</div>

</div>


<!--====================================================
FOLDER
=====================================================-->

<div class="form-section">


<div class="section-heading">

<div class="section-icon">

<i class="fa-solid fa-folder-tree"></i>

</div>


<div>

<h3 class="section-title">

Organize Material

</h3>


<p class="section-subtitle">

Existing folder चुनें या नया folder बनाएं

</p>

</div>

</div>


<div class="row g-4">


<!--==================================================
EXISTING FOLDER
===================================================-->

<div class="col-lg-6">


<div class="folder-box">


<label class="form-label-premium">

<i class="fa-solid fa-folder-open"></i>

Existing Folder

</label>


<select
name="folder_name"
id="folder_name"
class="form-select"
>

<option value="">

Select Existing Folder

</option>


<?php

foreach(
    $folders
    as $folder
){

?>

<option
value="<?php

echo htmlspecialchars(
    $folder['folder_name']
);

?>"
>

<?php

echo htmlspecialchars(
    $folder['folder_name']
);

?>

</option>

<?php

}

?>

</select>


<small class="folder-help">

Existing folder में material save करें।

</small>


</div>

</div>


<!--==================================================
NEW FOLDER
===================================================-->

<div class="col-lg-6">


<div class="folder-box">


<label class="form-label-premium">

<i class="fa-solid fa-folder-plus"></i>

Create New Folder

</label>


<input
type="text"
name="new_folder"
id="new_folder"
class="form-control"
placeholder="Example: Chapter 1"
autocomplete="off"
>


<small class="folder-help">

नया folder बनाने के लिए Existing Folder खाली रखें।

</small>


</div>

</div>


</div>

</div>


<!--====================================================
MATERIAL DETAILS
=====================================================-->

<div class="form-section">


<div class="section-heading">

<div class="section-icon">

<i class="fa-solid fa-file-lines"></i>

</div>


<div>

<h3 class="section-title">

Material Details

</h3>


<p class="section-subtitle">

Title और description जोड़ें

</p>

</div>

</div>


<!--==================================================
TITLE
===================================================-->

<div class="mb-4">


<label class="form-label-premium">

<i class="fa-solid fa-heading"></i>

Material Title

</label>


<input
type="text"
name="title"
class="form-control"
placeholder="Example: Chapter 1 Notes"
required
maxlength="255"
autocomplete="off"
>


</div>


<!--==================================================
DESCRIPTION
===================================================-->

<div>


<label class="form-label-premium">

<i class="fa-solid fa-align-left"></i>

Description

</label>


<textarea
name="description"
rows="4"
class="form-control"
placeholder="Write a short description about this material..."
></textarea>


</div>


</div>


<!--====================================================
FILES & VIDEO
=====================================================-->

<div class="form-section">


<div class="section-heading">

<div class="section-icon">

<i class="fa-solid fa-paperclip"></i>

</div>


<div>

<h3 class="section-title">

Resource Upload

</h3>


<p class="section-subtitle">

PDF या YouTube resource जोड़ें

</p>

</div>

</div>


<div class="row g-4">


<!--==================================================
PDF
===================================================-->

<div class="col-lg-6">


<label class="form-label-premium">

<i
class="
fa-solid
fa-file-pdf
text-danger
"
></i>

Upload PDF

</label>


<div
class="pdf-upload"
id="pdfUploadArea"
onclick="
document.getElementById('pdf').click();
"
>


<div class="pdf-icon">

<i class="fa-solid fa-file-pdf"></i>

</div>


<h4 class="pdf-title">

Click to Select PDF

</h4>


<p class="pdf-subtitle">

या PDF को यहाँ drag & drop करें

</p>


<span class="pdf-limit">

<i class="fa-solid fa-shield-halved"></i>

Maximum File Size: 20 MB

</span>


<input
type="file"
name="pdf"
id="pdf"
accept=".pdf,application/pdf"
hidden
required
>


</div>


<div
id="selectedFile"
class="selected-file"
>

<i
class="
fa-solid
fa-file-pdf
text-danger
"
></i>


<span
id="fileName"
class="file-name"
></span>


<span
id="fileSize"
class="ms-auto"
></span>

</div>


</div>


<!--==================================================
YOUTUBE
===================================================-->

<div class="col-lg-6">


<label class="form-label-premium">

<i
class="
fa-brands
fa-youtube
youtube-icon
"
></i>

YouTube Video Link

</label>


<div class="youtube-box">


<div
class="
d-flex
align-items-center
gap-3
mb-3
"
>

<div
style="
width:45px;
height:45px;
border-radius:13px;
display:flex;
align-items:center;
justify-content:center;
background:#fff0f1;
font-size:20px;
"
>

<i
class="
fa-brands
fa-youtube
text-danger
"
></i>

</div>


<div>

<div
style="
font-size:13px;
font-weight:800;
color:#334155;
"
>

Video Resource

</div>


<div
style="
font-size:10px;
color:#94a3b8;
"
>

Optional

</div>

</div>

</div>


<input
type="url"
name="video_link"
class="form-control"
placeholder="https://youtube.com/watch?v=..."
autocomplete="off"
>


<small class="folder-help">

<i class="fa-solid fa-circle-info"></i>

अगर video नहीं है तो इसे खाली छोड़ सकते हैं।

</small>


</div>


</div>


</div>

</div>


<!--====================================================
ACTION AREA
=====================================================-->

<div class="action-area">


<div
class="
d-flex
gap-2
flex-wrap
"
>


<button
type="submit"
class="
btn
btn-premium
btn-upload
"
id="uploadBtn"
>

<i class="fa-solid fa-cloud-arrow-up"></i>

&nbsp;

Upload Material

</button>


<a
href="<?php

echo $subject!=''
    ? 'folders.php?subject='
      .urlencode($subject)
    : 'index.php';

?>"
class="
btn
btn-premium
btn-back
"
>

<i class="fa-solid fa-arrow-left"></i>

&nbsp;

Back

</a>


<button
type="reset"
class="
btn
btn-premium
btn-reset
"
id="resetBtn"
>

<i class="fa-solid fa-rotate-right"></i>

&nbsp;

Reset

</button>


</div>

</div>


</form>


</div>


</div>

</div>


<!--======================================================
BOOTSTRAP
=======================================================-->

<script
src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>


<script>

/*========================================================
CHANGE SUBJECT
========================================================*/

function changeSubject(){

    const subject =
        document.getElementById(
            "subject"
        ).value;


    if(subject !== ""){

        window.location.href =
            "upload.php?subject="
            +
            encodeURIComponent(
                subject
            );

    }

}


/*========================================================
CLASS SELECTION
========================================================*/

const classInputs =
document.querySelectorAll(
    'input[name="classes[]"]'
);


const selectedClasses =
document.getElementById(
    "selectedClasses"
);


function updateClasses(){

    selectedClasses.innerHTML="";


    classInputs.forEach(
        function(input){

            if(input.checked){

                const chip =
                    document.createElement(
                        "span"
                    );


                chip.className =
                    "selected-chip";


                chip.innerHTML =
                    '<i class="fa-solid fa-check"></i> '
                    +
                    'Class '
                    +
                    input.value;


                selectedClasses.appendChild(
                    chip
                );

            }

        }
    );

}


classInputs.forEach(
    function(input){

        input.addEventListener(
            "change",
            updateClasses
        );

    }
);


updateClasses();


/*========================================================
PDF
========================================================*/

const pdf =
document.getElementById(
    "pdf"
);


const pdfArea =
document.getElementById(
    "pdfUploadArea"
);


const selectedFile =
document.getElementById(
    "selectedFile"
);


const fileName =
document.getElementById(
    "fileName"
);


const fileSize =
document.getElementById(
    "fileSize"
);


const MAX_SIZE =
20 * 1024 * 1024;


function showPDF(file){

    if(!file){

        return;

    }


    if(
        file.type !==
        "application/pdf"
        &&
        !file.name
        .toLowerCase()
        .endsWith(".pdf")
    ){

        alert(
            "Please select a PDF file."
        );

        pdf.value="";

        selectedFile
            .classList
            .remove("show");

        return;

    }


    if(file.size > MAX_SIZE){

        alert(
            "Maximum PDF size is 20 MB."
        );

        pdf.value="";

        selectedFile
            .classList
            .remove("show");

        return;

    }


    fileName.textContent =
        file.name;


    let sizeMB =
        (
            file.size /
            (1024 * 1024)
        ).toFixed(2);


    fileSize.textContent =
        sizeMB + " MB";


    selectedFile
        .classList
        .add("show");

}


/*========================================================
FILE SELECT
========================================================*/

pdf.addEventListener(
    "change",
    function(){

        if(this.files.length > 0){

            showPDF(
                this.files[0]
            );

        }

    }
);


/*========================================================
DRAG & DROP
========================================================*/

[
    "dragenter",
    "dragover"
]
.forEach(
    function(eventName){

        pdfArea.addEventListener(
            eventName,
            function(e){

                e.preventDefault();

                e.stopPropagation();

                pdfArea
                    .classList
                    .add("dragover");

            }
        );

    }
);


[
    "dragleave",
    "drop"
]
.forEach(
    function(eventName){

        pdfArea.addEventListener(
            eventName,
            function(e){

                e.preventDefault();

                e.stopPropagation();

                pdfArea
                    .classList
                    .remove("dragover");

            }
        );

    }
);


pdfArea.addEventListener(
    "drop",
    function(e){

        const files =
            e.dataTransfer.files;


        if(files.length > 0){

            pdf.files =
                files;


            showPDF(
                files[0]
            );

        }

    }
);


/*========================================================
FOLDER LOGIC
========================================================*/

const folder =
document.getElementById(
    "folder_name"
);


const newFolder =
document.getElementById(
    "new_folder"
);


folder.addEventListener(
    "change",
    function(){

        if(
            this.value.trim() !== ""
        ){

            newFolder.value="";

            newFolder.disabled=true;

        }else{

            newFolder.disabled=false;

        }

    }
);


newFolder.addEventListener(
    "input",
    function(){

        if(
            this.value.trim() !== ""
        ){

            folder.value="";

            folder.disabled=true;

        }else{

            folder.disabled=false;

        }

    }
);


/*========================================================
RESET
========================================================*/

document
.getElementById("resetBtn")
.addEventListener(
    "click",
    function(){

        setTimeout(
            function(){

                selectedFile
                    .classList
                    .remove("show");

                fileName.textContent="";

                fileSize.textContent="";

                folder.disabled=false;

                newFolder.disabled=false;

                updateClasses();

            },
            50
        );

    }
);


/*========================================================
SUBMIT PROTECTION
========================================================*/

document
.getElementById("uploadForm")
.addEventListener(
    "submit",
    function(){

        const uploadBtn =
            document.getElementById(
                "uploadBtn"
            );


        uploadBtn.disabled=true;


        uploadBtn.innerHTML =
            '<i class="fa-solid fa-spinner fa-spin"></i>'
            +
            '&nbsp; Uploading...';

    }
);

</script>


</body>

</html>