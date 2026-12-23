<?php
// PJMC Notification Firestore connector (server-side only).

function pjmcFsJson($value): string
{
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

function pjmcFsBase64Url(string $value): string
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function pjmcFsHttp(string $method, string $url, array $headers, ?string $body = null): array
{
    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException('Cannot initialize cURL.');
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
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $errno = curl_errno($ch);
    curl_close($ch);
    if ($raw === false || $errno !== 0) {
        throw new RuntimeException('Google connection failed (cURL ' . $errno . ').');
    }
    if ($status < 200 || $status >= 300) {
        throw new RuntimeException('Google request failed (HTTP ' . $status . ').');
    }
    $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data)) {
        throw new RuntimeException('Invalid Google response.');
    }
    return $data;
}

function pjmcFsAccessToken(): string
{
    static $token = '';
    static $validUntil = 0;
    if ($token !== '' && time() < $validUntil) {
        return $token;
    }
    // Change only this path if the secret is stored outside htdocs.
    $file = dirname(__DIR__, 2) . '/private/firebase-service-account.json';
    if (!is_readable($file)) {
        throw new RuntimeException('Firestore credential file missing.');
    }
    $key = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    if (($key['type'] ?? '') !== 'service_account' ||
        ($key['project_id'] ?? '') !== 'pjmc-live-chat' ||
        empty($key['client_email']) || empty($key['private_key'])) {
        throw new RuntimeException('Invalid pjmc-live-chat service account.');
    }
    $now = time();
    $jwt = pjmcFsBase64Url(pjmcFsJson(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' .
        pjmcFsBase64Url(pjmcFsJson([
            'iss' => $key['client_email'],
            'scope' => 'https://www.googleapis.com/auth/datastore',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600
        ]));
    $signature = '';
    if (!openssl_sign($jwt, $signature, $key['private_key'], OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('Service account signing failed.');
    }
    $data = pjmcFsHttp('POST', 'https://oauth2.googleapis.com/token', [
        'Content-Type: application/x-www-form-urlencoded',
        'Accept: application/json'
    ], http_build_query([
        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
        'assertion' => $jwt . '.' . pjmcFsBase64Url($signature)
    ]));
    if (empty($data['access_token'])) {
        throw new RuntimeException('Google access token missing.');
    }
    $token = (string)$data['access_token'];
    $validUntil = $now + max(0, (int)($data['expires_in'] ?? 3600) - 60);
    return $token;
}

function pjmcFsRequest(string $method, string $path, ?array $body = null): array
{
    return pjmcFsHttp($method,
        'https://firestore.googleapis.com/v1/projects/pjmc-live-chat/databases/(default)/documents' . $path,
        ['Authorization: Bearer ' . pjmcFsAccessToken(),
         'Content-Type: application/json', 'Accept: application/json'],
        $body === null ? null : pjmcFsJson($body));
}

function pjmcFsNotificationName(int $studentId, int $notificationId): string
{
    if ($studentId <= 0 || $notificationId <= 0) {
        throw new InvalidArgumentException('Invalid notification identity.');
    }
    return 'projects/pjmc-live-chat/databases/(default)/documents/' .
        'pjmc_notification_inboxes/student_' . $studentId . '/items/' . $notificationId;
}

function pjmcFsCommit(array $writes): array
{
    if (!$writes || count($writes) > 200) {
        throw new InvalidArgumentException('Use batches of 1 to 200 writes.');
    }
    return pjmcFsRequest('POST', ':commit', ['writes' => array_values($writes)]);
}

// Direct browser access performs a read-only test for a logged-in admin.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (empty($_SESSION['admin_id'])) {
        http_response_code(403);
        echo pjmcFsJson(['success' => false, 'message' => 'Admin login required.']);
        exit;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        http_response_code(405);
        echo pjmcFsJson(['success' => false, 'message' => 'GET required.']);
        exit;
    }
    $result = ['success' => false, 'project' => 'pjmc-live-chat', 'oauth' => false, 'firestore_read' => false];
    try {
        pjmcFsAccessToken();
        $result['oauth'] = true;
        pjmcFsRequest('GET', '/pjmc_notification_inboxes/student_0/items?pageSize=1');
        $result['firestore_read'] = true;
        $result['success'] = true;
        $result['message'] = 'Firestore read connection successful.';
    } catch (Throwable $e) {
        http_response_code(502);
        // Report only controlled errors; never expose credential or API bodies.
        $result['message'] = ($e instanceof RuntimeException)
    ? $e->getMessage()
    : 'Configuration or server error.';
    }
    echo pjmcFsJson($result);
    exit;
}
