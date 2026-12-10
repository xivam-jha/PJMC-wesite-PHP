<?php

declare(strict_types=1);

/* PJMC Status System — Part 18G.3D.3B */

if (!defined('PJMC_STATUS_VIDEO_THUMBNAIL_INTERNAL')
    || PJMC_STATUS_VIDEO_THUMBNAIL_INTERNAL !== true) {
    http_response_code(403);
    exit;
}

const PJMC_VT_MAX_INPUT = 524288;
const PJMC_VT_MAX_OUTPUT = 102400;
const PJMC_VT_MAX_EDGE = 640;
const PJMC_VT_MAX_PIXELS = 4194304;


/* Validate the media identity. */

function pjmcVideoThumbnailVersion(string $version): string
{
    if (!preg_match('/\A[a-f0-9]{32}\z/', $version)) {
        throw new DomainException('Invalid video media version.');
    }

    return $version;
}


/* Read bounded JPEG metadata before decoding. */

function pjmcVideoThumbnailDimensions(
    string $data,
    int $maxBytes,
    int $maxEdge
): array {

    if ($data === '' || strlen($data) > $maxBytes) {
        throw new DomainException('Invalid thumbnail size.');
    }

    $info = @getimagesizefromstring($data);

    if (!is_array($info) || ($info[2] ?? 0) !== IMAGETYPE_JPEG) {
        throw new DomainException('Thumbnail must be a JPEG image.');
    }

    $w = (int)$info[0];
    $h = (int)$info[1];

    if ($w < 1 || $h < 1 || $w > $maxEdge || $h > $maxEdge
        || $w * $h > PJMC_VT_MAX_PIXELS) {
        throw new DomainException('Invalid thumbnail dimensions.');
    }

    return [$w, $h];
}


/* Prepare a browser-captured JPEG frame.
   Call before starting a transaction. */

function pjmcVideoThumbnailProcess($value): ?array
{
    if ($value === null || $value === '') {
        return null;
    }

    $prefix = 'data:image/jpeg;base64,';

    $maxEncoded = 4 * (int)ceil(PJMC_VT_MAX_INPUT / 3);

    if (!is_string($value)
        || strlen($value) > strlen($prefix) + $maxEncoded
        || strpos($value, $prefix) !== 0) {
        throw new DomainException('Invalid thumbnail image.');
    }

    $encoded = substr($value, strlen($prefix));

    $bytes = base64_decode($encoded, true);

    if ($bytes === false || base64_encode($bytes) !== $encoded) {
        throw new DomainException('Invalid thumbnail encoding.');
    }

    [$w, $h] = pjmcVideoThumbnailDimensions(
        $bytes,
        PJMC_VT_MAX_INPUT,
        4096
    );

    if (!function_exists('imagecreatefromstring')
        || !function_exists('imagecreatetruecolor')
        || !function_exists('imagecopyresampled')
        || !function_exists('imagejpeg')) {
        throw new RuntimeException('JPEG processing is unavailable.');
    }

    $source = @imagecreatefromstring($bytes);

    if ($source === false) {
        throw new DomainException('Unable to decode thumbnail.');
    }

    try {

        if (imagesx($source) !== $w || imagesy($source) !== $h) {
            throw new DomainException('Thumbnail dimensions mismatch.');
        }

        foreach ([640, 560, 480, 400, 320, 240, 160, 96] as $edge) {

            $scale = min(1.0, $edge / max($w, $h));

            $width = max(1, (int)round($w * $scale));

            $height = max(1, (int)round($h * $scale));

            $canvas = imagecreatetruecolor($width, $height);

            if ($canvas === false) {
                throw new RuntimeException('Unable to resize thumbnail.');
            }

            try {

                if (!imagecopyresampled(
                    $canvas,
                    $source,
                    0,
                    0,
                    0,
                    0,
                    $width,
                    $height,
                    $w,
                    $h
                )) {
                    throw new RuntimeException('Unable to resize thumbnail.');
                }

                foreach ([86, 78, 70, 60, 50, 40] as $quality) {

                    ob_start();

                    try {

                        $ok = imagejpeg($canvas, null, $quality);

                        $jpeg = ob_get_contents();

                    } finally {

                        ob_end_clean();

                    }

                    if ($ok
                        && is_string($jpeg)
                        && $jpeg !== ''
                        && strlen($jpeg) <= PJMC_VT_MAX_OUTPUT) {

                        return [

                            'image_data' => $jpeg,

                            'mime_type' => 'image/jpeg',

                            'image_width' => $width,

                            'image_height' => $height,

                            'image_size' => strlen($jpeg)

                        ];
                    }
                }

            } finally {

                unset($canvas);

            }
        }

    } finally {

        unset($source);

    }

    throw new DomainException('Unable to compress thumbnail.');
}


