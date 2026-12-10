<?php

declare(strict_types=1);

/* PJMC Native Status System — Part 18G.S3
 * Private Supabase Video Storage Engine.
 * Deploy together with the updated controller and verifier.
 */
if (!defined('PJMC_STATUS_VIDEO_INTERNAL') || PJMC_STATUS_VIDEO_INTERNAL !== true) {
    http_response_code(403);
    exit;
}

const PJMC_VIDEO_MAX_BYTES = 20 * 1024 * 1024;
const PJMC_VIDEO_MAX_DURATION_MS = 60000;
const PJMC_VIDEO_UPLOAD_TTL = 7200;
const PJMC_VIDEO_READ_TTL = 300;

function pjmcVideoConfig(): array
{
    static $config = null;
    if ($config !== null) return $config;
    $path = dirname(__DIR__, 2) . '/private/status_supabase_config.php';
    if (!is_file($path)) throw new RuntimeException('Supabase configuration file is missing.');
    if (!defined('PJMC_STATUS_SUPABASE_INTERNAL')) {
        define('PJMC_STATUS_SUPABASE_INTERNAL', true);
    }
    $loaded = require $path;
    if (!is_array($loaded)) throw new RuntimeException('Invalid Supabase configuration.');
    $url = $loaded['project_url'] ?? null;
    $publishable = $loaded['publishable_key'] ?? null;
    $secret = $loaded['secret_key'] ?? null;
    $bucket = $loaded['bucket'] ?? null;
    if (!is_string($url) || !preg_match('#\Ahttps://[a-z0-9]{20}\.supabase\.co/?\z#', $url)
        || !is_string($publishable) || !preg_match('/\Asb_publishable_[A-Za-z0-9_-]+\z/', $publishable)
        || !is_string($secret) || !preg_match('/\Asb_secret_[A-Za-z0-9_-]+\z/', $secret)
        || $bucket !== 'pjmc-status-media') {
        throw new RuntimeException('Invalid Supabase storage credentials.');
    }
    $config = [
        'project_url' => rtrim($url, '/'),
        'publishable_key' => $publishable,
        'secret_key' => $secret,
        'bucket' => $bucket,
        'provider' => 'supabase'
    ];
    return $config;
}

function pjmcVideoValidateMetadata(
    array $input
): array {

    $size = filter_var(

        $input['size'] ?? null,

        FILTER_VALIDATE_INT,

        [
            'options' => [

                'min_range' => 1,

                'max_range' => PJMC_VIDEO_MAX_BYTES

            ]
        ]

    );

    if ($size === false) {

        throw new DomainException(
            'Video must be 20 MB or smaller.'
        );
    }

    $duration = filter_var(

        $input['duration_ms'] ?? null,

        FILTER_VALIDATE_INT,

        [
            'options' => [

                'min_range' => 1,

                'max_range' =>
                    PJMC_VIDEO_MAX_DURATION_MS

            ]
        ]

    );

    if ($duration === false) {

        throw new DomainException(
            'Video must be 60 seconds or shorter.'
        );
    }

    $mime = $input['mime'] ?? '';

    if ($mime !== 'video/mp4') {

        throw new DomainException(
            'Only MP4 videos are supported.'
        );
    }

    return [

        'size' => (int)$size,

        'duration_ms' => (int)$duration,

        'mime' => 'video/mp4'

    ];
}

function pjmcVideoNewKey(): string
{
    return 'status/videos/'

        . bin2hex(random_bytes(32))

        . '.mp4';
}

function pjmcVideoValidateKey(
    string $key
): string {

    if (!preg_match(

        '/\Astatus\/videos\/[a-f0-9]{64}\.mp4\z/',

        $key

    )) {

        throw new DomainException(
            'Invalid video storage identity.'
        );
    }

    return $key;
}

function pjmcVideoCanonicalPath(

    string $bucket,

    string $key

): string {

    $key = pjmcVideoValidateKey($key);

    $segments = explode('/', $key);

    $encoded = array_map(

        'rawurlencode',

        $segments

    );

    return '/'

        . rawurlencode($bucket)

        . '/'

        . implode('/', $encoded);
}

