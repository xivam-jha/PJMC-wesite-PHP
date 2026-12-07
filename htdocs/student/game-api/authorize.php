<?php
declare(strict_types=1);
require __DIR__.'/common.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') reply(405, ['error' => 'Method not allowed']);
$state = $_GET['state'] ?? '';
$challenge = $_GET['code_challenge'] ?? '';
if (!is_string($state) || !preg_match('/^[A-Za-z0-9_-]{43}$/D', $state) ||
    !is_string($challenge) || !preg_match('/^[A-Za-z0-9_-]{43}$/D', $challenge) ||
    ($_GET['code_challenge_method'] ?? '') !== 'S256') reply(400, ['error' => 'Invalid login request']);
if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
    session_set_cookie_params(['lifetime' => 2592000, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
$id = (int)($_SESSION['student_id'] ?? 0);
if ($id <= 0) {
    header('Location: /student/login.php', true, 303);
    exit;
}
session_write_close();
try {
    $db = db();
    student($db, $id);
    $now = time();
    $db->prepare('DELETE FROM pjmc_game_codes WHERE expires_at < ?')->execute([$now]);
    $db->prepare('DELETE FROM pjmc_game_sessions WHERE expires_at < ?')->execute([$now]);
    $limit = $db->prepare('SELECT COUNT(*) FROM pjmc_game_codes WHERE student_id = ? AND expires_at >= ?');
    $limit->execute([$id, $now]);
    if ((int)$limit->fetchColumn() >= 10) reply(429, ['error' => 'Please wait 30 seconds and try again']);
    $code = base64url(random_bytes(32));
    $insert = $db->prepare('INSERT INTO pjmc_game_codes (code_hash, student_id, challenge, expires_at) VALUES (?, ?, ?, ?)');
    $insert->execute([token_hash($code), $id, $challenge, $now + 30]);
    header('Location: '.GAME_URL.'#code='.rawurlencode($code).'&state='.rawurlencode($state), true, 303);
    exit;
} catch (Throwable $error) {
    error_log('PJMC game authorize: '.$error->getMessage());
    reply(503, ['error' => 'Game login is not configured. Please contact your teacher.']);
}
