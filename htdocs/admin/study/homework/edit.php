<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()==PHP_SESSION_NONE){
    session_start();
}

if(!isset($_SESSION['admin_id'])){
    header("Location:../../login.php");
    exit;
}

require_once("../../../config.php");

/*=========================================
GET ID
=========================================*/

$id=isset($_GET['id']) ? intval($_GET['id']) : 0;

if($id<=0){
    die("Invalid Homework ID");
}

/*=========================================
LOAD HOMEWORK
=========================================*/

$stmt=$conn->prepare("
SELECT *
FROM homework
WHERE id=?
LIMIT 1
");

$stmt->execute([$id]);

$homework=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$homework){
    die("Homework Not Found");
}

/*=========================================
SUBJECTS
=========================================*/

$subjects=[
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

<meta
name="viewport"
content="width=device-width,initial-scale=1">

<title>

Edit Homework

</title>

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

body{

background:#eef3fb;

}

.edit-card{

border:none;

border-radius:20px;

box-shadow:0 5px 20px rgba(0,0,0,.08);

}

.form-label{

font-weight:600;

}

</style>

</head>

<body>

<?php include("../../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../../includes/topbar.php"); ?>

<div class="container-fluid mt-4">

<div class="card edit-card">

<div class="card-header bg-warning">

<h4 class="mb-0 text-dark">

<i class="fa-solid fa-pen-to-square"></i>

Edit Homework

</h4>

</div>

<div class="card-body">

<form
action="update.php"
method="POST"
enctype="multipart/form-data">

<input
type="hidden"
name="id"
value="<?php echo $homework['id']; ?>">

<div class="row">
<!-- =========================
CLASS
========================= -->

<div class="col-md-6 mb-3">

<label class="form-label">

Class

</label>

<select
name="class"
class="form-select"
required>

<?php

for($i=1;$i<=12;$i++){

?>

<option
value="<?php echo $i; ?>"
<?php if($homework['class']==$i) echo "selected"; ?>>

Class <?php echo $i; ?>

</option>

<?php

}

?>

</select>

</div>

<!-- =========================
SUBJECT
========================= -->

<div class="col-md-6 mb-3">

<label class="form-label">

Subject

</label>

<select
name="subject"
class="form-select"
required>

<?php

foreach($subjects as $subject){

?>

<option
value="<?php echo htmlspecialchars($subject); ?>"
<?php if($homework['subject']==$subject) echo "selected"; ?>>

<?php echo htmlspecialchars($subject); ?>

</option>

<?php

}

?>

</select>

</div>

<!-- =========================
TITLE
========================= -->

<div class="col-12 mb-3">

<label class="form-label">

Homework Title

</label>

<input
type="text"
name="title"
class="form-control"
value="<?php echo htmlspecialchars($homework['title']); ?>"
required>

</div>

<!-- =========================
DESCRIPTION
========================= -->

<div class="col-12 mb-3">

<label class="form-label">

Homework Description

</label>

<textarea
name="description"
rows="6"
class="form-control"><?php echo htmlspecialchars($homework['description']); ?></textarea>

</div>

<!-- =========================
DUE DATE
========================= -->

<div class="col-md-6 mb-3">

<label class="form-label">

Due Date

</label>

<input
type="date"
name="due_date"
class="form-control"
value="<?php echo $homework['due_date']; ?>">

</div>

<!-- =========================
CURRENT PDF
========================= -->

<div class="col-md-6 mb-3">

<label class="form-label">

Current PDF

</label>

<?php

if($homework['pdf_file']!=""){

?>

<div class="alert alert-success">

<i class="fa-solid fa-file-pdf text-danger"></i>

<?php echo htmlspecialchars($homework['pdf_file']); ?>

</div>

<?php

}else{

?>

<div class="alert alert-warning">

No PDF Uploaded

</div>

<?php

}

?>

</div>

<!-- =========================
NEW PDF
========================= -->

<div class="col-12 mb-4">

<label class="form-label">

Replace PDF (Optional)

</label>

<input
type="file"
name="pdf"
class="form-control"
accept=".pdf">

<small class="text-muted">

Leave empty to keep existing PDF.

</small>

</div>
<!-- =========================
BUTTONS
========================= -->

<div class="col-12 mt-3">

<button
type="submit"
class="btn btn-success btn-lg">

<i class="fa-solid fa-floppy-disk"></i>

Update Homework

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
PDF VALIDATION
=========================*/

document.querySelector('input[name="pdf"]').addEventListener("change",function(){

if(this.files.length==0) return;

let file=this.files[0];

if(file.size>(20*1024*1024)){

alert("Maximum PDF Size is 20 MB");

this.value="";

return;

}

let ext=file.name.split(".").pop().toLowerCase();

if(ext!="pdf"){

alert("Only PDF Allowed");

this.value="";

return;

}

});

</script>

</body>

</html>