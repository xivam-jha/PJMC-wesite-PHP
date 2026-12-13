<?php

/* =====================================================
   PJMC ADMIN NOTIFICATION MANAGEMENT
   GLASS VIEW + STUDENT READ ANALYTICS
   SOFT DELETE + NATIVE SYNC READY
===================================================== */

error_reporting(E_ALL);
ini_set('display_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . '/../../config.php';

header('Cache-Control: no-store');

$conn->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

/* =====================================================
   HELPER FUNCTIONS
===================================================== */

function pjmcEscape($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function pjmcGet($name, $default = '')
{
    return isset($_GET[$name]) &&
        is_scalar($_GET[$name])
        ? (string)$_GET[$name]
        : $default;
}

function pjmcSafeUrl($url)
{
    $url = trim((string)$url);

    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return '';
    }

    $parts = parse_url($url);

    if (
        strtolower($parts['scheme'] ?? '') !== 'https' ||
        empty($parts['host']) ||
        isset($parts['user']) ||
        isset($parts['pass'])
    ) {
        return '';
    }

    return $url;
}

function pjmcShortText($text, $length = 160)
{
    $text = (string)$text;

    if (function_exists('mb_strimwidth')) {
        return mb_strimwidth(
            $text, 0, $length, '...', 'UTF-8'
        );
    }

    return $text;
}

function pjmcDate($date)
{
    if (empty($date)) {
        return '—';
    }

    try {

        $time = new DateTime(
            $date,
            new DateTimeZone('UTC')
        );

        $time->setTimezone(
            new DateTimeZone('Asia/Kolkata')
        );

        return $time->format('d M Y • h:i A');

    } catch (Throwable $e) {

        return '—';
    }
}

/* =====================================================
   PARSE NOTIFICATION BUTTONS
===================================================== */

function pjmcParseLinks($raw)
{
    $output = [
        'actions' => [],
        'main_button' => null
    ];

    $raw = trim((string)$raw);

    if ($raw === '') {
        return $output;
    }

    $decoded = json_decode($raw, true);

    if (!is_array($decoded)) {

        $url = pjmcSafeUrl($raw);

        if ($url !== '') {

            $output['main_button'] = [
                'text' => 'View Details',
                'url' => $url
            ];
        }

        return $output;
    }

    foreach (
        array_slice(
            (array)($decoded['actions'] ?? []),
            0,
            3
        ) as $action
    ) {

        if (!is_array($action)) {
            continue;
        }

        $url = pjmcSafeUrl($action['url'] ?? '');

        $text = trim(
            (string)($action['text'] ?? '')
        );

        if ($url !== '' && $text !== '') {

            $output['actions'][] = [
                'text' => $text,
                'url' => $url
            ];
        }
    }

    if (is_array($decoded['main_button'] ?? null)) {

        $main = $decoded['main_button'];

        $url = pjmcSafeUrl($main['url'] ?? '');

        $text = trim((string)($main['text'] ?? ''));

        if ($url !== '' && $text !== '') {

            $output['main_button'] = [
                'text' => $text,
                'url' => $url
            ];
        }
    }

    return $output;
}

/* =====================================================
   SMART COUNTDOWN — Part 1H (read-only management preview)
===================================================== */
function pjmcIndexTimer(array $row): array
{
    $raw = (string)($row['link'] ?? '');
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || !isset($decoded['timer'])) {
        return ['state' => 'none'];
    }
    try {
        require_once __DIR__ . '/notification_timer_helper.php';
        $timer = pjmcTimerFromLink($raw);
        if ($timer === null) return ['state' => 'none'];
        $parts = parse_url($timer['completion']['url']);
        if (!$parts || strtolower($parts['host'] ?? '') !== 'shivamonline.gt.tc'
            || (isset($parts['port']) && (int)$parts['port'] !== 443)) {
            throw new InvalidArgumentException('Invalid PJMC timer destination.');
        }
        $created = (int)$row['timer_created_unix'];
        $expires = (int)$row['timer_expires_unix'];
        pjmcTimerValidateWindow($timer, $created, $expires, true);
        $now = time();
        $state = !(int)$row['is_active'] || $expires <= $now ? 'expired'
            : ($timer['end_at'] <= $now ? 'completed' : 'running');
        $endIst = (new DateTimeImmutable('@' . $timer['end_at']))
            ->setTimezone(new DateTimeZone('Asia/Kolkata'));
        return ['state' => $state, 'timer' => $timer, 'expires' => $expires,
            'now' => $now, 'end_ist' => $endIst->format('d M Y • h:i A')];
    } catch (Throwable $e) {
        error_log('PJMC timer preview unavailable. Notification #' . (int)$row['id']);
        return ['state' => 'invalid'];
    }
}

function pjmcIndexCountdown(int $seconds): string
{
    $seconds = max(0, $seconds);
    return sprintf('%02d : %02d : %02d', intdiv($seconds, 3600),
        intdiv($seconds, 60) % 60, $seconds % 60);
}

/* =====================================================
   SEARCH & FILTER
===================================================== */

$pjmcSearch = trim(pjmcGet('q'));

$pjmcTarget = pjmcGet('target', 'all');

$pjmcStatus = pjmcGet('status', 'all');

$pjmcClass = trim(pjmcGet('class'));

$pjmcPage = max(1, (int)pjmcGet('page', '1'));

$pjmcPerPage = 15;

if (!in_array(
    $pjmcTarget,
    ['all', 'broadcast', 'class', 'student'],
    true
)) {
    $pjmcTarget = 'all';
}

if (!in_array(
    $pjmcStatus,
    ['all', 'active', 'expired'],
    true
)) {
    $pjmcStatus = 'all';
}

/* =====================================================
   ACTIVE NOTIFICATION CONDITION
===================================================== */

$pjmcActiveCondition = "

    n.created_at >= DATE_SUB(NOW(), INTERVAL 5 DAY)

    AND

    (
        n.expires_at IS NULL

        OR n.expires_at > NOW()
    )

";

/* =====================================================
   STUDENT AUDIENCE CONDITION

   Same logic used in Student Notification Center.
===================================================== */

$pjmcAudienceCondition = "

    (
        n.student_id IS NULL

        OR n.student_id = s.id
    )

    AND

    (
        n.class IS NULL

        OR FIND_IN_SET(s.class, n.class) > 0
    )

";

/* =====================================================
   BUILD SQL FILTERS
===================================================== */

$pjmcConditions = [
    'n.deleted_at IS NULL'
];

$pjmcParams = [];

if ($pjmcSearch !== '') {

    $searchValue = '%' . $pjmcSearch . '%';

    $pjmcConditions[] = "

        (
            n.title LIKE ?

            OR n.message LIKE ?

            OR CAST(n.id AS CHAR) LIKE ?

            OR n.class LIKE ?

            OR EXISTS (

                SELECT 1

                FROM students ss

                WHERE ss.id = n.student_id

                AND ss.student_name LIKE ?
            )
        )

    ";

    for ($i = 0; $i < 5; $i++) {

        $pjmcParams[] = $searchValue;
    }
}

if ($pjmcTarget === 'broadcast') {

    $pjmcConditions[] = "
        n.student_id IS NULL
        AND n.class IS NULL
    ";

} elseif ($pjmcTarget === 'class') {

    $pjmcConditions[] = "
        n.student_id IS NULL
        AND n.class IS NOT NULL
    ";

} elseif ($pjmcTarget === 'student') {

    $pjmcConditions[] = "
        n.student_id IS NOT NULL
    ";
}

if ($pjmcClass !== '') {

    $pjmcConditions[] = "

        (
            FIND_IN_SET(?, n.class) > 0

            OR EXISTS (

                SELECT 1

                FROM students sc

                WHERE sc.id = n.student_id

                AND sc.class = ?
            )
        )

    ";

    $pjmcParams[] = $pjmcClass;
    $pjmcParams[] = $pjmcClass;
}

if ($pjmcStatus === 'active') {

    $pjmcConditions[] = "
        ($pjmcActiveCondition)
    ";

} elseif ($pjmcStatus === 'expired') {

    $pjmcConditions[] = "
        NOT ($pjmcActiveCondition)
    ";
}

$pjmcWhere = implode(
    ' AND ',
    $pjmcConditions
);

/* =====================================================
   DEFAULT VALUES
===================================================== */

$pjmcNotifications = [];
$pjmcClasses = [];
$pjmcStats = [];
$pjmcError = '';

