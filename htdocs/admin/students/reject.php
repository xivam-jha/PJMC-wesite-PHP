<?php

session_start();

require_once("../../config.php");

if(empty($_GET['id'])){
    die("Invalid Student");
}

$id=(int)$_GET['id'];

$stmt=$conn->prepare("

UPDATE students

SET approval_status='Rejected'

WHERE id=?

");

$stmt->execute([$id]);


require_once('../includes/fcm.php');
try{
 $title='Registration Update';
 $message='आपके PJMC Student registration को review के बाद reject किया गया है। कृपया admin से संपर्क करें।';
 sendPjmcPushToStudents($conn, [$id], $title, $message, 'fa-circle-xmark', 'profile');
}catch(Throwable $e){error_log('Rejection FCM: '.$e->getMessage());}
header("Location:pending.php");

exit;

?>