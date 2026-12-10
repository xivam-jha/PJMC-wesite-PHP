<?php

declare(strict_types=1);

/*
 * PJMC Native Status System
 * Part 18G.S4 — Supabase upload controller
 * Secure Supabase Video Upload Controller + MP4 Metadata Verification
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');


/* =====================================================
   JSON RESPONSE
   ===================================================== */

function pvuResponse(
    array $data,
    int $status = 200
): void {

    http_response_code($status);

    echo json_encode(

        $data,

        JSON_UNESCAPED_UNICODE

        | JSON_UNESCAPED_SLASHES

        | JSON_INVALID_UTF8_SUBSTITUTE

    );

    exit;
}


/* =====================================================
   REQUEST METHOD
   ===================================================== */

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {

    header('Allow: POST');

    pvuResponse([

        'success' => false,

        'message' => 'Method not allowed.'

    ], 405);
}


/* =====================================================
   ADMIN AUTHENTICATION
   ===================================================== */

$adminId = filter_var(

    $_SESSION['admin_id'] ?? null,

    FILTER_VALIDATE_INT,

    [
        'options' => [
            'min_range' => 1
        ]
    ]

);

if ($adminId === false) {

    pvuResponse([

        'success' => false,

        'message' => 'Admin authentication required.'

    ], 401);
}


/* =====================================================
   CSRF VERIFICATION

   Uses the existing Status Editor token.
   ===================================================== */

$expectedToken =

    $_SESSION['pjmc_status_editor_csrf']

    ?? '';

$submittedToken =

    $_POST['csrf_token']

    ?? '';

if (

    !is_string($expectedToken)

    || $expectedToken === ''

    || !is_string($submittedToken)

    || !hash_equals(
        $expectedToken,
        $submittedToken
    )

) {

    pvuResponse([

        'success' => false,

        'message' => 'Invalid security token.'

    ], 403);
}


/* Release session lock during storage requests. */

session_write_close();


/* =====================================================
   LOAD REQUIRED FILES
   ===================================================== */

try {

    require_once __DIR__ . '/../../config.php';

    if (!defined('PJMC_STATUS_VIDEO_INTERNAL')) {

        define(
            'PJMC_STATUS_VIDEO_INTERNAL',
            true
        );
    }

    require_once __DIR__
        . '/status_video_storage.php';

    require_once __DIR__
        . '/status_video_verify.php';

    if (!function_exists('pjmcVideoSupabaseRequest')
        || PJMC_VIDEO_UPLOAD_TTL !== 7200) {
        throw new RuntimeException('Install the Supabase storage engine first.');
    }

    $conn->setAttribute(

        PDO::ATTR_ERRMODE,

        PDO::ERRMODE_EXCEPTION

    );

} catch (Throwable $error) {

    error_log(
        'PJMC Video: Controller initialization failed.'
    );

    pvuResponse([

        'success' => false,

        'message' => 'Video service unavailable.'

    ], 503);
}


/* =====================================================
   UPLOAD LIMITS
   ===================================================== */

const PVU_MAX_OPEN_UPLOADS = 5;

const PVU_MAX_DAILY_UPLOADS = 30;

// Renew only while a pending session is within its original 24-hour window.
const PVU_MAX_SESSION_AGE = 86400;


/* =====================================================
   GENERATE UUID
   ===================================================== */

function pvuUuid(): string
{
    $bytes = random_bytes(16);

    $bytes[6] = chr(

        (ord($bytes[6]) & 0x0f) | 0x40

    );

    $bytes[8] = chr(

        (ord($bytes[8]) & 0x3f) | 0x80

    );

    return vsprintf(

        '%s%s-%s-%s-%s-%s%s%s',

        str_split(
            bin2hex($bytes),
            4
        )

    );
}


/* =====================================================
   VALIDATE UPLOAD ID
   ===================================================== */

function pvuUploadId($value): string
{
    if (

        !is_string($value)

        || !preg_match(

            '/\A[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}\z/',

            $value

        )

    ) {

        throw new DomainException(
            'Invalid upload identity.'
        );
    }

    return $value;
}


/* =====================================================
   VALIDATE ORIGINAL FILE NAME
   ===================================================== */

function pvuFileName($value): string
{
    if (!is_string($value)) {

        return 'video.mp4';
    }

    $value = str_replace(

        '\\',

        '/',

        $value

    );

    $value = basename($value);

    $value = trim($value);

    if (

        $value === ''

        || strlen($value) > 255

        || !preg_match('//u', $value)

        || preg_match(
            '/[\x00-\x1F\x7F]/u',
            $value
        )

    ) {

        return 'video.mp4';
    }

    return $value;
}


