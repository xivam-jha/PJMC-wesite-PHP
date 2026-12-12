<?php

declare(strict_types=1);

/*
=========================================================
PJMC STUDENT ERP
APP LOCK RECOVERY API

PART 12D.4B.1

File:
student/app_lock_recovery.php

Features:
- Fresh password verification
- Existing student account validation
- Active and approved student check
- Request challenge validation
- Database rate limiting
- No PHP session modification
- No remember-token modification
- No Firebase token modification
=========================================================
*/

error_reporting(E_ALL);

ini_set('display_errors', '0');
ini_set('log_errors', '1');

header('Content-Type: application/json; charset=UTF-8');

header(
    'Cache-Control: no-store, no-cache, must-revalidate, max-age=0'
);

header('Pragma: no-cache');

header('X-Content-Type-Options: nosniff');

header('X-Frame-Options: DENY');

header('Referrer-Policy: no-referrer');

// =====================================================
// RECOVERY CONFIGURATION
// =====================================================

const RECOVERY_WINDOW_SECONDS = 900;

const RECOVERY_ACCOUNT_LIMIT = 5;

const RECOVERY_IP_LIMIT = 30;

const RECOVERY_MAX_BODY = 8192;

// =====================================================
// SAFE JSON RESPONSE
// =====================================================

function recoveryResponse(
    int $httpCode,
    array $data
): void {

    http_response_code($httpCode);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

    exit;
}

// =====================================================
// REQUIRE HTTPS
// =====================================================

$isHttps =

    !empty($_SERVER['HTTPS']) &&

    strtolower(
        (string)$_SERVER['HTTPS']
    ) !== 'off';

if (!$isHttps) {

    recoveryResponse(403, [

        'success' => false,

        'code' => 'HTTPS_REQUIRED'

    ]);
}

// =====================================================
// ONLY POST REQUESTS
// =====================================================

if (
    ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
) {

    header('Allow: POST');

    recoveryResponse(405, [

        'success' => false,

        'code' => 'METHOD_NOT_ALLOWED'

    ]);
}

// =====================================================
// REQUIRE JSON REQUEST
// =====================================================

$contentType = strtolower(

    trim(

        explode(

            ';',

            (string)(
                $_SERVER['CONTENT_TYPE'] ?? ''
            )

        )[0]
    )
);

if ($contentType !== 'application/json') {

    recoveryResponse(415, [

        'success' => false,

        'code' => 'INVALID_CONTENT_TYPE'

    ]);
}

// =====================================================
// REQUEST BODY
// =====================================================

$input = fopen(
    'php://input',
    'rb'
);

if ($input === false) {

    recoveryResponse(400, [

        'success' => false,

        'code' => 'INVALID_REQUEST'

    ]);
}

$rawBody = stream_get_contents(

    $input,

    RECOVERY_MAX_BODY + 1
);

fclose($input);

if (
    $rawBody === false ||
    strlen($rawBody) > RECOVERY_MAX_BODY
) {

    recoveryResponse(413, [

        'success' => false,

        'code' => 'REQUEST_TOO_LARGE'

    ]);
}

$request = json_decode(

    $rawBody,

    true
);

unset($rawBody);

if (!is_array($request)) {

    recoveryResponse(400, [

        'success' => false,

        'code' => 'INVALID_JSON'

    ]);
}

// =====================================================
// VALIDATE STUDENT ID
// =====================================================

$studentIdInput =

    $request['student_id'] ?? null;

if (
    !is_int($studentIdInput) &&
    !is_string($studentIdInput)
) {

    recoveryResponse(400, [

        'success' => false,

        'code' => 'INVALID_REQUEST'

    ]);
}

$studentId = filter_var(

    $studentIdInput,

    FILTER_VALIDATE_INT,

    [
        'options' => [
            'min_range' => 1
        ]
    ]
);

if ($studentId === false) {

    recoveryResponse(400, [

        'success' => false,

        'code' => 'INVALID_REQUEST'

    ]);
}

