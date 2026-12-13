<?php

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Kolkata');

/*
|--------------------------------------------------------------------------
| ADMIN CHECK
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| DATABASE
|--------------------------------------------------------------------------
*/

require_once '../../config.php';

/*
|--------------------------------------------------------------------------
| HELPERS
|--------------------------------------------------------------------------
*/

function h($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| REQUEST
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| INPUTS
|--------------------------------------------------------------------------
*/

$id = (int)($_POST['id'] ?? 0);

$studentId = (int)(
    $_POST['student_id'] ?? 0
);

$title = trim(
    (string)($_POST['title'] ?? '')
);

$aboutArt = trim(
    (string)($_POST['about_art'] ?? '')
);

$inspiration = trim(
    (string)($_POST['inspiration'] ?? '')
);

$dream = trim(
    (string)($_POST['dream'] ?? '')
);

$studentNote = trim(
    (string)($_POST['student_note'] ?? '')
);

$sortOrder = (int)(
    $_POST['sort_order'] ?? 0
);

$isActive = (
    isset($_POST['is_active']) &&
    (int)$_POST['is_active'] === 1
) ? 1 : 0;


/*
|--------------------------------------------------------------------------
| BASIC VALIDATION
|--------------------------------------------------------------------------
*/

if ($studentId <= 0) {
    die('Invalid student selected.');
}

if ($title === '') {
    die('Artwork title is required.');
}


/*
|--------------------------------------------------------------------------
| VERIFY STUDENT
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT
        id,
        student_name
    FROM students
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([
    $studentId
]);

$student = $stmt->fetch(
    PDO::FETCH_ASSOC
);

if (!$student) {
    die('Selected student not found.');
}


/*
|--------------------------------------------------------------------------
| UPLOAD DIRECTORY
|--------------------------------------------------------------------------
*/

$uploadDir =
    __DIR__ .
    '/../../uploads/student-art';


if (!is_dir($uploadDir)) {

    if (!@mkdir(
        $uploadDir,
        0755,
        true
    )) {
        die(
            'Student Art upload directory create नहीं हो सकी।'
        );
    }
}


/*
|--------------------------------------------------------------------------
| EXISTING DATA
|--------------------------------------------------------------------------
*/

$existing = null;

if ($id > 0) {

    $stmt = $conn->prepare("
        SELECT *
        FROM website_student_art
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $id
    ]);

    $existing = $stmt->fetch(
        PDO::FETCH_ASSOC
    );

    if (!$existing) {
        die('Artwork not found.');
    }
}


/*
|--------------------------------------------------------------------------
| IMAGE
|--------------------------------------------------------------------------
*/

$finalImageName =
    $existing['image_name'] ?? '';


/*
|--------------------------------------------------------------------------
| NEW IMAGE UPLOAD
|--------------------------------------------------------------------------
*/