/* =====================================================
   LOAD ADMIN OWNED UPLOAD
   ===================================================== */

function pvuLoad(

    PDO $conn,

    string $uploadId,

    int $adminId,

    bool $lock = false

): array {

    $sql = "

        SELECT *

        FROM pjmc_status_video_uploads

        WHERE upload_id = ?

        AND admin_id = ?

        AND storage_provider = 'supabase'

        LIMIT 1

    ";

    if ($lock) {

        $sql .= ' FOR UPDATE';
    }

    $stmt = $conn->prepare($sql);

    $stmt->execute([

        $uploadId,

        $adminId

    ]);

    $row = $stmt->fetch(
        PDO::FETCH_ASSOC
    );

    $stmt->closeCursor();

    if (!is_array($row)) {

        throw new DomainException(
            'Video upload not found.'
        );
    }

    return $row;
}


/* =====================================================
   VERIFY ADMIN ACCOUNT
   ===================================================== */

function pvuVerifyAdmin(

    PDO $conn,

    int $adminId,

    bool $lock = false

): void {

    $sql = "

        SELECT id

        FROM admins

        WHERE id = ?

        LIMIT 1

    ";

    if ($lock) {

        $sql .= ' FOR UPDATE';
    }

    $stmt = $conn->prepare($sql);

    $stmt->execute([$adminId]);

    $exists = $stmt->fetchColumn();

    $stmt->closeCursor();

    if ($exists === false) {

        throw new DomainException(
            'Admin account unavailable.'
        );
    }
}


/* =====================================================
   EXPIRE UNUSED UPLOADS

   Does not delete remote objects.

   Pending uploads receive an additional grace period.
   Unattached uploaded videos are retained for 24 hours.
   ===================================================== */

