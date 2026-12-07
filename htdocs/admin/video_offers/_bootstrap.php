<?php
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location:../login.php");
    exit;
}

require_once "../../config.php";
$conn->exec("SET NAMES utf8mb4");

if (!defined('PJMC_VIDEO_OFFER_BASE')) {
    define('PJMC_VIDEO_OFFER_BASE', dirname(__DIR__, 2) . '/uploads/video_offers');
}

define('PJMC_VIDEO_OFFER_POSTER_DIR', PJMC_VIDEO_OFFER_BASE . '/posters');
define('PJMC_VIDEO_OFFER_VIDEO_DIR', PJMC_VIDEO_OFFER_BASE . '/videos');
define('PJMC_VIDEO_OFFER_VOICE_DIR', PJMC_VIDEO_OFFER_BASE . '/voices');

define('PJMC_VIDEO_OFFER_POSTER_URL', '/uploads/video_offers/posters');
define('PJMC_VIDEO_OFFER_VIDEO_URL', '/uploads/video_offers/videos');
define('PJMC_VIDEO_OFFER_VOICE_URL', '/uploads/video_offers/voices');

foreach ([
    PJMC_VIDEO_OFFER_POSTER_DIR,
    PJMC_VIDEO_OFFER_VIDEO_DIR,
    PJMC_VIDEO_OFFER_VOICE_DIR
] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
}

if (empty($_SESSION['video_offer_csrf'])) {
    $_SESSION['video_offer_csrf'] = bin2hex(random_bytes(32));
}

function videoOfferCsrf(): string
{
    return (string)$_SESSION['video_offer_csrf'];
}

