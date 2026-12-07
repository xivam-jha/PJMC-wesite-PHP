<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location:../../login.php");
    exit;
}

require_once("../../../config.php");

$subjects = [
    "Mathematics",
    "Science",
    "Social Science",
    "Other"
];

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width,initial-scale=1">

<title>Add Homework</title>

<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet">

<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link
rel="stylesheet"
href="../../assets/css/admin.css">

<style>

/* =========================================
   PAGE
========================================= */

body{
    background:#eef3fb;
}


/* =========================================
   MAIN CARD
========================================= */

.homework-form-card{

    border:none;

    border-radius:26px;

    background:#fff;

    box-shadow:
        0 15px 45px rgba(0,0,0,.08);

    overflow:hidden;

}


/* =========================================
   HEADER
========================================= */

.form-header{

    padding:25px 28px;

    color:#fff;

    background:
        linear-gradient(
            135deg,
            #0d6efd,
            #6610f2
        );

    position:relative;

    overflow:hidden;

}

.form-header:after{

    content:"";

    position:absolute;

    width:180px;

    height:180px;

    border-radius:50%;

    right:-60px;

    top:-80px;

    background:rgba(255,255,255,.12);

}

.form-header h3{

    margin:0;

    font-weight:800;

    position:relative;

    z-index:2;

}

.form-header p{

    margin:6px 0 0;

    opacity:.85;

    position:relative;

    z-index:2;

}


/* =========================================
   FORM
========================================= */

.form-body{

    padding:30px;

}

.form-label{

    font-weight:700;

    color:#263248;

    margin-bottom:9px;

}


/* =========================================
   INPUTS
========================================= */

.form-control,
.form-select{

    min-height:50px;

    border-radius:14px;

    border:1px solid #dce3ef;

    padding:10px 15px;

    box-shadow:none;

    transition:.25s;

}

.form-control:focus,
.form-select:focus{

    border-color:#6c63ff;

    box-shadow:
        0 0 0 4px rgba(108,99,255,.10);

}


/* =========================================
   CLASS SELECTOR
========================================= */

.class-selector{

    display:grid;

    grid-template-columns:
        repeat(4,1fr);

    gap:12px;

    margin-top:5px;

}


/* =========================================
   CLASS ITEM
========================================= */

.class-option{

    position:relative;

}

.class-option input{

    position:absolute;

    opacity:0;

    pointer-events:none;

}

.class-box{

    min-height:58px;

    border:1.5px solid #dce3ef;

    border-radius:16px;

    display:flex;

    align-items:center;

    justify-content:center;

    gap:8px;

    cursor:pointer;

    background:#fff;

    color:#4c5668;

    font-weight:700;

    transition:.25s;

    user-select:none;

}

.class-box i{

    font-size:15px;

    opacity:.6;

}

.class-box:hover{

    transform:translateY(-2px);

    border-color:#6c63ff;

    box-shadow:
        0 7px 20px rgba(108,99,255,.12);

}


/* =========================================
   SELECTED CLASS
========================================= */

.class-option input:checked + .class-box{

    color:#fff;

    border-color:#5b5be7;

    background:
        linear-gradient(
            135deg,
            #0d6efd,
            #6f42c1
        );

    box-shadow:
        0 8px 22px rgba(80,80,220,.25);

    transform:translateY(-2px);

}

.class-option input:checked + .class-box i{

    opacity:1;

}


/* =========================================
   CLASS TOOLBAR
========================================= */

.class-toolbar{

    display:flex;

    justify-content:space-between;

    align-items:center;

    gap:10px;

    margin-top:12px;

    flex-wrap:wrap;

}

.selected-count{

    font-size:13px;

    font-weight:700;

    color:#6c63ff;

}

.class-tool-btn{

    border:none;

    background:#f1f3f9;

    color:#485266;

    padding:7px 13px;

    border-radius:10px;

    font-size:12px;

    font-weight:700;

    cursor:pointer;

}

.class-tool-btn:hover{

    background:#e4e8f4;

}


/* =========================================
   PDF BOX
========================================= */

.pdf-upload{

    border:2px dashed #cfd7e8;

    border-radius:18px;

    padding:25px;

    text-align:center;

    background:#fafbfe;

    transition:.25s;

}

.pdf-upload:hover{

    border-color:#6c63ff;

    background:#f7f6ff;

}

