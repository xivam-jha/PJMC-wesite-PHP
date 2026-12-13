<?php
if(session_status()===PHP_SESSION_NONE) session_start();
if(!isset($_SESSION['admin_id'])){ header("Location:../login.php"); exit; }
$studentId=(int)($_POST['student_id'] ?? 0);
if($studentId>0){
    header("Location:add.php?student_id=".$studentId);
    exit;
}
header("Location:index.php");
exit;
