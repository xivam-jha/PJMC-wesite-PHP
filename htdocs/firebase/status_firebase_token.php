<?php

declare(strict_types=1);

/*
=========================================================
PJMC NATIVE STATUS SYSTEM
Independent Firebase Custom Token Authentication

Project: pjmc-status

File:
firebase/status_firebase_token.php
=========================================================
*/

error_reporting(E_ALL);

ini_set('display_errors', '0');
ini_set('log_errors', '1');

/*
=========================================================
SECURE RESPONSE HEADERS
=========================================================
*/

header('Content-Type: application/json; charset=UTF-8');

header('Cache-Control: no-store, private, max-age=0');

header('Pragma: no-cache');

header('X-Content-Type-Options: nosniff');

header('X-Frame-Options: DENY');

header('Referrer-Policy: no-referrer');

header(
    "Content-Security-Policy: default-src 'none'; frame-ancestors 'none'"
);

/*
=========================================================
CONFIGURATION
=========================================================
*/

const PJMC_STATUS_AUTH_ORIGIN =
    'https://shivamonline.gt.tc';

const PJMC_STATUS_AUTH_TOKEN_LIFETIME = 300;

const PJMC_STATUS_AUTH_RATE_LIMIT = 10;

const PJMC_STATUS_AUTH_RATE_WINDOW = 60;

/*
=========================================================
JSON RESPONSE
=========================================================
*/

function pjmcStatusAuthResponse(
    int $status,
    array $data
): never {

    http_response_code($status);

    if (session_status() === PHP_SESSION_ACTIVE) {

        session_write_close();
    }

    echo json_encode(

        $data,

        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_INVALID_UTF8_SUBSTITUTE

    );

    exit;
}

/*
=========================================================
ERROR RESPONSE
=========================================================
*/

function pjmcStatusAuthFail(
    int $status,
    string $message
): never {

    pjmcStatusAuthResponse(

        $status,

        [

            'success' => false,

            'project' => 'pjmc-status',

            'message' => $message

        ]

    );
}

/*
=========================================================
REQUEST METHOD SECURITY
=========================================================
*/

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {

    header('Allow: POST');

    pjmcStatusAuthFail(

        405,

        'POST request required.'

    );
}

/*
=========================================================
REQUEST ORIGIN SECURITY
=========================================================
*/

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

$fetchSite = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';

if (

    ($origin !== '' &&
        $origin !== PJMC_STATUS_AUTH_ORIGIN)

    ||

    $fetchSite === 'cross-site'

) {

    pjmcStatusAuthFail(

        403,

        'Invalid request origin.'

    );
}

/*
=========================================================
CUSTOM REQUEST HEADER
=========================================================
*/

if (

    ($_SERVER['HTTP_X_PJMC_STATUS_AUTH'] ?? '')

    !== '1'

) {

    pjmcStatusAuthFail(

        403,

        'Invalid authentication request.'

    );
}

/*
=========================================================
STUDENT SESSION
=========================================================
*/

try {

    if (session_status() === PHP_SESSION_NONE) {

        session_name('PJMC_STUDENT_SESSION');

        if (!session_start()) {

            throw new RuntimeException(
                'Session unavailable.'
            );
        }
    }

} catch (Throwable $e) {

    pjmcStatusAuthFail(

        503,

        'Student session unavailable.'

    );
}

/*
=========================================================
VERIFY SESSION NAME
=========================================================
*/

if (session_name() !== 'PJMC_STUDENT_SESSION') {

    pjmcStatusAuthFail(

        401,

        'Student login required.'

    );
}

/*
=========================================================
VALIDATE STUDENT ID
=========================================================
*/

$rawStudentId = $_SESSION['student_id'] ?? null;

$studentId =

    is_int($rawStudentId) ||
    is_string($rawStudentId)

        ? filter_var(

            $rawStudentId,

            FILTER_VALIDATE_INT,

            [

                'options' => [

                    'min_range' => 1

                ]

            ]

        )

        : false;

if ($studentId === false) {

    pjmcStatusAuthFail(

        401,

        'Student login required.'

    );
}

