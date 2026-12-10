<?php

declare(strict_types=1);

/*
 * PJMC Native Status System
 * Part 18F.2A
 * Circle Cover Media Engine
 */

if (!defined('PJMC_STATUS_MEDIA_INTERNAL')) {

    http_response_code(403);

    exit;

}


/* =====================================================
   MEDIA CONFIGURATION
   ===================================================== */

const PJMC_COVER_SIZE = 512;

const PJMC_COVER_QUALITY = 88;

const PJMC_COVER_MAX_BYTES = 5 * 1024 * 1024;

const PJMC_COVER_MAX_PIXELS = 12000000;

const PJMC_COVER_BASE_URL =
    'https://shivamonline.gt.tc/uploads/status/covers/';


/* =====================================================
   MEDIA STORAGE DIRECTORY
   ===================================================== */

function pjmcCoverDirectory(): string
{
    return dirname(__DIR__, 2)
        . '/uploads/status/covers/';

}


/* =====================================================
   CHECK IMAGE ENGINE
   ===================================================== */

function pjmcCoverCheckEngine(): void
{
    $requiredFunctions = [

        'imagecreatefromstring',

        'imagecreatetruecolor',

        'imagecopyresampled',

        'imagejpeg',

        'imagecolorallocate',

        'imagefill',

        'imagedestroy'

    ];

    foreach ($requiredFunctions as $function) {

        if (!function_exists($function)) {

            throw new RuntimeException(

                'Image processing is unavailable on this server.'

            );

        }

    }

}


/* =====================================================
   CREATE MEDIA DIRECTORY
   ===================================================== */

function pjmcCoverPrepareDirectory(): string
{
    $directory = pjmcCoverDirectory();

    if (

        !is_dir($directory)

        && !mkdir($directory, 0755, true)

        && !is_dir($directory)

    ) {

        throw new RuntimeException(

            'Cover storage directory unavailable.'

        );

    }

    if (!is_writable($directory)) {

        throw new RuntimeException(

            'Cover storage is not writable.'

        );

    }

    return $directory;
}


/* =====================================================
   VALIDATE UPLOADED IMAGE
   ===================================================== */

