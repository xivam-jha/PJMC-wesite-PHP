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

if($_SERVER['REQUEST_METHOD']!="POST"){
    header("Location:index.php");
    exit;
}

$id=(int)$_POST['id'];

$name=trim($_POST['name']);
$username=trim($_POST['username']);
$email=trim($_POST['email']);
$phone=trim($_POST['phone']);

$current_password=trim($_POST['current_password']);
$new_password=trim($_POST['new_password']);
$confirm_password=trim($_POST['confirm_password']);

/* Get Admin */

$stmt=$conn->prepare("SELECT * FROM admins WHERE id=?");
$stmt->execute([$id]);

if($stmt->rowCount()==0){

$_SESSION['error']="Admin Account Not Found.";

header("Location:index.php");
exit;

}

$admin=$stmt->fetch(PDO::FETCH_ASSOC);

$password=$admin['password'];
/* ==========================
   PASSWORD VALIDATION
========================== */

if($new_password!=""){

    /* Check Current Password */

    if($current_password!=$admin['password']){

        $_SESSION['error']="Current Password is Incorrect.";

        header("Location:index.php");
        exit;

    }

    /* Check Confirm Password */

    if($new_password!=$confirm_password){

        $_SESSION['error']="New Password and Confirm Password do not Match.";

        header("Location:index.php");
        exit;

    }

    /* Update Password Variable */

    $password=$new_password;

}
/* ==========================
   UPDATE ADMIN
========================== */

$update=$conn->prepare("

UPDATE admins

SET

name=?,
username=?,
password=?,
email=?,
phone=?

WHERE id=?

");

$result=$update->execute([

$name,
$username,
$password,
$email,
$phone,
$id

]);

if($result){

    $_SESSION['success']="Admin Account Updated Successfully.";

}else{

    $_SESSION['error']="Unable to Update Admin Account.";

}

header("Location:index.php");
exit;

?>
