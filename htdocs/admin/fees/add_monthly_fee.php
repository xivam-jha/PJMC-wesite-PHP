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

if(empty($_GET['id'])){
die("Invalid Student");
}

$studentId=(int)$_GET['id'];

/*==========================
LOAD STUDENT
==========================*/

$stmt=$conn->prepare("

SELECT *

FROM students

WHERE id=?

LIMIT 1

");

$stmt->execute([$studentId]);

if($stmt->rowCount()==0){

die("Student Not Found");

}

$student=$stmt->fetch(PDO::FETCH_ASSOC);

/*==========================
CURRENT BALANCE
==========================*/

$stmt=$conn->prepare("
SELECT
    GREATEST(0,
        SUM(CASE WHEN transaction_type='fee' AND is_deleted=0 AND status='Active' THEN amount ELSE 0 END)
        - SUM(CASE WHEN transaction_type='payment' AND is_deleted=0 AND status='Active' THEN paid_amount ELSE 0 END)
        - SUM(CASE WHEN is_deleted=0 AND status='Active' THEN discount ELSE 0 END)
    ) AS current_due,
    GREATEST(0,
        SUM(CASE WHEN transaction_type='payment' AND is_deleted=0 AND status='Active' THEN paid_amount ELSE 0 END)
        - SUM(CASE WHEN transaction_type='fee' AND is_deleted=0 AND status='Active' THEN amount ELSE 0 END)
        + SUM(CASE WHEN is_deleted=0 AND status='Active' THEN discount ELSE 0 END)
    ) AS current_advance
FROM fees
WHERE student_id=?
");
$stmt->execute([$studentId]);
$balanceRow=$stmt->fetch(PDO::FETCH_ASSOC) ?: [];
$currentBalance=(float)($balanceRow['current_due'] ?? 0);
$currentAdvance=(float)($balanceRow['current_advance'] ?? 0);

$photo="../assets/images/default-user.png";

if(!empty($student['photo'])){

$tmp="../../uploads/students/".$student['photo'];

if(file_exists($tmp)){

$photo=$tmp;

}

}

/*==========================
SAVE FEE
==========================*/

if(isset($_POST['save_fee'])){

$amount=(float)$_POST['amount'];

$paymentDate=$_POST['payment_date'];

$paymentTime=$_POST['payment_time'];

$remarks=trim($_POST['remarks']);

if($amount<=0){

die("Invalid Amount");

}

$newBalance=max(0,$currentBalance+$amount-$currentAdvance);
$newAdvance=max(0,$currentAdvance-$amount);

/*==========================
PART 2 START HERE
==========================*/
$receiptNo="";

$sql="
INSERT INTO fees(
    student_id, transaction_type, entry_date, entry_time, payment_date, payment_time,
    amount, paid_amount, discount, balance_after, advance_after, payment_mode,
    receipt_no, remarks, status, is_deleted, created_by
) VALUES(?,?, ?,?, NULL,NULL, ?,0,0,?,?,NULL,NULL,?,'Active',0,?)
";
$insert=$conn->prepare($sql);
$saved=$insert->execute([
    $studentId, 'fee', $paymentDate, $paymentTime, $amount, $newBalance, $newAdvance, $remarks, (int)$_SESSION['admin_id']
]);

/*==========================
AUTOMATIC FEE NOTIFICATION
==========================*/
try{

    $notificationTitle = "💰 फीस अपडेट";

    $notificationMessage =
        "आपकी फीस की जानकारी अपडेट की गई है।"
        . "\n\n"
        . "फीस राशि: ₹"
        . number_format($amount, 2)
        . "\n"
        . "माह: "
        . date("F", strtotime($paymentDate))
        . "\n"
        . "वर्तमान बकाया: ₹"
        . number_format($newBalance, 2);

    $notification = $conn->prepare("
        INSERT INTO notifications
        (
            student_id,
            class,
            title,
            message,
            type,
            icon,
            link,
            is_read,
            created_at
        )
        VALUES
        (
            ?,
            ?,
            ?,
            ?,
            'fees',
            'fa-indian-rupee-sign',
            'fees.php',
            0,
            NOW()
        )
    ");

    $notification->execute([
        $studentId,
        !empty($student['class']) ? (string)$student['class'] : null,
        $notificationTitle,
        $notificationMessage
    ]);

}catch(Throwable $notificationError){
    error_log(
        "Monthly Fee Notification Error: "
        . $notificationError->getMessage()
    );
}

require_once("../includes/fcm.php");
try{
    sendPjmcPushToStudents($conn, [$studentId], $notificationTitle, $notificationMessage, 'fa-indian-rupee-sign', 'fees/index.php');
}catch(Throwable $pushError){ error_log('Monthly Fee FCM Error: '.$pushError->getMessage()); }

if($saved){

header("Location:ledger.php?id=".$studentId);

exit;

}

/*==========================
PART 3 START HERE
==========================*/

}

?>
<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>Add Monthly Fee</title>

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

.main{

max-width:500px;

margin:auto;

background:#fff;

min-height:100vh;

}

/*==========================
PART 3 START HERE
==========================*/
<style>

.header{

background:#dc3545;

color:#fff;

padding:18px;

border-radius:0 0 22px 22px;

}

.student-photo{

width:65px;

height:65px;

border-radius:50%;

object-fit:cover;

border:3px solid #fff;

}

.balance-card{

background:#ffffff;

margin-top:-20px;

border-radius:18px;

padding:18px;

box-shadow:0 5px 18px rgba(0,0,0,.10);

text-align:center;

}

.balance-title{

font-size:14px;

color:#777;

}

.balance-amount{

font-size:34px;

font-weight:bold;

color:#dc3545;

}

.form-card{

background:#fff;

margin-top:20px;

padding:20px;

border-radius:18px;

box-shadow:0 5px 18px rgba(0,0,0,.08);

}

.form-control{

height:52px;

border-radius:12px;

}

textarea.form-control{

height:auto;

}

.save-btn{

height:56px;

border-radius:14px;

font-size:18px;

font-weight:bold;

}

</style>

</head>

<body>

<div class="main">

<div class="header">

<div class="d-flex align-items-center">

<a

href="ledger.php?id=<?php echo $studentId; ?>"

class="text-white me-3">

<i class="fa-solid fa-arrow-left fa-lg"></i>

</a>

<img

src="<?php echo $photo; ?>"

class="student-photo">

<div class="ms-3">

<h5 class="mb-0">

<?php echo htmlspecialchars($student['student_name']); ?>

</h5>

<small>

Current Balance

</small>

</div>

</div>

</div>

<div class="container">

<div class="balance-card">

<div class="balance-title">

Current Due

</div>

<div class="balance-amount">

₹<?php echo number_format($currentBalance,2); ?>

</div>

</div>

<div class="form-card">

<form method="post">

<div class="mb-3">

<label class="form-label fw-bold">

Fee Amount

</label>

<input

type="number"

step="0.01"

min="1"

name="amount"

class="form-control"

placeholder="Enter Monthly Fee"

required>

</div>

<div class="mb-3">

<label class="form-label fw-bold">

Fee Date

</label>

<input

type="date"

name="payment_date"

class="form-control"

value="<?php echo date('Y-m-d'); ?>"

required>

</div>

<div class="mb-3">

<label class="form-label fw-bold">

Fee Time

</label>

<input

type="time"

name="payment_time"

class="form-control"

value="<?php echo date('H:i'); ?>"

required>

</div>

<div class="mb-3">

<label class="form-label fw-bold">

Remarks

</label>

<textarea

name="remarks"

rows="3"

class="form-control"

placeholder="Optional..."></textarea>

</div>

<button

type="submit"

name="save_fee"

class="btn btn-danger w-100 save-btn">

<i class="fa-solid fa-calendar-plus"></i>

Add Monthly Fee

</button>

</form>

</div>

</div>

<!-- ===== PART 4 START ===== -->
<script>

function validateFee(){

let amount=parseFloat(

document.querySelector("[name='amount']").value

)||0;

if(amount<=0){

alert("Please Enter Fee Amount");

return false;

}

return true;

}

/*==========================
AUTO FOCUS
==========================*/

window.onload=function(){

document.querySelector("[name='amount']").focus();

};

/*==========================
ENTER KEY NEXT FIELD
==========================*/

document.querySelectorAll("input,textarea").forEach(function(el){

el.addEventListener("keypress",function(e){

if(e.key==="Enter" && this.tagName!="TEXTAREA"){

e.preventDefault();

let form=this.form;

let index=[...form.elements].indexOf(this);

if(form.elements[index+1]){

form.elements[index+1].focus();

}

}

});

});

/*==========================
SAVE BUTTON
==========================*/

document.querySelector("form").addEventListener("submit",function(e){

if(!validateFee()){

e.preventDefault();

return;

}

let btn=document.querySelector("[name='save_fee']");

btn.disabled=true;

btn.innerHTML='<i class="fa fa-spinner fa-spin"></i> Adding Fee...';

});

</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>