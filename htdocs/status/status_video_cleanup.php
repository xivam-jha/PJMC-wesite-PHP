<?php

declare(strict_types=1);

/* PJMC Status System — Part 18H.6A
 * Supabase cleanup: abandoned uploads and pre-publication retired drafts.
 * Never delete previously attached objects after item synchronization begins
 * until the published-media retirement and acknowledgement pipeline is ready.
 * Never expose this helper as an endpoint.
 */

if (!defined('PJMC_STATUS_VIDEO_CLEANUP_INTERNAL')
    || PJMC_STATUS_VIDEO_CLEANUP_INTERNAL !== true) {
    http_response_code(403);
    exit;
}

if (!defined('PJMC_STATUS_VIDEO_INTERNAL')) {
    define('PJMC_STATUS_VIDEO_INTERNAL', true);
}
require_once __DIR__ . '/status_video_storage.php';

const PVC_BATCH_MAX = 3;

/* Refuse execution if an old R2 engine is still installed.
 * Configuration is checked locally; no network request is needed. */
function pvcAssertSupabaseStorage(): void
{
    $config = pjmcVideoConfig();
    if (($config['provider'] ?? null) !== 'supabase'
        || ($config['bucket'] ?? null) !== 'pjmc-status-media') {
        throw new RuntimeException('Supabase video storage engine is required.');
    }
}

/* Once publishing begins, retired objects need a separate remote-reference proof. */
function pvcPublicationStarted(PDO $conn): bool
{
    $stmt = $conn->query("SELECT 1 FROM pjmc_status_sync_queue
        WHERE entity_type = 'item' LIMIT 1");
    $synced = $stmt->fetchColumn() !== false;
    $stmt->closeCursor();

    $stmt = $conn->query("SELECT 1 FROM pjmc_status_items
        WHERE status_type = 'video' AND publish_state <> 'draft' LIMIT 1");
    $published = $stmt->fetchColumn() !== false;
    $stmt->closeCursor();

    return $synced || $published;
}

/* Preserve the existing guard for previously attached media. */
function pvcAssertDraftOnly(PDO $conn): void
{
    if (pvcPublicationStarted($conn)) {
        throw new DomainException('Previously attached video requires synchronized retirement.');
    }
}

/* These terminal states cannot be attached by the current editor. The
 * attached_at field is never cleared by the existing retirement operation. */
function pvcNeverAttached(array $row): bool
{
    return array_key_exists('attached_at', $row)
        && $row['attached_at'] === null
        && in_array($row['upload_state'] ?? null, ['cancelled', 'expired', 'failed'], true);
}

/* Classify abandoned, unattached uploads. No remote deletion here. Old R2 records are left untouched. */
function pvcExpire(PDO $conn): int
{
    $stmt = $conn->prepare("UPDATE pjmc_status_video_uploads
        SET upload_state = 'expired',
            cleanup_after = GREATEST(DATE_ADD(upload_expires_at, INTERVAL 24 HOUR),
                DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 HOUR)),
            updated_at = UTC_TIMESTAMP()
        WHERE storage_provider = 'supabase'
          AND status_id IS NULL AND attached_at IS NULL
          AND deleted_at IS NULL
          AND ((upload_state = 'pending' AND upload_expires_at <= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR))
            OR (upload_state IN ('uploaded','verified')
                AND COALESCE(verified_at, uploaded_at, created_at) <= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)))
        ORDER BY id ASC LIMIT 100");
    $stmt->execute();
    $count = $stmt->rowCount();

    $stmt = $conn->prepare("UPDATE pjmc_status_video_uploads
        SET cleanup_after = GREATEST(DATE_ADD(upload_expires_at, INTERVAL 24 HOUR),
                DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 HOUR)),
            updated_at = UTC_TIMESTAMP()
        WHERE storage_provider = 'supabase'
          AND status_id IS NULL AND attached_at IS NULL
          AND deleted_at IS NULL AND upload_state IN ('failed','cancelled','expired')
          AND cleanup_after IS NULL
        ORDER BY id ASC LIMIT 100");
    $stmt->execute();
    return $count + $stmt->rowCount();
}

/* Same eligibility filter is used by the scan and locked recheck. */
function pvcEligibleSql(): string
{
    return "u.storage_provider = 'supabase'
        AND u.status_id IS NULL AND u.deleted_at IS NULL
        AND u.cleanup_after IS NOT NULL AND u.cleanup_after <= UTC_TIMESTAMP()
        AND u.upload_expires_at <= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)
        AND ((u.upload_state IN ('cancelled','expired','failed') AND u.attached_at IS NULL)
            OR u.upload_state = 'cleanup_pending')";
}

