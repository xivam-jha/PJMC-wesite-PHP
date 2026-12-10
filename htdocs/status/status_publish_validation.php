<?php

declare(strict_types=1);

/* PJMC Status — 18H.1: read-only saved draft validation.
 * Internal helper for status_editor.php. No publication, writes or URL issuance.
 * Final publishing must repeat validation and lock/recheck revision in its transaction.
 */
if (!defined('PJMC_STATUS_PUBLISH_INTERNAL') || PJMC_STATUS_PUBLISH_INTERNAL !== true) {
    http_response_code(403);
    exit;
}

/* Shared read-only editor dependencies, also used by Manage Status and workers.
 * Existing editor definitions take precedence; do not include the editor page.
 * Fallback bodies are copied from the 18H.5 editor without behavior changes.
 */

if (!function_exists('pseText')) {
    function pseText(
        $value,
        int $maxLength,
        bool $required = false
    ): ?string {

        if (!is_string($value)) {

            throw new DomainException(
                'Invalid text value.'
            );

        }

        $value = trim(

            str_replace(
                ["\r\n", "\r"],
                "\n",
                $value
            )

        );

        if ($value === '') {

            if ($required) {

                throw new DomainException(
                    'Status text is required.'
                );

            }

            return null;
        }

        $length = preg_match_all(
            '/./us',
            $value,
            $matches
        );

        if (
            $length === false
            || $length > $maxLength
        ) {

            throw new DomainException(

                'Text cannot exceed '
                . $maxLength
                . ' characters.'

            );

        }

        if (preg_match(
            '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u',
            $value
        )) {

            throw new DomainException(
                'Invalid text characters.'
            );

        }

        return $value;
    }
}

