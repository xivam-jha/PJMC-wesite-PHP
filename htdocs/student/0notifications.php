<?php

/* =====================================================
   PJMC STUDENT NOTIFICATION CENTER
   GLASS VIEW + STUDENT WISE READ / UNREAD
   ADMIN EDIT / DELETE SYNC
===================================================== */

error_reporting(E_ALL);
ini_set('display_errors', '0');
if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
    session_start();
}

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

if (
    empty($_SESSION['student_id']) ||
    empty($_SESSION['session_id'])
) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . '/../config.php';

$conn->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

/* =====================================================
   HELPER FUNCTIONS
===================================================== */

function notificationEscape($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function notificationLang($hi, $mai, $en)
{
    return
        '<span data-lang="hi">' .
        notificationEscape($hi) .
        '</span>' .

        '<span data-lang="mai">' .
        notificationEscape($mai) .
        '</span>' .

        '<span data-lang="en">' .
        notificationEscape($en) .
        '</span>';
}

/* =====================================================
   SAFE NOTIFICATION URL
===================================================== */

function notificationSafeUrl($url)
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

/* =====================================================
   PARSE ACTION BUTTONS
===================================================== */

function notificationParseLinks($rawLink)
{
    $result = [
        'actions' => [],
        'main_button' => null
    ];

    $rawLink = trim((string)$rawLink);

    if ($rawLink === '') {
        return $result;
    }

    $decoded = json_decode($rawLink, true);

    if (!is_array($decoded)) {

        $url = notificationSafeUrl($rawLink);

        if ($url !== '') {

            $result['main_button'] = [
                'text' => 'View Details',
                'url' => $url
            ];
        }

        return $result;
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

        $text = trim((string)($action['text'] ?? ''));

        $url = notificationSafeUrl(
            $action['url'] ?? ''
        );

        if ($text !== '' && $url !== '') {

            $result['actions'][] = [
                'text' => $text,
                'url' => $url
            ];
        }
    }

    if (is_array($decoded['main_button'] ?? null)) {

        $main = $decoded['main_button'];

        $text = trim((string)($main['text'] ?? ''));

        $url = notificationSafeUrl(
            $main['url'] ?? ''
        );

        if ($text !== '' && $url !== '') {

            $result['main_button'] = [
                'text' => $text,
                'url' => $url
            ];
        }
    }

    return $result;
}

/* =====================================================
   STUDENT SESSION VALIDATION
===================================================== */

$studentId = (int)$_SESSION['student_id'];

$sessionId = (string)$_SESSION['session_id'];

$sessionCheck = $conn->prepare("

    SELECT 1

    FROM login_sessions

    WHERE student_id = ?

    AND id = ?

    AND logout_time IS NULL

    LIMIT 1

");

$sessionCheck->execute([
    $studentId,
    $sessionId
]);

if (!$sessionCheck->fetchColumn()) {

    $_SESSION = [];

    session_destroy();

    header("Location: login.php");

    exit;
}

/* =====================================================
   STUDENT DETAILS
===================================================== */

$stmt = $conn->prepare("

    SELECT id, class

    FROM students

    WHERE id = ?

    LIMIT 1

");

$stmt->execute([$studentId]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {

    http_response_code(403);

    exit('Student Not Found');
}

$studentClass = (string)$student['class'];

/* =====================================================
   CSRF SECURITY
===================================================== */

if (empty($_SESSION['notification_web_csrf'])) {

    $_SESSION['notification_web_csrf'] =
        bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['notification_web_csrf'];

/* =====================================================
   COMMON NOTIFICATION VISIBILITY FILTER

   1. Student / Class / All
   2. Exclude Deleted Notifications
   3. Last 5 Days
   4. Exclude Expired Notifications
===================================================== */

$visibilityFilter = "

    (n.student_id IS NULL OR n.student_id = ?)

    AND

    (
        n.class IS NULL

        OR FIND_IN_SET(?, n.class) > 0
    )

    AND n.deleted_at IS NULL

    AND n.created_at >= DATE_SUB(
        NOW(), INTERVAL 5 DAY
    )

    AND

    (
        n.expires_at IS NULL

        OR n.expires_at > NOW()
    )

";

/* =====================================================
   SHARED READ STATE — FIRESTORE + MYSQL
   Firestore is authoritative once a recipient document exists.
   Legacy/unpublished rows use SQL until migration. Never trust
   a student-supplied read timestamp or another student's UID.
===================================================== */
function notificationMirrorRead(PDO $conn, int $studentId, int $id, bool $read, ?int $at): void
{
    if ($read) {
        if ($at === null || $at <= 0) {
            throw new RuntimeException('Invalid Firestore read timestamp.');
        }
        $q = $conn->prepare("INSERT INTO notification_reads (notification_id, student_id, read_at)
            VALUES (?, ?, FROM_UNIXTIME(?)) ON DUPLICATE KEY UPDATE read_at=VALUES(read_at)");
        $q->execute([$id, $studentId, $at]);
    } else {
        $q = $conn->prepare('DELETE FROM notification_reads WHERE notification_id=? AND student_id=?');
        $q->execute([$id, $studentId]);
    }
}

function notificationLegacyRead(PDO $conn, int $studentId, int $id, bool $read): void
{
    if ($read) {
        $q = $conn->prepare("INSERT INTO notification_reads (notification_id,student_id,read_at)
            VALUES (?,?,CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE read_at=notification_reads.read_at");
        $q->execute([$id,$studentId]);
    } else {
        notificationMirrorRead($conn,$studentId,$id,false,null);
    }
}

/* Read only server-verified Firestore documents. IAM REST access bypasses
   client rules, so paths MUST be built solely from authorized SQL IDs. */
function notificationRemoteDocs(array $names): array
{
    if (!$names) return [];
    require_once __DIR__ . '/../admin/notifications/firebase_notification.php';
    $data = pjmcFsRequest('POST', ':batchGet', ['documents'=>array_values($names)]);
    $expected = array_fill_keys($names,true);
    $docs = [];
    foreach ($data as $entry) {
        if (isset($entry['found']['name'],$entry['found']['updateTime'])) {
            $name = $entry['found']['name'];
            if (!isset($expected[$name]) || array_key_exists($name,$docs)) throw new RuntimeException('Unexpected Firestore document.');
            $docs[$name] = $entry['found'];
        } elseif (isset($entry['missing'])) {
            $name = $entry['missing'];
            if (!isset($expected[$name]) || array_key_exists($name,$docs)) throw new RuntimeException('Unexpected Firestore lookup.');
            $docs[$name] = null;
        }
    }
    if (count($docs) !== count($expected)) throw new RuntimeException('Incomplete Firestore lookup.');
    return $docs;
}

function notificationReadValue(array $doc): array
{
    $fields = $doc['fields'] ?? [];
    $read = $fields['isRead']['booleanValue'] ?? null;
    if (!is_bool($read)) throw new RuntimeException('Invalid Firestore read state.');
    $at = null;
    if ($read) {
        $raw = $fields['readAt']['timestampValue'] ?? '';
        $at = is_string($raw) ? strtotime($raw) : false;
        if ($at === false || $at <= 0) throw new RuntimeException('Invalid Firestore read time.');
    }
    return [$read,$at];
}

/* Serialize with admin edit/delete/migration/retry using the same lock order:
   notification row first, then its recipient outbox row. Bounded batches.
   Never overwrite a Firestore document's content or create it here. */
function notificationSharedRead(PDO $conn, int $studentId, string $studentClass,
    string $visibilityFilter, string $action, int $notificationId): void
{
    $query = 'SELECT n.id FROM notifications n WHERE ' . $visibilityFilter;
    $params = [$studentId,$studentClass];
    if (in_array($action,['mark_read','mark_unread'],true)) {
        $query .= ' AND n.id=?'; $params[] = $notificationId;
    }
    $q = $conn->prepare($query . ' ORDER BY n.id');
    $q->execute($params); $ids = $q->fetchAll(PDO::FETCH_COLUMN); $q->closeCursor();
    if (!$ids && in_array($action,['mark_read','mark_unread'],true)) {
        throw new RuntimeException('Notification is no longer available.');
    }
    $want = $action === 'sync_snapshot' ? null : $action !== 'mark_unread';
    foreach (array_chunk($ids,50) as $chunk) {
        try {
            $conn->beginTransaction();
            $lock = $conn->prepare('SELECT n.id FROM notifications n WHERE n.id=? AND '.$visibilityFilter.' FOR UPDATE');
            $outbox = $conn->prepare('SELECT operation,applied_revision FROM notification_firestore_outbox WHERE notification_id=? AND student_id=? FOR UPDATE');
            $names = []; $tracked = []; $legacy = [];
            foreach ($chunk as $rawId) {
                $id=(int)$rawId;
                $lock->execute([$id,$studentId,$studentClass]); $active=$lock->fetchColumn(); $lock->closeCursor();
                if ($active === false) continue;
                $outbox->execute([$id,$studentId]); $state=$outbox->fetch(PDO::FETCH_ASSOC); $outbox->closeCursor();
                if (!$state) { $legacy[]=$id; continue; }
                if ($state['operation'] !== 'upsert') continue;
                require_once __DIR__ . '/../admin/notifications/firebase_notification.php';
                $name=pjmcFsNotificationName($studentId,$id);
                $names[$id]=$name; $tracked[$id]=$state;
            }
            $docs=notificationRemoteDocs($names);
            $writes=[]; $changed=[];
            foreach ($names as $id=>$name) {
                $doc=$docs[$name];
                if ($doc === null) {
                    // Unpublished recipient: migration/retry will initialize from SQL.
                    // A previously published missing document must never be recreated here.
                    if ((int)$tracked[$id]['applied_revision'] === 0) $legacy[]=$id;
                    elseif ($want !== null) throw new RuntimeException('Published notification is not available.');
                    continue;
                }
                [$read,$at]=notificationReadValue($doc);
                if ($want === null || $read === $want) {
                    notificationMirrorRead($conn,$studentId,$id,$read,$at);
                    continue;
                }
                $fields=['isRead'=>['booleanValue'=>$want]];
                $mask=['isRead'];
                if (!$want) { $fields['readAt']=['nullValue'=>null]; $mask[]='readAt'; }
                $write=['update'=>['name'=>$name,'fields'=>$fields],
                    'updateMask'=>['fieldPaths'=>$mask],
                    'currentDocument'=>['updateTime'=>$doc['updateTime']]];
                if ($want) $write['updateTransforms']=[['fieldPath'=>'readAt','setToServerValue'=>'REQUEST_TIME']];
                $writes[]=$write; $changed[]=$id;
            }
            if ($writes) {
                $ack=pjmcFsCommit($writes);
                if (!isset($ack['writeResults']) || count($ack['writeResults']) !== count($writes))
                    throw new RuntimeException('Incomplete Firestore acknowledgement.');
                foreach ($changed as $i=>$id) {
                    $at=null;
                    if ($want) {
                        $raw=$ack['writeResults'][$i]['transformResults'][0]['timestampValue'] ?? '';
                        $at=is_string($raw) ? strtotime($raw) : false;
                        if ($at === false || $at <= 0) throw new RuntimeException('Missing server read time.');
                    }
                    notificationMirrorRead($conn,$studentId,$id,$want,$at);
                }
            }
            if ($want !== null) foreach ($legacy as $id) notificationLegacyRead($conn,$studentId,$id,$want);
            $conn->commit();
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            throw $e;
        }
    }
}

/* =====================================================
   AUTHENTICATED READ/UNREAD + REALTIME RECONCILIATION
   AJAX returns this same server-rendered page with fresh cards.
   Ordinary forms still work if Firebase's browser SDK cannot load.
===================================================== */
$notificationAjax = false;
$notificationSyncState = 'idle';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method,['GET','POST'],true)) { http_response_code(405); exit; }
if ($method === 'POST') {
    $receivedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($receivedToken) || !hash_equals($csrfToken,$receivedToken)) {
        http_response_code(403); exit('Invalid Security Token');
    }
    $action = $_POST['action'] ?? '';
    $notificationId = filter_var($_POST['notification_id'] ?? 0,FILTER_VALIDATE_INT) ?: 0;
    $notificationAjax = ($_POST['notification_ajax'] ?? '') === '1';
    if (!is_string($action) || !in_array($action,['sync_snapshot','mark_all_read','mark_read','mark_unread'],true)
        || ($action === 'sync_snapshot' && !$notificationAjax)
        || (in_array($action,['mark_read','mark_unread'],true) && $notificationId <= 0)) {
        http_response_code(400); exit('Invalid Notification Action');
    }
    try {
        notificationSharedRead($conn,$studentId,$studentClass,$visibilityFilter,$action,$notificationId);
        $notificationSyncState='ok';
    } catch (Throwable $e) {
        error_log('PJMC notification read sync: '.$e->getMessage());
        $notificationSyncState='error';
        if (!$notificationAjax) $_SESSION['notification_web_error']=true;
    }
    if (!$notificationAjax) { header('Location: notifications.php',true,303); exit; }
}

/* =====================================================
   FETCH STUDENT NOTIFICATIONS

   Individual Student Read Status
===================================================== */

$notify = $conn->prepare("

    SELECT

        n.id,

        n.title,

        n.title_hi,

        n.message,

        n.message_hi,

        n.icon,

        n.link,

        n.image_url,

        n.created_at,

        n.updated_at,

        CASE

            WHEN r.notification_id IS NULL THEN 0

            ELSE 1

        END AS is_read

    FROM notifications n

    LEFT JOIN notification_reads r

        ON r.notification_id = n.id

        AND r.student_id = ?

    WHERE $visibilityFilter

    ORDER BY n.created_at DESC, n.id DESC

");

$notify->execute([
    $studentId,
    $studentId,
    $studentClass
]);

$notifications = $notify->fetchAll(
    PDO::FETCH_ASSOC
);

/* =====================================================
   NOTIFICATION COUNT
===================================================== */

$totalCount = count($notifications);

$unreadCount = 0;

foreach ($notifications as $row) {

    if ((int)$row['is_read'] === 0) {
        $unreadCount++;
    }
}

$readCount = $totalCount - $unreadCount;

$hasError = !empty(
    $_SESSION['notification_web_error']
);

unset($_SESSION['notification_web_error']);

?>

<!DOCTYPE html>
<html lang="hi">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>Notifications • सूचनाएँ • सूचना सभ</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
      rel="stylesheet">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

* {
    box-sizing: border-box;
}

:root {

    --primary: #526ce5;

    --secondary: #8768e9;

    --dark: #263248;

    --muted: #78849b;

    --green: #16985d;

    --glass: rgba(255,255,255,.72);

    --border: rgba(255,255,255,.95);
}

html {
    scroll-behavior: smooth;
}

body {

    margin: 0;

    min-height: 100vh;

    padding: 18px 12px 110px;

    color: var(--dark);

    font-family:
        'Segoe UI', Roboto, Arial, sans-serif;

    background:

        radial-gradient(
            circle at 5% 5%,
            #dce7ff,
            transparent 45%
        ),

        radial-gradient(
            circle at 95% 35%,
            #eadfff,
            transparent 45%
        ),

        #eef2f9;

    background-attachment: fixed;
}

/* =====================================================
   COMMON GLASS
===================================================== */

.glass {

    background: var(--glass);

    backdrop-filter: blur(20px);

    -webkit-backdrop-filter: blur(20px);

    border: 1px solid var(--border);

    box-shadow:
        0 8px 28px rgba(55,72,115,.08);
}

.notification-wrap {

    width: 100%;

    max-width: 760px;

    margin: 0 auto;
}

/* =====================================================
   HEADER
===================================================== */

.page-header {

    padding: 22px;

    border-radius: 25px;

    margin-bottom: 18px;
}

.header-row {

    display: flex;

    align-items: center;

    gap: 13px;
}

.header-icon {

    width: 55px;

    height: 55px;

    flex-shrink: 0;

    display: grid;

    place-items: center;

    border-radius: 18px;

    color: white;

    font-size: 23px;

    background:
        linear-gradient(
            135deg,
            var(--primary),
            var(--secondary)
        );

    box-shadow:
        0 6px 18px rgba(82,108,229,.25);
}

.header-title {

    font-size: 24px;

    font-weight: 800;

    margin: 0;
}

.header-subtitle {

    font-size: 12px;

    color: var(--muted);

    margin-top: 5px;
}

.refresh-btn {

    margin-left: auto;

    width: 42px;

    height: 42px;

    flex-shrink: 0;

    border-radius: 14px;

    display: grid;

    place-items: center;

    background: rgba(82,108,229,.09);

    color: var(--primary);

    text-decoration: none;
}

/* =====================================================
   NOTIFICATION STATS
===================================================== */

.stats-grid {

    display: grid;

    grid-template-columns: repeat(3, 1fr);

    gap: 10px;

    margin-top: 22px;
}

.stat-card {

    text-align: center;

    border-radius: 17px;

    padding: 13px 5px;

    background: rgba(255,255,255,.75);

    border: 1px solid white;
}

.stat-value {

    font-size: 24px;

    font-weight: 800;

    color: var(--primary);
}

.stat-value.unread {

    color: #e28c32;
}

.stat-value.read {

    color: var(--green);
}

.stat-label {

    color: var(--muted);

    font-size: 11px;

    font-weight: 600;
}

/* =====================================================
   FILTER AND TOOLBAR
===================================================== */

.toolbar {

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 10px;

    margin-bottom: 18px;

    flex-wrap: wrap;
}

.filter-group {

    display: flex;

    gap: 5px;

    padding: 5px;

    border-radius: 16px;
}

.filter-btn {

    border: 0;

    border-radius: 12px;

    padding: 9px 13px;

    background: transparent;

    color: var(--muted);

    font-size: 12px;

    font-weight: 700;
}

.filter-btn.active {

    background: var(--primary);

    color: white;

    box-shadow:
        0 4px 12px rgba(82,108,229,.20);
}

.mark-all-btn {

    padding: 10px 13px;

    border: 0;

    border-radius: 12px;

    background: rgba(82,108,229,.10);

    color: var(--primary);

    font-size: 12px;

    font-weight: 700;
}

/* =====================================================
   NOTIFICATION CARD
===================================================== */

.notification-card {

    position: relative;

    display: flex;

    gap: 13px;

    border-radius: 23px;

    padding: 18px;

    margin-bottom: 15px;

    overflow: hidden;
}

.notification-card.is-unread {

    border-left: 4px solid var(--primary);

    background: rgba(255,255,255,.87);
}

.notification-icon {

    flex: 0 0 45px;

    width: 45px;

    height: 45px;

    display: grid;

    place-items: center;

    border-radius: 15px;

    background: #e8edff;

    color: var(--primary);

    font-size: 19px;
}

.notification-content {

    min-width: 0;

    flex: 1;
}

.notification-top {

    display: flex;

    align-items: flex-start;

    justify-content: space-between;

    gap: 8px;
}

.notification-title {

    font-size: 16px;

    font-weight: 800;

    line-height: 1.5;

    margin: 0;

    overflow-wrap: anywhere;
}

.new-badge {

    flex-shrink: 0;

    padding: 4px 9px;

    border-radius: 20px;

    background: #e1e9ff;

    color: var(--primary);

    font-size: 10px;

    font-weight: 800;
}

.notification-message {

    margin: 9px 0 12px;

    color: #626f84;

    font-size: 14px;

    line-height: 1.7;

    overflow-wrap: anywhere;
}

/* =====================================================
   NOTIFICATION PHOTO
===================================================== */

.notification-photo {

    width: 100%;

    max-height: 290px;

    object-fit: contain;

    border-radius: 16px;

    background: #e8edf8;

    margin: 3px 0 14px;

    cursor: zoom-in;

    display: block;
}

/* =====================================================
   ACTION BUTTONS
===================================================== */

.notification-actions {

    display: flex;

    flex-wrap: wrap;

    gap: 8px;

    margin: 10px 0;
}

.action-btn {

    display: inline-flex;

    align-items: center;

    gap: 7px;

    text-decoration: none;

    padding: 9px 12px;

    border-radius: 11px;

    background: rgba(82,108,229,.09);

    color: var(--primary);

    border: 1px solid rgba(82,108,229,.12);

    font-size: 12px;

    font-weight: 700;

    overflow-wrap: anywhere;
}

.main-action-btn {

    display: flex;

    align-items: center;

    justify-content: center;

    gap: 9px;

    width: 100%;

    padding: 12px;

    margin-top: 10px;

    border-radius: 13px;

    text-decoration: none;

    color: white;

    font-size: 13px;

    font-weight: 700;

    background:
        linear-gradient(
            135deg,
            var(--primary),
            var(--secondary)
        );

    box-shadow:
        0 5px 15px rgba(82,108,229,.20);
}

.main-action-btn:hover {

    color: white;

    opacity: .95;
}

/* =====================================================
   NOTIFICATION FOOTER
===================================================== */

.notification-footer {

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 8px;

    flex-wrap: wrap;

    margin-top: 13px;

    padding-top: 12px;

    border-top: 1px solid rgba(80,100,145,.09);
}

.notification-time {

    font-size: 11px;

    color: var(--muted);
}

.read-toggle-btn {

    display: inline-flex;

    align-items: center;

    gap: 5px;

    padding: 6px 9px;

    background: transparent;

    border: 0;

    border-radius: 8px;

    font-weight: 700;

    color: var(--primary);

    font-size: 11px;
}

.read-toggle-btn.already-read {

    color: var(--muted);
}

/* =====================================================
   EMPTY STATE
===================================================== */

.empty-box {

    padding: 42px 20px;

    border-radius: 24px;

    text-align: center;

    color: var(--muted);
}

.empty-icon {

    width: 80px;

    height: 80px;

    display: grid;

    place-items: center;

    border-radius: 25px;

    background: #e8edff;

    color: var(--primary);

    font-size: 30px;

    margin: 0 auto 18px;
}

.empty-title {

    color: var(--dark);

    font-size: 17px;

    font-weight: 800;
}

.empty-subtitle {

    font-size: 13px;

    margin-top: 8px;
}

.back-btn {

    display: block;

    width: max-content;

    margin: 24px auto 0;

    padding: 12px 20px;

    border-radius: 15px;

    text-decoration: none;

    color: var(--primary);

    font-weight: 700;

    font-size: 13px;
}

.retention-text {

    text-align: center;

    font-size: 11px;

    color: var(--muted);

    margin: 20px 0 0;
}

/* =====================================================
   FULL SCREEN PHOTO VIEWER
===================================================== */

.photo-viewer {

    position: fixed;

    inset: 0;

    z-index: 99999;

    padding: 25px;

    background: rgba(10,16,30,.93);

    backdrop-filter: blur(18px);

    display: none;

    align-items: center;

    justify-content: center;
}

.photo-viewer.open {

    display: flex;
}

.photo-viewer img {

    max-width: 100%;

    max-height: 85vh;

    object-fit: contain;

    border-radius: 10px;
}

.viewer-close {

    position: absolute;

    top: 18px;

    right: 18px;

    width: 42px;

    height: 42px;

    border: 0;

    border-radius: 50%;

    background: rgba(255,255,255,.15);

    color: white;

    font-size: 20px;
}

[hidden] {

    display: none !important;
}

/* =====================================================
   THREE LANGUAGE UI
===================================================== */

[data-lang] {

    display: none;
}

body:not(.lang-en):not(.lang-mai)
[data-lang="hi"],

body.lang-hi [data-lang="hi"],

body.lang-mai [data-lang="mai"],

body.lang-en [data-lang="en"] {

    display: inline;
}

/* =====================================================
   MOBILE RESPONSIVE
===================================================== */

@media(max-width:500px) {

    body {

        padding: 12px 10px 110px;
    }

    .page-header {

        padding: 16px;

        border-radius: 22px;
    }

    .header-title {

        font-size: 20px;
    }

    .header-icon {

        width: 46px;

        height: 46px;

        font-size: 19px;

        border-radius: 14px;
    }

    .header-subtitle {

        font-size: 11px;
    }

    .stats-grid {

        gap: 7px;
    }

    .stat-value {

        font-size: 21px;
    }

    .notification-card {

        padding: 14px;

        gap: 10px;

        border-radius: 19px;
    }

    .notification-icon {

        flex-basis: 37px;

        width: 37px;

        height: 37px;

        font-size: 16px;

        border-radius: 12px;
    }

    .notification-title {

        font-size: 15px;
    }

    .notification-message {

        font-size: 13px;
    }

    .notification-photo {

        max-height: 250px;
    }

    .filter-btn {

        padding: 8px 10px;

        font-size: 11px;
    }

    .mark-all-btn {

        font-size: 11px;
    }
}

/* Live indicator uses the existing glass palette. */
.pjmc-live-status { display:flex; align-items:center; gap:7px; margin:15px 0 0; color:var(--muted); font-size:12px; font-weight:600; }
.pjmc-live-status[data-mode="live"] {color:var(--green);}
.pjmc-live-status[data-mode="error"] {color:#a56816;}
.pjmc-live-status[data-mode="busy"] {color:var(--primary);}
.read-toggle-btn:disabled,.mark-all-btn:disabled {opacity:.55;cursor:wait;}
</style>

</head>

<body>

<div class="notification-wrap" id="pjmcNotificationRoot" data-student-id="<?= $studentId ?>" data-sync-state="<?= notificationEscape($notificationSyncState) ?>">

<!-- =================================================
     NOTIFICATION HEADER
================================================== -->

<div class="page-header glass">

    <div class="header-row">

        <div class="header-icon">

            <i class="fa-solid fa-bell"></i>

        </div>

        <div>

            <h1 class="header-title">

                <?= notificationLang(
                    'सूचनाएँ',
                    'सूचना सभ',
                    'Notifications'
                ) ?>

            </h1>

            <div class="header-subtitle">

                <?= notificationLang(
                    'आपकी सभी महत्वपूर्ण सूचनाएँ',
                    'अहाँक सभटा जरूरी सूचना',
                    'All your important updates'
                ) ?>

            </div>

        </div>

        <a href="notifications.php"
           class="refresh-btn"
           aria-label="Refresh Notifications">

            <i class="fa-solid fa-rotate-right"></i>

        </a>

    </div>

    <div id="pjmcLiveStatus" class="pjmc-live-status" role="status" aria-live="polite">
        <i class="fa-solid fa-cloud"></i> <span>Connecting live updates…</span>
    </div>
    <!-- STATISTICS -->

    <div class="stats-grid">

        <div class="stat-card">

            <div class="stat-value">

                <?= $totalCount ?>

            </div>

            <div class="stat-label">

                <?= notificationLang(
                    'कुल सूचनाएँ',
                    'कुल सूचना',
                    'Total'
                ) ?>

            </div>

        </div>

        <div class="stat-card">

            <div class="stat-value unread">

                <?= $unreadCount ?>

            </div>

            <div class="stat-label">

                <?= notificationLang(
                    'अपठित',
                    'बिनु पढ़ल',
                    'Unread'
                ) ?>

            </div>

        </div>

        <div class="stat-card">

            <div class="stat-value read">

                <?= $readCount ?>

            </div>

            <div class="stat-label">

                <?= notificationLang(
                    'पढ़ी गई',
                    'पढ़ल',
                    'Read'
                ) ?>

            </div>

        </div>

    </div>

</div>

<?php if ($hasError): ?>

<div class="alert alert-danger">

    <?= notificationLang(
        'बदलाव सेव नहीं हुआ। पुनः प्रयास करें।',
        'बदलाव सेव नहि भेल। फेर प्रयास करू।',
        'Unable to save changes. Please try again.'
    ) ?>

</div>

<?php endif; ?>

<!-- =================================================
     FILTER TOOLBAR
================================================== -->

<div class="toolbar">

    <div class="filter-group glass">

        <button type="button"
                class="filter-btn active"
                data-filter="all"
                aria-pressed="true">

            <?= notificationLang(
                'सभी',
                'सभ',
                'All'
            ) ?>

        </button>

        <button type="button"
                class="filter-btn"
                data-filter="unread"
                aria-pressed="false">

            <?= notificationLang(
                'अपठित',
                'बिनु पढ़ल',
                'Unread'
            ) ?>

        </button>

        <button type="button"
                class="filter-btn"
                data-filter="read"
                aria-pressed="false">

            <?= notificationLang(
                'पढ़ी गई',
                'पढ़ल',
                'Read'
            ) ?>

        </button>

    </div>

    <div id="pjmcMarkAll" <?= $unreadCount > 0 ? '' : 'hidden' ?>>

        <form method="POST"
              action="notifications.php"
              class="m-0">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= notificationEscape(
                       $csrfToken
                   ) ?>">

            <input type="hidden"
                   name="action"
                   value="mark_all_read">

            <button type="submit"
                    class="mark-all-btn">

                <i class="fa-solid fa-check-double"></i>

                <?= notificationLang(
                    'सभी पढ़ी गई',
                    'सभ पढ़ल',
                    'Mark all as read'
                ) ?>

            </button>

        </form>

    </div>

</div>

<!-- =================================================
     NOTIFICATION LIST
================================================== -->

<div id="notificationList">

<?php foreach ($notifications as $row): ?>

<?php

$notificationId = (int)$row['id'];

$isUnread = (int)$row['is_read'] === 0;

$displayTitle = (string)$row['title'];

$displayMessage = (string)$row['message'];

$hindiTitle = trim(
    (string)($row['title_hi'] ?? '')
);

$hindiMessage = trim(
    (string)($row['message_hi'] ?? '')
);

if ($hindiTitle === '') {

    $hindiTitle = $displayTitle;
}

if ($hindiMessage === '') {

    $hindiMessage = $displayMessage;
}

$icon = trim(
    (string)($row['icon'] ?? '')
);

if (!preg_match(
    '/^fa-[a-z0-9-]+$/',
    $icon
)) {

    $icon = 'fa-bell';
}

$links = notificationParseLinks(
    $row['link'] ?? ''
);

$imageUrl = notificationSafeUrl(
    $row['image_url'] ?? ''
);

$notificationDate = new DateTime(
    $row['created_at'],
    new DateTimeZone('UTC')
);

$notificationDate->setTimezone(
    new DateTimeZone('Asia/Kolkata')
);

?>

<article

    class="notification-card glass <?= $isUnread
        ? 'is-unread'
        : '' ?>"

    data-status="<?= $isUnread
        ? 'unread'
        : 'read' ?>"

    data-notification-id="<?= $notificationId ?>"

>

    <div class="notification-icon">

        <i class="fa-solid <?= notificationEscape(
            $icon
        ) ?>"></i>

    </div>

    <div class="notification-content">

        <div class="notification-top">

            <h2 class="notification-title">

                <span data-lang="hi">

                    <?= notificationEscape(
                        $hindiTitle
                    ) ?>

                </span>

                <span data-lang="mai">

                    <?= notificationEscape(
                        $displayTitle
                    ) ?>

                </span>

                <span data-lang="en">

                    <?= notificationEscape(
                        $displayTitle
                    ) ?>

                </span>

            </h2>

            <?php if ($isUnread): ?>

                <span class="new-badge">

                    <?= notificationLang(
                        'नया',
                        'नवका',
                        'New'
                    ) ?>

                </span>

            <?php endif; ?>

        </div>

        <!-- NOTIFICATION MESSAGE -->

        <div class="notification-message">

            <span data-lang="hi">

                <?= nl2br(
                    notificationEscape(
                        $hindiMessage
                    )
                ) ?>

            </span>

            <span data-lang="mai">

                <?= nl2br(
                    notificationEscape(
                        $displayMessage
                    )
                ) ?>

            </span>

            <span data-lang="en">

                <?= nl2br(
                    notificationEscape(
                        $displayMessage
                    )
                ) ?>

            </span>

        </div>

        <!-- NOTIFICATION PHOTO -->

        <?php if ($imageUrl !== ''): ?>

            <img

                src="<?= notificationEscape(
                    $imageUrl
                ) ?>"

                class="notification-photo"

                loading="lazy"

                alt="Notification Photo"

                tabindex="0"

                role="button"

                aria-label="View full photo"

            >

        <?php endif; ?>

        <!-- THREE ACTION BUTTONS -->

        <?php if (!empty($links['actions'])): ?>

            <div class="notification-actions">

                <?php foreach (
                    $links['actions'] as $action
                ): ?>

                    <a

                        href="<?= notificationEscape(
                            $action['url']
                        ) ?>"

                        class="action-btn"

                        rel="noopener noreferrer"

                    >

                        <?= notificationEscape(
                            $action['text']
                        ) ?>

                        <i class="fa-solid fa-arrow-up-right-from-square"></i>

                    </a>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

        <!-- MAIN ACTION BUTTON -->

        <?php if ($links['main_button'] !== null): ?>

            <a

                href="<?= notificationEscape(
                    $links['main_button']['url']
                ) ?>"

                class="main-action-btn"

                rel="noopener noreferrer"

            >

                <?= notificationEscape(
                    $links['main_button']['text']
                ) ?>

                <i class="fa-solid fa-arrow-right"></i>

            </a>

        <?php endif; ?>

        <!-- NOTIFICATION FOOTER -->

        <div class="notification-footer">

            <div class="notification-time">

                <i class="fa-regular fa-clock"></i>

                <?= $notificationDate->format(
                    'd/m/Y • h:i A'
                ) ?>

            </div>

            <form method="POST"
                  action="notifications.php"
                  class="m-0">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= notificationEscape(
                           $csrfToken
                       ) ?>">

                <input type="hidden"
                       name="notification_id"
                       value="<?= $notificationId ?>">

                <input type="hidden"
                       name="action"
                       value="<?= $isUnread
                           ? 'mark_read'
                           : 'mark_unread' ?>">

                <button

                    type="submit"

                    class="read-toggle-btn <?= !$isUnread
                        ? 'already-read'
                        : '' ?>"

                >

                    <?php if ($isUnread): ?>

                        <i class="fa-solid fa-check-double"></i>

                        <?= notificationLang(
                            'पढ़ लिया',
                            'पढ़ि लेलहुँ',
                            'Mark as read'
                        ) ?>

                    <?php else: ?>

                        <i class="fa-regular fa-envelope"></i>

                        <?= notificationLang(
                            'अपठित करें',
                            'बिनु पढ़ल करू',
                            'Mark as unread'
                        ) ?>

                    <?php endif; ?>

                </button>

            </form>

        </div>

    </div>

</article>

<?php endforeach; ?>

</div>

<!-- =================================================
     EMPTY NOTIFICATION STATE
================================================== -->

<div class="empty-box glass"
     id="emptyBox"
     <?= $totalCount > 0 ? 'hidden' : '' ?>>

    <div class="empty-icon">

        <i class="fa-regular fa-bell-slash"></i>

    </div>

    <div class="empty-title">

        <?= notificationLang(
            'कोई सूचना नहीं है',
            'कोनो सूचना नहि अछि',
            'No notifications'
        ) ?>

    </div>

    <div class="empty-subtitle">

        <?= notificationLang(
            'इस सूची में अभी कोई सूचना उपलब्ध नहीं है।',
            'एहि सूचीमे एखन कोनो सूचना नहि अछि।',
            'There are no notifications in this list.'
        ) ?>

    </div>

</div>

<!-- RETENTION INFORMATION -->

<div class="retention-text">

    <i class="fa-solid fa-circle-info"></i>

    <?= notificationLang(
        'पिछले 5 दिनों की सूचनाएँ यहाँ उपलब्ध हैं।',
        'पछिला 5 दिनक सूचना एतय उपलब्ध अछि।',
        'Notifications from the last 5 days are available here.'
    ) ?>

</div>

<a href="dashboard.php"
   class="back-btn glass">

    <i class="fa-solid fa-arrow-left"></i>

    <?= notificationLang(
        'वापस Dashboard',
        'Dashboard पर वापस चलू',
        'Back to Dashboard'
    ) ?>

</a>

</div>

<!-- =================================================
     FULL SCREEN IMAGE VIEWER
================================================== -->

<div class="photo-viewer"
     id="photoViewer"
     role="dialog"
     aria-modal="true"
     aria-label="Notification Photo"
     aria-hidden="true">

    <button type="button"
            class="viewer-close"
            id="viewerClose"
            aria-label="Close photo">

        <i class="fa-solid fa-xmark"></i>

    </button>

    <img id="viewerImage"
         alt="Full Notification Photo">

</div>

<!-- =================================================
     COMMON BOTTOM NAVIGATION
================================================== -->

<?php require_once __DIR__ . '/bottom_nav.php'; ?>

<script>

/* =====================================================
   NOTIFICATION FILTER
===================================================== */

const filterButtons = document.querySelectorAll('.filter-btn');
const emptyBox = document.getElementById('emptyBox');
let pjmcCurrentFilter = 'all';
function applyNotificationFilter() {
    let visibleCount = 0;
    document.querySelectorAll('#notificationList .notification-card').forEach(function(card) {
        const visible = pjmcCurrentFilter === 'all' || card.dataset.status === pjmcCurrentFilter;
        card.hidden = !visible;
        if (visible) visibleCount++;
    });
    emptyBox.hidden = visibleCount !== 0;
}
filterButtons.forEach(function(button) {
    button.addEventListener('click',function() {
        pjmcCurrentFilter = this.dataset.filter;
        filterButtons.forEach(function(btn) {
            const active = btn.dataset.filter === pjmcCurrentFilter;
            btn.classList.toggle('active',active);
            btn.setAttribute('aria-pressed',String(active));
        });
        applyNotificationFilter();
    });
});
window.pjmcApplyNotificationFilter = applyNotificationFilter;

/* =====================================================
   FULL SCREEN PHOTO VIEWER
===================================================== */

const photoViewer =
    document.getElementById('photoViewer');

const viewerImage =
    document.getElementById('viewerImage');

const viewerClose =
    document.getElementById('viewerClose');

let previousFocus = null;

let previousOverflow = '';

function openPhoto(image) {

    previousFocus = document.activeElement;

    previousOverflow = document.body.style.overflow;

    viewerImage.src = image.src;

    photoViewer.classList.add('open');

    photoViewer.setAttribute(
        'aria-hidden',
        'false'
    );

    document.body.style.overflow = 'hidden';

    viewerClose.focus();
}

function closePhoto() {

    if (!photoViewer.classList.contains('open')) {
        return;
    }

    photoViewer.classList.remove('open');

    photoViewer.setAttribute(
        'aria-hidden',
        'true'
    );

    viewerImage.removeAttribute('src');

    document.body.style.overflow =
        previousOverflow;

    if (previousFocus) {
        previousFocus.focus();
    }
}

document.getElementById('notificationList').addEventListener('click',function(event) {
    if (event.target.matches('.notification-photo')) openPhoto(event.target);
});
document.getElementById('notificationList').addEventListener('keydown',function(event) {
    if (event.target.matches('.notification-photo') && (event.key === 'Enter' || event.key === ' ')) {
        event.preventDefault(); openPhoto(event.target);
    }
});
document.getElementById('notificationList').addEventListener('error',function(event) {
    if (event.target.matches('.notification-photo')) event.target.hidden = true;
},true);

viewerClose.addEventListener(
    'click',
    closePhoto
);

photoViewer.addEventListener(
    'click',
    function(event) {

        if (event.target === photoViewer) {

            closePhoto();
        }
    }
);

document.addEventListener(
    'keydown',
    function(event) {

        if (event.key === 'Escape') {

            closePhoto();
        }
    }
);

/* =====================================================
   THREE LANGUAGE SYSTEM

   EXISTING PJMC LANGUAGE PREFERENCE
===================================================== */

(function() {

    function applyNotificationLanguage() {

        let lang = 'hi';

        try {

            lang = localStorage.getItem(
                'studentLoginLanguage'
            ) || 'hi';

        } catch (error) {}

        lang = String(lang).toLowerCase();

        if (!['hi','mai','en'].includes(lang)) {

            lang = 'hi';
        }

        document.body.classList.remove(
            'lang-hi',
            'lang-mai',
            'lang-en'
        );

        document.body.classList.add(
            'lang-' + lang
        );

        document.documentElement.lang = lang;
    }

    applyNotificationLanguage();

    window.addEventListener(
        'storage',
        applyNotificationLanguage
    );

    let lastLanguage = '';

    setInterval(function() {

        let currentLanguage = 'hi';

        try {

            currentLanguage =
                localStorage.getItem(
                    'studentLoginLanguage'
                ) || 'hi';

        } catch (error) {}

        if (currentLanguage !== lastLanguage) {

            lastLanguage = currentLanguage;

            applyNotificationLanguage();
        }

    }, 500);

})();

/* =====================================================
   PREVENT STALE NOTIFICATION LIST
   ON BROWSER BACK NAVIGATION
===================================================== */

window.addEventListener(
    'pageshow',
    function(event) {

        if (event.persisted) {

            window.location.reload();
        }
    }
);

</script>

<script type="module">
// Same Firebase project and authenticated token endpoint used by existing PJMC chat.
// Named app prevents interference with chat/auth initialized by bottom_nav.php.
const root = document.getElementById('pjmcNotificationRoot');
const expectedId = root.dataset.studentId;
const expectedUid = 'student_' + expectedId;
const csrf = <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const FIREBASE_CONFIG = {
        apiKey: "AIzaSyClvEv5P_Y6G0Ed_OAvEmmp3J4XUzjS3hY",
        authDomain: "pjmc-live-chat.firebaseapp.com",
        projectId: "pjmc-live-chat",
        storageBucket: "pjmc-live-chat.firebasestorage.app",
        messagingSenderId: "546258760061",
        appId: "1:546258760061:web:6e06c823534dde98721c14"
    };
const status = document.getElementById('pjmcLiveStatus');
let unsubscribe = null, auth = null, signOutFn = null;
let busy = false, refreshQueued = false, refreshTimer = null, stopped = false;
let serverSnapshotSeen = false;
let lastSignature = null;
let activeController = null;
let lastRefresh = 0;
let mutationWarning = false;
const label = {
    live:['लाइव अपडेट चालू','लाइव अपडेट चालू','Live updates connected'],
    busy:['सूचनाएँ अपडेट हो रही हैं…','सूचना अपडेट भऽ रहल अछि…','Updating notifications…'],
    error:['लाइव अपडेट की पुष्टि नहीं हुई। फिर प्रयास करें।','लाइव अपडेटक पुष्टि नहि भेल। फेर प्रयास करू।','Live sync not confirmed. Please retry.'],
    mutation:['बदलाव पूरा होने की पुष्टि नहीं हुई। सूची जाँचें और फिर प्रयास करें।','बदलावक पुष्टि नहि भेल। सूची जाँचू।','Change not fully confirmed. Check the list and retry.'],
    offline:['ऑफलाइन / अंतिम उपलब्ध सूची','ऑफलाइन / अंतिम उपलब्ध सूची','Offline / last available list']
};
function setStatus(mode) {
    status.dataset.mode=mode === 'mutation' ? 'error' : mode;
    const span=status.querySelector('span'); span.replaceChildren();
    (label[mode] || label.error).forEach((value,i)=>{
        const el=document.createElement('span'); el.dataset.lang=['hi','mai','en'][i]; el.textContent=value; span.appendChild(el);
    });
}
function toggleActions(disabled) {
    root.querySelectorAll('.read-toggle-btn,.mark-all-btn').forEach(b=>b.disabled=disabled);
}
async function requestPage(action, id='') {
    if (stopped || busy) return;
    busy=true; toggleActions(true); setStatus('busy');
    const controller=new AbortController(); activeController=controller;
    const timeout=setTimeout(()=>controller.abort(),30000);
    try {
        const body=new URLSearchParams({csrf_token:csrf,action,notification_ajax:'1'});
        if (id) body.set('notification_id',id);
        const response=await fetch('notifications.php',{method:'POST',credentials:'same-origin',cache:'no-store',redirect:'error',body,signal:controller.signal});
        if (!response.ok) throw new Error('HTTP '+response.status);
        const html=await response.text();
        if (stopped) return;
        const parsed=new DOMParser().parseFromString(html,'text/html');
        const next=parsed.getElementById('pjmcNotificationRoot');
        if (!next || next.dataset.studentId!==expectedId) throw new Error('Session changed');
        const oldList=document.getElementById('notificationList');
        const newList=next.querySelector('#notificationList');
        const newStats=next.querySelector('.stats-grid');
        const newAll=next.querySelector('#pjmcMarkAll');
        if (!newList || !newStats || !newAll) throw new Error('Incomplete page');
        // Only reuse same-origin PHP's escaped markup. Never inject Firestore strings as HTML.
        oldList.replaceChildren(...Array.from(newList.childNodes).map(n=>document.importNode(n,true)));
        root.querySelector('.stats-grid').replaceWith(document.importNode(newStats,true));
        root.querySelector('#pjmcMarkAll').replaceWith(document.importNode(newAll,true));
        window.pjmcApplyNotificationFilter?.();
        lastRefresh=Date.now();
        const ok=next.dataset.syncState==='ok';
        if (action !== 'sync_snapshot') mutationWarning=!ok;
        setStatus(mutationWarning ? 'mutation' : !ok ? 'error' : serverSnapshotSeen ? 'live' : 'offline');
    } catch (error) {
        if (stopped) return;
        if (action !== 'sync_snapshot') mutationWarning=true;
        setStatus(mutationWarning ? 'mutation' : navigator.onLine ? 'error' : 'offline');
    } finally {
        clearTimeout(timeout);
        if (activeController===controller) activeController=null;
        busy=false; toggleActions(false);
        if (refreshQueued && !stopped) { refreshQueued=false; queueRefresh(); }
    }
}
function queueRefresh() {
    if (stopped) return;
    if (busy) {refreshQueued=true;return;}
    clearTimeout(refreshTimer);
    refreshTimer=setTimeout(()=>requestPage('sync_snapshot'),250);
}
root.addEventListener('submit',event=>{
    const form=event.target;
    if (!(form instanceof HTMLFormElement) || !form.matches('#notificationList form,#pjmcMarkAll form')) return;
    event.preventDefault();
    if (busy || stopped) return;
    clearTimeout(refreshTimer);
    const data=new FormData(form);
    requestPage(String(data.get('action')||''),String(data.get('notification_id')||''));
});
root.querySelector('.refresh-btn').addEventListener('click',event=>{
    event.preventDefault(); mutationWarning=false; queueRefresh();
    if (!unsubscribe && !connecting) connect();
});
let connecting=false;
async function connect() {
    if (stopped || connecting || unsubscribe) return;
    connecting=true;
    try {
        const [appMod,authMod,fsMod]=await Promise.all([
            import('https://www.gstatic.com/firebasejs/12.19.0/firebase-app.js'),
            import('https://www.gstatic.com/firebasejs/12.19.0/firebase-auth.js'),
            import('https://www.gstatic.com/firebasejs/12.19.0/firebase-firestore.js')
        ]);
        if (stopped) return;
        const app=appMod.getApps().find(a=>a.name==='pjmc-web-notifications') || appMod.initializeApp(FIREBASE_CONFIG,'pjmc-web-notifications');
        auth=authMod.getAuth(app); signOutFn=authMod.signOut;
        await authMod.setPersistence(auth,authMod.inMemoryPersistence);
        const response=await fetch('/firebase/firebase_token.php',{method:'GET',credentials:'same-origin',cache:'no-store',redirect:'error'});
        if (!response.ok) throw new Error('Firebase token unavailable');
        const token=await response.json();
        if (!token.success || typeof token.token!=='string') throw new Error('Firebase login failed');
        const user=(await authMod.signInWithCustomToken(auth,token.token)).user;
        if (user.uid!==expectedUid) {await authMod.signOut(auth);throw new Error('Student identity mismatch');}
        if (stopped) {await authMod.signOut(auth);return;}
        const db=fsMod.getFirestore(app);
        unsubscribe=fsMod.onSnapshot(fsMod.collection(db,'pjmc_notification_inboxes',expectedUid,'items'),{includeMetadataChanges:true},snap=>{
            if (stopped || auth.currentUser?.uid!==expectedUid) return;
            if (snap.metadata.fromCache || snap.metadata.hasPendingWrites) {
                serverSnapshotSeen=false;
                if (!busy) setStatus('offline');
                return;
            }
            const wasOnline=serverSnapshotSeen;
            serverSnapshotSeen=true;
            // Reconcile from PHP on every meaningful server snapshot, including deletion.
            const signature=JSON.stringify(snap.docs.map(doc=>[doc.id,doc.data()]).sort((a,b)=>a[0].localeCompare(b[0])));
            if (!wasOnline || signature!==lastSignature) {
                lastSignature=signature; queueRefresh();
            } else if (!busy && !mutationWarning && status.dataset.mode!=='error') setStatus('live');
        },()=>{
            unsubscribe=null; serverSnapshotSeen=false;
            if (!busy) setStatus('error');
        });
    } catch (_) {
        if (!stopped) setStatus(navigator.onLine?'error':'offline');
    } finally {connecting=false;}
}
window.addEventListener('online',()=>{if(!unsubscribe) connect();queueRefresh();});
window.addEventListener('offline',()=>{serverSnapshotSeen=false;if(!busy)setStatus('offline');});
document.addEventListener('visibilitychange',()=>{
    if (!document.hidden && Date.now()-lastRefresh>15000) {if(!unsubscribe) connect();queueRefresh();}
});
window.addEventListener('pagehide',()=>{
    stopped=true; clearTimeout(refreshTimer); activeController?.abort();
    if (unsubscribe) unsubscribe(); unsubscribe=null;
    if (auth && signOutFn) signOutFn(auth).catch(()=>{});
});
connect();
</script>

<script src="/student/global-language.js"></script>

</body>

</html>