/* Include even soft-deleted status rows when checking references. */
function pvcHasReference(PDO $conn, array $row): bool
{
    $stmt = $conn->prepare("SELECT 1 FROM pjmc_status_items
        WHERE media_storage_key = ? OR media_version = ? LIMIT 1");
    $stmt->execute([$row['storage_key'], $row['media_version']]);
    $found = $stmt->fetchColumn() !== false;
    $stmt->closeCursor();
    return $found;
}

function pvcCandidates(PDO $conn, int $limit): array
{
    $limit = max(1, min(PVC_BATCH_MAX, $limit));
    // After publication, scan only terminal uploads that were never attached.
    // The locked deletion path repeats the safety check independently.
    $scope = pvcPublicationStarted($conn)
        ? " AND u.attached_at IS NULL AND u.upload_state IN ('cancelled','expired','failed')"
        : '';
    $stmt = $conn->query("SELECT u.id FROM pjmc_status_video_uploads u
        WHERE " . pvcEligibleSql() . $scope . "
        AND NOT EXISTS (SELECT 1 FROM pjmc_status_items i
            WHERE i.media_storage_key = u.storage_key OR i.media_version = u.media_version)
        ORDER BY u.cleanup_after ASC, u.id ASC LIMIT " . $limit);
    $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $stmt->closeCursor();
    return array_map('intval', $ids);
}

/* Retry with bounded backoff. Do not store signed URLs or secrets. */
function pvcRetry(PDO $conn, array $row, string $message): void
{
    $attempts = min(2147483647, (int)$row['cleanup_attempts'] + 1);
    $delay = min(1440, 15 * (2 ** min(7, $attempts - 1)));
    $stmt = $conn->prepare("UPDATE pjmc_status_video_uploads
        SET cleanup_attempts = ?, cleanup_after = ?, last_error = ?, updated_at = UTC_TIMESTAMP()
        WHERE id = ? AND storage_provider = 'supabase' AND status_id IS NULL
          AND deleted_at IS NULL");
    $stmt->execute([$attempts, gmdate('Y-m-d H:i:s', time() + $delay * 60),
        $message, (int)$row['id']]);
    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException('Unable to record cleanup retry.');
    }
}

/* Lock the upload row throughout deletion. Only terminal uploads qualify.
 * The existing editor cannot attach a terminal upload. */
function pvcDeleteOne(PDO $conn, int $id): string
{
    if ($id < 1 || $conn->inTransaction()) {
        throw new LogicException('Invalid cleanup operation.');
    }
    pvcAssertSupabaseStorage();
    try {
        $conn->beginTransaction();
        $stmt = $conn->prepare("SELECT u.* FROM pjmc_status_video_uploads u
            WHERE u.id = ? AND " . pvcEligibleSql() . " LIMIT 1 FOR UPDATE");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        if (!$row) {
            $conn->commit();
            return 'skipped';
        }
        if (($row['storage_provider'] ?? null) !== 'supabase') {
            throw new RuntimeException('Unexpected video storage provider.');
        }
        if (!pvcNeverAttached($row)) {
            // A publication could have started after the candidate scan.
            if (pvcPublicationStarted($conn)) {
                $conn->commit();
                return 'skipped';
            }
        }
        if (pvcHasReference($conn, $row)) {
            $conn->commit();
            return 'skipped';
        }

        try {
            $key = pjmcVideoValidateKey((string)$row['storage_key']);
            if (pjmcVideoDelete($key) !== true) {
                throw new RuntimeException('Storage deletion not confirmed.');
            }
        } catch (Throwable $error) {
            pvcRetry($conn, $row, 'Storage deletion failed. Retry scheduled.');
            $conn->commit();
            return 'retry';
        }

        $stmt = $conn->prepare("UPDATE pjmc_status_video_uploads
            SET upload_state = 'deleted', deleted_at = UTC_TIMESTAMP(),
                cleanup_after = NULL, last_error = NULL, updated_at = UTC_TIMESTAMP()
            WHERE id = ? AND storage_provider = 'supabase'
              AND status_id IS NULL AND deleted_at IS NULL");
        $stmt->execute([$id]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Unable to record cleanup result.');
        }
        $conn->commit();
        return 'deleted';
    } catch (Throwable $error) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $error;
    }
}

/* Caller must verify admin authentication, CSRF and explicit approval.
 * Default is a read-only scan; no expiry updates or remote requests. */
function pjmcVideoCleanupRun(PDO $conn, bool $execute = false, int $limit = 1): array
{
    if ($conn->inTransaction()) {
        throw new LogicException('Cleanup requires its own transaction.');
    }
    if ($execute) {
        pvcAssertSupabaseStorage();
    }
    $marked = $execute ? pvcExpire($conn) : 0;
    $ids = pvcCandidates($conn, $limit);
    $result = ['dry_run' => !$execute, 'marked' => $marked,
        'candidates' => count($ids), 'deleted' => 0, 'retry' => 0, 'skipped' => 0];
    if (!$execute) {
        return $result;
    }
    foreach ($ids as $id) {
        $state = pvcDeleteOne($conn, $id);
        $result[$state]++;
    }
    return $result;
}
