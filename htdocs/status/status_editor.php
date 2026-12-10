<?php

declare(strict_types=1);

/*
 * PJMC Native Status System
 * Part 18H.5 — Saved draft publication settings (read-only preview)
 * Text, Photo and Video Status Editor
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/../../config.php';

// The media helper is internal and cannot be accessed directly.
if (!defined('PJMC_STATUS_PHOTO_INTERNAL')) {
    define('PJMC_STATUS_PHOTO_INTERNAL', true);
}
require_once __DIR__ . '/status_photo_media.php';

$conn->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);


/* =====================================================
   CSRF PROTECTION
   ===================================================== */

if (empty($_SESSION['pjmc_status_editor_csrf'])) {

    $_SESSION['pjmc_status_editor_csrf'] =
        bin2hex(random_bytes(32));

}

$csrf = $_SESSION['pjmc_status_editor_csrf'];


/* =====================================================
   HTML ESCAPE
   ===================================================== */

function pseEscape($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}


/* =====================================================
   ID VALIDATION
   ===================================================== */

function pseId($value): int
{
    $id = filter_var(

        $value,

        FILTER_VALIDATE_INT,

        [
            'options' => [
                'min_range' => 1
            ]
        ]

    );

    if ($id === false) {

        throw new DomainException(
            'Invalid record identity.'
        );

    }

    return (int)$id;
}


/* =====================================================
   TEXT VALIDATION
   ===================================================== */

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


/* =====================================================
   LOAD DEFAULT CONFIGURATION
   ===================================================== */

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


/* =====================================================
   LOAD AVAILABLE CIRCLES
   ===================================================== */