/*
=========================================================
REQUEST RATE PROTECTION
=========================================================
*/

function pjmcStatusAuthRateLimit(): void
{
    $now = time();

    $events =

        $_SESSION['pjmc_status_auth_requests']

        ?? [];

    if (!is_array($events)) {

        $events = [];
    }

    $events = array_values(

        array_filter(

            $events,

            static function ($timestamp) use ($now): bool {

                return

                    is_int($timestamp) &&

                    $timestamp <= $now &&

                    $timestamp >
                    $now - PJMC_STATUS_AUTH_RATE_WINDOW;
            }

        )

    );

    if (

        count($events) >= PJMC_STATUS_AUTH_RATE_LIMIT

    ) {

        $retryAfter = max(

            1,

            PJMC_STATUS_AUTH_RATE_WINDOW

            - ($now - min($events))

        );

        header('Retry-After: ' . $retryAfter);

        pjmcStatusAuthFail(

            429,

            'Too many authentication requests.'

        );
    }

    $events[] = $now;

    $_SESSION['pjmc_status_auth_requests'] =

        $events;
}

pjmcStatusAuthRateLimit();

/*
=========================================================
LOAD STUDENT FROM MYSQL
=========================================================
*/

function pjmcStatusAuthLoadStudent(

    PDO $conn,

    int $studentId

): ?array {

    $stmt = $conn->prepare("

        SELECT

            id,

            class,

            status,

            approval_status

        FROM students

        WHERE id = ?

        LIMIT 1

    ");

    $stmt->execute([$studentId]);

    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    return is_array($student)

        ? $student

        : null;
}

/*
=========================================================
VERIFY STUDENT ACCOUNT
=========================================================
*/

function pjmcStatusAuthStudentAllowed(

    ?array $student

): bool {

    if ($student === null) {

        return false;
    }

    $status = trim(

        (string) ($student['status'] ?? '')

    );

    $approval = trim(

        (string) ($student['approval_status'] ?? '')

    );

    $studentClass = trim(

        (string) ($student['class'] ?? '')

    );

    return

        $status === 'Active' &&

        $approval === 'Approved' &&

        $studentClass !== '';
}

/*
=========================================================
CREATE FIREBASE CUSTOM TOKEN
=========================================================
*/

function pjmcStatusAuthCreateToken(

    string $uid,

    array $credentials

): array {

    if (

        $uid === '' ||

        strlen($uid) > 128 ||

        !preg_match('/\Astudent_[1-9][0-9]*\z/', $uid)

    ) {

        throw new RuntimeException(

            'Invalid Firebase student identity.'

        );
    }

    if (

        ($credentials['project_id'] ?? '')

        !== 'pjmc-status'

    ) {

        throw new RuntimeException(

            'Status Firebase project mismatch.'

        );
    }

    $clientEmail =

        $credentials['client_email'] ?? '';

    $privateKey =

        $credentials['private_key'] ?? '';

    if (

        !is_string($clientEmail) ||

        $clientEmail === '' ||

        !is_string($privateKey) ||

        $privateKey === ''

    ) {

        throw new RuntimeException(

            'Status signing credential unavailable.'

        );
    }

    /*
    =====================================================
    TOKEN TIMESTAMP
    =====================================================
    */

    $now = time();

    $expiresAt =

        $now + PJMC_STATUS_AUTH_TOKEN_LIFETIME;

    /*
    =====================================================
    JWT HEADER
    =====================================================
    */

    $header = [

        'alg' => 'RS256',

        'typ' => 'JWT'

    ];

    /*
    =====================================================
    FIREBASE CUSTOM TOKEN CLAIMS
    =====================================================
    */

    $payload = [

        'iss' => $clientEmail,

        'sub' => $clientEmail,

        'aud' =>

            'https://identitytoolkit.googleapis.com/'
            . 'google.identity.identitytoolkit.v1.'
            . 'IdentityToolkit',

        'iat' => $now,

        'exp' => $expiresAt,

        'uid' => $uid,

        'claims' => [

            'pjmc_status_student' => true

        ]

    ];

    /*
    =====================================================
    ENCODE JWT
    =====================================================
    */

    $encodedHeader =

        pjmcStatusFsBase64Url(

            pjmcStatusFsJson($header)

        );

    $encodedPayload =

        pjmcStatusFsBase64Url(

            pjmcStatusFsJson($payload)

        );

    $unsignedToken =

        $encodedHeader

        . '.'

        . $encodedPayload;

    /*
    =====================================================
    SIGN TOKEN
    =====================================================
    */

    $key = @openssl_pkey_get_private(

        $privateKey

    );

    if ($key === false) {

        throw new RuntimeException(

            'Invalid Status signing key.'

        );
    }

    $signature = '';

    $signed = openssl_sign(

        $unsignedToken,

        $signature,

        $key,

        OPENSSL_ALGO_SHA256

    );

    if (!$signed || $signature === '') {

        throw new RuntimeException(

            'Status token signing failed.'

        );
    }

    /*
    =====================================================
    BUILD CUSTOM TOKEN
    =====================================================
    */

    $customToken =

        $unsignedToken

        . '.'

        . pjmcStatusFsBase64Url($signature);

    return [

        'token' => $customToken,

        'issued_at' => $now,

        'expires_at' => $expiresAt

    ];
}

/*
=========================================================
MAIN AUTHENTICATION PROCESS
=========================================================
*/

try {

    /*
    =====================================================
    LOAD DATABASE
    =====================================================
    */

    require_once dirname(__DIR__)

        . '/config.php';

    if (

        !isset($conn) ||

        !($conn instanceof PDO)

    ) {

        throw new RuntimeException(

            'Student database unavailable.'

        );
    }

    $conn->setAttribute(

        PDO::ATTR_ERRMODE,

        PDO::ERRMODE_EXCEPTION

    );

    /*
    =====================================================
    VERIFY STUDENT
    =====================================================
    */

    $student = pjmcStatusAuthLoadStudent(

        $conn,

        $studentId

    );

    if (!pjmcStatusAuthStudentAllowed($student)) {

        pjmcStatusAuthFail(

            403,

            'Student account is not active or approved.'

        );
    }

    /*
    =====================================================
    LOAD INDEPENDENT FIREBASE ENGINE
    =====================================================
    */

    require_once dirname(__DIR__)

        . '/private/status_firebase.php';

    /*
    =====================================================
    LOAD STATUS FIREBASE CREDENTIALS
    =====================================================
    */

    $credentials = pjmcStatusFsCredentials();

    /*
    =====================================================
    FIREBASE UID
    =====================================================
    */

    $uid = 'student_' . $studentId;

    /*
    =====================================================
    GENERATE CUSTOM TOKEN
    =====================================================
    */

    $auth = pjmcStatusAuthCreateToken(

        $uid,

        $credentials

    );

    /*
    =====================================================
    RECHECK STUDENT ELIGIBILITY
    =====================================================
    */

    $latestStudent = pjmcStatusAuthLoadStudent(

        $conn,

        $studentId

    );

    if (

        !pjmcStatusAuthStudentAllowed($latestStudent)

        ||

        $latestStudent !== $student

    ) {

        pjmcStatusAuthFail(

            403,

            'Student account changed. Please retry.'

        );
    }

    /*
    =====================================================
    SUCCESS RESPONSE
    =====================================================
    */

    pjmcStatusAuthResponse(

        200,

        [

            'success' => true,

            'project' => 'pjmc-status',

            'schema_version' => 1,

            'uid' => $uid,

            'student_id' => (string) $studentId,

            'token' => $auth['token'],

            'issued_at' => $auth['issued_at'],

            'expires_at' => $auth['expires_at'],

            'expires_in' =>

                PJMC_STATUS_AUTH_TOKEN_LIFETIME,

            'message' =>

                'Status authentication token generated.'

        ]

    );

} catch (Throwable $e) {

    error_log(

        'PJMC Status: Independent authentication failed.'

    );

    pjmcStatusAuthFail(

        503,

        'Status authentication temporarily unavailable.'

    );
}

/*
=========================================================
END OF INDEPENDENT STATUS AUTHENTICATION
=========================================================
*/