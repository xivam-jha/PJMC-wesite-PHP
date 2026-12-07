<?php
/* =========================================================
   PJMC STATUS MEDIA UPLOAD
   Firebase Storage is NOT used.
   Files are stored on the existing InfinityFree hosting.
========================================================= */

error_reporting(E_ALL);
ini_set('display_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function fail_json(string $message, int $code = 400): void {
    http_response_code($code);
    echo json_encode([
        'success' => false,
        'message' => $message
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (empty($_SESSION['student_id'])) {
    fail_json('Student login required.', 401);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail_json('POST request required.', 405);
}

if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
    fail_json('Status file missing.');
}

$file = $_FILES['file'];
if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    $map = [
        UPLOAD_ERR_INI_SIZE => 'File server limit से बड़ी है।',
        UPLOAD_ERR_FORM_SIZE => 'File बहुत बड़ी है।',
        UPLOAD_ERR_PARTIAL => 'File upload अधूरा रहा।',
        UPLOAD_ERR_NO_FILE => 'कोई file नहीं मिली।',
        UPLOAD_ERR_NO_TMP_DIR => 'Temporary upload folder उपलब्ध नहीं है।',
        UPLOAD_ERR_CANT_WRITE => 'File server पर save नहीं हो सकी।',
        UPLOAD_ERR_EXTENSION => 'Server ने upload रोक दिया।'
    ];
    fail_json($map[$file['error']] ?? 'File upload failed.');
}

$size = (int)($file['size'] ?? 0);
if ($size <= 0) {
    fail_json('Empty file.');
}

$maxImage = 5 * 1024 * 1024;
$maxVideo = 30 * 1024 * 1024;

$tmp = (string)($file['tmp_name'] ?? '');
$original = (string)($file['name'] ?? 'status');
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($tmp) ?: '';

$allowedImages = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'image/gif'  => 'gif'
];

$allowedVideos = [
    'video/mp4'       => 'mp4',
    'video/webm'      => 'webm',
    'video/quicktime' => 'mov'
];

if (isset($allowedImages[$mime])) {
    if ($size > $maxImage) {
        fail_json('Photo 5 MB से छोटी रखें।');
    }
    $ext = $allowedImages[$mime];
} elseif (isset($allowedVideos[$mime])) {
    if ($size > $maxVideo) {
        fail_json('Video 30 MB से छोटा रखें।');
    }
    $ext = $allowedVideos[$mime];
} else {
    fail_json('केवल JPG, PNG, WEBP, GIF photo या MP4, WEBM, MOV video भेज सकते हैं।');
}

$studentUid = 'student_' . (string)$_SESSION['student_id'];
$statusId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['status_id'] ?? ''));
if ($statusId === '') {
    $statusId = bin2hex(random_bytes(10));
}

$dir = dirname(__DIR__) . '/uploads/statuses/' . $studentUid;
if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
    fail_json('Status upload folder create नहीं हो सका।', 500);
}

$filename = $statusId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
$destination = $dir . '/' . $filename;

if (!move_uploaded_file($tmp, $destination)) {
    fail_json('Uploaded file server पर save नहीं हो सकी।', 500);
}

$relativePath = 'uploads/statuses/' . rawurlencode($studentUid) . '/' . rawurlencode($filename);
$url = '/' . $relativePath;

$publicBase = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
if ($publicBase !== '') {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $url = $scheme . '://' . $publicBase . '/' . $relativePath;
}

echo json_encode([
    'success' => true,
    'url' => $url,
    'path' => $relativePath,
    'mime' => $mime,
    'size' => $size,
    'original_name' => $original
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
