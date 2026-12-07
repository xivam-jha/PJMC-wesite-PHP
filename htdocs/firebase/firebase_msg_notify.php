<?php
/* =========================================================
   PJMC MESSAGE PUSH BACKEND
   BASED ON EXISTING WORKING "CREATE NOTIFICATION" FCM CODE

   IMPORTANT:
   - Uses the SAME Firebase project / credentials as the
     existing working notification sender (pjmc-student).
   - Uses the SAME DATA-ONLY FCM format already working in
     the Android app.
   - Does NOT expose any service-account/private key to browser.
   - Supports:
       Student  -> Admin
       Admin    -> Student
       Student  -> Student
   - Admin/Student session is selected from the calling page
     so both can be open in the same browser.
   - Filename/paths use "msg" naming.
========================================================= */

error_reporting(E_ALL);
ini_set('display_errors', '0');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

/* =========================================================
   RESPONSE
========================================================= */
function out_json(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

/* =========================================================
   CALLING PAGE + PHP SESSION
   Admin and Student can be open in the SAME browser.
========================================================= */
$referer = (string)($_SERVER['HTTP_REFERER'] ?? '');

$fromAdminPage =
    stripos($referer, '/firebase/firebase_admin_msg.php') !== false;

$fromStudentPage =
    stripos($referer, '/firebase/firebase_msg.php') !== false
    && !$fromAdminPage;

if (session_status() === PHP_SESSION_NONE) {
    if ($fromStudentPage) {
        session_name('PJMC_STUDENT_SESSION');
    } else {
        /* Existing Admin login uses normal PHP session. */
        session_name('PHPSESSID');
    }

    session_start();
}

require_once dirname(__DIR__) . '/config.php';

$isAdmin   = !empty($_SESSION['admin_id']);
$isStudent = !empty($_SESSION['student_id']);

if (!$isAdmin && !$isStudent) {
    out_json([
        'success' => false,
        'message' => 'Login required.',
        'diagnostics' => [
            'requestPage' => $fromAdminPage
                ? 'admin'
                : ($fromStudentPage ? 'student' : 'unknown')
        ]
    ], 401);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    out_json([
        'success' => false,
        'message' => 'Only POST request allowed.'
    ], 405);
}

/* =========================================================
   INPUT
========================================================= */
$input = json_decode(
    file_get_contents('php://input') ?: '{}',
    true
);

if (!is_array($input)) {
    $input = [];
}

$cid = trim((string)($input['cid'] ?? ''));
$body = trim((string)($input['body'] ?? ''));
$messageId = trim((string)($input['messageId'] ?? ''));
$type = trim((string)($input['type'] ?? 'message'));
$imageUrl = trim((string)($input['imageUrl'] ?? ''));

if ($cid === '' || $body === '') {
    out_json([
        'success' => false,
        'message' => 'cid और body required हैं.'
    ], 400);
}

/* =========================================================
   EXTRACT CONFIG FROM THE EXISTING WORKING NOTIFICATION FILE
   We deliberately prefer the known working notification sender.
   This prevents accidentally using the messaging Firebase project.
========================================================= */
function extractPhpScalar(string $source, string $name): string
{
    $single =
        '/\$' . preg_quote($name, '/') .
        '\s*=\s*[\'"]([^\'"]*)[\'"]\s*;/s';

    if (preg_match($single, $source, $m)) {
        return stripcslashes($m[1]);
    }

    $heredoc =
        '/\$' . preg_quote($name, '/') .
        '\s*=\s*<<<\'([A-Z0-9_]+)\'\s*\R(.*?)\R\1\s*;/s';

    if (preg_match($heredoc, $source, $m)) {
        return rtrim($m[2], "\r\n");
    }

    return '';
}

function loadWorkingFirebaseConfig(): array
{
    $root = dirname(__DIR__);

    $candidates = [
        /* Existing working Create Notification sender */
        $root . '/admin/notification/insert_DATA_ONLY_FINAL.php',
        $root . '/admin/notification/insert_data_only_fixed.php',
        $root . '/admin/notification/insert_fcm_ready.php',
        $root . '/admin/notification/insert.php',

        $root . '/admin/notifications/insert_DATA_ONLY_FINAL.php',
        $root . '/admin/notifications/insert_data_only_fixed.php',
        $root . '/admin/notifications/insert_fcm_ready.php',
        $root . '/admin/notifications/insert.php',

        /* Optional direct config, only accepted for pjmc-student */
        $root . '/firebase/firebase_push_config.php',
        $root . '/private/firebase_push_config.php'
    ];

    $checked = [];

    foreach ($candidates as $path) {
        if (!is_file($path)) {
            continue;
        }

        $checked[] = basename($path);

        $source = (string)@file_get_contents($path);
        if ($source === '') {
            continue;
        }

        $projectId = trim(
            extractPhpScalar($source, 'firebaseProjectId')
        );

        $clientEmail = trim(
            extractPhpScalar($source, 'firebaseClientEmail')
        );

        $privateKey = extractPhpScalar(
            $source,
            'firebasePrivateKey'
        );

        if (
            $projectId !== 'pjmc-student'
            || $clientEmail === ''
            || $privateKey === ''
        ) {
            continue;
        }

        return [
            'success' => true,
            'projectId' => $projectId,
            'clientEmail' => $clientEmail,
            'privateKey' => $privateKey,
            'source' => $path,
            'checked' => $checked
        ];
    }

    return [
        'success' => false,
        'checked' => $checked
    ];
}

$config = loadWorkingFirebaseConfig();

if (!$config['success']) {
    out_json([
        'success' => false,
        'message' => 'Working pjmc-student Firebase configuration नहीं मिली.',
        'diagnostics' => [
            'checkedFiles' => $config['checked'] ?? [],
            'expectedProject' => 'pjmc-student'
        ]
    ], 500);
}

$firebaseProjectId = $config['projectId'];
$firebaseClientEmail = $config['clientEmail'];
$firebasePrivateKey = $config['privateKey'];

/* =========================================================
   BASE64 URL
========================================================= */
function base64UrlEncode(string $data): string
{
    return rtrim(
        strtr(base64_encode($data), '+/', '-_'),
        '='
    );
}

/* =========================================================
   SAME GOOGLE OAUTH FLOW AS WORKING CREATE NOTIFICATION
========================================================= */
function getFirebaseAccessToken(
    string $clientEmail,
    string $privateKey
): string {
    $privateKey = trim(
        str_replace('\n', "\n", $privateKey)
    );

    if (
        $clientEmail === ''
        || $privateKey === ''
    ) {
        throw new Exception(
            'Firebase credentials missing.'
        );
    }

    $now = time();

    $header = base64UrlEncode(
        json_encode([
            'alg' => 'RS256',
            'typ' => 'JWT'
        ], JSON_UNESCAPED_SLASHES)
    );

    $claim = base64UrlEncode(
        json_encode([
            'iss' =>
                $clientEmail,

            'scope' =>
                'https://www.googleapis.com/auth/firebase.messaging',

            'aud' =>
                'https://oauth2.googleapis.com/token',

            'iat' =>
                $now,

            'exp' =>
                $now + 3600
        ], JSON_UNESCAPED_SLASHES)
    );

    $unsignedJwt =
        $header . '.' . $claim;

    $signature = '';

    if (
        !openssl_sign(
            $unsignedJwt,
            $signature,
            $privateKey,
            OPENSSL_ALGO_SHA256
        )
    ) {
        throw new Exception(
            'Firebase JWT signature generate नहीं हुई.'
        );
    }

    $jwt =
        $unsignedJwt
        . '.'
        . base64UrlEncode($signature);

    $ch = curl_init(
        'https://oauth2.googleapis.com/token'
    );

    curl_setopt_array(
        $ch,
        [
            CURLOPT_POST =>
                true,

            CURLOPT_POSTFIELDS =>
                http_build_query([
                    'grant_type' =>
                        'urn:ietf:params:oauth:grant-type:jwt-bearer',

                    'assertion' =>
                        $jwt
                ]),

            CURLOPT_RETURNTRANSFER =>
                true,

            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded'
            ],

            CURLOPT_TIMEOUT =>
                30
        ]
    );

    $response =
        curl_exec($ch);

    $error =
        curl_error($ch);

    $httpCode =
        (int)curl_getinfo(
            $ch,
            CURLINFO_HTTP_CODE
        );

    curl_close($ch);

    if (
        $response === false
        || $httpCode < 200
        || $httpCode >= 300
    ) {
        throw new Exception(
            'Firebase OAuth failed. HTTP '
            . $httpCode
            . ($error ? ' : ' . $error : '')
        );
    }

    $result =
        json_decode(
            $response,
            true
        );

    if (
        !is_array($result)
        || empty($result['access_token'])
    ) {
        throw new Exception(
            'Firebase OAuth response invalid.'
        );
    }

    return $result['access_token'];
}

