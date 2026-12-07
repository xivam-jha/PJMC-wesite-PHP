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

$student_id=$_SESSION['student_id'];

$mobile=trim($_POST['mobile'] ?? '');
$email=trim($_POST['email'] ?? '');
$blood_group=trim($_POST['blood_group'] ?? '');
$address=trim($_POST['address'] ?? '');

$current_password=$_POST['current_password'] ?? '';
$new_password=$_POST['new_password'] ?? '';
$confirm_password=$_POST['confirm_password'] ?? '';

try{

    /* ==========================
       Update Profile
    ========================== */

    $update=$conn->prepare("
    UPDATE students
    SET
    mobile=?,
    email=?,
    blood_group=?,
    address=?
    WHERE id=?
    ");

    $update->execute([
        $mobile,
        $email,
        $blood_group,
        $address,
        $student_id
    ]);

    /* ==========================
       Password Change
    ========================== */

    if($new_password!=""){

        if($new_password!=$confirm_password){

            $_SESSION['error']="New Password and Confirm Password do not match.";

            header("Location:profile.php");
            exit;

        }

        $check=$conn->prepare("
        SELECT password
        FROM students
        WHERE id=?
        ");

        $check->execute([$student_id]);

        $student=$check->fetch(PDO::FETCH_ASSOC);

        if(!$student){

            $_SESSION['error']="Student not found.";

            header("Location:profile.php");
            exit;

        }

        if($current_password!=$student['password']){

            $_SESSION['error']="Current Password is incorrect.";

            header("Location:profile.php");
            exit;

        }

        $change=$conn->prepare("
        UPDATE students
        SET
        password=?,
        student_password=?
        WHERE id=?
        ");

        $change->execute([
            $new_password,
            $new_password,
            $student_id
        ]);

    }

    $_SESSION['success']="Profile Updated Successfully.";

}catch(PDOException $e){

    $_SESSION['error']="Database Error : ".$e->getMessage();

}

header("Location:profile.php");
exit;

?>