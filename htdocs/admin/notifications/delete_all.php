<?php
/* PJMC Delete All — MySQL soft delete + Firestore outbox. */
error_reporting(E_ALL);
ini_set('display_errors', '0');
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}
require_once __DIR__ . '/../../config.php';
define('PJMC_NOTIFICATION_PUSH_INTERNAL', true);
require_once __DIR__ . '/notification_push_sync.php';
header('Cache-Control: no-store');
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

/* Same recipient ledger and locking convention as delete.php. */
function pjmcQueueNotificationDelete(PDO $conn, array $notification): void {
    $id = (int)$notification['id'];
    $q = $conn->prepare('SELECT student_id FROM notification_firestore_outbox
        WHERE notification_id=? ORDER BY student_id FOR UPDATE');
    $q->execute([$id]);
    $ids = $q->fetchAll(PDO::FETCH_COLUMN);
    $q->closeCursor();
    if ($ids) {
        $q = $conn->prepare("UPDATE notification_firestore_outbox
            SET operation='delete', push_target_revision=revision+1, push_attempts=0, revision=revision+1, attempts=0,
                last_error=NULL, queued_at=NOW(), synced_at=NULL
            WHERE notification_id=?");
        $q->execute([$id]);
        return;
    }

    // Legacy notification without a recipient ledger: use its current audience.
    if ((int)($notification['student_id'] ?? 0) > 0) {
        $ids = [(int)$notification['student_id']];
    } else {
        $q = $conn->prepare('SELECT id FROM students
            WHERE (? IS NULL OR FIND_IN_SET(class, ?) > 0) ORDER BY id');
        $q->execute([$notification['class'], $notification['class']]);
        $ids = $q->fetchAll(PDO::FETCH_COLUMN);
        $q->closeCursor();
    }
    $q = $conn->prepare("INSERT INTO notification_firestore_outbox
        (notification_id, student_id, operation, revision, applied_revision, push_target_revision)
        VALUES (?, ?, 'delete', 1, 0, 1)");
    foreach ($ids as $sid) {
        if ((int)$sid > 0) $q->execute([$id, (int)$sid]);
    }
}


/* Retry only pending delete operations for soft-deleted notifications.
   No collection-wide delete: chat, status, announcements and new messages
   are never touched. Process a bounded number per request. */
function pjmcDeleteAllPublish(PDO $conn): int {
    require_once __DIR__ . '/firebase_notification.php';
    $started = microtime(true);
    $confirmed = 0;
    $q = $conn->query("SELECT o.notification_id, o.student_id
        FROM notification_firestore_outbox o
        INNER JOIN notifications n ON n.id=o.notification_id
        WHERE n.deleted_at IS NOT NULL AND o.operation='delete'
          AND o.applied_revision<o.revision
        ORDER BY o.notification_id, o.student_id LIMIT 150");
    $pairs = $q->fetchAll(PDO::FETCH_ASSOC);
    $q->closeCursor();
    foreach (array_chunk($pairs, 50) as $batch) {
        if (microtime(true) - $started > 12) break;
        $pending = [];
        $writes = [];
        try {
            $conn->beginTransaction();
            $notificationLock = $conn->prepare('SELECT deleted_at FROM notifications WHERE id=? FOR UPDATE');
            $outboxLock = $conn->prepare('SELECT operation, revision, applied_revision
                FROM notification_firestore_outbox WHERE notification_id=? AND student_id=? FOR UPDATE');
            $lastId = 0;
            $deleted = false;
            foreach ($batch as $pair) {
                $id = (int)$pair['notification_id'];
                $sid = (int)$pair['student_id'];
                if ($id !== $lastId) {
                    $notificationLock->execute([$id]);
                    $row = $notificationLock->fetch(PDO::FETCH_ASSOC);
                    $notificationLock->closeCursor();
                    $deleted = $row && !empty($row['deleted_at']);
                    $lastId = $id;
                }
                if (!$deleted) continue;
                $outboxLock->execute([$id, $sid]);
                $state = $outboxLock->fetch(PDO::FETCH_ASSOC);
                $outboxLock->closeCursor();
                if (!$state || $state['operation'] !== 'delete' ||
                    (int)$state['applied_revision'] >= (int)$state['revision']) continue;
                $pending[] = [$id, $sid, (int)$state['revision']];
                $writes[] = ['delete' => pjmcFsNotificationName($sid, $id)];
            }
            if ($writes) {
                $result = pjmcFsCommit($writes);
                if (!isset($result['writeResults']) || !is_array($result['writeResults']) ||
                    count($result['writeResults']) !== count($writes)) {
                    throw new RuntimeException('Firestore delete acknowledgement incomplete.');
                }
                $done = $conn->prepare("UPDATE notification_firestore_outbox
                    SET applied_revision=?, attempts=attempts+1, last_error=NULL, synced_at=NOW()
                    WHERE notification_id=? AND student_id=? AND revision=?
                      AND operation='delete' AND applied_revision<revision");
                foreach ($pending as [$id, $sid, $rev]) {
                    $done->execute([$rev, $id, $sid, $rev]);
                }
            }
            $conn->commit();
            $confirmed += count($writes);
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            error_log('PJMC Delete All Firestore sync: '.$e->getMessage());
            try {
                $fail = $conn->prepare("UPDATE notification_firestore_outbox
                    SET attempts=attempts+1, last_error=?
                    WHERE notification_id=? AND student_id=? AND revision=?
                      AND operation='delete' AND applied_revision<revision");
                foreach ($pending as [$id, $sid, $rev]) {
                    $fail->execute(['Delete unconfirmed; retry required.', $id, $sid, $rev]);
                }
            } catch (Throwable $ignored) { error_log('PJMC Delete All outbox status failed.'); }
            break;
        }
    }
    return $confirmed;
}

function pjmcDeleteAllPending(PDO $conn): int {
    return (int)$conn->query("SELECT COUNT(*) FROM notification_firestore_outbox o
        INNER JOIN notifications n ON n.id=o.notification_id
        WHERE n.deleted_at IS NOT NULL AND o.operation='delete'
          AND o.applied_revision<o.revision")->fetchColumn();
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET','POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method Not Allowed');
}
if (empty($_SESSION['notification_delete_all_csrf'])) {
    $_SESSION['notification_delete_all_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['notification_delete_all_csrf'];

if ($method === 'POST') {
    $receivedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($receivedToken) || !hash_equals($csrfToken, $receivedToken)) {
        http_response_code(403);
        exit('Invalid Security Token');
    }
    $retryOnly = ($_POST['retry_pending'] ?? '') === '1';
    if (!$retryOnly && ($_POST['confirm_delete'] ?? '') !== '1') {
        $_SESSION['error'] = 'Delete confirmation required.';
        header('Location: delete_all.php', true, 303);
        exit;
    }
    $deletedCount = 0;
    try {
        if (!$retryOnly) {
            // Queue and soft delete together. Roll back BOTH on failure.
            $conn->beginTransaction();
            $q = $conn->query('SELECT id, student_id, class FROM notifications
                WHERE deleted_at IS NULL ORDER BY id FOR UPDATE');
            $rows = $q->fetchAll(PDO::FETCH_ASSOC);
            $q->closeCursor();
            $delete = $conn->prepare('UPDATE notifications SET deleted_at=CURRENT_TIMESTAMP,
                updated_at=CURRENT_TIMESTAMP WHERE id=? AND deleted_at IS NULL');
            foreach ($rows as $row) {
                $delete->execute([(int)$row['id']]);
                if ($delete->rowCount() !== 1) throw new RuntimeException('Notification state changed.');
                pjmcQueueNotificationDelete($conn, $row);
                $deletedCount++;
            }
            $conn->commit();
        }
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log('PJMC Delete All SQL: '.$e->getMessage());
        $_SESSION['error'] = 'Unable to delete notifications. No confirmed database change.';
        header('Location: index.php', true, 303);
        exit;
    }
    // Network work is after the durable database commit.
    $confirmed = 0;
    $pending = null;
    try {
        $confirmed = pjmcDeleteAllPublish($conn);
    } catch (Throwable $e) {
        error_log('PJMC Delete All connector: '.$e->getMessage());
    }
    try { $pending = pjmcDeleteAllPending($conn); }
    catch (Throwable $e) { error_log('PJMC Delete All pending count unavailable.'); }
    unset($_SESSION['notification_delete_all_csrf']);
    $_SESSION['success'] = ($retryOnly ? 'Pending delete retry completed.' :
        $deletedCount.' notifications deleted from MySQL.') .
        ' | Firestore confirmed this run: '.$confirmed .
        ' | Firestore pending: '.($pending === null ? 'Unknown' : $pending) .
        ($pending !== 0 ? ' | Open Delete All to retry pending removals.' : '') . pjmcPushSummary($conn);
    header('Location: index.php', true, 303);
    exit;
}
$totalNotifications = (int)$conn->query('SELECT COUNT(*) FROM notifications WHERE deleted_at IS NULL')->fetchColumn();
$pendingDeletes = null;
try { $pendingDeletes = pjmcDeleteAllPending($conn); }
catch (Throwable $e) { error_log('PJMC Delete All pending count unavailable.'); }
function pjmcDeleteAllEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Delete All Notifications | PJMC</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<style>
* { box-sizing: border-box; }
body { margin:0; padding:18px; min-height:100vh; display:flex; align-items:center; justify-content:center;
    font-family:'Segoe UI',Arial,sans-serif; background:radial-gradient(circle at 10% 10%,#dce6ff,transparent 50%),radial-gradient(circle at 90% 90%,#ffdae3,transparent 50%),#eef2f9; }
.glass-card { width:100%; max-width:450px; padding:30px; border-radius:28px; background:rgba(255,255,255,.75);
    backdrop-filter:blur(25px); -webkit-backdrop-filter:blur(25px); border:1px solid rgba(255,255,255,.95); box-shadow:0 20px 60px rgba(45,60,100,.12); text-align:center; }
.delete-icon { width:80px; height:80px; display:grid; place-items:center; margin:0 auto 20px; border-radius:25px; background:#ffe3e8; color:#e53950; font-size:30px; }
h2 { margin:0 0 12px; color:#263248; font-size:23px; }
.description { color:#758198; font-size:14px; line-height:1.7; }
.count-box { margin:22px 0; padding:20px; border-radius:20px; background:rgba(255,255,255,.8); border:1px solid #e1e7f0; }
.count-number { font-size:40px; font-weight:800; color:#e53950; }
.count-label { margin-top:5px; color:#758198; font-size:13px; }
.warning { padding:15px; background:#fff0f2; border-radius:15px; color:#b52a40; font-size:13px; line-height:1.7; }
.confirm-box { margin-top:20px; display:flex; align-items:flex-start; gap:10px; text-align:left; font-size:13px; color:#526079; }
.confirm-box input { width:18px; height:18px; flex-shrink:0; accent-color:#e53950; }
.buttons { display:flex; gap:10px; margin-top:24px; }
.cancel-btn,.delete-btn { flex:1; padding:15px 10px; border:none; border-radius:14px; font-size:14px; font-weight:700; text-decoration:none; cursor:pointer; }
.cancel-btn { background:#e7edf7; color:#526079; }
.delete-btn { background:linear-gradient(135deg,#f05265,#d92343); color:white; box-shadow:0 8px 22px rgba(217,35,67,.22); }
.delete-btn:disabled { opacity:.4; cursor:not-allowed; box-shadow:none; }
.error-box { padding:12px; margin-bottom:15px; border-radius:12px; background:#ffe3e8; color:#b52a40; font-size:13px; }
.sync-box { margin-top:18px; border-radius:15px; background:#eef2ff; padding:15px; color:#40537b; font-size:13px; line-height:1.6; }
.retry-btn { border:0; border-radius:12px; background:#5367e9; color:#fff; font-weight:700; padding:12px; cursor:pointer; width:100%; margin-top:10px; }
</style>
</head>
<body>
<div class="glass-card">
    <div class="delete-icon"><i class="fa-solid fa-trash-can"></i></div>
    <h2>Delete All Notifications?</h2>
    <p class="description">This action removes all active notifications from the Web list and queues their removal from Firestore.</p>
    <?php if (!empty($_SESSION['error'])): ?>
        <div class="error-box"><?= pjmcDeleteAllEscape($_SESSION['error']) ?></div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>
    <div class="count-box">
        <div class="count-number"><?= $totalNotifications ?></div>
        <div class="count-label">Total Notifications</div>
    </div>
    <div class="warning"><i class="fa-solid fa-triangle-exclamation"></i>
        All personal, class and common notifications will be removed from the active notification list. Chat and status data are not affected.
    </div>
    <form method="POST" action="delete_all.php" id="deleteAllForm">
        <input type="hidden" name="csrf_token" value="<?= pjmcDeleteAllEscape($csrfToken) ?>">
        <label class="confirm-box">
            <input type="checkbox" name="confirm_delete" id="confirmDelete" value="1" required>
            <span>I confirm that I want to delete all notifications.</span>
        </label>
        <div class="buttons">
            <a href="index.php" class="cancel-btn">Cancel</a>
            <button type="submit" id="deleteButton" class="delete-btn" disabled><i class="fa-solid fa-trash"></i> Delete All</button>
        </div>
    </form>
    <div class="sync-box">
        Firestore pending removals: <strong><?= $pendingDeletes === null ? 'Unknown' : $pendingDeletes ?></strong>
        <?php if ($pendingDeletes === null || $pendingDeletes > 0): ?>
            <form method="POST" action="delete_all.php">
                <input type="hidden" name="csrf_token" value="<?= pjmcDeleteAllEscape($csrfToken) ?>">
                <input type="hidden" name="retry_pending" value="1">
                <button type="submit" class="retry-btn">Retry Pending Deletes</button>
            </form>
            <small>Retries previous removals only. Does not delete active notifications.</small>
        <?php endif; ?>
    </div>
</div>
<script>
const confirmDelete = document.getElementById('confirmDelete');
const deleteButton = document.getElementById('deleteButton');
const totalNotifications = <?= $totalNotifications ?>;
confirmDelete.addEventListener('change', function () {
    deleteButton.disabled = !this.checked || totalNotifications === 0;
});
document.getElementById('deleteAllForm').addEventListener('submit', function(event) {
    if (!confirmDelete.checked || totalNotifications === 0 || deleteButton.disabled) { event.preventDefault(); return; }
    deleteButton.disabled = true;
});
</script>
</body>
</html>
