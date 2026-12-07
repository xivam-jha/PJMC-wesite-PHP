<?php
declare(strict_types=1);
require __DIR__.'/common.php';
api_headers('GET');
$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
if (!preg_match('/^Bearer ([A-Za-z0-9_-]{43})$/D', $authorization, $match)) reply(401, ['error' => 'Game login required']);
try {
    $db = db();
    $query = $db->prepare('SELECT student_id, expires_at FROM pjmc_game_sessions WHERE token_hash = ? AND expires_at >= ?');
    $query->execute([token_hash($match[1]), time()]);
    $session = $query->fetch(PDO::FETCH_ASSOC);
    if (!$session) reply(401, ['error' => 'Open Explore Universe again from your dashboard']);
    reply(200, ['student' => student($db, (int)$session['student_id']), 'expires_at' => (int)$session['expires_at']]);
} catch (Throwable $error) {
    error_log('PJMC game profile: '.$error->getMessage());
    reply(503, ['error' => 'Game login unavailable']);
}