/* =========================================================
   SAME DATA-ONLY FCM FORMAT AS WORKING CREATE NOTIFICATION
========================================================= */
function sendFirebaseNotification(
    string $accessToken,
    string $projectId,
    string $deviceToken,
    string $title,
    string $message,
    string $icon,
    string $link,
    string $imageUrl,
    string $cid,
    string $messageId,
    string $type
): array {
    $url =
        'https://fcm.googleapis.com/v1/projects/'
        . rawurlencode($projectId)
        . '/messages:send';

    /*
     * Keep the working notification format:
     * NO "notification" block.
     * Android MyFirebaseMessagingService receives data.
     */
    $data = [
        'title' =>
            (string)$title,

        'message' =>
            (string)$message,

        'icon' =>
            (string)$icon,

        'link' =>
            (string)$link,

        'image_url' =>
            (string)$imageUrl,

        /* Extra message metadata for the message screen. */
        'cid' =>
            (string)$cid,

        'messageId' =>
            (string)$messageId,

        'type' =>
            (string)$type,

        'button_url' =>
            (string)$link,

        'button_text' =>
            ''
    ];

    $messagePayload = [
        'token' =>
            $deviceToken,

        'android' => [
            'priority' =>
                'HIGH'
        ],

        'data' =>
            array_map(
                static fn($value) =>
                    (string)$value,
                $data
            )
    ];

    $payload = [
        'message' =>
            $messagePayload
    ];

    $ch =
        curl_init($url);

    curl_setopt_array(
        $ch,
        [
            CURLOPT_POST =>
                true,

            CURLOPT_RETURNTRANSFER =>
                true,

            CURLOPT_POSTFIELDS =>
                json_encode(
                    $payload,
                    JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                ),

            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer '
                    . $accessToken,

                'Content-Type: application/json'
            ],

            CURLOPT_TIMEOUT =>
                30
        ]
    );

    $response =
        curl_exec($ch);

    $curlError =
        curl_error($ch);

    $httpCode =
        (int)curl_getinfo(
            $ch,
            CURLINFO_HTTP_CODE
        );

    curl_close($ch);

    if (
        $response !== false
        && $httpCode >= 200
        && $httpCode < 300
    ) {
        return [
            'success' =>
                true,

            'invalid_token' =>
                false,

            'response' =>
                json_decode(
                    $response,
                    true
                )
        ];
    }

    $lowerResponse =
        strtolower(
            (string)$response
        );

    $invalidToken =
        strpos(
            $lowerResponse,
            'unregistered'
        ) !== false
        ||
        strpos(
            $lowerResponse,
            'registration-token-not-registered'
        ) !== false
        ||
        strpos(
            $lowerResponse,
            'invalid_argument'
        ) !== false;

    return [
        'success' =>
            false,

        'invalid_token' =>
            $invalidToken,

        'error' =>
            $response !== false
                ? $response
                : $curlError,

        'http_code' =>
            $httpCode
    ];
}