/* Provider API calls are server-only. Never return credentials or raw error bodies. */
function pjmcVideoSupabaseRequest(string $method, string $path, ?array $body = null, array $extraHeaders = []): array
{
    if (!in_array($method, ['GET', 'HEAD', 'POST', 'DELETE'], true)
        || strpos($path, '/object/') !== 0 || preg_match('/[\r\n]/', $path)) {
        throw new LogicException('Invalid storage API request.');
    }
    if (!function_exists('curl_init')) throw new RuntimeException('Storage connection is unavailable.');
    $config = pjmcVideoConfig();
    $headers = array_merge([
        'apikey: ' . $config['secret_key'],
        'Accept: application/json',
        'Accept-Encoding: identity'
    ], $extraHeaders);
    $responseHeaders = [];
    $responseBody = '';
    $ch = curl_init($config['project_url'] . '/storage/v1' . $path);
    if ($ch === false) throw new RuntimeException('Unable to initialize storage connection.');
    try {
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_NOBODY => $method === 'HEAD',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_USERAGENT => 'PJMC-Status-Backend/1.0',
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders): int {
                if (strpos($line, 'HTTP/') === 0) {
                    $responseHeaders = [];
                } elseif (strpos($line, ':') !== false) {
                    [$name, $value] = explode(':', $line, 2);
                    $responseHeaders[strtolower(trim($name))] = trim($value);
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$responseBody): int {
                // Metadata and API JSON only; do not download video in this helper.
                if (strlen($responseBody) + strlen($chunk) > 262144) return 0;
                $responseBody .= $chunk;
                return strlen($chunk);
            }
        ];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $options[CURLOPT_POSTFIELDS] = json_encode((object)$body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        }
        $options[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $options);
        $ok = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($ok === false) throw new RuntimeException('Video storage connection failed.');
        return ['status' => $status, 'headers' => $responseHeaders, 'body' => $responseBody];
    } finally {
        curl_close($ch);
    }
}

/* Accept only the exact signed path for the requested private object. */
function pjmcVideoSignedResponse(array $data, string $field, string $expectedPath): array
{
    $value = $data[$field] ?? null;
    if (!is_string($value) || strlen($value) > 8192) {
        throw new RuntimeException('Invalid Supabase signed URL response.');
    }
    $config = pjmcVideoConfig();
    // Storage API returns relative paths such as /object/sign/...
    $base = $config['project_url'] . '/storage/v1';
    if (strpos($value, '/object/') === 0) {
        $value = $base . $value;
    } elseif (strpos($value, '/storage/v1/object/') === 0) {
        $value = $config['project_url'] . $value;
    }
    $parts = parse_url($value);
    $origin = parse_url($config['project_url']);
    if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
        || ($parts['host'] ?? '') !== $origin['host']
        || isset($parts['port']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
        || ($parts['path'] ?? '') !== '/storage/v1' . $expectedPath
        || !preg_match('/\Atoken=([A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)\z/', $parts['query'] ?? '', $matches)) {
        throw new RuntimeException('Invalid Supabase signed URL response.');
    }
    // Read expiration from the token returned directly by the trusted HTTPS API.
    // This is bookkeeping, NOT local JWT authentication.
    $payload = explode('.', $matches[1])[1];
    $payload = strtr($payload, '-_', '+/');
    $payload .= str_repeat('=', (4 - strlen($payload) % 4) % 4);
    $decoded = base64_decode($payload, true);
    $claims = $decoded === false ? null : json_decode($decoded, true);
    $expires = is_array($claims) ? ($claims['exp'] ?? null) : null;
    if (!is_int($expires) || $expires <= time() || $expires > time() + PJMC_VIDEO_UPLOAD_TTL + 120) {
        throw new RuntimeException('Invalid Supabase signed URL expiry.');
    }
    return ['url' => $value, 'expires_at' => $expires];
}

