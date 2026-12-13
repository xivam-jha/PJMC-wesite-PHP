<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

if ($_SERVER['REQUEST_METHOD'] !== "POST") {
    header("Location:index.php");
    exit;
}

$album_id = (int)($_POST['album_id'] ?? 0);

if ($album_id <= 0) {
    $_SESSION['error'] = "Invalid Album ID.";
    header("Location:index.php");
    exit;
}

/* ==========================
   Upload Folder
========================== */

$uploadDir = "../../uploads/gallery/";

if (!is_dir($uploadDir)) {
    if (!mkdir($uploadDir, 0777, true)) {
        $_SESSION['error'] = "Unable to create gallery upload folder.";
        header("Location:manage_files.php?id=".$album_id);
        exit;
    }
}

/* ==========================
   Verify Album
========================== */

$albumStmt = $conn->prepare("
    SELECT id
    FROM gallery_albums
    WHERE id = ?
    LIMIT 1
");

$albumStmt->execute([$album_id]);

if (!$albumStmt->fetch(PDO::FETCH_ASSOC)) {
    $_SESSION['error'] = "Album Not Found.";
    header("Location:index.php");
    exit;
}

/* ==========================
   Allowed Files
========================== */

$imageTypes = [
    "jpg",
    "jpeg",
    "png",
    "webp"
];

$videoTypes = [
    "mp4",
    "mov",
    "avi",
    "mkv",
    "webm"
];

/* ==========================
   Next Media Serial Number

   New uploads are always added
   after the current last item.
========================== */

$orderStmt = $conn->prepare("
    SELECT COALESCE(MAX(display_order), 0)
    FROM gallery_files
    WHERE album_id = ?
");

$orderStmt->execute([$album_id]);

$nextDisplayOrder = (int)$orderStmt->fetchColumn() + 1;

$uploadedCount = 0;

try {

    $conn->beginTransaction();

    /* ==========================
       Upload Photos
    ========================== */

    if (isset($_FILES['photos'])) {

        $photoCount = count($_FILES['photos']['name'] ?? []);

        for ($key = 0; $key < $photoCount; $key++) {

            if (
                ($_FILES['photos']['error'][$key] ?? UPLOAD_ERR_NO_FILE)
                !== UPLOAD_ERR_OK
            ) {
                continue;
            }

            $ext = strtolower(
                pathinfo(
                    $_FILES['photos']['name'][$key],
                    PATHINFO_EXTENSION
                )
            );

            if (!in_array($ext, $imageTypes, true)) {
                continue;
            }

            try {
                $random = bin2hex(random_bytes(4));
            } catch (Throwable $e) {
                $random = (string)rand(1000, 9999);
            }

            $fileName =
                date('YmdHis') .
                "_photo_" .
                $random .
                "." .
                $ext;

            $target = $uploadDir . $fileName;

            if (!move_uploaded_file(
                $_FILES['photos']['tmp_name'][$key],
                $target
            )) {
                continue;
            }

            $save = $conn->prepare("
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

            $save->execute([
                $album_id,
                $fileName,
                "photo",
                $nextDisplayOrder++
            ]);

            $uploadedCount++;
        }
    }

    /* ==========================
       Upload Videos
    ========================== */

    if (isset($_FILES['videos'])) {

        $videoCount = count($_FILES['videos']['name'] ?? []);

        for ($key = 0; $key < $videoCount; $key++) {

            if (
                ($_FILES['videos']['error'][$key] ?? UPLOAD_ERR_NO_FILE)
                !== UPLOAD_ERR_OK
            ) {
                continue;
            }

            $ext = strtolower(
                pathinfo(
                    $_FILES['videos']['name'][$key],
                    PATHINFO_EXTENSION
                )
            );

            if (!in_array($ext, $videoTypes, true)) {
                continue;
            }

            try {
                $random = bin2hex(random_bytes(4));
            } catch (Throwable $e) {
                $random = (string)rand(1000, 9999);
            }

            $fileName =
                date('YmdHis') .
                "_video_" .
                $random .
                "." .
                $ext;

            $target = $uploadDir . $fileName;

            if (!move_uploaded_file(
                $_FILES['videos']['tmp_name'][$key],
                $target
            )) {
                continue;
            }

            $save = $conn->prepare("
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

            $save->execute([
                $album_id,
                $fileName,
                "video",
                $nextDisplayOrder++
            ]);

            $uploadedCount++;
        }
    }

    $conn->commit();

    if ($uploadedCount > 0) {
        $_SESSION['success'] = "Files Uploaded Successfully.";
    } else {
        $_SESSION['error'] = "No valid files were uploaded.";
    }

    header("Location:manage_files.php?id=".$album_id);
    exit;

} catch (Throwable $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    error_log('Gallery Upload Error: ' . $e->getMessage());

    $_SESSION['error'] = "File upload failed.";

    header("Location:manage_files.php?id=".$album_id);
    exit;
}
?>
