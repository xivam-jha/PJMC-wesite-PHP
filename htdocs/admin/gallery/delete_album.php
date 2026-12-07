<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

session_start();

if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

if(!isset($_GET['id'])){
    header("Location:index.php");
    exit;
}

$album_id=(int)$_GET['id'];

/* ==========================
Fetch Album
========================== */

$stmt=$conn->prepare("

SELECT *

FROM gallery_albums

WHERE id=?

");

$stmt->execute([$album_id]);

$album=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$album){

$_SESSION['error']="Album Not Found.";

header("Location:index.php");

exit;

}

/* ==========================
Fetch All Files
========================== */

$files=$conn->prepare("

SELECT

file_name

FROM gallery_files

WHERE album_id=?

");

$files->execute([$album_id]);

$uploadDir="../../uploads/gallery/";
/* ==========================
Delete Physical Files
========================== */

while($row=$files->fetch(PDO::FETCH_ASSOC)){

$filePath=$uploadDir.$row['file_name'];

if(file_exists($filePath)){

unlink($filePath);

}

}

/* ==========================
Delete Related Records
========================== */

try{

$conn->prepare("

DELETE FROM gallery_permissions

WHERE album_id=?

")->execute([$album_id]);

$conn->prepare("

DELETE FROM gallery_classes

WHERE album_id=?

")->execute([$album_id]);

$conn->prepare("

DELETE FROM gallery_files

WHERE album_id=?

")->execute([$album_id]);

$conn->prepare("

DELETE FROM gallery_albums

WHERE id=?

")->execute([$album_id]);

$_SESSION['success']="Album Deleted Successfully.";

}catch(PDOException $e){

$_SESSION['error']="Database Error : ".$e->getMessage();

}

header("Location:index.php");

exit;

?>