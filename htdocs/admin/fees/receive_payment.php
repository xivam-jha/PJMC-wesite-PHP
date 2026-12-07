<?php
if(session_status()===PHP_SESSION_NONE) session_start();
if(!isset($_SESSION['admin_id'])){ header("Location:../login.php"); exit; }
$studentId=(int)($_GET['student_id'] ?? $_GET['id'] ?? 0);
if($studentId<=0){ die("Student Not Found"); }
header("Location:receive_fee.php?id=".$studentId);
exit;
