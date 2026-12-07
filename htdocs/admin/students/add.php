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

/* -------------------------
   Save Student
--------------------------*/

if(isset($_POST['save'])){

    $admission_no   = trim($_POST['admission_no'] ?? '');
    $student_name   = trim($_POST['student_name'] ?? '');
    $father_name    = trim($_POST['father_name'] ?? '');
    $mother_name    = trim($_POST['mother_name'] ?? '');
    $class          = trim($_POST['class'] ?? '');
    $section        = trim($_POST['section'] ?? '');
    $roll_no        = trim($_POST['roll_no'] ?? '');
    $mobile         = trim($_POST['mobile'] ?? '');
    $aadhaar_number = trim($_POST['aadhaar_number'] ?? '');
    $dob            = trim($_POST['dob'] ?? '');
    $gender         = trim($_POST['gender'] ?? '');
    $address        = trim($_POST['address'] ?? '');
    $admission_date = trim($_POST['admission_date'] ?? '');
    $fee_status     = trim($_POST['fee_status'] ?? '');
    $status         = trim($_POST['status'] ?? 'Active');

    /* ==========================
       USER ID + PASSWORD
    ========================== */

    /*
       User ID automatically Admission No ke equal rahegi.
       Example:
       PJMC20261742
    */

    $username = $admission_no;

    /*
       Student Login Password
    */

    $student_password = "123456";

    /* ==========================
       MOBILE
       Empty allowed
       If entered = exactly 10 digits
    ========================== */

    $mobile = preg_replace('/[^0-9]/', '', $mobile);

    if($mobile !== '' && strlen($mobile) !== 10){

        $_SESSION['error'] =
            "Mobile Number must be exactly 10 digits or left blank.";

        header("Location:add.php");
        exit;
    }

    /* ==========================
       AADHAAR
       Empty allowed
       If entered = exactly 12 digits
    ========================== */

    $aadhaar_number = preg_replace('/[^0-9]/', '', $aadhaar_number);

    if($aadhaar_number !== '' && strlen($aadhaar_number) !== 12){

        $_SESSION['error'] =
            "Aadhaar Number must be exactly 12 digits or left blank.";

        header("Location:add.php");
        exit;
    }

    /* ==========================
       PHOTO
    ========================== */

    $photo="";

    if(!empty($_FILES['photo']['name'])){

        $extension=strtolower(
            pathinfo(
                $_FILES['photo']['name'],
                PATHINFO_EXTENSION
            )
        );

        $allowed=['jpg','jpeg','png','webp'];

        if(in_array($extension,$allowed,true)){

            $uploadDir = "../../uploads/students/";

            if(!is_dir($uploadDir)){

                mkdir(
                    $uploadDir,
                    0775,
                    true
                );

            }

            $photo =
                time()
                . rand(1000,9999)
                . "."
                . $extension;

            move_uploaded_file(
                $_FILES['photo']['tmp_name'],
                $uploadDir.$photo
            );
        }
    }

    /* ==========================
       INSERT STUDENT
    ========================== */

    $sql="INSERT INTO students
    (
        admission_no,
        username,
        student_name,
        father_name,
        mother_name,
        class,
        section,
        roll_no,
        mobile,
        password,
        student_password,
        aadhaar_number,
        dob,
        gender,
        address,
        photo,
        admission_date,
        fee_status,
        status,
        approval_status,
        approved_at,
        approved_by
    )
    VALUES
    (
        ?,?,?,?,?,?,?,?,?,?,
        ?,?,?,?,?,?,?,?,?,?,
        ?,?
    )";

    $stmt=$conn->prepare($sql);

    if($stmt->execute([

        $admission_no,

        /* USER ID */
        $username,

        $student_name,
        $father_name,
        $mother_name,
        $class,
        $section,
        $roll_no,
        $mobile,

        /* PASSWORD */
        $student_password,

        /* STUDENT PASSWORD */
        $student_password,

        /* AADHAAR */
        $aadhaar_number,

        $dob,
        $gender,
        $address,
        $photo,
        $admission_date,
        $fee_status,
        $status,

        /* APPROVAL */
        "Approved",

        /* APPROVED DATE */
        date("Y-m-d H:i:s"),

        /* APPROVED BY ADMIN */
        $_SESSION['admin_id']

    ])){

        $_SESSION['success']="Student Added Successfully";

        header("Location:index.php");

        exit;

    }else{

        $_SESSION['error']="Unable to Save Student";

    }

}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width,initial-scale=1">

<title>Add Student</title>

<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet">

<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link
rel="stylesheet"
href="../assets/css/admin.css">

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid mt-4">

<!-- ==========================
   ERROR MESSAGE
========================== -->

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

<!-- ==========================
   ADD STUDENT CARD
========================== -->

<div class="card shadow">

<div class="card-header bg-primary text-white">

<h4>

<i class="fa-solid fa-user-plus"></i>

Add New Student

</h4>

</div>

<div class="card-body">

<form
method="POST"
enctype="multipart/form-data">

<div class="row">

<!-- ==========================
   ADMISSION NO
========================== -->

<div class="col-md-6 mb-3">

<label class="form-label">

Admission No

</label>

<input
type="text"
name="admission_no"
class="form-control"
value="PJMC<?php echo date('Y').rand(1000,9999); ?>"
readonly>

</div>

<!-- ==========================
   STUDENT NAME
