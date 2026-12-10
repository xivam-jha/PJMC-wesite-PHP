<?php

declare(strict_types=1);

/*
 * PJMC Native Status System
 * Part 18D.2C.3
 * Membership Sync Manager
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

define('PJMC_STATUS_INTERNAL', true);

require_once __DIR__
    . '/../../firebase/status_membership.php';

$conn->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);


/* =====================================================
   SECURITY
   ===================================================== */

if (empty($_SESSION['pjmc_membership_csrf'])) {

    $_SESSION['pjmc_membership_csrf'] =
        bin2hex(random_bytes(32));

}

$csrf = $_SESSION['pjmc_membership_csrf'];


/* =====================================================
   JSON RESPONSE
   ===================================================== */

function pmJson(
    array $data,
    int $status = 200
): void {

    http_response_code($status);

    header(
        'Content-Type: application/json; charset=utf-8'
    );

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}


/* =====================================================
   HTML ESCAPE
   ===================================================== */

function pmEscape($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}


/* =====================================================
   READY MEMBERS
   ===================================================== */

function pmReadyCount(PDO $conn): int
{
    return (int)$conn->query("
        SELECT COUNT(*)
        FROM pjmc_status_membership_outbox
        WHERE revision > applied_revision
        AND (
            next_retry_at IS NULL
            OR next_retry_at <= UTC_TIMESTAMP()
        )
    ")->fetchColumn();
}


/* =====================================================
   PENDING MEMBERS
   ===================================================== */

function pmPendingMembers(PDO $conn): array
{
    $stmt = $conn->query("

        SELECT

            q.member_id,

            q.revision,

            q.applied_revision,

            q.attempts,

            q.last_error,

            q.next_retry_at,

            s.student_name,

            s.class,

            s.status,

            s.approval_status

        FROM pjmc_status_membership_outbox q

        LEFT JOIN students s

            ON s.id = q.member_id

        WHERE q.revision > q.applied_revision

        ORDER BY

            CASE
                WHEN s.id IS NULL THEN 0
                WHEN s.approval_status <> 'Approved' THEN 0
                WHEN s.status <> 'Active' THEN 0
                ELSE 1
            END,

            q.attempts ASC,

            q.queued_at ASC

        LIMIT 100

    ");

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    return $rows;
}


/* =====================================================
   COMPLETE PANEL DATA
   ===================================================== */

function pmPanelData(PDO $conn): array
{
    $stats = pjmcStatusMembershipStats($conn);

    $stats['ready'] = pmReadyCount($conn);

    return [

        'stats' => $stats,

        'members' => pmPendingMembers($conn)

    ];
}


/* =====================================================
   SYNC BATCH
   ===================================================== */

function pmSyncBatch(
    PDO $conn,
    bool $retry = false
): array {

    $startedAt = microtime(true);

    if ($retry) {

        $stmt = $conn->query("

            SELECT member_id

            FROM pjmc_status_membership_outbox

            WHERE revision > applied_revision

            AND last_error IS NOT NULL

            ORDER BY queued_at ASC

            LIMIT 5

        ");

    } else {

        $stmt = $conn->query("

            SELECT q.member_id

            FROM pjmc_status_membership_outbox q

            LEFT JOIN students s

                ON s.id = q.member_id

            WHERE q.revision > q.applied_revision

            AND (
                q.next_retry_at IS NULL
                OR q.next_retry_at <= UTC_TIMESTAMP()
            )

            ORDER BY

                CASE
                    WHEN s.id IS NULL THEN 0
                    WHEN s.approval_status <> 'Approved' THEN 0
                    WHEN s.status <> 'Active' THEN 0
                    ELSE 1
                END,

                q.attempts ASC,

                q.queued_at ASC

            LIMIT 5

        ");

    }

    $members = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $stmt->closeCursor();

    $result = [

        'processed' => 0,

        'synced' => 0,

        'failed' => 0,

        'skipped' => 0

    ];

    foreach ($members as $memberId) {

        /*
         * Do not begin another member after
         * the request's soft time budget.
         */

        if (
            $result['processed'] > 0
            && microtime(true) - $startedAt >= 8
        ) {
            break;
        }

        $result['processed']++;

        try {

            $sync = pjmcStatusSyncMembership(

                $conn,

                (int)$memberId,

                $retry

            );

            if (($sync['success'] ?? false) === true) {

                $result['synced']++;

            } elseif (
                ($sync['state'] ?? '') === 'retry_pending'
            ) {

                $result['skipped']++;

            } else {

                $result['failed']++;

                // Stop on an unconfirmed remote write.
                break;

            }

        } catch (Throwable $error) {

            $result['failed']++;

            error_log(
                'PJMC Membership Manager: Batch failed.'
            );

            break;

        }
    }

    return $result;
}


/* =====================================================
   AJAX ACTIONS
   ===================================================== */

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token)
        || !hash_equals($csrf, $token)
    ) {

        pmJson([

            'success' => false,

            'message' => 'Invalid session. Refresh this page.'

        ], 403);

    }

    $action = $_POST['action'] ?? '';

    try {

        switch ($action) {

            /* -----------------------------------------
               REFRESH
               ----------------------------------------- */

            case 'refresh':

                pmJson(array_merge(

                    ['success' => true],

                    pmPanelData($conn)

                ));

                break;


            /* -----------------------------------------
               SYNC NEXT BATCH
               ----------------------------------------- */

            case 'sync_batch':

                $result = pmSyncBatch($conn);

                pmJson(array_merge(

                    [

                        'success' => true,

                        'result' => $result

                    ],

                    pmPanelData($conn)

                ));

                break;


            /* -----------------------------------------
               RETRY FAILED MEMBERS
               ----------------------------------------- */

            case 'retry_failed':

                $result = pmSyncBatch($conn, true);

                pmJson(array_merge(

                    [

                        'success' => true,

                        'result' => $result

                    ],

                    pmPanelData($conn)

                ));

                break;


            /* -----------------------------------------
               INDIVIDUAL MEMBER SYNC
               ----------------------------------------- */

            case 'sync_member':

                $memberId = filter_var(

                    $_POST['member_id'] ?? null,

                    FILTER_VALIDATE_INT,

                    [

                        'options' => [

                            'min_range' => 1,

                            'max_range' => 2147483647

                        ]

                    ]

                );

                if ($memberId === false) {

                    pmJson([

                        'success' => false,

                        'message' => 'Invalid member.'

                    ], 422);

                }

                $check = $conn->prepare("

                    SELECT member_id

                    FROM pjmc_status_membership_outbox

                    WHERE member_id = ?

                    AND revision > applied_revision

                    LIMIT 1

                ");

                $check->execute([$memberId]);

                $exists = $check->fetchColumn();

                $check->closeCursor();

                if ($exists === false) {

                    pmJson(array_merge(

                        [

                            'success' => true,

                            'message' => 'No pending sync.'

                        ],

                        pmPanelData($conn)

                    ));

                }

                $result = pjmcStatusSyncMembership(

                    $conn,

                    (int)$memberId,

                    true

                );

                pmJson(array_merge(

                    [

                        'success' =>
                            ($result['success'] ?? false)
                            === true,

                        'message' =>
                            !empty($result['success'])
                                ? 'Membership synchronized.'
                                : 'Membership sync pending.'

                    ],

                    pmPanelData($conn)

                ));

                break;


            /* -----------------------------------------
               INVALID ACTION
               ----------------------------------------- */

            default:

                pmJson([

                    'success' => false,

                    'message' => 'Invalid action.'

                ], 400);

        }

    } catch (Throwable $error) {

        error_log(
            'PJMC Membership Manager request failed.'
        );

        pmJson([

            'success' => false,

            'message' =>
                'Unable to complete sync. Please retry.'

        ], 503);

    }
}

if ($method !== 'GET') {

    header('Allow: GET, POST');

    http_response_code(405);

    exit;

}


/* =====================================================
   INITIAL PANEL DATA
   ===================================================== */

$loadError = false;

try {

    $initialData = pmPanelData($conn);

} catch (Throwable $error) {

    $loadError = true;

    $initialData = [

        'stats' => [

            'total' => 0,

            'pending' => 0,

            'synced' => 0,

            'failed' => 0,

            'ready' => 0

        ],

        'members' => []

    ];

}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Membership Sync | PJMC</title>

<link rel="stylesheet"
      href="../assets/css/admin.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

/* =====================================================
   PREMIUM PJMC THEME
   ===================================================== */

.pm-page {

    --pm-bg: #edf1f8;
    --pm-surface: #f3f6fc;
    --pm-ink: #253450;
    --pm-muted: #78859b;
    --pm-blue: #526dd8;
    --pm-green: #24956f;
    --pm-orange: #ce9435;
    --pm-red: #cb6070;

    font-family: "Segoe UI", Arial, sans-serif;
    color: var(--pm-ink);

    max-width: 1200px;

    margin: 20px auto;
    padding: 20px;
    box-sizing: border-box;

}

.pm-page * {

    box-sizing: border-box;

}

.pm-shell {

    background: var(--pm-bg);

    padding: 26px;

    border-radius: 28px;

}

.pm-hero {

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 16px;

    padding: 24px;

    border-radius: 22px;

    background: var(--pm-surface);

    box-shadow:
        8px 8px 20px #cbd4e580,
        -8px -8px 20px #ffffff;

}

.pm-heading {

    display: flex;
    align-items: center;
    gap: 16px;

}

.pm-hero-icon {

    width: 62px;
    height: 62px;

    flex-shrink: 0;

    border-radius: 20px;

    display: grid;
    place-items: center;

    color: var(--pm-blue);

    font-size: 25px;

    background: #eaf0ff;

    box-shadow:
        inset 3px 3px 9px #d0daf0,
        inset -3px -3px 9px #ffffff;

}

.pm-heading h1 {

    font-size: 24px;
    margin: 0 0 5px;

}

.pm-heading p {

    font-size: 13px;
    color: var(--pm-muted);
    margin: 0;

}

.pm-back {

    text-decoration: none;

    color: var(--pm-blue);

    background: #e9edf7;

    padding: 12px 15px;

    border-radius: 13px;

    font-size: 13px;

    white-space: nowrap;

    font-weight: 600;

}

.pm-grid {

    display: grid;

    grid-template-columns:
        repeat(4, minmax(0, 1fr));

    gap: 15px;

    margin: 22px 0;

}

.pm-stat, .pm-panel {

    background: var(--pm-surface);

    border: 1px solid #ffffff;

    border-radius: 20px;

    padding: 20px;

    box-shadow:
        6px 6px 16px #ccd5e480,
        -6px -6px 16px #ffffffb0;

}

.pm-stat-top {

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 8px;

    font-size: 13px;

    color: var(--pm-muted);

}

.pm-stat-top i {

    font-size: 19px;

}

.pm-stat-number {

    font-size: 34px;

    font-weight: 750;

    margin-top: 13px;

    font-variant-numeric: tabular-nums;

}

.pm-blue {

    color: var(--pm-blue);

}

.pm-green {

    color: var(--pm-green);

}

.pm-orange {

    color: var(--pm-orange);

}

.pm-red {

    color: var(--pm-red);

}

.pm-panel {

    margin-top: 19px;

}

.pm-panel h2 {

    font-size: 17px;

    margin: 0 0 16px;

}

.pm-progress-heading {

    display: flex;

    justify-content: space-between;

    align-items: center;

    font-size: 13px;

    margin-bottom: 13px;

}

.pm-progress {

    height: 12px;

    border-radius: 30px;

    overflow: hidden;

    background: #e3e9f3;

    box-shadow:
        inset 2px 2px 5px #cbd3e2,
        inset -2px -2px 5px #ffffff;

}

.pm-progress-fill {

    height: 100%;

    width: 0;

    border-radius: 30px;

    background:
        linear-gradient(
            90deg,
            #526dd8,
            #8098ef
        );

    transition: width .4s ease;

}

.pm-progress-detail {

    margin-top: 10px;

    color: var(--pm-muted);

    font-size: 12px;

}

.pm-actions {

    display: flex;

    flex-wrap: wrap;

    gap: 12px;

    margin-top: 22px;

}

.pm-button {

    font-family: inherit;

    border: 0;

    border-radius: 13px;

    padding: 13px 18px;

    background: #e9eef8;

    color: var(--pm-ink);

    cursor: pointer;

    font-weight: 600;

    font-size: 13px;

    transition:
        transform .16s,
        opacity .16s,
        background .16s;

    box-shadow:
        3px 3px 8px #cbd5e680,
        -3px -3px 8px #ffffff;

}

.pm-button i {

    margin-right: 6px;

}

.pm-button:active {

    transform: scale(.97);

}

.pm-primary {

    background: var(--pm-blue);

    color: #fff;

}

.pm-stop {

    color: var(--pm-red);

}

.pm-button:disabled {

    opacity: .45;

    cursor: not-allowed;

    transform: none;

}

.pm-message {

    display: none;

    padding: 13px 15px;

    font-size: 13px;

    line-height: 1.5;

    border-radius: 12px;

    margin-top: 18px;

    background: #e5ecfc;

    color: var(--pm-blue);

}

.pm-message.show {

    display: block;

}

.pm-message.success {

    background: #e0f2eb;

    color: var(--pm-green);

}

.pm-message.error {

    background: #f8e5e8;

    color: var(--pm-red);

}

.pm-table-heading {

    display: flex;

    justify-content: space-between;

    align-items: center;

    flex-wrap: wrap;

    gap: 12px;

}

.pm-table-heading h2 {

    margin: 0;

}

.pm-table-heading span {

    font-size: 12px;

    color: var(--pm-muted);

}

.pm-table-wrap {

    overflow: auto;

    margin-top: 20px;

}

.pm-table {

    width: 100%;

    border-collapse: collapse;

    text-align: left;

    font-size: 13px;

    white-space: nowrap;

}

.pm-table th {

    padding: 13px 12px;

    font-weight: 600;

    background: #e9eef7;

    color: var(--pm-muted);

}

.pm-table td {

    padding: 15px 12px;

    border-bottom: 1px solid #e1e7f1;

}

.pm-table tr:last-child td {

    border-bottom: none;

}

.pm-student {

    font-weight: 650;

}

.pm-student-id {

    font-size: 11px;

    color: var(--pm-muted);

    margin-top: 4px;

}

.pm-tag {

    display: inline-block;

    border-radius: 8px;

    padding: 6px 9px;

    font-size: 11px;

    font-weight: 600;

    color: var(--pm-orange);

    background: #f8eed9;

}

.pm-tag.failed {

    color: var(--pm-red);

    background: #f9e4e8;

}

.pm-small-button {

    border: none;

    border-radius: 9px;

    padding: 9px 12px;

    font-family: inherit;

    font-size: 12px;

    color: var(--pm-blue);

    background: #e5ebfa;

    cursor: pointer;

}

.pm-small-button:disabled {

    opacity: .4;

    cursor: not-allowed;

}

.pm-empty {

    text-align: center;

    padding: 35px !important;

    color: var(--pm-muted);

}

.pm-footnote {

    color: var(--pm-muted);

    font-size: 12px;

    line-height: 1.6;

    text-align: center;

    margin: 20px 0 0;

}

.pm-spin {

    animation: pmRotate .9s linear infinite;

}

@keyframes pmRotate {

    to {

        transform: rotate(360deg);

    }

}

@media(max-width: 850px) {

    .pm-grid {

        grid-template-columns:
            repeat(2, minmax(0, 1fr));

    }

}

@media(max-width: 600px) {

    .pm-page {

        margin: 5px auto;

        padding: 8px;

    }

    .pm-shell {

        padding: 12px;

        border-radius: 20px;

    }

    .pm-hero {

        padding: 16px;

        flex-wrap: wrap;

    }

    .pm-heading h1 {

        font-size: 19px;

    }

    .pm-hero-icon {

        width: 48px;

        height: 48px;

        font-size: 20px;

        border-radius: 15px;

    }

    .pm-grid {

        gap: 10px;

        margin: 16px 0;

    }

    .pm-stat, .pm-panel {

        padding: 14px;

        border-radius: 16px;

    }

    .pm-stat-number {

        font-size: 28px;

    }

    .pm-actions {

        gap: 8px;

    }

    .pm-button {

        flex-grow: 1;

        padding: 12px;

    }

}

@media(prefers-reduced-motion: reduce) {

    .pm-page * {

        animation-duration: .01ms !important;

        transition-duration: .01ms !important;

    }

}

</style>

</head>

<body>

<?php include __DIR__ . '/../includes/sidebar.php'; ?>

<div class="main-content">

<?php include __DIR__ . '/../includes/topbar.php'; ?>

<main class="pm-page">

<div class="pm-shell">

    <!-- HEADER -->

    <div class="pm-hero">

        <div class="pm-heading">

            <div class="pm-hero-icon">

                <i class="fa-solid fa-cloud-arrow-up"></i>

            </div>

            <div>

                <h1>Membership Sync</h1>

                <p>PJMC Status System</p>

            </div>

        </div>

        <a class="pm-back"
           href="../dashboard.php">

            <i class="fa-solid fa-arrow-left"></i>

            Dashboard

        </a>

    </div>


    <!-- STATS -->

    <div class="pm-grid">

        <div class="pm-stat">

            <div class="pm-stat-top">

                Total Members

                <i class="fa-solid fa-users pm-blue"></i>

            </div>

            <div class="pm-stat-number pm-blue"
                 id="pmTotal">—</div>

        </div>


        <div class="pm-stat">

            <div class="pm-stat-top">

                Synced

                <i class="fa-solid fa-circle-check pm-green"></i>

            </div>

            <div class="pm-stat-number pm-green"
                 id="pmSynced">—</div>

        </div>


        <div class="pm-stat">

            <div class="pm-stat-top">

                Pending

                <i class="fa-regular fa-clock pm-orange"></i>

            </div>

            <div class="pm-stat-number pm-orange"
                 id="pmPending">—</div>

        </div>


        <div class="pm-stat">

            <div class="pm-stat-top">

                Failed

                <i class="fa-solid fa-circle-exclamation pm-red"></i>

            </div>

            <div class="pm-stat-number pm-red"
                 id="pmFailed">—</div>

        </div>

    </div>


    <!-- PROGRESS -->

    <section class="pm-panel">

        <div class="pm-progress-heading">

            <strong>Sync Progress</strong>

            <strong id="pmPercent">—</strong>

        </div>

        <div class="pm-progress"
             role="progressbar"
             aria-label="Membership synchronization"
             aria-valuemin="0"
             aria-valuemax="100"
             aria-valuenow="0"
             id="pmProgress">

            <div id="pmProgressFill"
                 class="pm-progress-fill">

            </div>

        </div>

        <div class="pm-progress-detail"
             id="pmProgressDetail">

            Loading...

        </div>


        <!-- ACTION BUTTONS -->

        <div class="pm-actions">

            <button type="button"
                    class="pm-button pm-primary"
                    id="pmSyncAll">

                <i class="fa-solid fa-rotate"
                   id="pmSyncIcon"></i>

                <span id="pmSyncLabel">Sync All</span>

            </button>


            <button type="button"
                    class="pm-button"
                    id="pmRetry">

                <i class="fa-solid fa-clock-rotate-left"></i>

                Retry Failed

            </button>


            <button type="button"
                    class="pm-button"
                    id="pmRefresh">

                <i class="fa-solid fa-arrows-rotate"></i>

                Refresh

            </button>


            <button type="button"
                    class="pm-button pm-stop"
                    id="pmStop"
                    disabled>

                <i class="fa-solid fa-stop"></i>

                Stop

            </button>

        </div>

        <div id="pmMessage"
             class="pm-message"
             role="status"
             aria-live="polite">

        </div>

    </section>


    <!-- PENDING MEMBERS -->

    <section class="pm-panel">

        <div class="pm-table-heading">

            <h2>Pending Memberships</h2>

            <span id="pmListCount"></span>

        </div>

        <div class="pm-table-wrap">

            <table class="pm-table">

                <thead>

                    <tr>

                        <th>Student</th>

                        <th>Class</th>

                        <th>Account</th>

                        <th>Revision</th>

                        <th>Sync</th>

                        <th>Action</th>

                    </tr>

                </thead>

                <tbody id="pmMemberRows">

                </tbody>

            </table>

        </div>

    </section>

    <p class="pm-footnote">

        PJMC · Membership Sync

    </p>

</div>

</main>

</div>


<script>

/* =====================================================
   INITIAL DATA
   ===================================================== */

const PM_CSRF = <?= json_encode(
    $csrf,
    JSON_HEX_TAG | JSON_HEX_AMP
) ?>;

const PM_INITIAL = <?= json_encode(
    $initialData,
    JSON_UNESCAPED_UNICODE
    | JSON_HEX_TAG
    | JSON_HEX_AMP
    | JSON_HEX_APOS
    | JSON_HEX_QUOT
    | JSON_INVALID_UTF8_SUBSTITUTE
) ?>;

const PM_LOAD_ERROR =
    <?= $loadError ? 'true' : 'false' ?>;


/* =====================================================
   ELEMENTS
   ===================================================== */

const pm = id =>
    document.getElementById(id);

const syncButton = pm('pmSyncAll');

const retryButton = pm('pmRetry');

const refreshButton = pm('pmRefresh');

const stopButton = pm('pmStop');

let running = false;

let stopRequested = false;

let state = PM_INITIAL;


/* =====================================================
   MESSAGE
   ===================================================== */

function showMessage(message, type = '') {

    const box = pm('pmMessage');

    box.className =
        'pm-message show ' + type;

    box.textContent = message;

}


/* =====================================================
   FORMAT NUMBER
   ===================================================== */

function number(value) {

    return Math.max(
        0,
        Number(value) || 0
    );

}


/* =====================================================
   SAFE TABLE CELL
   ===================================================== */

function makeCell(text) {

    const cell =
        document.createElement('td');

    cell.textContent = text;

    return cell;

}


/* =====================================================
   TABLE RENDER
   ===================================================== */

function renderMembers(members) {

    const body = pm('pmMemberRows');

    body.replaceChildren();

    if (!Array.isArray(members) || !members.length) {

        const row =
            document.createElement('tr');

        const cell = makeCell(
            PM_LOAD_ERROR
                ? 'Refresh to load membership records.'
                : 'No pending memberships.'
        );

        cell.colSpan = 6;

        cell.className = 'pm-empty';

        row.appendChild(cell);

        body.appendChild(row);

        return;

    }

    members.forEach(member => {

        const row =
            document.createElement('tr');

        const studentCell =
            document.createElement('td');

        const name =
            document.createElement('div');

        name.className = 'pm-student';

        name.textContent =
            member.student_name
            || 'Deleted account';

        const id =
            document.createElement('div');

        id.className = 'pm-student-id';

        id.textContent =
            'ID: ' + member.member_id;

        studentCell.append(name, id);

        row.appendChild(studentCell);

        row.appendChild(
            makeCell(member.class || '—')
        );

        let account = 'Inactive';

        if (!member.student_name) {

            account = 'Deleted';

        } else if (
            member.approval_status !== 'Approved'
        ) {

            account =
                member.approval_status || 'Pending';

        } else if (
            member.status === 'Active'
        ) {

            account = 'Active';

        }

        row.appendChild(
            makeCell(account)
        );

        row.appendChild(

            makeCell(

                member.applied_revision

                + ' / '

                + member.revision

            )

        );


        const syncCell =
            document.createElement('td');

        const tag =
            document.createElement('span');

        tag.className =
            member.last_error
                ? 'pm-tag failed'
                : 'pm-tag';

        tag.textContent =
            member.last_error
                ? 'Failed (' + member.attempts + ')'
                : 'Pending';

        syncCell.appendChild(tag);

        row.appendChild(syncCell);


        const actionCell =
            document.createElement('td');

        const button =
            document.createElement('button');

        button.type = 'button';

        button.className =
            'pm-small-button';

        button.textContent = 'Sync';

        button.disabled = running;

        button.addEventListener(

            'click',

            () => syncMember(member.member_id)

        );

        actionCell.appendChild(button);

        row.appendChild(actionCell);

        body.appendChild(row);

    });

}


/* =====================================================
   BUTTON STATE
   ===================================================== */

function updateButtons() {

    const stats = state.stats || {};

    syncButton.disabled =
        running || number(stats.ready) === 0;

    retryButton.disabled =
        running || number(stats.failed) === 0;

    refreshButton.disabled = running;

    stopButton.disabled =
        !running || stopRequested;

    pm('pmSyncLabel').textContent =
        running ? 'Syncing...' : 'Sync All';

    pm('pmSyncIcon').classList.toggle(
        'pm-spin',
        running
    );

    document.querySelectorAll(
        '.pm-small-button'
    ).forEach(button => {

        button.disabled = running;

    });

}


/* =====================================================
   RENDER PANEL
   ===================================================== */

function render(data) {

    if (!data || !data.stats) {

        return;

    }

    state = data;

    const stats = data.stats;

    const total = number(stats.total);

    const synced = number(stats.synced);

    const pending = number(stats.pending);

    const failed = number(stats.failed);

    const percent = total > 0

        ? Math.min(100, synced / total * 100)

        : 0;

    pm('pmTotal').textContent =
        total.toLocaleString('en-IN');

    pm('pmSynced').textContent =
        synced.toLocaleString('en-IN');

    pm('pmPending').textContent =
        pending.toLocaleString('en-IN');

    pm('pmFailed').textContent =
        failed.toLocaleString('en-IN');

    pm('pmPercent').textContent =
        percent.toFixed(2) + '%';

    pm('pmProgressFill').style.width =
        percent + '%';

    pm('pmProgress').setAttribute(
        'aria-valuenow',
        percent.toFixed(2)
    );

    pm('pmProgressDetail').textContent =
        synced + ' of ' + total + ' synchronized';

    pm('pmListCount').textContent =
        pending + ' pending · Showing up to 100';

    renderMembers(data.members || []);

    updateButtons();

}


/* =====================================================
   AJAX REQUEST
   ===================================================== */

async function request(action, extra = {}) {

    const params = new URLSearchParams({

        action,

        csrf_token: PM_CSRF,

        ...extra

    });

    const response = await fetch(

        window.location.pathname,

        {

            method: 'POST',

            credentials: 'same-origin',

            cache: 'no-store',

            headers: {

                'Content-Type':
                    'application/x-www-form-urlencoded',

                'Accept':
                    'application/json'

            },

            body: params

        }

    );

    let data;

    try {

        data = await response.json();

    } catch (error) {

        throw new Error(
            'Invalid server response. Refresh and retry.'
        );

    }

    if (data.stats) {

        render(data);

    }

    if (!response.ok || data.success === false) {

        throw new Error(

            data.message
            || 'Synchronization failed.'

        );

    }

    return data;

}


/* =====================================================
   DELAY BETWEEN BATCHES
   ===================================================== */

function delay(ms) {

    return new Promise(
        resolve => setTimeout(resolve, ms)
    );

}


/* =====================================================
   SYNC ALL
   ===================================================== */

async function syncAll() {

    if (running) return;

    running = true;

    stopRequested = false;

    updateButtons();

    showMessage(
        'Synchronizing memberships...'
    );

    try {

        while (!stopRequested) {

            const data = await request(
                'sync_batch'
            );

            const result = data.result || {};

            const stats = data.stats || {};

            if (number(stats.pending) === 0) {

                showMessage(

                    'All memberships synchronized.',

                    'success'

                );

                break;

            }

            if (number(result.failed) > 0) {

                showMessage(

                    'Sync paused. Retry the failed membership.',

                    'error'

                );

                break;

            }

            if (
                number(stats.ready) === 0
                || number(result.processed) === 0
            ) {

                showMessage(

                    'Pending members are waiting for retry.'

                );

                break;

            }

            if (number(result.synced) === 0) {

                showMessage(

                    'No new memberships confirmed. Refresh before retrying.'

                );

                break;

            }

            showMessage(

                number(stats.synced)

                + ' of '

                + number(stats.total)

                + ' memberships synchronized.'

            );

            await delay(750);

        }

        if (stopRequested) {

            showMessage(
                'Synchronization stopped.'
            );

        }

    } catch (error) {

        showMessage(

            error.message,

            'error'

        );

    } finally {

        running = false;

        stopRequested = false;

        updateButtons();

    }

}


/* =====================================================
   RETRY FAILED
   ===================================================== */

async function retryFailed() {

    if (running) return;

    running = true;

    stopRequested = false;

    updateButtons();

    showMessage(
        'Retrying failed memberships...'
    );

    try {

        const data = await request(
            'retry_failed'
        );

        const result = data.result || {};

        if (number(result.failed) > 0) {

            showMessage(

                'Some memberships could not be synchronized.',

                'error'

            );

        } else {

            showMessage(

                number(result.synced)
                + ' memberships synchronized.',

                'success'

            );

        }

    } catch (error) {

        showMessage(
            error.message,
            'error'
        );

    } finally {

        running = false;

        stopRequested = false;

        updateButtons();

    }

}


/* =====================================================
   INDIVIDUAL SYNC
   ===================================================== */

async function syncMember(memberId) {

    if (running) return;

    running = true;

    stopRequested = false;

    updateButtons();

    showMessage(
        'Synchronizing student ' + memberId + '...'
    );

    try {

        const data = await request(

            'sync_member',

            {

                member_id: String(memberId)

            }

        );

        showMessage(

            data.message || 'Membership synchronized.',

            'success'

        );

    } catch (error) {

        showMessage(
            error.message,
            'error'
        );

    } finally {

        running = false;

        stopRequested = false;

        updateButtons();

    }

}


/* =====================================================
   REFRESH
   ===================================================== */

async function refreshData() {

    if (running) return;

    running = true;

    updateButtons();

    try {

        await request('refresh');

        showMessage('Membership records refreshed.');

    } catch (error) {

        showMessage(
            error.message,
            'error'
        );

    } finally {

        running = false;

        updateButtons();

    }

}


/* =====================================================
   BUTTON EVENTS
   ===================================================== */

syncButton.addEventListener(
    'click',
    syncAll
);

retryButton.addEventListener(
    'click',
    retryFailed
);

refreshButton.addEventListener(
    'click',
    refreshData
);

stopButton.addEventListener(
    'click',
    () => {

        stopRequested = true;

        stopButton.disabled = true;

        showMessage(
            'Stopping after the current request...'
        );

    }
);


/* =====================================================
   INITIAL RENDER
   ===================================================== */

render(PM_INITIAL);

if (PM_LOAD_ERROR) {

    showMessage(

        'Unable to load membership records. Refresh to retry.',

        'error'

    );

}

</script>

</body>

</html>