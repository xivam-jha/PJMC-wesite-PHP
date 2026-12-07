<?php

if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['student_id']) || empty($_SESSION['student_id'])) {

    http_response_code(401);

    echo json_encode([
        'success' => false,
        'message' => 'Student login required'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

$student_id = (string) $_SESSION['student_id'];

$firebase_uid = 'student_' . $student_id;


$service_account_file =
    dirname(__DIR__) .
    '/private/firebase-service-account.json';


if (!file_exists($service_account_file)) {

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Firebase service account file not found'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}


$service_account_json =
    file_get_contents($service_account_file);


$service_account =
    json_decode(
        $service_account_json,
        true
    );


if (!is_array($service_account)) {

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Invalid Firebase service account JSON'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}


$service_account_email =
    $service_account['client_email'] ?? '';

$private_key =
    $service_account['private_key'] ?? '';


if (
    empty($service_account_email) ||
    empty($private_key)
) {

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Firebase credentials incomplete'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}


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


$now = time();


$header = [
    'alg' => 'RS256',
    'typ' => 'JWT'
];


$payload = [
    'iss' => $service_account_email,
    'sub' => $service_account_email,
    'aud' => 'https://identitytoolkit.googleapis.com/google.identity.identitytoolkit.v1.IdentityToolkit',
    'iat' => $now,
    'exp' => $now + 3600,
    'uid' => $firebase_uid
];


$encoded_header =
    base64url_encode(
        json_encode(
            $header,
            JSON_UNESCAPED_SLASHES
        )
    );


$encoded_payload =
    base64url_encode(
        json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES
        )
    );


$unsigned_token =
    $encoded_header . '.' . $encoded_payload;


$signature = '';


$sign_success =
    openssl_sign(
        $unsigned_token,
        $signature,
        $private_key,
        OPENSSL_ALGO_SHA256
    );


if (!$sign_success) {

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Unable to sign Firebase custom token'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}


$custom_token =
    $unsigned_token .
    '.' .
    base64url_encode($signature);


echo json_encode([

    'success' => true,

    'token' => $custom_token,

    'uid' => $firebase_uid,

    'student_id' => $student_id

], JSON_UNESCAPED_UNICODE);

exit;