/* Keep the legacy public function signature for the controller and verifier.
 * A signed upload has a fixed two-hour validity, not an arbitrary S3 TTL.
 * The updated controller must persist the expiry of each reissued token.
 */
function pjmcVideoPresign(string $method, string $key, int $expires, ?int $expectedSize = null): array
{
    $method = strtoupper($method);
    $key = pjmcVideoValidateKey($key);
    if (!in_array($method, ['PUT', 'GET'], true)) {
        throw new DomainException('Unsupported signed storage operation.');
    }
    if ($method === 'PUT') {
        if ($expectedSize === null || $expectedSize < 1 || $expectedSize > PJMC_VIDEO_MAX_BYTES) {
            throw new DomainException('Invalid upload size.');
        }
        // Fail closed if the old R2 retry controller requests a shorter TTL.
        if ($expires !== PJMC_VIDEO_UPLOAD_TTL) {
            throw new DomainException('Upload retry requires the updated Supabase controller.');
        }
    } elseif ($expires < 1 || $expires > PJMC_VIDEO_READ_TTL) {
        throw new DomainException('Invalid playback URL expiry.');
    }
    $config = pjmcVideoConfig();
    $object = pjmcVideoCanonicalPath($config['bucket'], $key);
    $path = ($method === 'PUT' ? '/object/upload/sign' : '/object/sign') . $object;
    $response = pjmcVideoSupabaseRequest('POST', $path,
        $method === 'PUT' ? [] : ['expiresIn' => $expires],
        $method === 'PUT' ? ['x-upsert: false'] : []);
    if ($response['status'] !== 200 && $response['status'] !== 201) {
        throw new RuntimeException('Supabase URL signing failed (HTTP ' . $response['status'] . ').');
    }
    $data = json_decode($response['body'], true);
    if (!is_array($data)) throw new RuntimeException('Invalid Supabase signing response.');
    $signed = pjmcVideoSignedResponse($data, $method === 'PUT' ? 'url' : 'signedURL', $path);
    if ($method === 'GET' && $signed['expires_at'] > time() + $expires + 120) {
        throw new RuntimeException('Unexpected Supabase playback expiry.');
    }
    return $signed + [
        'method' => $method,
        'headers' => $method === 'PUT' ? ['Content-Type' => 'video/mp4', 'x-upsert' => 'false', 'Cache-Control' => 'max-age=0'] : [],
        'storage_key' => $key,
        'expected_size' => $expectedSize
    ];
}

function pjmcVideoPrepareUpload(
    array $input
): array {

    $metadata =
        pjmcVideoValidateMetadata($input);

    $key = pjmcVideoNewKey();

    $signed = pjmcVideoPresign(

        'PUT',

        $key,

        PJMC_VIDEO_UPLOAD_TTL,

        $metadata['size']

    );

    return [

        'storage_key' => $key,

        'media_version' =>
            bin2hex(random_bytes(16)),

        'size' => $metadata['size'],

        'mime' => $metadata['mime'],

        'duration_ms' =>
            $metadata['duration_ms'],

        'upload_url' => $signed['url'],

        'upload_method' => 'PUT',

        'upload_headers' =>
            $signed['headers'],

        'expires_at' =>
            $signed['expires_at']

    ];
}

/* HEAD is authenticated by the server key. Deletion uses the bulk endpoint
 * with one exact path; an empty successful result is idempotent.
 */
