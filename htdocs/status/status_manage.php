<?php
declare(strict_types=1);
/* PJMC Status — 18H.8C.3C. Session-scoped sync, expiry and opt-in retired media cleanup.
 * Keep cleanup switches false until the corresponding live security tests pass.
 */
error_reporting(E_ALL);
ini_set('display_errors', '0');
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['admin_id'])) { header('Location: ../login.php'); exit; }
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
require_once __DIR__ . '/../../config.php';
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Server-side switch, never taken from a request. Set false to pause pilot actions.
const PJMC_MANAGE_ACTIVATED = true;
// Change each to true only after the corresponding live access and hide tests pass.
const PJMC_MANAGE_PHOTO_LIFECYCLE = false;
const PJMC_MANAGE_VIDEO_LIFECYCLE = false;
// Independent destructive-operation gates. Enable only after live lifecycle tests.
const PJMC_MANAGE_PHOTO_CLEANUP = false;
const PJMC_MANAGE_VIDEO_CLEANUP = false;
if (PJMC_MANAGE_ACTIVATED) {
    define('PJMC_STATUS_TEXT_PILOT', true);
    // Deploy the matching 18H.4B Firestore rules before this photo pilot.
    define('PJMC_STATUS_PHOTO_PILOT', true);
    // Enable only after the photo pilot and private media rules are verified.
    define('PJMC_STATUS_VIDEO_PILOT', true);
    define('PJMC_STATUS_PHOTO_LIFECYCLE_PILOT', PJMC_MANAGE_PHOTO_LIFECYCLE);
    define('PJMC_STATUS_VIDEO_LIFECYCLE_PILOT', PJMC_MANAGE_VIDEO_LIFECYCLE);
    define('PJMC_STATUS_PUBLISH_WRITES_ENABLED', true);
    define('PJMC_STATUS_FIRESTORE_WRITES_ENABLED', true);
    define('PJMC_STATUS_LIFECYCLE_WRITES_ENABLED', true);
    define('PJMC_STATUS_EXPIRY_WRITES_ENABLED', true);
    define('PJMC_STATUS_REPUBLISH_WRITES_ENABLED', true);
    define('PJMC_STATUS_DELETE_WRITES_ENABLED', true);
    define('PJMC_STATUS_PHOTO_CLEANUP_ENABLED', PJMC_MANAGE_PHOTO_CLEANUP && PJMC_MANAGE_PHOTO_LIFECYCLE);
    define('PJMC_STATUS_VIDEO_CLEANUP_ENABLED', PJMC_MANAGE_VIDEO_CLEANUP && PJMC_MANAGE_VIDEO_LIFECYCLE);
    define('PJMC_STATUS_EXPIRED_MEDIA_CLEANUP_ENABLED', PJMC_STATUS_PHOTO_CLEANUP_ENABLED || PJMC_STATUS_VIDEO_CLEANUP_ENABLED);
}
// Never claim private media delivery is ready until the student endpoint is tested.

