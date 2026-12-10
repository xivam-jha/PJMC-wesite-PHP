<?php
declare(strict_types=1);

/* PJMC Student Status — read-only discovery of synchronized pilot items.
 * Install under htdocs/firebase/. Use the existing student WebView session.
 * Firestore security rules remain the final authority for document reads.
 */
error_reporting(E_ALL);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");

const PSMF_ORIGIN = 'https://shivamonline.gt.tc';
const PSMF_MAX_ITEMS = 200;

function psmfReply(int $status, array $body): void
{
    http_response_code($status);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

function psmfFail(int $status, string $message): void
{
    psmfReply($status, ['success'=>false, 'message'=>$message]);
}

function psmfRateLimit(): void
{
    $now = time();
    $events = $_SESSION['pjmc_status_manifest_requests'] ?? [];
    if (!is_array($events)) $events = [];
    $events = array_values(array_filter($events, static function ($t) use ($now): bool {
        return is_int($t) && $t > $now - 60 && $t <= $now;
    }));
    if (count($events) >= 12) {
        header('Retry-After: ' . max(1, 60 - ($now - min($events))));
        psmfFail(429, 'Too many requests. Try again later.');
    }
    $events[] = $now;
    $_SESSION['pjmc_status_manifest_requests'] = $events;
}

function psmfContext(PDO $conn, int $student): array
{
    $sql = "SELECT s.status, s.approval_status, s.class,
        m.revision AS member_revision, m.applied_revision AS member_applied,
        m.synced_at AS member_synced_at,
        c.id AS config_id, c.is_enabled, c.revision AS config_revision,
        cq.revision AS config_queued, cq.applied_revision AS config_applied,
        cq.sync_state AS config_sync, cq.operation AS config_operation,
        cq.locked_at AS config_locked, cq.lock_token AS config_lock_token
        FROM students s
        LEFT JOIN pjmc_status_membership_outbox m ON m.member_id = s.id
        LEFT JOIN pjmc_status_config c ON c.id = 1
        LEFT JOIN pjmc_status_sync_queue cq ON cq.entity_type = 'config' AND cq.entity_key = 'global'
        WHERE s.id = ? LIMIT 1";
    $stmt = $conn->prepare($sql);
    $stmt->execute([$student]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    if (!is_array($row) || $row['status'] !== 'Active'
        || $row['approval_status'] !== 'Approved' || trim((string)$row['class']) === '') {
        psmfFail(403, 'Student access unavailable.');
    }
    if ($row['config_id'] === null) psmfFail(503, 'Status temporarily unavailable.');
    return $row;
}

function psmfReady(array $row): bool
{
    return (int)$row['member_revision'] > 0
        && (string)$row['member_revision'] === (string)$row['member_applied']
        && $row['member_synced_at'] !== null
        && (int)$row['config_revision'] > 0
        && (string)$row['config_revision'] === (string)$row['config_queued']
        && (string)$row['config_revision'] === (string)$row['config_applied']
        && $row['config_sync'] === 'synced' && $row['config_operation'] === 'upsert'
        && $row['config_locked'] === null && $row['config_lock_token'] === null;
}

/* Scope deliberately remains the current all-students text/photo/video pilot.
 * Class-only items are excluded until the extended audience editor is enabled.
 * Repeat the eligibility and sync predicates in the actual selection query.
 */
function psmfRows(PDO $conn, int $student): array
{
    $sql = "SELECT i.id AS status_id, i.group_id, i.revision, i.content_version,
        g.revision AS group_revision
        FROM students s
        JOIN pjmc_status_membership_outbox m ON m.member_id = s.id
            AND m.revision > 0 AND m.revision = m.applied_revision AND m.synced_at IS NOT NULL
        JOIN pjmc_status_config c ON c.id = 1 AND c.is_enabled = 1
        JOIN pjmc_status_sync_queue cq ON cq.entity_type = 'config' AND cq.entity_key = 'global'
            AND cq.revision = c.revision AND cq.applied_revision = c.revision
            AND cq.sync_state = 'synced' AND cq.operation = 'upsert'
            AND cq.locked_at IS NULL AND cq.lock_token IS NULL
        JOIN pjmc_status_groups g ON g.is_active = 1 AND g.deleted_at IS NULL
        JOIN pjmc_status_sync_queue gq ON gq.entity_type = 'group' AND gq.entity_key = CAST(g.id AS CHAR)
            AND gq.revision = g.revision AND gq.applied_revision = g.revision
            AND gq.sync_state = 'synced' AND gq.operation = 'upsert'
            AND gq.locked_at IS NULL AND gq.lock_token IS NULL
        JOIN pjmc_status_items i ON i.group_id = g.id
        JOIN pjmc_status_sync_queue iq ON iq.entity_type = 'item' AND iq.entity_key = CAST(i.id AS CHAR)
            AND iq.revision = i.revision AND iq.applied_revision = i.revision
            AND iq.sync_state = 'synced' AND iq.operation = 'upsert'
            AND iq.locked_at IS NULL AND iq.lock_token IS NULL
        WHERE s.id = ? AND BINARY s.status = 'Active' AND BINARY s.approval_status = 'Approved'
            AND TRIM(s.class) <> ''
            AND i.publish_state = 'published' AND i.deleted_at IS NULL
            AND i.status_type IN ('text','photo','video') AND i.audience_type = 'all'
            AND i.starts_at <= UTC_TIMESTAMP()
            AND ((i.is_permanent = 1 AND i.expires_at IS NULL)
                OR (i.is_permanent = 0 AND i.expires_at > UTC_TIMESTAMP() AND i.expires_at > i.starts_at))
        ORDER BY g.is_pinned DESC, g.sort_order ASC, g.id ASC,
            i.is_pinned DESC, i.sort_order ASC, i.id ASC
        LIMIT " . (PSMF_MAX_ITEMS + 1);
    $stmt = $conn->prepare($sql);
    $stmt->execute([$student]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $rows;
}

/* Only document identities and versions. No content, media or storage keys. */
function psmfGroups(array $rows): array
{
    $groups = [];
    foreach ($rows as $row) {
        $id = (string)$row['group_id'];
        $status = (string)$row['status_id'];
        foreach ([$id, $status, (string)$row['group_revision'], (string)$row['revision'], (string)$row['content_version']] as $value) {
            if (!preg_match('/\A[1-9][0-9]*\z/', $value)) throw new RuntimeException('Invalid document identity.');
        }
        if (!isset($groups[$id])) {
            $groups[$id] = ['group_id'=>$id, 'revision'=>(string)$row['group_revision'], 'items'=>[]];
        }
        $groups[$id]['items'][] = ['status_id'=>$status, 'revision'=>(string)$row['revision'],
            'content_version'=>(string)$row['content_version']];
    }
    return array_values($groups);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    psmfFail(405, 'Method not allowed.');
}
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
if (($origin !== '' && $origin !== PSMF_ORIGIN) || $site === 'cross-site') {
    psmfFail(403, 'Invalid request origin.');
}

try {
    if (session_status() === PHP_SESSION_NONE) {
        session_name('PJMC_STUDENT_SESSION');
        if (!session_start()) throw new RuntimeException('Session unavailable.');
    }
    if (session_name() !== 'PJMC_STUDENT_SESSION') psmfFail(401, 'Student login required.');
    $raw = $_SESSION['student_id'] ?? null;
    $student = (is_int($raw) || is_string($raw))
        ? filter_var($raw, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) : false;
    if ($student === false) psmfFail(401, 'Student login required.');
    psmfRateLimit();
    require_once dirname(__DIR__) . '/config.php';
    if (!isset($conn) || !$conn instanceof PDO) throw new RuntimeException('Database unavailable.');
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $context = psmfContext($conn, $student);
    $enabled = (int)$context['is_enabled'] === 1;
    $groups = [];
    if ($enabled) {
        if (!psmfReady($context)) psmfFail(503, 'Status temporarily unavailable.');
        $rows = psmfRows($conn, $student);
        // Recheck account/config state before disclosing discovery IDs.
        if (psmfContext($conn, $student) !== $context) psmfFail(503, 'Status changed. Refresh and retry.');
        if (count($rows) > PSMF_MAX_ITEMS) psmfFail(503, 'Status list temporarily unavailable.');
        $groups = psmfGroups($rows);
    }
    psmfReply(200, ['success'=>true, 'schema_version'=>1, 'student_uid'=>'student_'.$student,
        'enabled'=>$enabled, 'server_time'=>gmdate('Y-m-d\TH:i:s\Z'), 'groups'=>$groups]);
} catch (Throwable $error) {
    error_log('PJMC Status: student manifest request failed.');
    psmfFail(503, 'Status temporarily unavailable.');
}