function pjmcCoverValidate(
    array $file
): ?array {

    $error = (int)(

        $file['error']

        ?? UPLOAD_ERR_NO_FILE

    );

    if ($error === UPLOAD_ERR_NO_FILE) {

        return null;

    }

    if ($error !== UPLOAD_ERR_OK) {

        throw new DomainException(

            'Cover photo upload failed.'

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

        || $size > PJMC_COVER_MAX_BYTES

    ) {

        throw new DomainException(

            'Cover photo must be smaller than 5 MB.'

        );

    }


    /* Detect actual image format. */

    $info = @getimagesize($path);

    if (!is_array($info)) {

        throw new DomainException(

            'Invalid image file.'

        );

    }

    $mime = (string)(

        $info['mime'] ?? ''

    );

    $allowed = [

        'image/jpeg',

        'image/png',

        'image/webp'

    ];

    if (!in_array(

        $mime,

        $allowed,

        true

    )) {

        throw new DomainException(

            'Only JPG, PNG and WEBP photos are allowed.'

        );

    }


    /* Prevent excessively large image decoding. */

    $width = (int)($info[0] ?? 0);

    $height = (int)($info[1] ?? 0);

    if (

        $width <= 0

        || $height <= 0

        || $width > 10000

        || $height > 10000

        || $width * $height > PJMC_COVER_MAX_PIXELS

    ) {

        throw new DomainException(

            'Image resolution is too large.'

        );

    }

    return [

        'path' => $path,

        'mime' => $mime,

        'width' => $width,

        'height' => $height,

        'size' => (int)$size

    ];

}


/* =====================================================
   DECODE IMAGE
   ===================================================== */

function pjmcCoverDecode(
    string $path
) {

    $bytes = file_get_contents(

        $path,

        false,

        null,

        0,

        PJMC_COVER_MAX_BYTES + 1

    );

    if (

        $bytes === false

        || strlen($bytes) > PJMC_COVER_MAX_BYTES

    ) {

        throw new RuntimeException(

            'Unable to read cover photo.'

        );

    }

    $image = @imagecreatefromstring(

        $bytes

    );

    unset($bytes);

    if ($image === false) {

        throw new DomainException(

            'Unable to process this image.'

        );

    }

    return $image;

}


/* =====================================================
   DEFAULT SQUARE CROP
   ===================================================== */

function pjmcCoverDefaultCrop(

    int $width,

    int $height

): array {

    $size = min(

        $width,

        $height

    );

    return [

        'x' => (int)(

            ($width - $size) / 2

        ),

        'y' => (int)(

            ($height - $size) / 2

        ),

        'size' => $size

    ];

}


/* =====================================================
   VALIDATE CUSTOM CROP
   ===================================================== */

function pjmcCoverValidateCrop(

    int $width,

    int $height,

    ?array $crop

): array {

    if ($crop === null) {

        return pjmcCoverDefaultCrop(

            $width,

            $height

        );

    }

    $x = filter_var(

        $crop['x'] ?? null,

        FILTER_VALIDATE_INT

    );

    $y = filter_var(

        $crop['y'] ?? null,

        FILTER_VALIDATE_INT

    );

    $size = filter_var(

        $crop['size'] ?? null,

        FILTER_VALIDATE_INT

    );

    if (

        $x === false

        || $y === false

        || $size === false

        || $x < 0

        || $y < 0

        || $x > $width

        || $y > $height

        || $size <= 0

        || $size > $width - $x

        || $size > $height - $y

    ) {

        throw new DomainException(

            'Invalid cover crop.'

        );

    }

    return [

        'x' => (int)$x,

        'y' => (int)$y,

        'size' => (int)$size

    ];

}


/* =====================================================
   GENERATE OPTIMIZED COVER IMAGE
   ===================================================== */

function pjmcCoverRender(

    $source,

    array $crop

) {

    $output = imagecreatetruecolor(

        PJMC_COVER_SIZE,

        PJMC_COVER_SIZE

    );

    if ($output === false) {

        throw new RuntimeException(

            'Unable to create cover image.'

        );

    }

    try {

        /*
         * Transparent PNG images receive
         * a clean white background.
         */

        $background = imagecolorallocate(

            $output,

            255,

            255,

            255

        );

        imagefill(

            $output,

            0,

            0,

            $background

        );

        $success = imagecopyresampled(

            $output,

            $source,

            0,

            0,

            $crop['x'],

            $crop['y'],

            PJMC_COVER_SIZE,

            PJMC_COVER_SIZE,

            $crop['size'],

            $crop['size']

        );

        if (!$success) {

            throw new RuntimeException(

                'Cover image resizing failed.'

            );

        }

        return $output;

    } catch (Throwable $error) {

        imagedestroy($output);

        throw $error;

    }

}


/* =====================================================
   SAVE NEW COVER PHOTO
   ===================================================== */

function pjmcCoverUpload(

    array $file,

    ?array $crop = null

): ?array {

    $validated = pjmcCoverValidate(

        $file

    );

    if ($validated === null) {

        return null;

    }

    pjmcCoverCheckEngine();

    $directory = pjmcCoverPrepareDirectory();

    $source = null;

    $output = null;

    $temporaryPath = null;

    try {

        /* Decode actual image content. */

        $source = pjmcCoverDecode(

            $validated['path']

        );

        $width = imagesx($source);

        $height = imagesy($source);


        /* Calculate safe crop region. */

        $cropArea = pjmcCoverValidateCrop(

            $width,

            $height,

            $crop

        );


        /* Resize to optimized dimensions. */

        $output = pjmcCoverRender(

            $source,

            $cropArea

        );


        /* Unique filename. */

        $filename =

            'cover_'

            . bin2hex(random_bytes(16))

            . '.jpg';


        $finalPath =

            $directory

            . $filename;


        $temporaryPath = tempnam(

            $directory,

            'pjmc_tmp_'

        );

        if ($temporaryPath === false) {

            $temporaryPath = null;

            throw new RuntimeException(

                'Unable to prepare cover storage.'

            );

        }


        /* Re-encode image as a clean JPEG. */

        if (!imagejpeg(

            $output,

            $temporaryPath,

            PJMC_COVER_QUALITY

        )) {

            throw new RuntimeException(

                'Unable to save optimized cover.'

            );

        }

        clearstatcache(

            true,

            $temporaryPath

        );

        $size = filesize(

            $temporaryPath

        );

        if ($size === false || $size <= 0) {

            throw new RuntimeException(

                'Generated cover photo is invalid.'

            );

        }


        /* Finalize image file. */

        if (!rename(

            $temporaryPath,

            $finalPath

        )) {

            throw new RuntimeException(

                'Unable to finalize cover photo.'

            );

        }

        $temporaryPath = null;

        @chmod(

            $finalPath,

            0644

        );


        /* Return media information. */

        return [

            'filename' => $filename,

            'url' =>

                PJMC_COVER_BASE_URL

                . $filename,

            'storage_key' =>

                'status/covers/'

                . $filename,

            'mime' => 'image/jpeg',

            'width' => PJMC_COVER_SIZE,

            'height' => PJMC_COVER_SIZE,

            'size' => (int)$size

        ];

    } finally {

        if ($source !== null) {

            imagedestroy($source);

        }

        if ($output !== null) {

            imagedestroy($output);

        }

        if (

            is_string($temporaryPath)

            && is_file($temporaryPath)

        ) {

            @unlink($temporaryPath);

        }

    }

}


/* =====================================================
   VALIDATE MANAGED STORAGE KEY
   ===================================================== */

function pjmcCoverManagedFilename(

    ?string $storageKey

): ?string {

    if (

        $storageKey === null

        || $storageKey === ''

    ) {

        return null;

    }

    if (!preg_match(

        '#\Astatus/covers/(cover_[a-f0-9]{32}\.jpg)\z#',

        $storageKey,

        $matches

    )) {

        return null;

    }

    return $matches[1];

}


/* =====================================================
   DISCARD UNCOMMITTED NEW UPLOAD

   Use only for a newly generated cover that
   was never committed to the database.
   ===================================================== */

function pjmcCoverDiscardNew(

    PDO $conn,

    ?string $storageKey

): bool {

    if ($conn->inTransaction()) {

        return false;

    }

    $filename = pjmcCoverManagedFilename(

        $storageKey

    );

    if ($filename === null) {

        return false;

    }

    try {

        /* Verify that no circle references this file. */

        $stmt = $conn->prepare("

            SELECT COUNT(*)

            FROM pjmc_status_groups

            WHERE cover_storage_key = ?

            OR cover_url = ?

        ");

        $stmt->execute([

            $storageKey,

            PJMC_COVER_BASE_URL . $filename

        ]);

        $references = (int)$stmt->fetchColumn();

        $stmt->closeCursor();

        if ($references > 0) {

            return false;

        }

        $path =

            pjmcCoverDirectory()

            . $filename;

        if (!is_file($path)) {

            return true;

        }

        return @unlink($path);

    } catch (Throwable $error) {

        error_log(

            'PJMC Status: Cover cleanup unconfirmed.'

        );

        return false;

    }

}


/* =====================================================
   FORMAT MEDIA SIZE
   ===================================================== */

function pjmcCoverFormatSize(

    int $bytes

): string {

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