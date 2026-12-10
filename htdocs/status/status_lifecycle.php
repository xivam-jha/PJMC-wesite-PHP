<?php

declare(strict_types=1);

/* PJMC Status — Part 18H.7A: synchronized manual hide.
 * Internal helper only. No public endpoint, automatic execution or media deletion.
 * Caller must authenticate the admin and verify CSRF before invocation.
 * All lifecycle writers must lock the item before its item queue row.
 */
if (!defined('PJMC_STATUS_LIFECYCLE_INTERNAL') || PJMC_STATUS_LIFECYCLE_INTERNAL !== true
    || !defined('PJMC_STATUS_PUBLISH_INTERNAL') || PJMC_STATUS_PUBLISH_INTERNAL !== true) {
    http_response_code(403);
    exit;
}
if (!defined('PJMC_STATUS_EXPIRY_INTERNAL')) define('PJMC_STATUS_EXPIRY_INTERNAL', true);
require_once __DIR__ . '/status_expiry_retirement.php';

function pjlAssertEnabled(): void
{
    if (!defined('PJMC_STATUS_LIFECYCLE_WRITES_ENABLED') || PJMC_STATUS_LIFECYCLE_WRITES_ENABLED !== true
        || !defined('PJMC_STATUS_FIRESTORE_WRITES_ENABLED') || PJMC_STATUS_FIRESTORE_WRITES_ENABLED !== true) {
        throw new DomainException('Status lifecycle writes are not enabled yet.');
    }
}

/* Return a validated first-publication document from a fully acknowledged row.
 * The copy permits reuse of the first-publication serializer; no queue mutation.
 * Explicit hide is also allowed after expiry, retaining media intentionally.
 */
function pjlHideDocument(array $item, array $queue, int $id, int $revision): array
{
    pspRequire($id > 0 && $revision > 0 && $revision < PHP_INT_MAX
        && (int)($item['id'] ?? 0) === $id && (int)($item['revision'] ?? 0) === $revision
        && array_key_exists('deleted_at', $item) && $item['deleted_at'] === null
        && ($item['publish_state'] ?? null) === 'published'
        && ($queue['entity_type'] ?? null) === 'item' && ($queue['entity_key'] ?? null) === (string)$id
        && ($queue['operation'] ?? null) === 'upsert' && ($queue['sync_state'] ?? null) === 'synced'
        && (int)($queue['revision'] ?? 0) === $revision && (int)($queue['applied_revision'] ?? 0) === $revision
        && array_key_exists('locked_at', $queue) && $queue['locked_at'] === null
        && array_key_exists('lock_token', $queue) && $queue['lock_token'] === null
        && is_string($queue['synced_at'] ?? null), 'Status is not fully synchronized or has changed.');
    pssParseDate($queue['synced_at'], 'Y-m-d H:i:s', 'UTC');
    $copy = $queue;
    $copy['applied_revision'] = 0;
    return pjpwDocument($copy, $item);
}

/* Same exact-content and updateTime protection used by expiry retirement.
 * Separate feature gate: manual hide does not enable automatic expiry writes.
 * A lost commit response may be retried; a partial publication fails closed.
 */
function pjlRemoveDocuments(array $documents): array
{
    pjlAssertEnabled();
    require_once __DIR__ . '/../notifications/firebase_notification.php';
    $names = array_column($documents, 'name');
    $before = pjerInspect($documents, pjmcFsRequest('POST', ':batchGet', ['documents'=>$names]));
    if ($before['absent']) return ['outcome'=>'already_absent', 'read_times'=>$before['read_times']];
    $commit = pjmcFsCommit($before['writes']);
    if (!is_array($commit['writeResults'] ?? null) || count($commit['writeResults']) !== count($names)
        || !pjerTimestamp($commit['commitTime'] ?? null)) {
        throw new RuntimeException('Remote hide not acknowledged.');
    }
    foreach ($commit['writeResults'] as $result) {
        if (!is_array($result)) throw new RuntimeException('Invalid remote hide acknowledgement.');
    }
    $after = pjerInspect($documents, pjmcFsRequest('POST', ':batchGet', ['documents'=>$names]));
    if (!$after['absent']) throw new RuntimeException('Remote hide not confirmed.');
    return ['outcome'=>'removed', 'read_times'=>$after['read_times']];
}

/* The existing expired-media cleanup only accepts reason=expired. Never
 * represent a manual hide as expiry, even if its original expiry has passed.
 */
