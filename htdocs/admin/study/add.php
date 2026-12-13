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

/*=========================================
LOAD FOLDERS
=========================================*/

try{

$folderStmt=$conn->prepare("

SELECT DISTINCT folder_name

FROM study_material

WHERE folder_name IS NOT NULL
AND folder_name!=''

ORDER BY folder_name ASC

");

$folderStmt->execute();

$folders=$folderStmt->fetchAll(PDO::FETCH_ASSOC);

}catch(Exception $e){

$folders=[];

}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>Upload Study Material</title>

<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet">

<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link
rel="stylesheet"
href="../assets/css/admin.css">

<style>

.card{

border:none;

border-radius:18px;

box-shadow:0 5px 18px rgba(0,0,0,.08);

}

.section-title{

font-weight:700;

color:#0d6efd;

margin-bottom:20px;

}

.folder-box{

background:#f8f9ff;

padding:15px;

border-radius:12px;

border:1px solid #dbe6ff;

}

</style>

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid mt-4">

<div class="card">

<div class="card-header bg-primary text-white">

<h4 class="mb-0">

<i class="fa-solid fa-book-open"></i>

Upload Study Material

</h4>

</div>

<div class="card-body">

<form

action="insert.php"

method="POST"

enctype="multipart/form-data">

<h5 class="section-title">

<i class="fa-solid fa-graduation-cap"></i>

Select Classes

</h5>

<div class="row">
<!-- =========================
SELECT CLASSES
========================= -->

<div class="col-12 mb-4">

<label class="form-label fw-bold">

<i class="fa-solid fa-graduation-cap"></i>

Select Classes

</label>

<div class="card border-primary">

<div class="card-body">

<div class="form-check mb-3">

<input
class="form-check-input"
type="checkbox"
id="selectAll">

<label
class="form-check-label fw-bold text-primary"
for="selectAll">

All Classes

</label>

</div>

<div class="row">

<?php

for($i=1;$i<=12;$i++){

?>

<div class="col-xl-2 col-lg-3 col-md-4 col-6 mb-2">

<div class="form-check">

<input
class="form-check-input class-checkbox"
type="checkbox"
name="class[]"
value="<?php echo $i;?>"
id="class<?php echo $i;?>">

<label
class="form-check-label"
for="class<?php echo $i;?>">

Class <?php echo $i;?>

</label>

</div>

</div>

<?php

}

?>

</div>

</div>

</div>

</div>

<!-- =========================
SUBJECT
========================= -->

<div class="col-md-4 mb-3">

<label class="form-label">

Subject

</label>

<select
name="subject"
class="form-select"
required>

<option value="">Select Subject</option>

<option>Mathematics</option>

<option>Science</option>

<option>English</option>

<option>Hindi</option>

<option>Social Science</option>

<option>Computer</option>

<option>Physics</option>

<option>Chemistry</option>

<option>Biology</option>

<option>History</option>

<option>Geography</option>

<option>Political Science</option>

<option>Economics</option>

<option>Business Studies</option>

<option>Accountancy</option>

</select>

</div>

<!-- =========================
SELECT EXISTING FOLDER
========================= -->

<div class="col-md-4 mb-3">

<label class="form-label">

Existing Folder

</label>

<select
name="folder_name"
class="form-select">

<option value="">

No Folder

</option>

<?php

foreach($folders as $folder){

?>

<option
value="<?php echo htmlspecialchars($folder['folder_name']); ?>">

📁 <?php echo htmlspecialchars($folder['folder_name']); ?>

</option>

<?php

}

?>

</select>

<small class="text-muted">

Choose an existing folder if available.

</small>

</div>

<!-- =========================
NEW FOLDER
========================= -->

<div class="col-md-4 mb-3">

<label class="form-label">

Create New Folder

</label>

<input
type="text"
name="new_folder"
class="form-control"
placeholder="Example : Chapter 1">

<small class="text-primary">

If entered, this folder will be created automatically.

</small>

</div>
<!-- =========================
TITLE
========================= -->

<div class="col-md-6 mb-3">

<label class="form-label">

Material Title

</label>

<input

type="text"

name="title"

class="form-control"

placeholder="Example : Chapter 1 Notes"

required>

</div>

<!-- =========================
DISPLAY ORDER
========================= -->

<div class="col-md-2 mb-3">

<label class="form-label">

Order

</label>

<input

type="number"

name="display_order"

class="form-control"

value="1"

min="1">

</div>

<!-- =========================
NEW BADGE
========================= -->

<div class="col-md-2 mb-3">

<label class="form-label">

Show NEW

</label>

<select

name="is_new"

class="form-select">

<option value="1">

Yes

</option>

<option value="0">

No

</option>

</select>

</div>

<!-- =========================
IMPORTANT
========================= -->

<div class="col-md-2 mb-3">

<label class="form-label">

Important

</label>

<select

name="is_important"

class="form-select">

<option value="0">

No

</option>

<option value="1">

Yes

</option>

</select>

</div>

<!-- =========================
DESCRIPTION
========================= -->

<div class="col-12 mb-3">

<label class="form-label">

Description

</label>

<textarea

name="description"

rows="4"

class="form-control"

placeholder="Write short description..."></textarea>

</div>

<!-- =========================
UPLOAD PDF
========================= -->

<div class="col-md-6 mb-3">

<label class="form-label">

Upload PDF

</label>

<input

type="file"

name="pdf"

class="form-control"

accept=".pdf">

<small class="text-muted">

Maximum File Size : 10 MB

</small>

</div>

<!-- =========================
YOUTUBE LINK
========================= -->

<div class="col-md-6 mb-3">

<label class="form-label">

YouTube Video Link

</label>

<input

type="url"

name="video_link"

class="form-control"

placeholder="https://youtube.com/watch?v=...">

</div>

<hr class="my-4">

<div class="alert alert-info">

<h6>

<i class="fa-solid fa-circle-info"></i>

Upload Tips

</h6>

<ul class="mb-0">

<li>Subject और Folder सही चुनें।</li>

<li>एक Folder में एक Chapter का Material रखें।</li>

<li>Title छोटा और स्पष्ट रखें।</li>

<li>जरूरत होने पर Video Link भी जोड़ें।</li>

</ul>

</div>
<!-- =========================
BUTTONS
========================= -->

<div class="col-12 mt-4">

<button
type="submit"
class="btn btn-success btn-lg">

<i class="fa-solid fa-floppy-disk"></i>

Save Study Material

</button>

<a
href="index.php"
class="btn btn-secondary btn-lg">

<i class="fa-solid fa-arrow-left"></i>

Back

</a>

<button
type="reset"
class="btn btn-warning btn-lg">

<i class="fa-solid fa-rotate-right"></i>

Reset

</button>

</div>

</div>

</form>

</div>

</div>

</div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>

/*=========================
SELECT ALL CLASS
=========================*/

const selectAll=document.getElementById("selectAll");

selectAll.addEventListener("change",function(){

document.querySelectorAll(".class-checkbox").forEach(function(box){

box.checked=selectAll.checked;

});

});

document.querySelectorAll(".class-checkbox").forEach(function(box){

box.addEventListener("change",function(){

let total=document.querySelectorAll(".class-checkbox").length;

let checked=document.querySelectorAll(".class-checkbox:checked").length;

selectAll.checked=(total===checked);

});

});

/*=========================
FOLDER LOGIC
=========================*/

const folderSelect=document.querySelector("[name='folder_name']");

const newFolder=document.querySelector("[name='new_folder']");

folderSelect.addEventListener("change",function(){

if(this.value!=""){

newFolder.value="";

newFolder.disabled=true;

}else{

newFolder.disabled=false;

}

});

newFolder.addEventListener("keyup",function(){

if(this.value.trim()!=""){

folderSelect.disabled=true;

}else{

folderSelect.disabled=false;

}

});

/*=========================
PDF SIZE
=========================*/

document.querySelector("[name='pdf']").addEventListener("change",function(){

if(this.files.length==0){

return;

}

let size=this.files[0].size;

if(size>(10*1024*1024)){

alert("Maximum File Size is 10 MB");

this.value="";

}

});

</script>

</body>

</html>