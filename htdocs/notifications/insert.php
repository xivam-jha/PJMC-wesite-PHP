<?php

/* =========================================================
   PJMC NOTIFICATION SYSTEM
   WEB + NATIVE ANDROID SYNC
   FIREBASE PRIVATE CONFIGURATION
========================================================= */

error_reporting(E_ALL);
ini_set('display_errors', '0');

session_start();

if (empty($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/firebase_notification.php';

// Pilot activation: use only with the updated app and deployed timer files.
const PJMC_COUNTDOWN_SEND_ENABLED = true;
const PJMC_COUNTDOWN_SINGLE_STUDENT_TEST = true;

/* =========================================================
   REDIRECT FUNCTION
========================================================= */

function notificationRedirect($key, $message)
{
    $_SESSION[$key] = $message;

    header("Location: add.php");
    exit;
}

/* =========================================================
   FIREBASE PRIVATE KEY CONFIGURATION
========================================================= */

if (!defined('PJMC_INTERNAL_ACCESS')) {
    define('PJMC_INTERNAL_ACCESS', true);
}

$keyFile =
    __DIR__ . '/../../private/firebase_private.php';

try {

    if (!is_readable($keyFile)) {

        throw new RuntimeException(
            "Firebase private configuration missing."
        );
    }

    require_once $keyFile;

    if (
        !defined('PJMC_FIREBASE_PRIVATE_KEY') ||
        empty(PJMC_FIREBASE_PRIVATE_KEY)
    ) {

        throw new RuntimeException(
            "Firebase private key missing."
        );
    }

    $firebaseProjectId = "pjmc-student";

    $firebaseClientEmail =
        "firebase-adminsdk-fbsvc@pjmc-student.iam.gserviceaccount.com";

    $firebasePrivateKey = trim(
        str_replace(
            '\n',
            "\n",
            PJMC_FIREBASE_PRIVATE_KEY
        )
    );

    $firebaseTokenUri =
        "https://oauth2.googleapis.com/token";

} catch (Throwable $e) {

    error_log(
        "PJMC Firebase configuration error: "
        . $e->getMessage()
    );

    notificationRedirect(
        'error',
        'Firebase configuration error.'
    );
}

/* =========================================================
   ONLY POST REQUEST
========================================================= */

if (
    ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
) {
    header("Location: add.php");
    exit;
}

/* =========================================================
   SAME ORIGIN REQUEST SECURITY
========================================================= */

$requestSource =
    $_SERVER['HTTP_ORIGIN']
    ?? $_SERVER['HTTP_REFERER']
    ?? '';

$requestHost = strtolower(
    (string)($_SERVER['HTTP_HOST'] ?? '')
);

$expectedHost = strtolower(
    (string)parse_url(
        'https://' . $requestHost,
        PHP_URL_HOST
    )
);

$sourceHost = strtolower(
    (string)parse_url(
        $requestSource,
        PHP_URL_HOST
    )
);

$sourceScheme = strtolower(
    (string)parse_url(
        $requestSource,
        PHP_URL_SCHEME
    )
);

if (
    $expectedHost === '' ||
    $sourceHost !== $expectedHost ||
    $sourceScheme !== 'https'
) {

    notificationRedirect(
        'error',
        'Invalid notification request.'
    );
}

/* =========================================================
   BASE64 URL ENCODE
========================================================= */

function base64UrlEncode($data)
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

/* =========================================================
   GET FIREBASE ACCESS TOKEN
========================================================= */

function getFirebaseAccessToken(
    $clientEmail,
    $privateKey,
    $tokenUri
) {

    $now = time();

    $header = base64UrlEncode(
        json_encode([
            'alg' => 'RS256',
            'typ' => 'JWT'
        ])
    );

    $claim = base64UrlEncode(
        json_encode([

            'iss' => $clientEmail,

            'scope' =>
                'https://www.googleapis.com/auth/firebase.messaging',

            'aud' => $tokenUri,

            'iat' => $now,

            'exp' => $now + 3600
        ])
    );

    $unsignedJwt =
        $header . '.' . $claim;

    $privateKeyResource =
        openssl_pkey_get_private(
            $privateKey
        );

    if ($privateKeyResource === false) {

        throw new RuntimeException(
            "Invalid Firebase private key."
        );
    }

    $signature = '';

    $signed = openssl_sign(

        $unsignedJwt,

        $signature,

        $privateKeyResource,

        OPENSSL_ALGO_SHA256
    );

    if (!$signed) {

        throw new RuntimeException(
            "Firebase signature generation failed."
        );
    }

    $jwt =
        $unsignedJwt . '.' .
        base64UrlEncode($signature);

    $ch = curl_init($tokenUri);

    curl_setopt_array($ch, [

        CURLOPT_POST => true,

        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_POSTFIELDS => http_build_query([

            'grant_type' =>
                'urn:ietf:params:oauth:grant-type:jwt-bearer',

            'assertion' => $jwt
        ]),

        CURLOPT_HTTPHEADER => [

            'Content-Type: application/x-www-form-urlencoded'
        ],

        CURLOPT_CONNECTTIMEOUT => 10,

        CURLOPT_TIMEOUT => 25,

        CURLOPT_SSL_VERIFYPEER => true,

        CURLOPT_SSL_VERIFYHOST => 2
    ]);

    $response = curl_exec($ch);

    $httpCode = curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

    $curlError = curl_error($ch);

    curl_close($ch);

    if ($response === false) {

        throw new RuntimeException(
            "Firebase OAuth connection failed: "
            . $curlError
        );
    }

    $result = json_decode(
        $response,
        true
    );

    if (
        $httpCode !== 200 ||
        empty($result['access_token'])
    ) {

        throw new RuntimeException(
            "Firebase authentication failed. HTTP "
            . $httpCode
        );
    }

    return $result['access_token'];
}

/* =========================================================
   VALIDATE HTTPS URL
========================================================= */

function validNotificationUrl($url)
{
    if (!filter_var(
        $url,
        FILTER_VALIDATE_URL
    )) {
        return false;
    }

    $parts = parse_url($url);

    return

        strtolower(
            $parts['scheme'] ?? ''
        ) === 'https'

        && !empty($parts['host'])

        && !isset($parts['user'])

        && !isset($parts['pass']);
}

/* =========================================================
   BUILD ACTION BUTTON
========================================================= */

function buildNotificationAction(
    $text,
    $url,
    $label
) {

    $text = trim((string)$text);

    $url = trim((string)$url);

    if (
        $text === '' &&
        $url === ''
    ) {
        return null;
    }

    if (
        $text === '' ||
        $url === ''
    ) {

        throw new InvalidArgumentException(

            $label .
            ": Button Text और URL दोनों जरूरी हैं।"
        );
    }

    $length = function_exists('mb_strlen')

        ? mb_strlen($text, 'UTF-8')

        : strlen($text);

    if ($length > 40) {

        throw new InvalidArgumentException(

            $label .
            ": Button Text अधिकतम 40 characters होना चाहिए।"
        );
    }

    if (!validNotificationUrl($url)) {

        throw new InvalidArgumentException(

            $label .
            ": केवल valid HTTPS URL इस्तेमाल करें।"
        );
    }

    return [

        'text' => $text,

        'url' => $url
    ];
}

/* =========================================================
   SMART COUNTDOWN — PART 1D
========================================================= */

function pjmcInsertTimerFromPost(array $post): ?array
{
    $enabled = $post['timer_enabled'] ?? '0';
    if ($enabled === '0' || $enabled === 0 || $enabled === false) return null;
    if ($enabled !== '1' && $enabled !== 1 && $enabled !== true) {
        throw new InvalidArgumentException('Invalid timer option.');
    }
    if (!PJMC_COUNTDOWN_SEND_ENABLED) {
        throw new InvalidArgumentException('Countdown sending is not enabled yet.');
    }
    require_once __DIR__ . '/notification_timer_helper.php';
    $read = static function (string $key, string $default = '') use ($post): string {
        $value = $post[$key] ?? $default;
        if (!is_string($value)) throw new InvalidArgumentException('Invalid timer field.');
        return trim($value);
    };
    $timer = pjmcTimerNormalize([
        'version' => 1,
        'enabled' => true,
        'end_at' => pjmcTimerIstTimestamp($read('timer_date'), $read('timer_time')),
        'text_color' => $read('timer_text_color', '#FFFFFF'),
        'background_color' => $read('timer_background', '#DC2626'),
        'completion' => [
            'title' => $read('timer_final_title'),
            'message' => $read('timer_final_message'),
            'text' => $read('timer_final_text'),
            'url' => $read('timer_final_url'),
            'text_color' => $read('timer_final_text_color', '#FFFFFF'),
            'background_color' => $read('timer_final_background', '#15803D'),
            'sound' => pjmcTimerBool($post['timer_final_sound'] ?? false)
        ]
    ]);
    if ($timer === null) throw new InvalidArgumentException('Invalid timer configuration.');
    $parts = parse_url($timer['completion']['url']);
    if (strtolower($parts['host'] ?? '') !== 'shivamonline.gt.tc' ||
        (isset($parts['port']) && (int)$parts['port'] !== 443)) {
        throw new InvalidArgumentException('Enter a PJMC HTTPS page URL.');
    }
    $now = time();
    pjmcTimerValidateWindow($timer, $now, $now + 432000);
    return $timer;
}

function pjmcInsertCheckLinkCapacity(PDO $conn, string $link): void
{
    $q = $conn->prepare("SELECT CHARACTER_MAXIMUM_LENGTH AS chars,
        CHARACTER_OCTET_LENGTH AS bytes FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $q->execute(['notifications', 'link']);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    $q->closeCursor();
    $chars = preg_match_all('/./us', $link);
    if (!$row || $chars === false || (int)$row['chars'] < $chars ||
        (int)$row['bytes'] < strlen($link)) {
        throw new InvalidArgumentException('Notification link column capacity must be increased before timer sending.');
    }
}

// Read the persisted lifetime in the creation transaction before commit.
function pjmcInsertTimerTimes(PDO $conn, array $ids, array $timer): array
{
    $result = [];
    $ids = array_values(array_unique(array_map('intval', $ids)));
    foreach (array_chunk($ids, 100) as $batch) {
        $marks = implode(',', array_fill(0, count($batch), '?'));
        $q = $conn->prepare("SELECT id, UNIX_TIMESTAMP(created_at) AS created_unix,
            UNIX_TIMESTAMP(LEAST(COALESCE(expires_at, DATE_ADD(created_at, INTERVAL 5 DAY)),
            DATE_ADD(created_at, INTERVAL 5 DAY))) AS expires_unix
            FROM notifications WHERE id IN ($marks)");
        $q->execute($batch);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $created = (int)$row['created_unix'];
            $expires = (int)$row['expires_unix'];
            pjmcTimerValidateWindow($timer, $created, $expires);
            $result[(int)$row['id']] = ['created_unix' => $created, 'expires_unix' => $expires];
        }
        $q->closeCursor();
    }
    if (!$ids || count($result) !== count($ids)) {
        throw new RuntimeException('Timer notification lifetime could not be verified.');
    }
    return $result;
}

function pjmcInsertTimerPushData($id, $studentId, string $title, string $message,
    string $icon, string $link, string $imageUrl, array $timing): array
{
    $data = [
        'event' => 'notification_upsert', 'type' => 'admin_notification',
        'notification_id' => (string)$id, 'student_id' => (string)$studentId,
        'revision' => '1', 'title' => $title, 'message' => $message,
        'icon' => $icon, 'link' => $link, 'image_url' => $imageUrl,
        'created_unix' => (string)$timing['created_unix'],
        'expires_unix' => (string)$timing['expires_unix']
    ];
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    // Leave room below FCM's 4 KB limit. Never silently drop the timer or image.
    if (strlen($json) > 3200) {
        throw new InvalidArgumentException('Timer notification is too large. Shorten the message or links.');
    }
    return $data;
}

/* =========================================================
   SEND FIREBASE NOTIFICATION
========================================================= */

function sendFirebaseNotification(

    $accessToken,
    $projectId,
    $deviceToken,
    $notificationId,
    $studentId,
    $title,
    $message,
    $icon,
    $link,
    $imageUrl,
    ?array $timerTiming = null

) {

    $url =

        "https://fcm.googleapis.com/v1/projects/"

        . rawurlencode($projectId)

        . "/messages:send";

    /* =====================================================
       DATA ONLY FCM MESSAGE

       Existing Android Notification UI compatible.
       Native Notification Sync ready.
    ===================================================== */

    $payload = [

        'message' => [

            'token' => $deviceToken,

            'android' => [

                'priority' => 'HIGH',

                'ttl' => '432000s'
            ],

            'data' => [

                'event' =>
                    'notification_upsert',

                'type' =>
                    'admin_notification',

                'notification_id' =>
                    (string)$notificationId,

                'student_id' =>
                    (string)$studentId,

                'title' =>
                    (string)$title,

                'message' =>
                    (string)$message,

                'icon' =>
                    (string)$icon,

                'link' =>
                    (string)$link,

                'image_url' =>
                    (string)$imageUrl
            ]
        ]
    ];

    if ($timerTiming !== null) {
        $remaining = (int)$timerTiming['expires_unix'] - time();
        if ($remaining <= 0) return ['success' => false, 'invalid_token' => false, 'error' => 'Notification expired.'];
        $payload['message']['android']['ttl'] = min(432000, $remaining) . 's';
        $payload['message']['data'] = pjmcInsertTimerPushData(
            $notificationId, $studentId, (string)$title, (string)$message,
            (string)$icon, (string)$link, (string)$imageUrl, $timerTiming
        );
    }

    $jsonPayload = json_encode(

        $payload,

        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    if ($jsonPayload === false) {

        return [

            'success' => false,

            'invalid_token' => false,

            'error' => 'JSON encoding failed.'
        ];
    }

    $ch = curl_init($url);

    curl_setopt_array($ch, [

        CURLOPT_POST => true,

        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_POSTFIELDS => $jsonPayload,

        CURLOPT_HTTPHEADER => [

            'Authorization: Bearer ' . $accessToken,

            'Content-Type: application/json'
        ],

        CURLOPT_CONNECTTIMEOUT => 10,

        CURLOPT_TIMEOUT => 25,

        CURLOPT_SSL_VERIFYPEER => true,

        CURLOPT_SSL_VERIFYHOST => 2
    ]);

    $response = curl_exec($ch);

    $httpCode = curl_getinfo(

        $ch,

        CURLINFO_HTTP_CODE
    );

    $curlError = curl_error($ch);

    curl_close($ch);

    if ($response === false) {

        return [

            'success' => false,

            'invalid_token' => false,

            'error' => $curlError
        ];
    }

    $result = json_decode(

        $response,

        true
    );

    /* =====================================================
       SUCCESS
    ===================================================== */

    if (
        $httpCode >= 200 &&
        $httpCode < 300
    ) {

        return [

            'success' => true,

            'invalid_token' => false
        ];
    }

    /* =====================================================
       CHECK CONFIRMED INVALID TOKEN
    ===================================================== */

    $invalidToken = false;

    foreach (

        ($result['error']['details'] ?? [])

        as $detail

    ) {

        if (

            ($detail['errorCode'] ?? '')

            === 'UNREGISTERED'

        ) {

            $invalidToken = true;

            break;
        }
    }

    return [

        'success' => false,

        'invalid_token' => $invalidToken,

        'error' => $response,

        'http_code' => $httpCode
    ];
}

/* =========================================================
   FIRESTORE NEW NOTIFICATION — DURABLE OUTBOX
   MySQL is the creation source; Firestore mirrors recipient inboxes.
   The first write is create-only: never reset an existing read state.
========================================================= */

function pjmcNewNotificationFields(array $row, array $actions, $mainButton): array
{
    $timestamp = static function ($seconds): array {
        if ($seconds === null || (int)$seconds <= 0) {
            throw new RuntimeException('Invalid notification timestamp.');
        }
        return ['timestampValue' => gmdate('Y-m-d\TH:i:s\Z', (int)$seconds)];
    };
    $text = static function ($value): array {
        return ['stringValue' => (string)($value ?? '')];
    };
    $actionValue = static function (array $action) use ($text): array {
        return ['mapValue' => ['fields' => [
            'text' => $text($action['text']),
            'url' => $text($action['url'])
        ]]];
    };
    $fields = [
        'id' => ['integerValue' => (string)$row['id']],
        'title' => $text($row['title']),
        'titleHi' => $text($row['title_hi']),
        'message' => $text($row['message']),
        'messageHi' => $text($row['message_hi']),
        'type' => $text($row['type'] ?: 'general'),
        'icon' => $text($row['icon'] ?: 'fa-bell'),
        'imageUrl' => $text($row['image_url']),
        'actions' => ['arrayValue' => ['values' => array_map($actionValue, $actions)]],
        'mainButton' => $mainButton === null
            ? ['nullValue' => null] : $actionValue($mainButton),
        'isRead' => ['booleanValue' => false],
        'readAt' => ['nullValue' => null],
        'createdAt' => $timestamp($row['created_unix']),
        'updatedAt' => $timestamp($row['updated_unix']),
        'expiresAt' => $timestamp($row['expires_unix'])
    ];
    $linkData = json_decode((string)($row['link'] ?? ''), true);
    if (is_array($linkData) && isset($linkData['timer'])) {
        require_once __DIR__ . '/notification_timer_helper.php';
        $timer = pjmcTimerFromLink((string)$row['link']);
        if ($timer !== null) {
            pjmcTimerValidateWindow($timer, (int)$row['created_unix'], (int)$row['expires_unix'], true);
            $fields['timer'] = pjmcTimerFirestoreValue($timer);
        }
    }
    return $fields;
}

/* Queue recipient records in the SAME MySQL transaction as creation. */
function pjmcQueueNewNotification(PDO $conn, array $recipients): void
{
    $queue = $conn->prepare("INSERT INTO notification_firestore_outbox
        (notification_id, student_id, operation, revision, applied_revision)
        VALUES (?, ?, 'upsert', 1, 0)");
    foreach ($recipients as $studentId => $notificationId) {
        if ((int)$studentId <= 0 || (int)$notificationId <= 0) {
            throw new RuntimeException('Invalid notification recipient.');
        }
        $queue->execute([(int)$notificationId, (int)$studentId]);
    }
}

/* Initial best-effort delivery. A future retry worker must reconcile existing
   documents without overwriting isRead/readAt. Failed or skipped rows stay queued. */
function pjmcPublishNewNotification(PDO $conn, array $recipients, array $actions, $mainButton): array
{
    $synced = 0;
    $total = count($recipients);
    $started = microtime(true);
    $read = $conn->prepare("SELECT id, title, title_hi, message, message_hi,
        type, icon, image_url, link,
        UNIX_TIMESTAMP(created_at) AS created_unix,
        UNIX_TIMESTAMP(COALESCE(updated_at, created_at)) AS updated_unix,
        UNIX_TIMESTAMP(LEAST(COALESCE(expires_at, DATE_ADD(created_at, INTERVAL 5 DAY)),
            DATE_ADD(created_at, INTERVAL 5 DAY))) AS expires_unix
        FROM notifications WHERE id = ? AND deleted_at IS NULL");
    $lock = $conn->prepare("SELECT operation, revision, applied_revision
        FROM notification_firestore_outbox
        WHERE notification_id = ? AND student_id = ? FOR UPDATE");
    $done = $conn->prepare("UPDATE notification_firestore_outbox
        SET applied_revision = 1, attempts = attempts + 1,
            last_error = NULL, synced_at = NOW()
        WHERE notification_id = ? AND student_id = ? AND revision = 1
          AND operation = 'upsert' AND applied_revision = 0");
    $failed = $conn->prepare("UPDATE notification_firestore_outbox
        SET attempts = attempts + 1, last_error = ?
        WHERE notification_id = ? AND student_id = ? AND revision = 1
          AND operation = 'upsert' AND applied_revision = 0");
    $fieldsById = [];
    foreach (array_chunk($recipients, 50, true) as $batch) {
        // Avoid unlimited Firestore work in an InfinityFree web request.
        // A single network call may still take longer than this soft budget.
        if (microtime(true) - $started > 12) break;
        $writes = [];
        $pending = [];
        try {
            $conn->beginTransaction();
            foreach ($batch as $studentId => $notificationId) {
                $studentId = (int)$studentId;
                $notificationId = (int)$notificationId;
                $lock->execute([$notificationId, $studentId]);
                $queued = $lock->fetch(PDO::FETCH_ASSOC);
                $lock->closeCursor();
                if (!$queued || $queued['operation'] !== 'upsert' ||
                    (int)$queued['revision'] !== 1 || (int)$queued['applied_revision'] !== 0) {
                    continue;
                }
                $pending[] = [$notificationId, $studentId];
                if (!isset($fieldsById[$notificationId])) {
                    $read->execute([$notificationId]);
                    $row = $read->fetch(PDO::FETCH_ASSOC);
                    $read->closeCursor();
                    if (!$row || (int)$row['expires_unix'] <= time()) {
                        throw new RuntimeException('Notification no longer active.');
                    }
                    $fieldsById[$notificationId] = pjmcNewNotificationFields($row, $actions, $mainButton);
                }
                $writes[] = [
                    'update' => [
                        'name' => pjmcFsNotificationName($studentId, $notificationId),
                        'fields' => $fieldsById[$notificationId]
                    ],
                    'currentDocument' => ['exists' => false]
                ];
            }
            if ($writes) {
                pjmcFsCommit($writes);
                foreach ($pending as $pair) $done->execute($pair);
            }
            $conn->commit();
            $synced += count($writes);
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            error_log('PJMC Firestore initial publish: ' . $e->getMessage());
            // No automatic repeated write: a timeout may mean Firestore already committed.
            foreach ($pending as $pair) {
                try {
                    $failed->execute(['Initial publish unconfirmed; reconcile before retry.', $pair[0], $pair[1]]);
                } catch (Throwable $ignored) {
                    error_log('PJMC outbox failure status could not be recorded.');
                }
            }
            break;
        }
    }
    return ['synced' => $synced, 'pending' => $total - $synced];
}

/* =========================================================
   MAIN NOTIFICATION PROCESS
========================================================= */

$uploadedFilePath = null;

$databaseSaved = false;

try {

    $conn->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    /* =====================================================
       GET FORM DATA
    ===================================================== */

    $sendType = trim(
        (string)($_POST['send_type'] ?? '')
    );

    $title = trim(
        (string)($_POST['title'] ?? '')
    );

    $message = trim(
        (string)($_POST['message'] ?? '')
    );

    $icon = trim(
        (string)($_POST['icon'] ?? 'fa-bell')
    );

    if ($icon === '') {
        $icon = 'fa-bell';
    }

    /* =====================================================
       VALIDATION
    ===================================================== */

    if (!in_array(

        $sendType,

        ['all', 'class', 'student'],

        true

    )) {

        throw new InvalidArgumentException(
            "Invalid notification type."
        );
    }

    if ($title === '') {

        throw new InvalidArgumentException(
            "Notification title जरूरी है।"
        );
    }

    if ($message === '') {

        throw new InvalidArgumentException(
            "Notification message जरूरी है।"
        );
    }

    if (preg_match_all('/./us', $title) > 150 || preg_match_all('/./us', $message) > 1000) {
        throw new InvalidArgumentException('Title maximum 150 and message maximum 1000 characters.');
    }
    if (!preg_match('/^fa-[a-z0-9-]{1,60}$/D', $icon)) {
        $icon = 'fa-bell';
    }

    /* =====================================================
       SELECTED CLASSES
    ===================================================== */

    $classes = [];

    if ($sendType === 'class') {

        foreach (

            (array)($_POST['class'] ?? [])

            as $class

        ) {

            $class = trim((string)$class);

            if (

                $class !== '' &&

                strpos($class, ',') === false

            ) {

                $classes[] = $class;
            }
        }

        $classes = array_values(

            array_unique($classes)
        );

        if (empty($classes)) {

            throw new InvalidArgumentException(
                "Please select at least one class."
            );
        }
    }

    /* =====================================================
       SELECTED STUDENTS
    ===================================================== */

    $studentIds = [];

    if ($sendType === 'student') {

        $studentIds = array_values(

            array_unique(

                array_filter(

                    array_map(

                        'intval',

                        (array)($_POST['student_id'] ?? [])

                    ),

                    function ($id) {

                        return $id > 0;
                    }
                )
            )
        );

        if (empty($studentIds)) {

            throw new InvalidArgumentException(
                "Please select at least one student."
            );
        }
    }

    /* =====================================================
       THREE ACTION LINKS
    ===================================================== */

    $actions = [];

    for ($i = 1; $i <= 3; $i++) {

        $action = buildNotificationAction(

            $_POST["link{$i}_text"] ?? '',

            $_POST["link{$i}_url"] ?? '',

            "Action " . $i
        );

        if ($action !== null) {

            $actions[] = $action;
        }
    }

    /* =====================================================
       MAIN BUTTON
    ===================================================== */

    $mainButton = buildNotificationAction(

        $_POST['main_button_text'] ?? '',

        $_POST['main_button_url'] ?? '',

        'Main Button'
    );

    $timer = pjmcInsertTimerFromPost($_POST);
    if ($timer !== null && PJMC_COUNTDOWN_SINGLE_STUDENT_TEST &&
        ($sendType !== 'student' || count($studentIds) !== 1)) {
        throw new InvalidArgumentException('Countdown test: select exactly one student.');
    }
    $timerTimes = [];

    $link = '';

    if (

        !empty($actions) ||

        $mainButton !== null ||
        $timer !== null

    ) {

        $linkData = [

            'version' => 1,

            'actions' => $actions,

            'main_button' => $mainButton

        ];
        if ($timer !== null) $linkData = pjmcTimerAttach($linkData, $timer);
        $link = json_encode($linkData, JSON_UNESCAPED_UNICODE |
           JSON_UNESCAPED_SLASHES |
           JSON_INVALID_UTF8_SUBSTITUTE);

        if ($link === false) {

            throw new RuntimeException(
                "Notification link encoding failed."
            );
        }
    }

    /* =====================================================
       FIND TARGET STUDENTS
    ===================================================== */

    if ($sendType === 'all') {

        $stmt = $conn->query("

            SELECT

                id,

                fcm_token

            FROM students

        ");

    } elseif ($sendType === 'class') {

        $placeholders = implode(

            ',',

            array_fill(

                0,

                count($classes),

                '?'
            )
        );

        $stmt = $conn->prepare("

            SELECT

                id,

                fcm_token

            FROM students

            WHERE class IN ($placeholders)

        ");

        $stmt->execute($classes);

    } else {

        $placeholders = implode(

            ',',

            array_fill(

                0,

                count($studentIds),

                '?'
            )
        );

        $stmt = $conn->prepare("

            SELECT

                id,

                fcm_token

            FROM students

            WHERE id IN ($placeholders)

        ");

        $stmt->execute($studentIds);
    }

    $students = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    if (

        $sendType === 'student' &&

        count($students) !== count($studentIds)

    ) {

        throw new InvalidArgumentException(
            "One or more selected students not found."
        );
    }

    if (!$students) {
        throw new InvalidArgumentException('No eligible students found.');
    }

    /* =====================================================
       NOTIFICATION IMAGE UPLOAD
    ===================================================== */

    $imageUrl = '';

    $uploadField = null;

    foreach (

        ['notification_photo', 'notification_image']

        as $field

    ) {

        if (

            isset($_FILES[$field]['error']) &&

            $_FILES[$field]['error']
                !== UPLOAD_ERR_NO_FILE

        ) {

            $uploadField = $field;

            break;
        }
    }

    if ($uploadField !== null) {

        $file = $_FILES[$uploadField];

        if (
            $file['error'] !== UPLOAD_ERR_OK
        ) {

            throw new InvalidArgumentException(
                "Notification photo upload failed."
            );
        }

        if (

            $file['size'] <= 0 ||

            $file['size'] > 5 * 1024 * 1024

        ) {

            throw new InvalidArgumentException(
                "Photo अधिकतम 5 MB की हो सकती है।"
            );
        }

        $imageInfo = @getimagesize(
            $file['tmp_name']
        );

        if ($imageInfo === false) {

            throw new InvalidArgumentException(
                "Invalid notification image."
            );
        }

        $allowedMimes = [

            'image/jpeg' => 'jpg',

            'image/png' => 'png',

            'image/webp' => 'webp'
        ];

        $mimeType =
            $imageInfo['mime'] ?? '';

        if (!isset(
            $allowedMimes[$mimeType]
        )) {

            throw new InvalidArgumentException(
                "Only JPG, PNG and WebP allowed."
            );
        }

        /* =================================================
           IMAGE DIRECTORY
        ================================================= */

        $uploadDir =

            dirname(__DIR__, 2)

            . '/uploads/notifications/';

        if (

            !is_dir($uploadDir) &&

            !mkdir(
                $uploadDir,
                0755,
                true
            )

        ) {

            throw new RuntimeException(
                "Notification image folder creation failed."
            );
        }

        if (!is_writable($uploadDir)) {

            throw new RuntimeException(
                "Notification image folder is not writable."
            );
        }

        $fileName =

            'notification_'

            . date('Ymd_His')

            . '_'

            . bin2hex(random_bytes(8))

            . '.'

            . $allowedMimes[$mimeType];

        $targetFile =

            $uploadDir . $fileName;

        if (!move_uploaded_file(

            $file['tmp_name'],

            $targetFile

        )) {

            throw new RuntimeException(
                "Notification image save failed."
            );
        }

        $uploadedFilePath = $targetFile;

        /* =================================================
           DYNAMIC WEBSITE IMAGE URL
        ================================================= */

        $imageUrl =

            'https://'

            . $expectedHost

            . '/uploads/notifications/'

            . rawurlencode($fileName);
    }

    /* =====================================================
       SAVE DATABASE NOTIFICATION
    ===================================================== */

    if ($timer !== null) {
        pjmcInsertCheckLinkCapacity($conn, $link);
        // Worst-case IDs and timestamps: reject oversized payload before any insert.
        pjmcInsertTimerPushData(PHP_INT_MAX, PHP_INT_MAX, $title, $message,
            $icon, $link, $imageUrl, ['created_unix' => 4102444800, 'expires_unix' => 4102444800]);
    }

    $conn->beginTransaction();

    $notificationIds = [];

    $commonNotificationId = 0;

    $insert = $conn->prepare("

        INSERT INTO notifications (

            student_id,

            class,

            title,

            message,

            icon,

            link,

            image_url

        )

        VALUES (?, ?, ?, ?, ?, ?, ?)

    ");

    /* =====================================================
       ALL STUDENTS NOTIFICATION
    ===================================================== */

    if ($sendType === 'all') {

        $insert->execute([

            null,

            null,

            $title,

            $message,

            $icon,

            $link,

            $imageUrl
        ]);

        $commonNotificationId =

            (int)$conn->lastInsertId();
    }

    /* =====================================================
       CLASS NOTIFICATION
    ===================================================== */

    elseif ($sendType === 'class') {

        $insert->execute([

            null,

            implode(',', $classes),

            $title,

            $message,

            $icon,

            $link,

            $imageUrl
        ]);

        $commonNotificationId =

            (int)$conn->lastInsertId();
    }

    /* =====================================================
       PERSONAL NOTIFICATION
    ===================================================== */

    else {

        foreach ($students as $student) {

            $studentId =
                (int)$student['id'];

            $insert->execute([

                $studentId,

                null,

                $title,

                $message,

                $icon,

                $link,

                $imageUrl
            ]);

            $notificationIds[$studentId] =

                (int)$conn->lastInsertId();
        }
    }

    // Build the exact recipient map, including students without FCM tokens.
    $firestoreRecipients = [];
    foreach ($students as $student) {
        $sid = (int)$student['id'];
        $firestoreRecipients[$sid] = $sendType === 'student'
            ? ($notificationIds[$sid] ?? 0) : $commonNotificationId;
    }
    if ($timer !== null) {
        $timerTimes = pjmcInsertTimerTimes($conn, array_values($firestoreRecipients), $timer);
    }
    pjmcQueueNewNotification($conn, $firestoreRecipients);

    $conn->commit();

    $databaseSaved = true;

    $firestoreStatus = ['synced' => 0, 'pending' => count($firestoreRecipients)];
    try {
        $firestoreStatus = pjmcPublishNewNotification(
            $conn, $firestoreRecipients, $actions, $mainButton
        );
    } catch (Throwable $firestoreError) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log('PJMC Firestore publish error: ' . $firestoreError->getMessage());
    }
    $firestoreSummary = ' | Firestore confirmed: ' . $firestoreStatus['synced']
        . ' | Firestore pending: ' . $firestoreStatus['pending'];

    /* =====================================================
       DATABASE SAVE SUCCESS
       FIREBASE PUSH NOTIFICATION
    ===================================================== */

    $fcmSuccess = 0;

    $fcmFailed = 0;

    $invalidTokens = 0;

    $studentsWithoutToken = 0;

    $pushStudents = [];

    foreach ($students as $student) {

        $token = trim(
            (string)($student['fcm_token'] ?? '')
        );

        if ($token === '') {

            $studentsWithoutToken++;

        } else {

            $pushStudents[] = $student;
        }
    }

    try {

        if (!empty($pushStudents)) {

            /* =============================================
               GENERATE ACCESS TOKEN
            ============================================= */

            $accessToken = getFirebaseAccessToken(

                $firebaseClientEmail,

                $firebasePrivateKey,

                $firebaseTokenUri
            );

            /* =============================================
               SEND STUDENT NOTIFICATIONS
            ============================================= */

            foreach (
                $pushStudents as $student
            ) {

                $studentId =

                    (int)$student['id'];

                $deviceToken = trim(

                    (string)$student['fcm_token']
                );

                /* =========================================
                   REAL DATABASE NOTIFICATION ID
                ========================================= */

                $notificationId =

                    $sendType === 'student'

                    ? ($notificationIds[$studentId] ?? 0)

                    : $commonNotificationId;

                if ($notificationId <= 0) {

                    $fcmFailed++;

                    continue;
                }

                /* =========================================
                   SEND FCM
                ========================================= */

                $result = sendFirebaseNotification(

                    $accessToken,

                    $firebaseProjectId,

                    $deviceToken,

                    $notificationId,

                    $studentId,

                    $title,

                    $message,

                    $icon,

                    $link,

                    $imageUrl,
                    $timerTimes[$notificationId] ?? null
                );

                if (!empty(
                    $result['success']
                )) {

                    $fcmSuccess++;

                } else {

                    $fcmFailed++;

                    /* =====================================
                       REMOVE CONFIRMED INVALID TOKEN
                    ===================================== */

                    if (!empty(
                        $result['invalid_token']
                    )) {

                        $clearToken =

                            $conn->prepare("

                                UPDATE students

                                SET fcm_token = NULL

                                WHERE id = ?

                                AND fcm_token = ?

                            ");

                        $clearToken->execute([

                            $studentId,

                            $deviceToken
                        ]);

                        $invalidTokens +=

                            $clearToken->rowCount();
                    }

                    error_log(

                        'PJMC FCM failed for student '

                        . $studentId

                        . ' HTTP: '

                        . ($result['http_code'] ?? 0)
                    );
                }
            }
        }

        /* =============================================
           SUCCESS MESSAGE
        ============================================= */

        $_SESSION['success'] =

            "Notification saved successfully."

            . " | FCM Accepted: "

            . $fcmSuccess

            . " | Failed: "

            . $fcmFailed

            . " | Without Token: "

            . $studentsWithoutToken

            . " | Invalid Tokens Removed: "

            . $invalidTokens
            . $firestoreSummary;

    } catch (Throwable $fcmError) {

        error_log(

            'PJMC Firebase Error: '

            . $fcmError->getMessage()
        );

        $_SESSION['success'] =

            "Notification Database में सेव हो गई, "

            . "लेकिन Firebase Push प्रक्रिया पूरी नहीं हुई।"

            . " | FCM Accepted: "

            . $fcmSuccess
            . $firestoreSummary;
    }

    /* =====================================================
       RETURN ADMIN PAGE
    ===================================================== */

    header("Location: add.php");

    exit;

} catch (Throwable $e) {

    /* =====================================================
       ERROR HANDLING
    ===================================================== */

    if ($conn->inTransaction()) {

        $conn->rollBack();
    }

    error_log(

        'PJMC Notification Insert Error: '

        . $e->getMessage()
    );

    if (!$databaseSaved && $uploadedFilePath !== null && is_file($uploadedFilePath)) {
        @unlink($uploadedFilePath);
    }
    if ($databaseSaved) {
        $_SESSION['success'] = 'Notification MySQL में सेव है। Sync या Push पूरा नहीं हुआ; दोबारा Send न करें।';
        header("Location: add.php");
        exit;
    }

    $_SESSION['error'] =

        $e instanceof InvalidArgumentException

        ? $e->getMessage()

        : "Notification save failed. Please check server configuration.";

    header("Location: add.php");

    exit;
}
