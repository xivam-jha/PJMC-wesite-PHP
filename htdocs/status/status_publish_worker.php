<?php
declare(strict_types=1);

/* PJMC Status — 18H.8C.3B: atomic first publication and acknowledged republication.
 * Internal only. Keep disabled until rules, private media delivery and
 * synchronized lifecycle/cleanup are integrated. No public endpoint or cron.
 */
if (!defined('PJMC_STATUS_PUBLISH_INTERNAL') || PJMC_STATUS_PUBLISH_INTERNAL !== true) {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/status_publish_sync.php';
require_once __DIR__ . '/status_publish_media.php';

function pjpwTextPilot(): bool
{
    return defined('PJMC_STATUS_TEXT_PILOT') && PJMC_STATUS_TEXT_PILOT === true
        && (!defined('PJMC_STATUS_PRIVATE_MEDIA_READY') || PJMC_STATUS_PRIVATE_MEDIA_READY !== true);
}

/* Independent pilot flags; never enable unrestricted publication here. */
function pjpwPilotTypeAllowed($type): bool
{
    return pjpwTextPilot() && ($type === 'text'
        || ($type === 'photo' && defined('PJMC_STATUS_PHOTO_PILOT')
            && PJMC_STATUS_PHOTO_PILOT === true)
        || ($type === 'video' && defined('PJMC_STATUS_VIDEO_PILOT')
            && PJMC_STATUS_VIDEO_PILOT === true));
}

function pjpwAssertEnabled(): void
{
    if (!defined('PJMC_STATUS_PUBLISH_WRITES_ENABLED') || PJMC_STATUS_PUBLISH_WRITES_ENABLED !== true
        || !defined('PJMC_STATUS_FIRESTORE_WRITES_ENABLED') || PJMC_STATUS_FIRESTORE_WRITES_ENABLED !== true
        || ((!defined('PJMC_STATUS_PRIVATE_MEDIA_READY') || PJMC_STATUS_PRIVATE_MEDIA_READY !== true) && !pjpwTextPilot())) {
        throw new DomainException('Status synchronization is not enabled yet.');
    }
}

/* Only first publication or a new revision following an acknowledged hide.
 * Republish remains separately gated. */
function pjpwRepublishEnabled(): bool
{
    return defined('PJMC_STATUS_REPUBLISH_WRITES_ENABLED') && PJMC_STATUS_REPUBLISH_WRITES_ENABLED === true
        && defined('PJMC_STATUS_LIFECYCLE_WRITES_ENABLED') && PJMC_STATUS_LIFECYCLE_WRITES_ENABLED === true;
}

/* Separate opt-in for media lifecycle pilots; first publication is unchanged. */
function pjpwLifecycleTypeAllowed($type): bool
{
    return pjpwPilotTypeAllowed($type) && ($type === 'text'
        || ($type === 'photo' && defined('PJMC_STATUS_PHOTO_LIFECYCLE_PILOT')
            && PJMC_STATUS_PHOTO_LIFECYCLE_PILOT === true)
        || ($type === 'video' && defined('PJMC_STATUS_VIDEO_LIFECYCLE_PILOT')
            && PJMC_STATUS_VIDEO_LIFECYCLE_PILOT === true));
}

function pjpwPreviousRevision(array $queue, int $revision): bool
{
    $applied = filter_var($queue['applied_revision'] ?? null, FILTER_VALIDATE_INT,
        ['options'=>['min_range'=>0]]);
    return $applied !== false && ($applied === 0 || ($revision > 1 && $applied === $revision - 1));
}
/* Supported temporary publication lengths, in seconds. Existing one-hour
 * publications remain eligible. No scheduled/custom/permanent expansion. */
function pjpwAllowedDurationSeconds(): array
{
    return [3600, 21600, 43200, 86400, 172800, 604800];
}

function pjpwDueSql(): string
{
    $previous = pjpwRepublishEnabled()
        ? '(applied_revision = 0 OR (applied_revision > 0 AND applied_revision = revision - 1))'
        : 'applied_revision = 0';
    $types = "'text'";
    if (pjpwPilotTypeAllowed('photo')) $types .= ",'photo'";
    if (pjpwPilotTypeAllowed('video')) $types .= ",'video'";
    $types = '(' . $types . ')';
    $lifecycleTypes = "'text'";
    if (pjpwLifecycleTypeAllowed('photo')) $lifecycleTypes .= ",'photo'";
    if (pjpwLifecycleTypeAllowed('video')) $lifecycleTypes .= ",'video'";
    $durations = implode(',', pjpwAllowedDurationSeconds());
    $pilot = pjpwTextPilot() ? " AND EXISTS (
        SELECT 1 FROM pjmc_status_items pi WHERE CAST(pi.id AS CHAR) = pjmc_status_sync_queue.entity_key
        AND pi.status_type IN $types
        AND (pjmc_status_sync_queue.applied_revision = 0 OR pi.status_type IN ($lifecycleTypes)) AND pi.publish_state = 'published' AND pi.deleted_at IS NULL
        AND pi.is_permanent = 0 AND TIMESTAMPDIFF(SECOND, pi.starts_at, pi.expires_at) IN ($durations))" : '';
    return "entity_type = 'item' AND operation = 'upsert' AND " . $previous . $pilot . "
        AND revision > applied_revision AND sync_state IN ('pending','failed')
        AND (next_retry_at IS NULL OR next_retry_at <= UTC_TIMESTAMP())";
}