.pdf-icon{

    width:65px;

    height:65px;

    border-radius:18px;

    margin:0 auto 12px;

    display:flex;

    align-items:center;

    justify-content:center;

    background:#fff0f1;

    color:#dc3545;

    font-size:28px;

}

.pdf-upload input{

    max-width:500px;

    margin:auto;

}


/* =========================================
   SUBMIT BUTTON
========================================= */

.submit-btn{

    border:none;

    min-height:54px;

    padding:0 28px;

    border-radius:15px;

    color:#fff;

    font-weight:800;

    background:
        linear-gradient(
            135deg,
            #0d6efd,
            #6610f2
        );

    box-shadow:
        0 10px 25px rgba(13,110,253,.25);

    transition:.25s;

}

.submit-btn:hover{

    transform:translateY(-2px);

    box-shadow:
        0 14px 30px rgba(13,110,253,.30);

}


/* =========================================
   CANCEL
========================================= */

.cancel-btn{

    min-height:54px;

    padding:0 25px;

    border-radius:15px;

    display:inline-flex;

    align-items:center;

    justify-content:center;

    text-decoration:none;

    font-weight:700;

    color:#5b6472;

    background:#f1f3f7;

}


/* =========================================
   RESPONSIVE
========================================= */

@media(max-width:700px){

    .class-selector{

        grid-template-columns:
            repeat(3,1fr);

    }

    .form-body{

        padding:20px;

    }

}

@media(max-width:450px){

    .class-selector{

        grid-template-columns:
            repeat(2,1fr);

    }

}

</style>

</head>

<body>

<?php include("../../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../../includes/topbar.php"); ?>


<div class="container-fluid mt-4 mb-5">

<div class="homework-form-card">


<!-- =====================================
     HEADER
===================================== -->

<div class="form-header">

<h3>

<i class="fa-solid fa-book-open-reader"></i>

&nbsp; Add New Homework

</h3>

<p>

Create and assign homework to one or multiple classes

</p>

</div>


<!-- =====================================
     FORM
===================================== -->

<div class="form-body">

<form
action="save.php"
method="POST"
enctype="multipart/form-data"
id="homeworkForm">


<!-- =====================================
     CLASS
===================================== -->

<div class="mb-4">

<label class="form-label">

<i class="fa-solid fa-graduation-cap text-primary"></i>

&nbsp; Select Class

</label>


<div class="class-selector">


<?php

for($i=1;$i<=12;$i++){

?>

<label class="class-option">

<input
type="checkbox"
name="class[]"
value="<?php echo $i; ?>"
>

<div class="class-box">

<i class="fa-solid fa-graduation-cap"></i>

Class <?php echo $i; ?>

</div>

</label>

<?php

}

?>

</div>


<div class="class-toolbar">

<div>

<span class="selected-count"
id="selectedCount">

0 Classes Selected

</span>

</div>

<div>

<button
type="button"
class="class-tool-btn"
onclick="selectAllClasses()">

<i class="fa-solid fa-check-double"></i>

Select All

</button>

<button
type="button"
class="class-tool-btn"
onclick="clearClasses()">

<i class="fa-solid fa-xmark"></i>

Clear

</button>

</div>

</div>

</div>


<!-- =====================================
     SUBJECT
===================================== -->

<div class="row">

<div class="col-md-6 mb-4">

<label class="form-label">

<i class="fa-solid fa-book text-success"></i>

&nbsp; Subject

</label>

<select
name="subject"
id="subject"
class="form-select"
required>

<option value="">

Select Subject

</option>

<?php

foreach($subjects as $subject){

?>

<option value="<?php echo htmlspecialchars($subject); ?>">

<?php echo htmlspecialchars($subject); ?>

</option>

<?php

}

?>

</select>

</div>


<!-- =====================================
     OTHER SUBJECT
===================================== -->

<div
class="col-md-6 mb-4"
id="otherSubjectBox"
style="display:none;">

<label class="form-label">

Other Subject

</label>

<input
type="text"
name="other_subject"
id="otherSubject"
class="form-control"
placeholder="Enter subject name">

</div>

</div>


<!-- =====================================
     TITLE
===================================== -->

<div class="mb-4">

<label class="form-label">

<i class="fa-solid fa-heading text-primary"></i>

&nbsp; Homework Title

</label>

<input
type="text"
name="title"
class="form-control"
placeholder="Enter homework title"
required>

</div>


<!-- =====================================
     DESCRIPTION
===================================== -->

<div class="mb-4">

<label class="form-label">

