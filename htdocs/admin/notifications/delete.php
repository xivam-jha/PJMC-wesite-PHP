<?php
/* PJMC Notification Delete — MySQL soft delete + Firestore outbox. */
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

function goBack($type, $message) {
    $_SESSION[$type] = $message;
    header('Location: index.php', true, 303);
    exit;
}
function escapeHtml($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* Must run inside the same transaction as the soft delete, with the
   notifications row locked. Retain send-time recipients, including students
   who have changed class or have since been removed from the students table. */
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

/* Immediate, bounded best-effort sync. Unconfirmed work remains durable.
   Delete writes have no exists precondition, so an absent document is OK.
   Row locks and revision checks prevent a normal overlapping sync from
   marking an unrelated revision complete. */
function pjmcPublishNotificationDelete(PDO $conn, int $id): int {
    require_once __DIR__ . '/firebase_notification.php';
    $started = microtime(true);
    $confirmed = 0;
    $q = $conn->prepare("SELECT student_id FROM notification_firestore_outbox
        WHERE notification_id=? AND operation='delete' AND applied_revision<revision
        ORDER BY student_id LIMIT 150");
    $q->execute([$id]);
    $ids = $q->fetchAll(PDO::FETCH_COLUMN);
    $q->closeCursor();
    foreach (array_chunk($ids, 50) as $batch) {
        if (microtime(true) - $started > 12) break;
        $pending = [];
        try {
            $conn->beginTransaction();
            $q = $conn->prepare('SELECT deleted_at FROM notifications WHERE id=? FOR UPDATE');
            $q->execute([$id]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            $q->closeCursor();
            if (!$row || empty($row['deleted_at'])) {
                $conn->rollBack();
                break;
            }
            $lock = $conn->prepare('SELECT operation,revision,applied_revision
                FROM notification_firestore_outbox WHERE notification_id=? AND student_id=? FOR UPDATE');
            $writes = [];
            foreach ($batch as $sid) {
                $sid = (int)$sid;
                $lock->execute([$id, $sid]);
                $state = $lock->fetch(PDO::FETCH_ASSOC);
                $lock->closeCursor();
                if (!$state || $state['operation'] !== 'delete' ||
                    (int)$state['applied_revision'] >= (int)$state['revision']) continue;
                $pending[] = [$sid, (int)$state['revision']];
                $writes[] = ['delete' => pjmcFsNotificationName($sid, $id)];
            }
            if ($writes) {
                $response = pjmcFsCommit($writes);
                if (!isset($response['writeResults']) || !is_array($response['writeResults']) ||
                    count($response['writeResults']) !== count($writes)) {
                    throw new RuntimeException('Firestore delete acknowledgement incomplete.');
                }
                $done = $conn->prepare("UPDATE notification_firestore_outbox
                    SET applied_revision=?, attempts=attempts+1, last_error=NULL, synced_at=NOW()
                    WHERE notification_id=? AND student_id=? AND revision=? AND operation='delete'
                    AND applied_revision<revision");
                foreach ($pending as [$sid, $revision]) $done->execute([$revision, $id, $sid, $revision]);
            }
            $conn->commit();
            $confirmed += count($writes);
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            error_log('PJMC Firestore delete sync: ' . $e->getMessage());
            try {
                $fail = $conn->prepare("UPDATE notification_firestore_outbox
                    SET attempts=attempts+1,last_error=?
                    WHERE notification_id=? AND student_id=? AND revision=? AND operation='delete'
                    AND applied_revision<revision");
                foreach ($pending as [$sid, $revision]) {
                    $fail->execute(['Delete unconfirmed; retry required.', $id, $sid, $revision]);
                }
            } catch (Throwable $ignored) { error_log('PJMC delete outbox status update failed.'); }
            break;
        }
    }
    return $confirmed;
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET','POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method Not Allowed');
}
$id = filter_var($method === 'POST' ? ($_POST['id'] ?? '') : ($_GET['id'] ?? ''),
    FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
if ($id === false) goBack('error', 'Invalid notification ID.');
if (empty($_SESSION['notification_delete_csrf'])) {
    $_SESSION['notification_delete_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['notification_delete_csrf'];
if ($method === 'POST' && (!is_string($_POST['csrf_token'] ?? null) ||
    !hash_equals($csrfToken, $_POST['csrf_token']))) {
    goBack('error', 'Invalid security token.');
}

$databaseSaved = false;
try {
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if ($method === 'POST') $conn->beginTransaction();
    $stmt = $conn->prepare('SELECT id,title,student_id,class FROM notifications
        WHERE id=? AND deleted_at IS NULL' . ($method === 'POST' ? ' FOR UPDATE' : ' LIMIT 1'));
    $stmt->execute([$id]);
    $notification = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    if (!$notification) {
        if ($conn->inTransaction()) $conn->rollBack();
        goBack('error', 'Notification not found or already deleted.');
    }
    if ($method === 'POST') {
        $delete = $conn->prepare('UPDATE notifications SET deleted_at=CURRENT_TIMESTAMP,
            updated_at=CURRENT_TIMESTAMP WHERE id=? AND deleted_at IS NULL');
        $delete->execute([$id]);
        if ($delete->rowCount() !== 1) throw new RuntimeException('Notification no longer active.');
        pjmcQueueNotificationDelete($conn, $notification);
        $conn->commit();
        $databaseSaved = true;
        $confirmed = 0;
        $pendingCount = null;
        try {
            $confirmed = pjmcPublishNotificationDelete($conn, $id);
        } catch (Throwable $e) {
            error_log('PJMC Firestore delete connection: '.$e->getMessage());
        }
        try {
            $q = $conn->prepare("SELECT COUNT(*) FROM notification_firestore_outbox
                WHERE notification_id=? AND operation='delete' AND applied_revision<revision");
            $q->execute([$id]);
            $pendingCount = (int)$q->fetchColumn();
            $q->closeCursor();
        } catch (Throwable $e) { error_log('PJMC delete pending count unavailable.'); }
        goBack('success', 'Notification deleted from MySQL. | Firestore confirmed: '.$confirmed.
            ' | Firestore pending: '.($pendingCount === null ? 'Unknown; check outbox' : $pendingCount).
            ($pendingCount !== 0 ? ' | Unconfirmed records require retry.' : '') . pjmcPushSummary($conn,$id));
    }
} catch (Throwable $e) {
    if ($conn->inTransaction()) $conn->rollBack();
    error_log('PJMC Notification Delete Error: '.$e->getMessage());
    goBack($databaseSaved ? 'success' : 'error', $databaseSaved
        ? 'Notification deleted from MySQL; Firestore status unconfirmed. Check outbox.'
        : 'Notification delete failed. No confirmed database change.');
}
if (!empty($notification['student_id'])) {
    $target = 'Student ID: '.(int)$notification['student_id'];
} elseif (!empty($notification['class'])) {
    $target = 'Class: '.$notification['class'];
} else {
    $target = 'All Students';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Delete Notification | PJMC</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<style>
* { box-sizing: border-box; }
body {
    margin: 0; min-height: 100vh; padding: 20px;
    display: flex; align-items: center; justify-content: center;
    font-family: Arial, sans-serif;
    background: radial-gradient(circle at top left,#dce5ff,transparent 55%),
                radial-gradient(circle at bottom right,#ffdfeb,transparent 55%), #eef3fa;
}
.glass-card {
    width: 100%; max-width: 460px; padding: 30px;
    background: rgba(255,255,255,.72); backdrop-filter: blur(25px);
    -webkit-backdrop-filter: blur(25px); border: 1px solid rgba(255,255,255,.95);
    border-radius: 28px; box-shadow: 0 20px 60px rgba(45,60,100,.13); text-align: center;
}
.delete-icon { width: 78px; height: 78px; display: grid; place-items: center;
    margin: 0 auto 20px; border-radius: 24px; background: #ffe4e8; color: #e53950; font-size: 30px; }
h2 { color: #263248; margin-bottom: 10px; }
.description { color: #778399; line-height: 1.6; font-size: 14px; }
.notification-info { text-align: left; padding: 18px; margin: 24px 0; background: rgba(255,255,255,.75);
    border: 1px solid #e1e7f0; border-radius: 17px; overflow-wrap: anywhere; }
.notification-title { font-weight: bold; color: #263248; margin-bottom: 10px; }
.notification-meta { font-size: 12px; color: #778399; line-height: 1.8; }
.warning { padding: 14px; border-radius: 14px; background: #fff0f0; color: #b52a40; font-size: 13px; line-height: 1.6; }
.buttons { display: flex; gap: 12px; margin-top: 24px; }
.cancel-btn,.delete-btn { flex: 1; padding: 15px; border-radius: 14px; border: none;
    text-decoration: none; font-size: 14px; font-weight: bold; cursor: pointer; }
.cancel-btn { background: #e7edf7; color: #526079; }
.delete-btn { background: linear-gradient(135deg,#f05265,#d92343); color: white;
    box-shadow: 0 8px 22px rgba(217,35,67,.2); }
.delete-btn:active { transform: scale(.98); }
.delete-btn:disabled { opacity: .65; cursor: wait; }
</style>
</head>
<body>
<div class="glass-card">
    <div class="delete-icon"><i class="fa-solid fa-trash-can"></i></div>
    <h2>Delete Notification?</h2>
    <p class="description">Are you sure you want to delete this notification?</p>
    <div class="notification-info">
        <div class="notification-title"><?= escapeHtml($notification['title']) ?></div>
        <div class="notification-meta">Notification ID: #<?= (int)$id ?><br>Target: <?= escapeHtml($target) ?></div>
    </div>
    <div class="warning"><i class="fa-solid fa-circle-exclamation"></i>
        This notification will be removed from the active Web list and queued for Firestore removal.
        Offline devices update when they reconnect after successful sync.
    </div>
    <form method="POST" action="delete.php" id="deleteForm">
        <input type="hidden" name="id" value="<?= (int)$id ?>">
        <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
        <div class="buttons">
            <a href="index.php" class="cancel-btn">Cancel</a>
            <button type="submit" class="delete-btn" id="deleteButton"><i class="fa-solid fa-trash"></i> Delete</button>
        </div>
    </form>
</div>
<script>
document.getElementById('deleteForm').addEventListener('submit', function() {
    const btn = document.getElementById('deleteButton');
    btn.disabled = true;
    btn.textContent = 'Deleting…';
});
</script>
</body>
</html>
