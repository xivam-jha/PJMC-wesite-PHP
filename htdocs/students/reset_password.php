<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['admin_id'])) { header('Location:../login.php'); exit; }
require_once('../../config.php');
$id=(int)($_GET['id']??0);
if($id<=0){ die('Invalid Student'); }
try{
    $stmt=$conn->prepare('UPDATE students SET password=?, student_password=? WHERE id=? LIMIT 1');
    $ok=$stmt->execute(['123456','123456',$id]);
    $_SESSION[$ok?'success':'error']=$ok?'Student password reset to 123456.':'Unable to reset password.';
}catch(Throwable $e){
    error_log('Student reset password error: '.$e->getMessage());
    $_SESSION['error']='Unable to reset password.';
}
header('Location:profile.php?id='.$id); exit;
