<?php
declare(strict_types=1);

/* PJMC Status — 18H.7C: permanent removal from the admin/student UI.
 * Soft-delete the item to retain analytics and child records. Never erase
 * media here: the separately gated cleanup worker uses the durable receipt.
 * Only call after admin authentication, CSRF and explicit confirmation.
 */
if (!defined('PJMC_STATUS_LIFECYCLE_INTERNAL') || PJMC_STATUS_LIFECYCLE_INTERNAL !== true
    || !defined('PJMC_STATUS_PUBLISH_INTERNAL') || PJMC_STATUS_PUBLISH_INTERNAL !== true) {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/status_lifecycle.php';

function pjdAssertEnabled(): void
{
    pjlAssertEnabled();
    if (!defined('PJMC_STATUS_DELETE_WRITES_ENABLED') || PJMC_STATUS_DELETE_WRITES_ENABLED !== true) {
        throw new DomainException('Status deletion is not enabled yet.');
    }
}

function pjdOne(PDO $conn, string $sql, array $args): array
{
    $s = $conn->prepare($sql);
    $s->execute($args);
    $row = $s->fetch(PDO::FETCH_ASSOC);
    $s->closeCursor();
    pspRequire(is_array($row), 'Status or admin record unavailable.');
    return $row;
}

/* Validate a current hidden receipt. Already cleaned expired media is
 * supported without reconstructing a nonexistent local image. */
function pjdHiddenProof(array $item, array $queue): array
{
    $id = (string)pjspPositiveInt($item['id']);
    $rev = pjspPositiveInt($item['revision']);
    $type = $item['status_type'];
    pspRequire($item['publish_state'] === 'hidden' && $item['deleted_at'] === null
        && $rev > 1 && $queue['entity_type'] === 'item' && $queue['entity_key'] === $id
        && $queue['operation'] === 'delete' && $queue['sync_state'] === 'synced'
        && (int)$queue['revision'] === $rev && (int)$queue['applied_revision'] === $rev
        && $queue['locked_at'] === null && $queue['lock_token'] === null,
        'Previous removal is not fully acknowledged.');
    pssParseDate(pssInput($queue,'synced_at'),'Y-m-d H:i:s','UTC');
    $r = json_decode((string)$queue['payload'],true,64,JSON_THROW_ON_ERROR);
    pspRequire(is_array($r) && ($r['schemaVersion'] ?? null) === 1
        && in_array($r['reason'] ?? null,['admin_hidden','expired'],true)
        && ($r['remoteAbsent'] ?? null) === true && ($r['statusId'] ?? null) === $id
        && ($r['statusType'] ?? null) === $type && ($r['revision'] ?? null) === $rev
        && ($r['previousRevision'] ?? null) === $rev-1
        && ($r['contentVersion'] ?? null) === (int)$item['content_version']
        && array_key_exists('expiresAt',$r) && $r['expiresAt'] === $item['expires_at']
        && in_array($r['remoteOutcome'] ?? null,['removed','already_absent'],true),
        'Invalid previous removal receipt.');
    $version = $r['mediaVersion'] ?? null;
    $cleaned = array_key_exists('mediaCleanup',$r);
    $names = [PJSP_DOCUMENT_ROOT . $id];
    if ($type === 'text') {
        pspRequire($version === '' && empty($item['media_version']) && !$cleaned,'Invalid text receipt.');
    } else {
        pspRequire(in_array($type,['photo','video'],true) && is_string($version)
            && preg_match('/\A[a-f0-9]{32}\z/',$version) === 1,'Invalid media receipt.');
        if ($cleaned) {
            pspRequire($r['reason'] === 'expired' && ($r['mediaCleanup']['completed'] ?? null) === true
                && ($r['mediaCleanup']['provider'] ?? null) === ($type === 'video' ? 'supabase' : 'mysql')
                && $item['media_version'] === null && empty($item['media_storage_key'])
                && empty($item['media_mime']) && (int)$item['media_size'] === 0
                && $item['video_duration_ms'] === null && empty($item['media_url'])
                && empty($item['thumbnail_url']), 'Invalid completed cleanup receipt.');
            pssParseDate(pssInput($r['mediaCleanup'],'atUtc'),'Y-m-d H:i:s','UTC');
        } else {
            pspRequire($item['media_version'] === $version,'Media version changed.');
        }
        $names[] = pjpmDocumentName(['statusId'=>$id,'mediaVersion'=>$version,'contentVersion'=>(int)$item['content_version']]);
    }
    $times = $r['remoteReadTimes'] ?? null;
    pspRequire(is_array($times) && count($times) === count($names),'Incomplete previous removal proof.');
    foreach ($names as $name) pspRequire(pjerTimestamp($times[$name] ?? null),'Invalid previous removal proof.');
    return ['receipt'=>$r,'names'=>$names];
}

function pjdAbsenceProof(array $names, array $response): array
{
    $times = [];
    foreach ($response as $entry) {
        pspRequire(is_array($entry) && !array_key_exists('found',$entry)
            && is_string($entry['missing'] ?? null) && in_array($entry['missing'],$names,true)
            && !isset($times[$entry['missing']]) && pjerTimestamp($entry['readTime'] ?? null),
            'Remote removal is not confirmed.');
        $times[$entry['missing']] = $entry['readTime'];
    }
    pspRequire(count($times) === count($names),'Incomplete remote removal proof.');
    return ['outcome'=>'already_absent','read_times'=>$times];
}

/* No draft deletion here: use existing pseDeleteDraft for never-published drafts.
 * Pending/failed publication must first be reconciled; do not discard its queue.
 * Every lifecycle operation takes the same admin -> item -> queue locks.
 */
function pjmcStatusDeletePublished(PDO $conn, int $id, int $revision, int $adminId): array
{
    pjdAssertEnabled();
    if ($conn->inTransaction() || $id < 1 || $revision < 1 || $revision >= PHP_INT_MAX || $adminId < 1) {
        throw new LogicException('Invalid delete context.');
    }
    try {
        $conn->beginTransaction();
        pjdOne($conn,'SELECT id FROM admins WHERE id = ? LIMIT 1 FOR UPDATE',[$adminId]);
        $item = pjdOne($conn,'SELECT * FROM pjmc_status_items WHERE id = ? LIMIT 1 FOR UPDATE',[$id]);
        $queue = pjdOne($conn,"SELECT * FROM pjmc_status_sync_queue WHERE entity_type = 'item' AND entity_key = ? LIMIT 1 FOR UPDATE",[(string)$id]);
        pspRequire($item['deleted_at'] === null && (int)$item['revision'] === $revision
            && in_array($item['status_type'],['text','photo','video'],true), 'Status changed or is unavailable.');
        pspRequire(pjpwLifecycleTypeAllowed($item['status_type']) && $item['publish_state'] === 'hidden',
            'Only confirmed hidden status deletion is enabled for this type.');
        require_once __DIR__ . '/../notifications/firebase_notification.php';
        $oldReceipt = null;
        if ($item['publish_state'] === 'published') {
            $doc = pjlHideDocument($item,$queue,$id,$revision);
            $payload = json_decode((string)$queue['payload'],true,64,JSON_THROW_ON_ERROR);
            $media = pjmcStatusBuildPrivateMedia($conn,$item,$payload);
            $proof = pjlRemoveDocuments(pjpwDeliveryDocuments($doc,$media));
            $receipt = pjlHideReceipt($item,$payload,$proof);
        } elseif ($item['publish_state'] === 'hidden') {
            $old = pjdHiddenProof($item,$queue);
            $oldReceipt = $old['receipt'];
            $proof = pjdAbsenceProof($old['names'],pjmcFsRequest('POST',':batchGet',['documents'=>$old['names']]));
            $receipt = $oldReceipt;
            $receipt['previousRevision'] = $revision;
            $receipt['revision'] = $revision+1;
            $receipt['remoteOutcome'] = $proof['outcome'];
            $receipt['remoteReadTimes'] = $proof['read_times'];
        } else {
            throw new DomainException('Use the draft editor to delete unpublished drafts.');
        }
        $clock = $conn->query('SELECT UTC_TIMESTAMP()');
        $utc = $clock->fetchColumn();
        $clock->closeCursor();
        pspRequire(is_string($utc),'Database clock unavailable.');
        pssParseDate($utc,'Y-m-d H:i:s','UTC');
        $receipt['reason'] = 'admin_deleted';
        $receipt['deletedAt'] = $utc;
        $next = $revision+1;
        $s = $conn->prepare("UPDATE pjmc_status_items SET publish_state = 'hidden', deleted_at = ?, revision = ?,
            updated_by = ?, updated_at = UTC_TIMESTAMP() WHERE id = ? AND revision = ? AND deleted_at IS NULL
            AND publish_state IN ('published','hidden')");
        $s->execute([$utc,$next,$adminId,$id,$revision]);
        if ($s->rowCount() !== 1) throw new RuntimeException('Status deletion conflict.');
        $s = $conn->prepare("UPDATE pjmc_status_sync_queue SET operation = 'delete', revision = ?, applied_revision = ?,
            sync_state = 'synced', payload = ?, attempts = 0, last_error = NULL, next_retry_at = NULL,
            locked_at = NULL, lock_token = NULL, synced_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP()
            WHERE id = ? AND revision = ? AND applied_revision = ? AND sync_state = 'synced'");
        $s->execute([$next,$next,json_encode($receipt,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),
            (int)$queue['id'],$revision,$revision]);
        if ($s->rowCount() !== 1) throw new RuntimeException('Unable to record deletion receipt.');
        $conn->commit();
        return ['status_id'=>$id,'revision'=>$next,'state'=>'deleted',
            'media_cleanup_pending'=>$item['status_type'] !== 'text' && !isset($receipt['mediaCleanup'])];
    } catch (Throwable $error) {
        if ($conn->inTransaction()) $conn->rollBack();
        // Remote removal can precede a local rollback. Retrying the same
        // revision rechecks exact remote absence rather than deleting blindly.
        throw $error;
    }
}