/* =========================================================
   FIRESTORE SERVICE ACCOUNT FOR STUDENT-STUDENT APPROVAL
========================================================= */
function findMessagingServiceAccount(): array
{
    $root = dirname(__DIR__);

    $candidates = [
        $root . '/firebase/firebase-service-account.json',
        $root . '/private/firebase-service-account.json',
        $root . '/firebase/private/firebase-service-account.json',
        $root . '/firebase-service-account.json'
    ];

    foreach ($candidates as $path) {
        if (!is_file($path)) {
            continue;
        }

        $data =
            json_decode(
                (string)@file_get_contents($path),
                true
            );

        if (
            is_array($data)
            && !empty($data['client_email'])
            && !empty($data['private_key'])
        ) {
            return $data;
        }
    }

    throw new Exception(
        'Firebase service-account JSON नहीं मिला.'
    );
}

function getScopedAccessToken(
    array $service,
    string $scope
): string {
    $tokenUri =
        $service['token_uri']
        ?? 'https://oauth2.googleapis.com/token';

    $now = time();

    $header =
        base64UrlEncode(
            json_encode(
                [
                    'alg' =>
                        'RS256',

                    'typ' =>
                        'JWT'
                ],
                JSON_UNESCAPED_SLASHES
            )
        );

    $claim =
        base64UrlEncode(
            json_encode(
                [
                    'iss' =>
                        $service['client_email'],

                    'scope' =>
                        $scope,

                    'aud' =>
                        $tokenUri,

                    'iat' =>
                        $now,

                    'exp' =>
                        $now + 3600
                ],
                JSON_UNESCAPED_SLASHES
            )
        );

    $unsigned =
        $header . '.' . $claim;

    $signature = '';

    if (
        !openssl_sign(
            $unsigned,
            $signature,
            $service['private_key'],
            OPENSSL_ALGO_SHA256
        )
    ) {
        throw new Exception(
            'Firebase JWT signing failed.'
        );
    }

    $ch =
        curl_init($tokenUri);

    curl_setopt_array(
        $ch,
        [
            CURLOPT_POST =>
                true,

            CURLOPT_RETURNTRANSFER =>
                true,

            CURLOPT_POSTFIELDS =>
                http_build_query(
                    [
                        'grant_type' =>
                            'urn:ietf:params:oauth:grant-type:jwt-bearer',

                        'assertion' =>
                            $unsigned
                            . '.'
                            . base64UrlEncode(
                                $signature
                            )
                    ]
                ),

            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded'
            ],

            CURLOPT_TIMEOUT =>
                20
        ]
    );

    $raw =
        curl_exec($ch);

    $code =
        (int)curl_getinfo(
            $ch,
            CURLINFO_HTTP_CODE
        );

    curl_close($ch);

    if (
        $raw === false
        || $code < 200
        || $code >= 300
    ) {
        throw new Exception(
            'Firebase OAuth failed for Firestore.'
        );
    }

    $data =
        json_decode(
            $raw,
            true
        );

    if (
        !is_array($data)
        || empty($data['access_token'])
    ) {
        throw new Exception(
            'Firestore OAuth response invalid.'
        );
    }

    return $data['access_token'];
}