function pjpwCandidates(PDO $conn, int $limit = 1): array
{
    $limit = max(1, min(3, $limit));
    $stmt = $conn->query('SELECT id, entity_key FROM pjmc_status_sync_queue WHERE '
        . pjpwDueSql() . ' ORDER BY COALESCE(next_retry_at, created_at), id LIMIT ' . $limit);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $rows;
}

/* Queue payloads come only from the trusted publishing transactions. Reject unknown fields and stale identities. */
function pjpwDocument(array $queue, array $item): array
{
    $payload = json_decode((string)$queue['payload'], true, 64, JSON_THROW_ON_ERROR);
    if (!is_array($payload)) throw new DomainException('Invalid publication payload.');
    $strings = ['statusId','groupId','statusType','title','titleHi','titleMai','headerText',
        'headerTextHi','headerTextMai','content','contentHi','contentMai','caption','captionHi','captionMai',
        'mediaVersion','mediaMime','audienceType','actionType','publishState','startsAt'];
    $bools = ['showDate','showTime','isPermanent','isPinned','isDeleted'];
    $ints = ['mediaSize','sortOrder','contentVersion','revision','schemaVersion'];
    $keys = array_merge($strings, $bools, $ints, ['targetClasses','displayDuration','videoDurationMs','expiresAt']);
    pspRequire(count($payload) === count($keys) && !array_diff($keys, array_keys($payload)), 'Unknown publication fields.');
    foreach ($strings as $k) pspRequire(is_string($payload[$k]), 'Invalid publication string.');
    foreach ($bools as $k) pspRequire(is_bool($payload[$k]), 'Invalid publication flag.');
    foreach ($ints as $k) pspRequire(is_int($payload[$k]), 'Invalid publication number.');
    $id = pjspPositiveInt($item['id']);
    $revision = pjspPositiveInt($item['revision']);
    $type = $item['status_type'];
    if ((int)($queue['applied_revision'] ?? 0) > 0) {
        pspRequire(pjpwRepublishEnabled() && pjpwLifecycleTypeAllowed($type), 'Republication is not enabled for this type.');
    }
    pspRequire($queue['entity_type'] === 'item' && $queue['operation'] === 'upsert'
        && pjpwPreviousRevision($queue, $revision) && (string)$queue['entity_key'] === (string)$id
        && (int)$queue['revision'] === $revision && $payload['revision'] === $revision
        && $payload['statusId'] === (string)$id && $payload['groupId'] === (string)$item['group_id']
        && $payload['contentVersion'] === (int)$item['content_version'] && $payload['contentVersion'] > 0
        && $payload['schemaVersion'] === PJSP_SCHEMA_VERSION
        && $item['deleted_at'] === null && $item['publish_state'] === 'published'
        && $payload['publishState'] === 'published' && !$payload['isDeleted']
        && in_array($type, ['text','photo','video'], true) && $payload['statusType'] === $type,
        'Publication record changed.');
    pspRequire($payload['startsAt'] === $item['starts_at'] && $payload['expiresAt'] === $item['expires_at']
        && $payload['isPermanent'] === ((int)$item['is_permanent'] === 1)
        && $payload['showDate'] === ((int)$item['show_date'] === 1)
        && $payload['showTime'] === ((int)$item['show_time'] === 1)
        && $payload['isPinned'] === ((int)$item['is_pinned'] === 1)
        && $payload['sortOrder'] === (int)$item['sort_order']
        && in_array(pjmcStatusScheduleState($item), ['active','scheduled','expired'], true), 'Invalid publication schedule.');
    pspRequire($payload['audienceType'] === 'all' && $item['audience_type'] === 'all'
        && $payload['targetClasses'] === [] && $payload['actionType'] === 'none' && $item['action_type'] === 'none',
        'Unsupported publication audience or action.');
    foreach (['title'=>'title','header_text'=>'headerText','content'=>'content','caption'=>'caption'] as $db=>$field) {
        $localized = ($db === 'content' && $type !== 'text') || ($db === 'caption' && $type === 'text')
            ? ['', '', ''] : pjspLocalized($item, $db);
        pspRequire([$payload[$field],$payload[$field.'Hi'],$payload[$field.'Mai']] === $localized, 'Publication content changed.');
    }
    pspRequire($payload['mediaVersion'] === ($type === 'text' ? '' : (string)$item['media_version'])
        && $payload['mediaMime'] === ($type === 'text' ? '' : (string)$item['media_mime'])
        && $payload['mediaSize'] === ($type === 'text' ? 0 : (int)$item['media_size']), 'Publication media changed.');
    if ($type === 'video') {
        pspRequire($payload['displayDuration'] === null && is_int($payload['videoDurationMs'])
            && $payload['videoDurationMs'] === (int)$item['video_duration_ms']
            && $payload['videoDurationMs'] >= 1 && $payload['videoDurationMs'] <= 60000
            && $payload['mediaMime'] === 'video/mp4' && $payload['mediaSize'] >= 1 && $payload['mediaSize'] <= 20971520,
            'Invalid video publication metadata.');
    } else {
        pspRequire($payload['videoDurationMs'] === null && is_int($payload['displayDuration'])
            && $payload['displayDuration'] >= 3 && $payload['displayDuration'] <= 120
            && ($item['display_duration'] === null || $payload['displayDuration'] === (int)$item['display_duration']),
            'Invalid publication duration.');
        if ($type === 'photo') pspRequire($payload['mediaMime'] === 'image/jpeg'
            && $payload['mediaSize'] >= 1 && $payload['mediaSize'] <= 307200, 'Invalid photo metadata.');
    }
    if ($type !== 'text') pspRequire(preg_match('/\A[a-f0-9]{32}\z/', $payload['mediaVersion']) === 1, 'Invalid media version.');
    return ['name'=>PJSP_DOCUMENT_ROOT . $id, 'fields'=>pjspFirestoreFields($payload)];
}

