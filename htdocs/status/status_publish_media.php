<?php

declare(strict_types=1);

/* PJMC Status — Part 18H.4A: private publication media documents.
 * Internal read-only builder. No Firebase writes or signed URL issuance.
 * The publication worker must lock the item, build the media document,
 * then atomically create the item and media documents in Firestore.
 * Deploy matching deny-by-default rules before enabling that worker.
 */
if (!defined('PJMC_STATUS_PUBLISH_INTERNAL') || PJMC_STATUS_PUBLISH_INTERNAL !== true) {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/status_publish_sync.php';

const PJPM_ROOT = 'projects/pjmc-live-chat/databases/(default)/documents/pjmc_status_media/';

function pjpmIdentity(array $item): array
{
    $id = pjspPositiveInt($item['id'] ?? null);
    $content = pjspPositiveInt($item['content_version'] ?? null);
    $version = $item['media_version'] ?? null;
    pspRequire(is_string($version) && preg_match('/\A[a-f0-9]{32}\z/', $version) === 1,
        'Invalid publication media version.');
    return ['statusId'=>(string)$id, 'contentVersion'=>$content, 'mediaVersion'=>$version];
}

function pjpmDocumentName(array $identity): string
{
    return PJPM_ROOT . $identity['statusId'] . '_' . $identity['mediaVersion'] . '_' . $identity['contentVersion'];
}

/* The document contains either photo bytes or thumbnail bytes, never video bytes.
 * A video object key is a locator, not authorization. The private bucket must
 * remain private. Only a trusted signer may issue a short-lived playback URL.
 */
function pjpmBuildDocument(array $item, array $image, ?array $video = null): array
{
    $identity = pjpmIdentity($item);
    $type = $item['status_type'] ?? '';
    pspRequire(in_array($type, ['photo','video'], true), 'Unsupported publication media.');
    pspRequire(($image['media_version'] ?? null) === $identity['mediaVersion'], 'Image version changed.');
    pspValidateJpeg($image, $type === 'photo' ? 307200 : 102400, $type === 'photo' ? 1280 : 640);
    $size = (int)$image['image_size'];
    $fields = [
        'statusId'=>['stringValue'=>$identity['statusId']],
        'contentVersion'=>['integerValue'=>(string)$identity['contentVersion']],
        'mediaVersion'=>['stringValue'=>$identity['mediaVersion']],
        'statusType'=>['stringValue'=>$type],
        'schemaVersion'=>['integerValue'=>'1'],
        'imageMime'=>['stringValue'=>'image/jpeg'],
        'imageSize'=>['integerValue'=>(string)$size],
        'imageWidth'=>['integerValue'=>(string)(int)$image['image_width']],
        'imageHeight'=>['integerValue'=>(string)(int)$image['image_height']],
        'imageSha256'=>['stringValue'=>hash('sha256', $image['image_data'])],
        'imageBytes'=>['bytesValue'=>base64_encode($image['image_data'])],
    ];
    if ($type === 'photo') {
        pspRequire($video === null && ($item['media_mime'] ?? '') === 'image/jpeg'
            && (int)$item['media_size'] === $size && $item['video_duration_ms'] === null,
            'Photo publication metadata mismatch.');
    } else {
        pspRequire(is_array($video), 'Verified video record unavailable.');
        $key = $video['storage_key'] ?? '';
        $etag = $video['remote_etag'] ?? '';
        $bytes = (int)($video['actual_size'] ?? 0);
        $duration = (int)($video['verified_duration_ms'] ?? 0);
        pspRequire(($video['storage_provider'] ?? '') === 'supabase'
            && ($video['upload_state'] ?? '') === 'attached'
            && !empty($video['verified_at']) && empty($video['deleted_at'])
            && (string)($video['status_id'] ?? '') === $identity['statusId']
            && ($video['media_version'] ?? null) === $identity['mediaVersion']
            && is_string($key) && preg_match('/\Astatus\/videos\/[a-f0-9]{64}\.mp4\z/', $key) === 1
            && ($item['media_storage_key'] ?? '') === $key
            && ($video['mime_type'] ?? '') === 'video/mp4' && ($item['media_mime'] ?? '') === 'video/mp4'
            && $bytes >= 1 && $bytes <= 20971520 && $bytes === (int)$video['expected_size']
            && $bytes === (int)$item['media_size'] && $duration >= 1 && $duration <= 60000
            && $duration === (int)$item['video_duration_ms']
            && is_string($etag) && preg_match('/\A"[a-fA-F0-9-]{1,128}"\z/', $etag) === 1,
            'Video publication metadata mismatch.');
        $fields += [
            'storageProvider'=>['stringValue'=>'supabase'],
            'storageKey'=>['stringValue'=>$key],
            'videoMime'=>['stringValue'=>'video/mp4'],
            'videoSize'=>['integerValue'=>(string)$bytes],
            'videoDurationMs'=>['integerValue'=>(string)$duration],
        ];
    }
    $doc = ['name'=>pjpmDocumentName($identity), 'fields'=>$fields];
    // Conservative bound on serialized REST representation, including base64 overhead.
    pspRequire(strlen(json_encode($doc, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)) <= 512 * 1024,
        'Publication media document is too large.');
    return $doc;
}

/* Internal use only. Caller must hold the item row lock in its transaction
 * and have validated the matching queue and publication revision.
 * No draft-only preview helpers: they intentionally reject published rows.
 */
function pjmcStatusBuildPrivateMedia(PDO $conn, array $item, array $payload): ?array
{
    if (!$conn->inTransaction()) throw new LogicException('Private media requires the publication transaction.');
    $id = pjspPositiveInt($item['id'] ?? null);
    $type = $item['status_type'] ?? '';
    pspRequire(($item['deleted_at'] ?? null) === null && ($item['publish_state'] ?? '') === 'published'
        && ($payload['statusId'] ?? '') === (string)$id && ($payload['statusType'] ?? '') === $type
        && ($payload['publishState'] ?? '') === 'published' && ($payload['isDeleted'] ?? null) === false
        && ($payload['revision'] ?? null) === (int)$item['revision']
        && ($payload['contentVersion'] ?? null) === (int)$item['content_version'], 'Publication media revision changed.');
    if ($type === 'text') {
        pspRequire(empty($item['media_version']) && empty($item['media_storage_key'])
            && empty($item['media_mime']) && (int)$item['media_size'] === 0
            && ($payload['mediaVersion'] ?? null) === '' && ($payload['mediaSize'] ?? null) === 0,
            'Unexpected text media.');
        return null;
    }
    $identity = pjpmIdentity($item);
    pspRequire(in_array($type, ['photo','video'], true)
        && ($payload['mediaVersion'] ?? null) === $identity['mediaVersion']
        && ($payload['mediaMime'] ?? null) === $item['media_mime']
        && ($payload['mediaSize'] ?? null) === (int)$item['media_size']
        && ($payload['videoDurationMs'] ?? null) === ($type === 'video' ? (int)$item['video_duration_ms'] : null)
        && empty($item['media_url']) && empty($item['thumbnail_url']), 'Publication media changed.');
    $table = $type === 'photo' ? 'pjmc_status_photo_media' : 'pjmc_status_video_thumbnails';
    $stmt = $conn->prepare("SELECT media_version, image_data, mime_type, image_width, image_height, image_size
        FROM $table WHERE status_id = ? AND media_version = ? LIMIT 1 FOR UPDATE");
    $stmt->execute([$id, $identity['mediaVersion']]);
    $image = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    pspRequire(is_array($image), 'Saved publication image unavailable.');
    $video = null;
    if ($type === 'video') {
        $stmt = $conn->prepare("SELECT * FROM pjmc_status_video_uploads WHERE status_id = ?
            AND media_version = ? AND storage_key = ? AND storage_provider = 'supabase'
            AND upload_state = 'attached' AND deleted_at IS NULL LIMIT 1 FOR UPDATE");
        $stmt->execute([$id, $identity['mediaVersion'], $item['media_storage_key']]);
        $video = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        pspRequire(is_array($video), 'Verified Supabase video unavailable.');
    }
    return pjpmBuildDocument($item, $image, $video);
}