function firestoreDoc(
    array $service,
    string $path
): ?array {
    $token =
        getScopedAccessToken(
            $service,
            'https://www.googleapis.com/auth/datastore'
        );

    $url =
        'https://firestore.googleapis.com/v1/projects/'
        . 'pjmc-live-chat'
        . '/databases/(default)/documents/'
        . ltrim($path, '/');

    $ch =
        curl_init($url);

    curl_setopt_array(
        $ch,
        [
            CURLOPT_RETURNTRANSFER =>
                true,

            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer '
                    . $token
            ],

            CURLOPT_TIMEOUT =>
                20
        ]
    );

    $raw =
        curl_exec($ch);

    $code =
        (int)curl_getinfo(
            $ch,
            CURLINFO_HTTP_CODE
        );

    curl_close($ch);

    if ($code === 404) {
        return null;
    }

    if (
        $raw === false
        || $code < 200
        || $code >= 300
    ) {
        throw new Exception(
            'Firestore lookup failed. HTTP '
            . $code
        );
    }

    $data =
        json_decode(
            $raw,
            true
        );

    return
        is_array($data)
            ? $data
            : null;
}

function firestoreString(
    ?array $doc,
    string $field
): string {
    return (string)(
        $doc['fields'][$field]['stringValue']
        ?? ''
    );
}

function approvedPair(
    array $service,
    string $a,
    string $b
): bool {
    $parts = [$a, $b];
    sort($parts, SORT_STRING);

    $cid =
        $parts[0]
        . '__'
        . $parts[1];

    $doc =
        firestoreDoc(
            $service,
            'approvals/' . rawurlencode($cid)
        );

    if (
        !$doc
        || firestoreString($doc, 'status')
            !== 'approved'
    ) {
        return false;
    }

    $studentA =
        firestoreString(
            $doc,
            'studentA'
        );

    $studentB =
        firestoreString(
            $doc,
            'studentB'
        );

    return
        ($a === $studentA && $b === $studentB)
        ||
        ($a === $studentB && $b === $studentA);
}

