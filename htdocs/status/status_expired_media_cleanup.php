<?php
declare(strict_types=1);

/* PJMC Status — Part 18H.8C.3C: expired and explicitly deleted publication media cleanup.
 * Internal only. Retain status history, views, replies and analytics.
 * All lifecycle writers must lock item -> item queue -> media rows.
 * Never reuse a retired media key/version; republish requires new media.
 * No endpoint, scheduler or automatic enablement in this part.
 */
if (!defined('PJMC_STATUS_EXPIRY_INTERNAL') || PJMC_STATUS_EXPIRY_INTERNAL !== true
    || !defined('PJMC_STATUS_PUBLISH_INTERNAL') || PJMC_STATUS_PUBLISH_INTERNAL !== true) {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/status_expiry_retirement.php';

function pemAssertEnabled(): void
{
    pjerAssertEnabled();
    if (!defined('PJMC_STATUS_EXPIRED_MEDIA_CLEANUP_ENABLED')
        || PJMC_STATUS_EXPIRED_MEDIA_CLEANUP_ENABLED !== true) {
        throw new DomainException('Expired media cleanup is not enabled yet.');
    }
}

/* Validate the exact 18H.6C receipt and its safety window, without I/O.
 * A local receipt is necessary but not sufficient: re-read Firestore below.
 */
function pemReceipt(array $item, array $queue, DateTimeImmutable $now): array
{
    $id = pjspPositiveInt($item['id'] ?? null);
    $rev = pjspPositiveInt($item['revision'] ?? null);
    $content = pjspPositiveInt($item['content_version'] ?? null);
    $type = $item['status_type'] ?? null;
    $version = $item['media_version'] ?? null;
    pspRequire(($item['publish_state'] ?? null) === 'hidden'
        && array_key_exists('deleted_at', $item)
        && in_array($type, ['photo','video'], true)
        && is_string($version) && preg_match('/\A[a-f0-9]{32}\z/', $version) === 1,
        'Status is not an eligible expired media record.');
    pspRequire(($queue['entity_type'] ?? null) === 'item'
        && ($queue['entity_key'] ?? null) === (string)$id
        && ($queue['operation'] ?? null) === 'delete'
        && ($queue['sync_state'] ?? null) === 'synced'
        && (int)($queue['revision'] ?? 0) === $rev
        && (int)($queue['applied_revision'] ?? 0) === $rev
        && array_key_exists('locked_at', $queue) && $queue['locked_at'] === null
        && array_key_exists('lock_token', $queue) && $queue['lock_token'] === null,
        'Removal acknowledgement is not current.');
    $r = json_decode((string)($queue['payload'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
    pspRequire(is_array($r) && ($r['schemaVersion'] ?? null) === 1
        && in_array($r['reason'] ?? null, ['expired','admin_deleted'], true) && ($r['remoteAbsent'] ?? null) === true
        && ($r['statusId'] ?? null) === (string)$id && ($r['statusType'] ?? null) === $type
        && ($r['revision'] ?? null) === $rev && ($r['previousRevision'] ?? null) === $rev - 1
        && $rev > 1 && ($r['contentVersion'] ?? null) === $content
        && ($r['mediaVersion'] ?? null) === $version
        && ($r['expiresAt'] ?? null) === ($item['expires_at'] ?? null)
        && in_array($r['remoteOutcome'] ?? null, ['removed','already_absent'], true)
        && !array_key_exists('mediaCleanup', $r), 'Invalid or completed removal receipt.');
    $synced = pssParseDate(pssInput($queue, 'synced_at'), 'Y-m-d H:i:s', 'UTC');
    if ($r['reason'] === 'expired') {
        pspRequire($item['deleted_at'] === null && in_array($item['is_permanent'] ?? null,[0,'0'],true),
            'Invalid expired status.');
        $cutoff = pssParseDate(pssInput($item, 'expires_at'), 'Y-m-d H:i:s', 'UTC');
        $start = pssParseDate(pssInput($item, 'starts_at'), 'Y-m-d H:i:s', 'UTC');
        pspRequire($start < $cutoff, 'Invalid retirement timing.');
    } else {
        pspRequire(is_string($item['deleted_at']) && ($r['deletedAt'] ?? null) === $item['deleted_at'],
            'Invalid deletion receipt.');
        $cutoff = pssParseDate($item['deleted_at'], 'Y-m-d H:i:s', 'UTC');
    }
    pspRequire($cutoff <= $synced && $synced <= $now, 'Invalid retirement timing.');
    $names = [PJSP_DOCUMENT_ROOT . $id, pjpmDocumentName(pjpmIdentity($item))];
    $times = $r['remoteReadTimes'] ?? null;
    pspRequire(is_array($times) && count($times) === count($names), 'Incomplete removal proof.');
    $safe = $synced->getTimestamp() + 86400;
    foreach ($names as $name) {
        $ts = $times[$name] ?? null;
        pspRequire(pjerTimestamp($ts), 'Invalid removal proof timestamp.');
        // Round up fractional remote seconds conservatively.
        $read = pssParseDate(str_replace('T',' ',substr($ts,0,19)), 'Y-m-d H:i:s', 'UTC');
        // Manual deletion verifies remote absence BEFORE recording deleted_at.
        pspRequire($read <= $now && ($r['reason'] === 'admin_deleted' || $read >= $cutoff),
            'Removal proof is outside its valid time range.');
        $safe = max($safe, $read->getTimestamp() + 86401);
    }
    pspRequire($now->getTimestamp() >= $safe, 'Media safety period has not finished.');
    return ['receipt'=>$r,'names'=>$names];
}

function pemOne(PDO $conn, string $sql, array $args): ?array
{
    $s = $conn->prepare($sql);
    $s->execute($args);
    $row = $s->fetch(PDO::FETCH_ASSOC);
    $s->closeCursor();
    return is_array($row) ? $row : null;
}

/* Bounded read-only candidate scan. Receipt validation happens under lock.
 * Page forward using afterId; restart from zero on the next sweep.
 */
function pjmcStatusScanRetiredMedia(PDO $conn, int $limit = 10, int $afterId = 0): array
{
    if ($conn->inTransaction() || $afterId < 0) throw new LogicException('Invalid media scan context.');
    $limit = max(1,min(20,$limit));
    $s = $conn->prepare("SELECT i.id, i.revision, i.status_type FROM pjmc_status_items i
        INNER JOIN pjmc_status_sync_queue q ON q.entity_type = 'item' AND q.entity_key = CAST(i.id AS CHAR)
        WHERE i.id > ? AND i.publish_state = 'hidden'
        AND i.status_type IN ('photo','video') AND i.media_version IS NOT NULL
        AND ((i.deleted_at IS NULL AND i.is_permanent = 0 AND i.expires_at <= UTC_TIMESTAMP()
          AND JSON_UNQUOTE(JSON_EXTRACT(q.payload, '$.reason')) = 'expired')
          OR (i.deleted_at IS NOT NULL AND JSON_UNQUOTE(JSON_EXTRACT(q.payload, '$.reason')) = 'admin_deleted'))
        AND q.operation = 'delete' AND q.sync_state = 'synced'
        AND q.revision = i.revision AND q.applied_revision = q.revision
        AND q.synced_at <= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)
        ORDER BY i.id ASC LIMIT " . $limit);
    $s->execute([$afterId]);
    $rows = $s->fetchAll(PDO::FETCH_ASSOC);
    $s->closeCursor();
    return $rows;
}

/* Exact fresh absence proof, never delete or overwrite a Firestore document here. */
function pemConfirmAbsent(array $names, array $response): void
{
    $expected = array_fill_keys($names, true);
    $seen = [];
    foreach ($response as $entry) {
        pspRequire(is_array($entry) && !array_key_exists('found',$entry)
            && is_string($entry['missing'] ?? null) && pjerTimestamp($entry['readTime'] ?? null),
            'Remote media removal could not be confirmed.');
        $name = $entry['missing'];
        pspRequire(isset($expected[$name]) && !isset($seen[$name]), 'Unexpected remote document.');
        $seen[$name] = true;
    }
    pspRequire(count($seen) === count($expected), 'Incomplete remote absence proof.');
}

/* Authenticated admin orchestrator only, with CSRF. At most one status per call.
 * Errors leave MySQL references intact. If a remote delete succeeded before a
 * local rollback, the next attempt checks that the private object is absent.
 */
function pjmcStatusCleanupExpiredMedia(PDO $conn, int $id, int $revision): array
{
    pemAssertEnabled();
    if ($conn->inTransaction() || $id < 1 || $revision < 1) throw new LogicException('Invalid cleanup context.');
    try {
        $conn->beginTransaction();
        $item = pemOne($conn,'SELECT * FROM pjmc_status_items WHERE id = ? LIMIT 1 FOR UPDATE',[$id]);
        $queue = pemOne($conn,"SELECT * FROM pjmc_status_sync_queue WHERE entity_type = 'item' AND entity_key = ? LIMIT 1 FOR UPDATE",[(string)$id]);
        pspRequire($item !== null && $queue !== null && (int)$item['revision'] === $revision, 'Status revision changed.');
        $clock = $conn->query('SELECT UTC_TIMESTAMP()');
        $utc = $clock->fetchColumn();
        $clock->closeCursor();
        pspRequire(is_string($utc), 'Database clock unavailable.');
        $now = pssParseDate($utc, 'Y-m-d H:i:s', 'UTC');
        // Recheck the per-type destructive-operation switch under the item lock.
        pspRequire((($item['status_type'] ?? null) === 'photo'
            && defined('PJMC_STATUS_PHOTO_CLEANUP_ENABLED') && PJMC_STATUS_PHOTO_CLEANUP_ENABLED === true)
            || (($item['status_type'] ?? null) === 'video'
            && defined('PJMC_STATUS_VIDEO_CLEANUP_ENABLED') && PJMC_STATUS_VIDEO_CLEANUP_ENABLED === true),
            'Physical cleanup is disabled for this media type.');
        $proof = pemReceipt($item,$queue,$now);
        if ($proof['receipt']['reason'] === 'admin_deleted') {
            pspRequire(defined('PJMC_STATUS_DELETE_WRITES_ENABLED') && PJMC_STATUS_DELETE_WRITES_ENABLED === true,
                'Deleted media cleanup is not enabled yet.');
        }
        $version = $item['media_version'];
        $video = $item['status_type'] === 'video';
        $key = $item['media_storage_key'];
        pspRequire(empty($item['media_url']) && empty($item['thumbnail_url']), 'Unexpected media locator.');
        if ($video) {
            pspRequire(is_string($key) && preg_match('/\Astatus\/videos\/[a-f0-9]{64}\.mp4\z/',$key) === 1
                && $item['media_mime'] === 'video/mp4', 'Invalid video locator.');
        } else {
            pspRequire(($key === null || $key === '') && $item['media_mime'] === 'image/jpeg', 'Invalid photo locator.');
        }
        // Never disregard references from soft-deleted or hidden rows.
        $other = pemOne($conn,'SELECT id FROM pjmc_status_items WHERE id <> ? AND (media_version = ? OR media_storage_key = ?) LIMIT 1',[$id,$version,$video ? $key : null]);
        pspRequire($other === null, 'Media is referenced by another status.');
        $table = $video ? 'pjmc_status_video_thumbnails' : 'pjmc_status_photo_media';
        $image = pemOne($conn,"SELECT * FROM $table WHERE status_id = ? LIMIT 1 FOR UPDATE",[$id]);
        pspRequire($image !== null && $image['media_version'] === $version, 'Local media version changed.');
        $upload = null;
        if ($video) {
            $upload = pemOne($conn,'SELECT * FROM pjmc_status_video_uploads WHERE storage_key = ? LIMIT 1 FOR UPDATE',[$key]);
            pspRequire($upload !== null && $upload['storage_provider'] === 'supabase'
                && $upload['upload_state'] === 'attached' && (int)$upload['status_id'] === $id
                && $upload['media_version'] === $version && $upload['deleted_at'] === null
                && $upload['attached_at'] !== null && $upload['verified_at'] !== null
                && (int)$upload['actual_size'] === (int)$item['media_size']
                && (int)$upload['actual_size'] === (int)$upload['expected_size']
                && (int)$upload['actual_size'] > 0 && (int)$upload['actual_size'] <= 20971520
                && (int)$upload['verified_duration_ms'] === (int)$item['video_duration_ms']
                && $upload['mime_type'] === 'video/mp4' && !empty($upload['remote_etag']), 'Video attachment changed.');
            $tokenExpiry = pssParseDate($upload['upload_expires_at'],'Y-m-d H:i:s','UTC');
            pspRequire($now->getTimestamp() >= $tokenExpiry->getTimestamp()+86400, 'Upload safety period has not finished.');
        }
        require_once __DIR__ . '/../notifications/firebase_notification.php';
        pemConfirmAbsent($proof['names'],pjmcFsRequest('POST',':batchGet',['documents'=>$proof['names']]));
        if ($video) {
            if (!defined('PJMC_STATUS_VIDEO_CLEANUP_INTERNAL')) define('PJMC_STATUS_VIDEO_CLEANUP_INTERNAL',true);
            require_once __DIR__ . '/status_video_cleanup.php';
            pvcAssertSupabaseStorage();
            $head = pjmcVideoHead($key);
            if ($head !== null) {
                pspRequire($head['size'] === (int)$upload['actual_size'] && $head['mime'] === 'video/mp4'
                    && $head['etag'] === $upload['remote_etag'], 'Remote video metadata changed.');
                if (pjmcVideoDelete($key) !== true) throw new RuntimeException('Video deletion not acknowledged.');
                if (pjmcVideoHead($key) !== null) throw new RuntimeException('Video is still present.');
            }
            $s = $conn->prepare("UPDATE pjmc_status_video_uploads SET status_id = NULL, upload_state = 'deleted',
                deleted_at = UTC_TIMESTAMP(), cleanup_after = NULL, last_error = NULL, updated_at = UTC_TIMESTAMP()
                WHERE id = ? AND status_id = ? AND storage_provider = 'supabase' AND upload_state = 'attached'");
            $s->execute([(int)$upload['id'],$id]);
            if ($s->rowCount() !== 1) throw new RuntimeException('Video cleanup record conflict.');
        }
        $s = $conn->prepare("DELETE FROM $table WHERE status_id = ? AND media_version = ?");
        $s->execute([$id,$version]);
        if ($s->rowCount() !== 1) throw new RuntimeException('Image cleanup conflict.');
        // Internal cleanup only; keep the acknowledged retirement revision.
        $s = $conn->prepare("UPDATE pjmc_status_items SET media_url = NULL, thumbnail_url = NULL,
            media_storage_key = NULL, media_version = NULL, media_mime = NULL, media_size = 0,
            video_duration_ms = NULL, updated_at = UTC_TIMESTAMP()
            WHERE id = ? AND revision = ? AND publish_state = 'hidden' AND media_version = ?");
        $s->execute([$id,$revision,$version]);
        if ($s->rowCount() !== 1) throw new RuntimeException('Status media cleanup conflict.');
        $receipt = $proof['receipt'];
        $receipt['mediaCleanup'] = ['completed'=>true,'atUtc'=>pssUtcString($now),'provider'=>$video?'supabase':'mysql'];
        $s = $conn->prepare("UPDATE pjmc_status_sync_queue SET payload = ?, updated_at = UTC_TIMESTAMP()
            WHERE id = ? AND revision = ? AND applied_revision = ? AND operation = 'delete' AND sync_state = 'synced'");
        $s->execute([json_encode($receipt,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),(int)$queue['id'],$revision,$revision]);
        if ($s->rowCount() !== 1) throw new RuntimeException('Cleanup receipt conflict.');
        $conn->commit();
        return ['status_id'=>$id,'revision'=>$revision,'state'=>'media_cleaned'];
    } catch (Throwable $error) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $error;
    }
}
