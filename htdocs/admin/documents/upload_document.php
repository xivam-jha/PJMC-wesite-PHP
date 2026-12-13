<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()==PHP_SESSION_NONE){
    session_start();
}

if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

/*=========================
LOAD CATEGORIES
=========================*/

$stmt=$conn->prepare("
SELECT *
FROM document_categories
WHERE status=1
ORDER BY category_name ASC
");

$stmt->execute();

$categories=$stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>Upload Document</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

body{
    background:#eef3fb;
}

.header{
    background:linear-gradient(135deg,#0d6efd,#2563eb);
    color:#fff;
    padding:22px;
    border-radius:0 0 20px 20px;
}

.card-box{
    border:none;
    border-radius:18px;
    box-shadow:0 6px 18px rgba(0,0,0,.08);
}

.upload-type{
    cursor:pointer;
}

.student-search{
    display:none;
}

.class-box{
    display:none;
}

</style>

</head>

<body>

<div class="header">

<div class="container">

<h2>

<i class="fa-solid fa-cloud-arrow-up"></i>

Upload Document

</h2>

<p class="mb-0">

Upload Document for Student, Class or All Students

</p>

</div>

</div>

<div class="container py-4">

<div class="card card-box">

<div class="card-body">

<h4 class="mb-4">

Select Upload Type

</h4>

<div class="row">

<div class="col-md-4 mb-3">

<div class="card upload-type p-4 text-center" data-type="student">

<i class="fa-solid fa-user fa-3x text-primary mb-3"></i>

<h5>Particular Student</h5>

<p class="text-muted">

Upload for One Student

</p>

</div>

</div>

<div class="col-md-4 mb-3">

<div class="card upload-type p-4 text-center" data-type="class">

<i class="fa-solid fa-users fa-3x text-success mb-3"></i>

<h5>Whole Class</h5>

<p class="text-muted">

Upload for Entire Class

</p>

</div>

</div>

<div class="col-md-4 mb-3">

<div class="card upload-type p-4 text-center" data-type="all">

<i class="fa-solid fa-earth-asia fa-3x text-danger mb-3"></i>

<h5>All Students</h5>

<p class="text-muted">

Upload for Everyone

</p>

</div>

</div>

</div>

<hr>

<input
type="hidden"
id="upload_type"
value="">

<div class="student-search">

<label class="form-label fw-bold">

Search Student

</label>

<input

type="text"

id="search"

class="form-control"

placeholder="Search by Name / Father Name / Admission No">

<div

id="studentList"

class="mt-3">

</div>

</div>

<div class="class-box">

<label class="form-label fw-bold mt-3">

Select Class

</label>

class="form-select">

<option value="">

Select Class

</option>

<?php
for($i=1;$i<=10;$i++){
?>

<option value="<?php echo $i; ?>">

Class <?php echo $i; ?>

</option>

<?php
}
?>

</select>

</div>
<hr class="my-4">

<form
id="uploadForm"
method="post"
action="save_document.php"
enctype="multipart/form-data"
style="display:none;">

<input
type="hidden"
name="upload_type"
id="form_upload_type">

<input
type="hidden"
name="student_id"
id="student_id">

<div
id="selectedStudent"
class="alert alert-primary"
style="display:none;">
</div>

<div class="row">

<div class="col-md-6 mb-3">

<label class="form-label fw-bold">

Document Category

</label>

<select
name="category_id"
class="form-select"
required>

<option value="">

Select Category

</option>

<?php
foreach($categories as $cat){
?>

<option value="<?php echo $cat['id']; ?>">

<?php echo htmlspecialchars($cat['category_name']); ?>

</option>

<?php
}
?>

</select>

</div>

<div class="col-md-6 mb-3">

<label class="form-label fw-bold">

Document Name

</label>

<input
type="text"
name="document_name"
class="form-control"
placeholder="Example : Aadhaar Card"
required>

</div>

</div>

<div class="row">

<div class="col-md-6 mb-3">

<label class="form-label fw-bold">

Choose File

</label>

<input
type="file"
name="document"
class="form-control"
accept=".pdf,.jpg,.jpeg,.png"
required>

<small class="text-danger">

Only PDF, JPG, JPEG, PNG

(Max 3 MB)

</small>

</div>

<div class="col-md-6 mb-3">

<label class="form-label fw-bold">

Description

</label>

<textarea
name="description"
rows="3"
class="form-control"
placeholder="Optional..."></textarea>

</div>

</div>

<div class="card border-0 bg-light mb-3">

<div class="card-body text-center">

<i
class="fa-solid fa-cloud-arrow-up fa-3x text-primary mb-3">
</i>

<h5>

Drag & Drop Files Here

</h5>

<p class="text-muted mb-0">

or click

<b>Choose File</b>

Maximum File Size :

<b>3 MB</b>

</p>

</div>

</div>

<div class="d-grid">

<button
type="submit"
class="btn btn-primary btn-lg">

<i class="fa-solid fa-cloud-arrow-up"></i>

Upload Document

</button>

</div>

</form>

<script>

const uploadCards=document.querySelectorAll(".upload-type");

const uploadType=document.getElementById("upload_type");

const formUpload=document.getElementById("form_upload_type");

const studentBox=document.querySelector(".student-search");

const classBox=document.querySelector(".class-box");

const uploadForm=document.getElementById("uploadForm");

uploadCards.forEach(function(card){

card.onclick=function(){

uploadCards.forEach(c=>c.classList.remove("border-primary"));

this.classList.add("border-primary");

let type=this.dataset.type;

uploadType.value=type;

formUpload.value=type;

studentBox.style.display="none";

classBox.style.display="none";

uploadForm.style.display="none";

if(type=="student"){

studentBox.style.display="block";

}

else if(type=="class"){

classBox.style.display="block";

uploadForm.style.display="block";

}

else{

uploadForm.style.display="block";

}

};

});

/*==============================
LIVE STUDENT SEARCH
==============================*/

const searchBox=document.getElementById("search");
const studentList=document.getElementById("studentList");
const selectedStudent=document.getElementById("selectedStudent");
const studentId=document.getElementById("student_id");

function loadStudents(){

    let keyword=searchBox.value;

    fetch(
        "search_student.php?search="+
        encodeURIComponent(keyword)
    )

    .then(res=>res.text())

    .then(data=>{

        studentList.innerHTML=data;

    });

}

searchBox.addEventListener("keyup",loadStudents);

/*==============================
SELECT STUDENT
==============================*/

document.addEventListener("click",function(e){

    let item=e.target.closest(".student-item");

    if(!item){
        return;
    }

    studentId.value=item.dataset.id;

    selectedStudent.style.display="block";

    selectedStudent.innerHTML=`

        <div class="d-flex align-items-center">

            <div>

                <i class="fa-solid fa-circle-check text-success fa-2x me-3"></i>

            </div>

            <div>

                <h5 class="mb-1">${item.dataset.name}</h5>

                <small>

                Admission :

                ${item.dataset.admission}

                </small>

                <br>

                <small>

                Class :

                ${item.dataset.class}

                </small>

            </div>

        </div>

    `;

    uploadForm.style.display="block";

});

/*==============================
CLASS CHANGE
==============================*/

const classSelect=document.getElementById("class");

classSelect.addEventListener("change",function(){

    if(uploadType.value=="class"){

        uploadForm.style.display="block";

    }

});

/*==============================
FILE SIZE CHECK
==============================*/

document.querySelector("[name='document']").addEventListener("change",function(){

    if(this.files.length==0){

        return;

    }

    let size=this.files[0].size;

    if(size>(3*1024*1024)){

        alert("Maximum File Size is 3 MB");

        this.value="";

        return;

    }

});

/*==============================
FORM VALIDATION
==============================*/

uploadForm.addEventListener("submit",function(e){

    if(formUpload.value=="student" && studentId.value==""){

        alert("Please Select Student");

        e.preventDefault();

        return;

    }

    if(formUpload.value=="class" && classSelect.value==""){

        alert("Please Select Class");

        e.preventDefault();

        return;

    }

});

/*==============================
END SCRIPT
==============================*/

</script>

</body>

</html>