<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status() === PHP_SESSION_NONE){
    session_start();
}

if(!isset($_SESSION['admin_id'])){
    header("Location: ../login.php");
    exit;
}

require_once("../../config.php");

if(!isset($_GET['id'])){
    die("Invalid Request");
}

$id = intval($_GET['id']);

/* =========================================================
   STUDENT FIND
========================================================= */

$stmt = $conn->prepare("
    SELECT *
    FROM students
    WHERE id=?
    LIMIT 1
");

$stmt->execute([$id]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$student){
    die("Student Not Found");
}

/* =========================================================
   ADMISSION NUMBER GENERATE
========================================================= */

$admissionNo =
    "PJMC"
    .date("Y")
    .str_pad($id,4,"0",STR_PAD_LEFT);

/* =========================================================
   USER ID
   User ID = Admission Number
========================================================= */

$username = $admissionNo;

/* =========================================================
   APPROVE + USER ID
   Existing Password will NOT be changed
========================================================= */

$update = $conn->prepare("
    UPDATE students
    SET
        admission_no=?,
        username=?,
        status='Active',
        approval_status='Approved'
    WHERE id=?
");

/* =========================================================
   UPDATE
========================================================= */

$update->execute([
    $admissionNo,
    $username,
    $id
]);

/* =========================================================
   FCM NOTIFICATION
========================================================= */

require_once('../includes/fcm.php');

try{

    $title = '🎉 Registration Approved';

    $message =
        'आपका PJMC Student registration approve हो गया है। '
        .'आपकी User ID '.$username.' है। '
        .'अब आप app में login कर सकते हैं।';

    sendPjmcPushToStudents(
        $conn,
        [$id],
        $title,
        $message,
        'fa-user-check',
        'profile'
    );

}catch(Throwable $e){

    error_log(
        'Approval FCM: '.$e->getMessage()
    );

}

/* =========================================================
   BACK TO PENDING
========================================================= */

header("Location: pending.php");
exit;

?>