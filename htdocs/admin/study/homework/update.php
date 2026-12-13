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
POST CHECK
=========================================*/

if($_SERVER['REQUEST_METHOD']!="POST"){
    header("Location:index.php");
    exit;
}

/*=========================================
GET DATA
=========================================*/

$id=intval($_POST['id'] ?? 0);

$class=trim($_POST['class'] ?? '');

$subject=trim($_POST['subject'] ?? '');

$title=trim($_POST['title'] ?? '');

$description=trim($_POST['description'] ?? '');

$dueDate=trim($_POST['due_date'] ?? '');

/*=========================================
LOAD OLD DATA
=========================================*/

$stmt=$conn->prepare("
SELECT *
FROM homework
WHERE id=?
");

$stmt->execute([$id]);

$old=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$old){

die("Homework Not Found");

}

/*=========================================
PDF
=========================================*/

$pdfFile=$old['pdf_file'];

$uploadDir="../../../uploads/homework/";

if(isset($_FILES['pdf']) && $_FILES['pdf']['error']==0){

$ext=strtolower(pathinfo($_FILES['pdf']['name'],PATHINFO_EXTENSION));

if($ext!="pdf"){

die("Only PDF Allowed");

}

if($_FILES['pdf']['size']>(20*1024*1024)){

die("Maximum File Size 20 MB");

}

$safeTitle = preg_replace(
    '/[^\p{L}\p{M}\p{N} _-]+/u',
    '-',
    $title
);

$safeTitle = trim($safeTitle ?? '', " -_");

preg_match('/^.{0,40}/u', $safeTitle, $match);

$safeTitle = $match[0] ?: "Homework";

$baseName = $safeTitle . " - " . date("d-m-Y");

$newFile = $baseName . ".pdf";

while (file_exists($uploadDir . $newFile)) {
    $newFile = $baseName . " - " .
        bin2hex(random_bytes(4)) . ".pdf";
}
if(move_uploaded_file(

$_FILES['pdf']['tmp_name'],

$uploadDir.$newFile

)){

if(

$pdfFile!="" &&

file_exists($uploadDir.$pdfFile)

){

unlink($uploadDir.$pdfFile);

}

$pdfFile=$newFile;

}

}

/*=========================================
UPDATE DATABASE
=========================================*/

$update=$conn->prepare("

UPDATE homework

SET

class=?,

subject=?,

title=?,

description=?,

pdf_file=?,

due_date=?

WHERE id=?

");

$save=$update->execute([

$class,

$subject,

$title,

$description,

$pdfFile,

($dueDate==""?NULL:$dueDate),

$id

]);

if(!$save){

die("Database Error");

}

/*=========================================
SUCCESS
=========================================*/

header("Location:index.php?updated=1");

exit;

?>