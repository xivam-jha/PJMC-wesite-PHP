<?php

declare(strict_types=1);

/*
 * PJMC Native Status System
 * Part 18H.7D — management console link; existing automatic cleanup retained
 * Main Status Admin Dashboard
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../../config.php';

$conn->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);


/* =====================================================
   HTML ESCAPE
   ===================================================== */

function psmEscape($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}


/* =====================================================
   FORMAT NUMBERS
   ===================================================== */

function psmNumber($value): string
{
    return $value === null
        ? '—'
        : number_format((int)$value);
}


/* =====================================================
   FORMAT UTC DATE TO IST
   ===================================================== */

function psmDate($value): string
{
    if (empty($value)) {
        return '—';
    }

    try {

        $date = new DateTimeImmutable(
            (string)$value,
            new DateTimeZone('UTC')
        );

        return $date
            ->setTimezone(
                new DateTimeZone('Asia/Kolkata')
            )
            ->format('d M Y, h:i A');

    } catch (Throwable $error) {

        return '—';

    }
}


/* =====================================================
   STATUS TYPE ICON
   ===================================================== */

function psmTypeIcon(string $type): string
{
    $icons = [

        'text' => 'fa-font',

        'photo' => 'fa-image',

        'video' => 'fa-video',

        'poll' => 'fa-square-poll-vertical',

        'quiz' => 'fa-circle-question'

    ];

    return $icons[$type] ?? 'fa-layer-group';
}


/* =====================================================
   SAFE CIRCLE INITIAL
   ===================================================== */

function psmInitial(string $name): string
{
    $name = trim($name);

    if ($name === '') {
        return 'P';
    }

    if (preg_match('/^./us', $name, $match)) {

        return strtoupper($match[0]);

    }

    return 'P';
}


/* =====================================================
   STATUS CONFIGURATION
   ===================================================== */