<i class="fa-solid fa-align-left text-info"></i>

&nbsp; Homework Description

</label>

<textarea
name="description"
rows="6"
class="form-control"
placeholder="Write homework details here..."></textarea>

</div>


<!-- =====================================
     DUE DATE
===================================== -->

<div class="row">

<div class="col-md-6 mb-4">

<label class="form-label">

<i class="fa-solid fa-calendar-days text-warning"></i>

&nbsp; Due Date

</label>

<input
type="date"
name="due_date"
class="form-control">

</div>


<!-- =====================================
     PDF
===================================== -->

<div class="col-md-6 mb-4">

<label class="form-label">

<i class="fa-solid fa-file-pdf text-danger"></i>

&nbsp; Homework PDF

</label>

<div class="pdf-upload">

<div class="pdf-icon">

<i class="fa-solid fa-file-pdf"></i>

</div>

<strong>

Upload Homework PDF

</strong>

<div class="small text-muted mt-1 mb-3">

PDF only • Maximum 20 MB

</div>

<input
type="file"
name="pdf"
id="pdf"
class="form-control"
accept=".pdf,application/pdf">

<div
id="pdfName"
class="small text-success mt-2"
style="display:none;">

</div>

</div>

</div>

</div>


<!-- =====================================
     BUTTONS
===================================== -->

<div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mt-3">

<a
href="index.php"
class="cancel-btn">

<i class="fa-solid fa-arrow-left"></i>

&nbsp; Cancel

</a>


<button
type="submit"
class="submit-btn">

<i class="fa-solid fa-cloud-arrow-up"></i>

&nbsp; Publish Homework

</button>

</div>


</form>

</div>

</div>

</div>

</div>


<script>

/* =========================================
   CLASS COUNT
========================================= */

function updateClassCount(){

    const checked =
        document.querySelectorAll(
            'input[name="class[]"]:checked'
        );

    const count =
        checked.length;

    const element =
        document.getElementById(
            'selectedCount'
        );

    if(count===0){

        element.textContent =
            '0 Classes Selected';

    }else if(count===1){

        element.textContent =
            '1 Class Selected';

    }else{

        element.textContent =
            count + ' Classes Selected';

    }

}


/* =========================================
   CHECKBOX EVENTS
========================================= */

document
.querySelectorAll(
    'input[name="class[]"]'
)
.forEach(function(input){

    input.addEventListener(
        'change',
        updateClassCount
    );

});


/* =========================================
   SELECT ALL
========================================= */

function selectAllClasses(){

    document
    .querySelectorAll(
        'input[name="class[]"]'
    )
    .forEach(function(input){

        input.checked=true;

    });

    updateClassCount();

}


/* =========================================
   CLEAR
========================================= */

function clearClasses(){

    document
    .querySelectorAll(
        'input[name="class[]"]'
    )
    .forEach(function(input){

        input.checked=false;

    });

    updateClassCount();

}


/* =========================================
   SUBJECT
========================================= */

const subject =
    document.getElementById(
        'subject'
    );

const otherSubjectBox =
    document.getElementById(
        'otherSubjectBox'
    );

const otherSubject =
    document.getElementById(
        'otherSubject'
    );


subject.addEventListener(
    'change',
    function(){

        if(this.value==="Other"){

            otherSubjectBox.style.display =
                "block";

            otherSubject.required=true;

        }else{

            otherSubjectBox.style.display =
                "none";

            otherSubject.required=false;

            otherSubject.value="";

        }

    }
);


/* =========================================
   PDF NAME
========================================= */

const pdf =
    document.getElementById(
        'pdf'
    );

const pdfName =
    document.getElementById(
        'pdfName'
    );


pdf.addEventListener(
    'change',
    function(){

        if(this.files.length){

            const file =
                this.files[0];

            pdfName.textContent =
                "Selected: " + file.name;

            pdfName.style.display =
                "block";

        }else{

            pdfName.style.display =
                "none";

        }

    }
);


/* =========================================
   FORM VALIDATION
========================================= */

document
.getElementById(
    'homeworkForm'
)
.addEventListener(
    'submit',
    function(e){

        const selected =
            document.querySelectorAll(
                'input[name="class[]"]:checked'
            );

        if(selected.length===0){

            e.preventDefault();

            alert(
                "Please select at least one class."
            );

            return false;

        }

    }
);


/* =========================================
   INITIAL
========================================= */

updateClassCount();

</script>


</body>

</html>