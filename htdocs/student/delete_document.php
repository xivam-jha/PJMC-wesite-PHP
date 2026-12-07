<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

session_name('PJMC_STUDENT_SESSION');
session_start();

if(!isset($_SESSION['student_id'])){
    header("Location:login.php");
    exit;
}

require_once("../config.php");

$studentId=$_SESSION['student_id'];

$id=(int)($_GET['id'] ?? 0);

if($id<=0){

    header("Location:documents.php");

    exit;

}

/*==================================
GET DOCUMENT
==================================*/

$stmt=$conn->prepare("

SELECT

id,
category_id,
file_name

FROM documents

WHERE id=?
AND student_id=?

LIMIT 1

");

$stmt->execute([

$id,

$studentId

]);

if($stmt->rowCount()==0){

    die("Document Not Found");

}

$doc=$stmt->fetch(PDO::FETCH_ASSOC);

/*==================================
CHECK FILE USED BY OTHERS
==================================*/

$check=$conn->prepare("

SELECT COUNT(*)

FROM documents

WHERE file_name=?

");

$check->execute([

$doc['file_name']

]);

$total=$check->fetchColumn();

/*==================================
DELETE FILE
==================================*/

if($total<=1){

$file="../uploads/documents/".$doc['file_name'];

if(file_exists($file)){

unlink($file);

}

}

/*==================================
DELETE DATABASE
==================================*/

$delete=$conn->prepare("

DELETE FROM documents

WHERE id=?
AND student_id=?

");

$delete->execute([

$id,

$studentId

]);

header("Location:folder.php?category=".$doc['category_id']."&delete=success");

exit;

?>