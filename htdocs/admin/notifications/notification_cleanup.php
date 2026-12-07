<?php
/* PJMC retention maintenance. Internal include; never a public endpoint. */
if (!defined('PJMC_NOTIFICATION_PUSH_INTERNAL') || session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['admin_id'])) {
    http_response_code(403); exit;
}

// Same effective expiry as the Firestore producer. NOW() uses the database clock.
function pcExpired(): string {
    return "(n.created_at <= DATE_SUB(NOW(), INTERVAL 5 DAY) OR (n.expires_at IS NOT NULL AND n.expires_at <= NOW()))";
}
function pcPurgeCondition(): string {
    return "n.deleted_at <= DATE_SUB(NOW(), INTERVAL 7 DAY)
        AND EXISTS (SELECT 1 FROM notification_firestore_outbox o WHERE o.notification_id=n.id)
        AND NOT EXISTS (SELECT 1 FROM notification_firestore_outbox o WHERE o.notification_id=n.id
            AND (o.operation <> 'delete' OR o.applied_revision <> o.revision
            OR o.push_target_revision <> o.revision OR o.push_sent_revision < o.push_target_revision
            OR o.synced_at IS NULL OR o.synced_at > DATE_SUB(NOW(), INTERVAL 7 DAY)))";
}
/** One small transaction per notification; same lock order as edit/delete/retry. */
function pcMaintenance(PDO $conn): array {
    $out = ['queued'=>0,'purged'=>0,'legacy'=>0,'failed'=>0];
    // All three tables must support rollback before any destructive maintenance.
    $engine = $conn->query("SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('notifications','notification_reads','notification_firestore_outbox')
        AND UPPER(ENGINE)='INNODB'");
    $transactional = (int)$engine->fetchColumn() === 3; $engine->closeCursor();
    if (!$transactional) {
        $out['failed'] = 1;
        error_log('PJMC cleanup disabled: transactional tables required.');
        return $out;
    }
    $expired = pcExpired();
    $tracked = 'EXISTS (SELECT 1 FROM notification_firestore_outbox o WHERE o.notification_id=n.id)';
    $q = $conn->query("SELECT n.id FROM notifications n WHERE $expired AND n.deleted_at IS NULL AND $tracked ORDER BY n.created_at,n.id LIMIT 5");
    $ids = $q->fetchAll(PDO::FETCH_COLUMN); $q->closeCursor();
    foreach ($ids as $id) {
        try {
            $conn->beginTransaction();
            $q = $conn->prepare("SELECT n.id FROM notifications n WHERE n.id=? AND $expired AND n.deleted_at IS NULL FOR UPDATE");
            $q->execute([$id]); $exists = $q->fetchColumn(); $q->closeCursor();
            if (!$exists) { $conn->rollBack(); continue; }
            $q = $conn->prepare('SELECT student_id FROM notification_firestore_outbox WHERE notification_id=? ORDER BY student_id LIMIT 1 FOR UPDATE');
            $q->execute([$id]); $hasLedger = $q->fetchColumn() !== false; $q->closeCursor();
            if (!$hasLedger) { $conn->rollBack(); continue; }
            $q = $conn->prepare('UPDATE notifications SET deleted_at=NOW(),updated_at=NOW() WHERE id=? AND deleted_at IS NULL');
            $q->execute([$id]);
            if ($q->rowCount() !== 1) throw new RuntimeException('Expiry conflict.');
            // Queue a new revision atomically, even for already-synced upserts.
            $q = $conn->prepare("UPDATE notification_firestore_outbox SET operation='delete',push_target_revision=revision+1,
                push_attempts=0,revision=revision+1,attempts=0,last_error=NULL,queued_at=NOW(),synced_at=NULL
                WHERE notification_id=?");
            $q->execute([$id]);
            $conn->commit(); $out['queued']++;
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            $out['failed']++; error_log('PJMC expiry enqueue failed.');
        }
    }
    // Never purge a pending deletion, failed push, or an untracked legacy row.
    // Retain a 7-day grace period after deletion and confirmed Firestore sync.
    $condition = pcPurgeCondition();
    $q = $conn->query("SELECT n.id FROM notifications n WHERE $expired AND $condition ORDER BY n.deleted_at,n.id LIMIT 5");
    $ids = $q->fetchAll(PDO::FETCH_COLUMN); $q->closeCursor();
    foreach ($ids as $id) {
        try {
            $conn->beginTransaction();
            $q = $conn->prepare("SELECT n.id FROM notifications n WHERE n.id=? AND $expired AND n.deleted_at <= DATE_SUB(NOW(), INTERVAL 7 DAY) FOR UPDATE");
            $q->execute([$id]); $exists = $q->fetchColumn(); $q->closeCursor();
            if (!$exists) { $conn->rollBack(); continue; }
            // Lock all recipient rows before rechecking; push acknowledgements cannot race the purge.
            $q = $conn->prepare('SELECT student_id FROM notification_firestore_outbox WHERE notification_id=? ORDER BY student_id FOR UPDATE');
            $q->execute([$id]); $recipients=$q->fetchAll(PDO::FETCH_COLUMN); $q->closeCursor();
            if (!$recipients) { $conn->rollBack(); continue; }
            $q = $conn->prepare("SELECT n.id FROM notifications n WHERE n.id=? AND $expired AND $condition FOR UPDATE");
            $q->execute([$id]); $safe=$q->fetchColumn() !== false; $q->closeCursor();
            if (!$safe) { $conn->rollBack(); continue; }
            // Images are not unlinked: old notifications may share an upload URL.
            foreach (['notification_reads','notification_firestore_outbox'] as $table) {
                $q=$conn->prepare("DELETE FROM $table WHERE notification_id=?"); $q->execute([$id]);
            }
            $q=$conn->prepare('DELETE FROM notifications WHERE id=? AND deleted_at IS NOT NULL'); $q->execute([$id]);
            if ($q->rowCount() !== 1) throw new RuntimeException('Purge conflict.');
            $conn->commit(); $out['purged']++;
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            $out['failed']++; error_log('PJMC retention purge failed.');
        }
    }
    $out['legacy']=(int)$conn->query("SELECT COUNT(*) FROM notifications n WHERE $expired AND NOT $tracked")->fetchColumn();
    return $out;
}
function pcSummary(array $r): string {
    return ' | Expiry queued: '.$r['queued'].' | Old announcements purged: '.$r['purged'].' | Untracked expired retained: '.$r['legacy'].' | Cleanup failures: '.$r['failed'];
}
