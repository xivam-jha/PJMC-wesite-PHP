<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()==PHP_SESSION_NONE){
    session_start();
}

if(!isset($_SESSION['admin_id'])){
    header("Location:../../login.php");
    exit;
}

require_once("../../../config.php");

/*=========================================
GET ID
=========================================*/

$id=isset($_GET['id']) ? intval($_GET['id']) : 0;

if($id<=0){

    header("Location:index.php");
    exit;

}

/*=========================================
LOAD HOMEWORK
=========================================*/

$stmt=$conn->prepare("
SELECT pdf_file
FROM homework
WHERE id=?
LIMIT 1
");

$stmt->execute([$id]);

$homework=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$homework){

    header("Location:index.php");
    exit;

}

/*=========================================
DELETE PDF
=========================================*/

$uploadDir="../../../uploads/homework/";

if(
    !empty($homework['pdf_file']) &&
    file_exists($uploadDir.$homework['pdf_file'])
){

    unlink($uploadDir.$homework['pdf_file']);

}

/*=========================================
DELETE DATABASE
=========================================*/

$delete=$conn->prepare("
DELETE FROM homework
WHERE id=?
");

$delete->execute([$id]);

/*=========================================
SUCCESS
=========================================*/

header("Location:index.php?deleted=1");
exit;

?>