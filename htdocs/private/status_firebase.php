<?php

declare(strict_types=1);

/*
=========================================================
PJMC STATUS FIREBASE ENGINE
Independent Firebase Project Connection

Project: pjmc-status
File: private/status_firebase.php
=========================================================
*/

if (
    isset($_SERVER['SCRIPT_FILENAME']) &&
    realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__
) {
    http_response_code(403);
    exit;
}

/*
=========================================================
CONFIGURATION
=========================================================
*/

const PJMC_STATUS_PROJECT_ID = 'pjmc-status';

const PJMC_STATUS_DATABASE_ID = '(default)';

const PJMC_STATUS_KEY_FILE =
    __DIR__ . '/status-service-account.json';

const PJMC_STATUS_DOCUMENT_ROOT =
    'projects/' .
    PJMC_STATUS_PROJECT_ID .
    '/databases/' .
    PJMC_STATUS_DATABASE_ID .
    '/documents';

const PJMC_STATUS_FIRESTORE_URL =
    'https://firestore.googleapis.com/v1/' .
    PJMC_STATUS_DOCUMENT_ROOT;

/*
=========================================================
SAFE ERROR
=========================================================
*/

class PjmcStatusFirebaseException extends RuntimeException
{
}

/*
=========================================================
JSON ENCODER
=========================================================
*/

function pjmcStatusFsJson($value): string
{
    return json_encode(
        $value,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_THROW_ON_ERROR
    );
}

/*
=========================================================
BASE64 URL
=========================================================
*/

function pjmcStatusFsBase64Url(string $value): string
{
    return rtrim(
        strtr(base64_encode($value), '+/', '-_'),
        '='
    );
}

/*
=========================================================
LOAD SERVICE ACCOUNT
=========================================================
*/

