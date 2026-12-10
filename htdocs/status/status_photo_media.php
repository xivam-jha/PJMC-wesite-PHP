<?php

declare(strict_types=1);

/*
 * PJMC Native Status System
 * Part 18G.2A
 * Private Photo Media Engine
 */

if (!defined('PJMC_STATUS_PHOTO_INTERNAL')) {
    http_response_code(403);
    exit;
}

const PJMC_PHOTO_MAX_INPUT = 5 * 1024 * 1024;

const PJMC_PHOTO_MAX_OUTPUT = 300 * 1024;

const PJMC_PHOTO_MAX_PIXELS = 8000000;

const PJMC_PHOTO_MAX_EDGE = 1280;


/* =====================================================
   CHECK IMAGE PROCESSING SUPPORT
   ===================================================== */

function pjmcPhotoCheckEngine(): void
{
    $functions = [
        'imagecreatefromstring',
        'imagecreatetruecolor',
        'imagecopyresampled',
        'imagejpeg',
        'imagecolorallocate',
        'imagefill',
        'imagedestroy',
        'imagesx',
        'imagesy'
    ];

    foreach ($functions as $function) {

        if (!function_exists($function)) {

            throw new RuntimeException(
                'Image processing is unavailable.'
            );

        }

    }
}


/* =====================================================
   VALIDATE UPLOAD
   ===================================================== */

function pjmcPhotoValidate(array $file): ?array
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;

    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($error !== UPLOAD_ERR_OK) {

        throw new DomainException(
            'Photo upload failed.'
        );

    }

    $path = $file['tmp_name'] ?? '';

    if (
        !is_string($path)
        || $path === ''
        || !is_uploaded_file($path)
    ) {

        throw new DomainException(
            'Invalid uploaded photo.'
        );

    }

    $size = filesize($path);

    if (
        $size === false
        || $size <= 0
        || $size > PJMC_PHOTO_MAX_INPUT
    ) {

        throw new DomainException(
            'Photo must be 5 MB or smaller.'
        );

    }

    $info = @getimagesize($path);

    if (!is_array($info)) {

        throw new DomainException(
            'Invalid image format.'
        );

    }

    $allowed = [
        'image/jpeg',
        'image/png',
        'image/webp'
    ];

    $mime = (string)($info['mime'] ?? '');

    if (!in_array($mime, $allowed, true)) {

        throw new DomainException(
            'Only JPG, PNG and WEBP are supported.'
        );

    }

    $width = (int)($info[0] ?? 0);

    $height = (int)($info[1] ?? 0);

    if (
        $width <= 0
        || $height <= 0
        || $width > 10000
        || $height > 10000
        || $width * $height > PJMC_PHOTO_MAX_PIXELS
    ) {

        throw new DomainException(
            'Photo resolution is too large.'
        );

    }

    return [
        'path' => $path,
        'mime' => $mime,
        'width' => $width,
        'height' => $height,
        'size' => $size
    ];
}


/* =====================================================
   FIX CAMERA PHOTO ORIENTATION
   ===================================================== */

function pjmcPhotoOrientation(
    $image,
    string $path,
    string $mime
) {

    if (
        $mime !== 'image/jpeg'
        || !function_exists('exif_read_data')
        || !function_exists('imagerotate')
        || !function_exists('imageflip')
    ) {

        return $image;

    }

    $exif = @exif_read_data($path);

    $orientation = is_array($exif)

        ? (int)($exif['Orientation'] ?? 1)

        : 1;

    $angle = 0;

    switch ($orientation) {

        case 2:

            imageflip(
                $image,
                IMG_FLIP_HORIZONTAL
            );

            break;

        case 3:

            $angle = 180;

            break;

        case 4:

            imageflip(
                $image,
                IMG_FLIP_VERTICAL
            );

            break;

        case 5:

            imageflip(
                $image,
                IMG_FLIP_HORIZONTAL
            );

            $angle = 90;

            break;

        case 6:

            $angle = -90;

            break;

        case 7:

            imageflip(
                $image,
                IMG_FLIP_HORIZONTAL
            );

            $angle = -90;

            break;

        case 8:

            $angle = 90;

            break;
    }

    if ($angle !== 0) {

        $rotated = imagerotate(
            $image,
            $angle,
            0xFFFFFF
        );

        if ($rotated !== false) {

            imagedestroy($image);

            return $rotated;

        }

    }

    return $image;
}