/* =====================================================
   LOCK VIDEO DRAFT BEFORE MEDIA CHANGES
   ===================================================== */

function pjmcVideoThumbnailLock(
    PDO $conn,
    int $statusId,
    string $version
): array {

    if (!$conn->inTransaction()) {
        throw new LogicException(
            'Thumbnail changes require a transaction.'
        );
    }

    pjmcVideoThumbnailVersion($version);

    if ($statusId < 1) {
        throw new DomainException('Invalid status identity.');
    }

    $stmt = $conn->prepare("

        SELECT
            id,
            status_type,
            publish_state,
            media_version,
            media_storage_key,
            deleted_at

        FROM pjmc_status_items

        WHERE id = ?

        FOR UPDATE

    ");

    $stmt->execute([$statusId]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    if (!$row
        || $row['status_type'] !== 'video'
        || $row['publish_state'] !== 'draft'
        || $row['deleted_at'] !== null
        || $row['media_version'] !== $version) {

        throw new DomainException(
            'Video draft has changed. Refresh and retry.'
        );
    }

    $stmt = $conn->prepare("

        SELECT COUNT(*)

        FROM pjmc_status_sync_queue

        WHERE entity_type = 'item'

        AND entity_key = ?

    ");

    $stmt->execute([(string)$statusId]);

    $count = (int)$stmt->fetchColumn();

    $stmt->closeCursor();

    if ($count !== 0) {

        throw new DomainException(
            'Synchronized status requires the full status manager.'
        );
    }

    return $row;
}


/* =====================================================
   SAVE PRIVATE VIDEO THUMBNAIL
   ===================================================== */

function pjmcVideoThumbnailSave(
    PDO $conn,
    int $statusId,
    string $version,
    array $image
): void {

    $item = pjmcVideoThumbnailLock(
        $conn,
        $statusId,
        $version
    );

    $stmt = $conn->prepare("

        SELECT id

        FROM pjmc_status_video_uploads

        WHERE status_id = ?

        AND media_version = ?

        AND storage_key = ?

        AND upload_state = 'attached'

        AND verified_at IS NOT NULL

        AND verified_duration_ms BETWEEN 1 AND 60000

        LIMIT 1

        FOR UPDATE

    ");

    $stmt->execute([

        $statusId,

        $version,

        $item['media_storage_key']

    ]);

    $verified = $stmt->fetchColumn();

    $stmt->closeCursor();

    if ($verified === false) {

        throw new DomainException(
            'Verify and attach the video first.'
        );
    }

    $data = $image['image_data'] ?? null;

    if (!is_string($data)
        || ($image['mime_type'] ?? null) !== 'image/jpeg') {

        throw new DomainException(
            'Invalid processed thumbnail.'
        );
    }

    [$w, $h] = pjmcVideoThumbnailDimensions(
        $data,
        PJMC_VT_MAX_OUTPUT,
        PJMC_VT_MAX_EDGE
    );

    $size = strlen($data);

    if ($w !== ($image['image_width'] ?? null)
        || $h !== ($image['image_height'] ?? null)
        || $size !== ($image['image_size'] ?? null)) {

        throw new DomainException(
            'Thumbnail metadata mismatch.'
        );
    }

    $stmt = $conn->prepare("

        INSERT INTO pjmc_status_video_thumbnails
        (
            status_id,
            media_version,
            image_data,
            mime_type,
            image_width,
            image_height,
            image_size,
            created_at,
            updated_at
        )

        VALUES
        (
            ?,
            ?,
            ?,
            'image/jpeg',
            ?,
            ?,
            ?,
            UTC_TIMESTAMP(),
            UTC_TIMESTAMP()
        )

        ON DUPLICATE KEY UPDATE

            media_version = VALUES(media_version),

            image_data = VALUES(image_data),

            mime_type = VALUES(mime_type),

            image_width = VALUES(image_width),

            image_height = VALUES(image_height),

            image_size = VALUES(image_size),

            updated_at = UTC_TIMESTAMP()

    ");

    $stmt->bindValue(1, $statusId, PDO::PARAM_INT);

    $stmt->bindValue(2, $version, PDO::PARAM_STR);

    $stmt->bindValue(3, $data, PDO::PARAM_LOB);

    $stmt->bindValue(4, $w, PDO::PARAM_INT);

    $stmt->bindValue(5, $h, PDO::PARAM_INT);

    $stmt->bindValue(6, $size, PDO::PARAM_INT);

    $stmt->execute();
}


/* =====================================================
   LOAD PRIVATE THUMBNAIL

   Caller must authenticate the admin.
   ===================================================== */

function pjmcVideoThumbnailLoad(
    PDO $conn,
    int $statusId,
    string $version,
    bool $withImage
): ?array {

    pjmcVideoThumbnailVersion($version);

    if ($statusId < 1) {

        throw new DomainException(
            'Invalid status identity.'
        );
    }

    $columns = 't.status_id, t.media_version, t.mime_type, t.image_width, t.image_height, t.image_size';

    if ($withImage) {

        $columns .= ', t.image_data';

    }

    $stmt = $conn->prepare("

        SELECT $columns

        FROM pjmc_status_video_thumbnails t

        INNER JOIN pjmc_status_items i

            ON i.id = t.status_id

            AND i.media_version = t.media_version

        WHERE t.status_id = ?

        AND t.media_version = ?

        AND i.status_type = 'video'

        AND i.publish_state = 'draft'

        AND i.deleted_at IS NULL

        LIMIT 1

    ");

    $stmt->execute([
        $statusId,
        $version
    ]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    if (!$row) {

        return null;

    }

    if ($row['mime_type'] !== 'image/jpeg'
        || (int)$row['image_size'] < 1
        || (int)$row['image_size'] > PJMC_VT_MAX_OUTPUT
        || (int)$row['image_width'] < 1
        || (int)$row['image_width'] > PJMC_VT_MAX_EDGE
        || (int)$row['image_height'] < 1
        || (int)$row['image_height'] > PJMC_VT_MAX_EDGE) {

        throw new RuntimeException(
            'Stored thumbnail metadata is invalid.'
        );
    }

    if ($withImage) {

        if (!is_string($row['image_data'])
            || strlen($row['image_data']) !== (int)$row['image_size']) {

            throw new RuntimeException(
                'Stored thumbnail is invalid.'
            );
        }

        [$w, $h] = pjmcVideoThumbnailDimensions(
            $row['image_data'],
            PJMC_VT_MAX_OUTPUT,
            PJMC_VT_MAX_EDGE
        );

        if ($w !== (int)$row['image_width']
            || $h !== (int)$row['image_height']) {

            throw new RuntimeException(
                'Stored thumbnail dimensions mismatch.'
            );
        }
    }

    return $row;
}


/* =====================================================
   GET THUMBNAIL METADATA WITHOUT IMAGE DATA
   ===================================================== */

function pjmcVideoThumbnailMetadata(
    PDO $conn,
    int $statusId,
    string $version
): ?array {

    return pjmcVideoThumbnailLoad(
        $conn,
        $statusId,
        $version,
        false
    );
}


/* =====================================================
   READ PRIVATE THUMBNAIL IMAGE
   ===================================================== */

function pjmcVideoThumbnailRead(
    PDO $conn,
    int $statusId,
    string $version
): ?array {

    return pjmcVideoThumbnailLoad(
        $conn,
        $statusId,
        $version,
        true
    );
}


/* =====================================================
   REMOVE VIDEO THUMBNAIL

   Call BEFORE clearing or replacing the media version
   or soft-deleting the draft.
   ===================================================== */

function pjmcVideoThumbnailRemove(
    PDO $conn,
    int $statusId,
    string $version
): void {

    pjmcVideoThumbnailLock(
        $conn,
        $statusId,
        $version
    );

    $stmt = $conn->prepare("

        DELETE FROM pjmc_status_video_thumbnails

        WHERE status_id = ?

        AND media_version = ?

    ");

    $stmt->execute([
        $statusId,
        $version
    ]);
}