<?php
error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()===PHP_SESSION_NONE){
    session_start();
}

if(!isset($_SESSION['admin_id'])){
    header("Location: ../login.php");
    exit;
}

require_once("../../config.php");

if(!isset($_GET['id'])){
    $_SESSION['error']="Invalid Student ID";
    header("Location:index.php");
    exit;
}

$id=(int)$_GET['id'];

$stmt=$conn->prepare("SELECT * FROM students WHERE id=?");
$stmt->execute([$id]);

if($stmt->rowCount()==0){

    $_SESSION['error']="Student Not Found";

    header("Location:index.php");

    exit;

}

$student=$stmt->fetch(PDO::FETCH_ASSOC);

$photo="../../assets/images/default-user.png";

if(!empty($student['photo']) && file_exists("../../uploads/students/".$student['photo']))
{
    $photo="../../uploads/students/".$student['photo'];
}
?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>Edit Student</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link rel="stylesheet" href="../assets/css/admin.css">

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid mt-4">

<?php

if(isset($_SESSION['error'])){

?>

<div class="alert alert-danger alert-dismissible fade show">

<?php

echo htmlspecialchars($_SESSION['error']);

unset($_SESSION['error']);

?>

<button
type="button"
class="btn-close"
data-bs-dismiss="alert">
</button>

</div>

<?php

}

?>

<div class="card shadow">

<div class="card-header bg-warning text-dark">

<h4>

<i class="fa-solid fa-user-pen"></i>

Edit Student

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
value="<?php echo $student['id']; ?>">

<div class="row">

<div class="col-md-3 text-center mb-4">

<img
id="preview"
src="<?php echo $photo; ?>"
class="img-fluid rounded-circle border border-3 mb-3"
style="width:180px;height:180px;object-fit:cover;">

<div>

<label class="btn btn-primary">

<i class="fa-solid fa-camera"></i>

Change Photo

<input
type="file"
name="photo"
accept="image/*"
class="d-none"
onchange="previewImage(event)">

</label>

</div>

</div>

<div class="col-md-9">

<div class="row">

<div class="col-md-6 mb-3">

<label class="form-label">
Admission No
</label>

<input
type="text"
class="form-control"
name="admission_no"
value="<?php echo htmlspecialchars($student['admission_no'] ?? ''); ?>"
readonly>

</div>

<div class="col-md-6 mb-3">

<label class="form-label">
Student Name
</label>

<input
type="text"
class="form-control"
name="student_name"
value="<?php echo htmlspecialchars($student['student_name'] ?? ''); ?>"
required>

</div>

<div class="col-md-6 mb-3">

<label class="form-label">
Father Name
</label>

<input
type="text"
class="form-control"
name="father_name"
value="<?php echo htmlspecialchars($student['father_name'] ?? ''); ?>">

</div>

<div class="col-md-6 mb-3">

<label class="form-label">
Mother Name
</label>

<input
type="text"
class="form-control"
name="mother_name"
value="<?php echo htmlspecialchars($student['mother_name'] ?? ''); ?>">

</div>

<div class="col-md-3 mb-3">

<label class="form-label">
Class
</label>

<select
name="class"
class="form-select">

<?php
for($i=6;$i<=12;$i++){
?>

<option
value="<?php echo $i; ?>"
<?php if(($student['class'] ?? '')==$i) echo "selected"; ?>>

<?php echo $i; ?>

</option>

<?php } ?>

</select>

</div>

<div class="col-md-3 mb-3">

<label class="form-label">
Section
</label>

<select
name="section"
class="form-select">

<option value="A" <?php if(($student['section'] ?? '')=="A") echo "selected"; ?>>A</option>

<option value="B" <?php if(($student['section'] ?? '')=="B") echo "selected"; ?>>B</option>

<option value="C" <?php if(($student['section'] ?? '')=="C") echo "selected"; ?>>C</option>

<option value="D" <?php if(($student['section'] ?? '')=="D") echo "selected"; ?>>D</option>

</select>

</div>

<div class="col-md-3 mb-3">

<label class="form-label">
Roll No
</label>

