<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()===PHP_SESSION_NONE){
    session_name('PJMC_STUDENT_SESSION');
    session_start();
}

if(!isset($_SESSION['student_id'])){
    header("Location:login.php");
    exit;
}

require_once("../config.php");

$student_id=(int)$_SESSION['student_id'];
$imageData=$_POST['image_data'] ?? '';

if($imageData===''){
    $_SESSION['error']="Edited photo नहीं मिली.";
    header("Location:profile.php");
    exit;
}

/* =========================================================
   Validate Data URL
========================================================= */

if(!preg_match(
    '#^data:image/jpeg;base64,#',
    $imageData
)){
    $_SESSION['error']="Invalid edited photo format.";
    header("Location:profile.php");
    exit;
}

$base64=substr(
    $imageData,
    strpos($imageData,',')+1
);

$binary=base64_decode(
    $base64,
    true
);

if($binary===false || strlen($binary)===0){
    $_SESSION['error']="Edited photo data invalid.";
    header("Location:profile.php");
    exit;
}

/* =========================================================
   Max size after editing
========================================================= */

if(strlen($binary) > (5*1024*1024)){
    $_SESSION['error']="Edited photo should be less than 5MB.";
    header("Location:profile.php");
    exit;
}

/* =========================================================
   Student + Current Photo
========================================================= */

$get=$conn->prepare("
    SELECT id, photo
    FROM students
    WHERE id=?
    LIMIT 1
");

$get->execute([$student_id]);

$row=$get->fetch(PDO::FETCH_ASSOC);

if(!$row){
    $_SESSION['error']="Student not found.";
    header("Location:profile.php");
    exit;
}

$oldPhoto=trim((string)($row['photo'] ?? ''));

/* =========================================================
   History table
========================================================= */

$conn->exec("
    CREATE TABLE IF NOT EXISTS student_photo_history (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        student_id INT NOT NULL,
        photo VARCHAR(255) NOT NULL,
        uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_student_id (student_id),
        KEY idx_uploaded_at (uploaded_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

/* =========================================================
   Upload folder
========================================================= */

$uploadDir="../uploads/students/";

if(!is_dir($uploadDir) && !mkdir($uploadDir,0777,true)){
    $_SESSION['error']="Unable to create photo folder.";
    header("Location:profile.php");
    exit;
}

/* =========================================================
   New filename
========================================================= */

try{
    $randomPart=bin2hex(random_bytes(4));
}catch(Throwable $e){
    $randomPart=rand(1000,9999);
}

$newName=
    "student_".
    $student_id.
    "_edited_".
    date('YmdHis').
    "_".
    $randomPart.
    ".jpg";

$target=$uploadDir.$newName;

/* =========================================================
   Save edited file
========================================================= */

if(file_put_contents($target,$binary)===false){
    $_SESSION['error']="Edited photo save नहीं हो सकी.";
    header("Location:profile.php");
    exit;
}

try{

    $conn->beginTransaction();

    /* -----------------------------------------------
       Preserve old current photo in history
    ------------------------------------------------ */

    if(
        $oldPhoto!=='' &&
        strtolower(basename($oldPhoto))!=='default.png'
    ){

        $oldPath=$uploadDir.basename($oldPhoto);

        if(is_file($oldPath)){

            $history=$conn->prepare("
                INSERT INTO student_photo_history
                (
                    student_id,
                    photo,
                    uploaded_at
                )
                VALUES
                (
                    ?,
                    ?,
                    NOW()
                )
            ");

            $history->execute([
                $student_id,
                basename($oldPhoto)
            ]);
        }
    }

    /* -----------------------------------------------
       Set new current profile photo
    ------------------------------------------------ */

    $update=$conn->prepare("
        UPDATE students
        SET photo=?
        WHERE id=?
    ");

    $update->execute([
        $newName,
        $student_id
    ]);

    $conn->commit();

    $_SESSION['success']=
        "Edited profile photo saved successfully.";

}catch(Throwable $e){

    if($conn->inTransaction()){
        $conn->rollBack();
    }

    if(is_file($target)){
        @unlink($target);
    }

    $_SESSION['error']=
        "Unable to save edited photo.";
}

header("Location:profile.php");
exit;

?>