/* Firestore may omit the empty array's values and normalize timestamp strings. */
function pjpwNormalizeFields(array $fields): array
{
    foreach ($fields as $name => &$field) {
        if (!is_array($field) || count($field) !== 1) throw new RuntimeException('Invalid Firestore fields.');
        if (isset($field['arrayValue']) && is_array($field['arrayValue'])) {
            if ($field['arrayValue'] === [] || $field['arrayValue'] === ['values'=>[]]) $field = ['arrayValue'=>['values'=>[]]];
        } elseif (isset($field['timestampValue'])) {
            $value = $field['timestampValue'];
            if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.0{1,9})?Z\z/', $value)) {
                throw new RuntimeException('Unexpected Firestore timestamp.');
            }
            $field = ['timestampValue'=>substr($value,0,19).'Z'];
        } elseif (array_key_exists('nullValue', $field) && in_array($field['nullValue'], [null,'NULL_VALUE'], true)) {
            $field = ['nullValue'=>null];
        }
    }
    unset($field);
    ksort($fields, SORT_STRING);
    return $fields;
}

/* A publication is either one text document or an item/media pair.
 * Verify the exact document identities before accessing Firestore. */
function pjpwDeliveryDocuments(array $document, ?array $media = null): array
{
    $name = $document['name'] ?? '';
    $fields = $document['fields'] ?? null;
    pspRequire(is_string($name) && strpos($name, PJSP_DOCUMENT_ROOT) === 0
        && is_array($fields), 'Invalid publication document.');
    $id = substr($name, strlen(PJSP_DOCUMENT_ROOT));
    $type = $fields['statusType']['stringValue'] ?? null;
    pspRequire(preg_match('/\A[1-9][0-9]*\z/', $id) === 1
        && ($fields['statusId']['stringValue'] ?? null) === $id
        && in_array($type, ['text','photo','video'], true), 'Invalid publication identity.');
    if ($type === 'text') {
        pspRequire($media === null, 'Unexpected text media.');
        return [$document];
    }
    $version = $fields['mediaVersion']['stringValue'] ?? null;
    $content = $fields['contentVersion']['integerValue'] ?? null;
    pspRequire(is_string($version) && preg_match('/\A[a-f0-9]{32}\z/', $version) === 1
        && is_string($content) && preg_match('/\A[1-9][0-9]*\z/', $content) === 1
        && is_array($media), 'Private media is required.');
    $mf = $media['fields'] ?? null;
    pspRequire(is_array($mf)
        && ($media['name'] ?? null) === PJPM_ROOT . $id . '_' . $version . '_' . $content
        && ($mf['statusId'] ?? null) === $fields['statusId']
        && ($mf['statusType'] ?? null) === $fields['statusType']
        && ($mf['mediaVersion'] ?? null) === $fields['mediaVersion']
        && ($mf['contentVersion'] ?? null) === $fields['contentVersion'], 'Private media identity mismatch.');
    if ($type === 'photo') {
        pspRequire(($mf['imageSize'] ?? null) === ($fields['mediaSize'] ?? null)
            && ($mf['imageMime'] ?? null) === ($fields['mediaMime'] ?? null), 'Photo metadata mismatch.');
    } else {
        pspRequire(($mf['storageProvider']['stringValue'] ?? null) === 'supabase'
            && ($mf['videoMime'] ?? null) === ($fields['mediaMime'] ?? null)
            && ($mf['videoSize'] ?? null) === ($fields['mediaSize'] ?? null)
            && ($mf['videoDurationMs'] ?? null) === ($fields['videoDurationMs'] ?? null), 'Video metadata mismatch.');
    }
    return [$document, $media];
}

