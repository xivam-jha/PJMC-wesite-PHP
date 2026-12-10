<?php
declare(strict_types=1);
/* PJMC Status — 18H.8C.2C
 * Same-origin student-session handshake and video authorization endpoint.
 * Signed URL issuance for authorized, synchronized video statuses.
 * Deploy under htdocs/firebase/. Do not use native cross-origin requests.
 */
error_reporting(E_ALL);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");

const PSV_ENDPOINT_ORIGIN = 'https://shivamonline.gt.tc';
const PSV_ENDPOINT_TOKEN_TTL = 900;
// Server-only release gate. Do not enable before the video publication pilot.
const PSV_ENDPOINT_VIDEO_ENABLED = true;

function psvEndpointPositive($value): int
{
    if (!is_int($value) && !is_string($value)) {
        psvEndpointFail(400, 'Invalid video identity.');
    }
    if (is_string($value) && !preg_match('/\A[1-9][0-9]*\z/', $value)) {
        psvEndpointFail(400, 'Invalid video identity.');
    }
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if ($id === false) psvEndpointFail(400, 'Invalid video identity.');
    return (int)$id;
}

function psvEndpointReply(int $code, array $data): void
{
    http_response_code($code);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function psvEndpointFail(int $code, string $message): void
{
    psvEndpointReply($code, ['success'=>false, 'message'=>$message]);
}
function psvEndpointLimit(string $key, int $max): void
{
    // Serialized by the existing PHP session lock. Per-session, not global.
    $now = time();
    $events = $_SESSION[$key] ?? [];
    if (!is_array($events)) $events = [];
    $events = array_values(array_filter($events, static function ($t) use ($now) {
        return is_int($t) && $t > $now - 60 && $t <= $now;
    }));
    if (count($events) >= $max) {
        header('Retry-After: ' . max(1, 60 - ($now - min($events))));
        psvEndpointFail(429, 'Too many requests. Try again later.');
    }
    $events[] = $now;
    $_SESSION[$key] = $events;
}
function psvEndpointEligible(PDO $conn, int $student): bool
{
    $s = $conn->prepare("SELECT status, approval_status, class FROM students WHERE id = ? LIMIT 1");
    $s->execute([$student]);
    $row = $s->fetch(PDO::FETCH_ASSOC);
    $s->closeCursor();
    return is_array($row) && $row['status'] === 'Active'
        && $row['approval_status'] === 'Approved' && trim((string)$row['class']) !== '';
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET','POST'], true)) {
    header('Allow: GET, POST');
    psvEndpointFail(405, 'Method not allowed.');
}
// No CORS headers. GET only initializes session handshake state, POST must be same-origin.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
if (($origin !== '' && $origin !== PSV_ENDPOINT_ORIGIN)
    || $site === 'cross-site' || ($method === 'POST' && $origin !== PSV_ENDPOINT_ORIGIN)) {
    psvEndpointFail(403, 'Invalid request origin.');
}

$stage = 'student_session';
try {
    if (session_status() === PHP_SESSION_NONE) {
        session_name('PJMC_STUDENT_SESSION');
        if (!session_start()) throw new RuntimeException('Session unavailable.');
    }
    if (session_name() !== 'PJMC_STUDENT_SESSION') psvEndpointFail(401, 'Student login required.');
    $rawStudent = $_SESSION['student_id'] ?? null;
    $student = (is_int($rawStudent) || is_string($rawStudent))
        ? filter_var($rawStudent, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) : false;
    if ($student === false) psvEndpointFail(401, 'Student login required.');
    psvEndpointLimit('pjmc_status_video_requests', 12);
    $stage = 'student_database';
    require_once dirname(__DIR__) . '/config.php';
    if (!isset($conn) || !$conn instanceof PDO) throw new RuntimeException('Database unavailable.');
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $stage = 'student_eligibility';
    if (!psvEndpointEligible($conn, $student)) {
        unset($_SESSION['pjmc_status_video_csrf']);
        psvEndpointFail(403, 'Student access unavailable.');
    }
    $now = time();
    $csrf = $_SESSION['pjmc_status_video_csrf'] ?? null;
    $valid = is_array($csrf) && ($csrf['student'] ?? null) === $student
        && is_string($csrf['token'] ?? null) && is_int($csrf['expires'] ?? null)
        && $csrf['expires'] > $now;
    if ($method === 'GET') {
        if (!$valid) {
            $csrf = ['student'=>$student, 'token'=>bin2hex(random_bytes(32)), 'expires'=>$now+PSV_ENDPOINT_TOKEN_TTL];
            $_SESSION['pjmc_status_video_csrf'] = $csrf;
        }
        psvEndpointReply(200, ['success'=>true, 'csrf_token'=>$csrf['token'],
            'csrf_expires_at'=>$csrf['expires'], 'video_enabled'=>PSV_ENDPOINT_VIDEO_ENABLED]);
    }
    $type = strtolower(trim(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
    if ($type !== 'application/json') psvEndpointFail(415, 'JSON required.');
    $body = file_get_contents('php://input', false, null, 0, 2049);
    if (!is_string($body) || strlen($body) > 2048) psvEndpointFail(413, 'Request too large.');
    try { $data = json_decode($body, true, 8, JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { psvEndpointFail(400, 'Invalid JSON.'); }
    if (!is_array($data) || array_is_list($data)) psvEndpointFail(400, 'Invalid request.');
    $token = $data['csrf_token'] ?? null;
    if (!$valid || !is_string($token) || !hash_equals($csrf['token'], $token)) {
        psvEndpointFail(403, 'Invalid or expired request token.');
    }
    $action = $data['action'] ?? null;
    if ($action === 'probe') {
        if (array_diff(array_keys($data), ['action','csrf_token'])) psvEndpointFail(400, 'Invalid request fields.');
        psvEndpointReply(200, ['success'=>true,'session_verified'=>true,'csrf_verified'=>true,'video_enabled'=>PSV_ENDPOINT_VIDEO_ENABLED]);
    }
    if ($action !== 'video_url' || array_diff(array_keys($data), ['action','csrf_token','status_id','content_version','media_version'])) {
        psvEndpointFail(400, 'Invalid request fields.');
    }
    $statusId = psvEndpointPositive($data['status_id'] ?? null);
    $contentVersion = psvEndpointPositive($data['content_version'] ?? null);
    $mediaVersion = $data['media_version'] ?? null;
    if (!is_string($mediaVersion) || !preg_match('/\A[a-f0-9]{32}\z/', $mediaVersion)) {
        psvEndpointFail(400, 'Invalid video identity.');
    }
    if (!PSV_ENDPOINT_VIDEO_ENABLED) {
        psvEndpointFail(503, 'Video playback is not enabled yet.');
    }
    // All gates are server-owned. No client field can enable access.
    if (!defined('PJMC_STATUS_VIDEO_ACCESS_INTERNAL')) define('PJMC_STATUS_VIDEO_ACCESS_INTERNAL', true);
    if (!defined('PJMC_STATUS_VIDEO_ACCESS_ENABLED')) define('PJMC_STATUS_VIDEO_ACCESS_ENABLED', true);
    if (!defined('PJMC_STATUS_PRIVATE_MEDIA_READY')) define('PJMC_STATUS_PRIVATE_MEDIA_READY', true);
    $stage = 'video_access_helper';
    require_once __DIR__ . '/status_video_access.php';
    $stage = 'video_access';
    try {
        $result = pjmcStatusStudentVideoUrl($conn, $statusId, $contentVersion, $mediaVersion);
    } catch (DomainException $error) {
        // Do not distinguish non-existent, hidden, wrong-class or expired media.
        psvEndpointFail(404, 'Video is unavailable.');
    }
    $stage = 'video_response';
    $expires = $result['expires_at'] ?? null;
    $url = $result['url'] ?? null;
    $now = time();
    if (($result['success'] ?? false) !== true || !is_int($expires)
        || $expires <= $now || $expires > $now + 120
        || !is_string($url) || strlen($url) > 8192
        || strpos($url, 'https://') !== 0
        || ($result['status_id'] ?? null) !== (string)$statusId
        || ($result['content_version'] ?? null) !== $contentVersion
        || ($result['media_version'] ?? null) !== $mediaVersion) {
        throw new RuntimeException('Invalid video authorization response.');
    }
    // Explicit response whitelist. Do not return storage key, API credentials,
    // remote metadata or internal errors. The signed URL is a bearer secret.
    psvEndpointReply(200, [
        'success'=>true, 'url'=>$url, 'expires_at'=>$expires,
        'status_id'=>(string)$statusId, 'content_version'=>$contentVersion,
        'media_version'=>$mediaVersion
    ]);
} catch (Throwable $error) {
    // Do not log session tokens, signed URLs, SQL, credential or API bodies.
    $allowedStages = ['video_database','video_eligibility','storage_helper',
        'storage_head','storage_sign','video_recheck','video_response','video_access'];
    // Only accept our fixed stage labels from the internal access wrapper.
    if ($stage === 'video_access' && $error instanceof RuntimeException
        && in_array($error->getMessage(), $allowedStages, true)) {
        $stage = $error->getMessage();
    }
    error_log('PJMC Status: student video request failed; stage=' . $stage);
    psvEndpointReply(503, ['success'=>false,'message'=>'Service temporarily unavailable.',
        'diagnostic'=>$stage]);
}
