<?php

declare(strict_types=1);

/* PJMC Status — Part 18H.3B
 * First-publication transaction and durable sync queue. 18H.8C.2C text/photo/video pilot guard.
 * Internal helper only. Do not enable writes until private media access,
 * Firestore sync, and published-media cleanup protections are integrated.
 */
if (!defined('PJMC_STATUS_PUBLISH_INTERNAL')
    || PJMC_STATUS_PUBLISH_INTERNAL !== true) {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/status_publish_sync.php';

/* Lock a required row without opening a consistent-read snapshot first. */
function pjptLock(PDO $conn, string $sql, array $params, string $message): void
{
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $found = $stmt->fetchColumn() !== false;
    $stmt->closeCursor();
    pspRequire($found, $message);
}

/* The status editor locks the group before the item when saving drafts.
 * Keep the same relative order. Deadlocks must roll back, not publish twice.
 */
function pjptLockPublication(PDO $conn, int $id, int $groupId, int $adminId): void
{
    if (!$conn->inTransaction()) {
        throw new LogicException('Publication transaction required.');
    }
    pjptLock($conn, 'SELECT id FROM admins WHERE id = ? LIMIT 1 FOR UPDATE',
        [$adminId], 'Admin account unavailable.');
    pjptLock($conn, 'SELECT id FROM pjmc_status_config WHERE id = 1 LIMIT 1 FOR UPDATE',
        [], 'Status configuration unavailable.');
    pjptLock($conn, 'SELECT id FROM pjmc_status_groups WHERE id = ? AND deleted_at IS NULL LIMIT 1 FOR UPDATE',
        [$groupId], 'Status circle unavailable.');
    pjptLock($conn, 'SELECT id FROM pjmc_status_items WHERE id = ? AND group_id = ? AND deleted_at IS NULL LIMIT 1 FOR UPDATE',
        [$id, $groupId], 'Draft changed. Reload and retry.');
    pjptLock($conn, "SELECT id FROM pjmc_status_sync_queue WHERE entity_type = 'config' AND entity_key = 'global' LIMIT 1 FOR UPDATE",
        [], 'Synchronize the status configuration first.');
    pjptLock($conn, "SELECT id FROM pjmc_status_sync_queue WHERE entity_type = 'group' AND entity_key = ? LIMIT 1 FOR UPDATE",
        [(string)$groupId], 'Synchronize the status circle first.');
}

/* Caller must authenticate the admin and verify CSRF before calling.
 * Never accepts a browser-supplied payload, revision increment or storage URL.
 * Returns queued, not delivered. Only supports the first publication.
 */
function pjmcStatusCommitPublish(PDO $conn, int $id, int $revision, int $adminId, array $input): array
{
    if (!defined('PJMC_STATUS_PUBLISH_WRITES_ENABLED')
        || PJMC_STATUS_PUBLISH_WRITES_ENABLED !== true) {
        throw new DomainException('Publishing is not enabled yet.');
    }
    if ($conn->inTransaction()) {
        throw new LogicException('Publication requires its own transaction.');
    }
    pspRequire($id > 0 && $revision > 0 && $adminId > 0, 'Invalid publication identity.');
    // Fail early on invalid dates. Recalculate "now" at actual commit time.
    pjmcStatusBuildSchedule($input, pssNow());

    $before = pspLocalSnapshot($conn, $id, $revision, $adminId);
    if (!defined('PJMC_STATUS_PRIVATE_MEDIA_READY') || PJMC_STATUS_PRIVATE_MEDIA_READY !== true) {
        pspRequire(defined('PJMC_STATUS_TEXT_PILOT') && PJMC_STATUS_TEXT_PILOT === true
            && ($before['item']['status_type'] === 'text'
                || ($before['item']['status_type'] === 'photo'
                    && defined('PJMC_STATUS_PHOTO_PILOT') && PJMC_STATUS_PHOTO_PILOT === true)
                || ($before['item']['status_type'] === 'video'
                    && defined('PJMC_STATUS_VIDEO_PILOT') && PJMC_STATUS_VIDEO_PILOT === true))
            && ($input['start_mode'] ?? null) === 'now' && in_array($input['expiry_mode'] ?? null, ['1h','6h','12h','24h','48h','7d'], true),
            'Choose Publish Now and a duration from 1 Hour to 7 Days.');
    }
    $groupId = pjspPositiveInt($before['item']['group_id']);
    $deps = pjspSyncDependencies($conn, $groupId);
    // Network verification is deliberately outside the MySQL transaction.
    pjmcStatusValidateDraft($conn, $id, $revision, $adminId);
    pspRequire($before === pspLocalSnapshot($conn, $id, $revision, $adminId)
        && $deps === pjspSyncDependencies($conn, $groupId),
        'Draft or synchronization changed. Reload and retry.');

    try {
        $conn->beginTransaction();
        pjptLockPublication($conn, $id, $groupId, $adminId);
        // Existing media writers lock the parent item before changing media.
        $locked = pspLocalSnapshot($conn, $id, $revision, $adminId);
        pspRequire($locked === $before && $deps === pjspSyncDependencies($conn, $groupId)
            && (int)$locked['group']['revision'] === $deps['group_revision'],
            'Draft or synchronization changed. Reload and retry.');

        $now = pssNow();
        $schedule = pjmcStatusBuildSchedule($input, $now);
        $payload = pjspPayload($locked, $schedule, $now);
        // Also validate the Firestore representation before recording the queue.
        pjspFirestoreFields($payload);
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $stmt = $conn->prepare("UPDATE pjmc_status_items
            SET publish_state = 'published', starts_at = ?, expires_at = ?,
                is_permanent = ?, revision = revision + 1, updated_by = ?, updated_at = UTC_TIMESTAMP()
            WHERE id = ? AND group_id = ? AND revision = ? AND publish_state = 'draft' AND deleted_at IS NULL");
        $stmt->execute([$schedule['starts_at'], $schedule['expires_at'], $schedule['is_permanent'],
            $adminId, $id, $groupId, $revision]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Publication revision conflict.');
        }

        // Unique (entity_type, entity_key) prevents a second first-publication row.
        // No upsert: an existing queue row is a conflict and rolls back the item update.
        $stmt = $conn->prepare("INSERT INTO pjmc_status_sync_queue
            (entity_type, entity_key, operation, revision, applied_revision, sync_state, payload,
             attempts, created_at, updated_at)
            VALUES ('item', ?, 'upsert', ?, 0, 'pending', ?, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())");
        $stmt->execute([(string)$id, $payload['revision'], $json]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Publication queue insertion failed.');
        }
        $conn->commit();

        return ['success'=>true, 'queued'=>true, 'firebase_synced'=>false,
            'status_id'=>$id, 'revision'=>$payload['revision'],
            'content_version'=>$payload['contentVersion'], 'schedule'=>$schedule,
            'sync_state'=>'pending'];
    } catch (Throwable $error) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $error;
    }
}