/* =====================================================
   ENCODE JPEG TO MEMORY
   ===================================================== */

function pjmcPhotoEncode(
    $image,
    int $quality
): string {

    ob_start();

    try {

        $success = imagejpeg(
            $image,
            null,
            $quality
        );

        $data = ob_get_contents();

        if (
            !$success
            || !is_string($data)
            || $data === ''
        ) {

            throw new RuntimeException(
                'Image compression failed.'
            );

        }

        return $data;

    } finally {

        ob_end_clean();

    }
}


/* =====================================================
   RESIZE WITHOUT CHANGING ASPECT RATIO
   ===================================================== */

function pjmcPhotoResize(
    $source,
    int $maxEdge
) {

    $width = imagesx($source);

    $height = imagesy($source);

    $ratio = min(
        1,
        $maxEdge / max($width, $height)
    );

    $targetWidth = max(
        1,
        (int)round($width * $ratio)
    );

    $targetHeight = max(
        1,
        (int)round($height * $ratio)
    );

    $output = imagecreatetruecolor(
        $targetWidth,
        $targetHeight
    );

    if ($output === false) {

        throw new RuntimeException(
            'Image resize failed.'
        );

    }

    try {

        /* White background for transparent images. */

        $white = imagecolorallocate(
            $output,
            255,
            255,
            255
        );

        imagefill(
            $output,
            0,
            0,
            $white
        );

        $success = imagecopyresampled(

            $output,

            $source,

            0,

            0,

            0,

            0,

            $targetWidth,

            $targetHeight,

            $width,

            $height
        );

        if (!$success) {

            throw new RuntimeException(
                'Image resizing failed.'
            );

        }

        return $output;

    } catch (Throwable $error) {

        imagedestroy($output);

        throw $error;

    }
}


/* =====================================================
   PROCESS & COMPRESS PHOTO
   ===================================================== */

function pjmcPhotoProcess(
    array $file
): ?array {

    $validated = pjmcPhotoValidate($file);

    if ($validated === null) {
        return null;
    }

    pjmcPhotoCheckEngine();

    $source = null;

    $output = null;

    try {

        $bytes = file_get_contents(

            $validated['path'],

            false,

            null,

            0,

            PJMC_PHOTO_MAX_INPUT + 1
        );

        if (
            $bytes === false
            || strlen($bytes) > PJMC_PHOTO_MAX_INPUT
        ) {

            throw new RuntimeException(
                'Unable to read uploaded photo.'
            );

        }

        $decoded = @imagecreatefromstring(
            $bytes
        );

        unset($bytes);

        if ($decoded === false) {

            throw new DomainException(
                'Unsupported or damaged image.'
            );

        }

        $source = $decoded;

        $source = pjmcPhotoOrientation(

            $source,

            $validated['path'],

            $validated['mime']
        );

        /*
         * Preserve aspect ratio.
         * Reduce dimensions only when required.
         */

        $dimensions = [
            1280,
            1120,
            960,
            800,
            640,
            480
        ];

        $qualities = [
            86,
            80,
            74,
            68,
            60,
            52
        ];

        foreach ($dimensions as $edge) {

            $output = pjmcPhotoResize(
                $source,
                $edge
            );

            foreach ($qualities as $quality) {

                $jpeg = pjmcPhotoEncode(
                    $output,
                    $quality
                );

                $size = strlen($jpeg);

                if ($size <= PJMC_PHOTO_MAX_OUTPUT) {

                    return [

                        'data' => $jpeg,

                        'mediaVersion' =>
                            bin2hex(random_bytes(16)),

                        'mime' => 'image/jpeg',

                        'width' => imagesx($output),

                        'height' => imagesy($output),

                        'size' => $size

                    ];

                }

                unset($jpeg);

            }

            imagedestroy($output);

            $output = null;

        }

        throw new DomainException(
            'Unable to compress this photo.'
        );

    } finally {

        if ($output !== null) {
            imagedestroy($output);
        }

        if ($source !== null) {
            imagedestroy($source);
        }

    }
}


