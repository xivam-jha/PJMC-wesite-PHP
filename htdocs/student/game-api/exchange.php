<?php
declare(strict_types=1);
require __DIR__.'/common.php';
api_headers('POST');
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 2048) reply(413, ['error' => 'Request too large']);
$body = json_decode(file_get_contents('php://input', false, null, 0, 2049), true);
$code = $body['code'] ?? '';
$verifier = $body['verifier'] ?? '';
if (!is_string($code) || !preg_match('/^[A-Za-z0-9_-]{43}$/D', $code) ||
    !is_string($verifier) || !preg_match('/^[A-Za-z0-9_-]{43}$/D', $verifier)) reply(400, ['error' => 'Invalid login code']);
$db = null;
try {
    $db = db();
    $db->beginTransaction();
    $query = $db->prepare('SELECT student_id, challenge, expires_at FROM pjmc_game_codes WHERE code_hash = ? FOR UPDATE');
    $query->execute([token_hash($code)]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    if (!$row || (int)$row['expires_at'] < time() || !hash_equals($row['challenge'], base64url(hash('sha256', $verifier, true)))) {
        $db->rollBack();
        reply(401, ['error' => 'Login expired or invalid. Open Explore Universe again.']);
    }
    $db->prepare('DELETE FROM pjmc_game_codes WHERE code_hash = ?')->execute([token_hash($code)]);
    $profile = student($db, (int)$row['student_id']);
    $token = base64url(random_bytes(32));
    $expires = time() + 3600;
    $db->prepare('INSERT INTO pjmc_game_sessions (token_hash, student_id, expires_at) VALUES (?, ?, ?)')->execute([token_hash($token), (int)$row['student_id'], $expires]);
    $db->commit();
    reply(200, ['token' => $token, 'expires_at' => $expires, 'student' => $profile]);
} catch (Throwable $error) {
    if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
    error_log('PJMC game exchange: '.$error->getMessage());
    reply(503, ['error' => 'Game login unavailable']);
}
