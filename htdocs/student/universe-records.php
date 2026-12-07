<?php
declare(strict_types=1);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
function respond(int $status, array $data): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') respond(405, ['error'=>'POST required']);
if (($_SERVER['HTTP_ORIGIN'] ?? '') !== 'https://shivamonline.gt.tc') respond(403, ['error'=>'Origin rejected']);
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) respond(415, ['error'=>'JSON required']);
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 2048) respond(413, ['error'=>'Request too large']);
session_name('PJMC_STUDENT_SESSION');
session_set_cookie_params(['lifetime'=>2592000,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
session_start();
$id = (int)($_SESSION['student_id'] ?? 0);
$csrf = $_SESSION['pjmc_universe_csrf'] ?? '';
if ($id <= 0) respond(401, ['error'=>'Dashboard में फिर login करें।']);
$input = json_decode(file_get_contents('php://input', false, null, 0, 2049), true);
if (!is_array($input) || !is_string($input['csrf'] ?? null) || !is_string($csrf) || !$csrf || !hash_equals($csrf, $input['csrf'])) respond(403, ['error'=>'Dashboard से गेम फिर खोलें।']);
// Prevent an old game tab from writing into a newly signed-in student's account.
if ((string)($input['account'] ?? '') !== (string)$id) respond(409, ['error'=>'Account बदल गया है। Dashboard से गेम फिर खोलें।']);
$action = $input['action'] ?? '';
if (!in_array($action, ['load','award'], true)) respond(400, ['error'=>'Invalid action']);
$answers = ['mission_01'=>0,'mission_02'=>1,'mission_03'=>1,'mission_04'=>2,
    'challenge_01'=>0,'challenge_02'=>1,'challenge_03'=>2,'challenge_04'=>0,'challenge_05'=>1,'challenge_06'=>2];
$prerequisites = ['mission_02'=>'mission_01','mission_03'=>'mission_02','mission_04'=>'mission_03'];
if ($action === 'award' && (!is_string($input['mission'] ?? null) || !array_key_exists($input['mission'], $answers) || ($input['answer'] ?? null) !== $answers[$input['mission']])) respond(422, ['error'=>'Mission और सही जवाब जरूरी हैं।']);
session_write_close();
try {
    require __DIR__.'/../config.php';
    if (!isset($conn) || !($conn instanceof PDO)) throw new RuntimeException('PDO required');
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $conn->beginTransaction();
    $student = $conn->prepare('SELECT id FROM students WHERE id = ? FOR UPDATE');
    $student->execute([$id]);
    if (!$student->fetchColumn()) { $conn->rollBack(); respond(401,['error'=>'Student account unavailable']); }
    $get = $conn->prepare('SELECT mission FROM pjmc_universe_awards WHERE student_id = ?');
    $get->execute([$id]);
    $badges = $get->fetchAll(PDO::FETCH_COLUMN);
    if ($action === 'award') {
        $mission = $input['mission'];
        $required = $prerequisites[$mission] ?? null;
        if ($required !== null && !in_array($required, $badges, true)) {
            $conn->rollBack(); respond(409, ['error'=>'पहले पिछला mission online पूरा करें।']);
        }
        $insert = $conn->prepare('INSERT INTO pjmc_universe_awards (student_id, mission) VALUES (?, ?) ON DUPLICATE KEY UPDATE mission = VALUES(mission)');
        $insert->execute([$id, $mission]);
        if (!in_array($mission, $badges, true)) $badges[] = $mission;
    }
    $conn->commit();
    // IDs come only from the fixed server allowlist, never from client input.
    $allowed = implode(',', array_map([$conn, 'quote'], array_keys($answers)));
    $aggregate = "SELECT a.student_id, COUNT(*) AS missions FROM pjmc_universe_awards a INNER JOIN students s ON s.id=a.student_id WHERE a.mission IN (".$allowed.") GROUP BY a.student_id";
    $rows = $conn->query('SELECT s.id,s.student_name,r.missions FROM ('.$aggregate.') r JOIN students s ON s.id=r.student_id ORDER BY r.missions DESC,s.id ASC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
    $entries=[]; $rank=0; $previous=-1;
    foreach ($rows as $i=>$row) {
        $count=(int)$row['missions']; if ($count !== $previous) $rank=$i+1; $previous=$count;
        $entries[]=['rank'=>$rank,'name'=>(string)$row['student_name'],'stars'=>$count*3,'missions'=>$count,'isMe'=>(string)$row['id']===(string)$id];
    }
    $badges=array_values(array_intersect(array_keys($answers), $badges));
    $count=count($badges);
    $rankQuery=$conn->prepare('SELECT COUNT(*) FROM ('.$aggregate.') ranked WHERE missions > ?');
    $rankQuery->execute([$count]);
    respond(200,['badges'=>$badges,'entries'=>$entries,'totalMissions'=>count($answers),'maxStars'=>count($answers)*3,'me'=>['stars'=>$count*3,'missions'=>$count,'rank'=>$count ? 1+(int)$rankQuery->fetchColumn() : null]]);
} catch (Throwable $error) {
    if (isset($conn) && $conn instanceof PDO && $conn->inTransaction()) $conn->rollBack();
    error_log('PJMC leaderboard: '.$error->getMessage());
    respond(503,['error'=>'Online record उपलब्ध नहीं है। Teacher से leaderboard setup जाँचने को कहें।']);
}