// =====================================================
// VALIDATE MOBILE NUMBER
// =====================================================

$mobileInput =

    $request['mobile'] ?? null;

if (!is_string($mobileInput)) {

    recoveryResponse(400, [

        'success' => false,

        'code' => 'INVALID_REQUEST'

    ]);
}

$mobile = trim($mobileInput);

if (
    $mobile === '' ||
    strlen($mobile) > 32
) {

    recoveryResponse(400, [

        'success' => false,

        'code' => 'INVALID_REQUEST'

    ]);
}

// =====================================================
// VALIDATE PASSWORD
//
// Do not trim or modify password characters.
// =====================================================

$password =

    $request['password'] ?? null;

if (

    !is_string($password) ||

    $password === '' ||

    strlen($password) > 1024

) {

    recoveryResponse(400, [

        'success' => false,

        'code' => 'INVALID_REQUEST'

    ]);
}

// =====================================================
// VALIDATE UNIQUE REQUEST CHALLENGE
//
// Android generates a fresh random challenge
// for every recovery attempt.
// =====================================================

$challenge =

    $request['challenge'] ?? null;

if (

    !is_string($challenge) ||

    !preg_match(
        '/\A[a-f0-9]{64}\z/',
        $challenge
    )

) {

    recoveryResponse(400, [

        'success' => false,

        'code' => 'INVALID_CHALLENGE'

    ]);
}

unset($request);

// =====================================================
// DATABASE RATE LIMITING
//
// Uses database transactions to prevent
// simultaneous requests bypassing attempt limits.
// =====================================================