function pvuExpireUnused(

    PDO $conn,

    int $adminId

): void {

    $stmt = $conn->prepare("

        UPDATE pjmc_status_video_uploads

        SET

            upload_state = 'expired',

            cleanup_after = GREATEST(

                DATE_ADD(

                    upload_expires_at,

                    INTERVAL 1 HOUR

                ),

                DATE_ADD(

                    UTC_TIMESTAMP(),

                    INTERVAL 1 HOUR

                )

            ),

            updated_at = UTC_TIMESTAMP()

        WHERE admin_id = ?

        AND storage_provider = 'supabase'

        AND status_id IS NULL

        AND (

            (

                upload_state = 'pending'

                AND DATE_ADD(

                    upload_expires_at,

                    INTERVAL 1 HOUR

                ) <= UTC_TIMESTAMP()

            )

            OR

            (

                upload_state IN (

                    'uploaded',

                    'verified'

                )

                AND DATE_ADD(

                    COALESCE(

                        verified_at,

                        uploaded_at,

                        created_at

                    ),

                    INTERVAL 24 HOUR

                ) <= UTC_TIMESTAMP()

            )

        )

    ");

    $stmt->execute([$adminId]);
}


/* =====================================================
   CHECK ADMIN UPLOAD LIMITS
   ===================================================== */

function pvuCheckLimits(

    PDO $conn,

    int $adminId

): void {

    $stmt = $conn->prepare("

        SELECT COUNT(*)

        FROM pjmc_status_video_uploads

        WHERE admin_id = ?

        AND storage_provider = 'supabase'

        AND upload_state IN (

            'pending',

            'uploaded',

            'verified'

        )

        AND status_id IS NULL

    ");

    $stmt->execute([$adminId]);

    $open = (int)$stmt->fetchColumn();

    $stmt->closeCursor();

    if ($open >= PVU_MAX_OPEN_UPLOADS) {

        throw new DomainException(

            'Too many unfinished uploads. '

            . 'Cancel or complete an existing upload.'

        );
    }


    /* Rolling 24-hour upload limit. */

    $stmt = $conn->prepare("

        SELECT COUNT(*)

        FROM pjmc_status_video_uploads

        WHERE admin_id = ?

        AND storage_provider = 'supabase'

        AND created_at >= DATE_SUB(

            UTC_TIMESTAMP(),

            INTERVAL 24 HOUR

        )

    ");

    $stmt->execute([$adminId]);

    $daily = (int)$stmt->fetchColumn();

    $stmt->closeCursor();

    if ($daily >= PVU_MAX_DAILY_UPLOADS) {

        throw new DomainException(
            'Video upload limit reached.'
        );
    }
}


/* =====================================================
   SAFE UPLOAD RESPONSE

   Does not expose Supabase credentials.
   ===================================================== */

function pvuPublicData(array $row): array
{
    return [

        'storage_provider' => 'supabase',

        'upload_id' =>

            (string)$row['upload_id'],

        'status_id' =>

            $row['status_id'] === null

                ? null

                : (int)$row['status_id'],

        'media_version' =>

            (string)$row['media_version'],

        'original_name' =>

            (string)($row['original_name'] ?? ''),

        'mime' =>

            (string)$row['mime_type'],

        'expected_size' =>

            (int)$row['expected_size'],

        'actual_size' =>

            $row['actual_size'] === null

                ? null

                : (int)$row['actual_size'],

        'duration_ms' =>

            (int)$row['duration_ms'],

        'verified_duration_ms' =>

            $row['verified_duration_ms'] === null

                ? null

                : (int)$row['verified_duration_ms'],

        // Verification here means bounded MP4 metadata inspection, not decoding.
        'metadata_verified' =>
            in_array($row['upload_state'], ['verified', 'attached'], true)
            && $row['verified_at'] !== null
            && (int)$row['verified_duration_ms'] >= 1
            && (int)$row['verified_duration_ms'] <= PJMC_VIDEO_MAX_DURATION_MS,

        'state' =>

            (string)$row['upload_state'],

        'upload_expires_at' =>

            (string)$row['upload_expires_at']

            . ' UTC',

        'uploaded_at' =>

            $row['uploaded_at'] === null

                ? null

                : $row['uploaded_at'] . ' UTC',

        'size_label' =>

            pjmcVideoFormatSize(

                (int)(

                    $row['actual_size']

                    ?? $row['expected_size']

                )

            ),

        'duration_label' =>

            pjmcVideoFormatDuration(

                (int)(

                    $row['verified_duration_ms']

                    ?? $row['duration_ms']

                )

            )

    ];
}


/* =====================================================
   PREPARE NEW VIDEO UPLOAD
   ===================================================== */

function pvuPrepare(

    PDO $conn,

    int $adminId,

    array $input

): array {

    $metadata = pjmcVideoValidateMetadata(

        $input

    );

    $originalName = pvuFileName(

        $input['original_name'] ?? ''

    );

    try {

        $conn->beginTransaction();


        /*
         * Serialize upload creation for this admin.
         */

        pvuVerifyAdmin(

            $conn,

            $adminId,

            true

        );

        pvuCheckLimits(

            $conn,

            $adminId

        );


        /* Generate temporary direct upload URL. */

        $prepared = pjmcVideoPrepareUpload(

            $metadata

        );

        $uploadId = pvuUuid();

        $expiresAt = gmdate(

            'Y-m-d H:i:s',

            (int)$prepared['expires_at']

        );


        /* Persist upload before returning URL. */

        $stmt = $conn->prepare("

            INSERT INTO pjmc_status_video_uploads
            (
                upload_id,

                admin_id,

                storage_key,

                storage_provider,

                media_version,

                original_name,

                mime_type,

                expected_size,

                duration_ms,

                upload_state,

                upload_expires_at,

                created_at,

                updated_at
            )

            VALUES
            (
                ?,

                ?,

                ?,

                'supabase',

                ?,

                ?,

                ?,

                ?,

                ?,

                'pending',

                ?,

                UTC_TIMESTAMP(),

                UTC_TIMESTAMP()
            )

        ");

        $stmt->execute([

            $uploadId,

            $adminId,

            $prepared['storage_key'],

            $prepared['media_version'],

            $originalName,

            $prepared['mime'],

            $prepared['size'],

            $prepared['duration_ms'],

            $expiresAt

        ]);

        $row = pvuLoad(

            $conn,

            $uploadId,

            $adminId

        );

        $conn->commit();

        return [

            'success' => true,

            'upload' => pvuPublicData($row),

            'upload_url' =>

                $prepared['upload_url'],

            'upload_method' =>

                $prepared['upload_method'],

            'upload_headers' =>

                $prepared['upload_headers'],

            'expires_at' =>

                (int)$prepared['expires_at']

        ];

    } catch (Throwable $error) {

        if ($conn->inTransaction()) {

            $conn->rollBack();

        }

        throw $error;
    }
}


/* =====================================================
   VERIFY COMPLETED UPLOAD

   Read Supabase outside a transaction; compare the row again
   under lock before saving results.  The verified state
   represents metadata inspection only, not full decoding.
   ===================================================== */

function pvuMetadataVerified(array $row): bool
{
    return in_array($row['upload_state'], ['verified', 'attached'], true)
        && $row['verified_at'] !== null
        && (int)$row['verified_duration_ms'] >= 1
        && (int)$row['verified_duration_ms'] <= PJMC_VIDEO_MAX_DURATION_MS;
}

function pvuSameUpload(array $before, array $after): bool
{
    foreach (['id', 'admin_id', 'upload_id', 'storage_provider', 'storage_key', 'media_version', 'expected_size'] as $field) {
        if ((string)$before[$field] !== (string)$after[$field]) {
            return false;
        }
    }
    return true;
}

function pvuCanInspect(array $row): bool
{
    return $row['status_id'] === null
        && in_array($row['upload_state'], ['pending', 'uploaded', 'verified'], true);
}

/* Mark a permanently rejected object for delayed cleanup.
 * A cancelled, attached or concurrently verified upload must not be changed. */
function pvuRejectMetadata(PDO $conn, int $adminId, string $uploadId, array $snapshot): void
{
    try {
        $conn->beginTransaction();
        $latest = pvuLoad($conn, $uploadId, $adminId, true);
        if (pvuSameUpload($snapshot, $latest)
            && pvuCanInspect($latest)
            && !pvuMetadataVerified($latest)) {
            $stmt = $conn->prepare("UPDATE pjmc_status_video_uploads
                SET upload_state = 'failed',
                    verified_duration_ms = NULL,
                    verified_at = NULL,
                    last_error = 'MP4 metadata validation failed.',
                    cleanup_after = GREATEST(
                        DATE_ADD(upload_expires_at, INTERVAL 1 HOUR),
                        DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 HOUR)
                    ),
                    updated_at = UTC_TIMESTAMP()
                WHERE id = ? AND status_id IS NULL");
            $stmt->execute([(int)$latest['id']]);
        }
        $conn->commit();
    } catch (Throwable $error) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $error;
    }
}

function pvuComplete(
    PDO $conn,
    int $adminId,
    string $uploadId
): array {
    // Do not hold a database lock during multiple Supabase HTTP requests.
    $row = pvuLoad($conn, $uploadId, $adminId);

    if (pvuMetadataVerified($row)) {
        return ['success' => true, 'upload' => pvuPublicData($row)];
    }
    if (!pvuCanInspect($row)) {
        throw new DomainException('This upload is no longer available. Cancel it and choose a new video.');
    }

    $key = (string)$row['storage_key'];
    $size = (int)$row['expected_size'];

    try {
        // This helper checks Supabase size, MIME, ETag and bounded MP4 metadata.
        $media = pjmcVideoInspect($key, $size);
    } catch (DomainException $error) {
        // An incomplete PUT is retryable. Do not mark it permanently failed.
        // This message is the existing storage helper's explicit missing-object error.
        if ($error->getMessage() !== 'Video upload has not completed.') {
            pvuRejectMetadata($conn, $adminId, $uploadId, $row);
        }
        throw $error;
    }
    // Network errors throw RuntimeException and preserve the existing state.

    $duration = $media['duration_ms'] ?? null;
    $etag = $media['etag'] ?? null;
    if (!is_int($duration) || $duration < 1 || $duration > PJMC_VIDEO_MAX_DURATION_MS
        || ($media['size'] ?? null) !== $size
        || ($media['verification'] ?? '') !== 'metadata_only'
        || !is_string($etag) || !preg_match('/\A"[a-fA-F0-9-]{1,128}"\z/', $etag)) {
        throw new RuntimeException('Invalid metadata verification result.');
    }

    try {
        $conn->beginTransaction();
        pvuVerifyAdmin($conn, $adminId);
        $latest = pvuLoad($conn, $uploadId, $adminId, true);
        if (!pvuSameUpload($row, $latest)) {
            throw new DomainException('Upload changed. Refresh and try again.');
        }
        if (pvuMetadataVerified($latest)) {
            $conn->commit();
            return ['success' => true, 'upload' => pvuPublicData($latest)];
        }
        if (!pvuCanInspect($latest)) {
            throw new DomainException('Upload is no longer available.');
        }
        // Legacy uploaded records must still match the object originally observed.
        if (!empty($latest['remote_etag']) && !hash_equals((string)$latest['remote_etag'], $etag)) {
            throw new DomainException('Stored video has changed. Cancel it and upload again.');
        }
        $stmt = $conn->prepare("UPDATE pjmc_status_video_uploads
            SET actual_size = ?,
                remote_etag = ?,
                verified_duration_ms = ?,
                upload_state = 'verified',
                uploaded_at = COALESCE(uploaded_at, UTC_TIMESTAMP()),
                verified_at = UTC_TIMESTAMP(),
                last_error = NULL,
                cleanup_after = NULL,
                updated_at = UTC_TIMESTAMP()
            WHERE id = ? AND status_id IS NULL
            AND upload_state IN ('pending', 'uploaded', 'verified')");
        $stmt->execute([$size, $etag, $duration, (int)$latest['id']]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Upload verification conflict.');
        }
        $latest = pvuLoad($conn, $uploadId, $adminId);
        $conn->commit();
        return [
            'success' => true,
            'message' => 'Video metadata verified.',
            'upload' => pvuPublicData($latest)
        ];
    } catch (Throwable $error) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $error;
    }
}


/* =====================================================
   RETRY PENDING UPLOAD

   Supabase signs upload URLs for two hours. A retry
   starts a new PUT, not a byte-offset resumable upload.
   Record the latest token expiry BEFORE returning it.
   ===================================================== */

function pvuResume(PDO $conn, int $adminId, string $uploadId): array
{
    try {
        $conn->beginTransaction();
        pvuVerifyAdmin($conn, $adminId);
        $row = pvuLoad($conn, $uploadId, $adminId, true);

        if ($row['upload_state'] !== 'pending' || $row['status_id'] !== null) {
            throw new DomainException('This upload cannot be resumed.');
        }

        $utc = new DateTimeZone('UTC');
        $created = new DateTimeImmutable($row['created_at'], $utc);
        $previousExpiry = new DateTimeImmutable($row['upload_expires_at'], $utc);
        $now = time();

        if ($previousExpiry->getTimestamp() <= $now) {
            throw new DomainException('Upload URL expired. Check completion or start a new upload.');
        }

        if ($now + PJMC_VIDEO_UPLOAD_TTL + 120 > $created->getTimestamp() + PVU_MAX_SESSION_AGE) {
            throw new DomainException('Upload session expired. Check completion or start a new upload.');
        }

        // A completed PUT may have lost its browser response. Never overwrite it.
        if (pjmcVideoHead((string)$row['storage_key']) !== null) {
            throw new DomainException('Video already exists. Retry the completion check instead.');
        }

        $signed = pjmcVideoPresign(
            'PUT',
            (string)$row['storage_key'],
            PJMC_VIDEO_UPLOAD_TTL,
            (int)$row['expected_size']
        );

        $newExpiry = $signed['expires_at'] ?? null;
        if (!is_int($newExpiry) || $newExpiry <= time()
            || $newExpiry > $created->getTimestamp() + PVU_MAX_SESSION_AGE) {
            throw new RuntimeException('Invalid Supabase signed URL expiry.');
        }

        // Preserve the lifetime of every previously issued URL as well.
        $expiry = gmdate('Y-m-d H:i:s', max($newExpiry, $previousExpiry->getTimestamp()));
        $stmt = $conn->prepare("UPDATE pjmc_status_video_uploads
            SET upload_expires_at = ?, cleanup_after = NULL,
                last_error = NULL, updated_at = UTC_TIMESTAMP()
            WHERE id = ? AND storage_provider = 'supabase'
            AND status_id IS NULL AND upload_state = 'pending'");
        $stmt->execute([$expiry, (int)$row['id']]);
        $latest = pvuLoad($conn, $uploadId, $adminId);
        if ($latest['upload_expires_at'] !== $expiry) {
            throw new RuntimeException('Upload retry expiry could not be recorded.');
        }
        $conn->commit();

        return [
            'success' => true,
            'upload' => pvuPublicData($latest),
            'upload_url' => $signed['url'],
            'upload_method' => $signed['method'],
            'upload_headers' => $signed['headers'],
            'expires_at' => $newExpiry
        ];
    } catch (Throwable $error) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $error;
    }
}


/* =====================================================
   PRIVATE ADMIN VIDEO PREVIEW
   ===================================================== */

function pvuPreview(

    PDO $conn,

    int $adminId,

    string $uploadId

): array {

    $row = pvuLoad(

        $conn,

        $uploadId,

        $adminId

    );

    if ($row['status_id'] !== null || !in_array($row['upload_state'], ['uploaded', 'verified'], true)) {
        throw new DomainException('Video preview is unavailable.');
    }

    if (!pvuMetadataVerified($row)) {
        pvuComplete($conn, $adminId, $uploadId);
        $row = pvuLoad($conn, $uploadId, $adminId);
    }
    if ($row['status_id'] !== null || !pvuMetadataVerified($row)) {
        throw new DomainException('Video preview is unavailable.');
    }

    $signed = pjmcVideoReadUrl(

        (string)$row['storage_key']

    );

    return [

        'success' => true,

        'preview_url' =>

            $signed['url'],

        'expires_at' =>

            $signed['expires_at'],

        'upload' =>

            pvuPublicData($row)

    ];
}


/* =====================================================
   CANCEL UNATTACHED UPLOAD

   Never delete the object immediately.
   Wait for temporary upload URLs to expire.
   ===================================================== */

function pvuCancel(

    PDO $conn,

    int $adminId,

    string $uploadId

): array {

    try {

        $conn->beginTransaction();

        $row = pvuLoad(

            $conn,

            $uploadId,

            $adminId,

            true

        );

        if (

            $row['status_id'] !== null

            || $row['upload_state'] === 'attached'

        ) {

            throw new DomainException(
                'Attached videos cannot be cancelled.'
            );
        }


        /* Allow repeated cancellation safely. */

        if (in_array(

            $row['upload_state'],

            [

                'cancelled',

                'expired',

                'cleanup_pending',

                'deleted'

            ],

            true

        )) {

            $conn->commit();

            return [

                'success' => true,

                'upload' => pvuPublicData($row)

            ];
        }

        if (!in_array(

            $row['upload_state'],

            [

                'pending',

                'uploaded',

                'verified',

                'failed'

            ],

            true

        )) {

            throw new DomainException(
                'This upload cannot be cancelled.'
            );
        }


        /*
         * Delay cleanup beyond the upload expiry.
         * The cleanup engine will verify references
         * before permanently deleting anything.
         */

        $stmt = $conn->prepare("

            UPDATE pjmc_status_video_uploads

            SET

                upload_state = 'cancelled',

                cleanup_after = GREATEST(

                    DATE_ADD(

                        upload_expires_at,

                        INTERVAL 1 HOUR

                    ),

                    DATE_ADD(

                        UTC_TIMESTAMP(),

                        INTERVAL 1 HOUR

                    )

                ),

                updated_at = UTC_TIMESTAMP()

            WHERE id = ?

            AND status_id IS NULL

        ");

        $stmt->execute([

            (int)$row['id']

        ]);

        if ($stmt->rowCount() !== 1) {

            throw new RuntimeException(
                'Unable to cancel upload.'
            );
        }

        $latest = pvuLoad(

            $conn,

            $uploadId,

            $adminId

        );

        $conn->commit();

        return [

            'success' => true,

            'message' => 'Video upload cancelled.',

            'upload' => pvuPublicData($latest)

        ];

    } catch (Throwable $error) {

        if ($conn->inTransaction()) {

            $conn->rollBack();

        }

        throw $error;
    }
}


/* =====================================================
   GET CURRENT UPLOAD STATUS
   ===================================================== */

function pvuStatus(

    PDO $conn,

    int $adminId,

    string $uploadId

): array {

    $row = pvuLoad(

        $conn,

        $uploadId,

        $adminId

    );

    // The existing editor recovers uploads through this action.
    // Verify legacy unattached uploads before presenting them as complete.
    if ($row['status_id'] === null
        && in_array($row['upload_state'], ['uploaded', 'verified'], true)
        && !pvuMetadataVerified($row)) {
        return pvuComplete($conn, $adminId, $uploadId);
    }

    return [

        'success' => true,

        'upload' => pvuPublicData($row)

    ];
}


/* =====================================================
   LIST RECOVERABLE UPLOADS
   ===================================================== */

function pvuList(

    PDO $conn,

    int $adminId

): array {

    $stmt = $conn->prepare("

        SELECT *

        FROM pjmc_status_video_uploads

        WHERE admin_id = ?

        AND storage_provider = 'supabase'

        AND status_id IS NULL

        AND upload_state IN (

            'pending',

            'uploaded',

            'verified'

        )

        ORDER BY

            updated_at DESC,

            id DESC

        LIMIT 20

    ");

    $stmt->execute([$adminId]);

    $rows = $stmt->fetchAll(

        PDO::FETCH_ASSOC

    );

    $stmt->closeCursor();

    $uploads = [];

    foreach ($rows as $row) {

        $uploads[] = pvuPublicData($row);

    }

    return [

        'success' => true,

        'uploads' => $uploads

    ];
}


/* Safe diagnostics: never return raw exceptions, SQL, URLs or credentials. */
function pvuSafeDiagnostic(Throwable $error, string $action): array
{
    $known = [
        'Supabase configuration file is missing.' => ['SUPABASE_CONFIG_MISSING', 'Supabase configuration file is missing.'],
        'Invalid Supabase configuration.' => ['SUPABASE_CONFIG_INVALID', 'Supabase configuration is invalid.'],
        'Invalid Supabase storage credentials.' => ['SUPABASE_CREDENTIALS', 'Check Supabase Project URL, API keys and bucket name.'],
        'Invalid Supabase signed URL response.' => ['SUPABASE_SIGNED_URL', 'Unexpected signed URL from Supabase.'],
        'Invalid Supabase signing response.' => ['SUPABASE_SIGNED_URL', 'Unexpected signing response from Supabase.'],
        'Invalid Supabase signed URL expiry.' => ['SUPABASE_EXPIRY', 'Signed URL expiry is invalid. Check server time and storage settings.'],
        'Unexpected Supabase playback expiry.' => ['SUPABASE_EXPIRY', 'Unexpected playback URL expiry.'],
        'Upload retry expiry could not be recorded.' => ['RETRY_CONFLICT', 'Upload expiry could not be saved. Refresh and retry.'],
        'Video storage is not configured.' => ['SUPABASE_CONFIG_MISSING', 'Supabase configuration file is missing.'],
        'Invalid storage configuration.' => ['SUPABASE_CONFIG_INVALID', 'Supabase configuration is invalid.'],
        'Invalid video storage configuration.' => ['SUPABASE_CONFIG_INVALID', 'Supabase configuration is invalid.'],
        'Incomplete video storage credentials.' => ['SUPABASE_CREDENTIALS', 'Check Supabase Project URL, API keys and bucket name.'],
        'Storage connection is unavailable.' => ['SUPABASE_CURL', 'PHP cURL is unavailable.'],
        'Video storage connection unavailable.' => ['SUPABASE_CURL', 'PHP cURL is unavailable.'],
        'Storage connection unavailable.' => ['SUPABASE_CONNECTION', 'Unable to open the storage connection.'],
        'Unable to initialize storage connection.' => ['SUPABASE_CONNECTION', 'Unable to open the storage connection.'],
        'Video storage connection failed.' => ['SUPABASE_CONNECTION', 'Supabase connection failed. Check hosting outbound HTTPS and Supabase settings.'],
        'Unable to verify stored video.' => ['SUPABASE_HEAD', 'Supabase object metadata request failed. Check credentials, permissions and bucket.'],
        'Unable to verify uploaded video.' => ['SUPABASE_HEAD', 'Supabase object metadata request failed. Check credentials, permissions and bucket.'],
        'Stored video size unavailable.' => ['SUPABASE_SIZE_HEADER', 'Supabase did not return a valid object size.'],
        'Remote video size unavailable.' => ['SUPABASE_SIZE_HEADER', 'Supabase did not return a valid object size.'],
        'Video upload verification incomplete.' => ['SUPABASE_ETAG', 'Supabase object ETag is missing.'],
        'Invalid object ETag.' => ['SUPABASE_ETAG', 'Supabase returned an unexpected object ETag.'],
        'Video range verification failed.' => ['SUPABASE_RANGE', 'Supabase partial video read failed. Check range response and ETag.'],
        'Video verification timed out.' => ['VERIFY_TIMEOUT', 'Video metadata check timed out. Retry with a short MP4.'],
        '64-bit PHP required.' => ['PHP_64BIT', 'This verifier requires 64-bit PHP.'],
        'Invalid metadata verification result.' => ['VERIFY_RESULT', 'Unexpected video metadata verification result.'],
        'Upload verification conflict.' => ['VERIFY_CONFLICT', 'Upload changed while verification was running. Refresh and retry.'],
        'Unable to cancel upload.' => ['CANCEL_CONFLICT', 'Upload cancellation could not be recorded.']
    ];
    if ($error instanceof PDOException) {
        // Only allowlisted SQLSTATE values, never the original database message.
        $sqlState = (string)$error->getCode();
        $dbCodes = [
            '42S02' => ['DB_TABLE', 'Required database table is missing.'],
            '42S22' => ['DB_COLUMN', 'Required database column is missing.'],
            '23000' => ['DB_CONSTRAINT', 'Database rejected the upload record.'],
            '40001' => ['DB_CONFLICT', 'Database transaction conflict. Retry.'],
            'HY093' => ['DB_PARAMETERS', 'Database query parameter mismatch.']
        ];
        $diagnostic = $dbCodes[$sqlState] ?? ['DB_ERROR', 'Database operation failed. Check the server error log.'];
    } else {
        $diagnostic = $known[$error->getMessage()] ?? ['SERVER_ERROR', 'Unexpected server error. Check the server error log.'];
        if (preg_match('/\ASupabase URL signing failed \(HTTP ([1-5][0-9]{2})\)\.\z/', $error->getMessage(), $match)) {
            $diagnostic = ['SUPABASE_SIGN_HTTP_' . $match[1], 'Supabase could not sign the requested URL (HTTP ' . $match[1] . ').'];
        }
    }
    $id = bin2hex(random_bytes(6));
    // Safe log: file basename, line, class and classified code only.
    error_log(sprintf('PJMC Video [%s] action=%s code=%s type=%s file=%s line=%d',
        $id, $action, $diagnostic[0], get_class($error), basename($error->getFile()), $error->getLine()));
    return [
        'success' => false,
        'message' => $diagnostic[1] . ' [' . $diagnostic[0] . ' / ' . $action . ']',
        'error_code' => $diagnostic[0],
        'action' => $action,
        'reference' => $id
    ];
}

/* =====================================================
   MAIN REQUEST CONTROLLER
   ===================================================== */

$action = $_POST['action'] ?? '';

if (

    !is_string($action)

    || !in_array(

        $action,

        [

            'prepare',

            'complete',

            'resume',

            'preview',

            'cancel',

            'status',

            'list'

        ],

        true

    )

) {

    pvuResponse([

        'success' => false,

        'message' => 'Invalid video action.'

    ], 400);
}


try {

    pvuVerifyAdmin(

        $conn,

        (int)$adminId

    );


    /* Mark abandoned uploads for future cleanup. */

    pvuExpireUnused(

        $conn,

        (int)$adminId

    );


    switch ($action) {

        /* CREATE UPLOAD SESSION */

        case 'prepare':

            pvuResponse(

                pvuPrepare(

                    $conn,

                    (int)$adminId,

                    $_POST

                )

            );

            break;


        /* CONFIRM COMPLETED UPLOAD */

        case 'complete':

            pvuResponse(

                pvuComplete(

                    $conn,

                    (int)$adminId,

                    pvuUploadId(

                        $_POST['upload_id']

                        ?? null

                    )

                )

            );

            break;


        /* RETRY PENDING UPLOAD */

        case 'resume':

            pvuResponse(

                pvuResume(

                    $conn,

                    (int)$adminId,

                    pvuUploadId(

                        $_POST['upload_id']

                        ?? null

                    )

                )

            );

            break;


        /* PRIVATE PREVIEW */

        case 'preview':

            pvuResponse(

                pvuPreview(

                    $conn,

                    (int)$adminId,

                    pvuUploadId(

                        $_POST['upload_id']

                        ?? null

                    )

                )

            );

            break;


        /* CANCEL UPLOAD */

        case 'cancel':

            pvuResponse(

                pvuCancel(

                    $conn,

                    (int)$adminId,

                    pvuUploadId(

                        $_POST['upload_id']

                        ?? null

                    )

                )

            );

            break;


        /* CHECK UPLOAD STATE */

        case 'status':

            pvuResponse(

                pvuStatus(

                    $conn,

                    (int)$adminId,

                    pvuUploadId(

                        $_POST['upload_id']

                        ?? null

                    )

                )

            );

            break;


        /* RECOVER UNFINISHED UPLOADS */

        case 'list':

            pvuResponse(

                pvuList(

                    $conn,

                    (int)$adminId

                )

            );

            break;

    }

} catch (DomainException $error) {

    if ($conn->inTransaction()) {

        $conn->rollBack();

    }

    pvuResponse([

        'success' => false,

        'message' => $error->getMessage()

    ], 422);

} catch (Throwable $error) {

    if ($conn->inTransaction()) {

        $conn->rollBack();

    }

    pvuResponse(pvuSafeDiagnostic($error, $action), 500);
}
