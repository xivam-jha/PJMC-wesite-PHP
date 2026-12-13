<?php
/* PJMC legacy notification migration: queue entire audiences atomically.
 * Firestore delivery is performed by the existing firestore_sync.php.
 * Never sends FCM, overwrites a queued operation, or changes read history.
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
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
const PJMC_MIGRATE_BATCH = 10;
// Match the existing five-day notification visibility policy.
const PM_ACTIVE = "n.deleted_at IS NULL AND n.created_at >= DATE_SUB(NOW(), INTERVAL 5 DAY)
    AND (n.expires_at IS NULL OR n.expires_at > NOW())";
const PM_AUDIENCE = "s.id > 0 AND (n.student_id IS NULL OR n.student_id=s.id)
    AND (n.class IS NULL OR FIND_IN_SET(s.class,n.class)>0)";
const PM_UNTRACKED = "NOT EXISTS (SELECT 1 FROM notification_firestore_outbox o WHERE o.notification_id=n.id)";
function pmEscape($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function pmCount(PDO $conn, string $sql): int {
    $q = $conn->query($sql); $count = (int)$q->fetchColumn(); $q->closeCursor(); return $count;
}
function pmStats(PDO $conn): array {
    return [
        'active' => pmCount($conn, 'SELECT COUNT(*) FROM notifications n WHERE '.PM_ACTIVE),
        'remaining' => pmCount($conn, 'SELECT COUNT(*) FROM notifications n WHERE '.PM_ACTIVE.' AND '.PM_UNTRACKED.' AND EXISTS (SELECT 1 FROM students s WHERE '.PM_AUDIENCE.')'),
        'no_recipients' => pmCount($conn, 'SELECT COUNT(*) FROM notifications n WHERE '.PM_ACTIVE.' AND '.PM_UNTRACKED.' AND NOT EXISTS (SELECT 1 FROM students s WHERE '.PM_AUDIENCE.')'),
        'pending' => pmCount($conn, "SELECT COUNT(*) FROM notification_firestore_outbox WHERE applied_revision<revision AND operation='upsert'"),
        'confirmed' => pmCount($conn, "SELECT COUNT(*) FROM notification_firestore_outbox WHERE applied_revision>=revision AND operation='upsert'")
    ];
}
function pmQueue(PDO $conn): array {
    $result = ['notifications'=>0,'recipients'=>0,'skipped'=>0,'failed'=>0];
    $q = $conn->query('SELECT n.id FROM notifications n WHERE '.PM_ACTIVE.' AND '.PM_UNTRACKED.
        ' AND EXISTS (SELECT 1 FROM students s WHERE '.PM_AUDIENCE.') ORDER BY n.id LIMIT '.PJMC_MIGRATE_BATCH);
    $ids = $q->fetchAll(PDO::FETCH_COLUMN); $q->closeCursor();
    // The edit/delete/retry writers also lock the notification before its outbox.
    $lock = $conn->prepare('SELECT n.id FROM notifications n WHERE n.id=? AND '.PM_ACTIVE.' FOR UPDATE');
    $existing = $conn->prepare('SELECT student_id FROM notification_firestore_outbox WHERE notification_id=? LIMIT 1 FOR UPDATE');
    $insert = $conn->prepare("INSERT INTO notification_firestore_outbox
        (notification_id, student_id, operation, revision, applied_revision, queued_at)
        SELECT n.id, s.id, 'upsert', 1, 0, NOW() FROM notifications n
        JOIN students s ON ".PM_AUDIENCE." WHERE n.id=? AND ".PM_ACTIVE." ORDER BY s.id");
    foreach ($ids as $rawId) {
        $id = (int)$rawId;
        try {
            $conn->beginTransaction();
            $lock->execute([$id]); $active = $lock->fetchColumn(); $lock->closeCursor();
            if (!$active) { $conn->rollBack(); $result['skipped']++; continue; }
            $existing->execute([$id]); $tracked = $existing->fetchColumn(); $existing->closeCursor();
            // Do not expand an existing send-time audience or resurrect deletes.
            if ($tracked !== false) { $conn->rollBack(); $result['skipped']++; continue; }
            // All recipients for a single notification are queued in one transaction.
            $insert->execute([$id]); $count = $insert->rowCount();
            $conn->commit();
            if ($count > 0) { $result['notifications']++; $result['recipients'] += $count; }
            else { $result['skipped']++; }
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            error_log('PJMC migration notification '.$id.': '.$e->getMessage());
            $result['failed']++;
        }
    }
    return $result;
}
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET','POST'], true)) { header('Allow: GET, POST'); http_response_code(405); exit; }
if (empty($_SESSION['pjmc_notification_migration_csrf'])) $_SESSION['pjmc_notification_migration_csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['pjmc_notification_migration_csrf'];
if ($method === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($csrf,$token) || ($_POST['action'] ?? '') !== 'queue_legacy') {
        http_response_code(403); exit('Invalid request.');
    }
    try { $_SESSION['pjmc_notification_migration_result'] = pmQueue($conn); }
    catch (Throwable $e) {
        error_log('PJMC migration: '.$e->getMessage());
        $_SESSION['pjmc_notification_migration_result'] = ['notifications'=>0,'recipients'=>0,'skipped'=>0,'failed'=>1];
    }
    unset($_SESSION['pjmc_notification_migration_csrf']);
    header('Location: migrate_notifications.php', true, 303); exit;
}
$result = $_SESSION['pjmc_notification_migration_result'] ?? null;
unset($_SESSION['pjmc_notification_migration_result']);
$stats = null;
try { $stats = pmStats($conn); }
catch (Throwable $e) { error_log('PJMC migration stats: '.$e->getMessage()); }
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Notification Migration | PJMC</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;padding:24px 14px;font-family:'Segoe UI',Arial,sans-serif;color:#263248;background:radial-gradient(ellipse at 0 0,#d9e5ff,transparent 55%),radial-gradient(ellipse at 100% 100%,#e8dcff,transparent 50%),#edf2fa}.shell{max-width:840px;margin:auto}.header{padding:26px;border-radius:24px;background:linear-gradient(135deg,#4c64dd,#8555d7);color:#fff;box-shadow:0 12px 30px #4859b12c}.header h1{font-size:25px;margin:10px 0 5px}.header p{margin:0;color:#f0edff;font-size:14px}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:16px 0}.glass{border:1px solid #fff;border-radius:20px;background:#ffffffb8;backdrop-filter:blur(20px);padding:20px;box-shadow:0 8px 25px #33446d0e}.metric{font-size:30px;font-weight:800;color:#5266c5;margin:8px 0 3px}.label{font-size:13px;color:#596980}.glass h2{font-size:19px;margin:0 0 10px}.glass p{font-size:14px;line-height:1.65;color:#596980}.actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:18px}.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:46px;padding:12px 18px;border:0;border-radius:13px;text-decoration:none;font-weight:700;font-size:14px;cursor:pointer;background:#5367df;color:#fff}.btn.secondary{background:#e6ebf8;color:#405486}.btn:disabled{opacity:.45;cursor:not-allowed}.notice{padding:14px 16px;border-radius:14px;background:#e8efff;color:#344878;font-size:14px;line-height:1.6;margin:16px 0}.error{background:#ffebee;color:#a72e47}.muted{font-size:12px;color:#64748b}.footer{margin:16px 0;text-align:center}@media(max-width:480px){.grid{gap:9px}.glass{padding:15px}.header{padding:22px}.actions .btn,.actions form{width:100%}.actions form .btn{width:100%}}
</style></head><body><main class="shell">
<header class="header"><i class="fa-solid fa-cloud-arrow-up fa-2x"></i><h1>Notification Migration</h1><p>PJMC · Legacy MySQL notifications to Firestore</p></header>
<?php if ($result !== null): ?>
<div class="notice <?= !empty($result['failed']) ? 'error' : '' ?>" role="status">
<strong>Queue result:</strong> <?= (int)$result['notifications'] ?> notifications · <?= (int)$result['recipients'] ?> recipient records queued · <?= (int)$result['skipped'] ?> skipped · <?= (int)$result['failed'] ?> failed. Queued records are not yet confirmed in Firestore.
</div>
<?php endif; ?>
<?php if ($stats === null): ?>
<div class="notice error">Unable to load migration statistics. Check the outbox table and server configuration.</div>
<?php else: ?>
<section class="grid" aria-label="Migration statistics">
<?php foreach (['active'=>'Active MySQL notifications','remaining'=>'Legacy notifications remaining','pending'=>'Pending upserts (all)','confirmed'=>'Confirmed upserts (all)','no_recipients'=>'Legacy without eligible recipients'] as $key=>$label): ?>
<div class="glass"><div class="metric"><?= $stats[$key] ?></div><div class="label"><?= pmEscape($label) ?></div></div>
<?php endforeach; ?>
</section>
<section class="glass"><h2><i class="fa-solid fa-database"></i> Queue old notifications</h2>
<p>Queues up to <?= PJMC_MIGRATE_BATCH ?> untracked notifications from the last five days, with all currently eligible recipients for each notification. Existing outbox records are left untouched. Expired and deleted records are excluded.</p>
<p>Read history is preserved by the existing Sync Manager when a new Firestore document is created. No old push notifications are sent again.</p>
<?php if ($stats['remaining'] === 0): ?><div class="notice">No eligible untracked notifications remain. Check pending operations in the Sync Manager.</div><?php endif; ?>
<div class="actions"><form method="post" action="migrate_notifications.php"><input type="hidden" name="csrf_token" value="<?= pmEscape($csrf) ?>"><input type="hidden" name="action" value="queue_legacy"><button type="submit" class="btn" <?= $stats['remaining'] === 0 ? 'disabled' : '' ?>><i class="fa-solid fa-layer-group"></i> Queue Legacy Notifications</button></form>
<a class="btn secondary" href="firestore_sync.php"><i class="fa-solid fa-rotate"></i> Open Sync Manager</a></div>
</section>
<?php endif; ?>
<div class="footer"><a class="btn secondary" href="index.php"><i class="fa-solid fa-arrow-left"></i> Back to Notifications</a><p class="muted">PJMC Admin · No chat or status data modified</p></div>
</main></body></html>