/* =========================================================
   SENDER UID
========================================================= */
$senderUid =
    $isAdmin
        ? 'pjmc_admin_' . (string)$_SESSION['admin_id']
        : 'student_' . (string)$_SESSION['student_id'];

/* =========================================================
   RECIPIENT RESOLUTION FROM CID
========================================================= */
$studentRecipients = [];
$adminRecipient = false;

if (str_starts_with($cid, 'admin__')) {
    /*
     * Expected Admin <-> Student CID:
     * admin__student_<id>
     */
    $targetUid =
        substr($cid, 7);

    if ($isAdmin) {
        /* Admin -> Student */
        if (
            !str_starts_with(
                $targetUid,
                'student_'
            )
        ) {
            out_json([
                'success' =>
                    false,

                'message' =>
                    'Invalid student recipient.'
            ], 400);
        }

        $studentRecipients[] =
            $targetUid;

    } else {
        /* Student -> Admin */
        if (
            $targetUid !== $senderUid
        ) {
            out_json([
                'success' =>
                    false,

                'message' =>
                    'Invalid admin conversation.'
            ], 403);
        }

        $adminRecipient = true;
    }

} else {
    /* =====================================================
       Student <-> Student
    ===================================================== */
    $parts =
        array_values(
            array_filter(
                explode(
                    '__',
                    $cid
                ),
                static fn($value) =>
                    $value !== ''
            )
        );

    if (
        count($parts) !== 2
        ||
        !str_starts_with(
            $parts[0],
            'student_'
        )
        ||
        !str_starts_with(
            $parts[1],
            'student_'
        )
    ) {
        out_json([
            'success' =>
                false,

            'message' =>
                'Invalid conversation id.'
        ], 400);
    }

    if ($isStudent) {
        $other =
            $parts[0] === $senderUid
                ? $parts[1]
                : (
                    $parts[1] === $senderUid
                        ? $parts[0]
                        : ''
                );

        if ($other === '') {
            out_json([
                'success' =>
                    false,

                'message' =>
                    'Invalid notification recipient.'
            ], 403);
        }

        try {
            $chatService =
                findMessagingServiceAccount();

            if (
                !approvedPair(
                    $chatService,
                    $senderUid,
                    $other
                )
            ) {
                out_json([
                    'success' =>
                        false,

                    'message' =>
                        'Student chat approval invalid.'
                ], 403);
            }

        } catch (Throwable $e) {
            out_json([
                'success' =>
                    false,

                'message' =>
                    $e->getMessage()
            ], 500);
        }

        $studentRecipients[] =
            $other;

    } else {
        /*
         * Admin is allowed to send to the students
         * represented by this conversation.
         */
        $studentRecipients =
            $parts;
    }
}

$studentRecipients =
    array_values(
        array_unique(
            $studentRecipients
        )
    );

/* =========================================================
   SENDER TITLE — same spirit as working notification sender
========================================================= */
$title = 'PJMC Admin';

if ($isStudent) {
    $stmt =
        $conn->prepare(
            'SELECT student_name
             FROM students
             WHERE id = ?
             LIMIT 1'
        );

    $stmt->execute([
        (int)$_SESSION['student_id']
    ]);

    $title =
        (string)(
            $stmt->fetchColumn()
            ?: 'Student'
        );
}

/* =========================================================
   RESOLVE FCM TOKENS
========================================================= */
$recipientRows = [];

/* -------------------------
   Student devices
------------------------- */
if ($studentRecipients) {
    $placeholders =
        implode(
            ',',
            array_fill(
                0,
                count($studentRecipients),
                '?'
            )
        );

    $stmt =
        $conn->prepare(
            "SELECT
                id,
                fcm_token
             FROM students
             WHERE CONCAT('student_', id)
                   IN ($placeholders)
               AND fcm_token IS NOT NULL
               AND TRIM(fcm_token) <> ''"
        );

    $stmt->execute(
        $studentRecipients
    );

    foreach (
        $stmt->fetchAll(PDO::FETCH_ASSOC)
        as $row
    ) {
        $recipientRows[] = [
            'role' =>
                'student',

            'id' =>
                (int)$row['id'],

            'fcm_token' =>
                (string)$row['fcm_token']
        ];
    }
}

