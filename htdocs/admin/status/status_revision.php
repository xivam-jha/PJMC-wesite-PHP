<?php
declare(strict_types=1);

/* PJMC FINAL 2A (revised) — durable legacy-manifest change cursor.
 * Internal only. No HTTP endpoint, Firebase calls, or autonomous worker.
 * The caller must authenticate, lock/recheck the actual source entity,
 * and record the change inside that entity's existing SQL transaction.
 * The current student manifest uses pjmc_status_sync_queue, not sync_v2.
 * Independent V2 staging/verification is NOT a manifest change.
 */
if (!defined('PJMC_STATUS_REVISION_INTERNAL') || PJMC_STATUS_REVISION_INTERNAL !== true) {
    http_response_code(403);
    exit;
}

/** Canonical signed-64-bit decimal; safe for Android Long and PHP 64-bit. */
function pjcrNumber($value, bool $allowZero = false): string
{
    if ((!is_int($value) && !is_string($value)) || PHP_INT_SIZE < 8) {
        throw new DomainException('Invalid revision identity.');
    }
    $s = (string)$value;
    if (!preg_match('/\A(?:0|[1-9][0-9]{0,18})\z/', $s)
        || (!$allowZero && $s === '0')
        || (strlen($s) === 19 && strcmp($s, '9223372036854775807') > 0)) {
        throw new DomainException('Invalid revision identity.');
    }
    return $s;
}

/** Canonical config identity: actual queue key is global; old helper used 1. */
function pjcrKey(string $entity, $key): string
{
    if (!in_array($entity, ['config', 'group', 'item', 'member'], true)) {
        throw new DomainException('Invalid status change source.');
    }
    if ($entity === 'config') {
        if ($key === 'global' || $key === '1' || $key === 1) return '1';
        throw new DomainException('Invalid status config identity.');
    }
    return pjcrNumber($key);
}

/** Membership changes are scoped to that student; other changes are generic. */
function pjcrScope(string $entity, string $key, string $phase): string
{
    $key = pjcrKey($entity, $key);
    if (!in_array($phase, ['withdraw', 'ready'], true)) {
        throw new DomainException('Invalid status change phase.');
    }
    return $entity === 'member' ? 'student:' . $key : 'all';
}

/** Explicit checks also work if the host uses PDO silent error mode. */
function pjcrStatement(PDO $conn, string $sql, array $params = []): PDOStatement
{
    $s = $conn->prepare($sql);
    if ($s === false || !$s->execute($params)) {
        throw new RuntimeException('Status revision database operation failed.');
    }
    return $s;
}

/** Read the current global cursor; no writes and no Firebase reads. */
function pjmcStatusCurrentRevision(PDO $conn): string
{
    $s = pjcrStatement($conn, 'SELECT revision FROM pjmc_status_change_clock WHERE id = 1');
    $value = $s->fetchColumn();
    $s->closeCursor();
    if ($value === false) {
        throw new RuntimeException('Status revision migration is missing.');
    }
    return pjcrNumber($value, true);
}

/** Read only changes relevant to an authenticated student. The sender must
 * retain scope rows and advance delivered_revision, never delete them on send.
 * A zero cursor means no recorded changes for this scope since installation.
 * It is NOT authorization or a replacement for the manifest's eligibility checks.
 */
