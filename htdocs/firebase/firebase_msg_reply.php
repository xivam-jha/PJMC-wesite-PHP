<?php

error_reporting(E_ALL);
ini_set('display_errors', '0');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

/* =========================================================
   JSON RESPONSE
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
   ONLY POST
========================================================= */
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    out_json([
        'success' => false,
        'message' => 'Only POST request allowed.'
    ], 405);
}

/* =========================================================
   INPUT
   Supports both JSON and application/x-www-form-urlencoded.
========================================================= */
$input = [];

if (!empty($_POST)) {
    $input = $_POST;
} else {
    $raw = file_get_contents('php://input') ?: '';
    $json = json_decode($raw, true);

    if (is_array($json)) {
        $input = $json;
    }
}

$fcmToken = trim((string)($input['fcm_token'] ?? ''));
$cid = trim((string)($input['cid'] ?? ''));
$body = trim((string)($input['body'] ?? ''));
$replyToId = trim((string)($input['replyToId'] ?? ''));

/* =========================================================
   VALIDATION
========================================================= */
if ($fcmToken === '') {
    out_json([
        'success' => false,
        'message' => 'FCM token missing.'
    ], 400);
}

if ($cid === '') {
    out_json([
        'success' => false,
        'message' => 'cid missing.'
    ], 400);
}

if ($body === '') {
    out_json([
        'success' => false,
        'message' => 'Reply खाली है.'
    ], 400);
}

if (mb_strlen($body, 'UTF-8') > 4000) {
    out_json([
        'success' => false,
        'message' => 'Reply बहुत लंबा है.'
    ], 400);
}

/* =========================================================
   ADMIN CHAT ONLY
   Android reply notification currently points to:
   admin__student_<id>
========================================================= */
if (!preg_match('/^admin__student_([0-9]+)$/', $cid, $match)) {
    out_json([
        'success' => false,
        'message' => 'Invalid admin chat.'
    ], 403);
}

$studentId = (string)$match[1];
$studentUid = 'student_' . $studentId;

/* =========================================================
   DATABASE
========================================================= */
require_once dirname(__DIR__) . '/config.php';

/* =========================================================
   VERIFY STUDENT DEVICE TOKEN
   Existing PJMC architecture stores the current FCM token in:
   students.fcm_token
========================================================= */
$studentStmt = $conn->prepare(
    'SELECT
        id,
        student_name
     FROM students
     WHERE id = ?
       AND fcm_token = ?
     LIMIT 1'
);

$studentStmt->execute([
    (int)$studentId,
    $fcmToken
]);

$studentRow = $studentStmt->fetch(PDO::FETCH_ASSOC);

if (!is_array($studentRow)) {
    out_json([
        'success' => false,
        'message' => 'Device token इस student के साथ registered नहीं है.'
    ], 403);
}

$studentName = trim((string)($studentRow['student_name'] ?? 'Student'));

if ($studentName === '') {
    $studentName = 'Student';
}

