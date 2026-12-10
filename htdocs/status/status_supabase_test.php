<?php

declare(strict_types=1);

/*
 * PJMC Status System
 * Part 18G.S2
 * Supabase Connection Test
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');


function pstResponse(
    array $data,
    int $status = 200
): void {

    http_response_code($status);

    echo json_encode(

        $data,

        JSON_PRETTY_PRINT
        | JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE

    );

    exit;
}


/* ADMIN AUTHENTICATION */

$adminId = filter_var(

    $_SESSION['admin_id'] ?? null,

    FILTER_VALIDATE_INT,

    [
        'options' => [
            'min_range' => 1
        ]
    ]

);

if ($adminId === false) {

    pstResponse([

        'success' => false,

        'message' => 'Admin login required.'

    ], 401);
}

session_write_close();

try {

    require_once __DIR__ . '/../../config.php';

    $stmt = $conn->prepare(
        'SELECT id FROM admins WHERE id = ? LIMIT 1'
    );

    $stmt->execute([$adminId]);

    if ($stmt->fetchColumn() === false) {

        pstResponse([
            'success' => false,
            'message' => 'Admin account unavailable.'
        ], 403);
    }

    $stmt->closeCursor();

} catch (Throwable $error) {

    pstResponse([
        'success' => false,
        'message' => 'Admin verification failed.'
    ], 503);
}


/* CONFIGURATION FILE */

$path = dirname(__DIR__, 2)
    . '/private/status_supabase_config.php';

if (!is_file($path)) {

    pstResponse([

        'success' => false,

        'error' => 'CONFIG_NOT_FOUND',

        'message' => 'Supabase configuration file not found.'

    ], 500);
}

define('PJMC_STATUS_SUPABASE_INTERNAL', true);

try {

    $config = require $path;

} catch (Throwable $error) {

    pstResponse([
        'success' => false,
        'error' => 'CONFIG_INVALID'
    ], 500);
}

if (!is_array($config)) {

    pstResponse([
        'success' => false,
        'error' => 'CONFIG_INVALID'
    ], 500);
}


/* CONFIGURATION VALIDATION */

$url = $config['project_url'] ?? '';

$publishable = $config['publishable_key'] ?? '';

$secret = $config['secret_key'] ?? '';

$bucket = $config['bucket'] ?? '';

if (

    !is_string($url)

    || !preg_match(
        '#\Ahttps://[a-z0-9]{20}\.supabase\.co/?\z#',
        $url
    )

) {

    pstResponse([

        'success' => false,

        'error' => 'INVALID_PROJECT_URL'

    ], 500);
}

$url = rtrim($url, '/');

if (

    !is_string($publishable)

    || !preg_match(
        '/\Asb_publishable_[A-Za-z0-9_-]+\z/',
        $publishable
    )

) {

    pstResponse([

        'success' => false,

        'error' => 'INVALID_PUBLISHABLE_KEY'

    ], 500);
}

if (

    !is_string($secret)

    || !preg_match(
        '/\Asb_secret_[A-Za-z0-9_-]+\z/',
        $secret
    )

) {

    pstResponse([

        'success' => false,

        'error' => 'INVALID_SECRET_KEY'

    ], 500);
}

if ($bucket !== 'pjmc-status-media') {

    pstResponse([

        'success' => false,

        'error' => 'INVALID_BUCKET_NAME'

    ], 500);
}


/* CURL AVAILABILITY */

if (!function_exists('curl_init')) {

    pstResponse([

        'success' => false,

        'error' => 'CURL_UNAVAILABLE'

    ], 500);
}


/* SUPABASE STORAGE CONNECTION */

$endpoint = $url

    . '/storage/v1/bucket/'

    . rawurlencode($bucket);

$curl = curl_init($endpoint);

if ($curl === false) {

    pstResponse([
        'success' => false,
        'error' => 'CURL_INIT_FAILED'
    ], 500);
}

curl_setopt_array(

    $curl,

    [

        CURLOPT_HTTPGET => true,

        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_FOLLOWLOCATION => false,

        CURLOPT_CONNECTTIMEOUT => 8,

        CURLOPT_TIMEOUT => 20,

        CURLOPT_SSL_VERIFYPEER => true,

        CURLOPT_SSL_VERIFYHOST => 2,

        CURLOPT_USERAGENT => 'PJMC-Status-Backend/1.0',

        CURLOPT_HTTPHEADER => [

            'apikey: ' . $secret,

            'Accept: application/json'

        ]

    ]

);

$response = curl_exec($curl);

$httpCode = (int)curl_getinfo(

    $curl,

    CURLINFO_HTTP_CODE

);

$curlError = curl_errno($curl);

curl_close($curl);


/* CONNECTION FAILURE */

if ($response === false || $curlError !== 0) {

    pstResponse([

        'success' => false,

        'error' => 'CONNECTION_FAILED',

        'curl_error_code' => $curlError,

        'http_code' => $httpCode

    ], 502);
}


/* AUTHENTICATION FAILURE */

if ($httpCode === 401 || $httpCode === 403) {

    pstResponse([

        'success' => false,

        'error' => 'SUPABASE_AUTH_FAILED',

        'http_code' => $httpCode,

        'message' => 'Check Project URL and Secret Key.'

    ], 502);
}


/* BUCKET NOT FOUND */

if ($httpCode === 404) {

    pstResponse([

        'success' => false,

        'error' => 'BUCKET_NOT_FOUND',

        'http_code' => $httpCode

    ], 502);
}


/* UNEXPECTED RESPONSE */

if ($httpCode !== 200) {

    pstResponse([

        'success' => false,

        'error' => 'SUPABASE_REQUEST_FAILED',

        'http_code' => $httpCode

    ], 502);
}

$data = json_decode($response, true);

if (

    !is_array($data)

    || ($data['id'] ?? '') !== $bucket

) {

    pstResponse([

        'success' => false,

        'error' => 'INVALID_BUCKET_RESPONSE'

    ], 502);
}


/* BUCKET SECURITY VERIFICATION */

$isPrivate = ($data['public'] ?? null) === false;

$sizeLimit = (int)($data['file_size_limit'] ?? 0);

$mimeTypes = $data['allowed_mime_types'] ?? [];

$mimeValid = is_array($mimeTypes)

    && count($mimeTypes) === 1

    && in_array('video/mp4', $mimeTypes, true);

$sizeValid = $sizeLimit >= 20000000

    && $sizeLimit <= 20971520;

$success = $isPrivate && $mimeValid && $sizeValid;


/* FINAL RESULT */

pstResponse([

    'success' => $success,

    'provider' => 'Supabase',

    'connection' => 'CONNECTED',

    'http_code' => $httpCode,

    'secret_key' => 'VERIFIED',

    'publishable_key_format' => 'VALID',

    'bucket' => $bucket,

    'private_bucket' => $isPrivate,

    'file_size_limit_bytes' => $sizeLimit,

    'file_size_limit_valid' => $sizeValid,

    'allowed_mime_types' => $mimeTypes,

    'mime_restriction_valid' => $mimeValid,

    'message' => $success

        ? 'Supabase Storage Connection Successful.'

        : 'Connected. Check bucket security settings.'

], $success ? 200 : 422);