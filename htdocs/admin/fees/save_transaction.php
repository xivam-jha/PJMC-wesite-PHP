<?php
if(session_status()===PHP_SESSION_NONE) session_start();
if(!isset($_SESSION['admin_id'])){ header("Location:../login.php"); exit; }
$studentId=(int)($_POST['student_id'] ?? 0);
$type=trim($_POST['type'] ?? '');
if($studentId<=0){ die("Invalid Student."); }
if($type==='Fee'){
    header("Location:add.php?student_id=".$studentId);
}else{
    header("Location:receive_fee.php?id=".$studentId);
}
exit;