function consumeRecoveryAttempt(

    PDO $conn,

    int $studentId,

    string $ipAddress

): array {

    $now = time();

    $windowStart =

        intdiv(
            $now,
            RECOVERY_WINDOW_SECONDS
        ) * RECOVERY_WINDOW_SECONDS;

    $retryAfter = max(

        1,

        $windowStart +

        RECOVERY_WINDOW_SECONDS -

        $now
    );

    $limits = [

        hash(
            'sha256',
            'pjmc_recovery_account:' . $studentId
        ) => RECOVERY_ACCOUNT_LIMIT,

        hash(
            'sha256',
            'pjmc_recovery_ip:' . $ipAddress
        ) => RECOVERY_IP_LIMIT

    ];

    // Consistent lock order helps avoid deadlocks.

    ksort($limits);

    try {

        $conn->beginTransaction();

        $insert = $conn->prepare("

            INSERT INTO pjmc_recovery_limits
            (
                rate_key,
                window_start,
                attempts
            )

            VALUES (?, ?, 0)

            ON DUPLICATE KEY UPDATE

                rate_key = rate_key

        ");

        $select = $conn->prepare("

            SELECT

                window_start,

                attempts

            FROM pjmc_recovery_limits

            WHERE rate_key = ?

            FOR UPDATE

        ");

        $update = $conn->prepare("

            UPDATE pjmc_recovery_limits

            SET

                window_start = ?,

                attempts = ?,

                updated_at = CURRENT_TIMESTAMP

            WHERE rate_key = ?

        ");

        $currentAttempts = [];

        $allowed = true;

        foreach ($limits as $key => $limit) {

            $insert->execute([

                $key,

                $windowStart

            ]);

            $select->execute([

                $key

            ]);

            $row = $select->fetch(
                PDO::FETCH_ASSOC
            );

            $select->closeCursor();

            if (!$row) {

                throw new RuntimeException(
                    'Rate limit row unavailable'
                );
            }

            $attempts =

                (int)$row['window_start']
                    === $windowStart

                ? (int)$row['attempts']

                : 0;

            if ($attempts >= $limit) {

                $allowed = false;
            }

            $currentAttempts[$key] =

                $attempts;
        }

        if (!$allowed) {

            $conn->rollBack();

            return [

                'allowed' => false,

                'retry_after' => $retryAfter

            ];
        }

        foreach (

            $currentAttempts

            as $key => $attempts

        ) {

            $update->execute([

                $windowStart,

                $attempts + 1,

                $key

            ]);
        }

        $conn->commit();

        return [

            'allowed' => true,

            'retry_after' => 0

        ];

    } catch (Throwable $e) {

        if ($conn->inTransaction()) {

            $conn->rollBack();
        }

        throw $e;
    }
}

// =====================================================
// DATABASE CONNECTION
// =====================================================

try {

    require_once __DIR__ . '/../config.php';

    if (

        !isset($conn) ||

        !($conn instanceof PDO)

    ) {

        throw new RuntimeException(
            'Database connection unavailable'
        );
    }

    $conn->setAttribute(

        PDO::ATTR_ERRMODE,

        PDO::ERRMODE_EXCEPTION
    );

    // =================================================
    // CLIENT IP
    //
    // Never trust user-supplied forwarding headers.
    // =================================================

    $ipAddress = (string)(

        $_SERVER['REMOTE_ADDR']

        ?? 'unknown'

    );

    // =================================================
    // CHECK RECOVERY ATTEMPT LIMIT
    // =================================================

    $rateLimit = consumeRecoveryAttempt(

        $conn,

        $studentId,

        $ipAddress
    );

    if (!$rateLimit['allowed']) {

        $retryAfter =

            (int)$rateLimit['retry_after'];

        header(

            'Retry-After: ' . $retryAfter
        );

        recoveryResponse(429, [

            'success' => false,

            'code' => 'TOO_MANY_ATTEMPTS',

            'retry_after' => $retryAfter

        ]);
    }

    // =================================================
    // FIND THE EXPECTED STUDENT
    //
    // Both student ID and registered mobile
    // must match the same account.
    // =================================================

    $stmt = $conn->prepare("

        SELECT

            id,

            password,

            status,

            approval_status

        FROM students

        WHERE id = ?

          AND mobile = ?

        LIMIT 1

    ");

    $stmt->execute([

        $studentId,

        $mobile

    ]);

    $student = $stmt->fetch(
        PDO::FETCH_ASSOC
    );

    // =================================================
    // VERIFY EXISTING PASSWORD FORMAT
    //
    // Current PJMC login.php uses a direct
    // password comparison.
    //
    // Preserve existing database compatibility,
    // but require an exact string match.
    // =================================================

    $passwordValid = false;

    if (

        $student &&

        isset($student['password'])

    ) {

        $savedPassword =

            (string)$student['password'];

        $passwordValid = hash_equals(

            $savedPassword,

            $password
        );

        unset($savedPassword);
    }

    unset($password);

    // =================================================
    // VERIFY ACCOUNT STATUS
    // =================================================

    $accountValid =

        $student &&

        (int)$student['id'] === $studentId &&

        $student['status'] === 'Active' &&

        $student['approval_status'] === 'Approved';

    // =================================================
    // FAILED RECOVERY
    //
    // A generic response prevents account
    // status and registration disclosure.
    // =================================================

    if (

        !$accountValid ||

        !$passwordValid

    ) {

        unset($student);

        recoveryResponse(401, [

            'success' => false,

            'code' => 'VERIFICATION_FAILED'

        ]);
    }

    unset($student);

    // =================================================
    // SUCCESSFUL PASSWORD VERIFICATION
    //
    // No session is created.
    // No remember token is generated.
    // No previous session is revoked.
    // No security preferences are modified.
    //
    // Android must validate this response against
    // its pending challenge and local account.
    // =================================================

    recoveryResponse(200, [

        'success' => true,

        'code' => 'RECOVERY_VERIFIED',

        'student_id' => $studentId,

        'challenge' => $challenge

    ]);

} catch (Throwable $e) {

    unset($password);

    // Never log request passwords or tokens.

    error_log(
        'PJMC recovery service failed'
    );

    recoveryResponse(503, [

        'success' => false,

        'code' => 'SERVICE_UNAVAILABLE'

    ]);
}