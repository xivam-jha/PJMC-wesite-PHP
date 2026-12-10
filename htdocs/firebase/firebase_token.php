<?php

/*
 * PJMC Firebase Authentication
 * Part 18D.3A
 *
 * Student Account Verification
 * Firebase Custom Token
 * Native Notifications
 * Live Chat
 * Native Status Membership
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');


/* =====================================================
   STUDENT SESSION
   ===================================================== */

if (session_status() === PHP_SESSION_NONE) {

    session_name('PJMC_STUDENT_SESSION');

    session_start();

}

header('Content-Type: application/json; charset=utf-8');

header('Cache-Control: no-store, no-cache, must-revalidate, private');

header('Pragma: no-cache');

header('X-Content-Type-Options: nosniff');


/* =====================================================
   JSON RESPONSE
   ===================================================== */

function pjmcTokenResponse(
    int $status,
    array $data
): void {

    http_response_code($status);

    echo json_encode(

        $data,

        JSON_UNESCAPED_UNICODE

        | JSON_UNESCAPED_SLASHES

        | JSON_INVALID_UTF8_SUBSTITUTE

    );

    exit;

}


/* =====================================================
   STUDENT LOGIN REQUIRED
   ===================================================== */

if (empty($_SESSION['student_id'])) {

    pjmcTokenResponse(401, [

        'success' => false,

        'message' => 'Student login required'

    ]);

}


/* =====================================================
   VALIDATE STUDENT ID
   ===================================================== */

$validatedStudentId = filter_var(

    $_SESSION['student_id'],

    FILTER_VALIDATE_INT,

    [

        'options' => [

            'min_range' => 1,

            'max_range' => 2147483647

        ]

    ]

);

if ($validatedStudentId === false) {

    pjmcTokenResponse(401, [

        'success' => false,

        'message' => 'Invalid student session'

    ]);

}

$studentId = (int)$validatedStudentId;

$student_id = (string)$studentId;

$firebase_uid = 'student_' . $student_id;


/* =====================================================
   DATABASE CONNECTION
   ===================================================== */

try {

    require_once dirname(__DIR__)
        . '/config.php';

    if (

        !isset($conn)

        || !($conn instanceof PDO)

    ) {

        throw new RuntimeException(

            'Database connection unavailable.'

        );

    }

    $conn->setAttribute(

        PDO::ATTR_ERRMODE,

        PDO::ERRMODE_EXCEPTION

    );

} catch (Throwable $error) {

    error_log(

        'PJMC Firebase: Database unavailable.'

    );

    pjmcTokenResponse(503, [

        'success' => false,

        'message' => 'Student verification unavailable'

    ]);

}


/* =====================================================
   LOAD VERIFIED STUDENT
   ===================================================== */

function pjmcTokenLoadStudent(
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

    $student = $stmt->fetch(

        PDO::FETCH_ASSOC

    );

    $stmt->closeCursor();

    return is_array($student)

        ? $student

        : null;

}


/* =====================================================
   VERIFY ACTIVE & APPROVED ACCOUNT
   ===================================================== */

function pjmcTokenAccountAllowed(
    ?array $student
): bool {

    if ($student === null) {

        return false;

    }

    $status = strtolower(

        trim(

            (string)($student['status'] ?? '')

        )

    );

    $approval = strtolower(

        trim(

            (string)($student['approval_status'] ?? '')

        )

    );

    return

        $status === 'active'

        && $approval === 'approved';

}


/* =====================================================
   LOAD STUDENT FROM MYSQL
   ===================================================== */

try {

    $verifiedStudent = pjmcTokenLoadStudent(

        $conn,

        $studentId

    );

} catch (Throwable $error) {

    error_log(

        'PJMC Firebase: Student verification failed.'

    );

    pjmcTokenResponse(503, [

        'success' => false,

        'message' => 'Student verification unavailable'

    ]);

}


/* =====================================================
   LOAD STATUS MEMBERSHIP MANAGER
   ===================================================== */

$membershipManagerReady = false;

