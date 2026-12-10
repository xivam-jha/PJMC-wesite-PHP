<?php

declare(strict_types=1);

/* PJMC Status — 18H.7B: republish an acknowledged manual hide.
 * Internal helper, authenticated admin + CSRF at caller. No endpoint.
 * Preserve the prior acknowledged revision; content version advances so
 * students see this publication as new. Expiry-retired items are excluded.
 * All writes remain feature-gated until final integration and live testing.
 */
if (!defined('PJMC_STATUS_LIFECYCLE_INTERNAL') || PJMC_STATUS_LIFECYCLE_INTERNAL !== true
    || !defined('PJMC_STATUS_PUBLISH_INTERNAL') || PJMC_STATUS_PUBLISH_INTERNAL !== true) {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/status_lifecycle.php';
require_once __DIR__ . '/status_publish_transaction.php';

function pjrpAssertEnabled(): void
{
    pjlAssertEnabled();
    pjpwAssertEnabled();
    if (!pjpwRepublishEnabled()) throw new DomainException('Republishing is not enabled yet.');
}

/* Validate the exact manual-hide receipt, including all document identities. */
function pjrpReceipt(array $item, array $queue, int $revision): array
{
    $id = (string)pjspPositiveInt($item['id'] ?? null);
    $content = pjspPositiveInt($item['content_version'] ?? null);
    $type = $item['status_type'] ?? null;
    $version = $type === 'text' ? '' : ($item['media_version'] ?? null);
    pspRequire($revision > 1 && $revision < PHP_INT_MAX && $content < PHP_INT_MAX
        && (int)$item['revision'] === $revision
        && ($item['publish_state'] ?? null) === 'hidden'
        && array_key_exists('deleted_at', $item) && $item['deleted_at'] === null
        && in_array($type, ['text','photo','video'], true), 'Only a current hidden status may be republished.');
    pspRequire(($queue['entity_type'] ?? null) === 'item' && ($queue['entity_key'] ?? null) === $id
        && ($queue['operation'] ?? null) === 'delete' && ($queue['sync_state'] ?? null) === 'synced'
        && (int)($queue['revision'] ?? 0) === $revision && (int)($queue['applied_revision'] ?? 0) === $revision
        && array_key_exists('locked_at',$queue) && $queue['locked_at'] === null
        && array_key_exists('lock_token',$queue) && $queue['lock_token'] === null,
        'Previous hide has not been fully acknowledged.');
    $synced = pssParseDate(pssInput($queue,'synced_at'), 'Y-m-d H:i:s', 'UTC');
    pspRequire($synced <= pssNow(), 'Invalid hide acknowledgement time.');
    $receipt = json_decode((string)$queue['payload'], true, 64, JSON_THROW_ON_ERROR);
    pspRequire(is_array($receipt) && ($receipt['schemaVersion'] ?? null) === 1
        && ($receipt['reason'] ?? null) === 'admin_hidden' && ($receipt['remoteAbsent'] ?? null) === true
        && ($receipt['statusId'] ?? null) === $id && ($receipt['statusType'] ?? null) === $type
        && ($receipt['revision'] ?? null) === $revision && ($receipt['previousRevision'] ?? null) === $revision - 1
        && ($receipt['contentVersion'] ?? null) === $content && ($receipt['mediaVersion'] ?? null) === $version
        && array_key_exists('expiresAt',$receipt) && $receipt['expiresAt'] === $item['expires_at']
        && in_array($receipt['remoteOutcome'] ?? null, ['removed','already_absent'], true)
        && !array_key_exists('mediaCleanup',$receipt), 'Only a confirmed manual hide with retained media can be republished.');
    $names = [PJSP_DOCUMENT_ROOT . $id];
    if ($type !== 'text') $names[] = pjpmDocumentName(pjpmIdentity($item));
    $times = $receipt['remoteReadTimes'] ?? null;
    pspRequire(is_array($times) && count($times) === count($names), 'Incomplete hide proof.');
    foreach ($names as $name) pspRequire(pjerTimestamp($times[$name] ?? null), 'Invalid hide proof.');
    return $names;
}

function pjrpConfirmAbsent(array $names, array $response): void
{
    $seen = [];
    foreach ($response as $entry) {
        pspRequire(is_array($entry) && !array_key_exists('found',$entry)
            && is_string($entry['missing'] ?? null) && in_array($entry['missing'],$names,true)
            && !isset($seen[$entry['missing']]) && pjerTimestamp($entry['readTime'] ?? null),
            'Previous publication is not confirmed absent.');
        $seen[$entry['missing']] = true;
    }
    pspRequire(count($seen) === count($names), 'Incomplete remote absence verification.');
}

/* Use the original payload builder with a NEW schedule and content version.
 * The temporary draft is an in-memory copy; never reset the SQL row to draft. */
function pjrpPlan(array $item, array $group, array $config, array $input, DateTimeImmutable $now): array
{
    $content = pjspPositiveInt($item['content_version']);
    pspRequire($content < PHP_INT_MAX, 'Content version limit reached.');
    $copy = array_replace($item, ['publish_state'=>'draft','starts_at'=>null,'expires_at'=>null,
        'is_permanent'=>0,'content_version'=>$content+1]);
    $schedule = pjmcStatusBuildSchedule($input,$now);
    $payload = pjspPayload(['item'=>$copy,'group'=>$group,'config'=>$config],$schedule,$now);
    $published = array_replace($copy,$schedule,['publish_state'=>'published','revision'=>$payload['revision']]);
    return ['schedule'=>$schedule,'payload'=>$payload,'item'=>$published];
}

function pjrpOne(PDO $conn, string $sql, array $params): array
{
    $s = $conn->prepare($sql);
    $s->execute($params);
    $row = $s->fetch(PDO::FETCH_ASSOC);
    $s->closeCursor();
    pspRequire(is_array($row),'Publication record unavailable.');
    return $row;
}

/* Verify actual retained video, not a cached signed URL. Item and queue are
 * already locked; no other lifecycle writer may retire this attachment. */
function pjrpVerifyVideo(PDO $conn, array $item, int $adminId): void
{
    if ($item['status_type'] !== 'video') return;
    $row = pjrpOne($conn,"SELECT * FROM pjmc_status_video_uploads WHERE status_id = ?
        AND media_version = ? AND storage_key = ? AND admin_id = ? AND storage_provider = 'supabase'
        AND upload_state = 'attached' AND deleted_at IS NULL LIMIT 1 FOR UPDATE",
        [(int)$item['id'],$item['media_version'],$item['media_storage_key'],$adminId]);
    if (!defined('PJMC_STATUS_VIDEO_INTERNAL')) define('PJMC_STATUS_VIDEO_INTERNAL',true);
    require_once __DIR__ . '/status_video_storage.php';
    pspRequire((pjmcVideoConfig()['provider'] ?? '') === 'supabase', 'Supabase storage is required.');
    pjmcVideoValidateKey($row['storage_key']);
    $remote = pjmcVideoVerifyUpload($row['storage_key'],(int)$row['actual_size']);
    pspRequire(hash_equals((string)$row['remote_etag'],(string)$remote['etag']), 'Saved video changed. Upload a new verified video.');
}

/* Queue a new revision atomically with the local status update. The worker
 * later creates the new item/media pair with exists=false preconditions.
 * Caller must load the existing editor text validator (pseText) without
 * executing its HTML/controller. No student-facing URL is returned. */
function pjmcStatusRepublish(PDO $conn, int $id, int $revision, int $adminId, array $input): array
{
    pjrpAssertEnabled();
    if ($conn->inTransaction() || $id < 1 || $revision < 1 || $adminId < 1 || !function_exists('pseText')) {
        throw new LogicException('Invalid republish context.');
    }
    pspRequire(($input['start_mode'] ?? null) === 'now' && in_array($input['expiry_mode'] ?? null, ['1h','6h','12h','24h','48h','7d'], true),
        'Choose Publish Now and a duration from 1 Hour to 7 Days.');
    pjmcStatusBuildSchedule($input,pssNow());
    $hint = pjrpOne($conn,'SELECT group_id FROM pjmc_status_items WHERE id = ? AND deleted_at IS NULL LIMIT 1',[$id]);
    $groupId = pjspPositiveInt($hint['group_id']);
    try {
        $conn->beginTransaction();
        pjptLockPublication($conn,$id,$groupId,$adminId);
        $item = pjrpOne($conn,'SELECT * FROM pjmc_status_items WHERE id = ? LIMIT 1 FOR UPDATE',[$id]);
        $queue = pjrpOne($conn,"SELECT * FROM pjmc_status_sync_queue WHERE entity_type = 'item' AND entity_key = ? LIMIT 1 FOR UPDATE",[(string)$id]);
        pspRequire(pjpwLifecycleTypeAllowed($item['status_type']), 'Republication is not enabled for this type.');
        $names = pjrpReceipt($item,$queue,$revision);
        $config = pjrpOne($conn,'SELECT * FROM pjmc_status_config WHERE id = 1 LIMIT 1 FOR UPDATE',[]);
        $group = pjrpOne($conn,'SELECT * FROM pjmc_status_groups WHERE id = ? AND deleted_at IS NULL LIMIT 1 FOR UPDATE',[$groupId]);
        pjspSyncDependencies($conn,$groupId);
        require_once __DIR__ . '/../notifications/firebase_notification.php';
        pjrpConfirmAbsent($names,pjmcFsRequest('POST',':batchGet',['documents'=>$names]));
        pspRequire((string)$item['group_id'] === (string)$groupId, 'Status circle changed. Reload and retry.');
        // Check local media using the same builder as the delivery worker.
        $plan = pjrpPlan($item,$group,$config,$input,pssNow());
        $payload = $plan['payload'];
        $media = pjmcStatusBuildPrivateMedia($conn,$plan['item'],$payload);
        pjrpVerifyVideo($conn,$item,$adminId);
        // Recalculate start time after network checks; reject a passed schedule.
        $plan = pjrpPlan($item,$group,$config,$input,pssNow());
        $payload = $plan['payload'];
        $json = json_encode($payload,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $nextQueue = array_replace($queue,['operation'=>'upsert','revision'=>$payload['revision'],
            'applied_revision'=>$revision,'sync_state'=>'pending','payload'=>$json]);
        pjpwDeliveryDocuments(pjpwDocument($nextQueue,$plan['item']),$media);
        $schedule = $plan['schedule'];
        $s = $conn->prepare("UPDATE pjmc_status_items SET publish_state = 'published', starts_at = ?, expires_at = ?,
            is_permanent = ?, revision = ?, content_version = ?, updated_by = ?, updated_at = UTC_TIMESTAMP()
            WHERE id = ? AND group_id = ? AND revision = ? AND publish_state = 'hidden' AND deleted_at IS NULL");
        $s->execute([$schedule['starts_at'],$schedule['expires_at'],$schedule['is_permanent'],
            $payload['revision'],$payload['contentVersion'],$adminId,$id,$groupId,$revision]);
        if ($s->rowCount() !== 1) throw new RuntimeException('Republish revision conflict.');
        $s = $conn->prepare("UPDATE pjmc_status_sync_queue SET operation = 'upsert', revision = ?, sync_state = 'pending',
            payload = ?, attempts = 0, last_error = NULL, next_retry_at = NULL, locked_at = NULL, lock_token = NULL,
            synced_at = NULL, updated_at = UTC_TIMESTAMP() WHERE id = ? AND operation = 'delete' AND sync_state = 'synced'
            AND revision = ? AND applied_revision = ?");
        $s->execute([$payload['revision'],$json,(int)$queue['id'],$revision,$revision]);
        if ($s->rowCount() !== 1) throw new RuntimeException('Unable to queue republication.');
        $conn->commit();
        return ['success'=>true,'queued'=>true,'firebase_synced'=>false,'status_id'=>$id,
            'revision'=>$payload['revision'],'content_version'=>$payload['contentVersion'],'schedule'=>$schedule];
    } catch (Throwable $error) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $error;
    }
}
