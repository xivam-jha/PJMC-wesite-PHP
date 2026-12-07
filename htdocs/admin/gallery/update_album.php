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
    header("Location:index.php");
    exit;
}

$id=(int)($_POST['id'] ?? 0);

$title=trim($_POST['title'] ?? '');
$description=trim($_POST['description'] ?? '');
$category=trim($_POST['category'] ?? '');
$event_date=$_POST['event_date'] ?? '';
$visibility=$_POST['visibility'] ?? 'all';

if($id<=0){
    $_SESSION['error']="Invalid Album ID.";
    header("Location:index.php");
    exit;
}

if($title===''){
    $_SESSION['error']="Album title is required.";
    header("Location:edit_album.php?id=".$id);
    exit;
}

/* ==========================
Upload Folder
========================== */

$uploadDir="../../uploads/gallery/";

if(!is_dir($uploadDir)){

    if(!mkdir($uploadDir,0777,true)){
        $_SESSION['error']="Unable to create gallery upload folder.";
        header("Location:edit_album.php?id=".$id);
        exit;
    }

}

/* ==========================
Current Cover
========================== */

$stmt=$conn->prepare("
SELECT cover_image
FROM gallery_albums
WHERE id=?
LIMIT 1
");

$stmt->execute([$id]);

$old=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$old){
    $_SESSION['error']="Album Not Found.";
    header("Location:index.php");
    exit;
}

$oldCover=trim((string)($old['cover_image'] ?? ''));
$cover_image=$oldCover;

$newCoverPath='';
$oldCoverPath='';

/* ==========================
Upload New Cover
========================== */

if(
    isset($_FILES['cover_image']) &&
    ($_FILES['cover_image']['error'] ?? UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_OK
){

    $ext=strtolower(
        pathinfo(
            $_FILES['cover_image']['name'],
            PATHINFO_EXTENSION
        )
    );

    $allowed=["jpg","jpeg","png","webp"];

    if(!in_array($ext,$allowed,true)){

        $_SESSION['error']="Cover image format not allowed.";

        header("Location:edit_album.php?id=".$id);
        exit;
    }

    try{
        $random=bin2hex(random_bytes(4));
    }catch(Throwable $e){
        $random=(string)rand(1000,9999);
    }

    $cover_image=
        date('YmdHis').
        "_cover_".
        $random.
        ".".
        $ext;

    $newCoverPath=$uploadDir.$cover_image;

    if(!move_uploaded_file(
        $_FILES['cover_image']['tmp_name'],
        $newCoverPath
    )){

        $_SESSION['error']="New cover upload failed.";

        header("Location:edit_album.php?id=".$id);
        exit;
    }

    $oldCoverPath=$uploadDir.basename($oldCover);
}

/* ==========================
Update Album
========================== */

try{

    $conn->beginTransaction();

    $update=$conn->prepare("
        UPDATE gallery_albums
        SET
            title=?,
            description=?,
            cover_image=?,
            category=?,
            event_date=?,
            visibility=?
        WHERE id=?
    ");

    $update->execute([
        $title,
        $description,
        $cover_image,
        $category,
        $event_date,
        $visibility,
        $id
    ]);

    /* ==========================
       Next Media Serial Number
       ========================== */
    $orderStmt=$conn->prepare("SELECT COALESCE(MAX(display_order),0) FROM gallery_files WHERE album_id=?");
    $orderStmt->execute([$id]);
    $nextDisplayOrder=(int)$orderStmt->fetchColumn()+1;

    /* ==========================
       Upload New Photos
    ========================== */

    if(isset($_FILES['photos'])){

        $photoCount=count($_FILES['photos']['name'] ?? []);

        for($key=0;$key<$photoCount;$key++){

            if(
                ($_FILES['photos']['error'][$key] ?? UPLOAD_ERR_NO_FILE)
                !== UPLOAD_ERR_OK
            ){
                continue;
            }

            $ext=strtolower(
                pathinfo(
                    $_FILES['photos']['name'][$key],
                    PATHINFO_EXTENSION
                )
            );

            $allowed=["jpg","jpeg","png","webp"];

            if(!in_array($ext,$allowed,true)){
                continue;
            }

            try{
                $random=bin2hex(random_bytes(4));
            }catch(Throwable $e){
                $random=(string)rand(1000,9999);
            }

            $fileName=
                date('YmdHis').
                "_photo_".
                $random.
                ".".
                $ext;

            $target=$uploadDir.$fileName;

            if(!move_uploaded_file(
                $_FILES['photos']['tmp_name'][$key],
                $target
            )){
                continue;
            }

            $mediaInsert=$conn->prepare("
                INSERT INTO gallery_files
                (
                    album_id,
                    file_name,
                    file_type,
                    display_order
                )
                VALUES
                (?,?,?,?)
            ");

            $mediaInsert->execute([
                $id,
                $fileName,
                "photo",
                $nextDisplayOrder++
            ]);
        }
    }

    /* ==========================
       Upload New Videos
    ========================== */

    if(isset($_FILES['videos'])){

        $videoCount=count($_FILES['videos']['name'] ?? []);

        for($key=0;$key<$videoCount;$key++){

            if(
                ($_FILES['videos']['error'][$key] ?? UPLOAD_ERR_NO_FILE)
                !== UPLOAD_ERR_OK
            ){
                continue;
            }

            $ext=strtolower(
                pathinfo(
                    $_FILES['videos']['name'][$key],
                    PATHINFO_EXTENSION
                )
            );

            $allowed=["mp4","mov","avi","mkv","webm"];

            if(!in_array($ext,$allowed,true)){
                continue;
            }

            try{
                $random=bin2hex(random_bytes(4));
            }catch(Throwable $e){
                $random=(string)rand(1000,9999);
            }

            $fileName=
                date('YmdHis').
                "_video_".
                $random.
                ".".
                $ext;

            $target=$uploadDir.$fileName;

            if(!move_uploaded_file(
                $_FILES['videos']['tmp_name'][$key],
                $target
            )){
                continue;
            }

            $mediaInsert=$conn->prepare("
                INSERT INTO gallery_files
                (
                    album_id,
                    file_name,
                    file_type,
                    display_order
                )
                VALUES
                (?,?,?,?)
            ");

            $mediaInsert->execute([
                $id,
                $fileName,
                "video",
                $nextDisplayOrder++
            ]);
        }
    }

    $conn->commit();

    /* Delete old cover only after successful DB update */
    if(
        $newCoverPath!=='' &&
        $oldCoverPath!=='' &&
        is_file($oldCoverPath) &&
        basename($oldCoverPath)!==basename($newCoverPath)
    ){
        @unlink($oldCoverPath);
    }

    $_SESSION['success']="Album Updated Successfully.";

    header("Location:edit_album.php?id=".$id);
    exit;

}catch(Throwable $e){

    if($conn->inTransaction()){
        $conn->rollBack();
    }

    if($newCoverPath!=='' && is_file($newCoverPath)){
        @unlink($newCoverPath);
    }

    $_SESSION['error']="Database/Upload Error : ".$e->getMessage();

    header("Location:edit_album.php?id=".$id);
    exit;
}

?>
