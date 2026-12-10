<?php
declare(strict_types=1);

/* PJMC Status — Part 18H.4C
 * Internal student video authorization. No public endpoint.
 * Do not enable until atomic media sync and lifecycle cleanup are ready.
 */
if (!defined('PJMC_STATUS_VIDEO_ACCESS_INTERNAL') || PJMC_STATUS_VIDEO_ACCESS_INTERNAL !== true) {
    http_response_code(403);
    exit;
}

function psvaRequire(bool $ok): void
{
    if (!$ok) throw new DomainException('Video is unavailable.');
}

function psvaPositive($value): int
{
    psvaRequire(is_int($value) || is_string($value));
    $n = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    psvaRequire($n !== false);
    return (int)$n;
}

function psvaStudent(): int
{
    psvaRequire(session_status() === PHP_SESSION_ACTIVE && session_name() === 'PJMC_STUDENT_SESSION');
    return psvaPositive($_SESSION['student_id'] ?? null);
}

function psvaSnapshot(PDO $conn, int $student, int $id, int $version, string $media): array
{
    $sql = "SELECT i.*, s.class AS student_class, s.status AS student_status,
        s.approval_status AS student_approval, g.is_active AS group_active,
        g.deleted_at AS group_deleted, g.revision AS group_revision,
        c.is_enabled AS system_enabled, c.revision AS config_revision,
        u.storage_key AS upload_key, u.media_version AS upload_version,
        u.storage_provider, u.upload_state, u.verified_at, u.deleted_at AS upload_deleted,
        u.actual_size, u.expected_size, u.verified_duration_ms, u.mime_type, u.remote_etag
        FROM pjmc_status_items i
        INNER JOIN students s ON s.id = ?
        INNER JOIN pjmc_status_groups g ON g.id = i.group_id
        INNER JOIN pjmc_status_config c ON c.id = 1
        INNER JOIN pjmc_status_membership_outbox m ON m.member_id = s.id
            AND m.revision = m.applied_revision
        INNER JOIN pjmc_status_sync_queue iq ON iq.entity_type = 'item'
            AND iq.entity_key = CAST(i.id AS CHAR) AND iq.revision = i.revision
            AND iq.applied_revision = i.revision AND iq.sync_state = 'synced' AND iq.operation = 'upsert'
        INNER JOIN pjmc_status_sync_queue gq ON gq.entity_type = 'group'
            AND gq.entity_key = CAST(g.id AS CHAR) AND gq.revision = g.revision
            AND gq.applied_revision = g.revision AND gq.sync_state = 'synced' AND gq.operation = 'upsert'
        INNER JOIN pjmc_status_sync_queue cq ON cq.entity_type = 'config'
            AND cq.entity_key = 'global' AND cq.revision = c.revision
            AND cq.applied_revision = c.revision AND cq.sync_state = 'synced' AND cq.operation = 'upsert'
        INNER JOIN pjmc_status_video_uploads u ON u.status_id = i.id
            AND u.storage_key = i.media_storage_key AND u.media_version = i.media_version
        WHERE i.id = ? AND i.content_version = ? AND i.media_version = ? LIMIT 1";
    $stmt = $conn->prepare($sql);
    $stmt->execute([$student,$id,$version,$media]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    psvaRequire(is_array($row));
    return $row;
}

/* Strict UTC DATETIME conversion. Never interpret a DB UTC value as IST. */
function psvaUtc($value): int
{
    psvaRequire(is_string($value));
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC'));
    psvaRequire($date !== false && $date->format('Y-m-d H:i:s') === $value);
    return $date->getTimestamp();
}

/* Pure eligibility check; callable in local tests without credentials. */
function psvaValidate(array $r, int $id, int $version, string $media, int $now): int
{
    psvaRequire(preg_match('/\A[a-f0-9]{32}\z/', $media) === 1
        && (string)$r['id'] === (string)$id && (int)$r['content_version'] === $version
        && $r['media_version'] === $media && $r['upload_version'] === $media
        && $r['student_status'] === 'Active' && $r['student_approval'] === 'Approved'
        && trim((string)$r['student_class']) !== '' && (int)$r['system_enabled'] === 1
        && (int)$r['group_active'] === 1 && $r['group_deleted'] === null
        && $r['deleted_at'] === null && $r['publish_state'] === 'published'
        && $r['status_type'] === 'video');
    psvaRequire(psvaUtc($r['starts_at']) <= $now);
    $expiry = null;
    if ((string)$r['is_permanent'] === '1') {
        psvaRequire($r['expires_at'] === null);
    } else {
        psvaRequire((string)$r['is_permanent'] === '0');
        $expiry = psvaUtc($r['expires_at']);
        psvaRequire($expiry > $now && $expiry > psvaUtc($r['starts_at']));
    }
    if ($r['audience_type'] === 'class') {
        $classes = json_decode((string)$r['target_classes'], true);
        psvaRequire(is_array($classes) && array_is_list($classes)
            && in_array((string)$r['student_class'], $classes, true));
    } else {
        psvaRequire($r['audience_type'] === 'all');
    }
    psvaRequire($r['storage_provider'] === 'supabase' && $r['upload_state'] === 'attached'
        && $r['upload_deleted'] === null && !empty($r['verified_at'])
        && is_string($r['upload_key']) && preg_match('/\Astatus\/videos\/[a-f0-9]{64}\.mp4\z/', $r['upload_key']) === 1
        && $r['upload_key'] === $r['media_storage_key'] && $r['mime_type'] === 'video/mp4'
        && $r['media_mime'] === 'video/mp4' && (int)$r['actual_size'] >= 1
        && (int)$r['actual_size'] <= 20971520 && (int)$r['actual_size'] === (int)$r['expected_size']
        && (int)$r['actual_size'] === (int)$r['media_size'] && (int)$r['verified_duration_ms'] >= 1
        && (int)$r['verified_duration_ms'] <= 60000 && (int)$r['verified_duration_ms'] === (int)$r['video_duration_ms']
        && is_string($r['remote_etag']) && $r['remote_etag'] !== '');
    // Leave room for signing latency and clock skew. No new URL near expiry.
    $ttl = $expiry === null ? 120 : min(120, $expiry - $now - 10);
    psvaRequire($ttl >= 5);
    return $ttl;
}

/* Caller must authenticate the same-origin student session, verify a POST
 * CSRF token and apply request rate limits. Never accept studentId or key
 * from the client. Keep the response private/no-store; never log the URL.
 */
function pjmcStatusStudentVideoUrl(PDO $conn, int $statusId, int $contentVersion, string $mediaVersion): array
{
    $stage = 'video_access';
    try {
        psvaRequire(defined('PJMC_STATUS_VIDEO_ACCESS_ENABLED') && PJMC_STATUS_VIDEO_ACCESS_ENABLED === true
            && defined('PJMC_STATUS_PRIVATE_MEDIA_READY') && PJMC_STATUS_PRIVATE_MEDIA_READY === true
            && !$conn->inTransaction());
        $student = psvaStudent();
        psvaRequire($statusId > 0 && $contentVersion > 0 && preg_match('/\A[a-f0-9]{32}\z/', $mediaVersion) === 1);
        $stage = 'video_database';
        $row = psvaSnapshot($conn,$student,$statusId,$contentVersion,$mediaVersion);
        $stage = 'video_eligibility';
        psvaValidate($row,$statusId,$contentVersion,$mediaVersion,time());
        if (!defined('PJMC_STATUS_VIDEO_INTERNAL')) define('PJMC_STATUS_VIDEO_INTERNAL', true);
        $stage = 'storage_helper';
        require_once dirname(__DIR__) . '/admin/status/status_video_storage.php';
        $stage = 'storage_head';
        $head = pjmcVideoHead($row['upload_key']);
        psvaRequire(is_array($head) && $head['size'] === (int)$row['actual_size']
            && $head['mime'] === 'video/mp4' && $head['etag'] === $row['remote_etag']);
        $now = time();
        $ttl = psvaValidate($row,$statusId,$contentVersion,$mediaVersion,$now);
        $stage = 'storage_sign';
        $signed = pjmcVideoPresign('GET',$row['upload_key'],$ttl);
        // Re-read fresh state before disclosing the bearer URL. If anything
        // changed, discard it rather than returning stale authorization.
        $stage = 'video_recheck';
        $fresh = psvaSnapshot($conn,$student,$statusId,$contentVersion,$mediaVersion);
        psvaRequire($fresh === $row && psvaStudent() === $student);
        psvaValidate($fresh,$statusId,$contentVersion,$mediaVersion,time());
        $stage = 'video_response';
        $expires = $signed['expires_at'] ?? null;
        psvaRequire(is_int($expires) && $expires > time() && $expires <= $now + $ttl + 5
            && ($row['expires_at'] === null || $expires <= psvaUtc($row['expires_at']))
            && is_string($signed['url'] ?? null) && strpos($signed['url'],'https://') === 0);
        return ['success'=>true,'url'=>$signed['url'],'expires_at'=>$expires,
            'status_id'=>(string)$statusId,'content_version'=>$contentVersion,'media_version'=>$mediaVersion];
    } catch (DomainException $error) {
        throw $error;
    } catch (Throwable $error) {
        throw new RuntimeException($stage, 0, $error);
    }
}
