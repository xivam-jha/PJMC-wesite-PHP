<?php

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);

/*
=========================================================
PJMC STUDENT ERP
Homework PDF Download
Smart PDF Reuse Support

File:
student/homework/download.php
=========================================================
*/

/*
=========================================================
STUDENT SESSION
=========================================================
*/

if (session_status() === PHP_SESSION_NONE) {

    session_name('PJMC_STUDENT_SESSION');

    session_start();
}

/*
=========================================================
REQUEST MODE

Normal Download:
download.php?id=15

Smart PDF Metadata:
download.php?id=15&meta=1
=========================================================
*/

$metadataMode = isset($_GET['meta']) &&
                $_GET['meta'] === '1';

/*
=========================================================
CACHE PROTECTION
=========================================================
*/

header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');

/*
=========================================================
SAFE ERROR RESPONSE
=========================================================
*/

function pjmcDownloadError(
    $status,
    $message,
    $metadataMode
) {

    http_response_code($status);

    if ($metadataMode) {

        header(
            'Content-Type: application/json; charset=UTF-8'
        );

        echo json_encode(
            [
                'success' => false,
                'error' => $message
            ],
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES
        );

    } else {

        header(
            'Content-Type: text/plain; charset=UTF-8'
        );

        echo $message;
    }

    exit;
}

/*
=========================================================
LOGIN CHECK
=========================================================
*/

if (!isset($_SESSION['student_id'])) {

    if ($metadataMode) {

        pjmcDownloadError(
            401,
            'Student login required.',
            true
        );
    }

    header("Location: ../login.php");
    exit;
}

/*
=========================================================
DATABASE
=========================================================
*/

require_once("../../config.php");

/*
=========================================================
HOMEWORK ID
=========================================================
*/

$id = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1
        ]
    ]
);

if ($id === false || $id === null) {

    pjmcDownloadError(
        400,
        'Invalid Homework ID.',
        $metadataMode
    );
}

$id = (int)$id;

/*
=========================================================
STUDENT ID
=========================================================
*/

$studentId = (int)$_SESSION['student_id'];

if ($studentId <= 0) {

    pjmcDownloadError(
        403,
        'Invalid Student Session.',
        $metadataMode
    );
}

/*
=========================================================
GET HOMEWORK
=========================================================
*/