function pjlHideReceipt(array $item, array $payload, array $proof): array
{
    $revision = pjspPositiveInt($item['revision']);
    pspRequire($revision < PHP_INT_MAX && in_array($proof['outcome'] ?? null, ['removed','already_absent'], true)
        && is_array($proof['read_times'] ?? null), 'Invalid hide confirmation.');
    $id = (string)pjspPositiveInt($item['id']);
    $names = [PJSP_DOCUMENT_ROOT . $id];
    if ($item['status_type'] !== 'text') $names[] = pjpmDocumentName(pjpmIdentity($item));
    pspRequire(count($proof['read_times']) === count($names), 'Incomplete hide confirmation.');
    foreach ($names as $name) pspRequire(pjerTimestamp($proof['read_times'][$name] ?? null), 'Invalid hide confirmation time.');
    return ['schemaVersion'=>1, 'reason'=>'admin_hidden', 'statusId'=>$id,
        'statusType'=>$item['status_type'], 'previousRevision'=>$revision, 'revision'=>$revision+1,
        'contentVersion'=>(int)$item['content_version'], 'mediaVersion'=>$payload['mediaVersion'],
        'expiresAt'=>$item['expires_at'], 'remoteOutcome'=>$proof['outcome'],
        'remoteReadTimes'=>$proof['read_times'], 'remoteAbsent'=>true];
}

/* Authenticated admin orchestrator only. No deletion of local photo, video,
 * thumbnail, views, replies, reactions, or analytics. No automatic retries here:
 * after a failure the caller must reload or retry the same revision safely.
 */
function pjmcStatusHidePublished(PDO $conn, int $id, int $revision, int $adminId): array
{
    pjlAssertEnabled();
    if ($conn->inTransaction() || $id < 1 || $revision < 1 || $revision >= PHP_INT_MAX || $adminId < 1) {
        throw new LogicException('Invalid hide context.');
    }
    try {
        $conn->beginTransaction();
        $s = $conn->prepare('SELECT id FROM admins WHERE id = ? LIMIT 1 FOR UPDATE');
        $s->execute([$adminId]);
        $admin = $s->fetchColumn();
        $s->closeCursor();
        pspRequire($admin !== false, 'Admin account unavailable.');
        $s = $conn->prepare('SELECT * FROM pjmc_status_items WHERE id = ? LIMIT 1 FOR UPDATE');
        $s->execute([$id]);
        $item = $s->fetch(PDO::FETCH_ASSOC);
        $s->closeCursor();
        $s = $conn->prepare("SELECT * FROM pjmc_status_sync_queue WHERE entity_type = 'item' AND entity_key = ? LIMIT 1 FOR UPDATE");
        $s->execute([(string)$id]);
        $queue = $s->fetch(PDO::FETCH_ASSOC);
        $s->closeCursor();
        pspRequire(is_array($item) && is_array($queue), 'Publication record unavailable.');
        $doc = pjlHideDocument($item, $queue, $id, $revision);
        $payload = json_decode((string)$queue['payload'], true, 64, JSON_THROW_ON_ERROR);
        $media = pjmcStatusBuildPrivateMedia($conn, $item, $payload);
        $documents = pjpwDeliveryDocuments($doc, $media);
        $proof = pjlRemoveDocuments($documents);
        $receipt = pjlHideReceipt($item, $payload, $proof);
        $next = $receipt['revision'];
        $json = json_encode($receipt, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $s = $conn->prepare("UPDATE pjmc_status_items SET publish_state = 'hidden', revision = ?,
            updated_by = ?, updated_at = UTC_TIMESTAMP() WHERE id = ? AND revision = ?
            AND publish_state = 'published' AND deleted_at IS NULL");
        $s->execute([$next,$adminId,$id,$revision]);
        if ($s->rowCount() !== 1) throw new RuntimeException('Hide revision conflict.');
        $s = $conn->prepare("UPDATE pjmc_status_sync_queue SET operation = 'delete', revision = ?,
            applied_revision = ?, sync_state = 'synced', payload = ?, attempts = 0, last_error = NULL,
            next_retry_at = NULL, locked_at = NULL, lock_token = NULL, synced_at = UTC_TIMESTAMP(),
            updated_at = UTC_TIMESTAMP() WHERE id = ? AND operation = 'upsert' AND sync_state = 'synced'
            AND revision = ? AND applied_revision = ?");
        $s->execute([$next,$next,$json,(int)$queue['id'],$revision,$revision]);
        if ($s->rowCount() !== 1) throw new RuntimeException('Unable to record hide confirmation.');
        $conn->commit();
        return ['status_id'=>$id,'revision'=>$next,'state'=>'hidden','remote_outcome'=>$proof['outcome'],
            'media_deleted'=>false];
    } catch (Throwable $error) {
        if ($conn->inTransaction()) $conn->rollBack();
        // The remote commit may have succeeded before the local rollback.
        // Retry verifies exact absence; never claim success without both steps.
        throw $error;
    }
}
