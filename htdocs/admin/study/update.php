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

if($_SERVER['REQUEST_METHOD']!="POST"){
    header("Location:index.php");
    exit;
}

/*=========================================
GET FORM DATA
=========================================*/

$id=(int)($_POST['id'] ?? 0);

$classes=$_POST['classes'] ?? [];

$subject=trim($_POST['subject'] ?? '');

$title=trim($_POST['title'] ?? '');

$description=trim($_POST['description'] ?? '');

$videoLink=trim($_POST['video_link'] ?? '');

$folderName=trim($_POST['folder_name'] ?? '');

$newFolder=trim($_POST['new_folder'] ?? '');

if($newFolder!=""){
    $folderName=$newFolder;
}

if($id<=0){
    die("Invalid ID");
}

if(empty($classes)){
    die("Please select at least one class.");
}

/*=========================================
OLD DATA
=========================================*/

$stmt=$conn->prepare("
SELECT *
FROM study_material
WHERE id=?
LIMIT 1
");

$stmt->execute([$id]);

$old=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$old){
    die("Study Material Not Found");
}

$fileName=$old['file_name'];

$uploadDir="../../uploads/study/";
/*=========================================
PDF REPLACE
=========================================*/

if(isset($_FILES['pdf']) && $_FILES['pdf']['error']==0){

    $ext=strtolower(pathinfo($_FILES['pdf']['name'],PATHINFO_EXTENSION));

    if($ext!="pdf"){
        die("Only PDF files are allowed.");
    }

    if($_FILES['pdf']['size']>(20*1024*1024)){
        die("Maximum file size is 20 MB.");
    }

    $newFileName=time()."_".uniqid().".pdf";

    if(!move_uploaded_file(
        $_FILES['pdf']['tmp_name'],
        $uploadDir.$newFileName
    )){
        die("Unable to upload new PDF.");
    }

    /* Delete Old PDF */

    if(!empty($old['file_name'])){

        $oldFile=$uploadDir.$old['file_name'];

        if(file_exists($oldFile)){
            unlink($oldFile);
        }

    }

    $fileName=$newFileName;

}

/*=========================================
DELETE OLD RECORDS OF SAME FILE
=========================================*/

$delete=$conn->prepare("
DELETE FROM study_material
WHERE file_name=?
");

$delete->execute([
    $old['file_name']
]);

/*=========================================
PREPARE INSERT
=========================================*/

$insert=$conn->prepare("
INSERT INTO study_material
(
class,
subject,
folder_name,
title,
description,
file_name,
video_link
)
VALUES
(
?,
?,
?,
?,
?,
?,
?
)
");
/*=========================================
INSERT NEW RECORDS
=========================================*/

foreach($classes as $class){

    $success=$insert->execute([

        trim($class),
        $subject,
        $folderName,
        $title,
        $description,
        $fileName,
        $videoLink

    ]);

    if(!$success){

        die("Database Update Failed.");

    }

}

/*=========================================
REDIRECT
=========================================*/

header(
    "Location:materials.php?subject="
    .urlencode($subject)
    ."&folder="
    .urlencode($folderName)
);

exit;

?>