========================== -->

<div class="col-md-6 mb-3">

<label class="form-label">

Student Name

</label>

<input
type="text"
name="student_name"
class="form-control"
required>

</div>

<!-- ==========================
   FATHER
========================== -->

<div class="col-md-6 mb-3">

<label class="form-label">

Father Name

</label>

<input
type="text"
name="father_name"
class="form-control">

</div>

<!-- ==========================
   MOTHER
========================== -->

<div class="col-md-6 mb-3">

<label class="form-label">

Mother Name

</label>

<input
type="text"
name="mother_name"
class="form-control">

</div>

<!-- ==========================
   CLASS
========================== -->

<div class="col-md-4 mb-3">

<label class="form-label">

Class

</label>

<select
name="class"
class="form-select"
required>

<option value="">

Select Class

</option>

<option>1</option>
<option>2</option>
<option>3</option>
<option>4</option>
<option>5</option>
<option>6</option>
<option>7</option>
<option>8</option>
<option>9</option>
<option>10</option>
<option>11</option>
<option>12</option>
<option>Other Courses</option>

</select>

</div>

<!-- ==========================
   SECTION
========================== -->

<div class="col-md-4 mb-3">

<label class="form-label">

Section

</label>

<select
name="section"
class="form-select">

<option>A</option>
<option>B</option>
<option>C</option>
<option>D</option>

</select>

</div>

<!-- ==========================
   ROLL
========================== -->

<div class="col-md-4 mb-3">

<label class="form-label">

Roll No

</label>

<input
type="number"
name="roll_no"
class="form-control">

</div>

<!-- ==========================
   MOBILE
========================== -->

<div class="col-md-6 mb-3">

<label class="form-label">

<i class="fa-solid fa-phone"></i>

Mobile

</label>

<input
type="text"
name="mobile"
id="mobile"
class="form-control"
placeholder="Enter 10 digit mobile number"
maxlength="10"
minlength="10"
inputmode="numeric"
pattern="[0-9]{10}"
oninput="
this.value=this.value
.replace(/[^0-9]/g,'')
.slice(0,10)
">

<small class="text-muted">

Optional — If entered, exactly 10 digits required.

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
name="aadhaar_number"
id="aadhaar_number"
class="form-control"
placeholder="Enter 12 digit Aadhaar number"
maxlength="12"
minlength="12"
inputmode="numeric"
pattern="[0-9]{12}"
oninput="
this.value=this.value
.replace(/[^0-9]/g,'')
.slice(0,12)
">

<small class="text-muted">

Optional — If entered, exactly 12 digits required.

</small>

</div>

<!-- ==========================
   DOB
========================== -->

<div class="col-md-6 mb-3">

<label class="form-label">

Date of Birth

</label>

<input
type="date"
name="dob"
class="form-control">

</div>

<!-- ==========================
   GENDER
========================== -->

<div class="col-md-6 mb-3">

<label class="form-label">

Gender

</label>

<select
name="gender"
class="form-select">

<option>Male</option>

<option>Female</option>

<option>Other</option>

</select>

</div>

<!-- ==========================
   ADMISSION DATE
========================== -->

<div class="col-md-6 mb-3">

<label class="form-label">

Admission Date

</label>

<input
type="date"
name="admission_date"
class="form-control"
value="<?php echo date('Y-m-d'); ?>">

</div>

<!-- ==========================
   ADDRESS
========================== -->

<div class="col-md-12 mb-3">

<label class="form-label">

Address

</label>

<textarea
name="address"
rows="3"
class="form-control"></textarea>

</div>

<!-- ==========================
   FEE STATUS
========================== -->

<div class="col-md-6 mb-3">

<label class="form-label">

Fee Status

</label>

<select
name="fee_status"
class="form-select">

<option value="Pending">

Pending

</option>

<option value="Paid">

Paid

</option>

</select>

</div>

<!-- ==========================
   STATUS
========================== -->

<div class="col-md-6 mb-3">

<label class="form-label">

Status

</label>

<select
name="status"
class="form-select">

<option value="Active">

Active

</option>

<option value="Inactive">

Inactive

</option>

</select>

</div>

<!-- ==========================
   PHOTO
========================== -->

<div class="col-md-12 mb-4">

<label class="form-label">

Student Photo

</label>

<input
type="file"
name="photo"
class="form-control"
accept="image/*"
onchange="previewImage(event)">

</div>

<!-- ==========================
   PHOTO PREVIEW
========================== -->

<div class="col-md-12 text-center mb-4">

<img
id="preview"
src="../../assets/images/default-user.png"
width="170"
class="img-thumbnail">

</div>

<!-- ==========================
   BUTTONS
========================== -->

<div class="col-md-12 text-center">

<button
type="submit"
name="save"
class="btn btn-primary btn-lg">

<i class="fa-solid fa-floppy-disk"></i>

Save Student

</button>

<a
href="index.php"
class="btn btn-secondary btn-lg">

Back

</a>

</div>

</div>

</form>

</div>

</div>

</div>

</div>

<!-- ==========================
   IMAGE PREVIEW
========================== -->

<script>

function previewImage(event){

    var reader=new FileReader();

    reader.onload=function(){

        document.getElementById("preview").src=reader.result;

    };

    reader.readAsDataURL(event.target.files[0]);

}

</script>

<script
src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>

</body>

</html>