/* Create both documents in one atomic commit. Never overwrite either.
 * If the previous commit succeeded but its local acknowledgement failed,
 * an exact match of EVERY document is required before acknowledging it.
 */
function pjpwDeliver(array $document, ?array $media = null): string
{
    pjpwAssertEnabled();
    if (pjpwTextPilot()) {
        $fields = $document['fields'] ?? [];
        pspRequire(pjpwPilotTypeAllowed($fields['statusType']['stringValue'] ?? null)
            && ($fields['isPermanent']['booleanValue'] ?? null) === false,
            'Only temporary enabled pilot delivery is enabled.');
        $start = pssParseDate((string)($fields['startsAt']['timestampValue'] ?? ''), 'Y-m-d\TH:i:s\Z', 'UTC');
        $end = pssParseDate((string)($fields['expiresAt']['timestampValue'] ?? ''), 'Y-m-d\TH:i:s\Z', 'UTC');
        pspRequire(in_array($end->getTimestamp() - $start->getTimestamp(), pjpwAllowedDurationSeconds(), true), 'Invalid pilot duration.');
    }
    $documents = pjpwDeliveryDocuments($document, $media);
    require_once __DIR__ . '/../notifications/firebase_notification.php';
    $names = array_column($documents, 'name');
    $remote = pjmcFsRequest('POST', ':batchGet', ['documents'=>$names]);
    $seen = [];
    $found = 0;
    foreach ($remote as $entry) {
        if (!is_array($entry)) throw new RuntimeException('Invalid Firestore lookup.');
        $hasFound = isset($entry['found']);
        $hasMissing = isset($entry['missing']);
        if ($hasFound === $hasMissing) throw new RuntimeException('Invalid Firestore lookup result.');
        $name = $hasFound ? ($entry['found']['name'] ?? null) : $entry['missing'];
        if (!is_string($name) || !in_array($name, $names, true) || isset($seen[$name])) {
            throw new RuntimeException('Unexpected Firestore document identity.');
        }
        $seen[$name] = true;
        if ($hasFound) {
            $expected = $documents[array_search($name, $names, true)];
            if (!is_array($entry['found']['fields'] ?? null)
                || pjpwNormalizeFields($entry['found']['fields']) !== pjpwNormalizeFields($expected['fields'])) {
                throw new DomainException('Existing Firestore document conflicts with this publication.');
            }
            $found++;
        }
    }
    if (count($seen) !== count($documents)) throw new RuntimeException('Incomplete Firestore lookup.');
    if ($found === count($documents)) return 'already_delivered';
    if ($found !== 0) throw new DomainException('Partial publication requires investigation.');
    $writes = [];
    foreach ($documents as $doc) {
        $writes[] = ['update'=>$doc, 'currentDocument'=>['exists'=>false]];
    }
    $result = pjmcFsCommit($writes);
    if (!is_array($result['writeResults'] ?? null) || count($result['writeResults']) !== count($writes)) {
        throw new RuntimeException('Firestore write not confirmed.');
    }
    foreach ($result['writeResults'] as $write) {
        if (!is_string($write['updateTime'] ?? null) || $write['updateTime'] === '') {
            throw new RuntimeException('Firestore write not confirmed.');
        }
    }
    return 'delivered';
}

