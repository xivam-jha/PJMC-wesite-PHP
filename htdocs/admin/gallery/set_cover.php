<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

session_start();

if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

if(!isset($_GET['album']) || !isset($_GET['file'])){
    header("Location:index.php");
    exit;
}

$album_id=(int)$_GET['album'];

$file_id=(int)$_GET['file'];

/* ==========================
Fetch Selected File
========================== */

$stmt=$conn->prepare("

SELECT

id,
file_name,
file_type

FROM gallery_files

WHERE id=?
AND album_id=?

");

$stmt->execute([

$file_id,

$album_id

]);

$file=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$file){

$_SESSION['error']="File Not Found.";

header("Location:manage_files.php?id=".$album_id);

exit;

}

/* Only Photos Can Be Cover */

if($file['file_type']!="photo"){

$_SESSION['error']="Only photos can be selected as album cover.";

header("Location:manage_files.php?id=".$album_id);

exit;

}
/* ==========================
Update Album Cover
========================== */

try{

$update=$conn->prepare("

UPDATE gallery_albums

SET

cover_image=?

WHERE id=?

");

$update->execute([

$file['file_name'],

$album_id

]);

$_SESSION['success']="Album cover updated successfully.";

}catch(PDOException $e){

$_SESSION['error']="Database Error : ".$e->getMessage();

}

/* ==========================
Redirect
========================== */

header("Location:manage_files.php?id=".$album_id);

exit;

?>