if (!function_exists('pseConfig')) {
    function pseConfig(PDO $conn): array
    {
        $stmt = $conn->query("

            SELECT
                is_enabled,
                default_text_duration,
                default_photo_duration
            FROM pjmc_status_config
            WHERE id = 1
            LIMIT 1

        ");

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $stmt->closeCursor();

        if (!is_array($row)) {

            throw new RuntimeException(
                'Status configuration unavailable.'
            );

        }

        return $row;
    }
}

if (!function_exists('pseLoad')) {
    function pseLoad(
        PDO $conn,
        int $id,
        bool $lock = false
    ): array {

        $sql = "

            SELECT *
            FROM pjmc_status_items
            WHERE id = ?
            AND deleted_at IS NULL
            LIMIT 1

        ";

        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $conn->prepare($sql);

        $stmt->execute([$id]);

        $row = $stmt->fetch(
            PDO::FETCH_ASSOC
        );

        $stmt->closeCursor();

        if (!is_array($row)) {

            throw new DomainException(
                'Status not found.'
            );

        }

        return $row;
    }
}

if (!function_exists('pseVideoEngine')) {
    function pseVideoEngine(): void
    {
        if (!defined('PJMC_STATUS_VIDEO_INTERNAL')) {
            define('PJMC_STATUS_VIDEO_INTERNAL', true);
        }
        require_once __DIR__ . '/status_video_storage.php';
    }
}

if (!function_exists('pseThumbnailEngine')) {
    function pseThumbnailEngine(): void
    {
        if (!defined('PJMC_STATUS_VIDEO_THUMBNAIL_INTERNAL')) {
            define('PJMC_STATUS_VIDEO_THUMBNAIL_INTERNAL', true);
        }
        require_once __DIR__ . '/status_video_thumbnail.php';
    }
}

if (!function_exists('pseVideoVerifiedAttached')) {
    function pseVideoVerifiedAttached(PDO $conn, array $item, int $adminId, bool $lock = false): ?array
    {
        if (empty($item['media_storage_key']) || empty($item['media_version'])) return null;
        $sql = "SELECT * FROM pjmc_status_video_uploads
            WHERE status_id = ? AND admin_id = ? AND storage_key = ? AND media_version = ?
            AND storage_provider = 'supabase'
            AND upload_state = 'attached' AND verified_at IS NOT NULL
            AND verified_duration_ms BETWEEN 1 AND 60000
            AND actual_size = expected_size AND actual_size BETWEEN 1 AND 20971520
            AND mime_type = 'video/mp4' AND remote_etag IS NOT NULL LIMIT 1";
        $stmt = $conn->prepare($sql . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([(int)$item['id'], $adminId, $item['media_storage_key'], $item['media_version']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        if (!$row || empty($row['remote_etag']) || (int)$item['media_size'] !== (int)$row['actual_size']
            || $item['media_mime'] !== 'video/mp4') return null;
        return $row;
    }
}

function pspRequire(bool $condition, string $message): void
{
    if (!$condition) throw new DomainException($message);
}

function pspUtcDate($value): ?DateTimeImmutable
{
    if ($value === null) return null;
    pspRequire(is_string($value) && preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $value) === 1,
        'Invalid saved schedule date.');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC'));
    pspRequire($date !== false && $date->format('Y-m-d H:i:s') === $value,
        'Invalid saved schedule date.');
    return $date;
}

/* An unscheduled draft may have both dates NULL. H.2 will enforce the chosen publication mode. */
function pspValidateDates(array $item, DateTimeImmutable $now): void
{
    $start = pspUtcDate($item['starts_at']);
    $end = pspUtcDate($item['expires_at']);
    $permanent = (string)$item['is_permanent'];
    pspRequire(in_array($permanent, ['0', '1'], true), 'Invalid permanent status setting.');
    pspRequire($permanent !== '1' || $end === null, 'Permanent status cannot have an expiry date.');
    if ($end !== null) {
        pspRequire($end > $now && $end > ($start ?? $now), 'Expiry must be in the future and after the start time.');
    }
}

function pspValidateItem(array $item, int $revision, array $config, DateTimeImmutable $now): void
{
    pspRequire($revision > 0 && (int)$item['revision'] === $revision, 'Draft changed. Reload and try again.');
    pspRequire((int)$item['content_version'] > 0 && $item['deleted_at'] === null
        && $item['publish_state'] === 'draft', 'Only saved unpublished drafts can be checked.');
    $type = $item['status_type'];
    pspRequire(in_array($type, ['text', 'photo', 'video'], true), 'This status type is not supported yet.');
    pseText($item['title'] ?? '', 255);
    pseText($item['header_text'] ?? '', 150);
    if ($type === 'text') {
        pseText($item['content'] ?? '', 2000, true);
    } else {
        pseText($item['caption'] ?? '', 2000);
    }
    if ($type !== 'video') {
        $duration = $item['display_duration'] ?? $config[$type === 'photo' ? 'default_photo_duration' : 'default_text_duration'];
        pspRequire(filter_var($duration, FILTER_VALIDATE_INT, ['options'=>['min_range'=>3,'max_range'=>120]]) !== false,
            'Display duration must be between 3 and 120 seconds.');
    } else {
        pspRequire($item['display_duration'] === null, 'Video duration must be automatic.');
        pspRequire(filter_var($item['video_duration_ms'], FILTER_VALIDATE_INT,
            ['options'=>['min_range'=>1,'max_range'=>60000]]) !== false, 'Invalid video duration.');
    }
    pspRequire(in_array((string)$item['show_date'], ['0','1'], true)
        && in_array((string)$item['show_time'], ['0','1'], true), 'Invalid header settings.');
    pspRequire(filter_var($item['sort_order'], FILTER_VALIDATE_INT,
        ['options'=>['min_range'=>0,'max_range'=>1000000]]) !== false, 'Invalid display order.');
    // Class-specific and action validation will be enabled in their own parts.
    pspRequire($item['audience_type'] === 'all' && $item['action_type'] === 'none',
        'This draft requires the extended audience or action editor.');
    pspValidateDates($item, $now);
}

function pspValidateJpeg(array $media, int $maxBytes, int $maxEdge): void
{
    $data = $media['image_data'] ?? null;
    pspRequire(is_string($data) && strlen($data) >= 1 && strlen($data) <= $maxBytes
        && strlen($data) === (int)($media['image_size'] ?? 0)
        && ($media['mime_type'] ?? '') === 'image/jpeg', 'Saved image is missing or invalid.');
    $info = @getimagesizefromstring($data);
    pspRequire(is_array($info) && ($info[2] ?? null) === IMAGETYPE_JPEG
        && $info[0] >= 1 && $info[1] >= 1 && max($info[0], $info[1]) <= $maxEdge
        && $info[0] === (int)($media['image_width'] ?? 0)
        && $info[1] === (int)($media['image_height'] ?? 0), 'Saved image dimensions are invalid.');
}

/* Read local state using the actual editor helpers. This is an advisory check only. */
function pspLocalSnapshot(PDO $conn, int $id, int $revision, int $adminId): array
{
    pspRequire($id > 0 && $adminId > 0, 'Invalid draft identity.');
    $stmt = $conn->prepare('SELECT id FROM admins WHERE id = ? LIMIT 1');
    $stmt->execute([$adminId]);
    $admin = $stmt->fetchColumn();
    $stmt->closeCursor();
    pspRequire($admin !== false, 'Admin account unavailable.');

    $config = pseConfig($conn);
    pspRequire((int)$config['is_enabled'] === 1, 'Enable the Status System first.');
    $item = pseLoad($conn, $id);
    pspValidateItem($item, $revision, $config, new DateTimeImmutable('now', new DateTimeZone('UTC')));

    $stmt = $conn->prepare('SELECT id, revision, is_active FROM pjmc_status_groups WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([(int)$item['group_id']]);
    $group = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    pspRequire(is_array($group) && (int)$group['is_active'] === 1, 'Choose an active status circle.');

    $stmt = $conn->prepare("SELECT 1 FROM pjmc_status_sync_queue WHERE entity_type = 'item' AND entity_key = ? LIMIT 1");
    $stmt->execute([(string)$id]);
    $hasSync = $stmt->fetchColumn() !== false;
    $stmt->closeCursor();
    pspRequire(!$hasSync, 'Previously synchronized status requires the publishing manager.');

    $type = $item['status_type'];
    $video = null;
    if ($type === 'text') {
        pspRequire(empty($item['media_storage_key']) && empty($item['media_version'])
            && empty($item['media_url']) && empty($item['thumbnail_url'])
            && empty($item['media_mime']) && (int)$item['media_size'] === 0
            && $item['video_duration_ms'] === null, 'Unexpected media on text status.');
    } else {
        $version = (string)$item['media_version'];
        pspRequire(preg_match('/\A[a-f0-9]{32}\z/', $version) === 1 && !empty($item['media_storage_key'])
            && empty($item['media_url']) && empty($item['thumbnail_url']), 'Save the private media first.');
        if ($type === 'photo') {
            // Read the complete saved image metadata and bytes together.
            // The preview reader need not return dimensions; publication does.
            $stmt = $conn->prepare("SELECT m.media_version, m.image_data, m.mime_type,
                m.image_width, m.image_height, m.image_size
                FROM pjmc_status_photo_media m
                INNER JOIN pjmc_status_items i ON i.id = m.status_id
                    AND i.media_version = m.media_version
                WHERE m.status_id = ? AND m.media_version = ?
                    AND i.status_type = 'photo' AND i.publish_state = 'draft'
                    AND i.deleted_at IS NULL LIMIT 1");
            $stmt->execute([$id, $version]);
            $photo = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
            pspRequire(is_array($photo), 'Save a photo before publishing.');
            pspValidateJpeg($photo, 300 * 1024, 1280);
            pspRequire($item['media_mime'] === 'image/jpeg' && (int)$item['media_size'] === (int)$photo['image_size']
                && $item['video_duration_ms'] === null, 'Photo metadata does not match the saved draft.');
        } else {
            $video = pseVideoVerifiedAttached($conn, $item, $adminId);
            pspRequire(is_array($video) && (int)$item['video_duration_ms'] === (int)$video['verified_duration_ms'],
                'Save a verified Supabase video before publishing.');
            pseVideoEngine();
            pspRequire((pjmcVideoConfig()['provider'] ?? '') === 'supabase', 'Supabase storage is required.');
            pjmcVideoValidateKey((string)$video['storage_key']);
            pspRequire(preg_match('/\A"[a-fA-F0-9-]{1,128}"\z/', (string)$video['remote_etag']) === 1,
                'Saved video verification is invalid.');
            pseThumbnailEngine();
            $thumb = pjmcVideoThumbnailRead($conn, $id, $version);
            pspRequire(is_array($thumb), 'Capture and save the video thumbnail first.');
            pspValidateJpeg($thumb, 100 * 1024, 640);
        }
    }
    // Only internal state is returned here; never send keys or row contents to browser.
    return ['item'=>$item, 'group'=>$group, 'config'=>$config, 'video'=>$video];
}

function pjmcStatusValidateDraft(PDO $conn, int $id, int $revision, int $adminId): array
{
    if ($conn->inTransaction()) throw new LogicException('Draft readiness requires a separate read-only check.');
    $before = pspLocalSnapshot($conn, $id, $revision, $adminId);
    if ($before['video'] !== null) {
        $video = $before['video'];
        $remote = pjmcVideoVerifyUpload((string)$video['storage_key'], (int)$video['actual_size']);
        pspRequire(hash_equals((string)$video['remote_etag'], (string)$remote['etag']),
            'Stored video has changed. Replace and verify it again.');
    }
    // A concurrent edit, disable or replacement must invalidate this check.
    $after = pspLocalSnapshot($conn, $id, $revision, $adminId);
    pspRequire($before === $after, 'Draft or configuration changed. Reload and try again.');
    return ['success'=>true, 'message'=>'Saved draft passed readiness checks. Not published.',
        'status_id'=>$id, 'revision'=>$revision, 'status_type'=>$after['item']['status_type'], 'published'=>false];
}
