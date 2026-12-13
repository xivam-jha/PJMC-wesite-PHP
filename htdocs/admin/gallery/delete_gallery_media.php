<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

session_start();

if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

if($_SERVER['REQUEST_METHOD']!=="POST"){
    header("Location:index.php");
    exit;
}

$id=(int)($_POST['id'] ?? 0);
$album_id=(int)($_POST['album_id'] ?? 0);

if($id<=0 || $album_id<=0){
    $_SESSION['error']="Invalid media.";
    header("Location:index.php");
    exit;
}

try{

    $stmt=$conn->prepare("
        SELECT id, file_name, file_type, album_id
        FROM gallery_files
        WHERE id=? AND album_id=?
        LIMIT 1
    ");

    $stmt->execute([
        $id,
        $album_id
    ]);

    $media=$stmt->fetch(PDO::FETCH_ASSOC);

    if(!$media){
        throw new RuntimeException("Gallery media not found.");
    }

    $fileName=basename((string)$media['file_name']);
    $filePath="../../uploads/gallery/".$fileName;

    $delete=$conn->prepare("
        DELETE FROM gallery_files
        WHERE id=? AND album_id=?
        LIMIT 1
    ");

    $delete->execute([
        $id,
        $album_id
    ]);

    if($delete->rowCount()!==1){
        throw new RuntimeException("Media record delete failed.");
    }

    if(is_file($filePath)){
        @unlink($filePath);
    }

    /*
     * If the deleted file is the album cover, clear the cover
     * only when it matches the deleted media filename.
     */
    $coverStmt=$conn->prepare("
        SELECT cover_image
        FROM gallery_albums
        WHERE id=?
        LIMIT 1
    ");

    $coverStmt->execute([$album_id]);

    $album=$coverStmt->fetch(PDO::FETCH_ASSOC);

    if(
        $album &&
        basename((string)($album['cover_image'] ?? '')) === $fileName
    ){

        $update=$conn->prepare("
            UPDATE gallery_albums
            SET cover_image=''
            WHERE id=?
        ");

        $update->execute([$album_id]);
    }

    $_SESSION['success']="Gallery media deleted successfully.";

}catch(Throwable $e){

    $_SESSION['error']="Delete Failed : ".$e->getMessage();
}

header("Location:edit_album.php?id=".$album_id);
exit;

?>
