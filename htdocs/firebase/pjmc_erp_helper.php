<?php
/**
 * PJMC ERP -> Firestore announcement helper.
 *
 * Include this file from an already-authenticated ERP/admin PHP handler; do not
 * expose it as a standalone API. Uses the existing server-only service account
 * file at ../private/firebase-service-account.json and Google OAuth JWT flow.
 * It never emits or logs private-key/access-token data.
 */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string) $_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

if (!function_exists('pjmc_erp_base64url')) {
    function pjmc_erp_base64url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}

if (!function_exists('pjmc_erp_http_post')) {
    /** @return array{status:int,body:string} */
    function pjmc_erp_http_post(string $url, array $headers, string $body): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('Server पर cURL उपलब्ध नहीं है; ERP announcement publish नहीं हो सका।');
        }
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('HTTP client शुरू नहीं हुआ।');
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $body,
        ]);
        $response = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($response === false) {
            throw new RuntimeException('Google API से connection नहीं बन सका' . ($error !== '' ? ': ' . $error : '') . '।');
        }
        return ['status' => $status, 'body' => (string) $response];
    }
}

/**
 * Publish an announcement into the existing `announcements` collection.
 * Call only after the ERP handler has authenticated/authorized its operator.
 *
 * @param array{title:string,body:string,expiresHours?:int,pinned?:bool,createdByUid?:string} $payload
 * @param string $projectId Must be the exact project ID used by the live client app.
 * @return array{success:bool,documentId:string}
 */
if (!function_exists('pjmc_erp_publish_announcement')) {
    function pjmc_erp_publish_announcement(array $payload, string $projectId): array
    {
        if (!preg_match('/^[a-z][a-z0-9-]{4,28}[a-z0-9]$/', $projectId)) {
            throw new InvalidArgumentException('Firebase project ID सही नहीं है।');
        }
        $title = trim((string) ($payload['title'] ?? ''));
        $body = trim((string) ($payload['body'] ?? ''));
        $titleLength = function_exists('mb_strlen') ? mb_strlen($title, 'UTF-8') : strlen($title);
        $bodyLength = function_exists('mb_strlen') ? mb_strlen($body, 'UTF-8') : strlen($body);
        if ($title === '' || $titleLength > 160) {
            throw new InvalidArgumentException('Announcement title 1–160 characters का होना चाहिए।');
        }
        if ($body === '' || $bodyLength > 5000) {
            throw new InvalidArgumentException('Announcement message 1–5000 characters का होना चाहिए।');
        }
        $hours = (int) ($payload['expiresHours'] ?? 48);
        if ($hours < 1 || $hours > 720) {
            throw new InvalidArgumentException('expiresHours 1 से 720 के बीच रखें।');
        }
        if (!function_exists('openssl_sign')) {
            throw new RuntimeException('Server पर OpenSSL उपलब्ध नहीं है।');
        }

        $serviceAccountFile = dirname(__DIR__) . '/private/firebase-service-account.json';
        if (!is_file($serviceAccountFile) || !is_readable($serviceAccountFile)) {
            throw new RuntimeException('Firebase service-account file server पर नहीं मिली।');
        }
        $serviceAccountJson = file_get_contents($serviceAccountFile);
        $serviceAccount = is_string($serviceAccountJson) ? json_decode($serviceAccountJson, true) : null;
        if (!is_array($serviceAccount)) {
            throw new RuntimeException('Firebase service-account JSON पढ़ा नहीं जा सका।');
        }
        $email = (string) ($serviceAccount['client_email'] ?? '');
        $privateKey = (string) ($serviceAccount['private_key'] ?? '');
        if ($email === '' || $privateKey === '') {
            throw new RuntimeException('Firebase service-account credentials अधूरे हैं।');
        }
        // Guard against a common deployment error: writing to a project other than
        // the one the existing chat client uses. Cross-project use must be explicit.
        $serviceProjectId = (string) ($serviceAccount['project_id'] ?? '');
        if ($serviceProjectId !== '' && $serviceProjectId !== $projectId) {
            $allowedCrossProject = defined('PJMC_ERP_ALLOW_CROSS_PROJECT_SERVICE_ACCOUNT')
                && PJMC_ERP_ALLOW_CROSS_PROJECT_SERVICE_ACCOUNT === true;
            if (!$allowedCrossProject) {
                throw new RuntimeException('Service-account project और target project अलग हैं। पहले Firebase project mismatch verify करें; cross-project write के लिए server config में explicit approval आवश्यक है।');
            }
        }

        $now = time();
        $header = pjmc_erp_base64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_UNESCAPED_SLASHES));
        $claims = pjmc_erp_base64url(json_encode([
            'iss' => $email,
            'scope' => 'https://www.googleapis.com/auth/datastore',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_UNESCAPED_SLASHES));
        $unsigned = $header . '.' . $claims;
        $signature = '';
        if (!openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Google OAuth token sign नहीं हो सका।');
        }
        $assertion = $unsigned . '.' . pjmc_erp_base64url($signature);
        $oauth = pjmc_erp_http_post(
            'https://oauth2.googleapis.com/token',
            ['Content-Type: application/x-www-form-urlencoded'],
            http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ])
        );
        $oauthJson = json_decode($oauth['body'], true);
        $accessToken = is_array($oauthJson) ? (string) ($oauthJson['access_token'] ?? '') : '';
        if ($oauth['status'] < 200 || $oauth['status'] >= 300 || $accessToken === '') {
            throw new RuntimeException('Google OAuth token नहीं मिला। Credentials, server time और project permissions जाँचें।');
        }

        $documentId = 'erp_' . bin2hex(random_bytes(12));
        $created = gmdate('Y-m-d\TH:i:s\Z', $now);
        $expires = gmdate('Y-m-d\TH:i:s\Z', $now + ($hours * 3600));
        $doc = [
            'fields' => [
                'title' => ['stringValue' => $title],
                'body' => ['stringValue' => $body],
                'pinned' => ['booleanValue' => (bool) ($payload['pinned'] ?? false)],
                'active' => ['booleanValue' => true],
                'createdAt' => ['timestampValue' => $created],
                'expiresAt' => ['timestampValue' => $expires],
                'createdByUid' => ['stringValue' => substr(trim((string) ($payload['createdByUid'] ?? 'pjmc_erp')), 0, 128)],
                'source' => ['stringValue' => 'erp'],
            ],
        ];
        $url = 'https://firestore.googleapis.com/v1/projects/' . rawurlencode($projectId)
            . '/databases/(default)/documents/announcements?documentId=' . rawurlencode($documentId);
        $createdResponse = pjmc_erp_http_post($url, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $accessToken,
        ], json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if ($createdResponse['status'] < 200 || $createdResponse['status'] >= 300) {
            // Never include response/request headers or credentials in any exception.
            throw new RuntimeException('Firestore announcement write fail हुआ (HTTP ' . $createdResponse['status'] . '). Project ID, Firestore API और IAM permissions जाँचें।');
        }
        return ['success' => true, 'documentId' => $documentId];
    }
}