$stmt = $conn->prepare("

    SELECT
        id,
        class,
        pdf_file

    FROM homework

    WHERE id = ?

    LIMIT 1

");

$stmt->execute([
    $id
]);

$homework = $stmt->fetch(
    PDO::FETCH_ASSOC
);

if (!$homework) {

    pjmcDownloadError(
        404,
        'Homework Not Found.',
        $metadataMode
    );
}

/*
=========================================================
GET STUDENT CLASS
=========================================================
*/

$stmt = $conn->prepare("

    SELECT class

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

    pjmcDownloadError(
        403,
        'Student Not Found.',
        $metadataMode
    );
}

/*
=========================================================
CHECK STUDENT CLASS ACCESS

Supports:

8
8,9,10
8, 9, 10

Both metadata and actual downloads require
the same student class authorization.
=========================================================
*/

$studentClass = trim(
    (string)($student['class'] ?? '')
);

$homeworkClassValue = (string)(
    $homework['class'] ?? ''
);

$homeworkClassValue = preg_replace(
    '/\s+/',
    '',
    trim($homeworkClassValue)
);

$allowedClasses = ($homeworkClassValue !== '')

    ? explode(',', $homeworkClassValue)

    : [];

if (

    $studentClass === '' ||

    !in_array(
        $studentClass,
        $allowedClasses,
        true
    )

) {

    pjmcDownloadError(
        403,
        'You are not authorized to download this file.',
        $metadataMode
    );
}

/*
=========================================================
RELEASE SESSION LOCK

The download must not block other student
requests while reading or hashing the PDF.
=========================================================
*/

if (session_status() === PHP_SESSION_ACTIVE) {

    session_write_close();
}

/*
=========================================================
PDF CHECK
=========================================================
*/

if (empty($homework['pdf_file'])) {

    pjmcDownloadError(
        404,
        'PDF file is not available.',
        $metadataMode
    );
}

/*
=========================================================
SAFE FILE NAME
=========================================================
*/

$fileName = basename(
    (string)$homework['pdf_file']
);

if (

    $fileName === '' ||

    $fileName === '.' ||

    $fileName === '..'

) {

    pjmcDownloadError(
        404,
        'PDF file is not available.',
        $metadataMode
    );
}

/*
=========================================================
FILE DIRECTORY
=========================================================
*/

$uploadDirectory = realpath(
    __DIR__ . "/../../uploads/homework/"
);

if ($uploadDirectory === false) {

    pjmcDownloadError(
        404,
        'PDF storage is not available.',
        $metadataMode
    );
}

/*
=========================================================
SAFE FILE PATH
=========================================================
*/

$filePath = realpath(

    $uploadDirectory .

    DIRECTORY_SEPARATOR .

    $fileName
);

/*
=========================================================
FILE EXISTS AND DIRECTORY VALIDATION
=========================================================
*/

if (

    $filePath === false ||

    strpos(

        $filePath,

        $uploadDirectory . DIRECTORY_SEPARATOR

    ) !== 0 ||

    !is_file($filePath) ||

    !is_readable($filePath)

) {

    pjmcDownloadError(
        404,
        'PDF file not found.',
        $metadataMode
    );
}

/*
=========================================================
REAL FILE INFORMATION
=========================================================
*/

clearstatcache(
    true,
    $filePath
);

$fileSize = filesize(
    $filePath
);

$fileModified = filemtime(
    $filePath
);

if (

    $fileSize === false ||

    $fileSize <= 0

) {

    pjmcDownloadError(
        500,
        'Unable to read PDF file.',
        $metadataMode
    );
}

/*
=========================================================
SMART PDF METADATA RESPONSE

Only lightweight JSON is sent to Android.

SHA-256 is calculated only for metadata requests.
Normal PDF downloads remain unchanged.
=========================================================
*/

if ($metadataMode) {

    /*
    ==============================================
    CALCULATE ORIGINAL FILE HASH
    ==============================================
    */

    $fileHash = hash_file(

        'sha256',

        $filePath
    );

    if ($fileHash === false) {

        pjmcDownloadError(
            500,
            'Unable to verify PDF file.',
            true
        );
    }

    /*
    ==============================================
    CHECK WHETHER FILE CHANGED DURING VERIFICATION
    ==============================================
    */

    clearstatcache(
        true,
        $filePath
    );

    $verifiedSize = filesize(
        $filePath
    );

    $verifiedModified = filemtime(
        $filePath
    );

    if (

        $verifiedSize !== $fileSize ||

        $verifiedModified !== $fileModified

    ) {

        pjmcDownloadError(
            409,
            'PDF file changed. Please retry.',
            true
        );
    }

    /*
    ==============================================
    SAFE DOWNLOAD ROUTE
    ==============================================
    */

    $downloadUrl =
        'download.php?id=' . $id;

    /*
    ==============================================
    VERIFIED PDF IDENTITY
    ==============================================
    */

    $metadata = [

        'success' => true,

        'homework_id' => $id,

        'student_id' => $studentId,

        'file_name' => $fileName,

        'file_size' => (int)$fileSize,

        'mime_type' => 'application/pdf',

        'sha256' => $fileHash,

        'last_modified' => $fileModified !== false

            ? (int)$fileModified

            : 0,

        'download_url' => $downloadUrl

    ];

    /*
    ==============================================
    JSON OUTPUT
    ==============================================
    */

    $json = json_encode(

        $metadata,

        JSON_UNESCAPED_UNICODE |

        JSON_UNESCAPED_SLASHES |

        JSON_INVALID_UTF8_SUBSTITUTE
    );

    if ($json === false) {

        pjmcDownloadError(
            500,
            'Unable to prepare PDF information.',
            true
        );
    }

    header(
        'Content-Type: application/json; charset=UTF-8'
    );

    echo $json;

    exit;
}

/*
=========================================================
ORIGINAL PDF DOWNLOAD

Existing Website and Android DownloadManager
continue using this response.
=========================================================
*/

/*
=========================================================
SAFE DOWNLOAD HEADER FILE NAME
=========================================================
*/

$headerFileName = str_replace(

    [
        "\r",
        "\n",
        '"'
    ],

    [
        '',
        '',
        "'"
    ],

    $fileName
);

/*
=========================================================
DOWNLOAD HEADERS
=========================================================
*/

header(
    'Content-Type: application/pdf'
);

header(

    'Content-Disposition: attachment; filename="' .

    $headerFileName .

    '"'
);

header(

    'Content-Length: ' .

    $fileSize
);

/*
=========================================================
OUTPUT PDF FILE
=========================================================
*/

readfile(
    $filePath
);

exit;