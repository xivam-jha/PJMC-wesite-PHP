<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()==PHP_SESSION_NONE){
    session_start();
}

if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

$id=(int)($_GET['id'] ?? 0);

if($id<=0){

    header("Location:all_documents.php");
    exit;

}

/*==========================
LOAD DOCUMENT
==========================*/

$stmt=$conn->prepare("

SELECT

id,
file_name

FROM documents

WHERE id=?
LIMIT 1

");

$stmt->execute([$id]);

if($stmt->rowCount()==0){

    header("Location:all_documents.php");
    exit;

}

$doc=$stmt->fetch(PDO::FETCH_ASSOC);

/*==========================
DELETE FILE
==========================*/

$file="../../uploads/documents/".$doc['file_name'];

if(file_exists($file)){

    unlink($file);

}

/*==========================
DELETE DATABASE
==========================*/

$delete=$conn->prepare("

DELETE FROM documents

WHERE id=?

");

$delete->execute([$id]);

header("Location:all_documents.php?delete=success");

exit;

?>