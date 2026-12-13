<?php
/* PJMC Firestore Sync Manager — admin-only, bounded manual retry.
 * MySQL remains the content source. Firestore owns existing read state.
 * Requires notification_firestore_outbox and firebase_notification.php.
 */
error_reporting(E_ALL);
ini_set('display_errors', '0');
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['admin_id'])) {
    header('Location: ../login.php'); exit;
}
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
require_once __DIR__ . '/../../config.php';
define('PJMC_NOTIFICATION_PUSH_INTERNAL', true);
require_once __DIR__ . '/notification_push_sync.php';
require_once __DIR__ . '/notification_cleanup.php';
require_once __DIR__ . '/firebase_notification.php';
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

const PJMC_SYNC_BATCH = 25;

function psEscape($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function psUrl($v): bool {
    if (!is_string($v) || !filter_var($v, FILTER_VALIDATE_URL)) return false;
    $p = parse_url($v);
    return $p && strtolower($p['scheme'] ?? '') === 'https' && !empty($p['host'])
        && !isset($p['user']) && !isset($p['pass']);
}
function psAction($a): ?array {
    if (!is_array($a) || !is_string($a['text'] ?? null) || !psUrl($a['url'] ?? null)) return null;
    $text = trim($a['text']);
    if ($text === '') return null;
    return ['mapValue' => ['fields' => [
        'text' => ['stringValue' => $text],
        'url' => ['stringValue' => $a['url']]
    ]]];
}
function psTimestamp($v): array {
    if ((int)$v <= 0) throw new RuntimeException('Invalid notification timestamp.');
    return ['timestampValue' => gmdate('Y-m-d\TH:i:s\Z', (int)$v)];
}
/* Smart Countdown — Part 1F. MySQL is the authoritative timer source. */
function psTimerField(array $row, string $raw, $link): array {
    // Explicit null also clears an old timer after an admin cancellation.
    if (!is_array($link) || !isset($link['timer'])) return ['nullValue' => null];
    require_once __DIR__ . '/notification_timer_helper.php';
    $timer = pjmcTimerFromLink($raw);
    if ($timer === null) return ['nullValue' => null];
    $parts = parse_url($timer['completion']['url']);
    if (strtolower($parts['host'] ?? '') !== 'shivamonline.gt.tc' ||
        (isset($parts['port']) && (int)$parts['port'] !== 443)) {
        throw new InvalidArgumentException('Invalid PJMC timer destination.');
    }
    // A completed timer remains valid until the original notification expires.
    pjmcTimerValidateWindow($timer, (int)$row['created_unix'], (int)$row['expires_unix'], true);
    return pjmcTimerFirestoreValue($timer);
}

function psContentFields(array $row): array {
    $raw = trim((string)($row['link'] ?? ''));
    $link = json_decode($raw, true);
    $actions = []; $main = null;
    if (is_array($link)) {
        foreach (array_slice(is_array($link['actions'] ?? null) ? $link['actions'] : [], 0, 3) as $a) {
            $value = psAction($a);
            if ($value !== null) $actions[] = $value;
        }
        $main = psAction($link['main_button'] ?? null);
    } elseif (psUrl($raw)) {
        $main = psAction(['text' => 'Open', 'url' => $raw]);
    }
    $str = static function ($v): array { return ['stringValue' => (string)($v ?? '')]; };
    return [
        'id' => ['integerValue' => (string)$row['id']],
        'title' => $str($row['title']), 'titleHi' => $str($row['title_hi'] ?? ''),
        'message' => $str($row['message']), 'messageHi' => $str($row['message_hi'] ?? ''),
        'type' => $str(($row['type'] ?? '') ?: 'general'),
        'icon' => $str(($row['icon'] ?? '') ?: 'fa-bell'),
        'imageUrl' => $str(psUrl($row['image_url'] ?? null) ? $row['image_url'] : ''),
        'actions' => ['arrayValue' => ['values' => $actions]],
        'mainButton' => $main ?? ['nullValue' => null],
        'timer' => psTimerField($row, $raw, $link),
        'createdAt' => psTimestamp($row['created_unix']),
        'updatedAt' => psTimestamp($row['updated_unix']),
        'expiresAt' => psTimestamp($row['expires_unix'])
    ];
}

/* The existing writers lock notifications/outbox rows. Use the same order
 * for retries and re-read the revision under lock before any remote write.
 * Network operations are outside the original admin mutation transaction,
 * but inside this short, bounded retry transaction to serialize writers.
 */
function psRetry(PDO $conn, int $limit = PJMC_SYNC_BATCH): array {
    $limit = max(1, min(PJMC_SYNC_BATCH, $limit));
    $result = ['selected' => 0, 'confirmed' => 0, 'upserts' => 0, 'deletes' => 0,
        'failed' => 0, 'message' => 'No pending operations.'];
    $q = $conn->query("SELECT notification_id, student_id FROM notification_firestore_outbox
        WHERE applied_revision < revision
        ORDER BY attempts ASC, queued_at ASC, notification_id ASC, student_id ASC LIMIT " . $limit);
    $pairs = $q->fetchAll(PDO::FETCH_ASSOC); $q->closeCursor();
    $result['selected'] = count($pairs);
    if (!$pairs) return $result;
    usort($pairs, static function ($a, $b) {
        return ((int)$a['notification_id'] <=> (int)$b['notification_id'])
            ?: ((int)$a['student_id'] <=> (int)$b['student_id']);
    });
    $pending = []; $writes = []; $upserts = []; $rows = [];
    try {
        // Get OAuth token before locking any SQL rows.
        pjmcFsAccessToken();
        $conn->beginTransaction();
        $source = $conn->prepare("SELECT n.*, UNIX_TIMESTAMP(n.created_at) AS created_unix,
            UNIX_TIMESTAMP(COALESCE(n.updated_at,n.created_at)) AS updated_unix,
            UNIX_TIMESTAMP(LEAST(COALESCE(n.expires_at, DATE_ADD(n.created_at, INTERVAL 5 DAY)),
                DATE_ADD(n.created_at, INTERVAL 5 DAY))) AS expires_unix
            FROM notifications n WHERE id=? FOR UPDATE");
        $lock = $conn->prepare('SELECT operation,revision,applied_revision FROM notification_firestore_outbox
            WHERE notification_id=? AND student_id=? FOR UPDATE');
        foreach ($pairs as $pair) {
            $id = (int)$pair['notification_id']; $sid = (int)$pair['student_id'];
            if (!array_key_exists($id, $rows)) {
                $source->execute([$id]); $rows[$id] = $source->fetch(PDO::FETCH_ASSOC) ?: null; $source->closeCursor();
            }
            $lock->execute([$id,$sid]); $state = $lock->fetch(PDO::FETCH_ASSOC); $lock->closeCursor();
            if (!$state || (int)$state['applied_revision'] >= (int)$state['revision']) continue;
            $name = pjmcFsNotificationName($sid,$id);
            $row = $rows[$id];
            // Never recreate a deleted, missing or expired notification.
            $delete = $state['operation'] === 'delete' || !$row || !empty($row['deleted_at'])
                || (int)$row['expires_unix'] <= time();
            $pending[$name] = ['id'=>$id, 'sid'=>$sid, 'rev'=>(int)$state['revision'],
                'op'=>$state['operation'], 'delete'=>$delete];
            if ($delete) {
                $writes[] = ['delete'=>$name];
            } else {
                $upserts[$name] = psContentFields($row);
            }
        }
        if ($upserts) {
            $docs = pjmcFsRequest('POST', ':batchGet', ['documents'=>array_keys($upserts)]);
            $byName = [];
            foreach ($docs as $entry) {
                if (isset($entry['found']['name'], $entry['found']['updateTime'])) {
                    $byName[$entry['found']['name']] = $entry['found'];
                } elseif (isset($entry['missing'])) {
                    $byName[$entry['missing']] = null;
                }
            }
            $read = $conn->prepare('SELECT UNIX_TIMESTAMP(read_at) FROM notification_reads
                WHERE notification_id=? AND student_id=? LIMIT 1');
            foreach ($upserts as $name=>$fields) {
                if (!array_key_exists($name,$byName)) throw new RuntimeException('Incomplete Firestore lookup.');
                if ($byName[$name] !== null) {
                    // Existing document: preserve isRead and readAt even during retry.
                    $writes[] = ['update'=>['name'=>$name,'fields'=>$fields],
                        'updateMask'=>['fieldPaths'=>array_keys($fields)],
                        'currentDocument'=>['updateTime'=>$byName[$name]['updateTime']]];
                } else {
                    // New/missing document: initialize from legacy web read history.
                    $p = $pending[$name];
                    $read->execute([$p['id'],$p['sid']]); $at = $read->fetchColumn(); $read->closeCursor();
                    $isRead = $at !== false && (int)$at > 0;
                    $fields['isRead'] = ['booleanValue'=>$isRead];
                    $fields['readAt'] = $isRead ? psTimestamp($at) : ['nullValue'=>null];
                    $writes[] = ['update'=>['name'=>$name,'fields'=>$fields], 'currentDocument'=>['exists'=>false]];
                }
            }
        }
        if ($writes) {
            $ack = pjmcFsCommit($writes);
            if (!isset($ack['writeResults']) || !is_array($ack['writeResults']) || count($ack['writeResults']) !== count($writes)) {
                throw new RuntimeException('Incomplete Firestore write acknowledgement.');
            }
            $done = $conn->prepare("UPDATE notification_firestore_outbox
                SET push_target_revision=CASE WHEN ?='delete' THEN revision ELSE push_target_revision END, applied_revision=?, operation=?, attempts=attempts+1, last_error=NULL, synced_at=NOW()
                WHERE notification_id=? AND student_id=? AND revision=? AND operation=? AND applied_revision<revision");
            foreach ($pending as $p) {
                $done->execute([$p['delete'] ? 'delete' : 'upsert', $p['rev'], $p['delete'] ? 'delete' : 'upsert', $p['id'], $p['sid'], $p['rev'], $p['op']]);
                if ($done->rowCount() !== 1) throw new RuntimeException('Outbox revision changed.');
            }
        }
        $conn->commit();
        $result['confirmed'] = count($writes);
        $result['upserts'] = count($upserts);
        $result['deletes'] = count($writes) - count($upserts);
        $result['message'] = 'Batch completed. Only acknowledged operations marked synced.';
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log('PJMC Firestore retry: '.$e->getMessage());
        // Do not overwrite a newer queued revision after an uncertain request.
        $result['failed'] = count($pending) ?: count($pairs);
        $result['message'] = 'Batch not confirmed. Pending operations retained. Retry after checking connectivity.';
        // Controlled error text only: never display tokens or raw Google replies.
        $reason = 'Sync unconfirmed; retry required.';
        if (preg_match('/^Google request failed \(HTTP [0-9]{3}\)\.$/', $e->getMessage())) $reason = $e->getMessage();
        try {
            $fail = $conn->prepare('UPDATE notification_firestore_outbox SET attempts=attempts+1,last_error=?
                WHERE notification_id=? AND student_id=? AND revision=? AND operation=? AND applied_revision<revision');
            foreach ($pending as $p) $fail->execute([$reason,$p['id'],$p['sid'],$p['rev'],$p['op']]);
        } catch (Throwable $ignored) { error_log('PJMC retry status update failed.'); }
    }
    return $result;
}

function psStats(PDO $conn): array {
    $q = $conn->query("SELECT COUNT(*) AS total,
        COALESCE(SUM(applied_revision < revision),0) AS pending,
        COALESCE(SUM(applied_revision >= revision),0) AS synced,
        COALESCE(SUM(applied_revision < revision AND operation='upsert'),0) AS upserts,
        COALESCE(SUM(applied_revision < revision AND operation='delete'),0) AS deletes,
        COALESCE(SUM(applied_revision < revision AND last_error IS NOT NULL),0) AS errors
        FROM notification_firestore_outbox");
    $stats = $q->fetch(PDO::FETCH_ASSOC); $q->closeCursor();
    return array_map('intval', $stats ?: []);
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET','POST'],true)) { header('Allow: GET, POST'); http_response_code(405); exit; }
if (empty($_SESSION['pjmc_firestore_sync_csrf'])) $_SESSION['pjmc_firestore_sync_csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['pjmc_firestore_sync_csrf'];
if ($method === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';
    if (!is_string($token) || !hash_equals($csrf,$token) || !in_array($action, ['retry','auto_retry'], true)) {
        http_response_code(403); exit('Invalid request.');
    }
    if ($action === 'auto_retry') {
        header('Content-Type: application/json; charset=utf-8');
        // One attempt on an actual admin list visit, never a cron or timer loop.
        // Retain PHP session lock so repeated tabs in the same session serialize.
        $now = time();
        if ($now - (int)($_SESSION['pjmc_auto_retry_last'] ?? 0) < 120) {
            echo json_encode(['ok'=>true,'state'=>'cooldown','message'=>'Retry cooling down. Manual sync remains available.']); exit;
        }
        $_SESSION['pjmc_auto_retry_last'] = $now;
        try {
            $cleanup = pcMaintenance($conn);
            $before = psStats($conn);
            $pushBefore = pjmcPushPending($conn);
            if (empty($before['pending']) && !$pushBefore) {
                echo json_encode(['ok'=>true,'state'=>'idle','firestore_pending'=>0,'push_pending'=>0,'cleanup'=>$cleanup]); exit;
            }
            // Small batch on ordinary visits; full batch remains available manually.
            $r = psRetry($conn, 5);
            $push = pjmcPushFlush($conn);
            $after = psStats($conn);
            echo json_encode(['ok'=>true,'state'=>'attempted',
                'confirmed'=>(int)$r['confirmed'],'failed'=>(int)$r['failed'],'cleanup'=>$cleanup,
                'push_accepted'=>(int)$push['accepted'],'push_skipped'=>(int)$push['skipped'],
                'push_failed'=>(int)$push['failed'],
                'firestore_pending'=>(int)$after['pending'],'push_pending'=>pjmcPushPending($conn)]);
        } catch (Throwable $e) {
            error_log('PJMC activity retry unavailable.');
            http_response_code(503);
            echo json_encode(['ok'=>false,'state'=>'error','message'=>'Retry unavailable. Check Sync Manager.']);
        }
        exit;
    }
    $_SESSION['pjmc_auto_retry_last'] = time();
    try { $cleanup=pcMaintenance($conn); $result=psRetry($conn); $result['message'] .= pjmcPushSummary($conn).pcSummary($cleanup); $_SESSION['pjmc_firestore_sync_result']=$result; }
    catch (Throwable $e) {
        error_log('PJMC sync request: '.$e->getMessage());
        $_SESSION['pjmc_firestore_sync_result'] = ['confirmed'=>0,'failed'=>1,'message'=>'Unable to start sync. Check server configuration.'];
    }
    unset($_SESSION['pjmc_firestore_sync_csrf']);
    header('Location: firestore_sync.php',true,303); exit;
}
$result = $_SESSION['pjmc_firestore_sync_result'] ?? null;
unset($_SESSION['pjmc_firestore_sync_result']);
$stats = null; $rows = []; $loadError = false;
try {
    $stats = psStats($conn); $stats['push_pending']=pjmcPushPending($conn);
    $q = $conn->query("SELECT notification_id,student_id,operation,revision,applied_revision,attempts,last_error,queued_at
        FROM notification_firestore_outbox WHERE applied_revision<revision
        ORDER BY attempts ASC,queued_at ASC,notification_id ASC,student_id ASC LIMIT 100");
    $rows = $q->fetchAll(PDO::FETCH_ASSOC); $q->closeCursor();
} catch (Throwable $e) { $loadError = true; error_log('PJMC sync stats: '.$e->getMessage()); }
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Firestore Sync Manager | PJMC</title>
<link rel="stylesheet" href="../assets/css/admin.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<style>
.pj-sync{--ink:#263248;--muted:#6f7d94;--blue:#5367df;max-width:1100px;margin:24px auto;padding:18px;color:var(--ink);font-family:'Segoe UI',Arial,sans-serif;box-sizing:border-box}
.pj-sync *{box-sizing:border-box}.pj-sync-shell{background:radial-gradient(circle at top left,#dae7ff,transparent 52%),radial-gradient(circle at bottom right,#eee0ff,transparent 55%),#eef3fa;padding:24px;border-radius:28px}
.pj-sync-hero{background:linear-gradient(130deg,#5267df,#8666d9);color:white;padding:25px;border-radius:22px;display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap}.pj-sync-hero h1{font-size:25px;margin:0 0 8px}.pj-sync-hero p{font-size:13px;margin:0;color:#f0efff}.pj-sync-hero a{color:white;text-decoration:none;border:1px solid #ffffff70;border-radius:12px;padding:11px 14px}
.pj-sync-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:18px 0}.pj-sync-card,.pj-sync-panel{background:rgba(255,255,255,.78);border:1px solid white;border-radius:20px;padding:18px;box-shadow:0 8px 22px #40537b12;backdrop-filter:blur(14px)}.pj-sync-card small{color:var(--muted);font-size:12px}.pj-sync-num{font-size:30px;font-weight:800;margin-top:6px}.pj-sync-panel h2{font-size:18px;margin:0 0 10px}.pj-sync-panel p{font-size:13px;color:var(--muted);line-height:1.6}.pj-sync-btn{border:0;border-radius:12px;background:var(--blue);color:white;font-weight:700;padding:13px 18px;cursor:pointer}.pj-sync-btn:disabled{opacity:.5;cursor:not-allowed}.pj-sync-note{padding:14px;border-radius:13px;margin:16px 0;background:#e7ecff;color:#344575;line-height:1.6;font-size:13px}.pj-sync-warn{background:#fff0e2;color:#93511f}.pj-sync-scroll{overflow:auto;margin-top:14px}.pj-sync table{width:100%;border-collapse:collapse;font-size:12px;white-space:nowrap}.pj-sync th,.pj-sync td{text-align:left;padding:11px 9px;border-bottom:1px solid #e0e6f0}.pj-sync th{color:var(--muted)}.pj-sync td:last-child{white-space:normal;min-width:160px}.pj-sync-empty{text-align:center;padding:30px;color:var(--muted)}.pj-sync-tag{padding:5px 9px;background:#e8edff;color:#4557b7;border-radius:8px;font-weight:600}.pj-sync-tag.del{background:#ffe5eb;color:#b63550}
@media(max-width:650px){.pj-sync{margin:8px auto;padding:8px}.pj-sync-shell{padding:12px}.pj-sync-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.pj-sync-card,.pj-sync-panel{padding:14px}.pj-sync-hero{padding:18px}.pj-sync-hero h1{font-size:20px}.pj-sync-num{font-size:25px}}
</style></head><body>
<?php include '../includes/sidebar.php'; ?>
<div class="main-content"><?php include '../includes/topbar.php'; ?>
<main class="pj-sync"><div class="pj-sync-shell">
<div class="pj-sync-hero"><div><h1><i class="fa-solid fa-cloud-arrow-up"></i> Firestore Sync Manager</h1><p>PJMC Notifications · pjmc-live-chat · Web + Native</p></div><a href="index.php">← Notifications</a></div>
<?php if ($loadError): ?><div class="pj-sync-note pj-sync-warn">Cannot load outbox. Verify the SQL table and database configuration.</div><?php endif; ?>
<?php if (is_array($result)): ?><div class="pj-sync-note <?= !empty($result['failed']) ? 'pj-sync-warn' : '' ?>">
<strong><?= psEscape($result['message'] ?? '') ?></strong><br>Confirmed: <?= (int)($result['confirmed'] ?? 0) ?> · Upserts: <?= (int)($result['upserts'] ?? 0) ?> · Removals: <?= (int)($result['deletes'] ?? 0) ?> · Unconfirmed: <?= (int)($result['failed'] ?? 0) ?>
</div><?php endif; ?>
<div class="pj-sync-grid">
<?php foreach (['total'=>'Total recipient records','synced'=>'Confirmed','pending'=>'Pending','upserts'=>'Pending create / edit','deletes'=>'Pending delete','errors'=>'Pending with errors','push_pending'=>'Tray push pending'] as $k=>$label): ?>
<div class="pj-sync-card"><small><?= psEscape($label) ?></small><div class="pj-sync-num"><?= $stats === null ? '—' : number_format($stats[$k] ?? 0) ?></div></div>
<?php endforeach; ?></div>
<section class="pj-sync-panel"><h2>Retry pending operations</h2><p>Processes up to <?= PJMC_SYNC_BATCH ?> student inbox records per request. Existing Firestore read status is preserved. Expired or deleted notifications are removed instead of recreated. Also retries queued tray edits and removals (FCM acceptance is not delivery).</p>
<form method="post" action="firestore_sync.php" onsubmit="this.querySelector('button').disabled=true; this.querySelector('button').textContent='Syncing…';">
<input type="hidden" name="csrf_token" value="<?= psEscape($csrf) ?>"><input type="hidden" name="action" value="retry">
<button type="submit" class="pj-sync-btn" <?= $loadError ? 'disabled' : '' ?>><i class="fa-solid fa-rotate"></i> Retry &amp; Cleanup</button>
</form><p>The notification management page attempts one small retry per visit (120-second session cooldown). No scheduled background worker. Use this button for additional batches. Expired tracked notices are queued for deletion; SQL content and read history are purged only after confirmed deletion, completed push queue and a seven-day grace period. Untracked legacy notices and shared image files are retained.</p>
</section>
<section class="pj-sync-panel" style="margin-top:16px"><h2>Pending queue</h2><p>Showing up to 100 pending recipient records. Counts refer to inbox copies, not unique announcements.</p>
<?php if (!$rows): ?><div class="pj-sync-empty"><?= $loadError ? 'Queue unavailable.' : 'No pending records.' ?></div><?php else: ?>
<div class="pj-sync-scroll"><table><thead><tr><th>Notification</th><th>Student</th><th>Operation</th><th>Revision</th><th>Attempts</th><th>Queued</th><th>Last error</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td>#<?= (int)$r['notification_id'] ?></td><td><?= (int)$r['student_id'] ?></td><td><span class="pj-sync-tag <?= $r['operation']==='delete' ? 'del' : '' ?>"><?= psEscape($r['operation']) ?></span></td><td><?= psEscape($r['applied_revision']) ?> / <?= psEscape($r['revision']) ?></td><td><?= (int)$r['attempts'] ?></td><td><?= psEscape($r['queued_at']) ?></td><td><?= psEscape($r['last_error'] ?? '—') ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>
</div></main></div></body></html>
