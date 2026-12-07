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
    header("Location:add_album.php");
    exit;
}

/* ==========================
Album Details
========================== */

$title=trim($_POST['title']);
$description=trim($_POST['description']);
$event_date=$_POST['event_date'];
$category=$_POST['category'];
$visibility=$_POST['visibility'];

$cover_image="";

$admin_id=$_SESSION['admin_id'];
$prefillStudentId=(int)($_POST['prefill_student_id'] ?? 0);

/* ==========================
Upload Folder
========================== */

$uploadDir="../../uploads/gallery/";

if(!is_dir($uploadDir)){
    mkdir($uploadDir,0777,true);
}
/* ==========================
Upload Cover Image
========================== */

if(isset($_FILES['cover_image']) && $_FILES['cover_image']['error']==0){

    $ext=strtolower(pathinfo($_FILES['cover_image']['name'],PATHINFO_EXTENSION));

    $allowed=["jpg","jpeg","png","webp"];

    if(in_array($ext,$allowed)){

        $cover_image=time()."_cover.".$ext;

        move_uploaded_file(

            $_FILES['cover_image']['tmp_name'],

            $uploadDir.$cover_image

        );

    }

}

/* ==========================
Save Album
========================== */

try{

$insert=$conn->prepare("

INSERT INTO gallery_albums(

title,
description,
cover_image,
visibility,
created_by

)

VALUES(

?,?,?,?,?

)

");

$insert->execute([

$title,
$description,
$cover_image,
$visibility,
$admin_id

]);

$album_id=$conn->lastInsertId();

}catch(PDOException $e){

$_SESSION['error']="Database Error : ".$e->getMessage();

header("Location:add_album.php");

exit;

}
/* ==========================
Upload Photos
========================== */

if(isset($_FILES['photos'])){

foreach($_FILES['photos']['tmp_name'] as $key=>$tmp){

if($_FILES['photos']['error'][$key]==0){

$ext=strtolower(pathinfo($_FILES['photos']['name'][$key],PATHINFO_EXTENSION));

$allowed=["jpg","jpeg","png","webp"];

if(in_array($ext,$allowed)){

$fileName=time()."_photo_".$key.".".$ext;

move_uploaded_file(

$tmp,

$uploadDir.$fileName

);

$conn->prepare("

INSERT INTO gallery_files(

album_id,
file_name,
file_type

)

VALUES(

?,?,?

)

")->execute([

$album_id,
$fileName,
"photo"

]);

}

}

}

}

/* ==========================
Upload Videos
========================== */

if(isset($_FILES['videos'])){

foreach($_FILES['videos']['tmp_name'] as $key=>$tmp){

if($_FILES['videos']['error'][$key]==0){

$ext=strtolower(pathinfo($_FILES['videos']['name'][$key],PATHINFO_EXTENSION));

$allowed=["mp4","mov","avi","mkv","webm"];

if(in_array($ext,$allowed)){

$fileName=time()."_video_".$key.".".$ext;

move_uploaded_file(

$tmp,

$uploadDir.$fileName

);

$conn->prepare("

INSERT INTO gallery_files(

album_id,
file_name,
file_type

)

VALUES(

?,?,?

)

")->execute([

$album_id,
$fileName,
"video"

]);

}

}

}

}

/* ==========================
Selected Classes
========================== */

if($visibility=="class" && !empty($_POST['classes'])){

foreach($_POST['classes'] as $class){

$conn->prepare("

INSERT INTO gallery_classes(

album_id,
class

)

VALUES(

?,?

)

")->execute([

$album_id,
$class

]);

}

}

/* ==========================
Selected Students
========================== */

if($visibility=="student"){

$selectedStudents=(array)($_POST['students'] ?? []);
if($prefillStudentId>0 && !in_array($prefillStudentId,array_map('intval',$selectedStudents),true)){
    $selectedStudents[]=$prefillStudentId;
}

foreach($selectedStudents as $student){

$conn->prepare("

INSERT INTO gallery_permissions(

album_id,
student_id

)

VALUES(

?,?

)

")->execute([

$album_id,
$student

]);

}

}

/* ==========================
Success
========================== */

$_SESSION['success']="Gallery Album Created Successfully.";

if($visibility==="student" && $prefillStudentId>0){
    header("Location:student_albums.php?student_id=".$prefillStudentId);
}else{
    header("Location:index.php");
}

exit;

?>