function pjmcVideoRequest(string $method, string $key): array
{
    $key = pjmcVideoValidateKey($key);
    $config = pjmcVideoConfig();
    if ($method === 'HEAD') {
        return pjmcVideoSupabaseRequest('HEAD', '/object' . pjmcVideoCanonicalPath($config['bucket'], $key));
    }
    if ($method === 'DELETE') {
        $result = pjmcVideoSupabaseRequest('DELETE', '/object/' . rawurlencode($config['bucket']), ['prefixes' => [$key]]);
        if ($result['status'] !== 200) {
            throw new RuntimeException('Supabase deletion failed (HTTP ' . $result['status'] . ').');
        }
        $data = json_decode($result['body'], true);
        if (!is_array($data) || !array_is_list($data)) {
            throw new RuntimeException('Invalid Supabase deletion response.');
        }
        foreach ($data as $object) {
            if (!is_array($object) || ($object['name'] ?? '') !== $key) {
                throw new RuntimeException('Unexpected Supabase deletion response.');
            }
        }
        // Confirm absence; an unexpected error must never be treated as success.
        if (pjmcVideoHead($key) !== null) {
            throw new RuntimeException('Storage deletion not confirmed.');
        }
        return $result;
    }
    throw new DomainException('Invalid internal storage operation.');
}

function pjmcVideoHead(
    string $key
): ?array {

    $key = pjmcVideoValidateKey($key);

    $response = pjmcVideoRequest(

        'HEAD',

        $key

    );

    $status = $response['status'];

    if ($status === 404) {

        return null;
    }

    if ($status !== 200) {

        throw new RuntimeException(
            'Unable to verify stored video.'
        );
    }

    $headers = $response['headers'];

    $size = filter_var(

        $headers['content-length'] ?? null,

        FILTER_VALIDATE_INT,

        [
            'options' => [

                'min_range' => 0

            ]
        ]

    );

    if ($size === false) {

        throw new RuntimeException(
            'Stored video size unavailable.'
        );
    }

    $mime = strtolower(

        trim(

            explode(

                ';',

                $headers['content-type'] ?? ''

            )[0]

        )

    );

    return [

        'storage_key' => $key,

        'size' => (int)$size,

        'mime' => $mime,

        'etag' => $headers['etag'] ?? '',

        'last_modified' =>
            $headers['last-modified'] ?? null

    ];
}

function pjmcVideoVerifyUpload(

    string $key,

    int $expectedSize

): array {

    if (

        $expectedSize <= 0

        || $expectedSize > PJMC_VIDEO_MAX_BYTES

    ) {

        throw new DomainException(
            'Invalid expected video size.'
        );
    }

    $remote = pjmcVideoHead($key);

    if ($remote === null) {

        throw new DomainException(
            'Video upload has not completed.'
        );
    }

    if (

        $remote['size'] !== $expectedSize

        || $remote['size'] > PJMC_VIDEO_MAX_BYTES

    ) {

        throw new DomainException(
            'Uploaded video size mismatch.'
        );
    }

    if ($remote['mime'] !== 'video/mp4') {

        throw new DomainException(
            'Uploaded video format mismatch.'
        );
    }

    if ($remote['etag'] === '') {

        throw new RuntimeException(
            'Video upload verification incomplete.'
        );
    }

    return $remote;
}

function pjmcVideoReadUrl(
    string $key
): array {

    return pjmcVideoPresign(

        'GET',

        $key,

        PJMC_VIDEO_READ_TTL

    );
}

function pjmcVideoDelete(
    string $key
): bool {

    $key = pjmcVideoValidateKey($key);

    $response = pjmcVideoRequest(

        'DELETE',

        $key

    );

    $status = $response['status'];

    if (in_array(

        $status,

        [200, 204, 404],

        true

    )) {

        return true;
    }

    throw new RuntimeException(
        'Unable to delete stored video.'
    );
}

function pjmcVideoFormatSize(
    int $bytes
): string {

    $bytes = max(0, $bytes);

    if ($bytes >= 1024 * 1024) {

        return number_format(

            $bytes / (1024 * 1024),

            2

        ) . ' MB';
    }

    if ($bytes >= 1024) {

        return number_format(

            $bytes / 1024,

            1

        ) . ' KB';
    }

    return $bytes . ' B';
}

function pjmcVideoFormatDuration(
    int $milliseconds
): string {

    $seconds = max(

        0,

        (int)floor($milliseconds / 1000)

    );

    return sprintf(

        '%02d:%02d',

        intdiv($seconds, 60),

        $seconds % 60

    );
}