function pjmcStatusFsCredentials(): array
{
    static $credentials = null;

    if (is_array($credentials)) {
        return $credentials;
    }

    if (!is_readable(PJMC_STATUS_KEY_FILE)) {
        throw new PjmcStatusFirebaseException(
            'Status credential file missing.'
        );
    }

    $raw = file_get_contents(
        PJMC_STATUS_KEY_FILE
    );

    if ($raw === false) {
        throw new PjmcStatusFirebaseException(
            'Cannot read Status credential file.'
        );
    }

    try {
        $data = json_decode(
            $raw,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    } catch (Throwable $e) {
        throw new PjmcStatusFirebaseException(
            'Invalid Status credential JSON.'
        );
    }

    if (
        !is_array($data) ||
        ($data['type'] ?? '') !== 'service_account' ||
        ($data['project_id'] ?? '') !==
            PJMC_STATUS_PROJECT_ID ||
        empty($data['client_email']) ||
        empty($data['private_key'])
    ) {
        throw new PjmcStatusFirebaseException(
            'Invalid pjmc-status service account.'
        );
    }

    $credentials = $data;

    return $credentials;
}

/*
=========================================================
SECURE GOOGLE HTTP CONNECTION
=========================================================
*/

function pjmcStatusFsHttp(
    string $method,
    string $url,
    array $headers,
    ?string $body = null
): array {

    if (!function_exists('curl_init')) {
        throw new PjmcStatusFirebaseException(
            'PHP cURL extension unavailable.'
        );
    }

    $ch = curl_init($url);

    if ($ch === false) {
        throw new PjmcStatusFirebaseException(
            'Cannot initialize cURL.'
        );
    }

    curl_setopt_array($ch, [

        CURLOPT_CUSTOMREQUEST => $method,

        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_HTTPHEADER => $headers,

        CURLOPT_CONNECTTIMEOUT => 10,

        CURLOPT_TIMEOUT => 25,

        CURLOPT_FOLLOWLOCATION => false,

        CURLOPT_SSL_VERIFYPEER => true,

        CURLOPT_SSL_VERIFYHOST => 2

    ]);

    if ($body !== null) {

        curl_setopt(
            $ch,
            CURLOPT_POSTFIELDS,
            $body
        );
    }

    $raw = curl_exec($ch);

    $status = (int) curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

    $errno = curl_errno($ch);

    curl_close($ch);

    if ($raw === false || $errno !== 0) {

        throw new PjmcStatusFirebaseException(
            'Google connection failed (cURL ' .
            $errno .
            ').'
        );
    }

    if ($status < 200 || $status >= 300) {

        throw new PjmcStatusFirebaseException(
            'Google request failed (HTTP ' .
            $status .
            ').'
        );
    }

    if ($raw === '') {
        return [];
    }

    try {

        $data = json_decode(
            $raw,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

    } catch (Throwable $e) {

        throw new PjmcStatusFirebaseException(
            'Invalid Google JSON response.'
        );
    }

    if (!is_array($data)) {

        throw new PjmcStatusFirebaseException(
            'Invalid Google response.'
        );
    }

    return $data;
}

/*
=========================================================
GOOGLE OAUTH ACCESS TOKEN
=========================================================
*/

function pjmcStatusFsAccessToken(): string
{
    static $token = '';

    static $validUntil = 0;

    if (
        $token !== '' &&
        time() < $validUntil
    ) {
        return $token;
    }

    $credentials = pjmcStatusFsCredentials();

    if (!function_exists('openssl_sign')) {

        throw new PjmcStatusFirebaseException(
            'PHP OpenSSL extension unavailable.'
        );
    }

    $now = time();

    $header = pjmcStatusFsBase64Url(
        pjmcStatusFsJson([

            'alg' => 'RS256',

            'typ' => 'JWT'

        ])
    );

    $claims = pjmcStatusFsBase64Url(
        pjmcStatusFsJson([

            'iss' =>
                $credentials['client_email'],

            'scope' =>
                'https://www.googleapis.com/auth/datastore',

            'aud' =>
                'https://oauth2.googleapis.com/token',

            'iat' => $now,

            'exp' => $now + 3600

        ])
    );

    $unsignedJwt = $header . '.' . $claims;

    $signature = '';

    $signed = openssl_sign(

        $unsignedJwt,

        $signature,

        $credentials['private_key'],

        OPENSSL_ALGO_SHA256

    );

    if (!$signed) {

        throw new PjmcStatusFirebaseException(
            'Status service account signing failed.'
        );
    }

    $jwt =
        $unsignedJwt .
        '.' .
        pjmcStatusFsBase64Url($signature);

    $response = pjmcStatusFsHttp(

        'POST',

        'https://oauth2.googleapis.com/token',

        [

            'Content-Type: application/x-www-form-urlencoded',

            'Accept: application/json'

        ],

        http_build_query([

            'grant_type' =>
                'urn:ietf:params:oauth:grant-type:jwt-bearer',

            'assertion' => $jwt

        ])

    );

    if (empty($response['access_token'])) {

        throw new PjmcStatusFirebaseException(
            'Google access token missing.'
        );
    }

    $token = (string) $response['access_token'];

    $validUntil =
        time() +
        max(
            0,
            (int) ($response['expires_in'] ?? 3600) - 60
        );

    return $token;
}

/*
=========================================================
FIRESTORE REQUEST
=========================================================
*/

function pjmcStatusFsRequest(
    string $method,
    string $path,
    ?array $body = null
): array {

    $method = strtoupper($method);

    if (!in_array(
        $method,
        ['GET', 'POST', 'PATCH', 'DELETE'],
        true
    )) {

        throw new PjmcStatusFirebaseException(
            'Invalid Firestore request method.'
        );
    }

    if (
        $path === '' ||
        !in_array($path[0], ['/', ':'], true) ||
        strpos($path, '..') !== false ||
        strpos($path, '\\') !== false ||
        strpos($path, '#') !== false ||
        preg_match('/[\x00-\x20]/', $path)
    ) {

        throw new PjmcStatusFirebaseException(
            'Invalid Status Firestore path.'
        );
    }

    return pjmcStatusFsHttp(

        $method,

        PJMC_STATUS_FIRESTORE_URL . $path,

        [

            'Authorization: Bearer ' .
                pjmcStatusFsAccessToken(),

            'Content-Type: application/json',

            'Accept: application/json'

        ],

        $body === null
            ? null
            : pjmcStatusFsJson($body)

    );
}

/*
=========================================================
DOCUMENT NAME GENERATOR
=========================================================
*/

function pjmcStatusFsDocumentName(
    string $collection,
    string $documentId
): string {

    if (
        !preg_match(
            '/\Apjmc_status_[a-z0-9_]+\z/',
            $collection
        ) ||
        !preg_match(
            '/\A[a-zA-Z0-9_-]{1,200}\z/',
            $documentId
        )
    ) {

        throw new PjmcStatusFirebaseException(
            'Invalid Status document identity.'
        );
    }

    return PJMC_STATUS_DOCUMENT_ROOT .
        '/' .
        $collection .
        '/' .
        $documentId;
}

/*
=========================================================
FIRESTORE BATCH COMMIT
=========================================================
*/

function pjmcStatusFsCommit(array $writes): array
{
    if (
        empty($writes) ||
        count($writes) > 200
    ) {

        throw new PjmcStatusFirebaseException(
            'Use batches of 1 to 200 writes.'
        );
    }

    foreach ($writes as $write) {

        if (!is_array($write)) {

            throw new PjmcStatusFirebaseException(
                'Invalid Status write operation.'
            );
        }

        $operations = [];

        foreach (
            ['update', 'delete', 'verify', 'transform']
            as $operation
        ) {

            if (array_key_exists($operation, $write)) {
                $operations[] = $operation;
            }
        }

        if (count($operations) !== 1) {

            throw new PjmcStatusFirebaseException(
                'Invalid Status write operation.'
            );
        }

        $operation = $operations[0];

        $name = match ($operation) {

            'update' =>
                $write['update']['name'] ?? '',

            'transform' =>
                $write['transform']['document'] ?? '',

            'delete', 'verify' =>
                $write[$operation]

        };

        $prefix =
            PJMC_STATUS_DOCUMENT_ROOT .
            '/pjmc_status_';

        if (
            !is_string($name) ||
            !str_starts_with($name, $prefix)
        ) {

            throw new PjmcStatusFirebaseException(
                'Cross-project Firestore write blocked.'
            );
        }

        $relative = substr(
            $name,
            strlen(PJMC_STATUS_DOCUMENT_ROOT) + 1
        );

        if (!preg_match(
            '~\Apjmc_status_[a-z0-9_]+/[a-zA-Z0-9_-]{1,200}\z~',
            $relative
        )) {

            throw new PjmcStatusFirebaseException(
                'Invalid Status write document.'
            );
        }
    }

    return pjmcStatusFsRequest(

        'POST',

        ':commit',

        [

            'writes' => array_values($writes)

        ]

    );
}

/*
=========================================================
END OF PJMC STATUS FIREBASE ENGINE
=========================================================
*/