function pjmEscape($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function pjmId($v): int {
    if (!is_int($v) && !is_string($v)) throw new DomainException('Invalid record identity.');
    $id = filter_var($v, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if ($id === false) throw new DomainException('Invalid record identity.');
    return $id;
}
function pjmAdmin(PDO $conn, int $id): bool {
    $s = $conn->prepare('SELECT id FROM admins WHERE id = ? LIMIT 1');
    $s->execute([$id]); $ok = $s->fetchColumn() !== false; $s->closeCursor(); return $ok;
}
function pjmDate($v): string {
    if (!is_string($v) || $v === '') return '—';
    try { return (new DateTimeImmutable($v, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('d M Y, h:i A'); }
    catch (Throwable $e) { return '—'; }
}
function pjmHelpers(): void {
    if (!defined('PJMC_STATUS_PUBLISH_INTERNAL')) define('PJMC_STATUS_PUBLISH_INTERNAL', true);
    if (!defined('PJMC_STATUS_LIFECYCLE_INTERNAL')) define('PJMC_STATUS_LIFECYCLE_INTERNAL', true);
    require_once __DIR__ . '/status_publish_sync.php';
}
function pjmGate(string $action, ?string $type = null): bool {
    if (!PJMC_MANAGE_ACTIVATED || !defined('PJMC_STATUS_TEXT_PILOT') || PJMC_STATUS_TEXT_PILOT !== true) return false;
    if (in_array($action, ['retry','expiry_run','media_scan'], true)) return true;
    if ($action === 'republish' || $action === 'delete') {
        return $type === 'text' || ($type === 'photo' && PJMC_MANAGE_PHOTO_LIFECYCLE
            && defined('PJMC_STATUS_PHOTO_PILOT') && PJMC_STATUS_PHOTO_PILOT === true)
            || ($type === 'video' && PJMC_MANAGE_VIDEO_LIFECYCLE
            && defined('PJMC_STATUS_VIDEO_PILOT') && PJMC_STATUS_VIDEO_PILOT === true);
    }
    return ($type === 'text' || ($type === 'photo' && defined('PJMC_STATUS_PHOTO_PILOT')
        && PJMC_STATUS_PHOTO_PILOT === true) || ($type === 'video'
        && defined('PJMC_STATUS_VIDEO_PILOT') && PJMC_STATUS_VIDEO_PILOT === true))
        && in_array($action, ['publish','hide'], true);
}
/* Automatic retry is opt-in, limited to one due item per visit and five minutes
 * per authenticated admin session. Manual retry remains available. No cron. */
const PJMC_MANAGE_AUTO_INTERVAL = 300;
function pjmAutoRemaining(int $last, int $now): int {
    if ($last <= 0) return 0;
    return max(0, min(PJMC_MANAGE_AUTO_INTERVAL, PJMC_MANAGE_AUTO_INTERVAL - max(0, $now - $last)));
}
/* Select a single verified enabled pilot candidate; advance past blocked rows and
 * resume the scan on the next request. Never accept a client-selected ID. */
function pjmExpiryPick(array $scan): array {
    foreach ($scan['items'] as $index => $item) {
        if ($item['state'] === 'remote_verification_required' && pjmGate('hide', $item['status_type'])) {
            $atEnd = $index === count($scan['items']) - 1 && $scan['next_after_id'] === null;
            return ['candidate'=>$item, 'cursor'=>$atEnd ? 0 : pjmId($item['status_id'])];
        }
    }
    return ['candidate'=>null, 'cursor'=>$scan['next_after_id'] === null ? 0 : pjmId($scan['next_after_id'])];
}
function pjmRunExpiry(PDO $conn): array {
    if (!pjmGate('expiry_run')) throw new DomainException('Expiry check is disabled.');
    pjmHelpers();
    if (!defined('PJMC_STATUS_EXPIRY_INTERNAL')) define('PJMC_STATUS_EXPIRY_INTERNAL', true);
    require_once __DIR__ . '/status_expiry_retirement.php';
    $cursor = max(0, (int)($_SESSION['pjmc_status_expiry_cursor'] ?? 0));
    $scan = pjmcStatusScanExpired($conn, 20, $cursor);
    $pick = pjmExpiryPick($scan);
    // Persist the cursor even on a failed remote attempt, so one conflicting
    // document cannot block all later candidates. A new sweep retries it.
    $_SESSION['pjmc_status_expiry_cursor'] = $pick['cursor'];
    if ($pick['candidate'] === null) {
        $more = $pick['cursor'] > 0 || $cursor > 0;
        return ['state'=>'idle', 'message'=>$more
            ? 'No eligible expired status in this batch. Check again to continue.'
            : 'No eligible expired status.'];
    }
    $item = $pick['candidate'];
    $result = pjmcStatusRetireExpired($conn, pjmId($item['status_id']), pjmId($item['revision']));
    if (($result['state'] ?? null) !== 'retired' || ($result['media_deleted'] ?? null) !== false) {
        throw new RuntimeException('Expiry retirement not confirmed.');
    }
    return ['state'=>'retired', 'message'=>'Expired status retired. Refresh records to see the latest state.'];
}
/* Read-only preview. No provider requests, expiry mutations or deletions.
 * A candidate is not a verified deletion permission. Existing draft cleanup
 * remains in status_manager.php and retains its own consent and cooldown. */
function pjmMediaScanMessage(array $retired, array $uploads): string {
    if (($uploads['dry_run'] ?? null) !== true || ($uploads['deleted'] ?? null) !== 0
        || ($uploads['marked'] ?? null) !== 0 || !is_int($uploads['candidates'] ?? null)
        || $uploads['candidates'] < 0 || $uploads['candidates'] > 3 || count($retired) > 20) {
        throw new RuntimeException('Invalid media scan result.');
    }
    $r = count($retired);
    $u = $uploads['candidates'];
    return 'Media check: ' . ($r === 20 ? '20+' : (string)$r) . ' retired status candidate(s), '
        . ($u === 3 ? '3+' : (string)$u) . ' detached upload candidate(s). Nothing deleted.';
}
function pjmRunMediaScan(PDO $conn): array {
    if (!pjmGate('media_scan') || $conn->inTransaction()) {
        throw new DomainException('Media scan unavailable.');
    }
    pjmHelpers();
    if (!defined('PJMC_STATUS_EXPIRY_INTERNAL')) define('PJMC_STATUS_EXPIRY_INTERNAL', true);
    if (!defined('PJMC_STATUS_VIDEO_CLEANUP_INTERNAL')) define('PJMC_STATUS_VIDEO_CLEANUP_INTERNAL', true);
    require_once __DIR__ . '/status_expired_media_cleanup.php';
    require_once __DIR__ . '/status_video_cleanup.php';
    $retired = pjmcStatusScanRetiredMedia($conn, 20, 0);
    $uploads = pjmcVideoCleanupRun($conn, false, 3);
    return ['state'=>'media_scan', 'message'=>pjmMediaScanMessage($retired, $uploads)];
}
/* A separate consent is required for automatic physical deletion. The previous
 * sync opt-in is not consent to destroy media. No client-provided candidate ID. */
function pjmCleanupType($type): bool {
    return PJMC_MANAGE_ACTIVATED && (
        ($type === 'photo' && PJMC_MANAGE_PHOTO_LIFECYCLE && PJMC_MANAGE_PHOTO_CLEANUP)
        || ($type === 'video' && PJMC_MANAGE_VIDEO_LIFECYCLE && PJMC_MANAGE_VIDEO_CLEANUP));
}
function pjmCleanupAvailable(): bool {
    return pjmCleanupType('photo') || pjmCleanupType('video');
}
function pjmCleanupPick(array $rows, int $limit = 20): array {
    foreach ($rows as $index => $row) {
        if (pjmCleanupType($row['status_type'] ?? null)) {
            $end = $index === count($rows) - 1 && count($rows) < $limit;
            return ['candidate'=>$row,'cursor'=>$end ? 0 : pjmId($row['id'])];
        }
    }
    return ['candidate'=>null,'cursor'=>count($rows) >= $limit ? pjmId($rows[count($rows)-1]['id']) : 0];
}
function pjmRunRetiredCleanup(PDO $conn): array {
    if (!pjmCleanupAvailable() || $conn->inTransaction()) {
        throw new DomainException('Physical media cleanup is disabled.');
    }
    $remaining = pjmAutoRemaining((int)($_SESSION['pjmc_status_media_cleanup_last'] ?? 0), time());
    if ($remaining > 0) return ['state'=>'cooldown','message'=>'Media cleanup check available in ' . (int)ceil($remaining/60) . ' min.'];
    $_SESSION['pjmc_status_media_cleanup_last'] = time();
    pjmHelpers();
    if (!defined('PJMC_STATUS_EXPIRY_INTERNAL')) define('PJMC_STATUS_EXPIRY_INTERNAL', true);
    require_once __DIR__ . '/status_expired_media_cleanup.php';
    $cursor = max(0,(int)($_SESSION['pjmc_status_media_cleanup_cursor'] ?? 0));
    $rows = pjmcStatusScanRetiredMedia($conn,20,$cursor);
    $pick = pjmCleanupPick($rows);
    $_SESSION['pjmc_status_media_cleanup_cursor'] = $pick['cursor'];
    if ($pick['candidate'] === null) return ['state'=>'idle','message'=>'No eligible retired media in this batch.'];
    $row = $pick['candidate'];
    try {
        $result = pjmcStatusCleanupExpiredMedia($conn,pjmId($row['id']),pjmId($row['revision']));
        if (($result['state'] ?? null) !== 'media_cleaned') throw new RuntimeException('Cleanup not acknowledged.');
        return ['state'=>'media_cleaned','message'=>'Retired media cleaned. Status history retained.'];
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log('PJMC Status: retired media cleanup not confirmed.');
        return ['state'=>'cleanup_retry','message'=>'Media cleanup not confirmed. Will recheck on a later sweep.'];
    }
}
function pjmAutoJson(array $body, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}
function pjmFinish(string $message, string $tone, int $id = 0): void {
    $_SESSION['pjmc_status_manage_flash'] = ['message'=>$message,'tone'=>$tone];
    header('Location: status_manage.php' . ($id > 0 ? '?id=' . $id : ''), true, 303); exit;
}
/* Show only known, safe validation messages to the authenticated admin.
 * Do not expose raw database, network, credential or storage errors. */
function pjmActionError(string $action, DomainException $error): string {
    $labels = ['preview'=>'Publication check', 'publish'=>'Publish', 'republish'=>'Republish', 'hide'=>'Hide', 'delete'=>'Delete'];
    $label = $labels[$action] ?? 'Action';
    $message = $error->getMessage();
    $allowed = [
        'Invalid record identity.', 'Status unavailable.',
        'Status changed. Reload and retry.',
        'This action is not available for the current status.',
        'Confirm the action first.', 'Invalid publication settings.',
        'Choose Publish Now and a duration from 1 Hour to 7 Days.',
        'Status lifecycle writes are not enabled yet.',
        'Status synchronization is not enabled yet.',
        'Republishing is not enabled yet.',
        'Republication is not enabled for this type.',
        'Only a current hidden status may be republished.',
        'Previous hide has not been fully acknowledged.',
        'Invalid hide acknowledgement time.',
        'Only a confirmed manual hide with retained media can be republished.',
        'Incomplete hide proof.', 'Invalid hide proof.',
        'Previous publication is not confirmed absent.',
        'Incomplete remote absence verification.',
        'Publication record unavailable.', 'Content version limit reached.',
        'Admin account unavailable.', 'Status configuration unavailable.',
        'Status circle unavailable.', 'Draft changed. Reload and retry.',
        'Synchronize the status configuration first.',
        'Synchronize the status circle first.',
        'Synchronize the status configuration and circle first.',
        'Status configuration or circle unavailable.',
        'Status system or circle unavailable.',
        'Status circle changed. Reload and retry.',
        'Invalid schedule date or time.', 'Invalid schedule setting.',
        'Schedule date is outside the supported range.',
        'Scheduled start must be in the future.',
        'Choose a valid publication time.', 'Choose a valid expiry option.',
        'Expiry must be after the start time.',
        'Invalid publication identity or revision.',
        'Publication revision limit reached.', 'Invalid publication schedule.',
        'Only saved unpublished drafts can be checked.',
        'Status text is required.', 'Invalid text value.', 'Invalid text characters.',
        'Text cannot exceed 150 characters.', 'Text cannot exceed 255 characters.',
        'Text cannot exceed 2000 characters.',
        'Display duration must be between 3 and 120 seconds.',
        'Invalid header settings.', 'Invalid display order.',
        'Invalid permanent status setting.', 'Invalid saved schedule date.',
        'Permanent status cannot have an expiry date.',
        'Expiry must be in the future and after the start time.',
        'This draft requires the extended audience or action editor.',
        'Invalid publication payload.', 'Unknown publication fields.',
        'Invalid publication string.', 'Invalid publication flag.', 'Invalid publication number.',
        'Publication record changed.', 'Publication content changed.',
        'Publication media changed.', 'Invalid publication duration.',
        'Unsupported publication audience or action.', 'Unexpected text media.',
        'Publication media revision changed.', 'Invalid publication document.',
        'Invalid publication identity.', 'Invalid media version.',
        'Private media is required.', 'Private media identity mismatch.',
        'Photo metadata mismatch.', 'Invalid photo metadata.',
        'Invalid video publication metadata.', 'Invalid video duration.',
        'Video duration must be automatic.', 'Supabase storage is required.',
        'Saved video changed. Upload a new verified video.',
        'Publishing is not enabled yet.', 'Invalid draft identity.',
        'Status not found.', 'Enable the Status System first.',
        'Choose an active status circle.', 'Draft changed. Reload and try again.',
        'This status type is not supported yet.',
        'Previously synchronized status requires the publishing manager.',
        'Unexpected media on text status.', 'Save the private media first.',
        'Save a photo before publishing.', 'Saved image is missing or invalid.',
        'Saved image dimensions are invalid.', 'Photo metadata does not match the saved draft.',
        'Save a verified Supabase video before publishing.',
        'Saved video verification is invalid.', 'Capture and save the video thumbnail first.',
        'Stored video has changed. Replace and verify it again.',
        'Draft or configuration changed. Reload and try again.',
        'Draft or synchronization changed. Reload and retry.',
        'This status is not eligible for publication preview.'
    ];
    if (in_array($message, $allowed, true)) return $label . ' rejected: ' . $message;
    $reference = basename($error->getFile()) . ':' . $error->getLine();
    error_log('PJMC Status: unclassified ' . $label . ' validation at ' . $reference);
    return $label . ' validation rejected. Diagnostic: ' . $reference;
}
function pjmScheduleInput(array $post): array {
    $input = [];
    foreach (['start_mode','expiry_mode','starts_at_ist','expires_at_ist'] as $key) {
        $value = $post[$key] ?? '';
        if (!is_string($value) || strlen($value) > 32) throw new DomainException('Invalid publication settings.');
        $input[$key] = $value;
    }
    // Inactive fields are not used, including when JS is unavailable.
    if ($input['start_mode'] === 'now') $input['starts_at_ist'] = '';
    if ($input['expiry_mode'] !== 'custom') $input['expires_at_ist'] = '';
    return $input;
}
function pjmReceiptReason($payload): string {
    if (!is_string($payload)) return '';
    $data = json_decode($payload, true, 64);
    return is_array($data) && is_string($data['reason'] ?? null) ? $data['reason'] : '';
}
function pjmActions(array $r): array {
    if (!in_array($r['status_type'], ['text','photo','video'], true) || $r['deleted_at'] !== null) return [];
    if ($r['publish_state'] === 'draft') return $r['queue_id'] === null ? ['publish'] : [];
    $ack = $r['sync_state'] === 'synced' && (string)$r['queue_revision'] === (string)$r['revision']
        && (string)$r['applied_revision'] === (string)$r['revision'] && $r['locked_at'] === null && $r['lock_token'] === null;
    if (!$ack) return [];
    if ($r['publish_state'] === 'published' && $r['operation'] === 'upsert') return ['hide'];
    if ($r['publish_state'] === 'hidden' && $r['operation'] === 'delete') {
        if ($r['receipt_reason'] === 'admin_hidden') return ['republish','delete'];
        if ($r['receipt_reason'] === 'expired') return ['delete'];
    }
    return [];
}
function pjmState(array $r): string {
    if ($r['publish_state'] !== 'published') return ucfirst((string)$r['publish_state']);
    if ($r['expires_at'] !== null && $r['expires_at'] <= $r['db_now']) return 'Expired';
    if ($r['starts_at'] !== null && $r['starts_at'] > $r['db_now']) return 'Scheduled';
    if ((int)$r['group_active'] !== 1 || $r['group_deleted'] !== null) return 'Inactive circle';
    if ($r['starts_at'] === null) return 'Unavailable';
    return 'Published'; // Local lifecycle, not a claim of student delivery.
}
function pjmSelectSql(): string {
    return "SELECT i.id,i.revision,i.status_type,i.title,i.content,i.caption,i.publish_state,i.deleted_at,
        i.starts_at,i.expires_at,i.is_permanent,i.updated_at,g.name AS group_name,g.is_active AS group_active,
        g.deleted_at AS group_deleted,q.id AS queue_id,q.revision AS queue_revision,q.applied_revision,
        q.sync_state,q.operation,q.locked_at,q.lock_token,q.next_retry_at,q.attempts,
        CASE WHEN q.operation = 'delete' THEN q.payload ELSE NULL END AS receipt_payload,
        UTC_TIMESTAMP() AS db_now FROM pjmc_status_items i
        JOIN pjmc_status_groups g ON g.id = i.group_id
        LEFT JOIN pjmc_status_sync_queue q ON q.entity_type = 'item' AND q.entity_key = CAST(i.id AS CHAR)";
}
function pjmPrepareRow(array $r): array {
    $r['receipt_reason'] = pjmReceiptReason($r['receipt_payload']); unset($r['receipt_payload']); return $r;
}
function pjmLoad(PDO $conn, int $id): array {
    $s = $conn->prepare(pjmSelectSql().' WHERE i.id = ? AND i.deleted_at IS NULL LIMIT 1');
    $s->execute([$id]); $r = $s->fetch(PDO::FETCH_ASSOC); $s->closeCursor();
    if (!is_array($r)) throw new DomainException('Status unavailable.');
    return pjmPrepareRow($r);
}
function pjmTitle(array $r): string {
    foreach (['title','content','caption'] as $key) {
        $t = trim((string)$r[$key]);
        if ($t !== '') {
            $t = preg_replace('/\s+/u',' ',$t) ?? $t;
            if (preg_match('/\A.{0,95}/us',$t,$m)) return $m[0] . ($m[0] !== $t ? '…' : '');
        }
    }
    return ucfirst((string)$r['status_type']).' Status';
}
try { $adminId = pjmId($_SESSION['admin_id']); if (!pjmAdmin($conn,$adminId)) throw new DomainException('Admin login required.'); }
catch (DomainException $e) { http_response_code(403); exit('Admin login required.'); }
catch (Throwable $e) { http_response_code(503); exit('Status management unavailable.'); }
if (($_SESSION['pjmc_status_manage_admin'] ?? null) !== $adminId || !is_string($_SESSION['pjmc_status_manage_csrf'] ?? null)) {
    $_SESSION['pjmc_status_manage_admin'] = $adminId;
    $_SESSION['pjmc_status_manage_csrf'] = bin2hex(random_bytes(32));
    unset($_SESSION['pjmc_status_manage_flash'], $_SESSION['pjmc_status_auto_sync_enabled'],
        $_SESSION['pjmc_status_auto_sync_last_run'], $_SESSION['pjmc_status_expiry_cursor'],
        $_SESSION['pjmc_status_media_cleanup_enabled'], $_SESSION['pjmc_status_media_cleanup_last'],
        $_SESSION['pjmc_status_media_cleanup_cursor']);
}
$csrf = $_SESSION['pjmc_status_manage_csrf'];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'POST') {
    $token = $_POST['csrf_token'] ?? null;
    if (!is_string($token) || !hash_equals($csrf,$token)) { http_response_code(403); exit('Invalid request.'); }
    $action = $_POST['action'] ?? '';
    if (in_array($action, ['media_cleanup_enable','media_cleanup_pause','media_cleanup_run'], true)) {
        if ($action === 'media_cleanup_pause') {
            unset($_SESSION['pjmc_status_media_cleanup_enabled']);
            pjmFinish('Automatic media cleanup paused.', 'success');
        }
        if (!pjmCleanupAvailable()) { http_response_code(403); exit('Physical media cleanup is disabled.'); }
        if (($_POST['confirm'] ?? '') !== '1') pjmFinish('Confirm media deletion first.', 'warning');
        if ($action === 'media_cleanup_enable') {
            $_SESSION['pjmc_status_media_cleanup_enabled'] = true;
            pjmFinish('Automatic media cleanup enabled for this session. Enable auto sync to run on visits.', 'success');
        }
        try {
            $cleanup = pjmRunRetiredCleanup($conn);
            pjmFinish($cleanup['message'], $cleanup['state'] === 'cleanup_retry' ? 'warning' : 'success');
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            error_log('PJMC Status: media cleanup request failed.');
            pjmFinish('Media cleanup unavailable. Retry later.', 'warning');
        }
    }
    if (in_array($action, ['auto_sync_enable','auto_sync_pause','auto_sync_run'], true)) {
        if (!pjmGate('retry')) pjmAutoJson(['success'=>false,'message'=>'Automatic sync unavailable.'],403);
        if ($action !== 'auto_sync_run') {
            $_SESSION['pjmc_status_auto_sync_enabled'] = $action === 'auto_sync_enable';
            pjmFinish($action === 'auto_sync_enable' ? 'Automatic sync enabled for this session.' : 'Automatic sync paused.', 'success');
        }
        if (($_SESSION['pjmc_status_auto_sync_enabled'] ?? false) !== true) {
            pjmAutoJson(['success'=>false,'message'=>'Automatic sync is paused.'],403);
        }
        $now = time();
        $remaining = pjmAutoRemaining((int)($_SESSION['pjmc_status_auto_sync_last_run'] ?? 0), $now);
        if ($remaining > 0) pjmAutoJson(['success'=>true,'state'=>'cooldown','message'=>'Next check available in ' . (int)ceil($remaining / 60) . ' min.']);
        // Keep the session locked during this bounded request. The worker also
        // locks the item and queue in MySQL for cross-session concurrency.
        $_SESSION['pjmc_status_auto_sync_last_run'] = $now;
        try {
            pjmHelpers();
            require_once __DIR__ . '/status_publish_worker.php';
            $result = pjmcStatusRunPublishSync($conn,true);
            if ($result['delivered'] || $result['already_delivered']) {
                pjmAutoJson(['success'=>true,'state'=>'synced','message'=>'Status synchronized. Refresh records to see the latest state.']);
            }
            if ($result['retry']) pjmAutoJson(['success'=>true,'state'=>'retry','message'=>'Sync failed. Retry is scheduled.']);
            // Only run expiry when no publication was attempted: at most one remote job per visit.
            if ($result['candidates'] === 0) {
                $expiry = pjmRunExpiry($conn);
                // Scan media only when no remote sync/retirement job was completed.
                if ($expiry['state'] === 'idle') {
                    if (pjmCleanupAvailable() && ($_SESSION['pjmc_status_media_cleanup_enabled'] ?? false) === true) {
                        $media = pjmRunRetiredCleanup($conn);
                        $expiry['state'] = $media['state'];
                    } else {
                        $media = pjmRunMediaScan($conn);
                    }
                    $expiry['message'] .= ' ' . $media['message'];
                }
                pjmAutoJson(['success'=>true] + $expiry);
            }
            pjmAutoJson(['success'=>true,'state'=>'idle','message'=>'No sync completed. Check again on a later visit.']);
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            error_log('PJMC Status: automatic pilot sync or expiry check failed.');
            pjmAutoJson(['success'=>false,'message'=>'Automatic sync unavailable.'],503);
        }
    }
    if (!is_string($action) || !in_array($action,['preview','publish','hide','republish','delete','retry','expiry_run','media_scan'],true)) { http_response_code(400); exit('Invalid action.'); }
    // Reject forged requests before reading helpers or executing mutations.
    if (!in_array($action, ['preview','publish','hide','republish','delete','retry','expiry_run','media_scan'], true) || (in_array($action, ['retry','expiry_run','media_scan'], true) && !pjmGate($action))) { http_response_code(403); exit('This action is not enabled in the current pilot.'); }
    $id = 0;
    try {
        if ($action === 'media_scan') {
            $media = pjmRunMediaScan($conn);
            pjmFinish($media['message'], 'success');
        }
        if ($action === 'expiry_run') {
            $expiry = pjmRunExpiry($conn);
            pjmFinish($expiry['message'], 'success');
        }
        if ($action === 'retry') {
            pjmHelpers(); require_once __DIR__ . '/status_publish_worker.php';
            $result = pjmcStatusRunPublishSync($conn,true);
            pjmFinish($result['delivered'] || $result['already_delivered'] ? 'Status synchronized.' : ($result['retry'] ? 'Sync failed. Retry is scheduled.' : 'No eligible sync item.'), $result['retry'] ? 'warning' : 'success');
        }
        $id = pjmId($_POST['id'] ?? null); $revision = pjmId($_POST['revision'] ?? null);
        $row = pjmLoad($conn,$id);
        if ((string)$row['revision'] !== (string)$revision) throw new DomainException('Status changed. Reload and retry.');
        $allowed = pjmActions($row);
        if ($action === 'preview') {
            pjmHelpers();
            $input = pjmScheduleInput($_POST);
            if ($input['start_mode'] !== 'now' || !in_array($input['expiry_mode'], ['1h','6h','12h','24h','48h','7d'], true)) throw new DomainException('Choose Publish Now and a duration from 1 Hour to 7 Days.');
            if (in_array('publish',$allowed,true)) {
                $plan = pjmcStatusPreparePublishPlan($conn,$id,$revision,$adminId,$input);
                $schedule = $plan['schedule']; $message = 'Publication checks passed. Not published.';
            } elseif (in_array('republish',$allowed,true)) {
                $schedule = pjmcStatusBuildSchedule($input,pssNow());
                $message = 'Schedule checks passed. Media and remote proof will be verified during republish. Not published.';
            } else throw new DomainException('This status is not eligible for publication preview.');
            pjmFinish($message . "\nStarts: " . pjmDate($schedule['starts_at']) . ' IST' . "\nExpires: " . ($schedule['expires_at'] === null ? 'Never (Permanent)' : pjmDate($schedule['expires_at']).' IST'),'success',$id);
        }
        if (!pjmGate($action, $row['status_type']) || !in_array($action,$allowed,true)) throw new DomainException('This action is not available for the current status.');
        if (($_POST['confirm'] ?? '') !== '1') throw new DomainException('Confirm the action first.');
        pjmHelpers();
        switch ($action) {
            case 'publish':
                require_once __DIR__ . '/status_publish_transaction.php';
                $input = pjmScheduleInput($_POST);
                if ($input['start_mode'] !== 'now' || !in_array($input['expiry_mode'], ['1h','6h','12h','24h','48h','7d'], true)) throw new DomainException('Choose Publish Now and a duration from 1 Hour to 7 Days.');
                pjmcStatusCommitPublish($conn,$id,$revision,$adminId,$input);
                pjmFinish('Publication queued. Automatic sync can deliver it on a later eligible visit; manual retry is also available.','success',$id); break;
            case 'republish':
                require_once __DIR__ . '/status_republish.php';
                $input = pjmScheduleInput($_POST);
                if ($input['start_mode'] !== 'now' || !in_array($input['expiry_mode'], ['1h','6h','12h','24h','48h','7d'], true)) throw new DomainException('Choose Publish Now and a duration from 1 Hour to 7 Days.');
                pjmcStatusRepublish($conn,$id,$revision,$adminId,$input);
                pjmFinish('Republication queued. Firebase sync pending.','success',$id); break;
            case 'hide':
                require_once __DIR__ . '/status_lifecycle.php';
                pjmcStatusHidePublished($conn,$id,$revision,$adminId);
                pjmFinish('Status hidden. Media retained.','success',$id); break;
            case 'delete':
                require_once __DIR__ . '/status_delete.php';
                pjmcStatusDeletePublished($conn,$id,$revision,$adminId);
                pjmFinish('Status removed. Views and responses retained. Physical media cleanup is separate.','success'); break;
        }
    } catch (DomainException $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        if (in_array($action, ['preview','publish','republish','hide','delete'], true)) {
            pjmFinish(pjmActionError($action,$e), 'warning', $id);
        }
        pjmFinish($action === 'media_scan' ? 'Media check unavailable.' : ($action === 'expiry_run' ? 'Expiry check rejected. Verify the current revision and synchronization.' : 'Action rejected. Verify the status revision, duration, circle and synchronization.'),'warning',$id);
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log('PJMC Status: management action failed.');
        pjmFinish('Unable to complete the request. Refresh and retry.','warning',$id);
    }
}
if ($method !== 'GET') { header('Allow: GET, POST'); http_response_code(405); exit; }
$flash = $_SESSION['pjmc_status_manage_flash'] ?? null; unset($_SESSION['pjmc_status_manage_flash']);
$filter = $_GET['state'] ?? 'all';
if (!in_array($filter,['all','draft','published','hidden','pending'],true)) $filter = 'all';
$page = filter_var($_GET['page'] ?? '1',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]) ?: 1;
$rows = []; $selected = null; $more = false; $error = '';
try {
    $where = ' WHERE i.deleted_at IS NULL'; $params = [];
    if ($filter === 'pending') $where .= " AND q.sync_state IN ('pending','failed','processing')";
    elseif ($filter !== 'all') { $where .= ' AND i.publish_state = ?'; $params[] = $filter; }
    $s = $conn->prepare(pjmSelectSql().$where.' ORDER BY i.updated_at DESC,i.id DESC LIMIT 26 OFFSET '.(($page-1)*25));
    $s->execute($params); $rows = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
    $more = count($rows)>25; $rows = array_map('pjmPrepareRow',array_slice($rows,0,25));
    if (isset($_GET['id'])) $selected = pjmLoad($conn,pjmId($_GET['id']));
} catch (DomainException $e) { $error = $e->getMessage(); }
catch (Throwable $e) { $error = 'Status records unavailable.'; error_log('PJMC Status: management list failed.'); }
$autoSyncEnabled = pjmGate('retry') && ($_SESSION['pjmc_status_auto_sync_enabled'] ?? false) === true;
$selectedActions = $selected === null ? [] : pjmActions($selected);
$scheduleAction = in_array('publish',$selectedActions,true) ? 'publish' : (in_array('republish',$selectedActions,true) ? 'republish' : '');
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Manage Status | PJMC</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<link rel="stylesheet" href="../assets/css/admin.css">
<style>
.pjm-page{max-width:1440px;margin:12px auto 30px;padding:12px;color:#283952;font-family:"Segoe UI",Arial,sans-serif}.pjm-page *{box-sizing:border-box}.pjm-shell{background:#eaf0f8;padding:24px;border-radius:26px}.pjm-panel{background:#f3f6fc;border:1px solid white;border-radius:21px;box-shadow:7px 7px 18px #cbd5e580,-7px -7px 18px #ffffffb0;padding:20px;margin-bottom:18px}.pjm-head,.pjm-toolbar,.pjm-actions,.pjm-fields{display:flex;align-items:center;gap:12px;flex-wrap:wrap}.pjm-head{justify-content:space-between}.pjm-head h1{font-size:25px;font-weight:750;margin:0}.pjm-panel h2{font-size:17px;font-weight:700;margin:0 0 14px}.pjm-muted{color:#73829a;font-size:12px}.pjm-button{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:10px 14px;border:0;border-radius:12px;background:#e1e9fa;color:#526ed5;font-size:13px;font-weight:650;text-decoration:none;cursor:pointer}.pjm-button:hover{color:#526ed5}.pjm-primary{background:#526ed5;color:white}.pjm-primary:hover{color:white}.pjm-danger{background:#f2dfe5;color:#bf5669}.pjm-button:disabled{opacity:.48;cursor:not-allowed}.pjm-note{padding:12px 14px;border-radius:12px;background:#e5ebf7;color:#526ed5;font-size:13px;white-space:pre-line;margin-bottom:14px}.pjm-note.warning{background:#f7ebd5;color:#986f2b}.pjm-note.success{background:#dff0e9;color:#278f6d}.pjm-scroll{overflow-x:auto}.pjm-table{width:100%;border-collapse:collapse;font-size:13px}.pjm-table th{background:#e5ecf8;text-align:left;color:#73829a;font-size:12px}.pjm-table td,.pjm-table th{padding:13px 10px;border-bottom:1px solid #dde5f1}.pjm-table td{vertical-align:middle}.pjm-table td:first-child{min-width:190px;max-width:340px;overflow-wrap:anywhere}.pjm-pill{display:inline-block;border-radius:8px;padding:5px 9px;background:#e1e9fa;color:#526ed5;font-size:11px;font-weight:650}.pjm-fields{align-items:flex-end;margin:12px 0}.pjm-field{flex:1 1 200px}.pjm-field label{display:block;font-size:12px;font-weight:650;margin-bottom:7px}.pjm-input{width:100%;min-width:0;border:1px solid #dce5f1;background:#eaf0f8;padding:10px;border-radius:12px;color:inherit;font:inherit;font-size:13px}.pjm-confirm{display:flex;gap:8px;align-items:center;font-size:12px;margin:12px 0}.pjm-facts{display:flex;gap:14px;flex-wrap:wrap;margin-bottom:16px;font-size:13px}.pjm-facts div{flex:1 1 140px}.pjm-facts strong{display:block;margin-top:3px}.pjm-actionform{padding:12px;background:#eaf0f8;border-radius:12px;flex:1 1 200px}.pjm-actionform p{font-size:12px;margin:0 0 8px;color:#73829a}.pjm-footer{text-align:center;font-size:12px;color:#73829a}.pjm-pagination{display:flex;justify-content:space-between;margin-top:14px;align-items:center}.pjm-empty{padding:25px;text-align:center;color:#73829a}.pjm-page [hidden]{display:none!important}@media(max-width:700px){.pjm-page{padding:5px}.pjm-shell{padding:12px;border-radius:20px}.pjm-panel{padding:14px;border-radius:16px}.pjm-head h1{font-size:22px}.pjm-fields{gap:9px}.pjm-table td,.pjm-table th{padding:10px 8px}}@media(prefers-reduced-motion:reduce){.pjm-page *{animation:none!important;transition:none!important}}
</style></head><body>
<?php require __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-content"><?php require __DIR__ . '/../includes/topbar.php'; ?>
<main class="pjm-page"><div class="pjm-shell">
<header class="pjm-panel pjm-head"><div><h1><i class="fa-solid fa-layer-group" aria-hidden="true"></i> Manage Status</h1><span class="pjm-muted">Publication &amp; synchronization</span></div><div class="pjm-actions"><a class="pjm-button" href="status_arrange.php"><i class="fa-solid fa-arrow-down-up-across-line" aria-hidden="true"></i> Arrange Status</a><a class="pjm-button" href="status_manager.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Status Manager</a></div></header>
<?php if (PJMC_MANAGE_ACTIVATED): ?><div class="pjm-note">Text, photo and video: Publish Now · 1 Hour to 7 Days. Use non-sensitive test content; eligible students may read it. Republish after manual hide; delete only after confirmed removal. Photo lifecycle: <?= PJMC_MANAGE_PHOTO_LIFECYCLE ? 'enabled' : 'paused' ?>. Video lifecycle: <?= PJMC_MANAGE_VIDEO_LIFECYCLE ? 'enabled' : 'paused' ?>. Physical cleanup: <?= pjmCleanupAvailable() ? 'available with confirmation' : 'paused' ?>.</div><?php else: ?><div class="pjm-note">Preview only. Publishing and lifecycle actions are not enabled.</div><?php endif; ?>
<?php if (is_array($flash)): ?><div class="pjm-note <?= pjmEscape($flash['tone']) ?>" role="status"><?= pjmEscape($flash['message']) ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="pjm-note warning" role="alert"><?= pjmEscape($error) ?></div><?php endif; ?>
<?php if (pjmGate('retry')): ?>
<section class="pjm-panel" aria-labelledby="pjmAutoHeading">
<div class="pjm-head"><div><h2 id="pjmAutoHeading" style="margin-bottom:5px">Automatic Sync &amp; Cleanup</h2><span id="pjmAutoState" class="pjm-muted" role="status" aria-live="polite"><?= $autoSyncEnabled ? 'Checking on visits' : 'Paused' ?></span></div>
<form id="pjmAutoForm" method="post" action="status_manage.php" data-enabled="<?= $autoSyncEnabled ? '1' : '0' ?>">
<input type="hidden" name="csrf_token" value="<?= pjmEscape($csrf) ?>">
<button class="pjm-button" type="submit" name="action" value="<?= $autoSyncEnabled ? 'auto_sync_pause' : 'auto_sync_enable' ?>"><?= $autoSyncEnabled ? 'Pause' : 'Enable auto sync' ?></button>
</form></div>
<form method="post" action="status_manage.php" style="margin-top:12px">
<input type="hidden" name="csrf_token" value="<?= pjmEscape($csrf) ?>">
<button class="pjm-button" type="submit" name="action" value="expiry_run"><i class="fa-solid fa-clock" aria-hidden="true"></i> Check Expired Status</button>
<button class="pjm-button" type="submit" name="action" value="media_scan"><i class="fa-solid fa-database" aria-hidden="true"></i> Check Media Cleanup</button>
</form>
<?php if (pjmCleanupAvailable()): ?>
<form method="post" action="status_manage.php" style="margin-top:12px">
<input type="hidden" name="csrf_token" value="<?= pjmEscape($csrf) ?>">
<p class="pjm-muted">Retired media only. Deletion is permanent; status history is retained. Automatic cleanup runs on visits with auto sync enabled.</p>
<label class="pjm-confirm"><input type="checkbox" name="confirm" value="1"> Confirm permanent deletion of eligible retired media</label>
<button class="pjm-button pjm-danger" name="action" value="media_cleanup_run">Run Media Cleanup</button>
<?php if (($_SESSION['pjmc_status_media_cleanup_enabled'] ?? false) !== true): ?>
<button class="pjm-button" name="action" value="media_cleanup_enable">Enable auto media cleanup</button>
<?php else: ?>
<button class="pjm-button" name="action" value="media_cleanup_pause">Pause media cleanup</button>
<?php endif; ?></form>
<?php else: ?><p class="pjm-muted" style="margin:10px 0 0">Media check only. Published media deletion is disabled.</p><?php endif; ?></section>
<?php endif; ?>
<?php if ($selected !== null): ?>
<section class="pjm-panel" aria-labelledby="pjmSelected"><div class="pjm-head"><h2 id="pjmSelected"><?= pjmEscape(pjmTitle($selected)) ?></h2><a class="pjm-button" href="status_manage.php">Close</a></div>
<div class="pjm-facts"><div><span class="pjm-muted">Circle</span><strong><?= pjmEscape($selected['group_name']) ?></strong></div><div><span class="pjm-muted">Status</span><strong><?= pjmEscape(pjmState($selected)) ?></strong></div><div><span class="pjm-muted">Starts (IST)</span><strong><?= pjmEscape(pjmDate($selected['starts_at'])) ?></strong></div><div><span class="pjm-muted">Expires (IST)</span><strong><?= (int)$selected['is_permanent']===1?'Never':pjmEscape(pjmDate($selected['expires_at'])) ?></strong></div><div><span class="pjm-muted">Firebase sync</span><strong><?= pjmEscape($selected['sync_state']===null?'Not queued':ucfirst($selected['sync_state'])) ?></strong></div></div>
<?php if ($selected['publish_state']==='draft'): ?><a class="pjm-button" href="status_editor.php?id=<?= (int)$selected['id'] ?>"><i class="fa-solid fa-pen" aria-hidden="true"></i> Edit Draft</a><?php endif; ?>
<?php if ($scheduleAction !== ''): ?>
<form id="pjmSchedule" method="post" action="status_manage.php">
<input type="hidden" name="csrf_token" value="<?= pjmEscape($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$selected['id'] ?>"><input type="hidden" name="revision" value="<?= (int)$selected['revision'] ?>">
<div class="pjm-fields"><div class="pjm-field"><label for="pjmStartMode">Publish</label><select class="pjm-input" id="pjmStartMode" name="start_mode"><option value="now">Publish Now</option></select></div><div class="pjm-field" id="pjmStartWrap"><label for="pjmStart">Start (IST)</label><input class="pjm-input" id="pjmStart" type="datetime-local" name="starts_at_ist" step="60"></div>
<div class="pjm-field"><label for="pjmExpiryMode">Duration</label><select class="pjm-input" id="pjmExpiryMode" name="expiry_mode"><?php foreach (['1h'=>'1 Hour','6h'=>'6 Hours','12h'=>'12 Hours','24h'=>'24 Hours','48h'=>'48 Hours','7d'=>'7 Days'] as $v=>$label): ?><option value="<?= pjmEscape($v) ?>" <?= $v==='24h'?'selected':'' ?>><?= pjmEscape($label) ?></option><?php endforeach; ?></select></div><div class="pjm-field" id="pjmExpiryWrap"><label for="pjmExpiry">Expiry (IST)</label><input class="pjm-input" id="pjmExpiry" type="datetime-local" name="expires_at_ist" step="60"></div></div>
<?php if (pjmGate($scheduleAction, $selected['status_type'])): ?><label class="pjm-confirm"><input type="checkbox" name="confirm" value="1"> Confirm publication to eligible students.</label><?php endif; ?>
<div class="pjm-actions"><button class="pjm-button" type="submit" name="action" value="preview"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i> <?= $scheduleAction==='republish'?'Check Schedule':'Check Publication' ?></button><button class="pjm-button pjm-primary" type="submit" name="action" value="<?= pjmEscape($scheduleAction) ?>" <?= pjmGate($scheduleAction, $selected['status_type'])?'':'disabled' ?>><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> <?= $scheduleAction==='republish'?'Republish':'Publish' ?></button></div>
</form>
<?php endif; ?>
<div class="pjm-actions" style="margin-top:14px">
<?php foreach (['hide'=>'Hide','delete'=>'Delete'] as $action=>$label): if (!in_array($action,$selectedActions,true)) continue; ?>
<form class="pjm-actionform" method="post" action="status_manage.php"><input type="hidden" name="csrf_token" value="<?= pjmEscape($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$selected['id'] ?>"><input type="hidden" name="revision" value="<?= (int)$selected['revision'] ?>"><input type="hidden" name="action" value="<?= pjmEscape($action) ?>"><p><?= $action==='hide'?'Hide from students; retain media.':'Remove permanently; retain views and responses.' ?></p><?php if (pjmGate($action, $selected['status_type'])): ?><label class="pjm-confirm"><input type="checkbox" name="confirm" value="1" required> Confirm <?= pjmEscape(strtolower($label)) ?></label><?php endif; ?><button class="pjm-button <?= $action==='delete'?'pjm-danger':'' ?>" <?= pjmGate($action, $selected['status_type'])?'':'disabled' ?>><i class="fa-solid <?= $action==='hide'?'fa-eye-slash':'fa-trash' ?>" aria-hidden="true"></i> <?= pjmEscape($label) ?></button></form>
<?php endforeach; ?>
</div>
<?php if ($selectedActions===[]): ?><div class="pjm-note">No lifecycle action available for this status. Check synchronization first.</div><?php endif; ?>
</section><?php endif; ?>
<section class="pjm-panel"><div class="pjm-head"><h2>Status Records</h2><form method="post" action="status_manage.php"><input type="hidden" name="csrf_token" value="<?= pjmEscape($csrf) ?>"><input type="hidden" name="action" value="retry"><button class="pjm-button" <?= pjmGate('retry')?'':'disabled' ?>><i class="fa-solid fa-rotate" aria-hidden="true"></i> Retry Next Due Sync</button></form></div>
<form class="pjm-toolbar" method="get" action="status_manage.php" style="margin-bottom:14px"><label for="pjmFilter" class="pjm-muted">Filter</label><select class="pjm-input" style="width:auto" name="state" id="pjmFilter"><?php foreach (['all'=>'All','draft'=>'Drafts','published'=>'Published','hidden'=>'Hidden','pending'=>'Sync Pending'] as $v=>$label): ?><option value="<?= pjmEscape($v) ?>" <?= $filter===$v?'selected':'' ?>><?= pjmEscape($label) ?></option><?php endforeach; ?></select><button class="pjm-button">Apply</button><a class="pjm-button" href="status_manage.php">Refresh</a></form>
<?php if ($rows===[]): ?><div class="pjm-empty">No status records found.</div><?php else: ?><div class="pjm-scroll"><table class="pjm-table"><thead><tr><th>Status</th><th>State</th><th>Expiry (IST)</th><th>Sync</th><th>Action</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><strong><?= pjmEscape(pjmTitle($r)) ?></strong><br><span class="pjm-muted"><?= pjmEscape($r['group_name'].' · '.ucfirst($r['status_type'])) ?></span></td><td><span class="pjm-pill"><?= pjmEscape(pjmState($r)) ?></span></td><td><?= (int)$r['is_permanent']===1?'Never':pjmEscape(pjmDate($r['expires_at'])) ?></td><td><?= pjmEscape($r['sync_state']===null?'Not queued':ucfirst($r['sync_state'])) ?><?php if ($r['next_retry_at']!==null): ?><br><span class="pjm-muted"><?= pjmEscape(pjmDate($r['next_retry_at'])) ?></span><?php endif; ?></td><td><a class="pjm-button" href="status_manage.php?id=<?= (int)$r['id'] ?>">Manage</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
<div class="pjm-pagination"><?php if ($page>1): ?><a class="pjm-button" href="?state=<?= pjmEscape($filter) ?>&amp;page=<?= $page-1 ?>">Previous</a><?php else: ?><span></span><?php endif; ?><span class="pjm-muted">Page <?= $page ?></span><?php if ($more && $page<100000): ?><a class="pjm-button" href="?state=<?= pjmEscape($filter) ?>&amp;page=<?= $page+1 ?>">Next</a><?php else: ?><span></span><?php endif; ?></div>
</section><div class="pjm-footer">PJMC Status</div></div></main></div>
<script>
(function(){'use strict';const f=document.getElementById('pjmSchedule');if(!f)return;const start=f.elements.start_mode,expiry=f.elements.expiry_mode,s=f.elements.starts_at_ist,e=f.elements.expires_at_ist;function refresh(){const a=start.value==='schedule',b=expiry.value==='custom';document.getElementById('pjmStartWrap').hidden=!a;s.disabled=!a;s.required=a;document.getElementById('pjmExpiryWrap').hidden=!b;e.disabled=!b;e.required=b;}start.addEventListener('change',refresh);expiry.addEventListener('change',refresh);refresh();})();
</script>
<script>
(function(){
    'use strict';
    const form=document.getElementById('pjmAutoForm'), state=document.getElementById('pjmAutoState');
    if(!form||!state||form.dataset.enabled!=='1')return;
    let started=false;
    function run(){
        if(started||document.visibilityState==='hidden')return;
        started=true;
        const body=new URLSearchParams();
        body.set('action','auto_sync_run');
        body.set('csrf_token',form.elements.csrf_token.value);
        state.textContent='Checking sync…';
        fetch('status_manage.php',{method:'POST',credentials:'same-origin',cache:'no-store',body:body})
            .then(async function(response){
                const data=await response.json();
                if(!response.ok||data.success!==true||typeof data.message!=='string')throw new Error('Sync unavailable');
                state.textContent=data.message;
            }).catch(function(){state.textContent='Automatic sync unavailable. Manual retry is available.';});
    }
    document.addEventListener('visibilitychange',run);
    run();
})();
</script></body></html>
