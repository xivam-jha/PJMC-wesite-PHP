<?php
error_reporting(E_ALL); ini_set('display_errors',1);
if(session_status()===PHP_SESSION_NONE){session_start();}
if(!isset($_SESSION['admin_id'])){header('Location:../login.php');exit;}
require_once('../../config.php');
$albumId=(int)($_POST['album_id'] ?? 0); $returnStudentId=(int)($_POST['return_student_id'] ?? 0); $studentIds=$_POST['student_ids'] ?? [];
if($albumId<=0){$_SESSION['error']='Invalid Album ID.'; header('Location:personal_students.php'); exit;}
try{
 $check=$conn->prepare("SELECT id,visibility FROM gallery_albums WHERE id=? LIMIT 1"); $check->execute([$albumId]); $album=$check->fetch(PDO::FETCH_ASSOC);
 if(!$album || $album['visibility']!=='student'){ throw new Exception('Only personal albums can have student permissions.'); }
 $conn->beginTransaction();
 $ins=$conn->prepare("INSERT INTO gallery_permissions (album_id,student_id) SELECT ?,? FROM dual WHERE NOT EXISTS (SELECT 1 FROM gallery_permissions WHERE album_id=? AND student_id=? )");
 $added=0;
 foreach((array)$studentIds as $sid){$sid=(int)$sid; if($sid<=0 || $sid===$returnStudentId) continue; $ins->execute([$albumId,$sid,$albumId,$sid]); $added += $ins->rowCount();}
 $conn->commit();
 $_SESSION['success']=$added.' student(s) added to this personal album.';
}catch(Throwable $e){ if($conn->inTransaction()) $conn->rollBack(); $_SESSION['error']='Unable to add students: '.$e->getMessage(); }
header('Location:student_albums.php?student_id='.$returnStudentId); exit;
?>