function pseGroups(PDO $conn): array
{
    $stmt = $conn->query("

        SELECT
            id,
            name,
            cover_url,
            is_active,
            is_pinned,
            sort_order
        FROM pjmc_status_groups
        WHERE deleted_at IS NULL
        ORDER BY
            is_pinned DESC,
            sort_order ASC,
            id ASC

    ");

    $rows = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    $stmt->closeCursor();

    return $rows;
}


/* =====================================================
   LOAD STATUS RECORD
   ===================================================== */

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


/* =====================================================
   VALIDATE STATUS DURATION
   ===================================================== */

function pseDuration($value): ?int
{
    if ($value === '') {
        return null;
    }

    $duration = filter_var(

        $value,

        FILTER_VALIDATE_INT,

        [
            'options' => [
                'min_range' => 3,
                'max_range' => 120
            ]
        ]

    );

    if ($duration === false) {

        throw new DomainException(
            'Duration must be between 3 and 120 seconds.'
        );

    }

    return (int)$duration;
}


/* =====================================================
   SAVE TEXT / PHOTO DRAFT
   ===================================================== */

function pseVideoEngine(): void
{
    if (!defined('PJMC_STATUS_VIDEO_INTERNAL')) {
        define('PJMC_STATUS_VIDEO_INTERNAL', true);
    }
    require_once __DIR__ . '/status_video_storage.php';
}

function pseThumbnailEngine(): void
{
    if (!defined('PJMC_STATUS_VIDEO_THUMBNAIL_INTERNAL')) {
        define('PJMC_STATUS_VIDEO_THUMBNAIL_INTERNAL', true);
    }
    require_once __DIR__ . '/status_video_thumbnail.php';
}

/* The database, not the browser, decides whether attached media is verified. */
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

function pseKind($value): string
{
    return in_array($value, ['text', 'photo', 'video'], true) ? $value : 'text';
}

/* Only an owned, metadata-verified, unattached upload may be attached. */
function pseVideoUpload(PDO $conn, string $uploadId, int $adminId): array
{
    if (!preg_match('/\A[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}\z/', $uploadId)) {
        throw new DomainException('Invalid video upload identity.');
    }
    $stmt = $conn->prepare("SELECT * FROM pjmc_status_video_uploads
        WHERE upload_id = ? AND admin_id = ? AND status_id IS NULL
        AND storage_provider = 'supabase'
        AND upload_state = 'verified' AND verified_at IS NOT NULL
        AND verified_duration_ms BETWEEN 1 AND 60000
        AND COALESCE(verified_at, uploaded_at, created_at) > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)
        LIMIT 1 FOR UPDATE");
    $stmt->execute([$uploadId, $adminId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    if (!$row || !preg_match('/\A[a-f0-9]{32}\z/', (string)$row['media_version'])
        || $row['mime_type'] !== 'video/mp4' || empty($row['remote_etag'])
        || (int)$row['actual_size'] !== (int)$row['expected_size']
        || (int)$row['actual_size'] < 1 || (int)$row['actual_size'] > 20971520
        || $row['verified_at'] === null || (int)$row['verified_duration_ms'] < 1
        || (int)$row['verified_duration_ms'] > 60000) {
        throw new DomainException('Verify the video upload first.');
    }
    pseVideoEngine();
    pjmcVideoValidateKey((string)$row['storage_key']);
    return $row;
}

/* Old objects are retained, never deleted in a draft transaction.
 * Keep storage_provider unchanged, including for legacy R2 rows.
 * The later cleanup worker must check all local/remote references. */
function pseVideoRetire(PDO $conn, int $statusId, string $key): void
{
    if ($key === '') return;
    $stmt = $conn->prepare("UPDATE pjmc_status_video_uploads
        SET status_id = NULL, upload_state = 'cleanup_pending',
            cleanup_after = GREATEST(DATE_ADD(upload_expires_at, INTERVAL 1 HOUR),
                DATE_ADD(UTC_TIMESTAMP(), INTERVAL 24 HOUR)), updated_at = UTC_TIMESTAMP()
        WHERE status_id = ? AND storage_key = ? AND upload_state = 'attached'");
    $stmt->execute([$statusId, $key]);
    if ($stmt->rowCount() !== 1) {
        throw new DomainException('Existing video storage record is unavailable.');
    }
}

function pseVideoAttach(PDO $conn, int $id, array $upload): void
{
    if (($upload['storage_provider'] ?? '') !== 'supabase') {
        throw new DomainException('Choose a verified Supabase video.');
    }
    $stmt = $conn->prepare("UPDATE pjmc_status_video_uploads
        SET status_id = ?, upload_state = 'attached', attached_at = UTC_TIMESTAMP(),
            cleanup_after = NULL, updated_at = UTC_TIMESTAMP()
        WHERE id = ? AND status_id IS NULL AND storage_provider = 'supabase'
        AND upload_state = 'verified' AND verified_at IS NOT NULL AND verified_duration_ms BETWEEN 1 AND 60000");
    $stmt->execute([$id, (int)$upload['id']]);
    if ($stmt->rowCount() !== 1) throw new RuntimeException('Video attachment conflict.');
    $stmt = $conn->prepare("UPDATE pjmc_status_items SET media_url = NULL, thumbnail_url = NULL,
        media_storage_key = ?, media_mime = 'video/mp4', media_size = ?, media_version = ?,
        video_duration_ms = ?, revision = revision + 1, content_version = content_version + 1,
        updated_at = UTC_TIMESTAMP() WHERE id = ?");
    $stmt->execute([$upload['storage_key'], (int)$upload['actual_size'], $upload['media_version'],
        (int)$upload['verified_duration_ms'], $id]);
}

function pseVideoClear(PDO $conn, int $id): void
{
    $stmt = $conn->prepare("UPDATE pjmc_status_items SET media_url = NULL, thumbnail_url = NULL,
        media_storage_key = NULL, media_mime = NULL, media_size = 0, media_version = NULL,
        video_duration_ms = NULL, revision = revision + 1, content_version = content_version + 1,
        updated_at = UTC_TIMESTAMP() WHERE id = ?");
    $stmt->execute([$id]);
}

/* Issue a fresh short-lived preview URL for an attached private draft. */
function pseVideoPreview(PDO $conn, int $id, int $adminId): array
{
    $stmt = $conn->prepare("SELECT u.storage_key FROM pjmc_status_video_uploads u
        INNER JOIN pjmc_status_items i ON i.id = u.status_id
        AND i.media_storage_key = u.storage_key AND i.media_version = u.media_version
        INNER JOIN admins a ON a.id = u.admin_id
        WHERE i.id = ? AND u.admin_id = ? AND u.upload_state = 'attached'
        AND u.storage_provider = 'supabase' AND u.verified_at IS NOT NULL
        AND u.verified_duration_ms BETWEEN 1 AND 60000
        AND u.actual_size = u.expected_size AND u.actual_size BETWEEN 1 AND 20971520
        AND u.mime_type = 'video/mp4' AND u.remote_etag IS NOT NULL AND u.remote_etag <> ''
        AND i.media_size = u.actual_size AND i.media_mime = 'video/mp4'
        AND i.status_type = 'video' AND i.publish_state = 'draft' AND i.deleted_at IS NULL LIMIT 1");
    $stmt->execute([$id, $adminId]);
    $key = $stmt->fetchColumn();
    $stmt->closeCursor();
    if ($key === false) throw new DomainException('Saved video preview is unavailable.');
    pseVideoEngine();
    $signed = pjmcVideoReadUrl((string)$key);
    return ['success' => true, 'preview_url' => $signed['url'], 'expires_at' => $signed['expires_at']];
}

function pseSaveDraft(

    PDO $conn,

    array $input,

    int $adminId,
    array $files = []

): int {

    $id = ($input['id'] ?? '0') === '0'

        ? 0

        : pseId($input['id']);

    $type = $input['status_type'] ?? 'text';
    if (!in_array($type, ['text', 'photo', 'video'], true)) {
        throw new DomainException('Unsupported status type.');
    }
    $isPhoto = $type === 'photo';
    $isVideo = $type === 'video';
    $videoId = $isVideo ? ($input['video_upload_id'] ?? '') : '';
    if (!is_string($videoId)) throw new DomainException('Invalid video upload.');
    $removeVideo = $isVideo && ($input['remove_video'] ?? '') === '1';
    if ($isVideo && (($removeVideo && $videoId !== '') || ($id === 0 && $videoId === ''))) {
        throw new DomainException('Complete a video upload first.');
    }
    $thumbnail = null;
    if ($isVideo && !$removeVideo) {
        pseThumbnailEngine();
        $thumbnail = pjmcVideoThumbnailProcess($input['video_thumbnail'] ?? null);
        if ($videoId !== '' && $thumbnail === null) {
            throw new DomainException('Capture the video thumbnail before saving.');
        }
    }
    $old = null;
    $remove = $isPhoto && ($input['remove_photo'] ?? '') === '1';
    $photo = null;
    if ($isPhoto && isset($files['photo'])) {
        if (!is_array($files['photo'])) {
            throw new DomainException('Invalid photo upload.');
        }
        $photo = pjmcPhotoProcess($files['photo']);
    }
    if ($photo !== null && $remove) {
        throw new DomainException('Select a replacement or remove the photo, not both.');
    }
    if ($isPhoto && $id === 0 && $photo === null) {
        throw new DomainException('Choose a photo first.');
    }

    $groupId = pseId(

        $input['group_id'] ?? null

    );

    $title = pseText(

        $input['title'] ?? '',

        255

    );

    $content = pseText(

        $input['content'] ?? '',

        2000,

        !$isPhoto && !$isVideo

    );
    $caption = ($isPhoto || $isVideo) ? $content : null;
    if ($isPhoto || $isVideo) {
        $content = null;
    }

    $headerText = pseText(

        $input['header_text'] ?? '',

        150

    );

    $duration = $isVideo ? null : pseDuration($input['display_duration'] ?? '');

    $showDate =

        ($input['show_date'] ?? '') === '1'

            ? 1

            : 0;

    $showTime =

        ($input['show_time'] ?? '') === '1'

            ? 1

            : 0;

    $sortOrder = filter_var(

        $input['sort_order'] ?? '1',

        FILTER_VALIDATE_INT,

        [
            'options' => [
                'min_range' => 0,
                'max_range' => 1000000
            ]
        ]

    );

    if ($sortOrder === false) {

        throw new DomainException(
            'Invalid display order.'
        );

    }

    try {

        $conn->beginTransaction();


        /* Verify selected circle. */

        $groupStmt = $conn->prepare("

            SELECT id
            FROM pjmc_status_groups
            WHERE id = ?
            AND deleted_at IS NULL
            LIMIT 1
            FOR UPDATE

        ");

        $groupStmt->execute([
            $groupId
        ]);

        $group = $groupStmt->fetchColumn();

        $groupStmt->closeCursor();

        if ($group === false) {

            throw new DomainException(
                'Selected circle is unavailable.'
            );

        }


        /* =================================================
           CREATE NEW DRAFT
           ================================================= */

        if ($id === 0) {

            $stmt = $conn->prepare("

                INSERT INTO pjmc_status_items
                (
                    group_id,
                    status_type,
                    title,
                    content,
                    caption,
                    header_text,
                    show_date,
                    show_time,
                    display_duration,
                    audience_type,
                    action_type,
                    is_permanent,
                    is_pinned,
                    sort_order,
                    publish_state,
                    revision,
                    content_version,
                    created_by,
                    updated_by,
                    created_at,
                    updated_at
                )
                VALUES
                (
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    'all',
                    'none',
                    0,
                    0,
                    ?,
                    'draft',
                    1,
                    1,
                    ?,
                    ?,
                    UTC_TIMESTAMP(),
                    UTC_TIMESTAMP()
                )

            ");

            $stmt->execute([

                $groupId,
                $type,
                $title,
                $content,
                $caption,
                $headerText,

                $showDate,

                $showTime,

                $duration,

                $sortOrder,

                $adminId,

                $adminId

            ]);

            $id = (int)$conn->lastInsertId();

            if ($id <= 0) {

                throw new RuntimeException(
                    'Unable to create status.'
                );

            }

        } else {


            /* =============================================
               EDIT EXISTING DRAFT
               ============================================= */

            $old = pseLoad(

                $conn,

                $id,

                true

            );

            if (

                $old['status_type'] !== $type

                || $old['publish_state'] !== 'draft'

            ) {

                throw new DomainException(
                    'Only unpublished drafts of the same type can be edited.'
                );

            }

            $expectedRevision = pseId(

                $input['revision'] ?? null

            );

            if (

                (int)$old['revision']

                !== $expectedRevision

            ) {

                throw new DomainException(
                    'Status has changed. Refresh and try again.'
                );

            }


            // Refuse previously synchronized records in this draft-only editor.
            $check = $conn->prepare("SELECT COUNT(*) FROM pjmc_status_sync_queue
                WHERE entity_type = 'item' AND entity_key = ?");
            $check->execute([(string)$id]);
            $hadSync = (int)$check->fetchColumn() > 0;
            $check->closeCursor();
            if ($hadSync) {
                throw new DomainException('This status requires synchronized editing.');
            }

            /* Detect meaningful changes. */

            $contentChanged =

                (string)$old['title']
                    !== (string)$title

                || (string)$old['content']
                    !== (string)$content

                || (string)$old['caption'] !== (string)$caption

                || (string)$old['header_text']
                    !== (string)$headerText;


            $durationChanged =

                (
                    $old['display_duration'] === null

                        ? null

                        : (int)$old['display_duration']

                ) !== $duration;


            $changed =

                $contentChanged

                || $durationChanged

                || (int)$old['group_id']
                    !== $groupId

                || (int)$old['show_date']
                    !== $showDate

                || (int)$old['show_time']
                    !== $showTime

                || (int)$old['sort_order']
                    !== $sortOrder;


            if ($changed) {

                $stmt = $conn->prepare("

                    UPDATE pjmc_status_items

                    SET

                        group_id = ?,

                        title = ?,

                        content = ?,
                        caption = ?,

                        header_text = ?,

                        show_date = ?,

                        show_time = ?,

                        display_duration = ?,

                        sort_order = ?,

                        revision = revision + 1,

                        content_version =
                            content_version + ?,

                        updated_by = ?,

                        updated_at = UTC_TIMESTAMP()

                    WHERE id = ?

                    AND revision = ?

                    AND publish_state = 'draft'

                    AND deleted_at IS NULL

                ");

                $stmt->execute([

                    $groupId,

                    $title,

                    $content,
                    $caption,

                    $headerText,

                    $showDate,

                    $showTime,

                    $duration,

                    $sortOrder,

                    $contentChanged ? 1 : 0,

                    $adminId,

                    $id,

                    $expectedRevision

                ]);

                if ($stmt->rowCount() !== 1) {

                    throw new RuntimeException(
                        'Status update conflict.'
                    );

                }

            }

        }


        // Media and metadata share the same transaction as the draft.
        if ($isPhoto) {
            if ($photo !== null) {
                pjmcPhotoSave($conn, $id, $photo);
            } elseif ($remove && !empty($old['media_version'])) {
                pjmcPhotoRemove($conn, $id);
            }
        }

        if ($isVideo) {
            pseThumbnailEngine();
            $oldKey = (string)($old['media_storage_key'] ?? '');
            $oldVersion = (string)($old['media_version'] ?? '');
            if ($videoId !== '') {
                // Attach, retire and save thumbnail in the same transaction.
                $upload = pseVideoUpload($conn, $videoId, $adminId);
                if ($oldVersion !== '') pjmcVideoThumbnailRemove($conn, $id, $oldVersion);
                pseVideoRetire($conn, $id, $oldKey);
                pseVideoAttach($conn, $id, $upload);
                pjmcVideoThumbnailSave($conn, $id, (string)$upload['media_version'], $thumbnail);
            } elseif ($removeVideo) {
                if ($oldVersion !== '') pjmcVideoThumbnailRemove($conn, $id, $oldVersion);
                pseVideoRetire($conn, $id, $oldKey);
                if ($oldKey !== '' || $oldVersion !== '') pseVideoClear($conn, $id);
            } elseif ($oldKey !== '' || $oldVersion !== '') {
                $verified = pseVideoVerifiedAttached($conn, $old, $adminId, true);
                if ($verified === null) {
                    throw new DomainException('This saved video is not verified. Replace or remove it.');
                }
                if ($thumbnail !== null) {
                    pjmcVideoThumbnailSave($conn, $id, $oldVersion, $thumbnail);
                } elseif (pjmcVideoThumbnailMetadata($conn, $id, $oldVersion) === null) {
                    throw new DomainException('Capture the video thumbnail before saving.');
                }
                $verifiedDuration = (int)$verified['verified_duration_ms'];
                if ((int)$old['video_duration_ms'] !== $verifiedDuration || $thumbnail !== null) {
                    $stmt = $conn->prepare("UPDATE pjmc_status_items SET video_duration_ms = ?,
                        revision = revision + 1, content_version = content_version + 1,
                        updated_by = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?");
                    $stmt->execute([$verifiedDuration, $adminId, $id]);
                }
            }
        }

        /*
         * Drafts remain in MySQL.
         *
         * Do not publish incomplete content
         * to student Firebase collections.
         */

        $conn->commit();

        return $id;

    } catch (Throwable $error) {

        if ($conn->inTransaction()) {

            $conn->rollBack();

        }

        throw $error;

    }
}


/* =====================================================
   DELETE UNPUBLISHED DRAFT
   ===================================================== */

function pseDeleteDraft(

    PDO $conn,

    int $id,

    int $revision,

    int $adminId

): void {

    try {

        $conn->beginTransaction();

        $row = pseLoad(
            $conn,
            $id,
            true
        );

        if (

            $row['publish_state'] !== 'draft'

            || !in_array($row['status_type'], ['text', 'photo', 'video'], true)

            || (int)$row['revision'] !== $revision

        ) {

            throw new DomainException(
                'This draft cannot be deleted.'
            );

        }

        /*
         * Published or previously synchronized
         * statuses require the full sync pipeline.
         */

        $check = $conn->prepare("

            SELECT COUNT(*)
            FROM pjmc_status_sync_queue
            WHERE entity_type = 'item'
            AND entity_key = ?

        ");

        $check->execute([
            (string)$id
        ]);

        $hasSyncRecord =
            (int)$check->fetchColumn() > 0;

        $check->closeCursor();

        if ($hasSyncRecord) {

            throw new DomainException(
                'Synchronized status requires the full status manager.'
            );

        }

        if ($row['status_type'] === 'video' && !empty($row['media_version'])) {
            pseThumbnailEngine();
            pjmcVideoThumbnailRemove($conn, $id, (string)$row['media_version']);
        }

        $stmt = $conn->prepare("

            UPDATE pjmc_status_items

            SET

                deleted_at = UTC_TIMESTAMP(),

                revision = revision + 1,

                updated_by = ?,

                updated_at = UTC_TIMESTAMP()

            WHERE id = ?

            AND revision = ?

            AND publish_state = 'draft'

            AND deleted_at IS NULL

        ");

        $stmt->execute([

            $adminId,

            $id,

            $revision

        ]);

        if ($stmt->rowCount() !== 1) {

            throw new RuntimeException(
                'Unable to delete draft.'
            );

        }

        // The draft was never published, so its private blob can be removed now.
        if ($row['status_type'] === 'photo') {
            $media = $conn->prepare("DELETE FROM pjmc_status_photo_media WHERE status_id = ?");
            $media->execute([$id]);
            $clear = $conn->prepare("UPDATE pjmc_status_items SET media_url = NULL,
                thumbnail_url = NULL, media_storage_key = NULL, media_mime = NULL,
                media_size = 0, media_version = NULL WHERE id = ?");
            $clear->execute([$id]);
        }
        if ($row['status_type'] === 'video') {
            pseVideoRetire($conn, $id, (string)($row['media_storage_key'] ?? ''));
            pseVideoClear($conn, $id);
        }
        $conn->commit();

    } catch (Throwable $error) {

        if ($conn->inTransaction()) {

            $conn->rollBack();

        }

        throw $error;

    }
}


/* =====================================================
   FLASH RESPONSE
   ===================================================== */

function pseFinish(

    string $message,

    string $type = 'success',

    int $editId = 0,
    string $editorKind = 'text'

): void {

    $_SESSION['pjmc_status_editor_flash'] = [

        'message' => $message,

        'type' => $type

    ];

    $url = 'status_editor.php?type=' . pseKind($editorKind);

    if ($editId > 0) {

        $url = 'status_editor.php?id=' . $editId;

    }

    header(

        'Location: ' . $url,

        true,

        303

    );

    exit;
}


/* =====================================================
   POST REQUESTS
   ===================================================== */

$method =
    $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (

        !is_string($token)

        || !hash_equals($csrf, $token)

    ) {

        http_response_code(403);

        exit('Invalid request.');

    }

    $action = $_POST['action'] ?? '';

    $adminId = (int)$_SESSION['admin_id'];

    if ($action === 'validate_publish') {
        header('Content-Type: application/json; charset=UTF-8');
        // Release the session lock before any remote storage verification.
        session_write_close();
        try {
            define('PJMC_STATUS_PUBLISH_INTERNAL', true);
            require_once __DIR__ . '/status_publish_validation.php';
            $result = pjmcStatusValidateDraft($conn, pseId($_POST['id'] ?? null),
                pseId($_POST['revision'] ?? null), $adminId);
            echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (DomainException $error) {
            http_response_code(422);
            // Domain errors from the validator and existing media helpers are safe messages.
            echo json_encode(['success'=>false, 'message'=>$error->getMessage()], JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (Throwable $error) {
            http_response_code(503);
            error_log('PJMC Status: Draft readiness check failed.');
            echo json_encode(['success'=>false, 'message'=>'Unable to verify draft readiness. Please retry.']);
        }
        exit;
    }

    // Publication preview only: never update an item or enqueue a write here.
    if ($action === 'preview_publication') {
        header('Content-Type: application/json; charset=UTF-8');
        session_write_close();
        try {
            if (!defined('PJMC_STATUS_PUBLISH_INTERNAL')) {
                define('PJMC_STATUS_PUBLISH_INTERNAL', true);
            }
            require_once __DIR__ . '/status_publish_sync.php';
            $plan = pjmcStatusPreparePublishPlan($conn, pseId($_POST['id'] ?? null),
                pseId($_POST['revision'] ?? null), $adminId, $_POST);
            $schedule = $plan['schedule'];
            $ist = new DateTimeZone('Asia/Kolkata');
            $format = static function (string $value) use ($ist): string {
                return pssParseDate($value, 'Y-m-d H:i:s', 'UTC')
                    ->setTimezone($ist)->format('d M Y, h:i:s A') . ' IST';
            };
            echo json_encode([
                'success' => true,
                'published' => false,
                'starts' => $format($schedule['starts_at']),
                'expires' => $schedule['expires_at'] === null ? null : $format($schedule['expires_at']),
                'permanent' => (int)$schedule['is_permanent'] === 1,
                'message' => 'Publication checks passed. Not published.'
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (DomainException $error) {
            http_response_code(422);
            echo json_encode(['success'=>false, 'message'=>$error->getMessage()], JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (Throwable $error) {
            http_response_code(503);
            error_log('PJMC Status: Publication preview failed.');
            echo json_encode(['success'=>false, 'message'=>'Unable to check publication. Please retry.']);
        }
        exit;
    }

    if ($action === 'video_preview') {
        header('Content-Type: application/json; charset=UTF-8');
        try {
            $result = pseVideoPreview($conn, pseId($_POST['id'] ?? null), $adminId);
            echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (Throwable $error) {
            http_response_code($error instanceof DomainException ? 404 : 503);
            echo json_encode(['success'=>false, 'message'=>'Saved video preview unavailable.']);
        }
        exit;
    }

    try {

        if ($action === 'save_draft') {

            $id = pseSaveDraft(

                $conn,

                $_POST,

                $adminId,
                $_FILES

            );

            pseFinish(

                'Draft saved.',

                'success',

                $id,
                pseKind($_POST['status_type'] ?? 'text') 

            );

        }

        if ($action === 'delete_draft') {

            pseDeleteDraft(

                $conn,

                pseId($_POST['id'] ?? null),

                pseId($_POST['revision'] ?? null),

                $adminId

            );

            pseFinish(
                'Draft deleted.'
            );

        }

        http_response_code(400);

        exit('Invalid action.');

    } catch (DomainException $error) {

        $retryId = filter_var(

            $_POST['id'] ?? null,

            FILTER_VALIDATE_INT,

            [
                'options' => [
                    'min_range' => 1
                ]
            ]

        );

        pseFinish(

            $error->getMessage(),

            'warning',

            $retryId === false
                ? 0
                : (int)$retryId,
            pseKind($_POST['status_type'] ?? 'text')

        );

    } catch (Throwable $error) {

        error_log(

            'PJMC Status: Draft request failed.'

        );

        pseFinish(

            'Unable to save status. Please retry.',

            'error',
            filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0,
            pseKind($_POST['status_type'] ?? 'text')

        );

    }

}

if ($method !== 'GET') {

    header('Allow: GET, POST');

    http_response_code(405);

    exit;

}


/* =====================================================
   PRIVATE ADMIN DRAFT IMAGE RESPONSE
   ===================================================== */
if (isset($_GET['photo'])) {
    try {
        $photoId = pseId($_GET['photo']);
        $version = $_GET['v'] ?? '';
        if (!is_string($version) || !preg_match('/\A[a-f0-9]{32}\z/', $version)) {
            throw new DomainException('Invalid media version.');
        }
        $item = pseLoad($conn, $photoId);
        if ($item['status_type'] !== 'photo' || $item['publish_state'] !== 'draft'
            || $item['media_version'] !== $version) {
            throw new DomainException('Photo unavailable.');
        }
        $media = pjmcPhotoRead($conn, $photoId, $version);
        if ($media === null || $media['mime_type'] !== 'image/jpeg') {
            throw new DomainException('Photo unavailable.');
        }
        session_write_close();
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . strlen($media['image_data']));
        header('Content-Disposition: inline; filename="status.jpg"');
        echo $media['image_data'];
    } catch (DomainException $error) {
        http_response_code(404);
    } catch (Throwable $error) {
        error_log('PJMC Status: Private image unavailable.');
        http_response_code(503);
    }
    exit;
}

/* Private thumbnail: never expose a storage URL or blob without admin auth. */
if (isset($_GET['video_thumbnail'])) {
    try {
        $id = pseId($_GET['video_thumbnail']);
        $version = $_GET['v'] ?? '';
        if (!is_string($version)) throw new DomainException('Invalid media version.');
        $item = pseLoad($conn, $id);
        if ($item['publish_state'] !== 'draft' || $item['status_type'] !== 'video'
            || $item['media_version'] !== $version
            || pseVideoVerifiedAttached($conn, $item, (int)$_SESSION['admin_id']) === null) {
            throw new DomainException('Thumbnail unavailable.');
        }
        pseThumbnailEngine();
        $image = pjmcVideoThumbnailRead($conn, $id, $version);
        if ($image === null) throw new DomainException('Thumbnail unavailable.');
        session_write_close();
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . strlen($image['image_data']));
        header('Content-Disposition: inline; filename="video-thumbnail.jpg"');
        echo $image['image_data'];
    } catch (DomainException $error) {
        http_response_code(404);
    } catch (Throwable $error) {
        error_log('PJMC Status: Private video thumbnail unavailable.');
        http_response_code(503);
    }
    exit;
}

/* =====================================================
   LOAD EDITOR DATA
   ===================================================== */

$config = null;

$groups = [];

$drafts = [];

$edit = null;

$loadError = false;

$editWarning = '';
$editorType = pseKind($_GET['type'] ?? 'text');
$photoMeta = null;
$videoVerified = null;
$videoThumbMeta = null;

try {

    $config = pseConfig($conn);

    $groups = pseGroups($conn);

    if (isset($_GET['id'])) {

        try {

            $candidate = pseLoad(

                $conn,

                pseId($_GET['id'])

            );

            if (

                !in_array($candidate['status_type'], ['text', 'photo', 'video'], true)

                || $candidate['publish_state'] !== 'draft'

            ) {

                $editWarning =

                    'This status requires the full status editor.';

            } else {

                $edit = $candidate;
                $editorType = $edit['status_type'];
                if ($editorType === 'photo') {
                    $photoMeta = pjmcPhotoMetadata($conn, (int)$edit['id']);
                    if ($photoMeta !== null && $photoMeta['media_version'] !== $edit['media_version']) {
                        $photoMeta = null;
                    }
                } elseif ($editorType === 'video' && !empty($edit['media_storage_key'])) {
                    $videoVerified = pseVideoVerifiedAttached($conn, $edit, (int)$_SESSION['admin_id']);
                    if ($videoVerified !== null) {
                        pseThumbnailEngine();
                        $videoThumbMeta = pjmcVideoThumbnailMetadata($conn, (int)$edit['id'], (string)$edit['media_version']);
                    }
                }

            }

        } catch (DomainException $error) {

            $editWarning =
                $error->getMessage();

        }

    }


    /* Existing text and photo drafts. */

    $stmt = $conn->query("

        SELECT

            i.id,

            i.title,

            i.content,
            i.caption,
            i.status_type,
            i.media_version,

            i.revision,

            i.updated_at,

            g.name AS group_name

        FROM pjmc_status_items i

        INNER JOIN pjmc_status_groups g

            ON g.id = i.group_id

        WHERE i.deleted_at IS NULL

        AND g.deleted_at IS NULL

        AND i.publish_state = 'draft'

        AND i.status_type IN ('text', 'photo', 'video')

        ORDER BY

            i.updated_at DESC,

            i.id DESC

        LIMIT 50

    ");

    $drafts = $stmt->fetchAll(

        PDO::FETCH_ASSOC

    );

    $stmt->closeCursor();

} catch (Throwable $error) {

    $loadError = true;

    error_log(

        'PJMC Status: Editor data unavailable.'

    );

}


/* =====================================================
   DRAFT PREVIEW
   ===================================================== */

function pseExcerpt(array $draft): string
{
    $text = trim(

        (string)(

            $draft['title']
            ?: ($draft['status_type'] !== 'text' ? ($draft['caption'] ?: ucfirst($draft['status_type']) . ' status') : $draft['content'])

        )

    );

    $text = preg_replace(

        '/\s+/u',

        ' ',

        $text

    ) ?? $text;

    if (function_exists('mb_strimwidth')) {

        return mb_strimwidth(

            $text,

            0,

            90,

            '…',

            'UTF-8'

        );

    }

    return $text;
}


$flash =

    $_SESSION['pjmc_status_editor_flash']

    ?? null;

unset(
    $_SESSION['pjmc_status_editor_flash']
);

$defaultDuration =

    (int)(

        $config[$editorType === 'photo' ? 'default_photo_duration' : 'default_text_duration']

        ?? ($editorType === 'photo' ? 7 : 8)

    );

$isPhotoEditor = $editorType === 'photo';
$isVideoEditor = $editorType === 'video';
$isMediaEditor = $isPhotoEditor || $isVideoEditor;
$hasSavedVideo = $isVideoEditor && (!empty($edit['media_storage_key']) || !empty($edit['media_version']));
$savedThumbUrl = $videoThumbMeta === null ? '' : 'status_editor.php?video_thumbnail=' . (int)$edit['id']
    . '&v=' . rawurlencode((string)$edit['media_version']);
$photoPreviewUrl = $photoMeta === null ? '' : 'status_editor.php?photo=' . (int)$edit['id']
    . '&v=' . rawurlencode((string)$photoMeta['media_version']);
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>Status Editor | PJMC</title>

<link rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link rel="stylesheet"
      href="../assets/css/admin.css">

<style>

.pse-page {

    --pse-background: #eaf0f8;
    --pse-surface: #f3f6fc;
    --pse-blue: #526ed5;
    --pse-ink: #283952;
    --pse-muted: #78859b;
    --pse-green: #268d6b;
    --pse-red: #bf5669;

    max-width: 1350px;

    margin: 12px auto 30px;

    padding: 12px;

    color: var(--pse-ink);

    font-family: "Segoe UI", Arial, sans-serif;

}

.pse-page * {

    box-sizing: border-box;

}

.pse-page a {

    text-decoration: none;

}

.pse-shell {

    padding: 24px;

    background: var(--pse-background);

    border-radius: 26px;

}

.pse-header,
.pse-panel {

    background: var(--pse-surface);

    border: 1px solid white;

    border-radius: 21px;

    box-shadow:

        7px 7px 18px #cbd5e580,

        -7px -7px 18px #ffffffb0;

    padding: 22px;

}

.pse-header {

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 14px;

    flex-wrap: wrap;

}

.pse-brand {

    display: flex;

    align-items: center;

    gap: 14px;

}

.pse-brand-icon {

    width: 53px;

    height: 53px;

    border-radius: 17px;

    display: grid;

    place-items: center;

    background: #e1e9fa;

    color: var(--pse-blue);

    font-size: 24px;

}

.pse-brand h1 {

    font-size: 24px;

    margin: 0;

    font-weight: 750;

}

.pse-brand p {

    font-size: 12px;

    margin: 5px 0 0;

    color: var(--pse-muted);

}

.pse-button {

    display: inline-flex;

    align-items: center;

    justify-content: center;

    gap: 8px;

    border: 0;

    border-radius: 12px;

    padding: 12px 16px;

    background: #e3ebf8;

    color: var(--pse-blue);

    font: inherit;

    font-size: 13px;

    font-weight: 650;

    cursor: pointer;

    transition: transform .16s;

}

.pse-button:active {

    transform: scale(.97);

}

.pse-primary {

    background: var(--pse-blue);

    color: white;

}

.pse-primary:hover {

    color: white;

}

.pse-button:disabled {

    opacity: .5;

    cursor: not-allowed;

}


/* STATUS TYPES */

.pse-types {

    display: grid;

    grid-template-columns:

        repeat(5, minmax(0, 1fr));

    gap: 11px;

    margin-top: 20px;

}

.pse-type {

    display: flex;

    flex-direction: column;

    align-items: center;

    gap: 9px;

    padding: 15px 8px;

    background: #f3f6fc;

    border: 1px solid white;

    border-radius: 16px;

    color: var(--pse-ink);

    font-size: 12px;

    font-weight: 600;

    box-shadow:

        4px 4px 10px #cbd5e57a,

        -4px -4px 10px #ffffffb0;

}

.pse-type i {

    font-size: 22px;

    color: var(--pse-blue);

}

.pse-type.active {

    border: 2px solid var(--pse-blue);

    background: #e4ebff;

}

.pse-type:disabled {

    opacity: .45;

}


/* EDITOR LAYOUT */

.pse-editor-grid {

    display: grid;

    grid-template-columns:

        minmax(0, 1.15fr)

        minmax(260px, .85fr);

    gap: 20px;

    margin-top: 20px;

    align-items: start;

}

.pse-panel h2 {

    font-size: 17px;

    font-weight: 700;

    margin: 0 0 19px;

}

.pse-field {

    margin-bottom: 18px;

}

.pse-field label {

    display: block;

    margin-bottom: 8px;

    font-size: 13px;

    font-weight: 650;

}

.pse-input {

    width: 100%;

    min-width: 0;

    padding: 12px 14px;

    border: 1px solid #dce5f1;

    border-radius: 12px;

    background: #eaf0f8;

    color: var(--pse-ink);

    font: inherit;

    font-size: 14px;

    box-shadow:

        inset 2px 2px 6px #cbd5e570,

        inset -2px -2px 6px white;

}

.pse-input:focus {

    outline: 2px solid #8da6ed;

    outline-offset: 1px;

}

.pse-textarea {

    min-height: 180px;

    resize: vertical;

    line-height: 1.6;

}

.pse-counter {

    text-align: right;

    font-size: 11px;

    color: var(--pse-muted);

    margin-top: 6px;

}

.pse-two-columns {

    display: grid;

    grid-template-columns: 1fr 1fr;

    gap: 13px;

}

.pse-optional {

    color: var(--pse-muted);

    font-size: 11px;

    font-weight: 400;

}


/* SWITCHES */

.pse-switch-row {

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 10px;

    padding: 13px;

    border-radius: 12px;

    background: #e8eef8;

    font-size: 13px;

    font-weight: 600;

}

.pse-switch {

    position: relative;

    width: 46px;

    height: 26px;

    flex-shrink: 0;

}

.pse-switch input {

    position: absolute;

    inset: 0;

    width: 100%;

    height: 100%;

    opacity: 0;

    cursor: pointer;

    margin: 0;

    z-index: 2;

}

.pse-track {

    position: absolute;

    inset: 0;

    border-radius: 30px;

    background: #aab6c8;

    transition: background .2s;

}

.pse-track::after {

    content: "";

    position: absolute;

    top: 3px;

    left: 3px;

    width: 20px;

    height: 20px;

    border-radius: 50%;

    background: white;

    box-shadow: 0 2px 5px #00000020;

    transition: transform .2s;

}

.pse-switch input:checked + .pse-track {

    background: var(--pse-blue);

}

.pse-switch input:checked + .pse-track::after {

    transform: translateX(20px);

}

.pse-switch input:focus-visible + .pse-track {

    outline: 2px solid var(--pse-blue);

    outline-offset: 3px;

}


/* NATIVE VIEWER PREVIEW */

.pse-phone {

    position: relative;

    width: min(100%, 305px);

    height: 510px;

    margin: 0 auto;

    overflow: hidden;

    border: 5px solid #d6dfee;

    border-radius: 30px;

    display: flex;

    flex-direction: column;

    color: white;

    background:

        radial-gradient(

            ellipse at top right,

            #768bca66,

            transparent 60%

        ),

        linear-gradient(

            155deg,

            #425a9f,

            #26396f

        );

    box-shadow:

        8px 12px 22px #8094b53d;

}

.pse-phone-progress {

    height: 3px;

    margin: 11px 11px 9px;

    border-radius: 5px;

    background: #ffffff55;

    overflow: hidden;

}

.pse-phone-progress span {

    display: block;

    width: 35%;

    height: 100%;

    border-radius: 5px;

    background: #ffffff;

}

.pse-phone-header {

    display: flex;

    align-items: center;

    gap: 9px;

    padding: 5px 13px;

}

.pse-phone-avatar {

    position: relative;

    width: 39px;

    height: 39px;

    flex-shrink: 0;

    border-radius: 50%;

    background: #ffffff30;

    border: 1px solid #ffffff60;

    display: grid;

    place-items: center;

    overflow: hidden;

    font-weight: 750;

}

.pse-phone-avatar img {

    position: absolute;

    inset: 0;

    width: 100%;

    height: 100%;

    object-fit: cover;

}

.pse-phone-name {

    flex: 1;

    min-width: 0;

}

.pse-phone-name strong {

    display: block;

    font-size: 13px;

    overflow: hidden;

    text-overflow: ellipsis;

    white-space: nowrap;

}

.pse-phone-name small {

    color: #e2e9fb;

    font-size: 10px;

}

.pse-phone-body {

    flex: 1;

    min-height: 0;

    overflow: auto;

    display: flex;

    flex-direction: column;

    justify-content: safe center;

    gap: 12px;

    text-align: center;

    padding: 20px;

}

.pse-phone-title {

    font-size: 17px;

    font-weight: 750;

    overflow-wrap: anywhere;

    white-space: pre-wrap;

}

.pse-phone-content {

    font-size: 23px;

    line-height: 1.5;

    font-weight: 650;

    white-space: pre-wrap;

    overflow-wrap: anywhere;

}

.pse-phone-footer {

    display: flex;

    align-items: center;

    gap: 8px;

    padding: 13px 11px 17px;

}

.pse-phone-reply {

    flex: 1;

    padding: 11px 13px;

    border: 1px solid #ffffff55;

    border-radius: 30px;

    background: #ffffff12;

    font-size: 11px;

    color: #ffffffba;

}

.pse-phone-heart {

    width: 37px;

    height: 37px;

    display: grid;

    place-items: center;

    border-radius: 50%;

    background: #ffffff20;

}

.pse-preview-note {

    text-align: center;

    font-size: 11px;

    color: var(--pse-muted);

    margin: 17px 0 0;

}

.pse-actions {

    display: flex;

    justify-content: flex-end;

    flex-wrap: wrap;

    gap: 10px;

    margin-top: 22px;

}


/* DRAFT LIST */

.pse-drafts {

    margin-top: 20px;

}

.pse-draft-row {

    display: flex;

    align-items: center;

    gap: 13px;

    padding: 14px;

    margin-top: 10px;

    border-radius: 14px;

    background: #eaf0f9;

}

.pse-draft-icon {

    width: 42px;

    height: 42px;

    flex-shrink: 0;

    display: grid;

    place-items: center;

    color: var(--pse-blue);

    border-radius: 12px;

    background: #dfe8f8;

}

.pse-draft-info {

    flex: 1;

    min-width: 0;

}

.pse-draft-info strong {

    display: block;

    font-size: 13px;

    overflow-wrap: anywhere;

}

.pse-draft-info small {

    color: var(--pse-muted);

    font-size: 11px;

}

.pse-small-button {

    width: 38px;

    height: 38px;

    display: grid;

    place-items: center;

    border: 0;

    border-radius: 10px;

    background: #dce6f7;

    color: var(--pse-blue);

    cursor: pointer;

}

.pse-danger {

    background: #f2dfe5;

    color: var(--pse-red);

}

.pse-message {

    margin-top: 16px;

    padding: 13px 15px;

    border-radius: 12px;

    background: #deefe7;

    color: var(--pse-green);

    font-size: 13px;

    line-height: 1.6;

}

.pse-message.warning {

    background: #f7ebd5;

    color: #a47731;

}

.pse-message.error {

    background: #f5e2e7;

    color: var(--pse-red);

}

.pse-empty {

    text-align: center;

    padding: 30px 10px;

    color: var(--pse-muted);

    font-size: 13px;

}

.pse-footer {

    text-align: center;

    font-size: 12px;

    color: var(--pse-muted);

    margin-top: 24px;

}


/* RESPONSIVE */

@media(max-width: 1050px) {

    .pse-editor-grid {

        grid-template-columns: 1fr;

    }

}

@media(max-width: 650px) {

    .pse-page {

        padding: 5px;

        margin: 5px auto 20px;

    }

    .pse-shell {

        padding: 12px;

        border-radius: 20px;

    }

    .pse-header,
    .pse-panel {

        padding: 15px;

        border-radius: 17px;

    }

    .pse-brand h1 {

        font-size: 20px;

    }

    .pse-types {

        gap: 7px;

    }

    .pse-type {

        padding: 12px 4px;

        font-size: 11px;

        border-radius: 12px;

    }

    .pse-type i {

        font-size: 18px;

    }

    .pse-phone {

        height: 470px;

    }

    .pse-draft-row {

        gap: 8px;

        padding: 10px;

    }

}

@media(prefers-reduced-motion: reduce) {

    .pse-page * {

        transition: none !important;

    }

}

/* Photo draft controls and preview */
.pse-page [hidden] { display: none !important; }
.pse-photo-tools { display:flex; align-items:center; flex-wrap:wrap; gap:8px; margin-top:10px; }
.pse-photo-tools input[type=range] { flex:1; min-width:85px; accent-color:var(--pse-blue); }
.pse-photo-meta { color:var(--pse-muted); font-size:12px; margin-top:8px; overflow-wrap:anywhere; }
.pse-photo-error { color:var(--pse-red); font-size:12px; margin-top:8px; }
.pse-phone.photo-mode { background:#192334; }
.pse-phone.photo-mode .pse-phone-body { padding:8px; gap:8px; justify-content:flex-start; }
.pse-photo-stage { position:relative; flex:1; min-height:100px; overflow:hidden; display:grid; place-items:center; border-radius:12px; background:#101827; touch-action:none; }
.pse-photo-stage img { position:absolute; inset:0; width:100%; height:100%; object-fit:contain; transform-origin:center; user-select:none; -webkit-user-drag:none; }
.pse-photo-stage span { font-size:12px; color:#b8c6db; }
.pse-phone.photo-mode .pse-phone-content { font-size:13px; max-height:80px; overflow:auto; flex-shrink:0; }
.pse-phone.photo-mode .pse-phone-title { font-size:15px; max-height:45px; overflow:auto; flex-shrink:0; }
.pse-photo-dialog { position:fixed; inset:0; width:min(96vw,1000px); height:94vh; max-width:none; max-height:none; padding:16px; border:1px solid #ffffff60; border-radius:22px; background:#172235; color:white; }
.pse-photo-dialog::backdrop { background:#26395188; backdrop-filter:blur(7px); }
.pse-photo-dialog img { width:100%; height:calc(100% - 52px); object-fit:contain; }
.pse-photo-dialog .pse-button { margin-bottom:8px; }
.pse-photo-dialog:not([open]) { display:none; }
/* Private video editor */
.pse-video-stage { flex:1; min-height:125px; display:grid; place-items:center; background:#101827; border-radius:12px; overflow:hidden; }
.pse-video-stage video { width:100%; height:100%; min-height:0; max-height:290px; object-fit:contain; }
.pse-video-stage span { font-size:12px; color:#b8c6db; }
.pse-video-progress { width:100%; height:8px; accent-color:var(--pse-blue); margin-top:12px; }
.pse-video-thumb { display:block; width:96px; max-height:120px; object-fit:contain; border-radius:10px; background:#192334; margin-top:10px; }
.pse-video-recovery { margin-top:14px; }
.pse-video-recovery select { margin-top:8px; }
.pse-video-label { color:var(--pse-muted); font-size:12px; margin-top:8px; }

/* Publication settings — isolated from the existing draft and media forms. */
.pse-publish { margin-top: 20px; padding-top: 19px; border-top: 1px solid #dce5f1; }
.pse-publish h3 { font-size: 16px; font-weight: 700; margin: 0 0 12px; }
.pse-publish-note { color: var(--pse-muted); font-size: 12px; margin: 0 0 15px; }
.pse-publish fieldset { border: 0; min-width: 0; padding: 0; margin: 0 0 16px; }
.pse-publish legend { float: none; width: auto; font-size: 13px; font-weight: 650; margin-bottom: 9px; }
.pse-publish-options { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 9px; }
.pse-publish-durations { grid-template-columns: repeat(3,minmax(0,1fr)); }
.pse-publish-choice { position: relative; margin: 0; cursor: pointer; min-width: 0; }
.pse-publish-choice input { position: absolute; opacity: 0; width: 1px; height: 1px; }
.pse-publish-choice span { display: flex; align-items: center; justify-content: center; text-align: center; min-height: 43px; padding: 9px 6px; border-radius: 12px; border: 1px solid #dce5f1; background: #eaf0f8; color: var(--pse-ink); font-size: 12px; font-weight: 600; }
.pse-publish-choice input:checked + span { border-color: var(--pse-blue); background: #e4ebff; color: var(--pse-blue); box-shadow: inset 0 0 0 1px var(--pse-blue); }
.pse-publish-choice input:focus-visible + span { outline: 2px solid var(--pse-blue); outline-offset: 3px; }
.pse-publish [hidden] { display: none !important; }
.pse-publication-summary { white-space: pre-line; overflow-wrap: anywhere; }
@media(max-width: 360px) { .pse-publish-durations { grid-template-columns: repeat(2,minmax(0,1fr)); } }

</style>

</head>

<body>

<?php require __DIR__
    . '/../includes/sidebar.php'; ?>

<div class="main-content">

<?php require __DIR__
    . '/../includes/topbar.php'; ?>

<main class="pse-page">

<div class="pse-shell">

    <header class="pse-header">

        <div class="pse-brand">

            <div class="pse-brand-icon">

                <i class="fa-solid fa-pen-nib"></i>

            </div>

            <div>

                <h1>Status Editor</h1>

                <p>PJMC Status</p>

            </div>

        </div>

        <a href="status_manager.php"
           class="pse-button">

            <i class="fa-solid fa-arrow-left"></i>

            Dashboard

        </a>

    </header>


    <?php if (is_array($flash)): ?>

        <div class="pse-message <?= pseEscape(
            $flash['type'] ?? ''
        ) ?>"
             role="status">

            <?= pseEscape(
                $flash['message'] ?? ''
            ) ?>

        </div>

    <?php endif; ?>


    <?php if ($loadError): ?>

        <div class="pse-message error">

            Unable to load status editor.

        </div>

    <?php elseif ($editWarning !== ''): ?>

        <div class="pse-message warning">

            <?= pseEscape($editWarning) ?>

            <a href="status_editor.php">

                Create New Status

            </a>

        </div>

    <?php elseif (empty($groups)): ?>

        <div class="pse-message warning">

            Create a status circle first.

            <a href="status_groups.php">

                Manage Circles

            </a>

        </div>

    <?php else: ?>


    <!-- STATUS TYPES -->

    <div class="pse-types">

        <?php

        $types = [

            ['Text', 'fa-font'],

            ['Photo', 'fa-image'],

            ['Video', 'fa-video'],

            ['Poll', 'fa-square-poll-vertical'],

            ['Quiz', 'fa-circle-question']

        ];

        ?>

        <?php foreach ($types as $index => $type): ?>

            <?php $tabType = strtolower($type[0]); ?>
            <?php if ($index < 3): ?>
                <?php if ($tabType === $editorType): ?>
                    <button type="button" class="pse-type active" aria-pressed="true">
                        <i class="fa-solid <?= pseEscape($type[1]) ?>"></i><?= pseEscape($type[0]) ?>
                    </button>
                <?php else: ?>
                    <a class="pse-type" href="status_editor.php?type=<?= pseEscape($tabType) ?>">
                        <i class="fa-solid <?= pseEscape($type[1]) ?>"></i><?= pseEscape($type[0]) ?>
                    </a>
                <?php endif; ?>
            <?php else: ?>
                <button type="button" class="pse-type" disabled>
                    <i class="fa-solid <?= pseEscape($type[1]) ?>"></i><?= pseEscape($type[0]) ?>
                </button>
            <?php endif; ?>

        <?php endforeach; ?>

    </div>


    <div class="pse-editor-grid">


        <!-- EDITOR FORM -->

        <section class="pse-panel">

            <h2>

                <?= $edit !== null

                    ? ('Edit ' . ucfirst($editorType) . ' Draft')

                    : ('Create ' . ucfirst($editorType) . ' Status')

                ?>

            </h2>

            <form method="POST"
                  action="status_editor.php"
                  enctype="multipart/form-data"
                  id="pseForm">
                <input type="hidden" name="status_type" value="<?= pseEscape($editorType) ?>">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= pseEscape($csrf) ?>">

                <input type="hidden"
                       name="action"
                       value="save_draft">

                <input type="hidden"
                       name="id"
                       value="<?= (int)($edit['id'] ?? 0) ?>">

                <input type="hidden"
                       name="revision"
                       value="<?= (int)($edit['revision'] ?? 0) ?>">


                <!-- CIRCLE -->

                <div class="pse-field">

                    <label for="pseGroup">

                        Status Circle

                    </label>

                    <select name="group_id"
                            id="pseGroup"
                            class="pse-input"
                            required>

                        <?php foreach ($groups as $group): ?>

                            <option
                                value="<?= (int)$group['id'] ?>"

                                data-name="<?= pseEscape(
                                    $group['name']
                                ) ?>"

                                data-cover="<?= pseEscape(
                                    $group['cover_url'] ?? ''
                                ) ?>"

                                <?= (int)($edit['group_id'] ?? 0)
                                    === (int)$group['id']
                                        ? 'selected'
                                        : '' ?>>

                                <?= pseEscape(
                                    $group['name']
                                ) ?>

                                <?= (int)$group['is_active'] === 0
                                    ? ' (Hidden)'
                                    : '' ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- TITLE -->

                <div class="pse-field">

                    <label for="pseTitle">

                        Title

                        <span class="pse-optional">

                            Optional

                        </span>

                    </label>

                    <input type="text"
                           class="pse-input"
                           name="title"
                           id="pseTitle"
                           maxlength="255"
                           value="<?= pseEscape(
                               $edit['title'] ?? ''
                           ) ?>"
                           placeholder="Status title">

                </div>


                <?php if ($isPhotoEditor): ?>
                    <div class="pse-field">
                        <label for="psePhoto">Photo</label>
                        <input type="file" id="psePhoto" name="photo" class="pse-input"
                               accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp">
                        <input type="hidden" name="remove_photo" id="pseRemovePhoto" value="0">
                        <div class="pse-photo-meta" id="psePhotoMeta"><?= $photoMeta === null ? 'Choose JPG, PNG or WEBP' : pseEscape(pjmcPhotoFormatSize((int)$photoMeta['image_size']) . ' · ' . $photoMeta['image_width'] . ' × ' . $photoMeta['image_height']) ?></div>
                        <div class="pse-photo-tools">
                            <button type="button" class="pse-button" id="pseRemoveButton">Remove</button>
                            <button type="button" class="pse-button" id="pseRestoreButton" <?= $photoMeta === null ? 'hidden' : '' ?>>Restore saved photo</button>
                        </div>
                        <div id="psePhotoError" class="pse-photo-error" role="alert" hidden></div>
                    </div>
                <?php endif; ?>

                <?php if ($isVideoEditor): ?>
                    <div class="pse-field">
                        <label for="pseVideoFile">Video</label>
                        <!-- Video bytes go directly to private Supabase storage, not PHP. -->
                        <input type="file" id="pseVideoFile" class="pse-input" accept="video/mp4,.mp4">
                        <input type="hidden" name="video_upload_id" id="pseVideoUploadId" value="">
                        <input type="hidden" name="remove_video" id="pseRemoveVideo" value="0">
                        <input type="hidden" name="video_thumbnail" id="pseVideoThumbnailData" value="">
                        <?php if ($hasSavedVideo && $videoVerified === null): ?>
                            <div class="pse-message warning">Saved video is unavailable. Replace or remove it.</div>
                        <?php endif; ?>
                        <div id="pseVideoMeta" class="pse-photo-meta" role="status" aria-live="polite">MP4 · Up to 20 MB · 60 sec</div>
                        <progress id="pseVideoProgress" class="pse-video-progress" max="100" value="0" hidden></progress>
                        <div id="pseVideoPercent" class="pse-video-label" hidden></div>
                        <img id="pseVideoThumb" class="pse-video-thumb" alt="Video thumbnail" hidden>
                        <div class="pse-photo-tools">
                            <button type="button" id="pseVideoUpload" class="pse-button pse-primary" disabled>Upload</button>
                            <button type="button" id="pseVideoRetry" class="pse-button" disabled>Retry</button>
                            <button type="button" id="pseVideoCancel" class="pse-button" disabled>Cancel upload</button>
                            <button type="button" id="pseVideoRefresh" class="pse-button" hidden>Reload preview</button>
                            <button type="button" id="pseVideoCapture" class="pse-button" hidden>Capture thumbnail</button>
                            <?php if ($hasSavedVideo): ?>
                                <button type="button" id="pseVideoRestore" class="pse-button">Restore saved video</button>
                                <button type="button" id="pseVideoRemove" class="pse-button">Remove</button>
                            <?php endif; ?>
                        </div>
                        <div id="pseVideoError" class="pse-photo-error" role="alert" hidden></div>
                        <div class="pse-video-recovery">
                            <button type="button" id="pseVideoFind" class="pse-button">Recover uploads</button>
                            <select id="pseVideoRecovery" class="pse-input" aria-label="Recover upload" hidden></select>
                            <button type="button" id="pseVideoRecover" class="pse-button" hidden>Use selected upload</button>
                        </div>
                        <noscript>JavaScript is required for video upload.</noscript>
                    </div>
                <?php endif; ?>

                <!-- TEXT CONTENT / PHOTO OR VIDEO CAPTION -->

                <div class="pse-field">

                    <label for="pseContent">

                        <?= $isMediaEditor ? 'Caption (optional)' : 'Status Text' ?>

                    </label>

                    <textarea
                        class="pse-input pse-textarea"
                        name="content"
                        id="pseContent"
                        maxlength="2000"
                        <?= $isMediaEditor ? '' : 'required' ?>
                        placeholder="<?= $isMediaEditor ? 'Write a caption...' : 'Write your status...' ?>"><?= pseEscape(
                            $edit[$isMediaEditor ? 'caption' : 'content'] ?? ''
                        ) ?></textarea>

                    <div class="pse-counter">

                        <span id="pseCount">0</span>

                        / 2000

                    </div>

                </div>


                <!-- CUSTOM HEADER -->

                <div class="pse-field">

                    <label for="pseHeader">

                        Header Name

                        <span class="pse-optional">

                            Optional

                        </span>

                    </label>

                    <input type="text"
                           name="header_text"
                           id="pseHeader"
                           class="pse-input"
                           maxlength="150"
                           value="<?= pseEscape(
                               $edit['header_text'] ?? ''
                           ) ?>"
                           placeholder="Circle name">

                </div>


                <!-- DURATION AND ORDER -->

                <div class="pse-two-columns">

                    <?php if ($isVideoEditor): ?>
                    <div class="pse-field">
                        <label>Video Duration</label>
                        <div class="pse-input" id="pseVideoDuration"><?= $videoVerified !== null ? pseEscape(number_format((int)$videoVerified['verified_duration_ms'] / 1000, 1) . ' sec') : ($hasSavedVideo ? 'Not verified' : 'Automatic') ?></div>
                    </div>
                    <?php else: ?>
                    <div class="pse-field">

                        <label for="pseDuration">

                            Duration (sec)

                        </label>

                        <input type="number"
                               name="display_duration"
                               id="pseDuration"
                               class="pse-input"
                               min="3"
                               max="120"
                               placeholder="<?= $defaultDuration ?>"
                               value="<?= pseEscape(
                                   $edit['display_duration'] ?? ''
                               ) ?>">

                        <small class="pse-optional">

                            Default: <?= $defaultDuration ?> sec

                        </small>

                    </div>
                    <?php endif; ?>

                    <div class="pse-field">

                        <label for="pseOrder">

                            Display Order

                        </label>

                        <input type="number"
                               name="sort_order"
                               id="pseOrder"
                               class="pse-input"
                               min="0"
                               max="1000000"
                               value="<?= (int)(
                                   $edit['sort_order']
                                   ?? 1
                               ) ?>"
                               required>

                    </div>

                </div>


                <!-- DATE / TIME -->

                <div class="pse-two-columns">

                    <div class="pse-switch-row">

                        <span>Show Date</span>

                        <label class="pse-switch">

                            <input type="checkbox"
                                   name="show_date"
                                   id="pseShowDate"
                                   value="1"
                                   aria-label="Show date"
                                   <?= (int)($edit['show_date'] ?? 1)
                                       === 1
                                           ? 'checked'
                                           : '' ?>>

                            <span class="pse-track"></span>

                        </label>

                    </div>

                    <div class="pse-switch-row">

                        <span>Show Time</span>

                        <label class="pse-switch">

                            <input type="checkbox"
                                   name="show_time"
                                   id="pseShowTime"
                                   value="1"
                                   aria-label="Show time"
                                   <?= (int)($edit['show_time'] ?? 1)
                                       === 1
                                           ? 'checked'
                                           : '' ?>>

                            <span class="pse-track"></span>

                        </label>

                    </div>

                </div>


                <div class="pse-actions">

                    <?php if ($edit !== null): ?>

                        <a href="status_editor.php?type=<?= pseEscape($editorType) ?>"
                           class="pse-button">

                            New Status

                        </a>

                    <?php endif; ?>

                    <button type="submit"
                            class="pse-button pse-primary" <?= $isVideoEditor ? 'disabled' : '' ?>>

                        <i class="fa-solid fa-floppy-disk"></i>

                        Save Draft

                    </button>

                </div>

            </form>

            <?php if ($edit !== null): ?>
                <div class="pse-actions">
                    <button type="button" class="pse-button" id="pseCheckDraft"
                            data-id="<?= (int)$edit['id'] ?>"
                            data-revision="<?= (int)$edit['revision'] ?>">
                        <i class="fa-solid fa-clipboard-check"></i> Check Saved Draft
                    </button>
                </div>
                <div id="pseCheckResult" class="pse-message" role="status" aria-live="polite" hidden></div>
                <section class="pse-publish" aria-labelledby="psePublishHeading">
                    <h3 id="psePublishHeading"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i> Publication Settings</h3>
                    <p class="pse-publish-note">Save changes first. Publishing is not enabled yet.</p>
                    <form id="psePublishForm" method="POST" action="status_editor.php">
                        <input type="hidden" name="action" value="preview_publication">
                        <input type="hidden" name="csrf_token" value="<?= pseEscape($csrf) ?>">
                        <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
                        <input type="hidden" name="revision" value="<?= (int)$edit['revision'] ?>">
                        <fieldset>
                            <legend>Publish</legend>
                            <div class="pse-publish-options">
                                <label class="pse-publish-choice"><input type="radio" name="start_mode" value="now" checked><span>Publish Now</span></label>
                                <label class="pse-publish-choice"><input type="radio" name="start_mode" value="schedule"><span>Schedule</span></label>
                            </div>
                        </fieldset>
                        <div class="pse-field" id="pseStartField" hidden>
                            <label for="pseStartIst">Start (IST)</label>
                            <input class="pse-input" type="datetime-local" name="starts_at_ist" id="pseStartIst" step="60" disabled>
                        </div>
                        <fieldset>
                            <legend>Duration</legend>
                            <div class="pse-publish-options pse-publish-durations">
                                <?php foreach (['1h'=>'1 Hour','6h'=>'6 Hours','12h'=>'12 Hours','24h'=>'24 Hours',
                                    '48h'=>'48 Hours','7d'=>'7 Days','custom'=>'Custom','permanent'=>'Permanent'] as $value => $label): ?>
                                    <label class="pse-publish-choice">
                                        <input type="radio" name="expiry_mode" value="<?= pseEscape($value) ?>" <?= $value === '24h' ? 'checked' : '' ?>>
                                        <span><?= pseEscape($label) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                        <div class="pse-field" id="pseExpiryField" hidden>
                            <label for="pseExpiryIst">Expiry (IST)</label>
                            <input class="pse-input" type="datetime-local" name="expires_at_ist" id="pseExpiryIst" step="60" disabled>
                        </div>
                        <div class="pse-actions">
                            <button type="submit" class="pse-button" id="psePreviewPublication" disabled>
                                <i class="fa-solid fa-clipboard-check" aria-hidden="true"></i> Check Publication
                            </button>
                        </div>
                        <div id="psePublicationResult" class="pse-message pse-publication-summary" role="status" aria-live="polite" hidden></div>
                        <noscript><p class="pse-publish-note">Enable JavaScript to check publication settings.</p></noscript>
                    </form>
                </section>
            <?php endif; ?>

        </section>


        <!-- LIVE PREVIEW -->

        <section class="pse-panel">

            <h2>Status Preview</h2>

            <div class="pse-phone <?= $isMediaEditor ? 'photo-mode' : '' ?>">

                <div class="pse-phone-progress">

                    <span></span>

                </div>

                <div class="pse-phone-header">

                    <i class="fa-solid fa-arrow-left"></i>

                    <div class="pse-phone-avatar">

                        <span id="psePreviewInitial">

                            P

                        </span>

                        <img id="psePreviewCover"
                             alt=""
                             referrerpolicy="no-referrer"
                             hidden>

                    </div>

                    <div class="pse-phone-name">

                        <strong id="psePreviewName">

                            PJMC

                        </strong>

                        <small id="psePreviewDate"></small>

                    </div>

                    <i class="fa-solid fa-xmark"></i>

                </div>

                <div class="pse-phone-body">

                    <div id="psePreviewTitle"
                         class="pse-phone-title"
                         hidden>

                    </div>

                    <?php if ($isPhotoEditor): ?>
                        <div class="pse-photo-stage" id="psePhotoStage">
                            <span id="psePhotoPlaceholder">Choose a photo</span>
                            <img id="psePhotoImage" alt="Photo status preview" data-saved="<?= pseEscape($photoPreviewUrl) ?>" draggable="false" hidden>
                        </div>
                    <?php endif; ?>
                    <?php if ($isVideoEditor): ?>
                        <div class="pse-video-stage">
                            <span id="pseVideoPlaceholder">Choose a video</span>
                            <video id="pseVideoPlayer" controls playsinline preload="metadata" data-saved-id="<?= $hasSavedVideo ? (int)$edit['id'] : 0 ?>" data-saved-verified="<?= $videoVerified !== null ? '1' : '0' ?>" data-saved-thumb="<?= pseEscape($savedThumbUrl) ?>" hidden></video>
                        </div>
                    <?php endif; ?>
                    <div id="psePreviewContent"
                         class="pse-phone-content">

                        Your status

                    </div>

                </div>

                <div class="pse-phone-footer">

                    <div class="pse-phone-reply">

                        Reply privately

                    </div>

                    <div class="pse-phone-heart">

                        <i class="fa-regular fa-face-smile"></i>

                    </div>

                    <div class="pse-phone-heart">

                        <i class="fa-regular fa-heart"></i>

                    </div>

                </div>

            </div>

            <?php if ($isPhotoEditor): ?>
                <div class="pse-photo-tools">
                    <label for="psePhotoZoom">Zoom</label>
                    <input type="range" id="psePhotoZoom" min="1" max="4" step="0.1" value="1">
                    <button type="button" id="psePhotoReset" class="pse-button" title="Reset zoom and position">Reset</button>
                    <button type="button" id="psePhotoFull" class="pse-button" title="Full photo preview"><i class="fa-solid fa-expand"></i></button>
                </div>
                <dialog id="psePhotoDialog" class="pse-photo-dialog">
                    <button type="button" id="psePhotoClose" class="pse-button">Close</button>
                    <img id="psePhotoFullImage" alt="Full photo preview">
                </dialog>
            <?php endif; ?>
            <p class="pse-preview-note">

                Student viewer preview

            </p>

        </section>

    </div>


    <!-- SAVED DRAFTS -->

    <section class="pse-panel pse-drafts">

        <h2>Saved Drafts</h2>

        <?php if (empty($drafts)): ?>

            <div class="pse-empty">

                No saved drafts.

            </div>

        <?php else: ?>

            <?php foreach ($drafts as $draft): ?>

                <div class="pse-draft-row">

                    <div class="pse-draft-icon">

                        <i class="fa-solid <?= $draft['status_type'] === 'video' ? 'fa-video' : ($draft['status_type'] === 'photo' ? 'fa-image' : 'fa-font') ?>"></i>

                    </div>

                    <div class="pse-draft-info">

                        <strong>

                            <?= pseEscape(
                                pseExcerpt($draft)
                            ) ?>

                        </strong>

                        <small>

                            <?= pseEscape(
                                $draft['group_name']
                            ) ?>

                            · <?= pseEscape(ucfirst($draft['status_type'])) ?> Draft

                        </small>

                    </div>

                    <a class="pse-small-button"
                       href="status_editor.php?id=<?= (int)$draft['id'] ?>"
                       title="Edit draft"
                       aria-label="Edit draft">

                        <i class="fa-solid fa-pen"></i>

                    </a>

                    <form method="POST"
                          class="pse-delete-form">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= pseEscape($csrf) ?>">

                        <input type="hidden"
                               name="action"
                               value="delete_draft">

                        <input type="hidden"
                               name="id"
                               value="<?= (int)$draft['id'] ?>">

                        <input type="hidden"
                               name="revision"
                               value="<?= (int)$draft['revision'] ?>">

                        <button type="submit"
                                class="pse-small-button pse-danger"
                                title="Delete draft"
                                aria-label="Delete draft">

                            <i class="fa-solid fa-trash"></i>

                        </button>

                    </form>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

    <?php endif; ?>


    <footer class="pse-footer">

        PJMC · Status Editor

    </footer>

</div>

</main>

</div>


<script>

(function () {

    'use strict';

    const $ = id =>
        document.getElementById(id);

    const group = $('pseGroup');

    const content = $('pseContent');

    const title = $('pseTitle');

    const header = $('pseHeader');

    const cover = $('psePreviewCover');

    const showDate = $('pseShowDate');

    const showTime = $('pseShowTime');

    if (!group || !content) return;


    /* Live text preview. */

    function renderText() {

        const value =
            content.value.trim();

        const heading =
            title.value.trim();

        $('pseCount').textContent =
            Array.from(content.value).length;

        const photoMode = !!$('psePhoto') || !!$('pseVideoFile');
        $('psePreviewContent').textContent = photoMode ? value : (value || 'Your status');
        $('psePreviewContent').hidden = photoMode && !value;

        $('psePreviewTitle').textContent =
            heading;

        $('psePreviewTitle').hidden =
            !heading;


        /* Adaptive text size. */

        const length =
            Array.from(value).length;

        let size = 23;

        if (length > 100) {

            size = 20;

        }

        if (length > 250) {

            size = 17;

        }

        if (length > 500) {

            size = 14;

        }

        $('psePreviewContent').style.fontSize =

            (photoMode ? 13 : size) + 'px';

    }


    /* Circle / custom header preview. */

    function renderHeader() {

        const option =

            group.options[
                group.selectedIndex
            ];

        const name =

            header.value.trim()

            || option?.dataset.name

            || 'PJMC';

        $('psePreviewName').textContent =
            name;

        $('psePreviewInitial').textContent =

            Array.from(name)[0]
                ?.toUpperCase()

            || 'P';

    }


    /* Cover photo preview. */

    function renderCover() {

        cover.hidden = true;

        cover.removeAttribute('src');

        const option =

            group.options[
                group.selectedIndex
            ];

        const url =
            option?.dataset.cover || '';

        if (!url) return;

        try {

            const parsed = new URL(url);

            if (

                parsed.protocol === 'https:'

                && !parsed.username

                && !parsed.password

            ) {

                cover.src = parsed.href;

            }

        } catch (_) {

            cover.hidden = true;

        }

    }

    cover.addEventListener('load', () => {

        cover.hidden = false;

    });

    cover.addEventListener('error', () => {

        cover.hidden = true;

    });


    /* India date/time preview. */

    function renderDate() {

        const now = new Date();

        const parts = [];

        if (showDate.checked) {

            parts.push(

                new Intl.DateTimeFormat(

                    'en-IN',

                    {

                        timeZone: 'Asia/Kolkata',

                        day: 'numeric',

                        month: 'short'

                    }

                ).format(now)

            );

        }

        if (showTime.checked) {

            parts.push(

                new Intl.DateTimeFormat(

                    'en-IN',

                    {

                        timeZone: 'Asia/Kolkata',

                        hour: 'numeric',

                        minute: '2-digit',

                        hour12: true

                    }

                ).format(now)

            );

        }

        $('psePreviewDate').textContent =

            parts.join(' · ');

    }


    content.addEventListener(
        'input',
        renderText
    );

    title.addEventListener(
        'input',
        renderText
    );

    header.addEventListener(
        'input',
        renderHeader
    );

    group.addEventListener(
        'change',
        () => {

            renderHeader();

            renderCover();

        }
    );

    showDate.addEventListener(
        'change',
        renderDate
    );

    showTime.addEventListener(
        'change',
        renderDate
    );


    /* Photo selection, private preview and preview-only gestures. */
    const fileInput = $('psePhoto');
    let photoBusy = false;
    let photoInvalid = false;
    let photoSource = '';
    let savedSource = '';
    if (fileInput) {
        const image = $('psePhotoImage');
        const stage = $('psePhotoStage');
        const zoom = $('psePhotoZoom');
        const remove = $('pseRemovePhoto');
        const error = $('psePhotoError');
        const meta = $('psePhotoMeta');
        const savedMeta = meta.textContent.trim();
        const saveButton = $('pseForm').querySelector('button[type="submit"]');
        savedSource = image.dataset.saved || '';
        let objectUrl = '';
        let generation = 0;
        let offsetX = 0, offsetY = 0, drag = null;
        function setError(message) {
            error.textContent = message;
            error.hidden = !message;
        }
        function transform() {
            const z = Number(zoom.value);
            const maxX = stage.clientWidth * (z - 1) / 2;
            const maxY = stage.clientHeight * (z - 1) / 2;
            offsetX = Math.max(-maxX, Math.min(maxX, offsetX));
            offsetY = Math.max(-maxY, Math.min(maxY, offsetY));
            image.style.transform = `translate(${offsetX}px, ${offsetY}px) scale(${z})`;
        }
        function reset() { zoom.value = '1'; offsetX = offsetY = 0; transform(); }
        function show(src) {
            if (objectUrl && src !== objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = ''; }
            photoSource = src;
            image.hidden = true;
            $('psePhotoPlaceholder').hidden = false;
            if (src) image.src = src; else image.removeAttribute('src');
            $('psePhotoFull').disabled = !src;
            reset();
        }
        image.addEventListener('load', () => { image.hidden = false; $('psePhotoPlaceholder').hidden = true; });
        image.addEventListener('error', () => {
            image.hidden = true;
            $('psePhotoPlaceholder').hidden = false;
            $('psePhotoPlaceholder').textContent = 'Photo preview unavailable';
        });
        function restore() {
            generation++;
            photoBusy = false; photoInvalid = false; saveButton.disabled = false;
            fileInput.value = ''; remove.value = '0'; setError('');
            meta.textContent = savedMeta;
            $('psePhotoPlaceholder').textContent = 'Choose a photo';
            show(savedSource);
        }
        $('pseRestoreButton').addEventListener('click', restore);
        $('pseRemoveButton').addEventListener('click', () => {
            generation++;
            photoBusy = false; photoInvalid = false; saveButton.disabled = false;
            fileInput.value = ''; remove.value = savedSource ? '1' : '0'; setError('');
            meta.textContent = savedSource ? 'Photo will be removed when saved.' : 'Choose JPG, PNG or WEBP';
            $('psePhotoPlaceholder').textContent = 'Choose a photo';
            show('');
        });
        fileInput.addEventListener('change', async () => {
            const file = fileInput.files[0];
            if (!file) { restore(); return; }
            const token = ++generation;
            photoBusy = true; photoInvalid = false; saveButton.disabled = true;
            setError(''); meta.textContent = 'Preparing photo…';
            let temporary = '';
            try {
                if (!/\.(jpe?g|png|webp)$/i.test(file.name) || file.size > 25 * 1024 * 1024) {
                    throw new Error('Choose a JPG, PNG or WEBP photo up to 25 MB.');
                }
                temporary = URL.createObjectURL(file);
                const source = new Image();
                await new Promise((resolve,reject) => { source.onload=resolve; source.onerror=()=>reject(new Error('Unable to open this photo.')); source.src=temporary; });
                if (token !== generation) return;
                const w = source.naturalWidth, h = source.naturalHeight;
                if (!w || !h || w*h > 50000000) throw new Error('Photo resolution is too large.');
                // Modern browsers apply EXIF orientation when drawing decoded images.
                // Pre-resize large camera images to fit the server upload limits.
                if (file.size > 5*1024*1024 || w*h > 8000000 || Math.max(w,h)>1600) {
                    const ratio = Math.min(1, 1600/Math.max(w,h));
                    const canvas = document.createElement('canvas');
                    canvas.width = Math.max(1, Math.round(w*ratio));
                    canvas.height = Math.max(1, Math.round(h*ratio));
                    const ctx = canvas.getContext('2d');
                    if (!ctx) throw new Error('Image preparation is unavailable.');
                    ctx.fillStyle='#fff'; ctx.fillRect(0,0,canvas.width,canvas.height);
                    ctx.drawImage(source,0,0,canvas.width,canvas.height);
                    const blob = await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',0.90));
                    if (token !== generation) return;
                    if (!blob || blob.size > 5*1024*1024) throw new Error('Unable to prepare this photo.');
                    const transfer = new DataTransfer();
                    transfer.items.add(new File([blob],'status-photo.jpg',{type:'image/jpeg'}));
                    fileInput.files = transfer.files;
                }
                if (token !== generation) return;
                const selected = fileInput.files[0];
                if (!selected) throw new Error('Choose the photo again.');
                if (objectUrl) URL.revokeObjectURL(objectUrl);
                objectUrl = URL.createObjectURL(selected);
                remove.value = '0';
                meta.textContent = `${Math.round(selected.size/1024)} KB · New photo`;
                $('psePhotoPlaceholder').textContent = 'Choose a photo';
                show(objectUrl);
            } catch (err) {
                if (token !== generation) return;
                fileInput.value = ''; photoInvalid = true; remove.value = '0';
                show(savedSource); meta.textContent = savedMeta;
                setError(err.message || 'Unable to prepare photo.');
            } finally {
                if (temporary) URL.revokeObjectURL(temporary);
                if (token === generation) { photoBusy = false; saveButton.disabled = false; }
            }
        });
        zoom.addEventListener('input', transform);
        $('psePhotoReset').addEventListener('click', reset);
        stage.addEventListener('pointerdown', e => {
            if (!photoSource || Number(zoom.value) <= 1 || drag) return;
            drag = {id:e.pointerId,x:e.clientX-offsetX,y:e.clientY-offsetY};
            stage.setPointerCapture(e.pointerId);
        });
        stage.addEventListener('pointermove', e => {
            if (!drag || drag.id !== e.pointerId) return;
            offsetX=e.clientX-drag.x; offsetY=e.clientY-drag.y; transform();
        });
        ['pointerup','pointercancel','lostpointercapture'].forEach(event=>stage.addEventListener(event,e=>{if(drag && drag.id===e.pointerId) drag=null;}));
        const dialog = $('psePhotoDialog');
        $('psePhotoFull').addEventListener('click',()=>{
            if (!photoSource) return;
            $('psePhotoFullImage').src=photoSource;
            dialog.showModal();
        });
        $('psePhotoClose').addEventListener('click',()=>dialog.close());
        dialog.addEventListener('close',()=>$('psePhotoFullImage').removeAttribute('src'));
        show(savedSource);
    }

    /* Prevent repeated submission. */

    $('pseForm').addEventListener(

        'submit',

        function (event) {
            if (fileInput && (photoBusy || photoInvalid || (!savedSource && !fileInput.files.length && this.elements.id.value === '0'))) {
                event.preventDefault();
                const error = $('psePhotoError');
                error.hidden = false;
                if (!photoInvalid) error.textContent = photoBusy ? 'Photo is being prepared.' : 'Choose a photo first.';
                return;
            }

            const button = this.querySelector(

                'button[type="submit"]'

            );

            button.disabled = true;

            button.textContent = 'Saving...';

        }

    );


    /* Confirm draft deletion. */

    document.querySelectorAll(

        '.pse-delete-form'

    ).forEach(form => {

        form.addEventListener(

            'submit',

            function (event) {

                if (!confirm('Delete this draft?')) {

                    event.preventDefault();

                    return;

                }

                this.querySelector('button')
                    .disabled = true;

            }

        );

    });


    renderText();

    renderHeader();

    renderCover();

    renderDate();

})();

</script>

<script>
(function () {
    'use strict';
    const $ = id => document.getElementById(id);
    const fileInput = $('pseVideoFile');
    if (!fileInput) return;
    const form = $('pseForm');
    const player = $('pseVideoPlayer');
    const save = form.querySelector('button[type="submit"]');
    const upload = $('pseVideoUpload'), retry = $('pseVideoRetry'), cancel = $('pseVideoCancel');
    const restore = $('pseVideoRestore'), remove = $('pseVideoRemove'), refresh = $('pseVideoRefresh');
    const find = $('pseVideoFind'), recover = $('pseVideoRecover'), recovery = $('pseVideoRecovery');
    const hiddenId = $('pseVideoUploadId'), hiddenRemove = $('pseRemoveVideo');
    const meta = $('pseVideoMeta'), error = $('pseVideoError'), progress = $('pseVideoProgress');
    const percent = $('pseVideoPercent'), duration = $('pseVideoDuration'), thumb = $('pseVideoThumb');
    const placeholder = $('pseVideoPlaceholder');
    const thumbData = $('pseVideoThumbnailData'), capture = $('pseVideoCapture');
    const savedVerified = player.dataset.savedVerified === '1';
    const savedThumb = player.dataset.savedThumb || '';
    const savedId = Number(player.dataset.savedId || 0);
    const savedDuration = duration.textContent.trim();
    const csrf = form.elements.csrf_token.value;
    let file = null, metadata = null, current = null, busy = false, xhr = null;
    let cancelling = false;
    let localUrl = '', generation = 0, recovered = [], mode = savedId ? 'saved' : 'empty';
    let previewRefresh = null;

    function message(text) { error.textContent = text; error.hidden = !text; }
    function setProgress(value, text) {
        progress.hidden = percent.hidden = false;
        progress.value = Math.max(0, Math.min(100, value)); percent.textContent = text;
    }
    function clearProgress() { progress.hidden = percent.hidden = true; progress.value = 0; }
    function isComplete(row) {
        return !!row && row.storage_provider === 'supabase' && row.metadata_verified === true && row.state === 'verified' && Number(row.verified_duration_ms) >= 1 && Number(row.verified_duration_ms) <= 60000;
    }
    function canSaveVideo() {
        return (isComplete(current) && !!thumbData.value) || (!current && (
            ['removed','emptyEdit'].includes(mode) ||
            (mode === 'saved' && savedVerified && (!!savedThumb || !!thumbData.value))));
    }
    function canCapture() {
        return (isComplete(current) || (!current && mode === 'saved' && savedVerified && !savedThumb))
            && !!player.getAttribute('src') && !localUrl;
    }
    function controls() {
        fileInput.disabled = busy || isComplete(current);
        upload.disabled = busy || !!current || !metadata;
        retry.disabled = busy || !current || !['pending','uploaded','verified'].includes(current.state) || (isComplete(current) && !!thumbData.value);
        cancel.disabled = cancelling || !current || (busy && !xhr);
        find.disabled = busy || !!current;
        recovery.disabled = busy || !!current;
        recover.disabled = busy || !!current || !recovery.value;
        refresh.hidden = !previewRefresh; refresh.disabled = busy || !previewRefresh;
        if (restore) restore.disabled = busy || !!current;
        if (remove) remove.disabled = busy || !!current;
        capture.hidden = !canCapture(); capture.disabled = busy || !canCapture() || player.readyState < 2;
        save.disabled = busy || !canSaveVideo();
    }
    async function api(action, values = {}, endpoint = 'status_video_upload.php') {
        const data = new URLSearchParams({csrf_token: csrf, action, ...values});
        const result = await fetch(endpoint, {method:'POST', credentials:'same-origin', cache:'no-store', body:data});
        let json;
        try { json = await result.json(); } catch (_) { throw new Error('Video service returned an invalid response. Reload the page.'); }
        if (!result.ok || !json.success) throw new Error(json.message || 'Video operation failed.');
        return json;
    }
    function clearPlayer() {
        player.pause(); player.removeAttribute('src'); player.load(); player.hidden = true;
        placeholder.hidden = false; thumb.hidden = true; thumb.removeAttribute('src'); thumbData.value = ''; player.removeAttribute('poster');
        if (localUrl) { URL.revokeObjectURL(localUrl); localUrl = ''; }
        previewRefresh = null;
    }
    function showPlayer(url, refresh = null) {
        player.pause();
        // Anonymous CORS is needed only when a remote frame must be captured.
        const remote = !(localUrl && url === localUrl);
        const needsFrame = remote && (isComplete(current) || (mode === 'saved' && savedVerified && !savedThumb));
        if (needsFrame) player.crossOrigin = 'anonymous'; else player.removeAttribute('crossorigin');
        player.preload = !remote || needsFrame ? 'auto' : 'metadata';
        player.src = url; player.hidden = false; placeholder.hidden = true;
        previewRefresh = refresh; player.load(); controls();
    }
    function showMeta(row) {
        duration.textContent = `${(Number(row.verified_duration_ms || row.duration_ms) / 1000).toFixed(1)} sec`;
        meta.textContent = `${row.size_label || ''} · ${row.duration_label || duration.textContent} · ${isComplete(row) ? 'Verified' : 'Verification pending'}`;
    }
    function useRow(row) {
        if (!row || row.storage_provider !== 'supabase') throw new Error('This upload belongs to an unsupported storage provider.');
        current = row; mode = 'upload'; hiddenRemove.value = '0';
        hiddenId.value = isComplete(row) ? row.upload_id : '';
        showMeta(row); controls();
    }
    async function remotePreview(row) {
        previewRefresh = () => remotePreview(row); controls();
        const data = await api('preview', {upload_id:row.upload_id});
        if (!current || current.upload_id !== row.upload_id) return;
        showPlayer(data.preview_url, () => remotePreview(row));
    }
    async function savedPreview() {
        const token = ++generation;
        clearPlayer(); file = metadata = null; fileInput.value = ''; current = null;
        hiddenId.value = ''; hiddenRemove.value = '0';
        mode = savedId ? 'saved' : (Number(form.elements.id.value) ? 'emptyEdit' : 'empty');
        duration.textContent = savedId ? savedDuration : 'Automatic';
        meta.textContent = savedId ? (savedVerified ? 'Saved video' : 'Replace or remove unavailable video') : 'MP4 · Up to 20 MB · 60 sec';
        if (savedThumb) { thumb.src = savedThumb; thumb.hidden = false; player.poster = savedThumb; }
        placeholder.textContent = savedId ? 'Loading saved video…' : 'Choose a video';
        clearProgress(); message(''); controls();
        if (!savedId || !savedVerified) {
            if (savedId) placeholder.textContent = 'Replace or remove saved video';
            return;
        }
        previewRefresh = savedPreview; controls();
        try {
            const data = await api('video_preview', {id:String(savedId)}, 'status_editor.php');
            if (token !== generation || mode !== 'saved') return;
            showPlayer(data.preview_url, savedPreview);
        } catch (e) { if (token === generation) { placeholder.textContent = 'Saved preview unavailable'; message(e.message); } }
    }
    player.addEventListener('error', () => {
        if (!player.getAttribute('src')) return;
        message('Video preview unavailable. Reload preview or choose a playable MP4.');
    });
    // Local selection is a preview only. Persist a frame from the verified remote object.
    function captureFrame() {
        if (player.readyState < 2 || !player.videoWidth || !player.videoHeight) return;
        const persist = canCapture();
        if (!persist && (!localUrl || player.getAttribute('src') !== localUrl)) return;
        try {
            const canvas = document.createElement('canvas');
            const scale = Math.min(1, (persist ? 640 : 240) / Math.max(player.videoWidth, player.videoHeight));
            canvas.width = Math.max(1, Math.round(player.videoWidth * scale));
            canvas.height = Math.max(1, Math.round(player.videoHeight * scale));
            const context = canvas.getContext('2d');
            if (!context) throw new Error('Thumbnail capture unavailable.');
            context.drawImage(player, 0, 0, canvas.width, canvas.height);
            const jpeg = canvas.toDataURL('image/jpeg', .82);
            if (!jpeg.startsWith('data:image/jpeg;base64,') || jpeg.length > 699080) throw new Error('Thumbnail is too large.');
            thumb.src = jpeg; thumb.hidden = false;
            if (persist) { thumbData.value = jpeg; message(''); }
        } catch (_) {
            if (persist && !thumbData.value) message('Thumbnail capture failed. Reload the video preview and try again.');
        }
        controls();
    }
    player.addEventListener('loadeddata', captureFrame);
    player.addEventListener('canplay', () => { if (canCapture() && !thumbData.value) captureFrame(); controls(); });
    capture.addEventListener('click', captureFrame);
    function readVideo(url) {
        return new Promise((resolve,reject) => {
            const probe = document.createElement('video');
            probe.preload = 'metadata';
            let timer;
            function done(err, value) {
                clearTimeout(timer); probe.onloadedmetadata = probe.onerror = null;
                probe.removeAttribute('src'); probe.load();
                if (err) reject(err); else resolve(value);
            }
            timer = setTimeout(() => done(new Error('Unable to read video metadata.')), 15000);
            probe.onloadedmetadata = () => {
                const ms = Math.ceil(probe.duration * 1000);
                if (!Number.isFinite(ms) || ms < 1 || ms > 60000 || !probe.videoWidth || !probe.videoHeight) {
                    done(new Error('Choose a playable MP4 video up to 60 seconds.')); return;
                }
                done(null, ms);
            };
            probe.onerror = () => done(new Error('Unable to open this MP4 video.'));
            probe.src = url;
        });
    }
    fileInput.addEventListener('change', async () => {
        const selected = fileInput.files[0];
        if (!selected) return;
        const token = ++generation;
        busy = true; file = metadata = null; hiddenId.value = ''; message(''); controls();
        clearPlayer();
        if (!current) { mode = 'selected'; hiddenRemove.value = '0'; }
        try {
            if (!/\.mp4$/i.test(selected.name) || selected.size < 1 || selected.size > 20*1024*1024) {
                throw new Error('Choose an MP4 video up to 20 MB.');
            }
            localUrl = URL.createObjectURL(selected);
            const ms = await readVideo(localUrl);
            if (token !== generation) return;
            if (current && (selected.size !== Number(current.expected_size) || Math.abs(ms - Number(current.duration_ms)) > 50)) {
                throw new Error('Select the original video for this pending upload, or cancel it.');
            }
            file = selected; metadata = {size:String(selected.size), duration_ms:String(ms), mime:'video/mp4', original_name:selected.name};
            duration.textContent = `${(ms/1000).toFixed(1)} sec`;
            meta.textContent = `${(selected.size/1048576).toFixed(2)} MB · Ready to upload`;
            showPlayer(localUrl);
        } catch (e) {
            clearPlayer(); fileInput.value = ''; message(e.message); meta.textContent = 'Choose a valid video.';
            placeholder.textContent = 'Choose a video';
        } finally { if (token === generation) { busy = false; controls(); } }
    });
    function put(data) {
        return new Promise((resolve, reject) => {
            // Accept only the server-issued, signed Supabase upload route.
            // No privileged API key is sent to the browser.
            let target;
            try { target = new URL(data.upload_url); }
            catch (_) { reject(new Error('Invalid upload URL.')); return; }
            const validPath = /^\/storage\/v1\/object\/upload\/sign\/pjmc-status-media\/status\/videos\/[a-f0-9]{64}\.mp4$/;
            const validToken = /^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/;
            if (data.upload_method !== 'PUT' || target.protocol !== 'https:'
                || !/^[a-z0-9]{20}\.supabase\.co$/.test(target.hostname)
                || target.port || target.username || target.password || target.hash
                || !validPath.test(target.pathname) || [...target.searchParams.keys()].length !== 1
                || !validToken.test(target.searchParams.get('token') || '')
                || !Number.isFinite(Number(data.expires_at)) || Number(data.expires_at) * 1000 <= Date.now()
                || !file || !current || current.storage_provider !== 'supabase'
                || file.size !== Number(current.expected_size)) {
                reject(new Error('Invalid or expired upload. Retry or choose the video again.'));
                return;
            }
            const body = new FormData();
            body.append('cacheControl', '0');
            // Match the Supabase browser SDK multipart format. The browser sets the boundary.
            body.append('', file.slice(0, file.size, 'video/mp4'), file.name);
            const request = new XMLHttpRequest();
            xhr = request;
            const finish = (err) => {
                if (xhr === request) xhr = null;
                controls();
                if (err) reject(err); else resolve();
            };
            request.open('PUT', target.href, true);
            request.timeout = 900000;
            request.withCredentials = false;
            request.setRequestHeader('x-upsert', 'false');
            request.upload.onprogress = e => {
                if (e.lengthComputable && e.total > 0) {
                    setProgress(e.loaded/e.total*100, `${Math.round(e.loaded/e.total*100)}% uploaded`);
                }
            };
            request.onload = () => {
                if (request.status >= 200 && request.status < 300) { finish(); return; }
                // A concurrent or previously completed upload must still pass server verification.
                let duplicate = request.status === 409 || request.status === 412;
                if (request.status === 400) {
                    try {
                        const result = JSON.parse(request.responseText);
                        duplicate = ['Duplicate', 'ResourceAlreadyExists'].includes(result.code)
                            || ['Duplicate', 'ResourceAlreadyExists'].includes(result.error)
                            || String(result.statusCode) === '409';
                    } catch (_) { /* no raw response exposed */ }
                }
                if (duplicate) { finish(); return; }
                finish(new Error(`Upload failed (HTTP ${request.status}). Retry or cancel.`));
            };
            request.onerror = () => finish(new Error('Upload connection failed. Check your connection and retry.'));
            request.ontimeout = () => finish(new Error('Upload timed out. Retry or cancel.'));
            request.onabort = () => finish(new Error('Upload interrupted.'));
            controls();
            request.send(body);
        });
    }
    async function complete() {
        if (!current) throw new Error('No upload selected.');
        const data = await api('complete', {upload_id:current.upload_id});
        if (!isComplete(data.upload)) throw new Error('Upload not complete.');
        useRow(data.upload); setProgress(100, 'Verified · preparing thumbnail');
        clearPlayer();
        try { await remotePreview(current); } catch (e) { message(e.message); }
    }
    async function runUpload(resuming) {
        if (busy) return;
        busy = true; message(''); controls();
        try {
            if (resuming) {
                if (!current || !['pending','uploaded','verified'].includes(current.state)) throw new Error('No recoverable upload.');
                // A lost HTTP response may hide a successful PUT; verify first.
                try { await complete(); return; } catch (e) {
                    const latest = await api('status', {upload_id:current.upload_id});
                    useRow(latest.upload);
                    if (current.state !== 'pending') throw e;
                }
                if (!file || !metadata) throw new Error('Select the original MP4 again to retry.');
            } else if (!file || !metadata) { throw new Error('Choose a video first.'); }
            const data = resuming ? await api('resume', {upload_id:current.upload_id}) : await api('prepare', metadata);
            useRow(data.upload); setProgress(0, 'Uploading…');
            await put(data);
            setProgress(100, 'Checking upload…'); await complete();
        } catch (e) {
            if (!cancelling) { message(e.message); if (current && !isComplete(current)) hiddenId.value = ''; }
        } finally { if (!cancelling) busy = false; controls(); }
    }
    upload.addEventListener('click', () => runUpload(false));
    retry.addEventListener('click', () => runUpload(true));
    cancel.addEventListener('click', async () => {
        if (!current || cancelling || (busy && !xhr)) return;
        const row = current;
        cancelling = true; busy = true; controls();
        if (xhr) { xhr.abort(); await Promise.resolve(); await Promise.resolve(); }
        try {
            await api('cancel', {upload_id:row.upload_id});
            current = null; await savedPreview(); message('');
        } catch (e) { message(e.message); }
        finally { cancelling = false; busy = false; controls(); }
    });
    refresh.addEventListener('click', async () => {
        if (busy || !previewRefresh) return;
        busy = true; controls(); message('');
        try { await previewRefresh(); } catch (e) { message(e.message); }
        finally { busy = false; controls(); }
    });
    if (restore) restore.addEventListener('click', () => { if (!busy && !current) savedPreview(); });
    if (remove) remove.addEventListener('click', () => {
        if (busy || current) return;
        ++generation; clearPlayer(); file = metadata = null; fileInput.value = '';
        hiddenId.value = ''; hiddenRemove.value = '1'; mode = 'removed';
        duration.textContent = 'Automatic'; meta.textContent = 'Video will be removed when saved.';
        placeholder.textContent = 'Choose a video'; clearProgress(); message(''); controls();
    });
    find.addEventListener('click', async () => {
        busy = true; controls(); message('');
        try {
            const data = await api('list'); recovered = (data.uploads || []).filter(row => row.storage_provider === 'supabase');
            recovery.replaceChildren(new Option('Select upload', ''));
            recovered.forEach(row => recovery.add(new Option(`${row.original_name || 'Video'} · ${row.state} · ${row.size_label}`, row.upload_id)));
            recovery.hidden = recover.hidden = !recovered.length;
            if (!recovered.length) meta.textContent = 'No unfinished uploads.';
        } catch (e) { message(e.message); }
        finally { busy = false; controls(); }
    });
    recovery.addEventListener('change', controls);
    recover.addEventListener('click', async () => {
        const row = recovered.find(r => r.upload_id === recovery.value);
        if (!row || busy || current) return;
        ++generation; clearPlayer(); file = metadata = null; fileInput.value = ''; busy = true; message(''); clearProgress();
        try {
            const data = await api('status', {upload_id:row.upload_id});
            if (!['pending','uploaded','verified'].includes(data.upload.state) || data.upload.status_id !== null) throw new Error('Upload is no longer available.');
            useRow(data.upload); recovery.hidden = recover.hidden = true;
            if (isComplete(current)) { setProgress(100,'Verified · preparing thumbnail'); await remotePreview(current); }
            else if (current.state === 'uploaded' || current.state === 'verified') { await complete(); }
            else { placeholder.textContent = 'Select the original MP4 to retry'; }
        } catch (e) { message(e.message); }
        finally { busy = false; controls(); }
    });
    form.addEventListener('submit', event => {
        if (busy || !canSaveVideo()) {
            event.preventDefault(); event.stopImmediatePropagation(); message('Verify the video and capture its thumbnail, or remove it.');
        }
    }, true);
    window.addEventListener('pagehide', () => { if (localUrl) URL.revokeObjectURL(localUrl); });
    savedPreview();
})();

</script>

<script>
(function () {
    'use strict';
    const button = document.getElementById('pseCheckDraft');
    const result = document.getElementById('pseCheckResult');
    const form = document.getElementById('pseForm');
    if (!button || !result || !form) return;
    button.addEventListener('click', async () => {
        button.disabled = true;
        result.hidden = false;
        result.className = 'pse-message';
        result.textContent = 'Checking saved draft…';
        try {
            const body = new URLSearchParams({action:'validate_publish',
                csrf_token:form.elements.csrf_token.value,
                id:button.dataset.id, revision:button.dataset.revision});
            const response = await fetch('status_editor.php', {method:'POST', body,
                credentials:'same-origin', cache:'no-store'});
            const data = await response.json();
            if (!response.ok || data.success !== true) throw new Error(data.message || 'Draft check failed.');
            result.textContent = data.message;
        } catch (error) {
            result.className = 'pse-message warning';
            result.textContent = error instanceof SyntaxError ? 'Unable to check draft. Reload and retry.' : (error.message || 'Draft check failed.');
        } finally { button.disabled = false; }
    });
})();
</script>

<script>
(function () {
    'use strict';
    const form = document.getElementById('psePublishForm');
    if (!form) return;
    const start = document.getElementById('pseStartIst');
    const expiry = document.getElementById('pseExpiryIst');
    const button = document.getElementById('psePreviewPublication');
    const result = document.getElementById('psePublicationResult');
    const startField = document.getElementById('pseStartField');
    const expiryField = document.getElementById('pseExpiryField');
    let version = 0;
    let busy = false;
    function refresh() {
        const scheduled = form.elements.start_mode.value === 'schedule';
        const custom = form.elements.expiry_mode.value === 'custom';
        startField.hidden = !scheduled;
        start.disabled = !scheduled;
        start.required = scheduled;
        expiryField.hidden = !custom;
        expiry.disabled = !custom;
        expiry.required = custom;
        version++;
        result.hidden = true;
        result.textContent = '';
    }
    form.addEventListener('change', refresh);
    form.addEventListener('input', refresh);
    refresh();
    button.disabled = false;
    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (busy || !form.reportValidity()) return;
        busy = true;
        button.disabled = true;
        const requestVersion = version;
        const body = new URLSearchParams(new FormData(form));
        result.hidden = false;
        result.className = 'pse-message pse-publication-summary';
        result.textContent = 'Checking saved draft and schedule…';
        try {
            const response = await fetch('status_editor.php', {method:'POST', body,
                credentials:'same-origin', cache:'no-store'});
            const data = await response.json();
            if (requestVersion !== version) return;
            if (!response.ok || data.success !== true || data.published !== false) {
                throw new Error(data.message || 'Publication check failed.');
            }
            result.textContent = data.message + '\nStarts: ' + data.starts
                + '\nExpires: ' + (data.permanent ? 'Never (Permanent)' : data.expires);
        } catch (error) {
            if (requestVersion !== version) return;
            result.className = 'pse-message warning pse-publication-summary';
            result.textContent = error instanceof SyntaxError ? 'Unable to check publication. Reload and retry.'
                : (error.message || 'Publication check failed.');
        } finally {
            busy = false;
            button.disabled = false;
        }
    });
})();
</script>

</body>

</html>
