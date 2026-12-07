
<?php

error_reporting(E_ALL);
ini_set('display_errors', '0');

session_start();

if (empty($_SESSION['admin_id'])) {
    http_response_code(403);
    exit('Admin Login Required');
}

header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store');

define('PJMC_INTERNAL_ACCESS', true);

require_once __DIR__ . '/../../private/firebase_private.php';

echo "PASS: Private file loaded.\n";

if (!defined('PJMC_FIREBASE_PRIVATE_KEY')) {
    exit("FAILED: Private key missing.");
}

$key = trim(PJMC_FIREBASE_PRIVATE_KEY);
$key = str_replace('\n', "\n", $key);

$privateKey = openssl_pkey_get_private($key);

if ($privateKey === false) {
    exit("FAILED: Invalid private key.");
}

echo "PASS: Private key format valid.\n";

function base64UrlEncode($data)
{
    return rtrim(
        strtr(base64_encode($data), '+/', '-_'),
        '='
    );
}

$clientEmail =
    'firebase-adminsdk-fbsvc@pjmc-student.iam.gserviceaccount.com';

$tokenUri = 'https://oauth2.googleapis.com/token';

$now = time();

$header = base64UrlEncode(json_encode([
    'alg' => 'RS256',
    'typ' => 'JWT'
]));

$claim = base64UrlEncode(json_encode([
    'iss' => $clientEmail,
    'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
    'aud' => $tokenUri,
    'iat' => $now,
    'exp' => $now + 3600
]));

$unsignedJwt = $header . '.' . $claim;

$signature = '';

if (!openssl_sign(
    $unsignedJwt,
    $signature,
    $privateKey,
    OPENSSL_ALGO_SHA256
)) {
    exit("FAILED: Signature generation failed.");
}

echo "PASS: Signature generated.\n";

$jwt = $unsignedJwt . '.' .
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

    CURLOPT_TIMEOUT => 25
]);

$response = curl_exec($ch);

$httpCode = curl_getinfo(
    $ch,
    CURLINFO_HTTP_CODE
);

curl_close($ch);

if ($response === false) {
    exit("FAILED: Google connection failed.");
}

echo "Google HTTP Status: " . $httpCode . "\n";

$result = json_decode($response, true);

if (
    $httpCode === 200 &&
    !empty($result['access_token'])
) {

    echo "PASS: Google authentication successful.\n";

    echo "PASS: Firebase access token generated.\n";

    echo "\nRESULT: FIREBASE AUTHENTICATION OK";

} else {

    echo "FAILED: Firebase authentication.\n";

    echo "Error: " .
        ($result['error'] ?? 'Unknown error');
}
