<?php

declare(strict_types=1);

/* PJMC Status — Part 18H.6B
 * Read-only expired-status discovery. No queue mutation, Firebase write,
 * media retirement or deletion. Results are advisory, not authorization.
 * A later retirement worker must lock and revalidate the current rows.
 */
if (!defined('PJMC_STATUS_EXPIRY_INTERNAL')
    || PJMC_STATUS_EXPIRY_INTERNAL !== true) {
    http_response_code(403);
    exit;
}

if (!defined('PJMC_STATUS_SCHEDULE_INTERNAL')) {
    define('PJMC_STATUS_SCHEDULE_INTERNAL', true);
}
require_once __DIR__ . '/status_schedule_engine.php';

const PJEX_MAX_BATCH = 50;

function pjexPositiveInt($value): ?int
{
    if (!is_int($value) && !is_string($value)) return null;
    $n = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    return $n === false ? null : $n;
}

/* Classify one joined SQL row using a single trusted UTC cutoff.
 * Only a locally acknowledged, matching publication can proceed to
 * remote verification. A local acknowledgement alone is never deletion proof.
 */
function pjexClassify(array $row, DateTimeImmutable $cutoff): string
{
    $lifecycle = pjmcStatusScheduleState($row, $cutoff);
    if ($lifecycle === 'invalid') return 'blocked';
    if ($lifecycle !== 'expired') return 'not_expired';
    $id = pjexPositiveInt($row['id'] ?? null);
    $group = pjexPositiveInt($row['group_id'] ?? null);
    $revision = pjexPositiveInt($row['revision'] ?? null);
    $content = pjexPositiveInt($row['content_version'] ?? null);
    $type = $row['status_type'] ?? null;
    if ($id === null || $group === null || $revision === null || $content === null
        || !in_array($type, ['text','photo','video'], true)) {
        return 'blocked';
    }
    $version = $row['media_version'] ?? null;
    if ($type === 'text' ? ($version !== null && $version !== '')
        : (!is_string($version) || preg_match('/\A[a-f0-9]{32}\z/', $version) !== 1)) {
        return 'blocked';
    }
    if (pjexPositiveInt($row['queue_id'] ?? null) === null
        || ($row['queue_operation'] ?? null) !== 'upsert'
        || ($row['queue_key'] ?? null) !== (string)$id
        || pjexPositiveInt($row['queue_revision'] ?? null) !== $revision) {
        return 'blocked';
    }
    $applied = $row['queue_applied'] ?? null;
    if ($applied === 0 || $applied === '0') {
        $applied = 0;
    } else {
        $applied = pjexPositiveInt($applied);
    }
    if ($applied === null || $applied > $revision) return 'blocked';

    try {
        $payload = json_decode((string)($row['queue_payload'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        return 'blocked';
    }
    if (!is_array($payload) || !array_key_exists('expiresAt', $payload)
        || ($payload['statusId'] ?? null) !== (string)$id
        || ($payload['groupId'] ?? null) !== (string)$group
        || ($payload['statusType'] ?? null) !== $type
        || ($payload['revision'] ?? null) !== $revision
        || ($payload['contentVersion'] ?? null) !== $content
        || ($payload['schemaVersion'] ?? null) !== 1
        || ($payload['publishState'] ?? null) !== 'published'
        || ($payload['isDeleted'] ?? null) !== false
        || ($payload['isPermanent'] ?? null) !== false
        || ($payload['startsAt'] ?? null) !== $row['starts_at']
        || $payload['expiresAt'] !== $row['expires_at']
        || ($payload['mediaVersion'] ?? null) !== ($type === 'text' ? '' : $version)) {
        return 'blocked';
    }
    $state = $row['queue_state'] ?? null;
    if (in_array($state, ['pending','failed','processing'], true) && $applied < $revision) {
        return 'awaiting_sync';
    }
    if ($state !== 'synced' || $applied !== $revision
        || !is_string($row['queue_synced_at'] ?? null)
        || ($row['queue_locked_at'] ?? null) !== null
        || ($row['queue_lock_token'] ?? null) !== null) {
        return 'blocked';
    }
    try {
        pssParseDate($row['queue_synced_at'], 'Y-m-d H:i:s', 'UTC');
    } catch (DomainException $error) {
        return 'blocked';
    }
    return 'remote_verification_required';
}

/* Called by an authenticated admin-side orchestrator only. Use the returned
 * next_after_id to page forward; restart at zero on the next full sweep.
 * Never skip an expired row solely because the group/system is disabled.
 * Hidden and deleted items are handled by the later lifecycle engine.
 */
function pjmcStatusScanExpired(PDO $conn, int $limit = 20, int $afterId = 0): array
{
    if ($conn->inTransaction() || $afterId < 0) {
        throw new LogicException('Invalid expiry scan context.');
    }
    $limit = max(1, min(PJEX_MAX_BATCH, $limit));
    $clock = $conn->query('SELECT UTC_TIMESTAMP()');
    $utc = $clock->fetchColumn();
    $clock->closeCursor();
    if (!is_string($utc)) throw new RuntimeException('Database clock unavailable.');
    $cutoff = pssParseDate($utc, 'Y-m-d H:i:s', 'UTC');

    // Use one extra row to detect pagination. Do not select image bytes,
    // storage URLs or object keys. Queue payload stays internal.
    $stmt = $conn->prepare("SELECT i.id, i.group_id, i.status_type, i.publish_state,
        i.is_permanent, i.starts_at, i.expires_at, i.deleted_at, i.revision,
        i.content_version, i.media_version,
        q.id AS queue_id, q.entity_key AS queue_key, q.operation AS queue_operation,
        q.revision AS queue_revision, q.applied_revision AS queue_applied,
        q.sync_state AS queue_state, q.payload AS queue_payload,
        q.synced_at AS queue_synced_at, q.locked_at AS queue_locked_at,
        q.lock_token AS queue_lock_token
        FROM pjmc_status_items i
        LEFT JOIN pjmc_status_sync_queue q ON q.entity_type = 'item'
            AND q.entity_key = CAST(i.id AS CHAR)
        WHERE i.deleted_at IS NULL AND i.publish_state = 'published'
          AND i.is_permanent = 0 AND i.expires_at IS NOT NULL
          AND i.expires_at <= ? AND i.id > ?
        ORDER BY i.id ASC LIMIT " . ($limit + 1));
    $stmt->execute([$utc, $afterId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    $more = count($rows) > $limit;
    if ($more) array_pop($rows);

    $result = ['dry_run'=>true, 'cutoff_utc'=>$utc, 'scanned'=>count($rows),
        'remote_verification_required'=>0, 'awaiting_sync'=>0, 'blocked'=>0,
        'not_expired'=>0, 'next_after_id'=>null, 'items'=>[]];
    $last = $afterId;
    foreach ($rows as $row) {
        $id = pjexPositiveInt($row['id'] ?? null);
        if ($id === null || $id <= $last) {
            throw new RuntimeException('Invalid expiry scan order or identity.');
        }
        $last = $id;
        $state = pjexClassify($row, $cutoff);
        $result[$state]++;
        $result['items'][] = ['status_id'=>$id,
            'revision'=>pjexPositiveInt($row['revision'] ?? null),
            'content_version'=>pjexPositiveInt($row['content_version'] ?? null),
            'status_type'=>$row['status_type'], 'expires_at'=>$row['expires_at'],
            'state'=>$state];
    }
    $result['next_after_id'] = $more ? $last : null;
    return $result;
}
