<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

session_start();

if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

if($_SERVER['REQUEST_METHOD']!="POST"){
    header("Location:add.php");
    exit;
}
/* ==========================
GET FORM DATA
========================== */

if(empty($_POST['class'])){

    $_SESSION['error']="Please select at least one class.";

    header("Location:add.php");
    exit;
}

$class=implode(",",$_POST['class']);
$subject=trim($_POST['subject']);

$folder_name=trim($_POST['folder_name']);

$new_folder=trim($_POST['new_folder']);

if($new_folder!=""){

    $folder_name=$new_folder;

}

$title=trim($_POST['title']);

$description=trim($_POST['description']);

$video_link=trim($_POST['video_link']);

$display_order=(int)($_POST['display_order'] ?? 1);

$is_new=(int)($_POST['is_new'] ?? 0);

$is_important=(int)($_POST['is_important'] ?? 0);
$description=trim($_POST['description']);
$video_link=trim($_POST['video_link']);

$file_name="";

/* ==========================
PDF UPLOAD
========================== */

if(isset($_FILES['pdf']) && $_FILES['pdf']['error']==0){

    $ext=strtolower(pathinfo($_FILES['pdf']['name'],PATHINFO_EXTENSION));

    if($ext!="pdf"){

        $_SESSION['error']="Only PDF files are allowed.";

        header("Location:add.php");

        exit;

    }

    if(!is_dir("../../uploads/study")){

        mkdir("../../uploads/study",0777,true);

    }

    $file_name=time()."_".preg_replace("/[^A-Za-z0-9._-]/","_",$_FILES['pdf']['name']);

 if(!move_uploaded_file(
    $_FILES['pdf']['tmp_name'],
    "../../uploads/study/".$file_name
)){
    $_SESSION['error']="PDF upload failed.";
    header("Location:add.php");
    exit;
}
}
/* ==========================
SAVE TO DATABASE
========================== */

try{

$insert=$conn->prepare("

INSERT INTO study_material(

class,
subject,
folder_name,
title,
description,
file_name,
video_link,
display_order,
is_new,
is_important

)

VALUES(

?,?,?,?,?,?,?,?,?,?

)

");

$insert->execute([

$class,

$subject,

$folder_name,

$title,

$description,

$file_name,

$video_link,

$display_order,

$is_new,

$is_important

]);

$_SESSION['success']="Study Material Uploaded Successfully.";

header("Location:index.php");

exit;

}catch(PDOException $e){

$_SESSION['error']="Database Error : ".$e->getMessage();

header("Location:add.php");

exit;

}

?>
