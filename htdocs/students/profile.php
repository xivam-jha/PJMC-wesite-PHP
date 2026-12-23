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

/* ==========================
   CHECK STUDENT ID
========================== */

if(!isset($_GET['id']) || empty($_GET['id'])){
    die("Invalid Student ID");
}

$student_id=(int)$_GET['id'];

/* ==========================
   STUDENT DETAILS
========================== */

$sql="

SELECT *

FROM students

WHERE id=?

LIMIT 1

";

$stmt=$conn->prepare($sql);
$stmt->execute([$student_id]);

if($stmt->rowCount()==0){
    die("Student Not Found");
}

$student=$stmt->fetch(PDO::FETCH_ASSOC);

/* ==========================
   FEE SUMMARY
========================== */

$fee=$conn->prepare("
SELECT
    COALESCE(SUM(CASE WHEN transaction_type='fee' AND is_deleted=0 AND status='Active' THEN amount ELSE 0 END),0) AS total_fee,
    COALESCE(SUM(CASE WHEN transaction_type='payment' AND is_deleted=0 AND status='Active' THEN paid_amount ELSE 0 END),0) AS total_paid,
    COALESCE(SUM(CASE WHEN is_deleted=0 AND status='Active' THEN discount ELSE 0 END),0) AS total_discount
FROM fees
WHERE student_id=?
");

$fee->execute([$student_id]);

$summary=$fee->fetch(PDO::FETCH_ASSOC) ?: [
    'total_fee'=>0,
    'total_paid'=>0,
    'total_discount'=>0
];

$summary['total_due']=max(
    0,
    (float)$summary['total_fee']
    -
    (float)$summary['total_paid']
    -
    (float)$summary['total_discount']
);

/* ==========================
   ATTENDANCE SUMMARY
========================== */

$attendance=[];

try{

    $att=$conn->prepare("

    SELECT

    COUNT(*) AS total_days,

    SUM(CASE WHEN status='Present' THEN 1 ELSE 0 END) AS present_days,

    SUM(CASE WHEN status='Absent' THEN 1 ELSE 0 END) AS absent_days

    FROM attendance

    WHERE student_id=?

    ");

    $att->execute([$student_id]);

    $attendance=$att->fetch(PDO::FETCH_ASSOC);

}catch(Exception $e){

    $attendance=[
        'total_days'=>0,
        'present_days'=>0,
        'absent_days'=>0
    ];

}

/* ==========================
   PHOTO
========================== */

$photo="../../uploads/students/default.png";

if(!empty($student['photo'])){

    $tmp="../../uploads/students/".$student['photo'];

    if(file_exists($tmp)){
        $photo=$tmp;
    }

}

/* ==========================
   PASSWORD
========================== */

$studentPassword = (string)($student['student_password'] ?? '');

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>Student Profile</title>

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

.profile-card{

border:none;

border-radius:15px;

box-shadow:0 10px 25px rgba(0,0,0,.10);

}

.profile-photo{

width:150px;

height:150px;

border-radius:50%;

object-fit:cover;

border:4px solid #0d6efd;

}

.info-table td{

padding:8px 12px;

}

.summary-card{

border-radius:12px;

color:#fff;

padding:20px;

text-align:center;

}

</style>

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid mt-4">

<div class="card profile-card">

<div class="card-header bg-primary text-white">

<h4 class="mb-0">

<i class="fa-solid fa-user-graduate"></i>

Student Profile

</h4>

</div>

<div class="card-body">

<div class="row">

<!-- PHOTO -->

<div class="col-lg-3 text-center">

<img
src="<?php echo htmlspecialchars($photo); ?>"
class="profile-photo">

<h4 class="mt-3">

<?php echo htmlspecialchars($student['student_name']); ?>

</h4>

<span class="badge bg-success">

<?php

echo !empty($student['status'])
? htmlspecialchars($student['status'])
: "Active";

?>

</span>

<br><br>

<a
href="edit.php?id=<?php echo $student['id']; ?>"
class="btn btn-warning btn-sm">

<i class="fa-solid fa-pen"></i>

Edit

</a>

<a
href="change_password.php?id=<?php echo $student['id']; ?>"
class="btn btn-danger btn-sm">

<i class="fa-solid fa-key"></i>

Password

</a>

<a
href="idcard.php?id=<?php echo $student['id']; ?>"
class="btn btn-primary btn-sm mt-2">

<i class="fa-solid fa-id-card"></i>

Print ID

</a>

<a
href="photo_history.php?student_id=<?php echo (int)$student['id']; ?>"
class="btn btn-dark btn-sm mt-2">

<i class="fa-solid fa-images"></i>

Photo History

</a>

</div>

<!-- DETAILS -->

<div class="col-lg-9">

<table class="table table-bordered info-table">

<tr>

<th width="25%">Admission No</th>

<td>

<?php echo htmlspecialchars($student['admission_no']); ?>

</td>

<th width="25%">Username</th>

<td>

<?php echo htmlspecialchars($student['username'] ?? ''); ?>

</td>

</tr>

<tr>

<th>Password</th>

<td>

<div class="input-group">

<input
type="password"
id="profileStudentPassword"
class="form-control"
value="<?php echo htmlspecialchars($studentPassword); ?>"
readonly>

<button
class="btn btn-outline-secondary"
type="button"
onclick="toggleProfilePassword()"
title="Show / Hide Password">

<i
id="profilePasswordIcon"
class="fa-solid fa-eye">
</i>

</button>

</div>

</td>

<th>Class</th>

<td>

<?php echo htmlspecialchars($student['class']); ?>

</td>

</tr>

<tr>

<th>Father Name</th>

<td>

<?php echo htmlspecialchars($student['father_name']); ?>

</td>

<th>Mother Name</th>

<td>

<?php echo htmlspecialchars($student['mother_name'] ?? '-'); ?>

</td>

</tr>

<tr>

<th>Mobile</th>

<td>

<?php echo htmlspecialchars($student['mobile'] ?? '-'); ?>

</td>

<th>Aadhaar Number</th>

<td>

<?php

$aadhaar = trim((string)($student['aadhaar_number'] ?? ''));

if($aadhaar !== ''){

    echo htmlspecialchars($aadhaar);

}else{

    echo '<span class="text-muted">-</span>';

}

?>

</td>

</tr>

<tr>

<th>Gender</th>

<td>

<?php echo htmlspecialchars($student['gender'] ?? '-'); ?>

</td>

<th>Date of Birth</th>

<td>

<?php echo htmlspecialchars($student['dob'] ?? '-'); ?>

</td>

</tr>

<tr>

<th>Blood Group</th>

<td>

<?php echo htmlspecialchars($student['blood_group'] ?? '-'); ?>

</td>

<th>Section</th>

<td>

<?php echo htmlspecialchars($student['section'] ?? '-'); ?>

</td>

</tr>

<tr>

<th>Roll No</th>

<td>

<?php echo htmlspecialchars($student['roll_no'] ?? '-'); ?>

</td>

<th>Admission Date</th>

<td>

<?php echo htmlspecialchars($student['admission_date'] ?? '-'); ?>

</td>

</tr>

<tr>

<th>Address</th>

<td colspan="3">

<?php echo nl2br(htmlspecialchars($student['address'] ?? '-')); ?>

</td>

</tr>

</table>

</div>

</div>

<hr>

<div class="row">

<div class="col-md-4">

<div class="summary-card bg-primary">

<h5>Total Fee</h5>

<h2>

Rs.

<?php echo number_format($summary['total_fee'],2); ?>

</h2>

</div>

</div>

<div class="col-md-4">

<div class="summary-card bg-success">

<h5>Total Paid</h5>

<h2>

Rs.

<?php echo number_format($summary['total_paid'],2); ?>

</h2>

</div>

</div>

<div class="col-md-4">

<div class="summary-card bg-danger">

<h5>Total Due</h5>

<h2>

Rs.

<?php echo number_format($summary['total_due'],2); ?>

</h2>

</div>

</div>

</div>

<br>

<?php

/* ==========================
   FEE HISTORY
========================== */

$feeHistory=$conn->prepare("
SELECT
    id,
    receipt_no,
    amount,
    paid_amount,
    COALESCE(balance_after,0) AS due_balance,
    COALESCE(discount,0) AS discount,
    transaction_type,
    payment_mode,
    payment_date,
    entry_date,
    status
FROM fees
WHERE student_id=?
ORDER BY id DESC
");

$feeHistory->execute([$student_id]);

?>

<div class="card mt-4 profile-card">

<div class="card-header bg-success text-white">

<h5 class="mb-0">

<i class="fa-solid fa-money-bill-wave"></i>

Fee History

</h5>

</div>

<div class="card-body">

<div class="table-responsive">

<table class="table table-bordered table-hover align-middle">

<thead class="table-dark">

<tr>

<th>#</th>

<th>Receipt No</th>

<th>Fee Type</th>

<th>Month</th>

<th>Total Fee</th>

<th>Paid</th>

<th>Due</th>

<th>Status</th>

<th>Date</th>

<th width="180">Action</th>

</tr>

</thead>

<tbody>

<?php

$sl=1;

if($feeHistory->rowCount()>0){

while($fee=$feeHistory->fetch(PDO::FETCH_ASSOC)){

    $transactionType = strtolower(
        trim((string)($fee['transaction_type'] ?? ''))
    );

    $feeTypeText = ($transactionType === 'payment')
        ? 'भुगतान'
        : 'मासिक शुल्क';

    $displayDate = !empty($fee['payment_date'])
        ? $fee['payment_date']
        : ($fee['entry_date'] ?? '');

    $monthMap = [

        'january'=>'जनवरी',
        'february'=>'फरवरी',
        'march'=>'मार्च',
        'april'=>'अप्रैल',
        'may'=>'मई',
        'june'=>'जून',
        'july'=>'जुलाई',
        'august'=>'अगस्त',
        'september'=>'सितंबर',
        'october'=>'अक्टूबर',
        'november'=>'नवंबर',
        'december'=>'दिसंबर'

    ];

    $monthText = '';

    if($displayDate && strtotime($displayDate)){

        $monthKey = strtolower(
            date('F', strtotime($displayDate))
        );

        $monthText =
            $monthMap[$monthKey]
            ??
            date('F', strtotime($displayDate));

    }

?>

<tr>

<td><?php echo $sl++; ?></td>

<td><?php echo htmlspecialchars($fee['receipt_no']); ?></td>

<td><?php echo htmlspecialchars($feeTypeText); ?></td>

<td>

<?php

echo htmlspecialchars($monthText);

if($displayDate && strtotime($displayDate)){

    echo " ".date('Y', strtotime($displayDate));

}

?>

</td>

<td>

Rs.

<?php echo number_format($fee['amount'],2); ?>

</td>

<td>

Rs.

<?php echo number_format($fee['paid_amount'],2); ?>

</td>

<td>

Rs.

<?php echo number_format($fee['due_balance'],2); ?>

</td>

<td>

<?php

$status=strtolower(
    trim($fee['status'])
);

if($status=="paid"){

echo '<span class="badge bg-success">Paid</span>';

}elseif($status=="partial"){

echo '<span class="badge bg-warning text-dark">Partial</span>';

}else{

echo '<span class="badge bg-danger">Due</span>';

}

?>

</td>

<td>

<?php

echo $displayDate && strtotime($displayDate)
    ? date("d-m-Y", strtotime($displayDate))
    : '-';

?>

</td>

<td>

<a
href="../fees/receipt.php?id=<?php echo $fee['id']; ?>"
class="btn btn-sm btn-primary"
target="_blank">

<i class="fa-solid fa-print"></i>

A4

</a>

<a
href="../fees/thermal_print.php?id=<?php echo $fee['id']; ?>"
class="btn btn-sm btn-success"
target="_blank">

<i class="fa-solid fa-receipt"></i>

Thermal

</a>

</td>

</tr>

<?php

}

}else{

?>

<tr>

<td colspan="10" class="text-center text-danger">

No Fee Record Found

</td>

</tr>

<?php

}

?>

</tbody>

</table>

</div>

</div>

</div>

<?php

/* ==========================
   ATTENDANCE HISTORY
========================== */

$attendanceHistory=[];

try{

    $att=$conn->prepare("

    SELECT
    attendance_date,
    status

    FROM attendance

    WHERE student_id=?

    ORDER BY attendance_date DESC

    LIMIT 15

    ");

    $att->execute([$student_id]);

    $attendanceHistory=$att;

}catch(Exception $e){

    $attendanceHistory=false;

}

/* ==========================
   RESULT HISTORY
========================== */

$resultHistory=[];

try{

    $res=$conn->prepare("

    SELECT
    exam_name,
    total_marks,
    obtained_marks,
    grade,
    result_date

    FROM results

    WHERE student_id=?

    ORDER BY result_date DESC

    LIMIT 10

    ");

    $res->execute([$student_id]);

    $resultHistory=$res;

}catch(Exception $e){

    $resultHistory=false;

}

?>

<div class="row mt-4">

<!-- Attendance -->

<div class="col-lg-6">

<div class="card profile-card">

<div class="card-header bg-info text-white">

<h5 class="mb-0">

<i class="fa-solid fa-calendar-check"></i>

Attendance History

</h5>

</div>

<div class="card-body table-responsive">

<table class="table table-bordered table-hover">

<thead>

<tr>

<th>Date</th>

<th>Status</th>

</tr>

</thead>

<tbody>

<?php

if($attendanceHistory && $attendanceHistory->rowCount()>0){

while($rowAtt=$attendanceHistory->fetch(PDO::FETCH_ASSOC)){

?>

<tr>

<td>

<?php

echo date(
    "d-m-Y",
    strtotime($rowAtt['attendance_date'])
);

?>

</td>

<td>

<?php

if($rowAtt['status']=="Present"){

echo '<span class="badge bg-success">Present</span>';

}else{

echo '<span class="badge bg-danger">Absent</span>';

}

?>

</td>

</tr>

<?php

}

}else{

?>

<tr>

<td colspan="2" class="text-center">

No Attendance Record

</td>

</tr>

<?php } ?>

</tbody>

</table>

<hr>

<h6>

Attendance Summary

</h6>

<p>

<b>Total Days :</b>

<?php echo $attendance['total_days']; ?>

</p>

<p>

<b>Present :</b>

<?php echo $attendance['present_days']; ?>

</p>

<p>

<b>Absent :</b>

<?php echo $attendance['absent_days']; ?>

</p>

<?php

$percent=0;

if($attendance['total_days']>0){

    $percent=
        ($attendance['present_days']
        /
        $attendance['total_days'])
        *
        100;

}

?>

<p>

<b>Attendance :</b>

<?php echo number_format($percent,2); ?> %

</p>

</div>

</div>

</div>

<!-- Result -->

<div class="col-lg-6">

<div class="card profile-card">

<div class="card-header bg-warning">

<h5 class="mb-0">

<i class="fa-solid fa-square-poll-vertical"></i>

Result History

</h5>

</div>

<div class="card-body table-responsive">

<table class="table table-bordered table-hover">

<thead>

<tr>

<th>Exam</th>

<th>Marks</th>

<th>Grade</th>

</tr>

</thead>

<tbody>

<?php

if($resultHistory && $resultHistory->rowCount()>0){

while($res=$resultHistory->fetch(PDO::FETCH_ASSOC)){

?>

<tr>

<td>

<?php echo htmlspecialchars($res['exam_name']); ?>

</td>

<td>

<?php echo $res['obtained_marks']; ?>

/

<?php echo $res['total_marks']; ?>

</td>

<td>

<?php echo htmlspecialchars($res['grade']); ?>

</td>

</tr>

<?php

}

}else{

?>

<tr>

<td colspan="3" class="text-center">

No Result Available

</td>

</tr>

<?php } ?>

</tbody>

</table>

</div>

</div>

</div>

</div>

<!-- ==========================
     ACCOUNT MANAGEMENT
========================== -->

<div class="card profile-card mt-4">

<div class="card-header bg-dark text-white">

<h5 class="mb-0">

<i class="fa-solid fa-user-shield"></i>

Account Management

</h5>

</div>

<div class="card-body">

<div class="row">

<div class="col-md-6 mb-3">

<label class="form-label">

<b>Username</b>

</label>

<input
type="text"
class="form-control"
value="<?php echo htmlspecialchars($student['username'] ?? ''); ?>"
readonly>

</div>

<div class="col-md-6 mb-3">

<label class="form-label">

<b>Password</b>

</label>

<div class="input-group">

<input
type="password"
id="studentPassword"
class="form-control"
value="<?php echo htmlspecialchars($studentPassword); ?>"
readonly>

<button
class="btn btn-outline-secondary"
type="button"
onclick="togglePassword()"
title="Show / Hide Password">

<i
id="passwordIcon"
class="fa-solid fa-eye">
</i>

</button>

</div>

</div>

</div>

<hr>

<div class="d-flex flex-wrap gap-2">

<a
href="edit.php?id=<?php echo $student['id']; ?>"
class="btn btn-warning">

<i class="fa-solid fa-pen"></i>

Edit Student

</a>

<a
href="change_password.php?id=<?php echo $student['id']; ?>"
class="btn btn-danger">

<i class="fa-solid fa-key"></i>

Change Password

</a>

<a
href="reset_password.php?id=<?php echo $student['id']; ?>"
class="btn btn-secondary"
onclick="return confirm('Reset password to 123456?');">

<i class="fa-solid fa-rotate"></i>

Reset Password

</a>

<a
href="idcard.php?id=<?php echo $student['id']; ?>"
class="btn btn-primary"
target="_blank">

<i class="fa-solid fa-id-card"></i>

Print ID Card

</a>

<a
href="#"
class="btn btn-danger"
onclick="event.preventDefault(); openSecurityModal('delete.php?id=<?php echo (int)$student['id']; ?>');">

<i class="fa-solid fa-trash"></i>

Delete Student

</a>

<a
href="index.php"
class="btn btn-success">

<i class="fa-solid fa-arrow-left"></i>

Back

</a>

</div>

</div>

</div>

</div>

</div>

<script>

/* ==========================
   PROFILE PASSWORD
========================== */

function toggleProfilePassword(){

    const field =
        document.getElementById("profileStudentPassword");

    const icon =
        document.getElementById("profilePasswordIcon");

    if(field.type==="password"){

        field.type="text";

        icon.classList.remove("fa-eye");

        icon.classList.add("fa-eye-slash");

    }else{

        field.type="password";

        icon.classList.remove("fa-eye-slash");

        icon.classList.add("fa-eye");

    }

}

/* ==========================
   ACCOUNT PASSWORD
========================== */

function togglePassword(){

    const field =
        document.getElementById("studentPassword");

    const icon =
        document.getElementById("passwordIcon");

    if(field.type==="password"){

        field.type="text";

        icon.classList.remove("fa-eye");

        icon.classList.add("fa-eye-slash");

    }else{

        field.type="password";

        icon.classList.remove("fa-eye-slash");

        icon.classList.add("fa-eye");

    }

}

</script>

<?php include("../includes/security_modal.php"); ?>

<script
src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>

</body>

</html>