$pjmcTotalResults = 0;
$pjmcTotalPages = 1;

$pjmcReaderId = max(
    0, (int)pjmcGet('readers', '0')
);

$pjmcReaderPage = max(
    1, (int)pjmcGet('reader_page', '1')
);

$pjmcReaderFilter = pjmcGet(
    'reader_status', 'all'
);

if (!in_array(
    $pjmcReaderFilter,
    ['all', 'read', 'unread'],
    true
)) {
    $pjmcReaderFilter = 'all';
}

$pjmcReaderNotification = null;
$pjmcReaders = [];
$pjmcReaderTotal = 0;
$pjmcReaderPages = 1;

/* =====================================================
   DATABASE QUERIES
===================================================== */

try {

    /* =============================================
       DASHBOARD STATISTICS
    ============================================= */

    $statsStmt = $conn->query("

        SELECT

            COUNT(*) AS total_count,

            COALESCE(SUM(

                CASE WHEN ($pjmcActiveCondition)

                THEN 1 ELSE 0 END

            ), 0) AS active_count,

            COALESCE(SUM(

                CASE WHEN NOT ($pjmcActiveCondition)

                THEN 1 ELSE 0 END

            ), 0) AS expired_count,

            COALESCE(SUM(

                CASE WHEN DATE(n.created_at) = CURDATE()

                THEN 1 ELSE 0 END

            ), 0) AS today_count,

            COALESCE(SUM(

                CASE WHEN n.student_id IS NULL

                AND n.class IS NULL

                THEN 1 ELSE 0 END

            ), 0) AS broadcast_count

        FROM notifications n

        WHERE n.deleted_at IS NULL

    ");

    $pjmcStats = $statsStmt->fetch(
        PDO::FETCH_ASSOC
    );

    /* =============================================
       AVAILABLE CLASSES
    ============================================= */

    $classStmt = $conn->query("

        SELECT DISTINCT class

        FROM students

        WHERE class IS NOT NULL

        AND class <> ''

        ORDER BY class ASC

    ");

    $pjmcClasses = $classStmt->fetchAll(
        PDO::FETCH_COLUMN
    );

    /* =============================================
       PAGINATION COUNT
    ============================================= */

    $countStmt = $conn->prepare("

        SELECT COUNT(*)

        FROM notifications n

        WHERE $pjmcWhere

    ");

    $countStmt->execute($pjmcParams);

    $pjmcTotalResults = (int)$countStmt->fetchColumn();

    $pjmcTotalPages = max(

        1,

        (int)ceil(
            $pjmcTotalResults / $pjmcPerPage
        )
    );

    $pjmcPage = min(
        $pjmcPage,
        $pjmcTotalPages
    );

    $offset = (
        $pjmcPage - 1
    ) * $pjmcPerPage;

    /* =============================================
       FETCH NOTIFICATIONS

       Read count is calculated from notification_reads,
       not the old global notifications.is_read.
    ============================================= */

    $listStmt = $conn->prepare("

        SELECT

            n.*,

            target.student_name AS target_name,

            CASE

                WHEN ($pjmcActiveCondition)

                THEN 1 ELSE 0

            END AS is_active,

            UNIX_TIMESTAMP(n.created_at) AS timer_created_unix,
            UNIX_TIMESTAMP(LEAST(COALESCE(n.expires_at,
                DATE_ADD(n.created_at, INTERVAL 5 DAY)),
                DATE_ADD(n.created_at, INTERVAL 5 DAY))) AS timer_expires_unix,

            (

                SELECT COUNT(*)

                FROM students s

                WHERE $pjmcAudienceCondition

            ) AS audience_count,

            (

                SELECT COUNT(*)

                FROM notification_reads r

                INNER JOIN students s

                    ON s.id = r.student_id

                WHERE r.notification_id = n.id

                AND $pjmcAudienceCondition

            ) AS read_count

        FROM notifications n

        LEFT JOIN students target

            ON target.id = n.student_id

        WHERE $pjmcWhere

        ORDER BY n.created_at DESC, n.id DESC

        LIMIT $pjmcPerPage OFFSET $offset

    ");

    $listStmt->execute($pjmcParams);

    $pjmcNotifications = $listStmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    /* =============================================
       INDIVIDUAL STUDENT READ DETAILS
    ============================================= */

    if ($pjmcReaderId > 0) {

        $readerNotificationStmt = $conn->prepare("

            SELECT id, title

            FROM notifications

            WHERE id = ?

            AND deleted_at IS NULL

            LIMIT 1

        ");

        $readerNotificationStmt->execute([
            $pjmcReaderId
        ]);

        $pjmcReaderNotification =
            $readerNotificationStmt->fetch(
                PDO::FETCH_ASSOC
            );

        if ($pjmcReaderNotification) {

            $readerWhere = "

                n.id = ?

                AND n.deleted_at IS NULL

                AND $pjmcAudienceCondition

            ";

            if ($pjmcReaderFilter === 'read') {

                $readerWhere .= "
                    AND r.notification_id IS NOT NULL
                ";

            } elseif ($pjmcReaderFilter === 'unread') {

                $readerWhere .= "
                    AND r.notification_id IS NULL
                ";
            }

            $readerFrom = "

                FROM notifications n

                CROSS JOIN students s

                LEFT JOIN notification_reads r

                    ON r.student_id = s.id

                    AND r.notification_id = n.id

                WHERE $readerWhere

            ";

            $readerCountStmt = $conn->prepare(

                "SELECT COUNT(*) " . $readerFrom

            );

            $readerCountStmt->execute([
                $pjmcReaderId
            ]);

            $pjmcReaderTotal =
                (int)$readerCountStmt->fetchColumn();

            $pjmcReaderPages = max(

                1,

                (int)ceil(
                    $pjmcReaderTotal / 50
                )
            );

            $pjmcReaderPage = min(

                $pjmcReaderPage,

                $pjmcReaderPages
            );

            $readerOffset =
                ($pjmcReaderPage - 1) * 50;

            $readerStmt = $conn->prepare("

                SELECT

                    s.id,

                    s.student_name,

                    s.class,

                    r.read_at,

                    CASE

                        WHEN r.notification_id IS NULL

                        THEN 0 ELSE 1

                    END AS is_read

                $readerFrom

                ORDER BY

                    is_read DESC,

                    s.student_name ASC,

                    s.id ASC

                LIMIT 50 OFFSET $readerOffset

            ");

            $readerStmt->execute([
                $pjmcReaderId
            ]);

            $pjmcReaders = $readerStmt->fetchAll(
                PDO::FETCH_ASSOC
            );
        }
    }

} catch (Throwable $e) {

    error_log(
        'PJMC Admin Notification List: '
        . $e->getMessage()
    );

    $pjmcError =
        'Unable to load notifications. Please check database configuration.';
}

/* =====================================================
   PRESERVE FILTERS IN URL
===================================================== */

function pjmcListUrl($overrides = [])
{
    global $pjmcSearch,
           $pjmcTarget,
           $pjmcStatus,
           $pjmcClass,
           $pjmcPage;

    $params = array_merge([

        'q' => $pjmcSearch,

        'target' => $pjmcTarget,

        'status' => $pjmcStatus,

        'class' => $pjmcClass,

        'page' => $pjmcPage

    ], $overrides);

    $params = array_filter(

        $params,

        function ($value) {
            return $value !== '' && $value !== null;
        }
    );

    return 'index.php?' . http_build_query($params);
}

/* =====================================================
   FIRESTORE OUTBOX DASHBOARD (local confirmation, not live health)
   Keep notification list available if the outbox is unavailable.
===================================================== */
$pjmcFsStats = null;
$pjmcFsById = [];
$pjmcFsErrors = [];
$pjmcFsLegacy = null;
$pjmcFsNoRecipients = null;
$pjmcFsLoadError = false;
$pjmcPushPending = null;
try {
    $fsStmt = $conn->query("SELECT COUNT(*) AS total,
        COALESCE(SUM(operation='upsert' AND applied_revision>=revision),0) AS confirmed_upserts,
        COALESCE(SUM(applied_revision<revision),0) AS pending,
        COALESCE(SUM(operation='upsert' AND applied_revision<revision),0) AS pending_upserts,
        COALESCE(SUM(operation='delete' AND applied_revision<revision),0) AS pending_deletes,
        COALESCE(SUM(operation='delete' AND applied_revision>=revision),0) AS confirmed_deletes,
        COALESCE(SUM(applied_revision<revision AND last_error IS NOT NULL),0) AS errors
        FROM notification_firestore_outbox");
    $pjmcFsStats = array_map('intval', $fsStmt->fetch(PDO::FETCH_ASSOC) ?: []);
    $fsStmt->closeCursor();
    // Step 10 push queue. Do not hide the original Firestore stats if migration is missing.
    try {
        $pjmcPushPending = (int)$conn->query('SELECT COUNT(*) FROM notification_firestore_outbox WHERE push_target_revision>push_sent_revision')->fetchColumn();
    } catch (Throwable $e) { error_log('PJMC push queue unavailable; verify Step 10 migration.'); }


    // Only aggregate visible notifications, using one prepared query.
    $ids = array_map('intval', array_column($pjmcNotifications, 'id'));
    if ($ids) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $fsStmt = $conn->prepare("SELECT notification_id, COUNT(*) AS tracked,
            COALESCE(SUM(operation='upsert' AND applied_revision>=revision),0) AS confirmed,
            COALESCE(SUM(applied_revision<revision),0) AS pending,
            COALESCE(SUM(operation='delete' AND applied_revision>=revision),0) AS removed,
            COALESCE(SUM(applied_revision<revision AND last_error IS NOT NULL),0) AS errors
            FROM notification_firestore_outbox WHERE notification_id IN ($marks)
            GROUP BY notification_id");
        $fsStmt->execute($ids);
        foreach ($fsStmt->fetchAll(PDO::FETCH_ASSOC) as $fsRow) {
            $pjmcFsById[(int)$fsRow['notification_id']] = array_map('intval', $fsRow);
        }
        $fsStmt->closeCursor();
    }

    // Same definition as migrate_notifications.php: entire legacy records
    // without an existing outbox entry, not every missing recipient copy.
    $fsLegacy = "n.deleted_at IS NULL AND ($pjmcActiveCondition)
        AND NOT EXISTS (SELECT 1 FROM notification_firestore_outbox o WHERE o.notification_id=n.id)";
    $fsEligible = "SELECT 1 FROM students s WHERE s.id>0 AND ($pjmcAudienceCondition)";
    $pjmcFsLegacy = (int)$conn->query("SELECT COUNT(*) FROM notifications n WHERE $fsLegacy AND EXISTS ($fsEligible)")->fetchColumn();
    $pjmcFsNoRecipients = (int)$conn->query("SELECT COUNT(*) FROM notifications n WHERE $fsLegacy AND NOT EXISTS ($fsEligible)")->fetchColumn();
    $fsStmt = $conn->query("SELECT notification_id,student_id,operation,attempts,last_error,queued_at
        FROM notification_firestore_outbox
        WHERE applied_revision<revision AND last_error IS NOT NULL
        ORDER BY queued_at DESC, notification_id DESC, student_id ASC LIMIT 8");
    $pjmcFsErrors = $fsStmt->fetchAll(PDO::FETCH_ASSOC);
    $fsStmt->closeCursor();
} catch (Throwable $e) {
    error_log('PJMC notification dashboard outbox: ' . $e->getMessage());
    $pjmcFsLoadError = true;
}
// Reuse existing manager's CSRF contract; it handles POST and redirects.
if (empty($_SESSION['pjmc_firestore_sync_csrf'])) {
    $_SESSION['pjmc_firestore_sync_csrf'] = bin2hex(random_bytes(32));
}
$pjmcFsCsrf = $_SESSION['pjmc_firestore_sync_csrf'];

$pjmcSuccessMessage = $_SESSION['success'] ?? '';
$pjmcErrorMessage = $_SESSION['error'] ?? '';

unset($_SESSION['success'], $_SESSION['error']);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>Notification Management | PJMC</title>

<link rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link rel="stylesheet"
      href="../assets/css/admin.css">

<style>

body {
    background: #edf2fa;
}

.pjmc-notifications {

    --pj-primary: #5869e9;
    --pj-secondary: #8b5cf6;
    --pj-dark: #263248;
    --pj-muted: #78849b;

    color: var(--pj-dark);

    padding-bottom: 45px;
}

.pjmc-notifications .glass-panel {

    background: rgba(255,255,255,.72);

    backdrop-filter: blur(22px);

    -webkit-backdrop-filter: blur(22px);

    border: 1px solid rgba(255,255,255,.95);

    border-radius: 22px;

    box-shadow:
        0 10px 30px rgba(55,72,115,.07);
}

/* HEADER */

.pjmc-hero {

    padding: 27px;

    border-radius: 24px;

    color: white;

    background:
        linear-gradient(
            135deg,
            #5267e8,
            #8b5cf6
        );

    box-shadow:
        0 12px 32px rgba(82,103,232,.20);

    margin-bottom: 22px;
}

.pjmc-hero h2 {

    font-size: 25px;

    font-weight: 800;

    margin: 0;
}

.pjmc-hero p {

    margin: 7px 0 0;

    font-size: 13px;

    opacity: .88;
}

.pjmc-hero-buttons {

    display: flex;

    gap: 9px;

    flex-wrap: wrap;
}

.pjmc-create,
.pjmc-delete-all {

    display: inline-flex;

    align-items: center;

    gap: 8px;

    padding: 12px 15px;

    border-radius: 13px;

    text-decoration: none;

    font-size: 13px;

    font-weight: 700;
}

.pjmc-create {

    background: white;

    color: var(--pj-primary);
}

.pjmc-delete-all {

    background: rgba(255,255,255,.15);

    border: 1px solid rgba(255,255,255,.3);

    color: white;
}

.pjmc-delete-all:hover {
    color: white;
}

/* STATS */

.pjmc-stat-grid {

    display: grid;

    grid-template-columns: repeat(5, minmax(0,1fr));

    gap: 13px;

    margin-bottom: 22px;
}

.pjmc-stat {

    padding: 19px 16px;
}

.pjmc-stat-icon {

    width: 42px;

    height: 42px;

    border-radius: 14px;

    display: grid;

    place-items: center;

    background: #e9edff;

    color: var(--pj-primary);

    font-size: 18px;

    margin-bottom: 14px;
}

.pjmc-stat-value {

    font-size: 27px;

    font-weight: 800;

    line-height: 1.2;
}

.pjmc-stat-label {

    font-size: 12px;

    color: var(--pj-muted);

    margin-top: 6px;
}

/* SEARCH & FILTER */

.pjmc-filter-panel {

    padding: 18px;

    margin-bottom: 22px;
}

.pjmc-notifications .form-control,
.pjmc-notifications .form-select {

    border-radius: 12px;

    min-height: 44px;

    border: 1px solid #dce4f1;

    background: rgba(255,255,255,.9);

    font-size: 13px;
}

.pjmc-filter-button {

    border: 0;

    border-radius: 12px;

    padding: 12px 18px;

    color: white;

    background: var(--pj-primary);

    font-size: 13px;

    font-weight: 700;
}

.pjmc-reset {

    border-radius: 12px;

    padding: 12px 15px;

    color: #65738d;

    background: #e7ecf6;

    text-decoration: none;

    font-size: 13px;

    font-weight: 700;
}

/* NOTIFICATION CARDS */

.pjmc-list {

    display: grid;

    grid-template-columns: repeat(2, minmax(0,1fr));

    gap: 16px;
}

.pjmc-card {

    padding: 20px;

    min-width: 0;
}

.pjmc-card-header {

    display: flex;

    align-items: flex-start;

    gap: 12px;
}

.pjmc-card-icon {

    width: 45px;

    height: 45px;

    flex: 0 0 45px;

    display: grid;

    place-items: center;

    border-radius: 14px;

    background: #e8edff;

    color: var(--pj-primary);

    font-size: 19px;
}

.pjmc-card-title {

    font-size: 16px;

    font-weight: 800;

    margin: 0;

    line-height: 1.5;

    overflow-wrap: anywhere;
}

.pjmc-card-id {

    font-size: 11px;

    color: var(--pj-muted);

    margin-top: 3px;
}

.pjmc-status {

    margin-left: auto;

    padding: 5px 10px;

    border-radius: 20px;

    font-size: 10px;

    font-weight: 800;

    white-space: nowrap;
}

.pjmc-active {

    color: #17834c;

    background: #def5e8;
}

.pjmc-expired {

    color: #8b6a39;

    background: #f6eddb;
}

.pjmc-message {

    color: #647187;

    font-size: 13px;

    line-height: 1.7;

    margin: 15px 0;

    overflow-wrap: anywhere;
}

.pjmc-image {

    display: block;

    width: 100%;

    max-height: 230px;

    object-fit: contain;

    background: #edf1fa;

    border-radius: 15px;

    margin-bottom: 15px;
}

.pjmc-target {

    display: inline-flex;

    gap: 6px;

    align-items: center;

    background: #eaf0ff;

    color: #5365ba;

    border-radius: 9px;

    padding: 6px 10px;

    font-size: 11px;

    font-weight: 700;
}

/* ACTION BUTTON PREVIEW */

.pjmc-links {

    display: flex;

    gap: 6px;

    flex-wrap: wrap;

    margin-top: 12px;
}

.pjmc-link-preview {

    color: var(--pj-primary);

    border: 1px solid #dce4fa;

    background: #f0f3ff;

    padding: 7px 10px;

    text-decoration: none;

    border-radius: 9px;

    font-size: 11px;

    font-weight: 700;

    overflow-wrap: anywhere;
}

.pjmc-main-link {

    display: block;

    text-align: center;

    margin-top: 9px;

    padding: 10px;

    border-radius: 11px;

    background: var(--pj-primary);

    color: white;

    text-decoration: none;

    font-size: 12px;

    font-weight: 700;
}

.pjmc-main-link:hover {
    color: white;
}

/* Smart Countdown management preview */
.pjmc-timer-panel { margin-top: 12px; padding: 12px; border-radius: 14px;
    background: rgba(237,242,253,.72); border: 1px solid rgba(150,166,195,.25); }
.pjmc-timer-meta { display:flex; align-items:center; justify-content:space-between;
    flex-wrap:wrap; gap:6px; font-size:11px; font-weight:700; }
.pjmc-timer-panel .pjmc-timer-button { display:flex; align-items:center;
    justify-content:center; box-sizing:border-box; width:100%; min-height:40px;
    font-variant-numeric:tabular-nums; overflow-wrap:anywhere; }
.pjmc-timer-detail { font-size:11px; margin-top:7px; overflow-wrap:anywhere; }
.pjmc-timer-panel [hidden] { display:none !important; }

/* READ ANALYTICS */

.pjmc-analytics {

    background: rgba(237,242,253,.65);

    padding: 14px;

    border-radius: 15px;

    margin-top: 17px;
}

.pjmc-analytics-grid {

    display: grid;

    grid-template-columns: repeat(3,1fr);

    gap: 8px;

    text-align: center;
}

.pjmc-analytics-number {

    font-size: 21px;

    font-weight: 800;
}

.pjmc-analytics-label {

    color: var(--pj-muted);

    font-size: 10px;
}

.pjmc-progress {

    height: 7px;

    background: #dfe6f3;

    border-radius: 20px;

    overflow: hidden;

    margin: 13px 0 8px;
}

.pjmc-progress-bar {

    height: 100%;

    background: #28a66d;

    border-radius: 20px;
}

.pjmc-reader-link {

    display: block;

    text-align: center;

    text-decoration: none;

    color: var(--pj-primary);

    font-size: 12px;

    font-weight: 700;

    margin-top: 12px;
}

/* FOOTER ACTIONS */

.pjmc-date {

    margin-top: 15px;

    font-size: 11px;

    line-height: 1.8;

    color: var(--pj-muted);
}

.pjmc-card-footer {

    display: flex;

    gap: 9px;

    margin-top: 16px;

    padding-top: 15px;

    border-top: 1px solid #e3e9f4;
}

.pjmc-edit-btn,
.pjmc-delete-btn {

    flex: 1;

    text-align: center;

    text-decoration: none;

    padding: 11px;

    border-radius: 11px;

    font-size: 12px;

    font-weight: 700;
}

.pjmc-edit-btn {

    background: #e7edff;

    color: #5367df;
}

.pjmc-delete-btn {

    background: #ffe8eb;

    color: #d94458;
}

/* READER DETAILS */

.pjmc-reader-panel {

    padding: 20px;

    margin-bottom: 22px;
}

.pjmc-reader-panel h4 {

    font-weight: 800;

    font-size: 18px;
}

.pjmc-reader-filter {

    display: flex;

    flex-wrap: wrap;

    gap: 8px;

    margin: 16px 0;
}

.pjmc-reader-filter a {

    padding: 8px 12px;

    border-radius: 10px;

    background: #e9edf8;

    color: #58657d;

    text-decoration: none;

    font-size: 12px;

    font-weight: 700;
}

.pjmc-reader-filter a.selected {

    background: var(--pj-primary);

    color: white;
}

.pjmc-reader-table {

    font-size: 13px;
}

.pjmc-reader-table td,
.pjmc-reader-table th {

    padding: 13px;

    vertical-align: middle;
}

/* PAGINATION */

.pjmc-pagination {

    display: flex;

    align-items: center;

    justify-content: center;

    flex-wrap: wrap;

    gap: 10px;

    margin: 25px 0;
}

.pjmc-pagination a {

    padding: 10px 15px;

    background: white;

    color: var(--pj-primary);

    border-radius: 11px;

    text-decoration: none;

    font-size: 12px;

    font-weight: 700;
}

.pjmc-page-number {

    color: var(--pj-muted);

    font-size: 13px;
}

/* EMPTY STATE */

.pjmc-empty {

    text-align: center;

    padding: 45px 20px;
}

.pjmc-empty-icon {

    width: 75px;

    height: 75px;

    margin: 0 auto 17px;

    display: grid;

    place-items: center;

    border-radius: 23px;

    color: var(--pj-primary);

    background: #e7edff;

    font-size: 28px;
}

/* RESPONSIVE */

@media(max-width:1100px) {

    .pjmc-stat-grid {

        grid-template-columns: repeat(3,minmax(0,1fr));
    }
}

@media(max-width:760px) {

    .pjmc-list {

        grid-template-columns: 1fr;
    }

    .pjmc-stat-grid {

        grid-template-columns: repeat(2,minmax(0,1fr));

        gap: 9px;
    }

    .pjmc-stat {

        padding: 15px;
    }

    .pjmc-hero {

        padding: 20px;
    }

    .pjmc-hero h2 {

        font-size: 21px;
    }

    .pjmc-card {

        padding: 16px;
    }

    .pjmc-stat-value {

        font-size: 24px;
    }
}

/* Firestore tools: keep the original glass design. */
.pjmc-fs-panel {padding:20px;margin-bottom:22px;}
.pjmc-fs-heading {font-size:18px;font-weight:800;margin:0;}
.pjmc-fs-sub {font-size:12px;color:var(--pj-muted);line-height:1.65;margin:6px 0 0;}
.pjmc-fs-tools {display:flex;flex-wrap:wrap;gap:9px;margin:16px 0;align-items:stretch;}
.pjmc-fs-tools form {margin:0;display:flex;}
.pjmc-fs-btn {display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:11px 14px;border:0;border-radius:12px;background:#e9edff;color:#5367df;font-size:13px;font-weight:700;text-decoration:none;min-height:44px;}
.pjmc-fs-btn.primary {background:var(--pj-primary);color:#fff;}
.pjmc-fs-btn:disabled {opacity:.45;cursor:not-allowed;}
.pjmc-fs-metrics {display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin:15px 0;}
.pjmc-fs-metric {border:1px solid #e1e7f4;background:#f5f7fd;border-radius:14px;padding:14px;min-width:0;}
.pjmc-fs-metric strong {font-size:24px;display:block;line-height:1.2;color:#5367df;overflow-wrap:anywhere;}
.pjmc-fs-metric small {font-size:11px;color:#647187;display:block;margin-top:5px;}
.pjmc-fs-metric.warn strong {color:#a56816;}
.pjmc-fs-metric.ok strong {color:#17834c;}
.pjmc-fs-card {margin-top:14px;padding:12px;border:1px solid #e0e7f4;background:#f5f7fd;border-radius:13px;}
.pjmc-fs-card-title {display:flex;gap:8px;align-items:center;flex-wrap:wrap;font-size:12px;font-weight:700;}
.pjmc-fs-card-meta {font-size:11px;line-height:1.8;color:#647187;margin-top:7px;}
.pjmc-fs-state {padding:4px 8px;border-radius:12px;font-size:10px;font-weight:800;background:#e5eaf3;color:#536079;}
.pjmc-fs-state.ok {background:#def5e8;color:#17834c;}
.pjmc-fs-state.warn {background:#f6eddb;color:#8b5b1b;}
.pjmc-fs-error-table {font-size:12px;overflow-wrap:anywhere;}
.pjmc-fs-error-table td {vertical-align:middle;}
.pjmc-fs-status-note {border-left:3px solid #a3b1e9;padding:8px 12px;color:#647187;font-size:12px;line-height:1.7;margin-top:12px;}
@media(max-width:760px){.pjmc-fs-metrics{grid-template-columns:repeat(2,minmax(0,1fr));}.pjmc-fs-panel{padding:15px;}.pjmc-fs-tools form,.pjmc-fs-tools a{flex:1 1 140px;}.pjmc-fs-tools button{width:100%;}}
</style>

</head>

<body>

<?php include __DIR__ . '/../includes/sidebar.php'; ?>

<div class="main-content">

<?php include __DIR__ . '/../includes/topbar.php'; ?>

<div class="container-fluid mt-4 pjmc-notifications">

<!-- SUCCESS MESSAGE -->

<?php if ($pjmcSuccessMessage !== ''): ?>

    <div class="alert alert-success">

        <i class="fa-solid fa-circle-check"></i>

        <?= pjmcEscape($pjmcSuccessMessage) ?>

    </div>

<?php endif; ?>

<!-- ERROR MESSAGE -->

<?php if (
    $pjmcErrorMessage !== '' ||
    $pjmcError !== ''
): ?>

    <div class="alert alert-danger">

        <i class="fa-solid fa-circle-exclamation"></i>

        <?= pjmcEscape(
            $pjmcError ?: $pjmcErrorMessage
        ) ?>

    </div>

<?php endif; ?>

<!-- HEADER -->

<div class="pjmc-hero">

    <div class="d-flex flex-wrap
                align-items-center
                justify-content-between gap-3">

        <div>

            <h2>

                <i class="fa-solid fa-bell me-2"></i>

                Notification Management

            </h2>

            <p>

                Manage PJMC student notifications,
                actions and read activity.

            </p>

        </div>

        <div class="pjmc-hero-buttons">

            <a href="add.php" class="pjmc-create">

                <i class="fa-solid fa-plus"></i>

                Create Notification

            </a>

            <a href="delete_all.php"
               class="pjmc-delete-all">

                <i class="fa-solid fa-trash"></i>

                Delete All

            </a>

        </div>

    </div>

</div>

<!-- DASHBOARD STATISTICS -->

<div class="pjmc-stat-grid">

<?php

$pjmcStatCards = [

    [
        'label' => 'Total Notifications',
        'value' => $pjmcStats['total_count'] ?? 0,
        'icon' => 'fa-bell'
    ],

    [
        'label' => 'Active Notifications',
        'value' => $pjmcStats['active_count'] ?? 0,
        'icon' => 'fa-circle-check'
    ],

    [
        'label' => 'Sent Today',
        'value' => $pjmcStats['today_count'] ?? 0,
        'icon' => 'fa-calendar-day'
    ],

    [
        'label' => 'All Students',
        'value' => $pjmcStats['broadcast_count'] ?? 0,
        'icon' => 'fa-users'
    ],

    [
        'label' => 'Expired',
        'value' => $pjmcStats['expired_count'] ?? 0,
        'icon' => 'fa-clock'
    ]

];

?>

<?php foreach ($pjmcStatCards as $stat): ?>

    <div class="pjmc-stat glass-panel">

        <div class="pjmc-stat-icon">

            <i class="fa-solid <?= pjmcEscape(
                $stat['icon']
            ) ?>"></i>

        </div>

        <div class="pjmc-stat-value">

            <?= (int)$stat['value'] ?>

        </div>

        <div class="pjmc-stat-label">

            <?= pjmcEscape($stat['label']) ?>

        </div>

    </div>

<?php endforeach; ?>

</div>

<!-- FIRESTORE OPERATIONS -->
<section class="pjmc-fs-panel glass-panel" id="firestoreTools">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
            <h4 class="pjmc-fs-heading"><i class="fa-solid fa-cloud-arrow-up me-2"></i>Firebase Sync Center</h4>
            <p class="pjmc-fs-sub">Firestore: pjmc-live-chat &nbsp;·&nbsp; FCM: pjmc-student<br>Manage pending inbox operations and legacy migration from one place.</p>
        </div>
        <span class="pjmc-fs-state <?= $pjmcFsLoadError ? 'warn' : 'ok' ?>"><?= $pjmcFsLoadError ? 'Outbox check incomplete' : 'Outbox available' ?></span>
    </div>
    <div class="pjmc-fs-tools">
        <a class="pjmc-fs-btn" href="firestore_sync.php"><i class="fa-solid fa-arrows-rotate"></i> Sync Manager</a>
        <a class="pjmc-fs-btn" href="migrate_notifications.php"><i class="fa-solid fa-database"></i> Migration Manager</a>
        <a class="pjmc-fs-btn" href="firebase_notification.php" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-plug"></i> Connection Test</a>
        <form method="POST" action="firestore_sync.php" data-pjmc-retry>
            <input type="hidden" name="csrf_token" value="<?= pjmcEscape($pjmcFsCsrf) ?>">
            <input type="hidden" name="action" value="retry">
            <button class="pjmc-fs-btn primary" type="submit" <?= $pjmcFsLoadError || $pjmcPushPending === null ? 'disabled' : '' ?>><i class="fa-solid fa-rotate"></i> Retry &amp; Cleanup</button>
        </form>
    </div>
    <div id="pjmcActivityRetry" class="small mb-2" role="status" aria-live="polite">Automatic retry and retention cleanup run on eligible admin visits. No background scheduler.</div>
    <?php if ($pjmcPushPending === null): ?><div class="alert alert-warning small">Push queue status unavailable. Verify Step 10 SQL migration.</div><?php endif; ?>
    <?php if ($pjmcFsLoadError): ?>
        <div class="alert alert-warning small mb-2">Some sync statistics could not be loaded. Verify the outbox table and database configuration. Existing notification tools remain available.</div>
    <?php endif; ?>
    <div class="pjmc-fs-metrics">
        <?php foreach ([
            ['Tracked inbox records', $pjmcFsStats['total'] ?? null, ''],
            ['Confirmed upserts', $pjmcFsStats['confirmed_upserts'] ?? null, 'ok'],
            ['Pending operations', $pjmcFsStats['pending'] ?? null, 'warn'],
            ['Tray push pending', $pjmcPushPending, 'warn'],
            ['Pending create / edit', $pjmcFsStats['pending_upserts'] ?? null, 'warn'],
            ['Pending deletes', $pjmcFsStats['pending_deletes'] ?? null, 'warn'],
            ['Confirmed deletes', $pjmcFsStats['confirmed_deletes'] ?? null, 'ok'],
            ['Pending with errors', $pjmcFsStats['errors'] ?? null, 'warn'],
            ['Legacy to migrate', $pjmcFsLegacy, 'warn'],
        ] as $metric): ?>
        <div class="pjmc-fs-metric <?= pjmcEscape($metric[2]) ?>">
            <strong><?= $metric[1] === null ? '—' : (int)$metric[1] ?></strong><small><?= pjmcEscape($metric[0]) ?></small>
        </div>
        <?php endforeach; ?>
    </div>
    <?php if ($pjmcFsNoRecipients !== null && $pjmcFsNoRecipients > 0): ?>
        <p class="pjmc-fs-sub"><?= $pjmcFsNoRecipients ?> active untracked notification(s) have no eligible students.</p>
    <?php endif; ?>
    <div class="pjmc-fs-status-note">Counts are recorded MySQL outbox revisions, not a live Firebase health check or FCM delivery receipts. Inbox records are per student; legacy counts are per notification. Use Connection Test for live Firestore read connectivity. Retry runs a bounded batch and opens Sync Manager with the result.</div>
    <?php if ($pjmcFsErrors): ?>
        <details class="mt-3">
            <summary class="fw-bold small">Recent pending errors (up to 8)</summary>
            <div class="table-responsive mt-2"><table class="table pjmc-fs-error-table mb-0">
                <thead><tr><th>Notification</th><th>Student</th><th>Operation</th><th>Attempts</th><th>Last error</th></tr></thead><tbody>
                <?php foreach ($pjmcFsErrors as $fsError): ?>
                <tr><td>#<?= (int)$fsError['notification_id'] ?></td><td><?= (int)$fsError['student_id'] ?></td><td><?= pjmcEscape($fsError['operation']) ?></td><td><?= (int)$fsError['attempts'] ?></td><td><?= pjmcEscape(pjmcShortText($fsError['last_error'], 180)) ?></td></tr>
                <?php endforeach; ?>
                </tbody></table></div>
            <a href="firestore_sync.php" class="pjmc-reader-link">View full pending queue</a>
        </details>
    <?php endif; ?>
</section>

<!-- SEARCH AND FILTER -->

<div class="pjmc-filter-panel glass-panel">

    <form method="GET" action="index.php">

        <div class="row g-2 align-items-end">

            <div class="col-lg-4 col-md-6">

                <label class="form-label small fw-bold">

                    Search Notification

                </label>

                <input

                    type="search"

                    name="q"

                    class="form-control"

                    placeholder="Title, message, ID or student..."

                    maxlength="200"

                    value="<?= pjmcEscape(
                        $pjmcSearch
                    ) ?>"

                >

            </div>

            <div class="col-lg-2 col-md-6">

                <label class="form-label small fw-bold">

                    Target

                </label>

                <select name="target"
                        class="form-select">

                    <?php

                    $targetOptions = [

                        'all' => 'All Targets',

                        'broadcast' => 'All Students',

                        'class' => 'Class',

                        'student' => 'Personal'
                    ];

                    ?>

                    <?php foreach (
                        $targetOptions as $key => $label
                    ): ?>

                        <option

                            value="<?= pjmcEscape($key) ?>"

                            <?= $pjmcTarget === $key
                                ? 'selected' : '' ?>

                        >

                            <?= pjmcEscape($label) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="col-lg-2 col-md-6">

                <label class="form-label small fw-bold">

                    Class

                </label>

                <select name="class"
                        class="form-select">

                    <option value="">All Classes</option>

                    <?php foreach ($pjmcClasses as $class): ?>

                        <option

                            value="<?= pjmcEscape($class) ?>"

                            <?= $pjmcClass === (string)$class
                                ? 'selected' : '' ?>

                        >

                            <?= pjmcEscape($class) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="col-lg-2 col-md-6">

                <label class="form-label small fw-bold">

                    Status

                </label>

                <select name="status"
                        class="form-select">

                    <option value="all"
                        <?= $pjmcStatus === 'all'
                            ? 'selected' : '' ?>>
                        All Status
                    </option>

                    <option value="active"
                        <?= $pjmcStatus === 'active'
                            ? 'selected' : '' ?>>
                        Active
                    </option>

                    <option value="expired"
                        <?= $pjmcStatus === 'expired'
                            ? 'selected' : '' ?>>
                        Expired
                    </option>

                </select>

            </div>

            <div class="col-lg-2">

                <div class="d-flex gap-2">

                    <button type="submit"
                            class="pjmc-filter-button">

                        <i class="fa-solid fa-filter"></i>

                        Filter

                    </button>

                    <a href="index.php"
                       class="pjmc-reset"
                       title="Reset Filters">

                        <i class="fa-solid fa-rotate-left"></i>

                    </a>

                </div>

            </div>

        </div>

    </form>

</div>

<!-- INDIVIDUAL READ DETAILS -->

<?php if ($pjmcReaderNotification): ?>

<div class="pjmc-reader-panel glass-panel"
     id="readerDetails">

    <div class="d-flex justify-content-between
                align-items-start gap-3">

        <div>

            <h4>

                <i class="fa-solid fa-chart-simple me-2"></i>

                Student Read Activity (SQL Mirror)

            </h4>

            <div class="text-muted small">

                #<?= (int)$pjmcReaderNotification['id'] ?>

                •

                <?= pjmcEscape(
                    $pjmcReaderNotification['title']
                ) ?>

            </div>

        </div>

        <a href="<?= pjmcEscape(pjmcListUrl()) ?>"
           class="pjmc-reset">

            <i class="fa-solid fa-xmark"></i>

        </a>

    </div>

    <p class="small text-muted">This list is the SQL mirror and can lag behind Native App changes. <a href="notification_read_analytics.php?id=<?= (int)$pjmcReaderNotification['id'] ?>">Verify live Web + Native read status</a>.</p>

    <div class="pjmc-reader-filter">

        <?php foreach (
            ['all'=>'All Students',
             'read'=>'Read',
             'unread'=>'Unread'] as $key => $label
        ): ?>

            <a

                class="<?= $pjmcReaderFilter === $key
                    ? 'selected' : '' ?>"

                href="<?= pjmcEscape(
                    pjmcListUrl([

                        'readers' => $pjmcReaderId,

                        'reader_status' => $key,

                        'reader_page' => 1

                    ]) . '#readerDetails'
                ) ?>"

            >

                <?= pjmcEscape($label) ?>

            </a>

        <?php endforeach; ?>

    </div>

    <div class="table-responsive">

        <table class="table pjmc-reader-table">

            <thead>

                <tr>

                    <th>ID</th>

                    <th>Student Name</th>

                    <th>Class</th>

                    <th>Status</th>

                    <th>Read Time</th>

                </tr>

            </thead>

            <tbody>

            <?php foreach ($pjmcReaders as $reader): ?>

                <tr>

                    <td>

                        #<?= (int)$reader['id'] ?>

                    </td>

                    <td>

                        <?= pjmcEscape(
                            $reader['student_name']
                        ) ?>

                    </td>

                    <td>

                        <?= pjmcEscape(
                            $reader['class']
                        ) ?>

                    </td>

                    <td>

                        <span class="pjmc-status <?=
                            $reader['is_read']
                            ? 'pjmc-active'
                            : 'pjmc-expired'
                        ?>">

                            <?= $reader['is_read']
                                ? 'Read'
                                : 'Unread' ?>

                        </span>

                    </td>

                    <td>

                        <?= pjmcEscape(
                            pjmcDate($reader['read_at'])
                        ) ?>

                    </td>

                </tr>

            <?php endforeach; ?>

            <?php if (!$pjmcReaders): ?>

                <tr>

                    <td colspan="5"
                        class="text-center text-muted">

                        No matching students.

                    </td>

                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

    <div class="pjmc-pagination">

        <?php if ($pjmcReaderPage > 1): ?>

            <a href="<?= pjmcEscape(
                pjmcListUrl([

                    'readers' => $pjmcReaderId,

                    'reader_status' => $pjmcReaderFilter,

                    'reader_page' => $pjmcReaderPage - 1

                ]) . '#readerDetails'
            ) ?>">

                Previous

            </a>

        <?php endif; ?>

        <span class="pjmc-page-number">

            <?= $pjmcReaderTotal ?> Students

            •

            Page <?= $pjmcReaderPage ?>

            of <?= $pjmcReaderPages ?>

        </span>

        <?php if (
            $pjmcReaderPage < $pjmcReaderPages
        ): ?>

            <a href="<?= pjmcEscape(
                pjmcListUrl([

                    'readers' => $pjmcReaderId,

                    'reader_status' => $pjmcReaderFilter,

                    'reader_page' => $pjmcReaderPage + 1

                ]) . '#readerDetails'
            ) ?>">

                Next

            </a>

        <?php endif; ?>

    </div>

    <small class="text-muted">

        Read activity is based on the current eligible
        student list and recorded read status.

    </small>

</div>

<?php endif; ?>

<!-- LIST TITLE -->

<div class="d-flex justify-content-between
            align-items-center mb-3">

    <h5 class="fw-bold m-0">

        Notification List

    </h5>

    <small class="text-muted">

        <?= $pjmcTotalResults ?> Results

    </small>

</div>

<!-- NOTIFICATION LIST -->

<div class="pjmc-list">

<?php foreach ($pjmcNotifications as $row): ?>

<?php

$id = (int)$row['id'];

$icon = (string)($row['icon'] ?? '');

if (!preg_match('/^fa-[a-z0-9-]+$/', $icon)) {

    $icon = 'fa-bell';
}

$isActive = (int)$row['is_active'] === 1;

$audienceCount = (int)$row['audience_count'];

$readCount = (int)$row['read_count'];

$unreadCount = max(
    0,
    $audienceCount - $readCount
);

$readPercent = $audienceCount > 0

    ? min(
        100,
        round(($readCount / $audienceCount) * 100)
    )

    : 0;

$image = pjmcSafeUrl(
    $row['image_url'] ?? ''
);

$links = pjmcParseLinks(
    $row['link'] ?? ''
);

$timerView = pjmcIndexTimer($row);

if (!empty($row['student_id'])) {

    $targetLabel =

        ($row['target_name'] ?: 'Student')

        . ' • ID: '

        . (int)$row['student_id'];

    $targetIcon = 'fa-user';

} elseif (!empty($row['class'])) {

    $targetLabel = 'Class: ' . $row['class'];

    $targetIcon = 'fa-graduation-cap';

} else {

    $targetLabel = 'All Students';

    $targetIcon = 'fa-users';
}

?>

<article class="pjmc-card glass-panel">

    <!-- TITLE -->

    <div class="pjmc-card-header">

        <div class="pjmc-card-icon">

            <i class="fa-solid <?= pjmcEscape(
                $icon
            ) ?>"></i>

        </div>

        <div class="flex-grow-1"
             style="min-width:0">

            <h3 class="pjmc-card-title">

                <?= pjmcEscape($row['title']) ?>

            </h3>

            <div class="pjmc-card-id">

                Notification #<?= $id ?>

            </div>

        </div>

        <span class="pjmc-status <?= $isActive
            ? 'pjmc-active'
            : 'pjmc-expired' ?>">

            <?= $isActive ? 'Active' : 'Expired' ?>

        </span>

    </div>

    <!-- MESSAGE -->

    <div class="pjmc-message">

        <?= nl2br(
            pjmcEscape(
                pjmcShortText($row['message'])
            )
        ) ?>

    </div>

    <!-- IMAGE -->

    <?php if ($image !== ''): ?>

        <a href="<?= pjmcEscape($image) ?>"
           target="_blank"
           rel="noopener noreferrer">

            <img

                src="<?= pjmcEscape($image) ?>"

                class="pjmc-image"

                loading="lazy"

                alt="Notification Photo"

            >

        </a>

    <?php endif; ?>

    <!-- TARGET -->

    <span class="pjmc-target">

        <i class="fa-solid <?= pjmcEscape(
            $targetIcon
        ) ?>"></i>

        <?= pjmcEscape($targetLabel) ?>

    </span>

    <!-- ACTION BUTTONS -->

    <?php if ($links['actions']): ?>

        <div class="pjmc-links">

            <?php foreach (
                $links['actions'] as $action
            ): ?>

                <a

                    href="<?= pjmcEscape(
                        $action['url']
                    ) ?>"

                    target="_blank"

                    rel="noopener noreferrer"

                    class="pjmc-link-preview"

                >

                    <?= pjmcEscape(
                        $action['text']
                    ) ?>

                    <i class="fa-solid
                              fa-arrow-up-right-from-square"></i>

                </a>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

    <!-- MAIN ACTION -->

    <?php if ($timerView['state'] === 'none' && $links['main_button']): ?>

        <a

            href="<?= pjmcEscape(
                $links['main_button']['url']
            ) ?>"

            target="_blank"

            rel="noopener noreferrer"

            class="pjmc-main-link"

        >

            <?= pjmcEscape(
                $links['main_button']['text']
            ) ?>

            <i class="fa-solid fa-arrow-right ms-1"></i>

        </a>

    <?php endif; ?>

    <!-- SMART COUNTDOWN PREVIEW — no remote reads or writes -->
    <?php if ($timerView['state'] === 'invalid'): ?>
        <div class="pjmc-timer-panel">
            <strong>Timer unavailable</strong>
            <div class="pjmc-timer-detail">Check saved timer settings or server configuration.</div>
        </div>
    <?php elseif ($timerView['state'] !== 'none'): ?>
        <?php
        $tv = $timerView['timer'];
        $tc = $tv['completion'];
        $ts = $timerView['state'];
        $expired = $ts === 'expired';
        $completed = $ts === 'completed';
        $timerText = $expired ? 'Expired' : ($completed ? $tc['text']
            : pjmcIndexCountdown($tv['end_at'] - $timerView['now']));
        $timerBackground = $expired ? '#64748B' : ($completed ? $tc['background_color'] : $tv['background_color']);
        $timerColor = $expired ? '#FFFFFF' : ($completed ? $tc['text_color'] : $tv['text_color']);
        ?>
        <div class="pjmc-timer-panel" data-pjmc-timer
             data-end="<?= (int)$tv['end_at'] ?>"
             data-expiry="<?= (int)$timerView['expires'] ?>"
             data-now="<?= (int)$timerView['now'] ?>"
             data-initial="<?= pjmcEscape($ts) ?>"
             data-final-text="<?= pjmcEscape($tc['text']) ?>"
             data-final-bg="<?= pjmcEscape($tc['background_color']) ?>"
             data-final-fg="<?= pjmcEscape($tc['text_color']) ?>">
            <div class="pjmc-timer-meta">
                <span><i class="fa-solid fa-clock"></i> Countdown Timer</span>
                <span data-timer-state><?= pjmcEscape(ucfirst($ts)) ?></span>
            </div>
            <div class="pjmc-main-link pjmc-timer-button" data-timer-display
                 style="background:<?= pjmcEscape($timerBackground) ?>;color:<?= pjmcEscape($timerColor) ?>">
                <?= pjmcEscape($timerText) ?>
            </div>
            <div class="pjmc-timer-detail">Ends: <?= pjmcEscape($timerView['end_ist']) ?> IST</div>
            <div class="pjmc-timer-detail">Final button: <?= pjmcEscape($tc['text']) ?></div>
            <?php if ($tc['title'] !== ''): ?>
                <div class="pjmc-timer-detail">Final title: <?= pjmcEscape($tc['title']) ?></div>
            <?php endif; ?>
            <?php if ($tc['message'] !== ''): ?>
                <div class="pjmc-timer-detail">Final message: <?= nl2br(pjmcEscape($tc['message'])) ?></div>
            <?php endif; ?>
            <div class="pjmc-timer-detail">Destination: <?= pjmcEscape($tc['url']) ?></div>
            <?php if ($tc['sound']): ?>
                <div class="pjmc-timer-detail"><i class="fa-solid fa-bell"></i> Completion alert requested</div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- FIRESTORE PER-NOTIFICATION STATUS -->
    <?php
    $fsCard = $pjmcFsById[$id] ?? null;
    $fsLabel = 'Not tracked'; $fsClass = '';
    if ($pjmcFsLoadError && !$fsCard) {
        $fsLabel = 'Unknown'; $fsClass = 'warn';
    } elseif ($fsCard) {
        if ($fsCard['pending'] > 0) {
            $fsLabel = $fsCard['errors'] > 0 ? 'Pending with errors' : 'Pending sync'; $fsClass = 'warn';
        } else {
            $fsLabel = 'Tracked operations confirmed'; $fsClass = 'ok';
        }
    } elseif (!$isActive) {
        $fsLabel = 'Expired · not tracked';
    } elseif ($audienceCount === 0) {
        $fsLabel = 'No eligible students';
    } else {
        $fsLabel = 'Legacy / migration needed'; $fsClass = 'warn';
    }
    ?>
    <div class="pjmc-fs-card">
        <div class="pjmc-fs-card-title"><i class="fa-solid fa-cloud"></i> Firestore <span class="pjmc-fs-state <?= pjmcEscape($fsClass) ?>"><?= pjmcEscape($fsLabel) ?></span></div>
        <?php if ($fsCard): ?>
            <div class="pjmc-fs-card-meta">Tracked: <?= $fsCard['tracked'] ?> · Confirmed upserts: <?= $fsCard['confirmed'] ?> · Pending: <?= $fsCard['pending'] ?> · Confirmed removals: <?= $fsCard['removed'] ?></div>
            <?php if ($fsCard['pending'] > 0): ?><a class="pjmc-reader-link" href="firestore_sync.php">View sync queue</a><?php endif; ?>
        <?php elseif (!$pjmcFsLoadError && $isActive && $audienceCount > 0): ?>
            <a class="pjmc-reader-link" href="migrate_notifications.php">Open Migration Manager</a>
        <?php endif; ?>
    </div>

    <!-- READ ANALYTICS -->

    <div class="pjmc-analytics">

        <div class="small text-muted mb-2">SQL mirror — may lag behind Native App reads.</div>

        <div class="pjmc-analytics-grid">

            <div>

                <div class="pjmc-analytics-number"
                     style="color:#5869e9">

                    <?= $audienceCount ?>

                </div>

                <div class="pjmc-analytics-label">

                    Eligible Students

                </div>

            </div>

            <div>

                <div class="pjmc-analytics-number"
                     style="color:#22995f">

                    <?= $readCount ?>

                </div>

                <div class="pjmc-analytics-label">

                    Read

                </div>

            </div>

            <div>

                <div class="pjmc-analytics-number"
                     style="color:#df953d">

                    <?= $unreadCount ?>

                </div>

                <div class="pjmc-analytics-label">

                    Unread

                </div>

            </div>

        </div>

        <div class="pjmc-progress"

             role="progressbar"

             aria-label="Read percentage"

             aria-valuemin="0"

             aria-valuemax="100"

             aria-valuenow="<?= $readPercent ?>">

            <div class="pjmc-progress-bar"
                 style="width:<?= $readPercent ?>%">
            </div>

        </div>

        <div class="d-flex justify-content-between
                    small text-muted">

            <span>Read Progress</span>

            <strong><?= $readPercent ?>%</strong>

        </div>

        <a

            href="<?= pjmcEscape(
                pjmcListUrl([

                    'readers' => $id,

                    'reader_status' => 'all',

                    'reader_page' => 1

                ]) . '#readerDetails'
            ) ?>"

            class="pjmc-reader-link"

        >

            <i class="fa-solid fa-users-viewfinder"></i>

            View SQL Read Details

        </a>

    </div>

    <a class="pjmc-reader-link" href="notification_read_analytics.php?id=<?= (int)$id ?>"><i class="fa-solid fa-chart-simple"></i> Verify Live Web + Native Read Status</a>

    <!-- TIME DETAILS -->

    <div class="pjmc-date">

        <div>

            <i class="fa-regular fa-clock"></i>

            Sent:

            <?= pjmcEscape(
                pjmcDate($row['created_at'])
            ) ?>

        </div>

        <?php if (
            !empty($row['updated_at']) &&
            $row['updated_at'] > $row['created_at']
        ): ?>

            <div>

                <i class="fa-solid fa-pen-to-square"></i>

                Updated:

                <?= pjmcEscape(
                    pjmcDate($row['updated_at'])
                ) ?>

            </div>

        <?php endif; ?>

    </div>

    <!-- ADMIN ACTIONS -->

    <div class="pjmc-card-footer">

        <a href="edit.php?id=<?= $id ?>"
           class="pjmc-edit-btn">

            <i class="fa-solid fa-pen"></i>

            Edit

        </a>

        <a href="delete.php?id=<?= $id ?>"
           class="pjmc-delete-btn">

            <i class="fa-solid fa-trash"></i>

            Delete

        </a>

    </div>

</article>

<?php endforeach; ?>

</div>

<!-- EMPTY STATE -->

<?php if (!$pjmcNotifications && !$pjmcError): ?>

    <div class="pjmc-empty glass-panel">

        <div class="pjmc-empty-icon">

            <i class="fa-regular fa-bell-slash"></i>

        </div>

        <h5 class="fw-bold">

            No Notifications Found

        </h5>

        <p class="text-muted small">

            Create a new notification or change
            your search filters.

        </p>

        <a href="add.php"
           class="pjmc-filter-button
                  text-decoration-none">

            <i class="fa-solid fa-plus"></i>

            Create Notification

        </a>

    </div>

<?php endif; ?>

<!-- PAGINATION -->

<?php if ($pjmcTotalPages > 1): ?>

<div class="pjmc-pagination">

    <?php if ($pjmcPage > 1): ?>

        <a href="<?= pjmcEscape(
            pjmcListUrl(['page' => 1])
        ) ?>">

            First

        </a>

        <a href="<?= pjmcEscape(
            pjmcListUrl(['page' => $pjmcPage - 1])
        ) ?>">

            <i class="fa-solid fa-chevron-left"></i>

            Previous

        </a>

    <?php endif; ?>

    <span class="pjmc-page-number">

        Page <?= $pjmcPage ?>

        of <?= $pjmcTotalPages ?>

    </span>

    <?php if ($pjmcPage < $pjmcTotalPages): ?>

        <a href="<?= pjmcEscape(
            pjmcListUrl(['page' => $pjmcPage + 1])
        ) ?>">

            Next

            <i class="fa-solid fa-chevron-right"></i>

        </a>

        <a href="<?= pjmcEscape(
            pjmcListUrl(['page' => $pjmcTotalPages])
        ) ?>">

            Last

        </a>

    <?php endif; ?>

</div>

<?php endif; ?>

<div class="text-center text-muted small mt-4">

    <i class="fa-solid fa-circle-info"></i>

    Students can access active notifications
    from the last 5 days.

    Read status is currently recorded in MySQL. Native read-status integration is pending; these counts do not indicate FCM delivery.

</div>

</div>

</div>

<script>

// Single request tied to a real foreground page visit. No timers or polling.
(function () {
    const eligible = <?= (!$pjmcFsLoadError && $pjmcPushPending !== null) ? 'true' : 'false' ?>;
    const status = document.getElementById('pjmcActivityRetry');
    const form = document.querySelector('form[data-pjmc-retry]');
    if (!eligible || !status || !form || document.visibilityState !== 'visible' || navigator.onLine === false) return;
    if (<?= (time() - (int)($_SESSION['pjmc_auto_retry_last'] ?? 0) < 120) ? 'true' : 'false' ?>) {
        status.textContent = 'Automatic retry cooling down. Manual sync remains available.'; return;
    }
    const data = new FormData(form);
    data.set('action', 'auto_retry');
    status.textContent = 'Checking pending notification sync…';
    fetch('firestore_sync.php', {method:'POST',body:data,credentials:'same-origin',cache:'no-store',redirect:'error'})
      .then(function(r){ if (!r.ok) throw new Error('Retry unavailable'); return r.json(); })
      .then(function(r){
        if (!r.ok) throw new Error('Retry unavailable');
        if (r.state === 'cooldown') { status.textContent = r.message; return; }
        const c = r.cleanup || {};
        const cleanup = ' Expiry queued: '+(c.queued||0)+', old records removed: '+(c.purged||0)+', legacy retained: '+(c.legacy||0)+', cleanup failures: '+(c.failed||0)+'.';
        if (r.state === 'idle') { status.textContent = 'No pending notification sync.'+cleanup; return; }
        status.textContent = 'Retry completed: Firestore confirmed '+r.confirmed+', FCM accepted '+r.push_accepted+
          '. Remaining: Firestore '+r.firestore_pending+', tray push '+r.push_pending+
          '. Open Sync Manager for current details. FCM acceptance is not delivery.'+cleanup;
      }).catch(function(){status.textContent = 'Automatic retry not confirmed. Use Sync Manager to check the queue.';});
})();

document.querySelectorAll('form[data-pjmc-retry]').forEach(function(form) {
    form.addEventListener('submit', function() {
        var button = form.querySelector('button');
        if (button) { button.disabled = true; button.textContent = 'Syncing…'; }
    });
});

// Local countdown preview only; the server timestamp avoids dependence on the
// administrator's configured timezone. No Firebase or network requests here.
(function () {
    const cards = Array.from(document.querySelectorAll('[data-pjmc-timer]')).map(function (card) {
        return {card, start: performance.now(), now: Number(card.dataset.now),
            state: card.dataset.initial, end: Number(card.dataset.end),
            expiry: Number(card.dataset.expiry), display: card.querySelector('[data-timer-display]'),
            label: card.querySelector('[data-timer-state]')};
    });
    if (!cards.length) return;
    const pad = n => String(n).padStart(2, '0');
    function tick() {
        for (const item of cards) {
            const now = item.now + Math.floor((performance.now() - item.start) / 1000);
            if (item.state === 'expired' || now >= item.expiry) {
                item.state = 'expired';
                item.label.textContent = 'Expired';
                item.display.textContent = 'Expired';
                item.display.style.background = '#64748B';
                item.display.style.color = '#FFFFFF';
            } else if (item.state === 'completed' || now >= item.end) {
                item.state = 'completed';
                item.label.textContent = 'Completed';
                item.display.textContent = item.card.dataset.finalText;
                item.display.style.background = item.card.dataset.finalBg;
                item.display.style.color = item.card.dataset.finalFg;
            } else {
                const left = Math.max(0, item.end - now);
                item.display.textContent = [Math.floor(left / 3600), Math.floor(left / 60) % 60,
                    left % 60].map(pad).join(' : ');
            }
        }
    }
    tick();
    const ticker = setInterval(function () { if (!document.hidden) tick(); }, 1000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) tick(); });
    window.addEventListener('pagehide', function (event) { if (!event.persisted) clearInterval(ticker); });
})();

document.querySelectorAll('.pjmc-image')
.forEach(function(image) {

    image.addEventListener('error', function() {

        this.parentElement.style.display = 'none';
    });
});

</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>
