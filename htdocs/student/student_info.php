
<?php

// PJMC Student identity and offline verification.
// No Firebase operation is performed by this endpoint.

ini_set('display_errors', '0');

session_name('PJMC_STUDENT_SESSION');

$rememberDays = 30;
$rememberLifetime = 60 * 60 * 24 * $rememberDays;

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

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');


// =========================================================
// JSON RESPONSE
// =========================================================

function pjmcStudentInfoResponse(
    int $status,
    array $data
): void {

    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE |
        JSON_PRETTY_PRINT |
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}


// =========================================================
// REQUEST VALIDATION
// =========================================================

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {

    header('Allow: GET');

    pjmcStudentInfoResponse(405, [
        'success' => false,
        'code' => 'METHOD_NOT_ALLOWED'
    ]);
}


// =========================================================
// START SESSION
// =========================================================

if (!session_start()) {

    pjmcStudentInfoResponse(503, [
        'success' => false,
        'code' => 'SESSION_UNAVAILABLE'
    ]);
}


// =========================================================
// STUDENT SESSION CHECK
// =========================================================

$studentId = filter_var(
    $_SESSION['student_id'] ?? null,
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1,
            'max_range' => 2147483647
        ]
    ]
);

if ($studentId === false) {

    pjmcStudentInfoResponse(401, [
        'success' => false,
        'code' => 'LOGIN_REQUIRED',
        'message' => 'Student login session नहीं मिली'
    ]);
}


// =========================================================
// DATABASE AND ACCOUNT VERIFICATION
// =========================================================

try {

    require_once __DIR__ . '/../config.php';

    // Reuse the existing identity query.
    // No additional Firebase request.

    $stmt = $conn->prepare("
        SELECT
            id,
            student_name,
            admission_no,
            photo,
            status,
            approval_status
        FROM students
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$studentId]);

    $student = $stmt->fetch(PDO::FETCH_ASSOC);


    // Same Active + Approved policy as firebase_token.php.

    if (
        !$student ||

        strtolower(
            trim((string)($student['status'] ?? ''))
        ) !== 'active' ||

        strtolower(
            trim((string)($student['approval_status'] ?? ''))
        ) !== 'approved'
    ) {

        pjmcStudentInfoResponse(403, [
            'success' => false,
            'code' => 'ACCOUNT_REVOKED',
            'student_id' => (int)$studentId,
            'message' => 'Student account is not active or approved'
        ]);
    }

} catch (Throwable $e) {

    // Never expose SQL errors or private PHP session data.

    error_log(
        'PJMC student_info: identity verification unavailable'
    );

    pjmcStudentInfoResponse(503, [
        'success' => false,
        'code' => 'VERIFICATION_UNAVAILABLE',
        'message' => 'Student data fetch error'
    ]);
}


// =========================================================
// EXISTING PROFILE PHOTO SYSTEM
// =========================================================

$photoFileName = trim(
    (string)($student['photo'] ?? '')
);

if ($photoFileName === '') {

    $photoFileName = 'default.png';
}

$photoDiskPath =
    __DIR__ .
    '/../uploads/students/' .
    basename($photoFileName);

if (!is_file($photoDiskPath)) {

    $photoFileName = 'default.png';
}


// =========================================================
// WEBSITE BASE URL
// =========================================================

$baseUrl = 'https://shivamonline.gt.tc';

$studentPhoto =
    $baseUrl .
    '/uploads/students/' .
    rawurlencode(
        basename($photoFileName)
    );

$_SESSION['student_photo'] = $studentPhoto;


// =========================================================
// PROFILE RESPONSE
// =========================================================

$profile = [

    'student_id' =>
        (int)$student['id'],

    'student_name' =>
        $student['student_name'],

    'admission_no' =>
        $student['admission_no'],

    'student_photo' =>
        $studentPhoto
];

session_write_close();


// =========================================================
// SUCCESSFUL OFFLINE VERIFICATION
// =========================================================

pjmcStudentInfoResponse(
    200,
    array_merge(
        [
            'success' => true,
            'message' => 'Student session मिल गई'
        ],
        $profile,
        [
            'photo_file' =>
                basename($photoFileName),

            // Compatibility with older Android builds.
            // Only required profile fields are returned.

            'all_session' => $profile,

            'offline_verification' => [

                'version' => 1,

                'student_id' =>
                    (int)$student['id'],

                'allowed' => true
            ]
        ]
    )
);
