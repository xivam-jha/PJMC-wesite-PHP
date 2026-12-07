<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

session_start();

if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

if(!isset($_GET['id']) || !isset($_GET['album'])){
    header("Location:index.php");
    exit;
}

$file_id=(int)$_GET['id'];

$album_id=(int)$_GET['album'];

/* ==========================
Fetch File
========================== */

$stmt=$conn->prepare("

SELECT *

FROM gallery_files

WHERE id=?

");

$stmt->execute([$file_id]);

$file=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$file){

$_SESSION['error']="File Not Found.";

header("Location:manage_files.php?id=".$album_id);

exit;

}

$path="../../uploads/gallery/".$file['file_name'];
/* ==========================
Delete Physical File
========================== */

if(file_exists($path)){

unlink($path);

}

/* ==========================
Delete Database Record
========================== */

try{

$delete=$conn->prepare("

DELETE FROM gallery_files

WHERE id=?

");

$delete->execute([$file_id]);

$_SESSION['success']="File Deleted Successfully.";

}catch(PDOException $e){

$_SESSION['error']="Database Error : ".$e->getMessage();

}

/* ==========================
Redirect
========================== */

header("Location:manage_files.php?id=".$album_id);

exit;

?>