function verifyVideoOfferCsrf(?string $token): void
{
    if (!$token || !hash_equals(videoOfferCsrf(), $token)) {
        http_response_code(419);
        exit('Invalid CSRF token.');
    }
}

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirectVideoOffer(string $url): never
{
    header("Location: " . $url);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['video_offer_flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

function getFlash(): ?array
{
    $flash = $_SESSION['video_offer_flash'] ?? null;
    unset($_SESSION['video_offer_flash']);
    return is_array($flash) ? $flash : null;
}

function datetimeToDb(?string $value): ?string
{
    $value = trim((string)$value);
    if ($value === '') {
        return null;
    }

    $dt = DateTime::createFromFormat('Y-m-d\TH:i', $value);
    $errors = DateTime::getLastErrors();

    if (!$dt || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
        throw new RuntimeException('Invalid date/time value.');
    }

    $dt->setTimezone(new DateTimeZone('Asia/Kolkata'));
    return $dt->format('Y-m-d H:i:s');
}

function dbToDatetimeLocal(?string $value): string
{
    $value = trim((string)$value);
    if ($value === '') {
        return '';
    }

    $dt = new DateTime($value, new DateTimeZone('Asia/Kolkata'));
    return $dt->format('Y-m-d\TH:i');
}

function uploadErrorText(int $error): string
{
    return match ($error) {
        UPLOAD_ERR_INI_SIZE   => 'Uploaded file server limit से बड़ा है.',
        UPLOAD_ERR_FORM_SIZE  => 'Uploaded file बहुत बड़ा है.',
        UPLOAD_ERR_PARTIAL    => 'File upload पूरा नहीं हुआ.',
        UPLOAD_ERR_NO_FILE    => 'File upload नहीं मिली.',
        default               => 'File upload में error आया.'
    };
}

function storeUploadedFile(
    array $file,
    string $kind,
    bool $required = false
): ?string {
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($error === UPLOAD_ERR_NO_FILE) {
        if ($required) {
            throw new RuntimeException("Required $kind file upload नहीं मिली.");
        }
        return null;
    }

    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException(uploadErrorText($error));
    }

    if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException("Invalid $kind upload.");
    }

    $maxBytes = match ($kind) {
        'poster' => 5 * 1024 * 1024,
        'video'  => 100 * 1024 * 1024,
        'voice'  => 20 * 1024 * 1024,
        default  => 5 * 1024 * 1024
    };

    if ((int)($file['size'] ?? 0) > $maxBytes) {
        throw new RuntimeException(ucfirst($kind) . ' file size limit exceeded.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($file['tmp_name']);

    $allowed = match ($kind) {
        'poster' => [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp'
        ],
        'video' => [
            'video/mp4'       => 'mp4',
            'video/webm'      => 'webm',
            'video/quicktime' => 'mov'
        ],
        'voice' => [
            'audio/mpeg'  => 'mp3',
            'audio/mp3'   => 'mp3',
            'audio/wav'   => 'wav',
            'audio/x-wav' => 'wav',
            'audio/mp4'   => 'm4a',
            'audio/x-m4a' => 'm4a',
            'audio/aac'   => 'aac'
        ],
        default => []
    };

    if (!isset($allowed[$mime])) {
        throw new RuntimeException(
            "Invalid $kind file type. Detected: " . $mime
        );
    }

    $ext = $allowed[$mime];
    $name = date('YmdHis') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;

    $directory = match ($kind) {
        'poster' => PJMC_VIDEO_OFFER_POSTER_DIR,
        'video'  => PJMC_VIDEO_OFFER_VIDEO_DIR,
        'voice'  => PJMC_VIDEO_OFFER_VOICE_DIR,
        default  => throw new RuntimeException('Invalid upload kind.')
    };

    if (!is_dir($directory) && !@mkdir($directory, 0755, true)) {
        throw new RuntimeException("Upload folder create नहीं हो सका.");
    }

    $destination = $directory . '/' . $name;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException("Uploaded $kind file save नहीं हो सकी.");
    }

    return $name;
}

function deleteVideoOfferFile(?string $kind, ?string $name): void
{
    if (!$kind || !$name) {
        return;
    }

    $safeName = basename($name);

    $dir = match ($kind) {
        'poster' => PJMC_VIDEO_OFFER_POSTER_DIR,
        'video'  => PJMC_VIDEO_OFFER_VIDEO_DIR,
        'voice'  => PJMC_VIDEO_OFFER_VOICE_DIR,
        default  => null
    };

    if (!$dir) {
        return;
    }

    $path = $dir . '/' . $safeName;
    if (is_file($path)) {
        @unlink($path);
    }
}

function formatTarget(array $row): string
{
    $type = (string)($row['target_type'] ?? 'all');
    $value = (string)($row['target_value'] ?? '');

    if ($type === 'all') {
        return '🌍 All Students';
    }

    $decoded = json_decode($value, true);
    if (!is_array($decoded)) {
        return $type === 'class' ? '🏫 Selected Classes' : '👨‍🎓 Selected Students';
    }

    if ($type === 'class') {
        $classes = array_map('strval', $decoded);
        sort($classes, SORT_NATURAL);
        return '🏫 Class ' . implode(', ', $classes);
    }

    return '👨‍🎓 ' . count($decoded) . ' Selected Students';
}

function frequencyText(array $row): string
{
    return match ((string)($row['frequency_type'] ?? 'daily')) {
        'every_login' => 'Every Login',
        'once' => 'Once Only',
        'daily' => 'Once Daily',
        'every_hours' => 'Every ' . max(1, (int)($row['frequency_value'] ?? 1)) . ' Hours',
        default => 'Daily'
    };
}

function scheduleStatus(array $row): array
{
    $now = new DateTime('now', new DateTimeZone('Asia/Kolkata'));

    if ((int)($row['is_active'] ?? 0) !== 1) {
        return ['Inactive', 'secondary'];
    }

    if (!empty($row['show_from'])) {
        $from = new DateTime($row['show_from'], new DateTimeZone('Asia/Kolkata'));
        if ($now < $from) {
            return ['Scheduled', 'warning'];
        }
    }

    if (!empty($row['show_until'])) {
        $until = new DateTime($row['show_until'], new DateTimeZone('Asia/Kolkata'));
        if ($now > $until) {
            return ['Expired', 'danger'];
        }
    }

    return ['Active', 'success'];
}