/* =====================================================
   SAVE PRIVATE PHOTO

   Called inside the status draft transaction.
   ===================================================== */

function pjmcPhotoSave(

    PDO $conn,

    int $statusId,

    array $photo

): void {

    if (
        !$conn->inTransaction()
        || $statusId <= 0
    ) {

        throw new RuntimeException(
            'Photo save requires a status transaction.'
        );

    }

    $data = $photo['data'] ?? null;

    if (
        !is_string($data)
        || $data === ''
        || strlen($data) > PJMC_PHOTO_MAX_OUTPUT
    ) {

        throw new DomainException(
            'Invalid compressed photo.'
        );

    }

    $version = $photo['mediaVersion'] ?? '';

    if (
        !is_string($version)
        || !preg_match('/\A[a-f0-9]{32}\z/', $version)
    ) {

        throw new DomainException(
            'Invalid media version.'
        );

    }

    $info = @getimagesizefromstring($data);

    if (
        !is_array($info)
        || ($info['mime'] ?? '') !== 'image/jpeg'
        || (int)$info[0] !== (int)$photo['width']
        || (int)$info[1] !== (int)$photo['height']
        || strlen($data) !== (int)$photo['size']
    ) {

        throw new DomainException(
            'Invalid photo metadata.'
        );

    }

    /* Verify parent record is an editable photo draft. */

    $check = $conn->prepare("

        SELECT id

        FROM pjmc_status_items

        WHERE id = ?

        AND status_type = 'photo'

        AND publish_state = 'draft'

        AND deleted_at IS NULL

        LIMIT 1

        FOR UPDATE

    ");

    $check->execute([$statusId]);

    $exists = $check->fetchColumn();

    $check->closeCursor();

    if ($exists === false) {

        throw new DomainException(
            'Photo draft is unavailable.'
        );

    }

    $stmt = $conn->prepare("

        INSERT INTO pjmc_status_photo_media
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
            :status_id,

            :media_version,

            :image_data,

            :mime_type,

            :image_width,

            :image_height,

            :image_size,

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

    $stmt->bindValue(
        ':status_id',
        $statusId,
        PDO::PARAM_INT
    );

    $stmt->bindValue(
        ':media_version',
        $version,
        PDO::PARAM_STR
    );

    $stmt->bindValue(
        ':image_data',
        $data,
        PDO::PARAM_LOB
    );

    $stmt->bindValue(
        ':mime_type',
        'image/jpeg',
        PDO::PARAM_STR
    );

    $stmt->bindValue(
        ':image_width',
        (int)$photo['width'],
        PDO::PARAM_INT
    );

    $stmt->bindValue(
        ':image_height',
        (int)$photo['height'],
        PDO::PARAM_INT
    );

    $stmt->bindValue(
        ':image_size',
        strlen($data),
        PDO::PARAM_INT
    );

    $stmt->execute();


    /* Update existing status media metadata. */

    $update = $conn->prepare("

        UPDATE pjmc_status_items

        SET

            media_url = NULL,

            thumbnail_url = NULL,

            media_storage_key = ?,

            media_mime = 'image/jpeg',

            media_size = ?,

            media_version = ?,

            revision = revision + 1,

            content_version = content_version + 1,

            updated_at = UTC_TIMESTAMP()

        WHERE id = ?

    ");

    $update->execute([

        'photo/' . $statusId . '/' . $version,

        strlen($data),

        $version,

        $statusId

    ]);

}


/* =====================================================
   LOAD PHOTO METADATA

   Avoid loading image bytes in lists.
   ===================================================== */

function pjmcPhotoMetadata(

    PDO $conn,

    int $statusId

): ?array {

    $stmt = $conn->prepare("

        SELECT

            status_id,

            media_version,

            mime_type,

            image_width,

            image_height,

            image_size,

            updated_at

        FROM pjmc_status_photo_media

        WHERE status_id = ?

        LIMIT 1

    ");

    $stmt->execute([$statusId]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    return is_array($row)
        ? $row
        : null;
}


/* =====================================================
   LOAD PRIVATE PHOTO BYTES

   Caller must verify authorization.
   ===================================================== */

function pjmcPhotoRead(

    PDO $conn,

    int $statusId,

    string $version

): ?array {

    $stmt = $conn->prepare("

        SELECT

            p.image_data,

            p.mime_type,

            p.image_size,

            p.media_version

        FROM pjmc_status_photo_media p

        INNER JOIN pjmc_status_items i

            ON i.id = p.status_id

        WHERE p.status_id = ?

        AND p.media_version = ?

        AND i.media_version = p.media_version

        AND i.status_type = 'photo'

        AND i.deleted_at IS NULL

        LIMIT 1

    ");

    $stmt->execute([

        $statusId,

        $version

    ]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    if (!is_array($row)) {
        return null;
    }

    if (is_resource($row['image_data'])) {

        $row['image_data'] = stream_get_contents(
            $row['image_data']
        );

    }

    if (
        !is_string($row['image_data'])
        || strlen($row['image_data'])
            !== (int)$row['image_size']
    ) {

        throw new RuntimeException(
            'Stored photo is damaged.'
        );

    }

    return $row;
}


/* =====================================================
   REMOVE UNPUBLISHED DRAFT PHOTO
   ===================================================== */

function pjmcPhotoRemove(

    PDO $conn,

    int $statusId

): void {

    if (!$conn->inTransaction()) {

        throw new RuntimeException(
            'Photo removal requires a transaction.'
        );

    }

    $check = $conn->prepare("

        SELECT id

        FROM pjmc_status_items

        WHERE id = ?

        AND status_type = 'photo'

        AND publish_state = 'draft'

        AND deleted_at IS NULL

        LIMIT 1

        FOR UPDATE

    ");

    $check->execute([$statusId]);

    $exists = $check->fetchColumn();

    $check->closeCursor();

    if ($exists === false) {

        throw new DomainException(
            'Photo draft is unavailable.'
        );

    }

    /*
     * Never remove previously published media
     * using the draft-only media engine.
     */

    $queue = $conn->prepare("

        SELECT COUNT(*)

        FROM pjmc_status_sync_queue

        WHERE entity_type = 'item'

        AND entity_key = ?

    ");

    $queue->execute([(string)$statusId]);

    $previouslySynced =
        (int)$queue->fetchColumn() > 0;

    $queue->closeCursor();

    if ($previouslySynced) {

        throw new DomainException(
            'Published photo requires synchronized removal.'
        );

    }

    $stmt = $conn->prepare("

        DELETE FROM pjmc_status_photo_media

        WHERE status_id = ?

    ");

    $stmt->execute([$statusId]);

    $update = $conn->prepare("

        UPDATE pjmc_status_items

        SET

            media_url = NULL,

            media_storage_key = NULL,

            thumbnail_url = NULL,

            media_mime = NULL,

            media_size = 0,

            media_version = NULL,

            revision = revision + 1,

            content_version = content_version + 1,

            updated_at = UTC_TIMESTAMP()

        WHERE id = ?

    ");

    $update->execute([$statusId]);

}


/* =====================================================
   FORMAT PHOTO SIZE
   ===================================================== */

function pjmcPhotoFormatSize(int $bytes): string
{
    if ($bytes >= 1024 * 1024) {

        return number_format(
            $bytes / (1024 * 1024),
            2
        ) . ' MB';

    }

    if ($bytes >= 1024) {

        return number_format(
            $bytes / 1024,
            1
        ) . ' KB';

    }

    return $bytes . ' B';
}