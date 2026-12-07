<?php
error_reporting(E_ALL);
ini_set('display_errors','1');

if(session_status()===PHP_SESSION_NONE){
    session_name('PJMC_STUDENT_SESSION');
    session_set_cookie_params([
        'lifetime'=>60*60*24*30,
        'path'=>'/',
        'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off',
        'httponly'=>true,
        'samesite'=>'Lax'
    ]);
    session_start();
}

if(empty($_SESSION['student_id'])){
    header('Location: login.php');
    exit;
}

require_once '../config.php';
date_default_timezone_set('Asia/Kolkata');

if($_SERVER['REQUEST_METHOD']!=='POST'){
    header('Location: add_my_art.php'); exit;
}

$csrf=(string)($_POST['csrf']??'');
if(empty($_SESSION['student_art_csrf']) || !hash_equals($_SESSION['student_art_csrf'],$csrf)){
    http_response_code(403); die('Invalid request.');
}

$studentId=(int)$_SESSION['student_id'];
$title=trim((string)($_POST['title']??''));
$aboutArt=trim((string)($_POST['about_art']??''));
$inspiration=trim((string)($_POST['inspiration']??''));
$dream=trim((string)($_POST['dream']??''));
$studentNote=trim((string)($_POST['student_note']??''));

if($title==='') die('Art title is required.');
if(mb_strlen($title)>150) die('Art title बहुत लंबा है.');

$studentStmt=$conn->prepare('SELECT id FROM students WHERE id=? LIMIT 1');
$studentStmt->execute([$studentId]);
if(!$studentStmt->fetchColumn()) die('Student not found.');

if(!isset($_FILES['image']) || (int)$_FILES['image']['error']===UPLOAD_ERR_NO_FILE){
    die('Artwork image is required.');
}

if((int)$_FILES['image']['error']!==UPLOAD_ERR_OK){
    die('Image upload failed.');
}

$tmp=(string)$_FILES['image']['tmp_name'];
$size=(int)$_FILES['image']['size'];
if($size<=0 || $size>10*1024*1024) die('Image maximum 10 MB तक हो सकती है.');

$finfo=new finfo(FILEINFO_MIME_TYPE);
$mime=(string)$finfo->file($tmp);
$allowed=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
if(!isset($allowed[$mime])) die('Only JPG, PNG, WEBP or GIF images are allowed.');
if(@getimagesize($tmp)===false) die('Invalid image.');

$uploadDir=__DIR__.'/../uploads/student-art';
if(!is_dir($uploadDir) && !@mkdir($uploadDir,0755,true)) die('Upload folder create नहीं हो सकी.');

$fileName='student_art_'.$studentId.'_'.date('YmdHis').'_'.bin2hex(random_bytes(6)).'.'.$allowed[$mime];
$destination=$uploadDir.DIRECTORY_SEPARATOR.$fileName;
if(!move_uploaded_file($tmp,$destination)) die('Artwork save नहीं हो सकी.');

try{
    $stmt=$conn->prepare("INSERT INTO website_student_art (student_id,image_name,title,about_art,inspiration,dream,student_note,sort_order,is_active,approval_status,submitted_by_student,submitted_at,approved_at,approved_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $stmt->execute([
        $studentId,
        $fileName,
        $title,
        $aboutArt,
        $inspiration,
        $dream,
        $studentNote,
        0,
        0,
        'pending',
        1,
        date('Y-m-d H:i:s'),
        null,
        null
    ]);
}catch(Throwable $e){
    if(is_file($destination)) @unlink($destination);
    error_log('Student Art Submit Error: '.$e->getMessage());
    die('Artwork submit नहीं हो सका.');
}

header('Location: add_my_art.php?submitted=1');
exit;