/* =========================================================
   WORKING FCM CONFIG
   Same pjmc-student configuration used by the existing
   notification sender.
========================================================= */
function extractPhpScalar(string $source, string $name): string
{
    $single =
        '/\$' . preg_quote($name, '/') .
        '\s*=\s*[\'\"]([^\'\"]*)[\'\"]\s*;/s';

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
        $root . '/admin/notification/insert_DATA_ONLY_FINAL.php',
        $root . '/admin/notification/insert_data_only_fixed.php',
        $root . '/admin/notification/insert_fcm_ready.php',
        $root . '/admin/notification/insert.php',

        $root . '/admin/notifications/insert_DATA_ONLY_FINAL.php',
        $root . '/admin/notifications/insert_data_only_fixed.php',
        $root . '/admin/notifications/insert_fcm_ready.php',
        $root . '/admin/notifications/insert.php',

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

        $projectId = trim(extractPhpScalar($source, 'firebaseProjectId'));
        $clientEmail = trim(extractPhpScalar($source, 'firebaseClientEmail'));
        $privateKey = extractPhpScalar($source, 'firebasePrivateKey');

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

$fcmConfig = loadWorkingFirebaseConfig();

if (!$fcmConfig['success']) {
    out_json([
        'success' => false,
        'message' => 'Working pjmc-student Firebase configuration नहीं मिली.',
        'diagnostics' => [
            'checkedFiles' => $fcmConfig['checked'] ?? [],
            'expectedProject' => 'pjmc-student'
        ]
    ], 500);
}

$firebaseProjectId = $fcmConfig['projectId'];
$firebaseClientEmail = $fcmConfig['clientEmail'];
$firebasePrivateKey = $fcmConfig['privateKey'];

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
   FCM ACCESS TOKEN
   This uses the SAME working pjmc-student credentials.
========================================================= */
function getFirebaseAccessToken(
    string $clientEmail,
    string $privateKey
): string {
    $privateKey = trim(str_replace('\\n', "\n", $privateKey));

    $now = time();

    $header = base64UrlEncode(
        json_encode([
            'alg' => 'RS256',
            'typ' => 'JWT'
        ], JSON_UNESCAPED_SLASHES)
    );

    $claim = base64UrlEncode(
        json_encode([
            'iss' => $clientEmail,
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600
        ], JSON_UNESCAPED_SLASHES)
    );

    $unsignedJwt = $header . '.' . $claim;
    $signature = '';

    if (!openssl_sign(
        $unsignedJwt,
        $signature,
        $privateKey,
        OPENSSL_ALGO_SHA256
    )) {
        throw new Exception('Firebase JWT signature generate नहीं हुई.');
    }

    $jwt = $unsignedJwt . '.' . base64UrlEncode($signature);

    $ch = curl_init('https://oauth2.googleapis.com/token');

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt
        ]),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/x-www-form-urlencoded'
        ],
        CURLOPT_TIMEOUT => 30
    ]);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (
        $response === false
        || $httpCode < 200
        || $httpCode >= 300
    ) {
        throw new Exception(
            'Firebase OAuth failed. HTTP ' .
            $httpCode .
            ($error ? ' : ' . $error : '')
        );
    }

    $result = json_decode($response, true);

    if (!is_array($result) || empty($result['access_token'])) {
        throw new Exception('Firebase OAuth response invalid.');
    }

    return $result['access_token'];
}

/* =========================================================
   FCM SEND
========================================================= */
function sendFirebaseNotification(
    string $accessToken,
    string $projectId,
    string $deviceToken,
    string $title,
    string $message,
    string $link,
    string $cid,
    string $messageId
): array {
    $url =
        'https://fcm.googleapis.com/v1/projects/' .
        rawurlencode($projectId) .
        '/messages:send';

    $data = [
        'title' => $title,
        'message' => $message,
        'body' => $message,
        'icon' => '',
        'link' => $link,
        'image_url' => '',
        'cid' => $cid,
        'messageId' => $messageId,
        'type' => 'message',
        'button_url' => $link,
        'button_text' => ''
    ];

    $payload = [
        'message' => [
            'token' => $deviceToken,
            'android' => [
                'priority' => 'HIGH'
            ],
            'data' => array_map(
                static fn($value) => (string)$value,
                $data
            )
        ]
    ];

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS => json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ),
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json'
        ],
        CURLOPT_TIMEOUT => 30
    ]);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (
        $response !== false
        && $httpCode >= 200
        && $httpCode < 300
    ) {
        return [
            'success' => true,
            'invalid_token' => false,
            'response' => json_decode($response, true)
        ];
    }

    $lowerResponse = strtolower((string)$response);

    $invalidToken =
        strpos($lowerResponse, 'unregistered') !== false
        || strpos($lowerResponse, 'registration-token-not-registered') !== false
        || strpos($lowerResponse, 'invalid_argument') !== false;

    return [
        'success' => false,
        'invalid_token' => $invalidToken,
        'error' => $response !== false ? $response : $curlError,
        'http_code' => $httpCode
    ];
}

