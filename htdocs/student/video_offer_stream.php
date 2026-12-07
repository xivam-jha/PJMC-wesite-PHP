<?php
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');

    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

require_once __DIR__ . '/../config.php';

if (empty($_SESSION['student_id'])) {
    http_response_code(401);
    exit('Unauthorized');
}

$studentId = (int)$_SESSION['student_id'];
$offerId = (int)($_GET['id'] ?? 0);

if ($offerId <= 0) {
    http_response_code(400);
    exit('Invalid offer.');
}

try {
    $studentStmt = $conn->prepare("
        SELECT id, class
        FROM students
        WHERE id = ?
        LIMIT 1
    ");
    $studentStmt->execute([$studentId]);
    $student = $studentStmt->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        http_response_code(401);
        exit('Unauthorized');
    }

    $offerStmt = $conn->prepare("
        SELECT *
        FROM dashboard_video_offers
        WHERE id = ?
          AND is_active = 1
        LIMIT 1
    ");
    $offerStmt->execute([$offerId]);
    $offer = $offerStmt->fetch(PDO::FETCH_ASSOC);

    if (!$offer) {
        http_response_code(404);
        exit('Video not found.');
    }

    $targets = json_decode((string)($offer['target_value'] ?? ''), true);
    $targets = is_array($targets) ? array_map('strval', $targets) : [];

    $targetType = (string)$offer['target_type'];

    $allowed = match ($targetType) {
        'all' => true,
        'class' => in_array((string)$student['class'], $targets, true),
        'student' => in_array((string)$studentId, $targets, true),
        default => false
    };

    if (!$allowed) {
        http_response_code(403);
        exit('Access denied.');
    }

    $now = date('Y-m-d H:i:s');

    if (!empty($offer['show_from']) && $offer['show_from'] > $now) {
        http_response_code(403);
        exit('Offer not started.');
    }

    if (!empty($offer['show_until']) && $offer['show_until'] < $now) {
        http_response_code(403);
        exit('Offer expired.');
    }

    $filename = basename((string)$offer['video']);
    $path = dirname(__DIR__) . '/uploads/video_offers/videos/' . $filename;

    if (!is_file($path) || !is_readable($path)) {
        http_response_code(404);
        exit('Video file not found.');
    }

    $size = filesize($path);
    if ($size === false || $size <= 0) {
        http_response_code(404);
        exit('Video file unavailable.');
    }

    $mime = 'video/mp4';

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detectedMime = (string)$finfo->file($path);

    $allowedMimes = [
        'video/mp4',
        'video/webm',
        'video/quicktime'
    ];

    if (in_array($detectedMime, $allowedMimes, true)) {
        $mime = $detectedMime;
    }

    @set_time_limit(0);

    header('Content-Type: ' . $mime);
    header('Content-Disposition: inline; filename="offer-video.' . (
        $mime === 'video/webm' ? 'webm' : 'mp4'
    ) . '"');
    header('Accept-Ranges: bytes');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    $start = 0;
    $end = $size - 1;

    if (isset($_SERVER['HTTP_RANGE'])) {
        if (!preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $matches)) {
            http_response_code(416);
            header("Content-Range: bytes */{$size}");
            exit;
        }

        if ($matches[1] === '') {
            $suffix = (int)$matches[2];
            if ($suffix <= 0) {
                http_response_code(416);
                header("Content-Range: bytes */{$size}");
                exit;
            }

            $start = max(0, $size - $suffix);
        } else {
            $start = (int)$matches[1];

            if ($matches[2] !== '') {
                $end = (int)$matches[2];
            }
        }

        if ($start > $end || $start >= $size) {
            http_response_code(416);
            header("Content-Range: bytes */{$size}");
            exit;
        }

        $end = min($end, $size - 1);

        http_response_code(206);
        header("Content-Range: bytes {$start}-{$end}/{$size}");
    }

    $length = $end - $start + 1;
    header('Content-Length: ' . $length);

    $fp = fopen($path, 'rb');

    if ($fp === false) {
        http_response_code(500);
        exit('Unable to open video.');
    }

    fseek($fp, $start);

    $chunkSize = 1024 * 1024;

    while (!feof($fp) && $length > 0) {
        $readLength = min($chunkSize, $length);
        $buffer = fread($fp, $readLength);

        if ($buffer === false) {
            break;
        }

        echo $buffer;
        flush();

        $length -= strlen($buffer);

        if (connection_status() !== CONNECTION_NORMAL) {
            break;
        }
    }

    fclose($fp);
    exit;
} catch (Throwable $e) {
    error_log('PJMC Video Offer Stream Error: ' . $e->getMessage());
    http_response_code(500);
    exit('Video error.');
}