if (
    isset($_FILES['image']) &&
    isset($_FILES['image']['error'])
) {

    $uploadError =
        (int)$_FILES['image']['error'];


    if ($uploadError !== UPLOAD_ERR_NO_FILE) {

        if (
            $uploadError !== UPLOAD_ERR_OK
        ) {
            die(
                'Image upload failed. Error code: ' .
                $uploadError
            );
        }


        $tmpName =
            $_FILES['image']['tmp_name'];

        $originalName =
            $_FILES['image']['name'];

        $fileSize =
            (int)$_FILES['image']['size'];


        /*
        |--------------------------------------------------------------------------
        | SIZE LIMIT
        |--------------------------------------------------------------------------
        */

        $maxSize =
            10 * 1024 * 1024;

        if ($fileSize <= 0) {
            die('Uploaded image is empty.');
        }

        if ($fileSize > $maxSize) {
            die(
                'Image maximum 10 MB तक हो सकती है.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | MIME CHECK
        |--------------------------------------------------------------------------
        */

        $mime = '';

        if (class_exists('finfo')) {

            $finfo = new finfo(
                FILEINFO_MIME_TYPE
            );

            $mime =
                (string)$finfo->file(
                    $tmpName
                );
        }


        $allowedMime = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif'
        ];


        if (
            $mime === '' ||
            !isset(
                $allowedMime[$mime]
            )
        ) {

            die(
                'Only JPG, PNG, WEBP or GIF images are allowed.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | REAL IMAGE CHECK
        |--------------------------------------------------------------------------
        */

        $imageInfo =
            @getimagesize(
                $tmpName
            );

        if (
            $imageInfo === false
        ) {
            die(
                'Uploaded file is not a valid image.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | SECURE FILE NAME
        |--------------------------------------------------------------------------
        */

        $extension =
            $allowedMime[$mime];

        $newFileName =
            'student_art_' .
            $studentId .
            '_' .
            date('YmdHis') .
            '_' .
            bin2hex(
                random_bytes(6)
            ) .
            '.' .
            $extension;


        $destination =
            $uploadDir .
            DIRECTORY_SEPARATOR .
            $newFileName;


        /*
        |--------------------------------------------------------------------------
        | MOVE IMAGE
        |--------------------------------------------------------------------------
        */

        if (
            !move_uploaded_file(
                $tmpName,
                $destination
            )
        ) {

            die(
                'Artwork image server पर save नहीं हो सकी.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | NEW IMAGE NAME
        |--------------------------------------------------------------------------
        */

        $finalImageName =
            $newFileName;


        /*
        |--------------------------------------------------------------------------
        | DELETE OLD IMAGE
        |--------------------------------------------------------------------------
        */

        if (
            $existing &&
            !empty(
                $existing['image_name']
            )
        ) {

            $oldPath =
                $uploadDir .
                DIRECTORY_SEPARATOR .
                basename(
                    $existing['image_name']
                );

            if (
                is_file($oldPath)
            ) {
                @unlink(
                    $oldPath
                );
            }
        }
    }
}


/*
|--------------------------------------------------------------------------
| NEW ARTWORK MUST HAVE IMAGE
|--------------------------------------------------------------------------
*/

if (
    $finalImageName === ''
) {
    die(
        'Artwork image is required.'
    );
}


/*
|--------------------------------------------------------------------------
| SAVE / UPDATE
|--------------------------------------------------------------------------
*/

try {

    if ($id > 0) {

        /*
        |--------------------------------------------------------------------------
        | UPDATE
        |--------------------------------------------------------------------------
        */

        $stmt = $conn->prepare("
            UPDATE website_student_art
            SET
                student_id = ?,
                image_name = ?,
                title = ?,
                about_art = ?,
                inspiration = ?,
                dream = ?,
                student_note = ?,
                sort_order = ?,
                is_active = ?
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $studentId,
            $finalImageName,
            $title,
            $aboutArt,
            $inspiration,
            $dream,
            $studentNote,
            $sortOrder,
            $isActive,
            $id
        ]);

        header(
            'Location: index.php?updated=1'
        );

        exit;

    } else {

        /*
        |--------------------------------------------------------------------------
        | INSERT
        |--------------------------------------------------------------------------
        */

        $stmt = $conn->prepare("
            INSERT INTO website_student_art
            (
                student_id,
                image_name,
                title,
                about_art,
                inspiration,
                dream,
                student_note,
                sort_order,
                is_active
            )
            VALUES
            (
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?
            )
        ");

        $stmt->execute([
            $studentId,
            $finalImageName,
            $title,
            $aboutArt,
            $inspiration,
            $dream,
            $studentNote,
            $sortOrder,
            $isActive
        ]);

        header(
            'Location: index.php?saved=1'
        );

        exit;
    }


} catch (Throwable $e) {

    /*
    |--------------------------------------------------------------------------
    | CLEAN NEW IMAGE IF DATABASE FAILED
    |--------------------------------------------------------------------------
    */

    if (
        !$existing &&
        !empty($finalImageName)
    ) {

        $newPath =
            $uploadDir .
            DIRECTORY_SEPARATOR .
            basename(
                $finalImageName
            );

        if (
            is_file($newPath)
        ) {
            @unlink(
                $newPath
            );
        }
    }


    die(
        'Artwork save नहीं हो सका.<br><br>' .
        '<pre>' .
        h(
            $e->getMessage()
        ) .
        '</pre>'
    );
}

?>