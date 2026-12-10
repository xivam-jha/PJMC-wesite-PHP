<?php

declare(strict_types=1);

/* PJMC Status — Part 18H.6C
 * Retire an acknowledged, expired first publication only.
 * No media deletion, HTTP endpoint or scheduler. All lifecycle writers must
 * lock the item then its queue row. Do not reuse a retired revision.
 */
if (!defined('PJMC_STATUS_EXPIRY_INTERNAL') || PJMC_STATUS_EXPIRY_INTERNAL !== true
    || !defined('PJMC_STATUS_PUBLISH_INTERNAL') || PJMC_STATUS_PUBLISH_INTERNAL !== true) {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/status_expiry_engine.php';
require_once __DIR__ . '/status_publish_worker.php';

function pjerAssertEnabled(): void
{
    if (!defined('PJMC_STATUS_EXPIRY_WRITES_ENABLED') || PJMC_STATUS_EXPIRY_WRITES_ENABLED !== true
        || !defined('PJMC_STATUS_FIRESTORE_WRITES_ENABLED') || PJMC_STATUS_FIRESTORE_WRITES_ENABLED !== true) {
        throw new DomainException('Expiry retirement is not enabled yet.');
    }
}

/* Firestore timestamps may contain nonzero fractional seconds. Preserve them
 * verbatim in the write precondition, unlike content timestamp normalization. */
function pjerTimestamp($value): bool
{
    if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,9})?Z\z/', $value)) return false;
    try {
        pssParseDate(str_replace('T', ' ', substr($value, 0, 19)), 'Y-m-d H:i:s', 'UTC');
        return true;
    } catch (DomainException $e) { return false; }
}

/* Parse an entire batchGet response. Any missing response, duplicate,
 * wrong document, partial publication or content conflict fails closed.
 * Returns delete writes only for an exact complete publication. */
function pjerInspect(array $documents, array $response): array
{
    $expected = [];
    foreach ($documents as $doc) {
        $name = $doc['name'] ?? null;
        if (!is_string($name) || isset($expected[$name]) || !is_array($doc['fields'] ?? null)) {
            throw new LogicException('Invalid expected retirement documents.');
        }
        $expected[$name] = $doc['fields'];
    }
    if (count($expected) < 1 || count($expected) > 2) throw new LogicException('Invalid retirement batch.');
    $seen = [];
    $writes = [];
    $readTimes = [];
    foreach ($response as $entry) {
        if (!is_array($entry) || !pjerTimestamp($entry['readTime'] ?? null)) {
            throw new RuntimeException('Incomplete remote verification.');
        }
        $found = array_key_exists('found', $entry);
        $missing = array_key_exists('missing', $entry);
        if ($found === $missing) throw new RuntimeException('Invalid remote verification.');
        $doc = $found ? $entry['found'] : null;
        if ($found && !is_array($doc)) throw new RuntimeException('Invalid remote document.');
        $name = $found ? ($doc['name'] ?? null) : $entry['missing'];
        if (!is_string($name) || !array_key_exists($name, $expected) || isset($seen[$name])) {
            throw new RuntimeException('Unexpected remote document identity.');
        }
        $seen[$name] = true;
        $readTimes[$name] = $entry['readTime'];
        if ($found) {
            if (!pjerTimestamp($doc['updateTime'] ?? null) || !is_array($doc['fields'] ?? null)
                || pjpwNormalizeFields($doc['fields']) !== pjpwNormalizeFields($expected[$name])) {
                throw new DomainException('Remote publication differs from the acknowledged revision.');
            }
            $writes[] = ['delete'=>$name, 'currentDocument'=>['updateTime'=>$doc['updateTime']]];
        }
    }
    if (count($seen) !== count($expected)) throw new RuntimeException('Incomplete remote verification.');
    if ($writes && count($writes) !== count($expected)) {
        throw new DomainException('Partial publication requires manual investigation.');
    }
    return ['absent'=>!$writes, 'writes'=>$writes, 'read_times'=>$readTimes];
}

/* Called only with an item/queue lock and an exact locally acknowledged
 * publication. A lost commit response is safe to retry: both absent is a
 * valid outcome, but one absent/one present is not. */
function pjerRemoveDocuments(array $documents): array
{
    pjerAssertEnabled();
    $names = array_column($documents, 'name');
    $before = pjerInspect($documents, pjmcFsRequest('POST', ':batchGet', ['documents'=>$names]));
    if ($before['absent']) return ['outcome'=>'already_absent', 'read_times'=>$before['read_times']];
    $commit = pjmcFsCommit($before['writes']);
    // Delete WriteResults do not include updateTime; verify count and commitTime.
    if (!is_array($commit['writeResults'] ?? null) || count($commit['writeResults']) !== count($names)
        || !pjerTimestamp($commit['commitTime'] ?? null)) {
        throw new RuntimeException('Remote deletion not acknowledged.');
    }
    foreach ($commit['writeResults'] as $result) {
        if (!is_array($result)) throw new RuntimeException('Invalid remote deletion acknowledgement.');
    }
    $after = pjerInspect($documents, pjmcFsRequest('POST', ':batchGet', ['documents'=>$names]));
    if (!$after['absent']) throw new RuntimeException('Remote deletion not confirmed.');
    return ['outcome'=>'removed', 'read_times'=>$after['read_times']];
}