/* -------------------------
   Admin devices
------------------------- */
if ($adminRecipient) {
    $stmt =
        $conn->query(
            "SELECT
                id,
                fcm_token
             FROM admins
             WHERE fcm_token IS NOT NULL
               AND TRIM(fcm_token) <> ''"
        );

    foreach (
        $stmt->fetchAll(PDO::FETCH_ASSOC)
        as $row
    ) {
        $recipientRows[] = [
            'role' =>
                'admin',

            'id' =>
                (int)$row['id'],

            'fcm_token' =>
                (string)$row['fcm_token']
        ];
    }
}

$recipientCount =
    count($recipientRows);

if ($recipientCount === 0) {
    if ($adminRecipient) {
        out_json([
            'success' =>
                false,

            'sent' =>
                0,

            'failed' =>
                0,

            'recipientCount' =>
                0,

            'tokenCount' =>
                0,

            'message' =>
                'Admin device token नहीं मिला. admins.fcm_token में token save नहीं है.'
        ], 422);
    }

    out_json([
        'success' =>
            false,

        'sent' =>
            0,

        'failed' =>
            0,

        'recipientCount' =>
            count($studentRecipients),

        'tokenCount' =>
            0,

        'message' =>
            'Recipient device token नहीं मिला. students.fcm_token में valid FCM token save नहीं है.'
    ], 422);
}

/* =========================================================
   SEND PUSH USING THE WORKING CREATE-NOTIFICATION METHOD
========================================================= */
try {
    $accessToken =
        getFirebaseAccessToken(
            $firebaseClientEmail,
            $firebasePrivateKey
        );

    $sent = 0;
    $failed = 0;
    $invalidTokens = 0;
    $errors = [];

    $chatUrl =
        'https://shivamonline.gt.tc/firebase/firebase_msg.php?cid='
        . rawurlencode($cid);

    foreach (
        $recipientRows
        as $row
    ) {
        $token =
            trim(
                (string)$row['fcm_token']
            );

        if ($token === '') {
            continue;
        }

        $result =
            sendFirebaseNotification(
                $accessToken,
                $firebaseProjectId,
                $token,
                $title,
                $body,
                '',
                $chatUrl,
                $imageUrl,
                $cid,
                $messageId,
                $type
            );

        if (
            $result['success']
        ) {
            $sent++;
            continue;
        }

        $failed++;

        $errors[] = [
            'role' =>
                $row['role'],

            'id' =>
                (int)$row['id'],

            'httpCode' =>
                (int)(
                    $result['http_code']
                    ?? 0
                ),

            'error' =>
                substr(
                    (string)(
                        $result['error']
                        ?? 'Unknown error'
                    ),
                    0,
                    1000
                )
        ];

        if (
            !empty(
                $result['invalid_token']
            )
        ) {
            if (
                $row['role'] ===
                'admin'
            ) {
                $delete =
                    $conn->prepare(
                        'UPDATE admins
                         SET fcm_token = NULL
                         WHERE id = ?
                         LIMIT 1'
                    );

                $delete->execute([
                    (int)$row['id']
                ]);

            } else {
                $delete =
                    $conn->prepare(
                        'UPDATE students
                         SET fcm_token = NULL
                         WHERE id = ?
                         LIMIT 1'
                    );

                $delete->execute([
                    (int)$row['id']
                ]);
            }

            $invalidTokens++;
        }
    }

    $ok = $sent > 0;

    out_json([
        'success' =>
            $ok,

        'sent' =>
            $sent,

        'failed' =>
            $failed,

        'recipientCount' =>
            $recipientCount,

        'tokenCount' =>
            count($recipientRows),

        'invalidTokensRemoved' =>
            $invalidTokens,

        'projectId' =>
            $firebaseProjectId,

        'recipientType' =>
            $adminRecipient
                ? 'admin'
                : 'student',

        'firebaseSource' =>
            basename(
                (string)$config['source']
            ),

        'message' =>
            $ok
                ? (
                    $failed > 0
                        ? 'FCM partial success.'
                        : 'FCM sent successfully.'
                )
                : 'FCM send failed.',

        'errors' =>
            $errors
    ], $ok ? 200 : 502);

} catch (Throwable $e) {
    error_log(
        'PJMC message push error: '
        . $e->getMessage()
    );

    out_json([
        'success' =>
            false,

        'message' =>
            $e->getMessage()
    ], 500);
}
?>