try {

    $membershipFile =

        __DIR__ . '/status_membership.php';

    if (!is_readable($membershipFile)) {

        throw new RuntimeException(

            'Membership manager unavailable.'

        );

    }

    if (!defined('PJMC_STATUS_INTERNAL')) {

        define('PJMC_STATUS_INTERNAL', true);

    }

    require_once $membershipFile;

    $membershipManagerReady =

        function_exists(
            'pjmcStatusSyncMembership'
        )

        && function_exists(
            'pjmcStatusRevokeMembership'
        );

} catch (Throwable $error) {

    error_log(

        'PJMC Firebase: Membership manager unavailable.'

    );

}


/* =====================================================
   BLOCK INVALID ACCOUNTS
   ===================================================== */

if (!pjmcTokenAccountAllowed($verifiedStudent)) {

    /*
     * Attempt to revoke the existing
     * Firebase Status Membership.
     */

    if ($membershipManagerReady) {

        try {

            $revoked =

                pjmcStatusRevokeMembership(

                    $studentId

                );

            if (!$revoked) {

                error_log(

                    'PJMC Firebase: Membership revocation pending.'

                );

            }

        } catch (Throwable $error) {

            error_log(

                'PJMC Firebase: Membership revocation unconfirmed.'

            );

        }

    }

    pjmcTokenResponse(403, [

        'success' => false,

        'message' => 'Student account is not active or approved'

    ]);

}


/* =====================================================
   SERVICE ACCOUNT CONFIGURATION
   ===================================================== */

$serviceAccountFile =

    dirname(__DIR__)

    . '/private/firebase-service-account.json';

if (!is_readable($serviceAccountFile)) {

    pjmcTokenResponse(500, [

        'success' => false,

        'message' => 'Firebase service account file not found'

    ]);

}

$serviceAccountJson =

    file_get_contents($serviceAccountFile);

if ($serviceAccountJson === false) {

    pjmcTokenResponse(500, [

        'success' => false,

        'message' => 'Unable to read Firebase configuration'

    ]);

}

$serviceAccount = json_decode(

    $serviceAccountJson,

    true

);

if (!is_array($serviceAccount)) {

    pjmcTokenResponse(500, [

        'success' => false,

        'message' => 'Invalid Firebase service account JSON'

    ]);

}


/* =====================================================
   VERIFY FIREBASE PROJECT
   ===================================================== */

if (

    ($serviceAccount['type'] ?? '')

        !== 'service_account'

    || ($serviceAccount['project_id'] ?? '')

        !== 'pjmc-live-chat'

) {

    pjmcTokenResponse(500, [

        'success' => false,

        'message' => 'Invalid Firebase project configuration'

    ]);

}


/* =====================================================
   SERVICE ACCOUNT CREDENTIALS
   ===================================================== */

$serviceAccountEmail =

    $serviceAccount['client_email'] ?? '';

$privateKey =

    $serviceAccount['private_key'] ?? '';

if (

    !is_string($serviceAccountEmail)

    || !is_string($privateKey)

    || $serviceAccountEmail === ''

    || $privateKey === ''

) {

    pjmcTokenResponse(500, [

        'success' => false,

        'message' => 'Firebase credentials incomplete'

    ]);

}


/* =====================================================
   BASE64 URL ENCODING
   ===================================================== */

function base64url_encode($data)
{
    return rtrim(

        strtr(

            base64_encode($data),

            '+/',

            '-_'

        ),

        '='

    );
}


/* =====================================================
   DEFAULT STATUS MEMBERSHIP
   ===================================================== */

$statusMembership = [

    'synced' => false,

    'isActive' => false,

    'studentClass' => '',

    'revision' => 0,

    'state' => 'unavailable'

];


/* =====================================================
   SYNC STATUS MEMBERSHIP
   ===================================================== */

