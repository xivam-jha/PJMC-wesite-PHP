<?php

declare(strict_types=1);

/* PJMC Status — Part 18H.3A
 * Internal, read-only publication plan and Firestore payload encoder.
 * No SQL mutations, queue insertion, Firebase writes or URL issuance.
 * Include from the authenticated Status Editor, not as an endpoint.
 */
if (!defined('PJMC_STATUS_PUBLISH_INTERNAL')
    || PJMC_STATUS_PUBLISH_INTERNAL !== true) {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/status_publish_validation.php';
if (!defined('PJMC_STATUS_SCHEDULE_INTERNAL')) {
    define('PJMC_STATUS_SCHEDULE_INTERNAL', true);
}
require_once __DIR__ . '/status_schedule_engine.php';

const PJSP_SCHEMA_VERSION = 1;
const PJSP_DOCUMENT_ROOT = 'projects/pjmc-live-chat/databases/(default)/documents/pjmc_status_items/';

function pjspPositiveInt($value): int
{
    $n = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    pspRequire($n !== false, 'Invalid publication identity or revision.');
    return (int)$n;
}

/* An explicit, allowlisted representation. Never serialize an entire SQL row. */
function pjspLocalized(array $item, string $field): array
{
    $base = (string)($item[$field] ?? '');
    $hi = (string)($item[$field . '_hi'] ?? '');
    $mai = (string)($item[$field . '_mai'] ?? '');
    return [$base, $hi === '' ? $base : $hi, $mai === '' ? $base : $mai];
}

function pjspPayload(array $snapshot, array $schedule, DateTimeImmutable $now): array
{
    $item = $snapshot['item'];
    $group = $snapshot['group'];
    $config = $snapshot['config'];
    $id = pjspPositiveInt($item['id']);
    $revision = pjspPositiveInt($item['revision']);
    pspRequire($revision < PHP_INT_MAX, 'Publication revision limit reached.');
    pspValidateItem($item, $revision, $config, $now);
    pspRequire((int)$config['is_enabled'] === 1 && (int)$group['is_active'] === 1
        && (string)$group['id'] === (string)$item['group_id'], 'Status system or circle unavailable.');
    $start = pssParseDate(pssInput($schedule, 'starts_at'), 'Y-m-d H:i:s', 'UTC');
    $planned = array_replace($item, [
        'publish_state' => 'published',
        'starts_at' => pssUtcString($start),
        'expires_at' => $schedule['expires_at'] ?? null,
        'is_permanent' => $schedule['is_permanent'] ?? null
    ]);
    pspRequire(in_array(pjmcStatusScheduleState($planned, $now), ['active', 'scheduled'], true)
        && $start >= pssNow($now), 'Invalid publication schedule.');
    $type = $item['status_type'];
    [$title, $titleHi, $titleMai] = pjspLocalized($item, 'title');
    [$header, $headerHi, $headerMai] = pjspLocalized($item, 'header_text');
    [$content, $contentHi, $contentMai] = $type === 'text' ? pjspLocalized($item, 'content') : ['', '', ''];
    [$caption, $captionHi, $captionMai] = $type !== 'text' ? pjspLocalized($item, 'caption') : ['', '', ''];
    foreach ([$title,$titleHi,$titleMai] as $value) pseText($value,255);
    foreach ([$header,$headerHi,$headerMai] as $value) pseText($value,150);
    foreach ([$content,$contentHi,$contentMai] as $value) pseText($value,2000,$type === 'text');
    foreach ([$caption,$captionHi,$captionMai] as $value) pseText($value,2000);
    $mediaVersion = $type === 'text' ? '' : (string)$item['media_version'];
    if ($type !== 'text') {
        pspRequire(preg_match('/\A[a-f0-9]{32}\z/', $mediaVersion) === 1, 'Invalid media version.');
    }
    $duration = $type === 'video' ? null : (int)($item['display_duration'] ??
        $config[$type === 'photo' ? 'default_photo_duration' : 'default_text_duration']);
    return [
        'statusId' => (string)$id,
        'groupId' => (string)pjspPositiveInt($item['group_id']),
        'statusType' => $type,
        'title' => $title, 'titleHi' => $titleHi, 'titleMai' => $titleMai,
        'headerText' => $header, 'headerTextHi' => $headerHi, 'headerTextMai' => $headerMai,
        'content' => $content, 'contentHi' => $contentHi, 'contentMai' => $contentMai,
        'caption' => $caption, 'captionHi' => $captionHi, 'captionMai' => $captionMai,
        'showDate' => (int)$item['show_date'] === 1,
        'showTime' => (int)$item['show_time'] === 1,
        'displayDuration' => $duration,
        'videoDurationMs' => $type === 'video' ? (int)$item['video_duration_ms'] : null,
        'mediaVersion' => $mediaVersion,
        'mediaMime' => $type === 'text' ? '' : (string)$item['media_mime'],
        'mediaSize' => $type === 'text' ? 0 : (int)$item['media_size'],
        'audienceType' => 'all', 'targetClasses' => [],
        'actionType' => 'none',
        'isPermanent' => (int)$planned['is_permanent'] === 1,
        'isPinned' => (int)$item['is_pinned'] === 1,
        'isDeleted' => false,
        'publishState' => 'published',
        'sortOrder' => (int)$item['sort_order'],
        'startsAt' => $planned['starts_at'], 'expiresAt' => $planned['expires_at'],
        'contentVersion' => pjspPositiveInt($item['content_version']),
        'revision' => $revision + 1,
        'schemaVersion' => PJSP_SCHEMA_VERSION
    ];
}

/* Firestore REST requires typed fields, including real timestamps and nulls. */
function pjspFirestoreFields(array $payload): array
{
    $fields = [];
    foreach ($payload as $name => $value) {
        if ($value === null) {
            $fields[$name] = ['nullValue' => null];
        } elseif (in_array($name, ['startsAt','expiresAt'], true)) {
            $date = pssParseDate($value, 'Y-m-d H:i:s', 'UTC');
            $fields[$name] = ['timestampValue' => $date->format('Y-m-d\TH:i:s\Z')];
        } elseif (is_bool($value)) {
            $fields[$name] = ['booleanValue' => $value];
        } elseif (is_int($value)) {
            $fields[$name] = ['integerValue' => (string)$value];
        } elseif (is_string($value)) {
            $fields[$name] = ['stringValue' => $value];
        } elseif ($name === 'targetClasses' && $value === []) {
            $fields[$name] = ['arrayValue' => ['values' => []]];
        } else {
            throw new LogicException('Unsupported publication field.');
        }
    }
    return $fields;
}

/* Confirm that the current group/config revisions have been acknowledged.
 * This is a read-only check, not a remote delivery guarantee.
 */
function pjspSyncDependencies(PDO $conn, int $groupId): array
{
    $sql = "SELECT c.revision AS config_revision, g.revision AS group_revision,
        cq.revision AS cq_revision, cq.applied_revision AS cq_applied, cq.sync_state AS cq_state,
        gq.revision AS gq_revision, gq.applied_revision AS gq_applied, gq.sync_state AS gq_state
        FROM pjmc_status_config c
        INNER JOIN pjmc_status_groups g ON g.id = ? AND g.is_active = 1 AND g.deleted_at IS NULL
        LEFT JOIN pjmc_status_sync_queue cq ON cq.entity_type = 'config' AND cq.entity_key = 'global'
        LEFT JOIN pjmc_status_sync_queue gq ON gq.entity_type = 'group' AND gq.entity_key = CAST(g.id AS CHAR)
        WHERE c.id = 1 AND c.is_enabled = 1 LIMIT 1";
    $stmt = $conn->prepare($sql);
    $stmt->execute([$groupId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    pspRequire(is_array($row), 'Status configuration or circle unavailable.');
    foreach (['config'=>'cq','group'=>'gq'] as $name => $prefix) {
        $revision = pjspPositiveInt($row[$name . '_revision']);
        pspRequire($row[$prefix . '_state'] === 'synced'
            && (int)$row[$prefix . '_revision'] === $revision
            && (int)$row[$prefix . '_applied'] === $revision,
            'Synchronize the status configuration and circle first.');
    }
    return ['config_revision'=>(int)$row['config_revision'], 'group_revision'=>(int)$row['group_revision']];
}

/* Use only after the editor authenticates the admin and verifies CSRF.
 * The returned plan is internal, advisory and must never be written as-is.
 * The later publishing transaction must revalidate, lock and rebuild it.
 */
function pjmcStatusPreparePublishPlan(PDO $conn, int $id, int $revision, int $adminId, array $input): array
{
    if ($conn->inTransaction()) throw new LogicException('Publication planning must be read-only.');
    $before = pspLocalSnapshot($conn, $id, $revision, $adminId);
    $groupId = pjspPositiveInt($before['item']['group_id']);
    $deps = pjspSyncDependencies($conn, $groupId);
    pjmcStatusValidateDraft($conn, $id, $revision, $adminId);
    $after = pspLocalSnapshot($conn, $id, $revision, $adminId);
    pspRequire($before === $after && $deps === pjspSyncDependencies($conn, $groupId)
        && (int)$after['group']['revision'] === $deps['group_revision'], 'Draft or synchronization changed. Reload and retry.');
    $now = pssNow();
    $schedule = pjmcStatusBuildSchedule($input, $now);
    $payload = pjspPayload($after, $schedule, $now);
    return [
        'dry_run' => true, 'published' => false,
        'expected_revision' => $revision, 'dependencies' => $deps,
        'schedule' => $schedule,
        'queue' => ['entity_type'=>'item', 'entity_key'=>(string)$id,
            'operation'=>'upsert', 'revision'=>$payload['revision'], 'applied_revision'=>0,
            'sync_state'=>'pending', 'payload'=>json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
        'document' => ['name'=>PJSP_DOCUMENT_ROOT . $id, 'fields'=>pjspFirestoreFields($payload)]
    ];
}