/* =========================================================
   FIRESTORE SERVICE ACCOUNT
   Existing chat Firestore project: pjmc-live-chat
========================================================= */
function findMessagingServiceAccount(): array
{
    $root = dirname(__DIR__);

    $candidates = [
        // Common PJMC names / locations
        $root . '/firebase/firebase-service-account.json',
        $root . '/firebase/firebase_service_account.json',
        $root . '/firebase/firebase-service-account-key.json',
        $root . '/firebase/firebase_service_account_key.json',
        $root . '/firebase/service-account.json',
        $root . '/firebase/service_account.json',

        $root . '/private/firebase-service-account.json',
        $root . '/private/firebase_service_account.json',
        $root . '/private/firebase-service-account-key.json',
        $root . '/private/firebase_service_account_key.json',

        $root . '/firebase/private/firebase-service-account.json',
        $root . '/firebase/private/firebase_service_account.json',

        $root . '/firebase-service-account.json',
        $root . '/firebase_service_account.json',
        $root . '/service-account.json',
        $root . '/service_account.json'
    ];

    foreach ($candidates as $path) {
        if (!is_file($path)) {
            continue;
        }

        $data = json_decode(
            (string)@file_get_contents($path),
            true
        );

        if (
            is_array($data)
            && !empty($data['client_email'])
            && !empty($data['private_key'])
        ) {
            return $data + [
                '_source_path' => $path,
                '_project_id' => (string)($data['project_id'] ?? '')
            ];
        }
    }

    throw new Exception('Firebase service-account JSON नहीं मिला.');
}

function getScopedAccessToken(
    array $service,
    string $scope
): string {
    $tokenUri =
        $service['token_uri']
        ?? 'https://oauth2.googleapis.com/token';

    $now = time();

    $header = base64UrlEncode(
        json_encode([
            'alg' => 'RS256',
            'typ' => 'JWT'
        ], JSON_UNESCAPED_SLASHES)
    );

    $claim = base64UrlEncode(
        json_encode([
            'iss' => $service['client_email'],
            'scope' => $scope,
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600
        ], JSON_UNESCAPED_SLASHES)
    );

    $unsigned = $header . '.' . $claim;
    $signature = '';

    if (!openssl_sign(
        $unsigned,
        $signature,
        $service['private_key'],
        OPENSSL_ALGO_SHA256
    )) {
        throw new Exception('Firebase JWT signing failed.');
    }

    $assertion = $unsigned . '.' . base64UrlEncode($signature);

    $ch = curl_init($tokenUri);

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $assertion
        ]),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/x-www-form-urlencoded'
        ],
        CURLOPT_TIMEOUT => 20
    ]);

    $raw = curl_exec($ch);
    $error = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (
        $raw === false
        || $code < 200
        || $code >= 300
    ) {
        throw new Exception(
            'Firebase OAuth failed for Firestore. HTTP ' .
            $code .
            ($error ? ' : ' . $error : '')
        );
    }

    $data = json_decode($raw, true);

    if (!is_array($data) || empty($data['access_token'])) {
        throw new Exception('Firestore OAuth response invalid.');
    }

    return $data['access_token'];
}

/* =========================================================
   FIRESTORE HELPERS
========================================================= */
function fs_string(string $value): array
{
    return [
        'stringValue' => $value
    ];
}

function fs_bool(bool $value): array
{
    return [
        'booleanValue' => $value
    ];
}

function fs_timestamp(string $value): array
{
    return [
        'timestampValue' => $value
    ];
}