function psmLoadConfig(PDO $conn): array
{
    $stmt = $conn->query("

        SELECT

            c.is_enabled,

            c.default_text_duration,

            c.default_photo_duration,

            c.revision,

            q.applied_revision,

            q.sync_state

        FROM pjmc_status_config c

        LEFT JOIN pjmc_status_sync_queue q

            ON q.entity_type = 'config'

            AND q.entity_key = 'global'

        WHERE c.id = 1

        LIMIT 1

    ");

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    if (!is_array($row)) {

        throw new RuntimeException(
            'Status configuration unavailable.'
        );

    }

    return $row;
}


/* =====================================================
   DASHBOARD STATISTICS
   ===================================================== */

function psmLoadStats(PDO $conn): array
{
    $stmt = $conn->query("

        SELECT

            (
                SELECT COUNT(*)

                FROM pjmc_status_groups

                WHERE deleted_at IS NULL

            ) AS total_groups,


            (
                SELECT COUNT(*)

                FROM pjmc_status_items i

                INNER JOIN pjmc_status_groups g

                    ON g.id = i.group_id

                WHERE i.deleted_at IS NULL

                AND g.deleted_at IS NULL

                AND g.is_active = 1

                AND i.publish_state = 'published'

                AND (
                    i.starts_at IS NULL
                    OR i.starts_at <= UTC_TIMESTAMP()
                )

                AND (
                    i.expires_at IS NULL
                    OR i.expires_at > UTC_TIMESTAMP()
                )

            ) AS active_items,


            (
                SELECT COUNT(*)

                FROM pjmc_status_items i

                INNER JOIN pjmc_status_groups g

                    ON g.id = i.group_id

                WHERE i.deleted_at IS NULL

                AND g.deleted_at IS NULL

                AND g.is_active = 1

                AND i.publish_state = 'published'

                AND i.starts_at > UTC_TIMESTAMP()

            ) AS scheduled_items,


            (
                SELECT COUNT(*)

                FROM pjmc_status_items i

                INNER JOIN pjmc_status_groups g

                    ON g.id = i.group_id

                WHERE i.deleted_at IS NULL

                AND g.deleted_at IS NULL

                AND g.is_active = 1

                AND i.publish_state = 'published'

                AND i.is_permanent = 1

                AND (
                    i.starts_at IS NULL
                    OR i.starts_at <= UTC_TIMESTAMP()
                )

                AND i.expires_at IS NULL

            ) AS permanent_items,


            (
                SELECT COUNT(*)

                FROM pjmc_status_items

                WHERE deleted_at IS NULL

                AND publish_state = 'draft'

            ) AS draft_items,


            (
                SELECT COUNT(*)

                FROM pjmc_status_items

                WHERE deleted_at IS NULL

                AND publish_state = 'hidden'

            ) AS hidden_items,


            (
                SELECT COUNT(*)

                FROM pjmc_status_items

                WHERE deleted_at IS NULL

                AND expires_at IS NOT NULL

                AND expires_at <= UTC_TIMESTAMP()

            ) AS expired_items,


            (
                SELECT COALESCE(
                    SUM(view_count),
                    0
                )

                FROM pjmc_status_views

            ) AS total_views,


            (
                SELECT COUNT(*)

                FROM pjmc_status_replies

                WHERE deleted_at IS NULL

                AND is_admin_read = 0

            ) AS unread_replies,


            (
                SELECT COUNT(*)

                FROM pjmc_status_reactions

                WHERE is_active = 1

            ) AS total_reactions,


            (
                SELECT COUNT(*)

                FROM pjmc_status_poll_votes

            ) AS total_votes,


            (
                SELECT COUNT(*)

                FROM pjmc_status_quiz_answers

            ) AS total_answers,


            (
                SELECT COUNT(*)

                FROM pjmc_status_sync_queue

                WHERE revision > applied_revision

                OR sync_state IN (
                    'pending',
                    'processing',
                    'failed'
                )

            ) AS pending_sync,


            (
                SELECT COUNT(*)

                FROM pjmc_status_membership_outbox

                WHERE revision > applied_revision

            ) AS pending_members

    ");

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    if (!is_array($row)) {

        throw new RuntimeException(
            'Dashboard statistics unavailable.'
        );

    }

    return array_map('intval', $row);
}


/* =====================================================
   LOAD STATUS CIRCLES
   ===================================================== */

function psmLoadCircles(PDO $conn): array
{
    $stmt = $conn->query("

        SELECT

            g.id,

            g.name,

            g.cover_url,

            g.is_active,

            g.is_pinned,

            g.sort_order,

            COUNT(i.id) AS total_items,

            COALESCE(

                SUM(

                    CASE

                        WHEN g.is_active = 1

                        AND i.publish_state = 'published'

                        AND (
                            i.starts_at IS NULL
                            OR i.starts_at <= UTC_TIMESTAMP()
                        )

                        AND (
                            i.expires_at IS NULL
                            OR i.expires_at > UTC_TIMESTAMP()
                        )

                        THEN 1

                        ELSE 0

                    END

                ),

                0

            ) AS active_items

        FROM pjmc_status_groups g

        LEFT JOIN pjmc_status_items i

            ON i.group_id = g.id

            AND i.deleted_at IS NULL

        WHERE g.deleted_at IS NULL

        GROUP BY

            g.id,

            g.name,

            g.cover_url,

            g.is_active,

            g.is_pinned,

            g.sort_order

        ORDER BY

            g.is_pinned DESC,

            g.sort_order ASC,

            g.id ASC

        LIMIT 30

    ");

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    return $rows;
}


/* =====================================================
   RECENT STATUS ITEMS
   ===================================================== */

function psmLoadRecent(PDO $conn): array
{
    $stmt = $conn->query("

        SELECT

            i.id,

            i.title,

            i.content,

            i.status_type,

            i.publish_state,

            i.is_permanent,

            i.is_pinned,

            i.starts_at,

            i.expires_at,

            i.updated_at,

            i.audience_type,

            i.target_classes,

            g.name AS group_name,

            CASE

                WHEN i.publish_state = 'draft'

                    THEN 'Draft'

                WHEN i.publish_state = 'hidden'

                    THEN 'Hidden'

                WHEN i.expires_at IS NOT NULL

                    AND i.expires_at <= UTC_TIMESTAMP()

                    THEN 'Expired'

                WHEN g.is_active = 0

                    THEN 'Inactive Circle'

                WHEN i.starts_at IS NOT NULL

                    AND i.starts_at > UTC_TIMESTAMP()

                    THEN 'Scheduled'

                WHEN i.publish_state = 'published'

                    THEN 'Active'

                ELSE 'Unavailable'

            END AS display_state

        FROM pjmc_status_items i

        INNER JOIN pjmc_status_groups g

            ON g.id = i.group_id

        WHERE i.deleted_at IS NULL

        AND g.deleted_at IS NULL

        ORDER BY

            i.updated_at DESC,

            i.id DESC

        LIMIT 12

    ");

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    return $rows;
}


/* =====================================================
   STATUS TITLE
   ===================================================== */

function psmTitle(array $item): string
{
    $title = trim(
        (string)($item['title'] ?? '')
    );

    if ($title === '') {

        $title = trim(
            (string)($item['content'] ?? '')
        );

    }

    if ($title === '') {

        $title = ucfirst(
            (string)$item['status_type']
        ) . ' Status';

    }

    $title = preg_replace(
        '/\s+/u',
        ' ',
        $title
    ) ?? $title;

    if (function_exists('mb_strimwidth')) {

        return mb_strimwidth(
            $title,
            0,
            65,
            '…',
            'UTF-8'
        );

    }

    return $title;
}


/* =====================================================
   STATUS AUDIENCE
   ===================================================== */

function psmAudience(array $item): string
{
    if ($item['audience_type'] !== 'class') {

        return 'All Students';

    }

    $classes = json_decode(
        (string)($item['target_classes'] ?? '[]'),
        true
    );

    if (!is_array($classes)) {

        return 'Class-wise';

    }

    $values = [];

    foreach ($classes as $class) {

        if (is_string($class) || is_int($class)) {

            $values[] = (string)$class;

        }

    }

    return $values

        ? 'Class ' . implode(', ', $values)

        : 'Class-wise';
}


/* =====================================================
   STATUS STATE COLOR
   ===================================================== */

function psmStateClass(string $state): string
{
    $classes = [

        'Active' => 'green',

        'Scheduled' => 'orange',

        'Draft' => 'blue',

        'Hidden' => 'gray',

        'Expired' => 'red',

        'Inactive Circle' => 'gray'

    ];

    return $classes[$state] ?? 'gray';
}


/* =====================================================
   CHECK PAGE AVAILABILITY

   Future modules remain disabled until uploaded.
   ===================================================== */

function psmPageAvailable(string $page): bool
{
    return is_file(__DIR__ . '/' . $page);
}


/* =====================================================
   DRAFT-ONLY VIDEO CLEANUP INTEGRATION
   Automatic only after explicit admin opt-in for this session.
   Never delete files from a GET request.
   Disable before enabling item publishing / synchronization.
   ===================================================== */

const PSM_CLEANUP_INTERVAL = 300;

function psmCleanupJson(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function psmCleanupAdmin(PDO $conn, int $adminId): bool
{
    if ($adminId < 1) return false;
    $stmt = $conn->prepare('SELECT id FROM admins WHERE id = ? LIMIT 1');
    $stmt->execute([$adminId]);
    $found = $stmt->fetchColumn() !== false;
    $stmt->closeCursor();
    return $found;
}

$cleanupAdminId = filter_var($_SESSION['admin_id'] ?? null, FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]);
$cleanupHelperAvailable = is_file(__DIR__ . '/status_video_cleanup.php')
    && is_file(__DIR__ . '/status_video_storage.php');

// Bind consent and rate limit to the currently authenticated account.
if (($_SESSION['pjmc_status_cleanup_admin'] ?? null) !== $cleanupAdminId) {
    unset($_SESSION['pjmc_status_cleanup_enabled'],
        $_SESSION['pjmc_status_cleanup_last_run'],
        $_SESSION['pjmc_status_cleanup_csrf']);
    $_SESSION['pjmc_status_cleanup_admin'] = $cleanupAdminId;
}
if (empty($_SESSION['pjmc_status_cleanup_csrf'])) {
    $_SESSION['pjmc_status_cleanup_csrf'] = bin2hex(random_bytes(32));
}
$cleanupCsrf = $_SESSION['pjmc_status_cleanup_csrf'];
$cleanupEnabled = ($_SESSION['pjmc_status_cleanup_enabled'] ?? false) === true;

$cleanupMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($cleanupMethod === 'POST') {
    $action = $_POST['cleanup_action'] ?? '';
    if (!is_string($action) || !in_array($action, ['enable', 'pause', 'run'], true)) {
        psmCleanupJson(['success' => false, 'message' => 'Invalid request.'], 400);
    }
    $submitted = $_POST['cleanup_csrf'] ?? '';
    if (!is_string($submitted) || !hash_equals($cleanupCsrf, $submitted)) {
        psmCleanupJson(['success' => false, 'message' => 'Refresh the dashboard and try again.'], 403);
    }
    try {
        if ($cleanupAdminId === false || !psmCleanupAdmin($conn, $cleanupAdminId)) {
            psmCleanupJson(['success' => false, 'message' => 'Admin account unavailable.'], 403);
        }
        if ($action === 'pause') {
            $_SESSION['pjmc_status_cleanup_enabled'] = false;
            header('Location: status_manager.php', true, 303);
            exit;
        }
        if (!$cleanupHelperAvailable) {
            psmCleanupJson(['success' => false, 'message' => 'Video cleanup unavailable.'], 503);
        }
        if ($action === 'enable') {
            // Consent is limited to this login session, not a permanent setting.
            $_SESSION['pjmc_status_cleanup_enabled'] = true;
            header('Location: status_manager.php', true, 303);
            exit;
        }
        if (!$cleanupEnabled) {
            psmCleanupJson(['success' => false, 'message' => 'Automatic cleanup is paused.'], 403);
        }
        $lastRun = (int)($_SESSION['pjmc_status_cleanup_last_run'] ?? 0);
        if ($lastRun > time() - PSM_CLEANUP_INTERVAL) {
            psmCleanupJson(['success' => true, 'state' => 'cooldown']);
        }
        // Reserve the interval before releasing the session lock. The existing
        // cleanup engine separately locks each terminal upload row in MySQL.
        $_SESSION['pjmc_status_cleanup_last_run'] = time();
        session_write_close();

        if (!defined('PJMC_STATUS_VIDEO_CLEANUP_INTERNAL')) {
            define('PJMC_STATUS_VIDEO_CLEANUP_INTERNAL', true);
        }
        require_once __DIR__ . '/status_video_cleanup.php';

        // One object per visit to limit remote calls on shared hosting.
        // This helper rechecks provider, expiry, references and draft-only state.
        $result = pjmcVideoCleanupRun($conn, true, 1);
        psmCleanupJson(['success' => true, 'state' => 'complete',
            'deleted' => (int)$result['deleted'], 'retry' => (int)$result['retry']]);
    } catch (DomainException $error) {
        // The draft-only guard deliberately blocks cleanup once publishing begins.
        psmCleanupJson(['success' => false, 'state' => 'blocked',
            'message' => 'Video cleanup paused by safety checks.'], 409);
    } catch (Throwable $error) {
        error_log('PJMC Status Dashboard: Video cleanup failed.');
        psmCleanupJson(['success' => false, 'message' => 'Video cleanup unavailable.'], 503);
    }
}
if ($cleanupMethod !== 'GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}

/* =====================================================
   LOAD DASHBOARD DATA
   ===================================================== */

$config = null;

$stats = [];

$circles = [];

$recent = [];

$errors = [];

try {

    $config = psmLoadConfig($conn);

} catch (Throwable $error) {

    $errors[] = 'Status configuration unavailable.';

    error_log(
        'PJMC Status Dashboard: Config load failed.'
    );

}

try {

    $stats = psmLoadStats($conn);

} catch (Throwable $error) {

    $errors[] = 'Status statistics unavailable.';

    error_log(
        'PJMC Status Dashboard: Stats load failed.'
    );

}

try {

    $circles = psmLoadCircles($conn);

} catch (Throwable $error) {

    $errors[] = 'Status circles unavailable.';

    error_log(
        'PJMC Status Dashboard: Circles load failed.'
    );

}

try {

    $recent = psmLoadRecent($conn);

} catch (Throwable $error) {

    $errors[] = 'Recent status records unavailable.';

    error_log(
        'PJMC Status Dashboard: Recent items load failed.'
    );

}


/* =====================================================
   GLOBAL SYSTEM STATE
   ===================================================== */

$configSynced =

    $config !== null

    && $config['sync_state'] === 'synced'

    && (int)$config['revision']
        === (int)$config['applied_revision'];

$systemEnabled =

    $config !== null

    && (int)$config['is_enabled'] === 1;

if ($config === null) {

    $systemLabel = 'Unavailable';

    $systemTone = 'gray';

} elseif (!$configSynced) {

    $systemLabel = 'Sync pending';

    $systemTone = 'orange';

} elseif ($systemEnabled) {

    $systemLabel = 'Enabled';

    $systemTone = 'green';

} else {

    $systemLabel = 'Disabled';

    $systemTone = 'red';

}


/* =====================================================
   DASHBOARD CARDS
   ===================================================== */

$statCards = [

    [
        'label' => 'Status Circles',
        'key' => 'total_groups',
        'icon' => 'fa-circle-notch',
        'tone' => 'blue'
    ],

    [
        'label' => 'Active Status',
        'key' => 'active_items',
        'icon' => 'fa-layer-group',
        'tone' => 'green'
    ],

    [
        'label' => 'Scheduled',
        'key' => 'scheduled_items',
        'icon' => 'fa-calendar-days',
        'tone' => 'orange'
    ],

    [
        'label' => 'Permanent',
        'key' => 'permanent_items',
        'icon' => 'fa-thumbtack',
        'tone' => 'purple'
    ],

    [
        'label' => 'Total Views',
        'key' => 'total_views',
        'icon' => 'fa-eye',
        'tone' => 'cyan'
    ],

    [
        'label' => 'Unread Replies',
        'key' => 'unread_replies',
        'icon' => 'fa-comment-dots',
        'tone' => 'pink'
    ]

];


/* =====================================================
   MANAGEMENT MODULES
   ===================================================== */

$modules = [

    [
        'name' => 'Manage Circles',
        'icon' => 'fa-circle-notch',
        'page' => 'status_groups.php',
        'tone' => 'blue'
    ],

    [
        'name' => 'Create Status',
        'icon' => 'fa-plus',
        'page' => 'status_editor.php',
        'tone' => 'purple'
    ],

    [
        'name' => 'Manage Status',
        'icon' => 'fa-layer-group',
        'page' => 'status_manage.php',
        'tone' => 'blue'
    ],

    [
        'name' => 'Replies & Reactions',
        'icon' => 'fa-comments',
        'page' => 'status_replies.php',
        'tone' => 'pink'
    ],

    [
        'name' => 'Status Analytics',
        'icon' => 'fa-chart-column',
        'page' => 'status_analytics.php',
        'tone' => 'cyan'
    ],

    [
        'name' => 'Membership Sync',
        'icon' => 'fa-users-gear',
        'page' => 'membership_sync.php',
        'tone' => 'orange'
    ],

    [
        'name' => 'Status Settings',
        'icon' => 'fa-sliders',
        'page' => 'status_config.php',
        'tone' => 'green'
    ]

];

$groupsAvailable =
    psmPageAvailable('status_groups.php');

$editorAvailable =
    psmPageAvailable('status_editor.php');

$manageAvailable = psmPageAvailable('status_manage.php');

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>PJMC Status | Admin</title>

<link rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link rel="stylesheet"
      href="../assets/css/admin.css">

<style>

/* =====================================================
   PJMC STATUS DASHBOARD THEME
   ===================================================== */

.psm-page {

    --psm-bg: #eaf0f8;
    --psm-surface: #f3f6fc;
    --psm-ink: #283952;
    --psm-muted: #73829a;
    --psm-blue: #526ed5;
    --psm-green: #278f6d;
    --psm-orange: #bd8737;
    --psm-purple: #8969c5;
    --psm-pink: #b85b89;
    --psm-cyan: #388ba8;
    --psm-red: #bf5669;
    --psm-line: #dde5f1;

    font-family: "Segoe UI", Arial, sans-serif;

    color: var(--psm-ink);

    width: 100%;

    max-width: 1440px;

    margin: 12px auto 30px;

    padding: 12px;

}

.psm-page,
.psm-page * {

    box-sizing: border-box;

}

.psm-page a {

    text-decoration: none;

}

.psm-shell {

    background: var(--psm-bg);

    padding: 24px;

    border-radius: 28px;

}

.psm-panel,
.psm-stat,
.psm-hero {

    background: var(--psm-surface);

    border: 1px solid #ffffff;

    border-radius: 22px;

    box-shadow:

        7px 7px 18px #cbd5e580,

        -7px -7px 18px #ffffffb0;

}


/* =====================================================
   HERO HEADER
   ===================================================== */

.psm-hero {

    position: relative;

    overflow: hidden;

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 20px;

    padding: 25px;

}

.psm-hero::after {

    content: "";

    position: absolute;

    width: 200px;

    height: 200px;

    top: -105px;

    right: -60px;

    border-radius: 50%;

    background: #c4d6ff55;

    pointer-events: none;

}

.psm-brand {

    display: flex;

    align-items: center;

    gap: 16px;

    min-width: 0;

}

.psm-brand-icon {

    width: 65px;

    height: 65px;

    border-radius: 21px;

    display: grid;

    place-items: center;

    background: #e5ecfd;

    color: var(--psm-blue);

    font-size: 29px;

    flex-shrink: 0;

    box-shadow:

        inset 3px 3px 8px #ccd7ee,

        inset -3px -3px 8px #ffffff;

}

.psm-brand h1 {

    font-size: 27px;

    font-weight: 750;

    margin: 0 0 5px;

    letter-spacing: -.5px;

}

.psm-brand p {

    margin: 0;

    font-size: 13px;

    color: var(--psm-muted);

}

.psm-hero-actions {

    display: flex;

    align-items: center;

    flex-wrap: wrap;

    gap: 10px;

    position: relative;

    z-index: 1;

}


/* =====================================================
   BUTTONS
   ===================================================== */

.psm-button {

    border: 0;

    display: inline-flex;

    align-items: center;

    justify-content: center;

    gap: 9px;

    padding: 12px 17px;

    border-radius: 13px;

    background: #e4ebf8;

    color: var(--psm-blue);

    font-size: 13px;

    font-weight: 650;

    cursor: pointer;

    transition:

        transform .18s ease,

        box-shadow .18s ease;

}

.psm-button:hover {

    color: var(--psm-blue);

    box-shadow: 0 5px 12px #9aadd52b;

}

.psm-button:active {

    transform: scale(.97);

}

.psm-primary {

    background: var(--psm-blue);

    color: white;

    box-shadow: 0 5px 14px #526ed530;

}

.psm-primary:hover {

    color: white;

}

.psm-icon-button {

    width: 43px;

    height: 43px;

    display: grid;

    place-items: center;

    border-radius: 13px;

    background: #e6edf8;

    color: var(--psm-blue);

    font-size: 17px;

}

.psm-button:disabled,

.psm-button[aria-disabled="true"] {

    cursor: not-allowed;

    opacity: .48;

    box-shadow: none;

}


/* =====================================================
   SYSTEM STATE
   ===================================================== */

.psm-system-bar {

    margin-top: 18px;

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 12px;

    flex-wrap: wrap;

    font-size: 13px;

}

.psm-system-label {

    display: flex;

    align-items: center;

    gap: 9px;

}

.psm-dot {

    width: 9px;

    height: 9px;

    border-radius: 50%;

    background: currentColor;

}

.psm-state {

    display: inline-flex;

    align-items: center;

    gap: 6px;

    padding: 6px 10px;

    font-size: 11px;

    font-weight: 650;

    border-radius: 8px;

}

.psm-state.green {

    color: var(--psm-green);

    background: #dff0e9;

}

.psm-state.orange {

    color: var(--psm-orange);

    background: #f6ebd7;

}

.psm-state.red {

    color: var(--psm-red);

    background: #f6e3e8;

}

.psm-state.blue {

    color: var(--psm-blue);

    background: #e1e9fc;

}

.psm-state.gray {

    color: #78869a;

    background: #e5eaf3;

}


/* =====================================================
   STATISTICS CARDS
   ===================================================== */

.psm-stats {

    display: grid;

    grid-template-columns:
        repeat(3, minmax(0, 1fr));

    gap: 16px;

    margin-top: 20px;

}

.psm-stat {

    padding: 19px;

    min-width: 0;

}

.psm-stat-top {

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 10px;

}

.psm-stat-top span {

    color: var(--psm-muted);

    font-size: 13px;

    font-weight: 550;

}

.psm-stat-icon {

    width: 42px;

    height: 42px;

    border-radius: 14px;

    display: grid;

    place-items: center;

    font-size: 18px;

    background: #e5ebf7;

    flex-shrink: 0;

}

.psm-blue {

    color: var(--psm-blue);

}

.psm-green {

    color: var(--psm-green);

}

.psm-orange {

    color: var(--psm-orange);

}

.psm-purple {

    color: var(--psm-purple);

}

.psm-pink {

    color: var(--psm-pink);

}

.psm-cyan {

    color: var(--psm-cyan);

}

.psm-stat-value {

    margin-top: 9px;

    font-size: 34px;

    font-weight: 750;

    line-height: 1.2;

    font-variant-numeric: tabular-nums;

}


/* =====================================================
   PANELS
   ===================================================== */

.psm-panel {

    margin-top: 21px;

    padding: 21px;

}

.psm-panel-head {

    display: flex;

    align-items: center;

    justify-content: space-between;

    flex-wrap: wrap;

    gap: 12px;

    margin-bottom: 19px;

}

.psm-panel-head h2 {

    font-size: 17px;

    font-weight: 700;

    margin: 0;

}

.psm-panel-head a {

    color: var(--psm-blue);

    font-size: 13px;

    font-weight: 600;

}


/* =====================================================
   STATUS CIRCLES
   ===================================================== */

.psm-circles {

    display: flex;

    align-items: flex-start;

    gap: 18px;

    overflow-x: auto;

    padding: 10px 3px 15px;

    scrollbar-width: thin;

    scrollbar-color: #c9d5e9 transparent;

}

.psm-circle {

    display: flex;

    flex-direction: column;

    align-items: center;

    flex: 0 0 88px;

    width: 88px;

    gap: 9px;

    color: var(--psm-ink);

    text-align: center;

}

.psm-ring {

    position: relative;

    width: 69px;

    height: 69px;

    border: 3px solid #a7b5c9;

    padding: 4px;

    border-radius: 50%;

    display: grid;

    place-items: center;

}

.psm-ring.live {

    border-color: #526ed5;

}

.psm-ring-inner {

    width: 100%;

    height: 100%;

    border-radius: 50%;

    background: #e1e9f9;

    display: grid;

    place-items: center;

    font-size: 24px;

    font-weight: 700;

    color: var(--psm-blue);

    box-shadow:

        inset 3px 3px 7px #c7d3e7,

        inset -3px -3px 7px #ffffff;

}

.psm-circle-count {

    position: absolute;

    bottom: -1px;

    right: -2px;

    min-width: 21px;

    height: 21px;

    padding: 0 4px;

    display: grid;

    place-items: center;

    border-radius: 15px;

    background: var(--psm-blue);

    color: white;

    border: 2px solid var(--psm-surface);

    font-size: 10px;

    font-weight: 700;

}

.psm-circle-pin {

    position: absolute;

    top: -5px;

    right: -3px;

    width: 21px;

    height: 21px;

    display: grid;

    place-items: center;

    border-radius: 50%;

    color: var(--psm-purple);

    background: #eee7fc;

    font-size: 10px;

}

.psm-circle-name {

    width: 100%;

    overflow: hidden;

    text-overflow: ellipsis;

    white-space: nowrap;

    font-size: 12px;

    font-weight: 600;

}

.psm-circle small {

    color: var(--psm-muted);

    font-size: 10px;

    margin-top: -5px;

}

.psm-create-ring {

    border: 2px dashed #a2b4d4;

}

.psm-circle.disabled {

    opacity: .45;

}


/* =====================================================
   MANAGEMENT GRID
   ===================================================== */

.psm-modules {

    display: grid;

    grid-template-columns:
        repeat(3, minmax(0, 1fr));

    gap: 13px;

}

.psm-module {

    display: flex;

    align-items: center;

    gap: 12px;

    min-width: 0;

    padding: 15px;

    border-radius: 16px;

    border: 1px solid #ffffff;

    background: #edf2fa;

    color: var(--psm-ink);

    transition:

        transform .18s ease,

        background .18s ease;

}

a.psm-module:hover {

    transform: translateY(-2px);

    background: #e3ebfa;

    color: var(--psm-ink);

}

.psm-module-icon {

    width: 39px;

    height: 39px;

    border-radius: 12px;

    background: #e1e8f6;

    display: grid;

    place-items: center;

    flex-shrink: 0;

    font-size: 17px;

}

.psm-module-name {

    flex: 1;

    min-width: 0;

    font-size: 13px;

    font-weight: 600;

}

.psm-module-arrow {

    font-size: 11px;

    color: var(--psm-muted);

}

.psm-module.unavailable {

    opacity: .5;

}


/* =====================================================
   RECENT STATUS TABLE
   ===================================================== */

.psm-table-wrap {

    overflow-x: auto;

}

.psm-table {

    width: 100%;

    border-collapse: collapse;

    white-space: nowrap;

    font-size: 13px;

}

.psm-table th {

    background: #e6edf8;

    padding: 13px;

    text-align: left;

    color: var(--psm-muted);

    font-size: 12px;

    font-weight: 650;

}

.psm-table td {

    padding: 14px 13px;

    border-bottom: 1px solid var(--psm-line);

}

.psm-table tr:last-child td {

    border-bottom: none;

}

.psm-item-name {

    display: flex;

    align-items: center;

    gap: 11px;

}

.psm-item-icon {

    width: 36px;

    height: 36px;

    border-radius: 11px;

    display: grid;

    place-items: center;

    background: #e2eafa;

    color: var(--psm-blue);

}

.psm-item-title {

    display: block;

    max-width: 230px;

    overflow: hidden;

    text-overflow: ellipsis;

    white-space: nowrap;

    font-weight: 650;

}

.psm-item-name small {

    color: var(--psm-muted);

    font-size: 11px;

}

.psm-edit {

    color: var(--psm-blue);

    background: #e4ebf9;

    padding: 8px 11px;

    border-radius: 9px;

    font-size: 12px;

}

.psm-empty {

    text-align: center;

    color: var(--psm-muted);

    padding: 36px 10px;

}

.psm-empty i {

    display: block;

    font-size: 32px;

    color: #9aaccb;

    margin-bottom: 12px;

}

.psm-empty p {

    font-size: 13px;

    margin: 0;

}


/* =====================================================
   ADDITIONAL COUNTERS
   ===================================================== */

.psm-mini-grid {

    display: grid;

    grid-template-columns:
        repeat(3, minmax(0, 1fr));

    gap: 12px;

}

.psm-mini {

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 10px;

    padding: 14px;

    background: #e9eff9;

    border-radius: 13px;

}

.psm-mini span {

    font-size: 12px;

    color: var(--psm-muted);

}

.psm-mini strong {

    font-size: 17px;

    font-variant-numeric: tabular-nums;

}


/* =====================================================
   SYNC INFORMATION
   ===================================================== */

.psm-sync-grid {

    display: grid;

    grid-template-columns: 1fr 1fr;

    gap: 13px;

}

.psm-sync-card {

    background: #eaf0fa;

    border: 1px solid #ffffff;

    border-radius: 15px;

    padding: 16px;

}

.psm-sync-card span {

    display: block;

    color: var(--psm-muted);

    font-size: 12px;

}

.psm-sync-card strong {

    display: block;

    font-size: 23px;

    margin-top: 5px;

}

.psm-sync-card a {

    display: inline-block;

    font-size: 12px;

    color: var(--psm-blue);

    margin-top: 12px;

}

.psm-warning {

    border-radius: 12px;

    padding: 13px 15px;

    margin-top: 15px;

    color: #9b6c2a;

    background: #f8eedc;

    font-size: 13px;

    line-height: 1.6;

}

.psm-footer {

    text-align: center;

    color: var(--psm-muted);

    font-size: 12px;

    margin: 23px 0 0;

}


/* =====================================================
   RESPONSIVE LAYOUT
   ===================================================== */

@media(max-width: 1050px) {

    .psm-modules {

        grid-template-columns:
            repeat(2, minmax(0, 1fr));

    }

}

@media(max-width: 700px) {

    .psm-page {

        margin: 5px auto 20px;

        padding: 5px;

    }

    .psm-shell {

        padding: 12px;

        border-radius: 20px;

    }

    .psm-hero {

        padding: 17px;

        flex-wrap: wrap;

        gap: 16px;

    }

    .psm-brand-icon {

        width: 49px;

        height: 49px;

        border-radius: 15px;

        font-size: 23px;

    }

    .psm-brand h1 {

        font-size: 22px;

    }

    .psm-hero-actions {

        width: 100%;

    }

    .psm-hero-actions .psm-primary {

        flex: 1;

    }

    .psm-stats {

        grid-template-columns:
            repeat(2, minmax(0, 1fr));

        gap: 10px;

        margin-top: 16px;

    }

    .psm-stat {

        padding: 13px;

        border-radius: 16px;

    }

    .psm-stat-top span {

        font-size: 12px;

    }

    .psm-stat-icon {

        width: 33px;

        height: 33px;

        font-size: 14px;

        border-radius: 10px;

    }

    .psm-stat-value {

        font-size: 28px;

    }

    .psm-panel {

        margin-top: 15px;

        padding: 15px;

        border-radius: 17px;

    }

    .psm-modules {

        grid-template-columns: 1fr;

        gap: 9px;

    }

    .psm-module {

        padding: 12px;

    }

    .psm-mini-grid {

        grid-template-columns:
            repeat(2, minmax(0, 1fr));

    }

    .psm-mini {

        padding: 12px;

    }

    .psm-circles {

        gap: 11px;

    }

    .psm-circle {

        flex-basis: 76px;

        width: 76px;

    }

    .psm-ring {

        width: 63px;

        height: 63px;

    }

}

@media(prefers-reduced-motion: reduce) {

    .psm-page * {

        animation: none !important;

        transition: none !important;

    }

}


.psm-ring-inner { position:relative; overflow:hidden; }
.psm-ring-inner .psm-cover-image { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; border-radius:50%; }
.psm-ring-inner .psm-cover-image[hidden] { display:none !important; }
</style>

</head>

<body>

<?php require __DIR__ . '/../includes/sidebar.php'; ?>

<div class="main-content">

<?php require __DIR__ . '/../includes/topbar.php'; ?>

<main class="psm-page">

<div class="psm-shell">


    <!-- =============================================
         MAIN HEADER
         ============================================= -->

    <header class="psm-hero">

        <div class="psm-brand">

            <div class="psm-brand-icon">

                <i class="fa-solid fa-circle-notch"></i>

            </div>

            <div>

                <h1>PJMC Status</h1>

                <p>Status Management</p>

            </div>

        </div>

        <div class="psm-hero-actions">

            <?php if ($editorAvailable): ?>

                <a href="status_editor.php"
                   class="psm-button psm-primary">

                    <i class="fa-solid fa-plus"></i>

                    Create Status

                </a>

            <?php else: ?>

                <button class="psm-button psm-primary"
                        type="button"
                        disabled>

                    <i class="fa-solid fa-plus"></i>

                    Create Status

                </button>

            <?php endif; ?>


            <?php if (psmPageAvailable('status_config.php')): ?>

                <a href="status_config.php"
                   class="psm-icon-button"
                   aria-label="Status settings"
                   title="Status Settings">

                    <i class="fa-solid fa-sliders"></i>

                </a>

            <?php endif; ?>


            <a href="status_manager.php"
               class="psm-icon-button"
               aria-label="Refresh dashboard"
               title="Refresh">

                <i class="fa-solid fa-rotate"></i>

            </a>

        </div>

    </header>


    <!-- =============================================
         SYSTEM INFORMATION
         ============================================= -->

    <div class="psm-system-bar">

        <div class="psm-system-label">

            <strong>Status System</strong>

            <span class="psm-state <?= psmEscape(
                $systemTone
            ) ?>">

                <span class="psm-dot"></span>

                <?= psmEscape($systemLabel) ?>

            </span>

        </div>

        <a href="../dashboard.php"
           class="psm-button">

            <i class="fa-solid fa-arrow-left"></i>

            Dashboard

        </a>

    </div>


    <?php foreach ($errors as $message): ?>

        <div class="psm-warning">

            <?= psmEscape($message) ?>

        </div>

    <?php endforeach; ?>


    <?php if ($config !== null && !$configSynced): ?>

        <div class="psm-warning">

            Global configuration has not been
            synchronized with Firebase.

        </div>

    <?php elseif ($config !== null && !$systemEnabled): ?>

        <div class="psm-warning">

            The Status System is disabled.
            Existing status records are retained.

        </div>

    <?php endif; ?>


    <?php if ($cleanupHelperAvailable && $cleanupAdminId !== false): ?>
        <div class="psm-system-bar" id="psmVideoCleanup">
            <div class="psm-system-label">
                <i class="fa-solid fa-broom psm-blue" aria-hidden="true"></i>
                <strong>Video Cleanup</strong>
                <span id="psmCleanupState" role="status" aria-live="polite" class="psm-state <?= $cleanupEnabled ? 'green' : 'gray' ?>">
                    <?= $cleanupEnabled ? 'Automatic' : 'Paused' ?>
                </span>
            </div>
            <form method="post" action="status_manager.php" class="m-0" id="psmCleanupConsent">
                <input type="hidden" name="cleanup_csrf" value="<?= psmEscape($cleanupCsrf) ?>">
                <input type="hidden" name="cleanup_action" value="<?= $cleanupEnabled ? 'pause' : 'enable' ?>">
                <button class="psm-button" type="submit">
                    <?= $cleanupEnabled ? 'Pause' : 'Enable auto cleanup' ?>
                </button>
            </form>
        </div>
    <?php endif; ?>

    <!-- =============================================
         DASHBOARD STATISTICS
         ============================================= -->

    <section class="psm-stats">

        <?php foreach ($statCards as $card): ?>

            <article class="psm-stat">

                <div class="psm-stat-top">

                    <span>

                        <?= psmEscape($card['label']) ?>

                    </span>

                    <div class="psm-stat-icon psm-<?= psmEscape(
                        $card['tone']
                    ) ?>">

                        <i class="fa-solid <?= psmEscape(
                            $card['icon']
                        ) ?>"></i>

                    </div>

                </div>

                <div class="psm-stat-value psm-<?= psmEscape(
                    $card['tone']
                ) ?>">

                    <?= psmNumber(
                        $stats[$card['key']] ?? null
                    ) ?>

                </div>

            </article>

        <?php endforeach; ?>

    </section>


    <!-- =============================================
         STATUS CIRCLES
         ============================================= -->

    <section class="psm-panel">

        <div class="psm-panel-head">

            <h2>Status Circles</h2>

            <?php if ($groupsAvailable): ?>

                <a href="status_groups.php">

                    Manage

                    <i class="fa-solid fa-chevron-right"></i>

                </a>

            <?php endif; ?>

        </div>

        <div class="psm-circles">

            <?php if ($groupsAvailable): ?>

                <a href="status_groups.php"
                   class="psm-circle">

            <?php else: ?>

                <div class="psm-circle disabled">

            <?php endif; ?>

                <div class="psm-ring psm-create-ring">

                    <div class="psm-ring-inner">

                        <i class="fa-solid fa-plus"></i>

                    </div>

                </div>

                <span class="psm-circle-name">

                    Create Circle

                </span>

            <?php if ($groupsAvailable): ?>

                </a>

            <?php else: ?>

                </div>

            <?php endif; ?>


            <?php foreach ($circles as $circle): ?>

                <?php

                $activeCount =
                    (int)$circle['active_items'];

                $circleActive =
                    (int)$circle['is_active'] === 1;

                ?>


                <?php if ($groupsAvailable): ?>

                    <a class="psm-circle"
                       href="status_groups.php"
                       title="<?= psmEscape(
                           $circle['name']
                       ) ?>">

                <?php else: ?>

                    <div class="psm-circle"
                         title="<?= psmEscape(
                             $circle['name']
                         ) ?>">

                <?php endif; ?>


                    <div class="psm-ring <?= $activeCount > 0
                        ? 'live'
                        : '' ?>">

                        <div class="psm-ring-inner">

                            <?= psmEscape(
                                psmInitial(
                                    (string)$circle['name']
                                )
                            ) ?>
                            <?php
                            $coverUrl = (string)($circle['cover_url'] ?? '');
                            $coverParts = parse_url($coverUrl);
                            $validCover = filter_var($coverUrl, FILTER_VALIDATE_URL) !== false
                                && is_array($coverParts)
                                && strtolower((string)($coverParts['scheme'] ?? '')) === 'https'
                                && !empty($coverParts['host'])
                                && !isset($coverParts['user']) && !isset($coverParts['pass']);
                            ?>
                            <?php if ($validCover): ?>
                                <img class="psm-cover-image" src="<?= psmEscape($coverUrl) ?>"
                                     alt="" loading="lazy" referrerpolicy="no-referrer">
                            <?php endif; ?>

                        </div>


                        <?php if ($activeCount > 0): ?>

                            <span class="psm-circle-count">

                                <?= $activeCount ?>

                            </span>

                        <?php endif; ?>


                        <?php if ((int)$circle['is_pinned'] === 1): ?>

                            <span class="psm-circle-pin">

                                <i class="fa-solid fa-thumbtack"></i>

                            </span>

                        <?php endif; ?>

                    </div>

                    <span class="psm-circle-name">

                        <?= psmEscape($circle['name']) ?>

                    </span>

                    <small>

                        <?= !$circleActive

                            ? 'Hidden'

                            : (int)$circle['total_items']
                                . ' items'

                        ?>

                    </small>


                <?php if ($groupsAvailable): ?>

                    </a>

                <?php else: ?>

                    </div>

                <?php endif; ?>

            <?php endforeach; ?>

        </div>


        <?php if (empty($circles) && !in_array(
            'Status circles unavailable.',
            $errors,
            true
        )): ?>

            <div class="psm-empty">

                <p>No status circles created.</p>

            </div>

        <?php endif; ?>

    </section>


    <!-- =============================================
         MANAGEMENT TOOLS
         ============================================= -->

    <section class="psm-panel">

        <div class="psm-panel-head">

            <h2>Management</h2>

        </div>

        <div class="psm-modules">

            <?php foreach ($modules as $module): ?>

                <?php

                $available = psmPageAvailable(
                    $module['page']
                );

                ?>

                <?php if ($available): ?>

                    <a class="psm-module"
                       href="<?= psmEscape(
                           $module['page']
                       ) ?>">

                <?php else: ?>

                    <div class="psm-module unavailable"
                         aria-disabled="true">

                <?php endif; ?>


                    <div class="psm-module-icon psm-<?= psmEscape(
                        $module['tone']
                    ) ?>">

                        <i class="fa-solid <?= psmEscape(
                            $module['icon']
                        ) ?>"></i>

                    </div>

                    <span class="psm-module-name">

                        <?= psmEscape(
                            $module['name']
                        ) ?>

                    </span>

                    <i class="fa-solid <?= $available

                        ? 'fa-chevron-right'

                        : 'fa-lock'

                    ?> psm-module-arrow"></i>


                <?php if ($available): ?>

                    </a>

                <?php else: ?>

                    </div>

                <?php endif; ?>

            <?php endforeach; ?>

        </div>

    </section>


    <!-- =============================================
         RECENT STATUS
         ============================================= -->

    <section class="psm-panel">

        <div class="psm-panel-head">

            <h2>Recent Status</h2>

        </div>

        <?php if (empty($recent)): ?>

            <div class="psm-empty">

                <i class="fa-regular fa-folder-open"></i>

                <p>

                    <?= in_array(
                        'Recent status records unavailable.',
                        $errors,
                        true
                    )

                        ? 'Unable to load status records.'

                        : 'No status created yet.'

                    ?>

                </p>

            </div>

        <?php else: ?>

            <div class="psm-table-wrap">

                <table class="psm-table">

                    <thead>

                        <tr>

                            <th>Status</th>

                            <th>Audience</th>

                            <th>State</th>

                            <th>Updated</th>

                            <?php if ($editorAvailable || $manageAvailable): ?>

                                <th>Action</th>

                            <?php endif; ?>

                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($recent as $item): ?>

                            <tr>

                                <td>

                                    <div class="psm-item-name">

                                        <span class="psm-item-icon">

                                            <i class="fa-solid <?= psmEscape(
                                                psmTypeIcon(
                                                    (string)$item['status_type']
                                                )
                                            ) ?>"></i>

                                        </span>

                                        <div>

                                            <span class="psm-item-title">

                                                <?= psmEscape(
                                                    psmTitle($item)
                                                ) ?>

                                            </span>

                                            <small>

                                                <?= psmEscape(
                                                    $item['group_name']
                                                ) ?>

                                                ·

                                                <?= psmEscape(
                                                    ucfirst(
                                                        (string)$item['status_type']
                                                    )
                                                ) ?>

                                                <?php if ((int)$item['is_permanent'] === 1): ?>

                                                    · Permanent

                                                <?php endif; ?>

                                            </small>

                                        </div>

                                    </div>

                                </td>


                                <td>

                                    <?= psmEscape(
                                        psmAudience($item)
                                    ) ?>

                                </td>


                                <td>

                                    <span class="psm-state <?= psmEscape(
                                        psmStateClass(
                                            (string)$item['display_state']
                                        )
                                    ) ?>">

                                        <?= psmEscape(
                                            $item['display_state']
                                        ) ?>

                                    </span>

                                </td>


                                <td>

                                    <?= psmEscape(
                                        psmDate(
                                            $item['updated_at']
                                        )
                                    ) ?>

                                </td>


                                <?php if ($editorAvailable || $manageAvailable): ?>

                                    <td>

                                        <?php if ($manageAvailable): ?>
                                            <a class="psm-edit" href="status_manage.php?id=<?= (int)$item['id'] ?>">
                                                <i class="fa-solid fa-sliders"></i> Manage
                                            </a>
                                        <?php elseif ($editorAvailable && $item['publish_state'] === 'draft'): ?>
                                            <a class="psm-edit" href="status_editor.php?id=<?= (int)$item['id'] ?>">
                                                <i class="fa-solid fa-pen"></i> Edit
                                            </a>
                                        <?php endif; ?>

                                    </td>

                                <?php endif; ?>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </section>


    <!-- =============================================
         ADDITIONAL STATISTICS
         ============================================= -->

    <section class="psm-panel">

        <div class="psm-panel-head">

            <h2>Overview</h2>

        </div>

        <div class="psm-mini-grid">

            <?php

            $miniCards = [

                'Drafts' => 'draft_items',

                'Hidden' => 'hidden_items',

                'Expired' => 'expired_items',

                'Reactions' => 'total_reactions',

                'Poll Votes' => 'total_votes',

                'Quiz Answers' => 'total_answers'

            ];

            ?>

            <?php foreach ($miniCards as $label => $key): ?>

                <div class="psm-mini">

                    <span>

                        <?= psmEscape($label) ?>

                    </span>

                    <strong>

                        <?= psmNumber(
                            $stats[$key] ?? null
                        ) ?>

                    </strong>

                </div>

            <?php endforeach; ?>

        </div>

    </section>


    <!-- =============================================
         SYNCHRONIZATION
         ============================================= -->

    <section class="psm-panel">

        <div class="psm-panel-head">

            <h2>Synchronization</h2>

        </div>

        <div class="psm-sync-grid">

            <div class="psm-sync-card">

                <span>Status Sync Pending</span>

                <strong>

                    <?= psmNumber(
                        $stats['pending_sync'] ?? null
                    ) ?>

                </strong>

            </div>

            <div class="psm-sync-card">

                <span>Membership Pending</span>

                <strong>

                    <?= psmNumber(
                        $stats['pending_members'] ?? null
                    ) ?>

                </strong>

                <?php if (psmPageAvailable(
                    'membership_sync.php'
                )): ?>

                    <a href="membership_sync.php">

                        Manage Sync

                        <i class="fa-solid fa-chevron-right"></i>

                    </a>

                <?php endif; ?>

            </div>

        </div>

    </section>


    <footer class="psm-footer">

        PJMC · Status Management

    </footer>

