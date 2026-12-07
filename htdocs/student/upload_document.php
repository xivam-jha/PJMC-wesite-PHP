<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()==PHP_SESSION_NONE){
    session_name('PJMC_STUDENT_SESSION');
session_start();
}

if(!isset($_SESSION['student_id'])){
    header("Location:login.php");
    exit;
}

require_once("../config.php");

$studentId=(int)$_SESSION['student_id'];

/*====================================
LOAD STUDENT
====================================*/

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

/*====================================
UPLOAD PERMISSION
====================================*/

if($student['document_upload_permission']==0){
    die("
    <center style='margin-top:80px;font-family:Arial'>
    <h2>🚫 Upload Disabled</h2>
    <p>Document Upload has been disabled by Administrator.</p>
    <a href='documents.php'>Back</a>
    </center>
    ");
}

/*====================================
LOAD CATEGORIES
====================================*/

$catStmt=$conn->prepare("
SELECT *
FROM document_categories
WHERE status=1
ORDER BY category_name ASC
");

$catStmt->execute();

$categories=$catStmt->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>

<html>

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width,initial-scale=1">

<title>Upload Document</title>

<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet">

<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

body{

background:#f5f7fb;

}

.header{

background:linear-gradient(135deg,#0d6efd,#2563eb);

color:#fff;

padding:22px;

border-radius:0 0 20px 20px;

}

.card-box{

background:#fff;

border:none;

border-radius:18px;

box-shadow:0 5px 18px rgba(0,0,0,.08);

margin-top:25px;

padding:25px;

}

.upload-box{

border:2px dashed #0d6efd;

border-radius:15px;

padding:35px;

text-align:center;

background:#f8fbff;

cursor:pointer;

transition:.3s;

}

.upload-box:hover{

background:#eef5ff;

}

.upload-icon{

font-size:60px;

color:#0d6efd;

margin-bottom:15px;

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

Upload your important documents securely.

</p>

</div>

</div>

<div class="container py-4">

<div class="card-box">

<form

method="post"

action="save_document.php"

enctype="multipart/form-data">

<div class="mb-3">

<label class="form-label fw-bold">

Category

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

<option value="<?php echo $cat['id'];?>">

<?php echo htmlspecialchars($cat['category_name']);?>

</option>

<?php

}

?>

</select>

</div>

<div class="mb-3">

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
<div class="mb-3">

<label class="form-label fw-bold">

Choose Document

</label>

<div class="upload-box" onclick="document.getElementById('document').click();">

<div class="upload-icon">

<i class="fa-solid fa-cloud-arrow-up"></i>

</div>

<h5>

Click Here to Select File

</h5>

<p class="text-muted mb-0">

PDF / JPG / JPEG / PNG

<br>

Maximum File Size : <b>3 MB</b>

</p>

<input

type="file"

id="document"

name="document"

accept=".pdf,.jpg,.jpeg,.png"

hidden

required>

</div>

<div

id="fileName"

class="mt-3 text-success fw-bold">

</div>

</div>

<div class="mb-3">

<label class="form-label fw-bold">

Description

</label>

<textarea

name="description"

rows="4"

class="form-control"

placeholder="Optional..."></textarea>

</div>

<div class="alert alert-info">

<h6>

<i class="fa-solid fa-circle-info"></i>

Upload Guidelines

</h6>

<ul class="mb-0">

<li>Maximum File Size : <b>3 MB</b></li>

<li>Allowed Files : PDF, JPG, JPEG, PNG</li>

<li>Upload only clear and readable documents.</li>

<li>Do not upload duplicate documents.</li>

</ul>

</div>

<div class="d-grid gap-2">

<button

type="submit"

class="btn btn-primary btn-lg">

<i class="fa-solid fa-cloud-arrow-up"></i>

Upload Document

</button>

<a

href="documents.php"

class="btn btn-secondary">

<i class="fa-solid fa-arrow-left"></i>

Back to Documents

</a>

</div>

</form>

</div>

</div>

<script>

const fileInput=document.getElementById("document");

const fileName=document.getElementById("fileName");

fileInput.addEventListener("change",function(){

if(this.files.length==0){

fileName.innerHTML="";

return;

}

let file=this.files[0];

if(file.size>(3*1024*1024)){

alert("Maximum File Size is 3 MB");

this.value="";

fileName.innerHTML="";

return;

}

fileName.innerHTML="Selected File : <b>"+file.name+"</b>";

});

</script>


<!-- Common Fixed Bottom Navigation -->
<?php require_once __DIR__ . '/bottom_nav.php'; ?>


<script src="/student/global-language.js"></script>
</body>

</html>