function pjmcStatusRevisionForStudent(PDO $conn, $student): string
{
    $student = pjcrNumber($student);
    $s = pjcrStatement($conn,
        'SELECT COALESCE(MAX(pending_revision), 0) FROM pjmc_status_change_outbox
         WHERE scope_key IN (?, ?)', ['all', 'student:' . $student]);
    $value = $s->fetchColumn();
    $s->closeCursor();
    if ($value === false) throw new RuntimeException('Status scope revision unavailable.');
    return pjcrNumber($value, true);
}

/**
 * Record a REAL committed visibility transition, not a draft save or sync retry.
 * withdraw: previously visible content is no longer eligible in the SQL manifest.
 * ready: new/changed content has been acknowledged and is eligible for that manifest.
 *
 * Caller owns transaction/rollback. Never call after commit or swallow errors.
 * Source revision must be the current, locked authoritative entity revision;
 * member key is the student ID, not a queue-row ID. Config accepts global.
 * A withdrawal and then a ready acknowledgement may share one revision.
 * Once ready, a later true withdrawal must use a new authoritative revision.
 * Time-only schedule transitions are not new source revisions; handle them
 * separately during lifecycle integration, not by fabricating a revision.
 * Source IDs/revisions must
 * not be reset or reused. Never pass untrusted browser values directly.
 * Returns the revision as a decimal string (avoid JS number precision loss).
 * A duplicate or older event returns the current global cursor without enqueueing.
 */
function pjmcStatusRecordChange(PDO $conn, string $entity, $key, $sourceRevision, string $phase): array
{
    if (!$conn->inTransaction()) {
        throw new LogicException('Status revision requires the source transaction.');
    }
    $key = pjcrKey($entity, $key);
    $sourceRevision = pjcrNumber($sourceRevision);
    $scope = pjcrScope($entity, $key, $phase);

    // Source rows are already locked by the caller; all writers then take
    // the singleton clock before revision bookkeeping and outbox rows.
    $s = pjcrStatement($conn,
        'SELECT revision FROM pjmc_status_change_clock WHERE id = 1 FOR UPDATE');
    $value = $s->fetchColumn();
    $s->closeCursor();
    if ($value === false) {
        throw new RuntimeException('Status revision migration is missing.');
    }
    $current = pjcrNumber($value, true);
    // Check BOTH phases. A delayed ready for revision N cannot follow a
    // withdrawal of revision N+1. For the same revision, ready follows withdraw.
    foreach (['withdraw', 'ready'] as $oldPhase) {
        $s = pjcrStatement($conn,
            'SELECT source_revision, change_revision FROM pjmc_status_change_source
             WHERE entity_type = ? AND entity_key = ? AND phase = ? FOR UPDATE',
            [$entity, $key, $oldPhase]);
        $prior = $s->fetch(PDO::FETCH_ASSOC);
        $s->closeCursor();
        if ($prior === false) continue;
        $old = (int)pjcrNumber($prior['source_revision']);
        $change = pjcrNumber($prior['change_revision']);
        if ((int)$change > (int)$current) {
            throw new RuntimeException('Status revision clock is inconsistent.');
        }
        if ($old > (int)$sourceRevision || ($old === (int)$sourceRevision
            && ($oldPhase === $phase || $oldPhase === 'ready'))) {
            return ['changed'=>false, 'revision'=>$current, 'scope'=>$scope];
        }
    }
    if ((int)$current === PHP_INT_MAX) {
        throw new OverflowException('Status change revision exhausted.');
    }
    $next = (string)((int)$current + 1);
    $s = pjcrStatement($conn,
        'UPDATE pjmc_status_change_clock SET revision = ? WHERE id = 1 AND revision = ?', [$next, $current]);
    if ($s->rowCount() !== 1) {
        throw new RuntimeException('Status revision conflict.');
    }
    pjcrStatement($conn,
        'INSERT INTO pjmc_status_change_source
         (entity_type, entity_key, phase, source_revision, change_revision)
         VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE
         source_revision = VALUES(source_revision), change_revision = VALUES(change_revision)',
        [$entity, $key, $phase, $sourceRevision, $next]);
    // Do not reset the sender checkpoint. Multiple edits coalesce to the latest revision.
    pjcrStatement($conn,
        'INSERT INTO pjmc_status_change_outbox (scope_key, pending_revision, delivered_revision, updated_at)
         VALUES (?, ?, 0, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE
         pending_revision = VALUES(pending_revision), updated_at = UTC_TIMESTAMP()', [$scope, $next]);

    return ['changed'=>true, 'revision'=>$next, 'scope'=>$scope];
}