function firestore_create(
    string $accessToken,
    string $collectionPath,
    array $fields
): array {
    $url =
        'https://firestore.googleapis.com/v1/projects/' .
        'pjmc-live-chat' .
        '/databases/(default)/documents/' .
        ltrim($collectionPath, '/');

    $payload = [
        'fields' => $fields
    ];

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS => json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ),
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json'
        ],
        CURLOPT_TIMEOUT => 20
    ]);

    $raw = curl_exec($ch);
    $error = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (
        $raw === false
        || $code < 200
        || $code >= 300
    ) {
        throw new Exception(
            'Firestore create failed. HTTP ' .
            $code .
            ($error ? ' : ' . $error : '') .
            ($raw ? ' | ' . substr($raw, 0, 500) : '')
        );
    }

    $data = json_decode($raw, true);

    if (!is_array($data)) {
        throw new Exception('Firestore response invalid.');
    }

    return $data;
}

function firestore_patch(
    string $accessToken,
    string $documentPath,
    array $fields
): void {
    $mask = [];

    foreach (array_keys($fields) as $field) {
        $mask[] =
            'updateMask.fieldPaths=' .
            rawurlencode($field);
    }

    $url =
        'https://firestore.googleapis.com/v1/projects/' .
        'pjmc-live-chat' .
        '/databases/(default)/documents/' .
        ltrim($documentPath, '/') .
        '?' .
        implode('&', $mask);

    $payload = [
        'fields' => $fields
    ];

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => 'PATCH',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS => json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ),
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json'
        ],
        CURLOPT_TIMEOUT => 20
    ]);

    $raw = curl_exec($ch);
    $error = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (
        $raw === false
        || $code < 200
        || $code >= 300
    ) {
        throw new Exception(
            'Firestore patch failed. HTTP ' .
            $code .
            ($error ? ' : ' . $error : '') .
            ($raw ? ' | ' . substr($raw, 0, 500) : '')
        );
    }
}