/* Authenticated admin orchestrator only, with CSRF check before invocation.
 * The expected revision comes from an expiry scan. Recheck using DB UTC now.
 * Retain all local media and their references. The next part must verify this
 * durable receipt AND recheck references before allowing physical deletion. */
function pjmcStatusRetireExpired(PDO $conn, int $id, int $revision): array
{
    pjerAssertEnabled();
    if ($conn->inTransaction() || $id < 1 || $revision < 1 || $revision >= PHP_INT_MAX) {
        throw new LogicException('Invalid expiry retirement context.');
    }
    try {
        $conn->beginTransaction();
        $stmt = $conn->prepare('SELECT * FROM pjmc_status_items WHERE id = ? LIMIT 1 FOR UPDATE');
        $stmt->execute([$id]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        $stmt = $conn->prepare("SELECT * FROM pjmc_status_sync_queue WHERE entity_type = 'item' AND entity_key = ? LIMIT 1 FOR UPDATE");
        $stmt->execute([(string)$id]);
        $queue = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        pspRequire(is_array($item) && is_array($queue) && (int)$item['revision'] === $revision,
            'Status or queue revision changed.');
        // 18H.8C.1: recheck the enabled pilot type under the item lock.
        // Do not retire video or delete any local media.
        pspRequire(pjpwPilotTypeAllowed($item['status_type'] ?? null),
            'This status type is not enabled for expiry retirement.');
        $clock = $conn->query('SELECT UTC_TIMESTAMP()');
        $utc = $clock->fetchColumn();
        $clock->closeCursor();
        pspRequire(is_string($utc), 'Database clock unavailable.');
        $cutoff = pssParseDate($utc, 'Y-m-d H:i:s', 'UTC');
        $joined = $item + ['queue_id'=>$queue['id'], 'queue_key'=>$queue['entity_key'],
            'queue_operation'=>$queue['operation'], 'queue_revision'=>$queue['revision'],
            'queue_applied'=>$queue['applied_revision'], 'queue_state'=>$queue['sync_state'],
            'queue_payload'=>$queue['payload'], 'queue_synced_at'=>$queue['synced_at'],
            'queue_locked_at'=>$queue['locked_at'], 'queue_lock_token'=>$queue['lock_token']];
        pspRequire(pjexClassify($joined, $cutoff) === 'remote_verification_required',
            'Status is not eligible for expiry retirement.');
        // Reuse the existing first-publication validator, changing only its
        // in-memory queue argument. The real acknowledged row stays locked.
        $first = $queue;
        $first['applied_revision'] = 0;
        $document = pjpwDocument($first, $item);
        $payload = json_decode((string)$queue['payload'], true, 64, JSON_THROW_ON_ERROR);
        $media = pjmcStatusBuildPrivateMedia($conn, $item, $payload);
        $documents = pjpwDeliveryDocuments($document, $media);
        require_once __DIR__ . '/../notifications/firebase_notification.php';
        $proof = pjerRemoveDocuments($documents);
        $next = $revision + 1;
        $receipt = ['schemaVersion'=>1, 'reason'=>'expired', 'statusId'=>(string)$id,
            'statusType'=>$item['status_type'], 'previousRevision'=>$revision, 'revision'=>$next,
            'contentVersion'=>(int)$item['content_version'], 'mediaVersion'=>$payload['mediaVersion'],
            'expiresAt'=>$item['expires_at'], 'remoteOutcome'=>$proof['outcome'],
            'remoteReadTimes'=>$proof['read_times'], 'remoteAbsent'=>true];
        $json = json_encode($receipt, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        // Hidden prevents a retired row from entering the first-publication
        // scan again. Preserve expires_at and all local media references.
        $stmt = $conn->prepare("UPDATE pjmc_status_items SET publish_state = 'hidden', revision = ?,
            updated_at = UTC_TIMESTAMP() WHERE id = ? AND revision = ? AND publish_state = 'published'
            AND is_permanent = 0 AND expires_at <= UTC_TIMESTAMP() AND deleted_at IS NULL");
        $stmt->execute([$next, $id, $revision]);
        if ($stmt->rowCount() !== 1) throw new RuntimeException('Expiry retirement conflict.');
        $stmt = $conn->prepare("UPDATE pjmc_status_sync_queue SET operation = 'delete', revision = ?,
            applied_revision = ?, sync_state = 'synced', payload = ?, attempts = 0, last_error = NULL,
            next_retry_at = NULL, locked_at = NULL, lock_token = NULL, synced_at = UTC_TIMESTAMP(),
            updated_at = UTC_TIMESTAMP() WHERE id = ? AND revision = ? AND applied_revision = ?
            AND operation = 'upsert' AND sync_state = 'synced'");
        $stmt->execute([$next, $next, $json, (int)$queue['id'], $revision, $revision]);
        if ($stmt->rowCount() !== 1) throw new RuntimeException('Unable to record expiry retirement.');
        $conn->commit();
        return ['status_id'=>$id, 'revision'=>$next, 'state'=>'retired',
            'remote_outcome'=>$proof['outcome'], 'media_deleted'=>false];
    } catch (Throwable $error) {
        if ($conn->inTransaction()) $conn->rollBack();
        // A commit may have succeeded remotely despite an error locally.
        // The next authorized attempt verifies both documents again.
        throw $error;
    }
}
