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
| ART ID
|--------------------------------------------------------------------------
*/

$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    header('Location: index.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| GET ARTWORK
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT
        id,
        image_name
    FROM website_student_art
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([
    $id
]);

$art = $stmt->fetch(
    PDO::FETCH_ASSOC
);

if (!$art) {
    header(
        'Location: index.php?error=not_found'
    );
    exit;
}

/*
|--------------------------------------------------------------------------
| IMAGE DIRECTORY
|--------------------------------------------------------------------------
*/

$uploadDir =
    __DIR__ .
    '/../../uploads/student-art';


/*
|--------------------------------------------------------------------------
| DELETE DATABASE RECORD
|--------------------------------------------------------------------------
*/

try {

    $deleteStmt = $conn->prepare("
        DELETE FROM website_student_art
        WHERE id = ?
        LIMIT 1
    ");

    $deleteStmt->execute([
        $id
    ]);


    /*
    |--------------------------------------------------------------------------
    | DELETE IMAGE FILE
    |--------------------------------------------------------------------------
    */

    if (!empty($art['image_name'])) {

        $imagePath =
            $uploadDir .
            DIRECTORY_SEPARATOR .
            basename(
                $art['image_name']
            );

        if (
            is_file($imagePath)
        ) {
            @unlink($imagePath);
        }
    }


    /*
    |--------------------------------------------------------------------------
    | REDIRECT
    |--------------------------------------------------------------------------
    */

    header(
        'Location: index.php?deleted=1'
    );

    exit;


} catch (Throwable $e) {

    /*
    |--------------------------------------------------------------------------
    | ERROR
    |--------------------------------------------------------------------------
    */

    http_response_code(500);

    echo '
    <!doctype html>
    <html lang="hi">
    <head>
        <meta charset="utf-8">
        <meta
            name="viewport"
            content="width=device-width,initial-scale=1"
        >
        <title>Delete Failed</title>

        <style>

        body{
            margin:0;
            min-height:100vh;
            display:flex;
            align-items:center;
            justify-content:center;
            padding:20px;
            background:#f4f7fb;
            font-family:Arial,sans-serif;
        }

        .box{
            width:min(650px,100%);
            background:#fff;
            border:1px solid #fecaca;
            border-radius:22px;
            padding:28px;
            box-shadow:
                0 20px 60px rgba(15,23,42,.10);
        }

        h2{
            margin:0 0 10px;
            color:#991b1b;
        }

        p{
            color:#64748b;
            line-height:1.7;
            font-size:13px;
        }

        pre{
            padding:14px;
            border-radius:12px;
            background:#fef2f2;
            color:#991b1b;
            white-space:pre-wrap;
            overflow:auto;
        }

        a{
            display:inline-block;
            margin-top:10px;
            padding:12px 18px;
            border-radius:12px;
            color:#fff;
            background:#2563eb;
            text-decoration:none;
            font-weight:800;
        }

        </style>
    </head>

    <body>

        <div class="box">

            <h2>
                Artwork Delete Failed
            </h2>

            <p>
                Artwork delete नहीं हो सका।
            </p>

            <pre>' .
            htmlspecialchars(
                $e->getMessage(),
                ENT_QUOTES,
                'UTF-8'
            ) .
            '</pre>

            <a href="index.php">
                वापस जाएँ
            </a>

        </div>

    </body>
    </html>
    ';

    exit;
}

?>