<input
type="number"
class="form-control"
name="roll_no"
value="<?php echo htmlspecialchars($student['roll_no'] ?? ''); ?>">

</div>

<!-- ==========================
     MOBILE
========================== -->

<div class="col-md-3 mb-3">

<label class="form-label">

<i class="fa-solid fa-phone"></i>

Mobile

</label>

<input
type="text"
class="form-control"
name="mobile"
value="<?php echo htmlspecialchars($student['mobile'] ?? ''); ?>"
maxlength="10"
minlength="10"
inputmode="numeric"
pattern="[0-9]{10}"
placeholder="10 digit mobile"
oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,10)">

<small class="text-muted">

Optional — If entered, exactly 10 digits.

</small>

</div>

<!-- ==========================
     AADHAAR
========================== -->

<div class="col-md-6 mb-3">

<label class="form-label">

<i class="fa-solid fa-id-card"></i>

Aadhaar Number

</label>

<input
type="text"
class="form-control"
name="aadhaar_number"
value="<?php echo htmlspecialchars($student['aadhaar_number'] ?? ''); ?>"
maxlength="12"
minlength="12"
inputmode="numeric"
pattern="[0-9]{12}"
placeholder="12 digit Aadhaar number"
oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,12)">

<small class="text-muted">

Optional — If entered, exactly 12 digits.

</small>

</div>

<div class="row mt-2">

<div class="col-md-4 mb-3">

<label class="form-label">
Date of Birth
</label>

<input
type="date"
name="dob"
class="form-control"
value="<?php echo htmlspecialchars($student['dob'] ?? ''); ?>">

</div>

<div class="col-md-4 mb-3">

<label class="form-label">
Gender
</label>

<select
name="gender"
class="form-select">

<option value="Male"
<?php if(($student['gender'] ?? '')=="Male") echo "selected"; ?>>
Male
</option>

<option value="Female"
<?php if(($student['gender'] ?? '')=="Female") echo "selected"; ?>>
Female
</option>

<option value="Other"
<?php if(($student['gender'] ?? '')=="Other") echo "selected"; ?>>
Other
</option>

</select>

</div>

<div class="col-md-4 mb-3">

<label class="form-label">
Admission Date
</label>

<input
type="date"
name="admission_date"
class="form-control"
value="<?php echo htmlspecialchars($student['admission_date'] ?? ''); ?>">

</div>

<div class="col-md-12 mb-3">

<label class="form-label">
Address
</label>

<textarea
name="address"
rows="3"
class="form-control"><?php echo htmlspecialchars($student['address'] ?? ''); ?></textarea>

</div>

<div class="col-md-6 mb-3">

<label class="form-label">
Fee Status
</label>

<select
name="fee_status"
class="form-select">

<option value="Pending"
<?php if(($student['fee_status'] ?? '')=="Pending") echo "selected"; ?>>
Pending
</option>

<option value="Paid"
<?php if(($student['fee_status'] ?? '')=="Paid") echo "selected"; ?>>
Paid
</option>

</select>

</div>

<div class="col-md-6 mb-3">

<label class="form-label">
Status
</label>

<select
name="status"
class="form-select">

<option value="Active"
<?php if(($student['status'] ?? '')=="Active") echo "selected"; ?>>
Active
</option>

<option value="Inactive"
<?php if(($student['status'] ?? '')=="Inactive") echo "selected"; ?>>
Inactive
</option>

</select>

</div>

<div class="col-md-12 mt-4">

<button
type="submit"
class="btn btn-success btn-lg">

<i class="fa-solid fa-floppy-disk"></i>

Update Student

</button>

<a
href="index.php"
class="btn btn-secondary btn-lg">

<i class="fa-solid fa-arrow-left"></i>

Back

</a>

</div>

</div>

</div>

</form>

</div>

</div>

</div>

</div>

<script>

function previewImage(event){

var input=event.target;

if(input.files && input.files[0]){

var reader=new FileReader();

reader.onload=function(e){

document.getElementById("preview").src=e.target.result;

}

reader.readAsDataURL(input.files[0]);

}

}

</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>