</div>

</main>

</div>

<script>
(function () {
    const consent = document.getElementById('psmCleanupConsent');
    const state = document.getElementById('psmCleanupState');
    if (consent && state) {
        const action = consent.elements.namedItem('cleanup_action').value;
        if (action === 'enable') {
            consent.addEventListener('submit', function (event) {
                if (!window.confirm('Automatically delete eligible unused videos when this dashboard opens during this login session?')) {
                    event.preventDefault();
                }
            });
        } else {
            const data = new FormData(consent);
            data.set('cleanup_action', 'run');
            // Asynchronous POST keeps the dashboard responsive. No timer or
            // permanent background task is installed.
            fetch('status_manager.php', {
                method: 'POST', body: data, credentials: 'same-origin', cache: 'no-store'
            }).then(async function (response) {
                const result = await response.json();
                if (!response.ok || result.success !== true) {
                    state.textContent = result.state === 'blocked' ? 'Safety paused' : 'Unavailable';
                    state.className = 'psm-state orange';
                } else if (result.retry > 0) {
                    state.textContent = 'Retry scheduled';
                    state.className = 'psm-state orange';
                } else if (result.deleted > 0) {
                    state.textContent = result.deleted + ' cleaned';
                }
            }).catch(function () {
                state.textContent = 'Unavailable';
                state.className = 'psm-state orange';
            });
        }
    }
    document.querySelectorAll('.psm-cover-image').forEach(function (image) {
        function fallback() { image.hidden = true; }
        image.addEventListener('error', fallback);
        if (image.complete && !image.naturalWidth) fallback();
    });
})();
</script>
</body>

</html>
