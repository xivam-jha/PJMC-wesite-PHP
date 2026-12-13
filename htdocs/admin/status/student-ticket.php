<?php
declare(strict_types=1);

define('PJ3', true);
require __DIR__ . '/common.php';

sameSite3();

if (session_status() !== PHP_SESSION_NONE) {
    throw new RuntimeException('Unexpected session');
}

session_name('PJMC_STUDENT_SESSION');

session_set_cookie_params([
    'lifetime' => 60 * 60 * 24 * 30,
    'path' => '/',
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);

if (!session_start()) {
    throw new RuntimeException('Session unavailable');
}

$id = (int) ($_SESSION['student_id'] ?? 0);

$sid = (int) ($_SESSION['session_id'] ?? 0);

if ($sid < 1) {
    $sid = (int) ($_SESSION['login_session_id'] ?? 0);
}

if ($id < 1 || $sid < 1) {
    reply3(['error' => 'login'], 401);
}

$lastIssued = (int) ($_SESSION['pj3_issued'] ?? 0);

$remaining = 10 - (time() - $lastIssued);

if ($remaining > 0) {

    header('Retry-After: ' . min(10, $remaining));

    reply3(['error' => 'retry'], 429);
}

require_once dirname(__DIR__, 2)
    . '/student/restrictions.php';

if (pjmcStudentActionBlockType(
    pjmcGetStudentRestrictions($conn, $id),
    'general'
) !== null) {

    reply3(['error' => 'restricted'], 403);
}

$conn->exec("SET time_zone = '+05:30'");

$live = q3(
    'SELECT 1 FROM login_sessions l
     JOIN students s ON s.id = l.student_id
     WHERE l.id = ? AND l.student_id = ?
       AND l.logout_time IS NULL
       AND COALESCE(l.last_active, l.login_time)
           > DATE_SUB(NOW(), INTERVAL 5 MINUTE)',
    [$sid, $id]
)->fetchColumn();

if (!$live) {

    reply3(['error' => 'refresh_session'], 401);
}

$ticket = bin2hex(random_bytes(32));

$until = rpc3('issue', [

    'p_hash' => hash('sha256', $ticket),

    'p_student' => $id,

    'p_session' => $sid,

]);

if (!is_string($until) || strtotime($until) <= time()) {

    throw new RuntimeException('Ticket unavailable');
}

$_SESSION['pj3_issued'] = time();

session_write_close();

reply3([

    'student_uid' => 'student_' . $id,

    'token' => $ticket,

    'expires_at' => $until,

]);