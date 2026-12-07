<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()==PHP_SESSION_NONE){
    session_name('PJMC_STUDENT_SESSION');
session_start();
}

if(!isset($_SESSION['student_id'])){
    header("Location:login.php");
    exit;
}

require_once("../config.php");

/*=========================================
POST CHECK
=========================================*/

if($_SERVER['REQUEST_METHOD']!="POST"){
    exit("Invalid Request");
}

$studentId=(int)$_SESSION['student_id'];

/*=========================================
CHECK STUDENT
=========================================*/

$stmt=$conn->prepare("
SELECT
student_name,
class,
document_upload_permission
FROM students
WHERE id=?
LIMIT 1
");

$stmt->execute([$studentId]);

if($stmt->rowCount()==0){
    exit("Student Not Found");
}

$student=$stmt->fetch(PDO::FETCH_ASSOC);

if($student['document_upload_permission']==0){
    exit("Document Upload Disabled");
}

/*=========================================
FORM DATA
=========================================*/

$categoryId=(int)($_POST['category_id'] ?? 0);

$documentName=trim($_POST['document_name'] ?? "");

$description=trim($_POST['description'] ?? "");

if($categoryId<=0){
    exit("Please Select Category");
}

if($documentName==""){
    exit("Please Enter Document Name");
}

if(!isset($_FILES['document'])){
    exit("Please Select Document");
}

if($_FILES['document']['error']!=0){
    exit("File Upload Error");
}

/*=========================================
FILE SIZE
=========================================*/

$maxSize=3*1024*1024;

if($_FILES['document']['size']>$maxSize){

    exit("Maximum File Size is 3 MB");

}

/*=========================================
FILE TYPE
=========================================*/

$allowed=[
'pdf',
'jpg',
'jpeg',
'png'
];

$extension=strtolower(
pathinfo(
$_FILES['document']['name'],
PATHINFO_EXTENSION
)
);

if(!in_array($extension,$allowed)){

    exit("Only PDF, JPG, JPEG and PNG Allowed");

}

/*=========================================
UPLOAD FOLDER
=========================================*/

$uploadFolder="../uploads/documents/";

if(!is_dir($uploadFolder)){

    mkdir($uploadFolder,0777,true);

}

/*=========================================
NEW FILE NAME
=========================================*/

$newFileName=

"STU_".

$studentId.

"_".

time().

".".

$extension;

$filePath=$uploadFolder.$newFileName;
/*=========================================
MOVE FILE
=========================================*/

if(!move_uploaded_file($_FILES['document']['tmp_name'],$filePath)){

    exit("Unable To Upload File");

}

$fileType=$_FILES['document']['type'];

$fileSize=$_FILES['document']['size'];

/*=========================================
SAVE DATABASE
=========================================*/

$insert=$conn->prepare("

INSERT INTO documents(

student_id,
category_id,
class,
upload_type,
document_name,
file_name,
file_type,
file_size,
description,
uploaded_by,
status

)

VALUES(

?,?,?,?,?,?,?,?,?,?,
'Pending'

)

");

$save=$insert->execute([

$studentId,

$categoryId,

$student['class'],

'student',

$documentName,

$newFileName,

$fileType,

$fileSize,

$description,

$studentId

]);

if(!$save){

    if(file_exists($filePath)){
        unlink($filePath);
    }

    echo "<pre>";

    print_r($insert->errorInfo());

    exit;

}

/*=========================================
SUCCESS
=========================================*/

header("Location:documents.php?upload=success");

exit;

?>