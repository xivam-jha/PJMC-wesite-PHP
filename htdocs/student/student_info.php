<?php

// =========================================================
// PJMC STUDENT SESSION
// =========================================================

session_name('PJMC_STUDENT_SESSION');


// =========================================================
// SAME SESSION COOKIE SETTINGS
// =========================================================

$rememberDays = 30;

$rememberLifetime =
    60 * 60 * 24 * $rememberDays;


session_set_cookie_params([
    'lifetime' => $rememberLifetime,
    'path' => '/',
    'secure' => (
        !empty($_SERVER['HTTPS']) &&
        $_SERVER['HTTPS'] !== 'off'
    ),
    'httponly' => true,
    'samesite' => 'Lax'
]);


// =========================================================
// START SESSION
// =========================================================

session_start();


// =========================================================
// JSON RESPONSE
// =========================================================

header(
    'Content-Type: application/json; charset=utf-8'
);


// =========================================================
// DATABASE
// =========================================================

require_once("../config.php");


// =========================================================
// STUDENT SESSION CHECK
// =========================================================

if (
    empty($_SESSION['student_id'])
) {

    echo json_encode(
        [
            "success" => false,

            "message" =>
                "Student login session नहीं मिली",

            "session_name" =>
                session_name(),

            "session_id" =>
                session_id(),

            "debug" => [
                "student_id" =>
                    $_SESSION['student_id'] ?? null,

                "student_name" =>
                    $_SESSION['student_name'] ?? null,

                "admission_no" =>
                    $_SESSION['admission_no'] ?? null,

                "session_id_value" =>
                    $_SESSION['session_id'] ?? null
            ]
        ],
        JSON_UNESCAPED_UNICODE |
        JSON_PRETTY_PRINT
    );

    exit;
}


// =========================================================
// STUDENT ID
// =========================================================

$studentId =
    (int)$_SESSION['student_id'];


// =========================================================
// GET STUDENT FROM DATABASE
// =========================================================

try {

    $stmt = $conn->prepare("
        SELECT
            id,
            student_name,
            admission_no,
            photo
        FROM students
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $studentId
    ]);

    $student =
        $stmt->fetch(PDO::FETCH_ASSOC);


    if (!$student) {

        echo json_encode(
            [
                "success" => false,

                "message" =>
                    "Student database में नहीं मिला",

                "student_id" =>
                    $studentId
            ],
            JSON_UNESCAPED_UNICODE |
            JSON_PRETTY_PRINT
        );

        exit;
    }


} catch (Throwable $e) {

    echo json_encode(
        [
            "success" => false,

            "message" =>
                "Student data fetch error",

            "error" =>
                $e->getMessage()
        ],
        JSON_UNESCAPED_UNICODE |
        JSON_PRETTY_PRINT
    );

    exit;
}


// =========================================================
// PHOTO
// =========================================================
//
// Database में सिर्फ filename है:
//
// student_15_xxxxxxxxx.jpg
//
// Actual folder:
//
// uploads/students/
//

$photoFileName =
    trim(
        (string)($student['photo'] ?? '')
    );


// =========================================================
// DEFAULT PHOTO
// =========================================================

if (
    $photoFileName === ''
) {

    $photoFileName =
        'default.png';
}


// =========================================================
// PHOTO FILE CHECK
// =========================================================

$photoDiskPath =
    __DIR__ .
    '/../uploads/students/' .
    basename($photoFileName);


// =========================================================
// IF FILE DOES NOT EXIST
// =========================================================

if (
    !is_file($photoDiskPath)
) {

    $photoFileName =
        'default.png';
}


// =========================================================
// WEBSITE BASE URL
// =========================================================
//
// अपने existing domain के अनुसार
// यही URL Android में जाएगा.
//

$baseUrl =
    'https://shivamonline.gt.tc';


// =========================================================
// FULL PHOTO URL
// =========================================================

$studentPhoto =
    $baseUrl .
    '/uploads/students/' .
    rawurlencode(
        basename($photoFileName)
    );


// =========================================================
// SAVE PHOTO IN SESSION
// =========================================================
//
// आगे app में दोबारा जरूरत पड़े तो
// session में भी उपलब्ध रहेगा.
//

$_SESSION['student_photo'] =
    $studentPhoto;


// =========================================================
// SUCCESS RESPONSE
// =========================================================

echo json_encode(
    [
        "success" => true,

        "message" =>
            "Student session मिल गई",

        "session_id" =>
            session_id(),

        "student_id" =>
            (int)$student['id'],

        "student_name" =>
            $student['student_name'],

        "admission_no" =>
            $student['admission_no'],

        "student_photo" =>
            $studentPhoto,

        "photo_file" =>
            basename($photoFileName),

        "all_session" =>
            $_SESSION
    ],
    JSON_UNESCAPED_UNICODE |
    JSON_PRETTY_PRINT
);

exit;