if ($membershipManagerReady) {

    try {

        $membership = pjmcStatusSyncMembership(

            $conn,

            $studentId

        );

        $synced =

            ($membership['success'] ?? false)

            === true;

        $membershipActive =

            $synced

            && ($membership['isActive'] ?? false)

                === true;

        $statusMembership = [

            'synced' => $synced,

            'isActive' => $membershipActive,

            'studentClass' => $membershipActive

                ? (string)(

                    $membership['studentClass'] ?? ''

                )

                : '',

            'revision' => (int)(

                $membership['revision'] ?? 0

            ),

            'state' => (string)(

                $membership['state'] ?? 'unknown'

            )

        ];

    } catch (Throwable $error) {

        /*
         * Do not interrupt existing Firebase login
         * solely because Status Membership failed.
         */

        error_log(

            'PJMC Firebase: Status membership sync failed.'

        );

    }

}


/* =====================================================
   FINAL ACCOUNT VERIFICATION

   Recheck after synchronization because account
   status may have changed during the request.
   ===================================================== */

try {

    $latestStudent = pjmcTokenLoadStudent(

        $conn,

        $studentId

    );

} catch (Throwable $error) {

    pjmcTokenResponse(503, [

        'success' => false,

        'message' => 'Student verification unavailable'

    ]);

}

if (!pjmcTokenAccountAllowed($latestStudent)) {

    if ($membershipManagerReady) {

        try {

            pjmcStatusRevokeMembership(

                $studentId

            );

        } catch (Throwable $error) {

            error_log(

                'PJMC Firebase: Final revocation pending.'

            );

        }

    }

    pjmcTokenResponse(403, [

        'success' => false,

        'message' => 'Student account is not active or approved'

    ]);

}


/* =====================================================
   CHECK MEMBERSHIP CLASS CONSISTENCY
   ===================================================== */

$latestClass = trim(

    (string)($latestStudent['class'] ?? '')

);

if (

    $statusMembership['isActive']

    && $statusMembership['studentClass']

        !== $latestClass

) {

    $statusMembership = [

        'synced' => false,

        'isActive' => false,

        'studentClass' => '',

        'revision' => 0,

        'state' => 'refresh_required'

    ];

}


/* =====================================================
   GENERATE FIREBASE CUSTOM TOKEN
   ===================================================== */

$now = time();

$header = [

    'alg' => 'RS256',

    'typ' => 'JWT'

];

$payload = [

    'iss' => $serviceAccountEmail,

    'sub' => $serviceAccountEmail,

    'aud' =>

        'https://identitytoolkit.googleapis.com/'

        . 'google.identity.identitytoolkit.v1.IdentityToolkit',

    'iat' => $now,

    'exp' => $now + 3600,

    'uid' => $firebase_uid

];


/* =====================================================
   JWT ENCODING
   ===================================================== */

try {

    $encodedHeader = base64url_encode(

        json_encode(

            $header,

            JSON_UNESCAPED_SLASHES

            | JSON_THROW_ON_ERROR

        )

    );

    $encodedPayload = base64url_encode(

        json_encode(

            $payload,

            JSON_UNESCAPED_SLASHES

            | JSON_THROW_ON_ERROR

        )

    );

    $unsignedToken =

        $encodedHeader

        . '.'

        . $encodedPayload;

    $signature = '';

    $signed = openssl_sign(

        $unsignedToken,

        $signature,

        $privateKey,

        OPENSSL_ALGO_SHA256

    );

    if (!$signed) {

        throw new RuntimeException(

            'Firebase token signing failed.'

        );

    }

    $customToken =

        $unsignedToken

        . '.'

        . base64url_encode($signature);

} catch (Throwable $error) {

    error_log(

        'PJMC Firebase: Custom token generation failed.'

    );

    pjmcTokenResponse(500, [

        'success' => false,

        'message' => 'Unable to sign Firebase custom token'

    ]);

}


/* =====================================================
   FINAL RESPONSE

   Existing response fields remain unchanged.
   ===================================================== */

pjmcTokenResponse(200, [

    'success' => true,

    'token' => $customToken,

    'uid' => $firebase_uid,

    'student_id' => $student_id,

    'status_membership' => [

        'synced' =>

            $statusMembership['synced'],

        'isActive' =>

            $statusMembership['isActive'],

        'studentClass' =>

            $statusMembership['studentClass'],

        'revision' =>

            $statusMembership['revision'],

        'state' =>

            $statusMembership['state']

    ]

]);