/* =========================================================
   EXECUTION
========================================================= */
try {
    $stage = 'firestore_auth';

    /* -------------------------------------------------------
       1. Separate Firestore credentials/project
    ------------------------------------------------------- */
    $service = findMessagingServiceAccount();

    $firestoreAccessToken = getScopedAccessToken(
        $service,
        'https://www.googleapis.com/auth/datastore'
    );

    /* -------------------------------------------------------
       2. Exact student message schema used by firebase_msg.php
    ------------------------------------------------------- */
    $createdAt = gmdate('Y-m-d\TH:i:s\Z');

    $fields = [
        'text' => fs_string($body),
        'type' => fs_string('text'),
        'senderUid' => fs_string($studentUid),
        'senderName' => fs_string($studentName),
        'senderRole' => fs_string('student'),
        'recipientUid' => fs_string('admin'),
        'recipientUids' => [
            'arrayValue' => [
                'values' => [
                    fs_string('admin')
                ]
            ]
        ],
        'createdAt' => fs_timestamp($createdAt),
        'delivered' => fs_bool(false),
        'seen' => fs_bool(false)
    ];

    if ($replyToId !== '') {
        $fields['replyToId'] = fs_string($replyToId);
        $fields['replyToSender'] = fs_string('PJMC Admin');
        $fields['replyToText'] = fs_string('Admin message');
    }

    /* -------------------------------------------------------
       3. Save message in:
          conversations/<cid>/messages
    ------------------------------------------------------- */
    $stage = 'firestore_create_message';

    $created = firestore_create(
        $firestoreAccessToken,
        'conversations/' . $cid . '/messages',
        $fields
    );

    $fullName = (string)($created['name'] ?? '');
    $messageId = basename($fullName);

    if ($messageId === '') {
        throw new Exception('Firestore ने message ID नहीं दी.');
    }

    /* -------------------------------------------------------
       4. Update conversation exactly for admin list ordering
    ------------------------------------------------------- */
    $stage = 'firestore_update_conversation';

    firestore_patch(
        $firestoreAccessToken,
        'conversations/' . $cid,
        [
            'conversationId' => fs_string($cid),
            'studentUid' => fs_string($studentUid),
            'studentId' => fs_string($studentId),
            'studentName' => fs_string($studentName),
            'updatedAt' => fs_timestamp($createdAt),
            'lastMessage' => fs_string(
                mb_substr($body, 0, 500, 'UTF-8')
            ),
            'lastSenderUid' => fs_string($studentUid),
            'lastSenderName' => fs_string($studentName)
        ]
    );

    /* -------------------------------------------------------
       5. Get all admin device tokens from existing DB schema
    ------------------------------------------------------- */
    $stage = 'load_admin_tokens';

    $adminQuery = $conn->query(
        "SELECT
            id,
            fcm_token
         FROM admins
         WHERE fcm_token IS NOT NULL
           AND TRIM(fcm_token) <> ''"
    );

    $adminRows = $adminQuery->fetchAll(PDO::FETCH_ASSOC);

    if (!is_array($adminRows)) {
        $adminRows = [];
    }

    $chatUrl =
        'https://shivamonline.gt.tc/firebase/firebase_admin_msg.php?cid=' .
        rawurlencode($cid);

    /* -------------------------------------------------------
       6. Send FCM using the EXISTING working notification config
          Project: pjmc-student
    ------------------------------------------------------- */
    $stage = 'admin_fcm_oauth';

    $fcmAccessToken = getFirebaseAccessToken(
        $firebaseClientEmail,
        $firebasePrivateKey
    );

    $sent = 0;
    $failed = 0;
    $invalidTokensRemoved = 0;
    $errors = [];

    $stage = 'admin_fcm_send';

    foreach ($adminRows as $adminRow) {
        $adminToken = trim((string)($adminRow['fcm_token'] ?? ''));

        if ($adminToken === '') {
            continue;
        }

        $push = sendFirebaseNotification(
            $fcmAccessToken,
            $firebaseProjectId,
            $adminToken,
            $studentName,
            $body,
            $chatUrl,
            $cid,
            $messageId
        );

        if (!empty($push['success'])) {
            $sent++;
            continue;
        }

        $failed++;

        $errors[] = [
            'adminId' => (int)($adminRow['id'] ?? 0),
            'httpCode' => (int)($push['http_code'] ?? 0),
            'error' => substr(
                (string)($push['error'] ?? 'Unknown FCM error'),
                0,
                1000
            )
        ];

        if (!empty($push['invalid_token'])) {
            $delete = $conn->prepare(
                'UPDATE admins
                 SET fcm_token = NULL
                 WHERE id = ?
                 LIMIT 1'
            );

            $delete->execute([
                (int)($adminRow['id'] ?? 0)
            ]);

            $invalidTokensRemoved++;
        }
    }

    // Firestore save is the actual reply operation. Admin FCM is
    // a secondary notification path and must NOT turn a saved reply
    // into a failed reply.
    out_json([
        'success' => true,
        'message' => $sent > 0
            ? 'Reply saved and admin notification sent.'
            : 'Reply saved. Admin notification was not delivered.',
        'messageId' => $messageId,
        'cid' => $cid,
        'adminPushSent' => $sent,
        'adminPushFailed' => $failed,
        'invalidTokensRemoved' => $invalidTokensRemoved,
        'adminTokenCount' => count($adminRows),
        'projectId' => $firebaseProjectId,
        'firestoreProjectId' => 'pjmc-live-chat',
        'firebaseSource' => basename((string)$fcmConfig['source']),
        'firestoreServiceAccountSource' => basename((string)($service['_source_path'] ?? '')),
        'firestoreServiceAccountProjectId' => (string)($service['_project_id'] ?? ''),
        'errors' => $errors
    ]);

} catch (Throwable $e) {
    error_log(
        'PJMC firebase_msg_reply.php: ' .
        $e->getMessage()
    );

    out_json([
        'success' => false,
        'message' => $e->getMessage(),
        'stage' => $stage ?? 'unknown'
    ], 500);
}