function pjpwRetryDelay(int $attempts): int
{
    return min(60, 2 ** min(6, max(0, $attempts - 1)));
}

/* Keep the item and queue locked for one bounded delivery attempt. This avoids
 * a concurrent draft/lifecycle change between local verification and create.
 * A failed DB acknowledgement rolls back; next run recognizes the same remote doc.
 */
function pjpwSyncOne(PDO $conn, int $queueId, int $statusId): string
{
    pjpwAssertEnabled();
    if ($conn->inTransaction() || $queueId < 1 || $statusId < 1) throw new LogicException('Invalid sync operation.');
    try {
        $conn->beginTransaction();
        $stmt = $conn->prepare('SELECT * FROM pjmc_status_items WHERE id = ? LIMIT 1 FOR UPDATE');
        $stmt->execute([$statusId]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        $stmt = $conn->prepare('SELECT * FROM pjmc_status_sync_queue WHERE id = ? AND entity_key = ? AND '
            . pjpwDueSql() . ' LIMIT 1 FOR UPDATE');
        $stmt->execute([$queueId,(string)$statusId]);
        $queue = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        if (!$queue) { $conn->commit(); return 'skipped'; }
        $attempts = min(2147483647, (int)$queue['attempts'] + 1);
        try {
            pspRequire(is_array($item), 'Publication item missing.');
            $doc = pjpwDocument($queue, $item);
            pjspSyncDependencies($conn, (int)$item['group_id']);
            $payload = json_decode((string)$queue['payload'], true, 64, JSON_THROW_ON_ERROR);
            $media = pjmcStatusBuildPrivateMedia($conn, $item, $payload);
            $state = pjpwDeliver($doc, $media);
        } catch (Throwable $error) {
            // Do not persist exception details, credentials, content or signed URLs.
            $code = $error instanceof DomainException ? 'Publication validation or document conflict.' : 'Firestore delivery failed.';
            $stmt = $conn->prepare("UPDATE pjmc_status_sync_queue SET sync_state = 'failed', attempts = ?,
                last_error = ?, next_retry_at = ?, locked_at = NULL, lock_token = NULL, updated_at = UTC_TIMESTAMP()
                WHERE id = ? AND revision = ? AND applied_revision = ?");
            $stmt->execute([$attempts,$code,gmdate('Y-m-d H:i:s',time()+pjpwRetryDelay($attempts)*60),$queueId,(int)$queue['revision'],(int)$queue['applied_revision']]);
            if ($stmt->rowCount() !== 1) throw new RuntimeException('Unable to record sync failure.');
            $conn->commit();
            error_log('PJMC Status: item sync failed; queue=' . $queueId . '; ' . $code);
            return 'retry';
        }
        $stmt = $conn->prepare("UPDATE pjmc_status_sync_queue SET applied_revision = revision, sync_state = 'synced',
            attempts = ?, last_error = NULL, next_retry_at = NULL, locked_at = NULL, lock_token = NULL,
            synced_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP()
            WHERE id = ? AND revision = ? AND applied_revision = ?");
        $stmt->execute([$attempts,$queueId,(int)$queue['revision'],(int)$queue['applied_revision']]);
        if ($stmt->rowCount() !== 1) throw new RuntimeException('Unable to acknowledge Firestore delivery.');
        $conn->commit();
        return $state;
    } catch (Throwable $error) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $error;
    }
}

/* Authenticated admin caller must verify CSRF. Dry run is read-only.
 * No scheduler/endpoint is installed by this file. One write attempt per call. */
function pjmcStatusRunPublishSync(PDO $conn, bool $execute = false): array
{
    if ($conn->inTransaction()) throw new LogicException('Sync requires its own transaction.');
    if ($execute) pjpwAssertEnabled();
    $rows = pjpwCandidates($conn, 1);
    $result = ['dry_run'=>!$execute,'candidates'=>count($rows),'delivered'=>0,'already_delivered'=>0,'retry'=>0,'skipped'=>0];
    if (!$execute) return $result;
    foreach ($rows as $row) {
        $id = pjspPositiveInt($row['entity_key']);
        $state = pjpwSyncOne($conn, pjspPositiveInt($row['id']), $id);
        $result[$state]++;
    }
    return $result;
}
