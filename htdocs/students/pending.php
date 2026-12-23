
<?php
/**
 * PJMC Registration System 2.0
 * Part 3 - Admin Registration Management
 *
 * Path: /htdocs/admin/students/pending.php
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

/* =====================================================
   ADMIN SESSION
===================================================== */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

require_once __DIR__ . '/../../config.php';

header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

/* =====================================================
   HELPERS
===================================================== */

function pjmcPendingEscape($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function pjmcPendingDate($value)
{
    if (empty($value)) {
        return '—';
    }

    try {

        $date = new DateTimeImmutable(
            (string) $value,
            new DateTimeZone('Asia/Kolkata')
        );

        return $date->format('d M Y, h:i A');

    } catch (Throwable $e) {

        return '—';
    }
}

function pjmcPendingLanguage($language)
{
    $languages = [
        'hi'  => 'हिन्दी',
        'mai' => 'मैथिली',
        'en'  => 'English'
    ];

    return $languages[$language] ?? 'Unknown';
}

function pjmcPendingRedirect($tab = 'pending')
{
    header(
        'Location: pending.php?tab=' .
        urlencode($tab),
        true,
        303
    );

    exit;
}

/* =====================================================
   CSRF TOKEN
===================================================== */

if (
    empty($_SESSION['pjmc_incomplete_csrf']) ||
    !is_string($_SESSION['pjmc_incomplete_csrf'])
) {

    $_SESSION['pjmc_incomplete_csrf'] =
        bin2hex(random_bytes(32));
}

$csrf = $_SESSION['pjmc_incomplete_csrf'];

/* =====================================================
   ACTIVE TAB
===================================================== */

$requestedTab = $_GET['tab'] ?? 'pending';

$tab = $requestedTab === 'incomplete'
    ? 'incomplete'
    : 'pending';

/* =====================================================
   DELETE INCOMPLETE REGISTRATION
===================================================== */

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {

    $action = $_POST['action'] ?? '';

    $submittedToken =
        $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrf, $submittedToken)
    ) {

        http_response_code(403);

        exit('Invalid request. Please reload the page.');
    }

    if ($action !== 'delete_incomplete') {

        http_response_code(400);

        exit('Invalid action.');
    }

    $rawId = $_POST['id'] ?? '';

    if (
        !is_string($rawId) ||
        !preg_match('/\A[1-9][0-9]{0,19}\z/', $rawId)
    ) {

        $_SESSION['pjmc_pending_flash'] = [
            'type' => 'error',
            'message' => 'Invalid registration ID.'
        ];

        pjmcPendingRedirect('incomplete');
    }

    try {

        /*
         * Delete only incomplete registration.
         *
         * Never delete from students.
         * Never change student approval.
         * Never send FCM.
         * Never modify Firebase membership.
         */

        $delete = $conn->prepare("
            DELETE FROM pjmc_signup_incomplete
            WHERE id = ?
        ");

        if (!$delete->execute([$rawId])) {

            throw new RuntimeException(
                'Incomplete delete failed'
            );
        }

        if ($delete->rowCount() > 0) {

            $_SESSION['pjmc_pending_flash'] = [
                'type' => 'success',
                'message' =>
                    'Incomplete registration deleted.'
            ];

        } else {

            $_SESSION['pjmc_pending_flash'] = [
                'type' => 'info',
                'message' =>
                    'This registration is no longer available.'
            ];
        }

    } catch (Throwable $e) {

        error_log(
            'PJMC incomplete registration delete failed.'
        );

        $_SESSION['pjmc_pending_flash'] = [
            'type' => 'error',
            'message' =>
                'Unable to delete registration. Try again.'
        ];
    }

    pjmcPendingRedirect('incomplete');
}

/* =====================================================
   FLASH MESSAGE
===================================================== */

$flash = $_SESSION['pjmc_pending_flash'] ?? null;

unset($_SESSION['pjmc_pending_flash']);

/* =====================================================
   EXISTING PENDING STUDENTS
===================================================== */

$students = [];
$pendingError = false;

try {

    $stmt = $conn->prepare("
        SELECT
            id,
            student_name,
            father_name,
            class,
            mobile,
            refer_by
        FROM students
        WHERE approval_status = 'Pending'
        ORDER BY id DESC
    ");

    if (!$stmt->execute()) {

        throw new RuntimeException(
            'Pending query failed'
        );
    }

    $students = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

} catch (Throwable $e) {

    $pendingError = true;

    error_log(
        'PJMC pending student list failed.'
    );
}

/* =====================================================
   INCOMPLETE REGISTRATION LIST
===================================================== */

$incomplete = [];
$incompleteError = false;

try {

    /*
     * Already registered mobile numbers must not
     * appear in the incomplete list.
     *
     * This is a read-only filter.
     * No automatic deletion is performed.
     */

    $stmt = $conn->prepare("
        SELECT
            i.id,
            i.mobile,
            i.language,
            i.created_at,
            i.updated_at

        FROM pjmc_signup_incomplete AS i

        WHERE NOT EXISTS
        (
            SELECT 1
            FROM students AS s
            WHERE s.mobile = i.mobile
        )

        ORDER BY
            i.updated_at DESC,
            i.id DESC
    ");

    if (!$stmt->execute()) {

        throw new RuntimeException(
            'Incomplete query failed'
        );
    }

    $incomplete = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

} catch (Throwable $e) {

    $incompleteError = true;

    error_log(
        'PJMC incomplete registration list failed.'
    );
}

$pendingCount = count($students);

$incompleteCount = count($incomplete);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Registration Management | PJMC</title>

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>

<style>

/* =====================================================
   RESET
===================================================== */

* {
    margin:0;
    padding:0;
    box-sizing:border-box;
}

:root {

    --bg:#e7ebf0;
    --surface:#e7ebf0;

    --ink:#303b50;
    --muted:#758195;

    --blue:#2563d8;
    --green:#25865e;
    --red:#c84960;

    --light:#ffffff;
    --shadow:#c3cbd6;

    --border:#ffffffb8;

    --raised:
        7px 7px 15px var(--shadow),
        -7px -7px 15px var(--light);

    --small:
        4px 4px 9px var(--shadow),
        -4px -4px 9px var(--light);

    --inset:
        inset 4px 4px 9px var(--shadow),
        inset -4px -4px 9px var(--light);
}

body {

    min-height:100vh;

    padding:22px;

    font-family:
        Arial,
        Helvetica,
        sans-serif;

    background:var(--bg);
    color:var(--ink);
}

button,
input,
a {

    -webkit-tap-highlight-color:transparent;
}

button,
input {

    font:inherit;
}

button {

    cursor:pointer;
}

a {

    text-decoration:none;
}

button:active,
.action-btn:active,
.tab:active {

    transform:scale(.97);
}

button:focus-visible,
a:focus-visible {

    outline:2px solid #5288e8;
    outline-offset:4px;
}

.container {

    width:100%;
    max-width:1400px;

    margin:auto;
}

/* =====================================================
   PAGE HEADER
===================================================== */

.page-header {

    display:flex;
    align-items:center;
    justify-content:space-between;

    flex-wrap:wrap;

    gap:18px;

    padding:23px;

    margin-bottom:23px;

    border:1px solid var(--border);
    border-radius:24px;

    background:var(--surface);

    box-shadow:var(--raised);
}

.header-left {

    display:flex;
    align-items:center;

    gap:17px;
}

.header-icon {

    width:58px;
    height:58px;

    flex-shrink:0;

    display:grid;
    place-items:center;

    color:#ffffff;

    font-size:24px;

    border-radius:19px;

    background:linear-gradient(
        145deg,
        #69b5ff,
        #287aee,
        #245bc9
    );

    border:1px solid #ffffff80;

    box-shadow:
        var(--small),
        inset 0 2px 3px #ffffff55;
}

.page-header h1 {

    font-size:23px;
    line-height:1.4;

    margin-bottom:5px;
}

.page-header p {

    color:var(--muted);

    font-size:13px;
    line-height:1.5;
}

.refresh-btn {

    display:inline-flex;
    align-items:center;
    justify-content:center;

    gap:9px;

    min-height:43px;

    padding:10px 16px;

    border-radius:14px;
    border:1px solid var(--border);

    color:var(--blue);

    background:var(--surface);

    font-size:13px;
    font-weight:700;

    box-shadow:var(--small);

    transition:.2s;
}

/* =====================================================
   REGISTRATION TABS
===================================================== */

.tabs {

    display:grid;
    grid-template-columns:1fr 1fr;

    gap:12px;

    max-width:650px;

    padding:8px;

    margin-bottom:23px;

    border-radius:20px;

    background:var(--surface);

    box-shadow:var(--inset);
}

.tab {

    display:flex;
    align-items:center;
    justify-content:center;

    gap:10px;

    min-height:51px;

    padding:10px;

    border-radius:15px;

    color:var(--muted);

    font-size:14px;
    font-weight:700;

    transition:
        transform .2s,
        background .2s,
        color .2s;
}

.tab.active {

    color:var(--blue);

    border:1px solid var(--border);

    background:var(--surface);

    box-shadow:var(--small);
}

.tab-count {

    display:inline-flex;
    align-items:center;
    justify-content:center;

    min-width:26px;
    height:26px;

    padding:0 7px;

    border-radius:9px;

    background:#dce4ef;

    color:#5d718e;

    font-size:12px;
    font-weight:700;
}

.tab.active .tab-count {

    color:#ffffff;

    background:linear-gradient(
        145deg,
        #478df3,
        #2865d6
    );

    box-shadow:0 3px 7px #2563d82a;
}

/* =====================================================
   FLASH MESSAGES
===================================================== */

.flash {

    display:flex;
    align-items:center;

    gap:11px;

    margin-bottom:22px;

    padding:15px 17px;

    border-radius:15px;

    background:var(--surface);

    box-shadow:var(--small);

    font-size:13px;
    line-height:1.5;
}

.flash.success {

    color:var(--green);
}

.flash.error {

    color:var(--red);
}

.flash.info {

    color:var(--blue);
}

/* =====================================================
   TABLE CARD
===================================================== */

.table-card {

    overflow:hidden;

    border:1px solid var(--border);
    border-radius:23px;

    background:var(--surface);

    box-shadow:var(--raised);

    animation:enter .25s ease;
}

.card-heading {

    display:flex;
    align-items:center;
    justify-content:space-between;

    flex-wrap:wrap;

    gap:12px;

    padding:21px;

    border-bottom:1px solid #cbd3df80;
}

.card-heading h2 {

    font-size:17px;
}

.card-heading p {

    margin-top:5px;

    color:var(--muted);

    font-size:12px;
    line-height:1.5;
}

/* =====================================================
   SEARCH FIELD
===================================================== */

.search-box {

    display:flex;
    align-items:center;

    gap:10px;

    width:280px;
    max-width:100%;

    min-height:43px;

    padding:10px 14px;

    color:var(--blue);

    border-radius:14px;

    box-shadow:var(--inset);
}

.search-box input {

    width:100%;
    min-width:0;

    border:0;
    outline:0;

    color:var(--ink);

    background:transparent;

    font-size:13px;
}

.search-box input::placeholder {

    color:var(--muted);
}

/* =====================================================
   TABLE
===================================================== */

.table-wrapper {

    width:100%;

    overflow-x:auto;

    -webkit-overflow-scrolling:touch;
}

table {

    width:100%;

    min-width:950px;

    border-collapse:collapse;
}

thead th {

    padding:15px 12px;

    color:#ffffff;

    background:linear-gradient(
        145deg,
        #397ee7,
        #3667d4
    );

    font-size:13px;
    font-weight:600;

    white-space:nowrap;
}

tbody td {

    padding:16px 12px;

    text-align:center;

    color:var(--ink);

    font-size:13px;

    white-space:nowrap;

    border-bottom:1px solid #cbd3df70;
}

tbody tr {

    transition:background .2s;
}

tbody tr:hover {

    background:#ffffff55;
}

tbody tr:last-child td {

    border-bottom:0;
}

.id-badge {

    display:inline-flex;
    align-items:center;
    justify-content:center;

    min-width:35px;
    min-height:28px;

    padding:6px 9px;

    border-radius:9px;

    color:#63738b;

    background:var(--surface);

    box-shadow:var(--inset);

    font-size:12px;
    font-weight:600;
}

.student-name {

    font-weight:700;
}

.class-badge {

    display:inline-flex;

    padding:7px 11px;

    border-radius:10px;

    background:#dce6f7;

    color:#3463b7;

    font-size:12px;
    font-weight:700;
}

.refer-badge {

    display:inline-flex;
    align-items:center;

    gap:6px;

    max-width:190px;

    overflow:hidden;
    text-overflow:ellipsis;

    padding:8px 10px;

    border-radius:10px;

    background:#dcece5;

    color:var(--green);

    font-size:12px;
    font-weight:600;
}

.no-refer {

    color:var(--muted);
}

.mobile-number {

    display:inline-flex;
    align-items:center;

    gap:7px;

    font-weight:600;

    font-variant-numeric:tabular-nums;
}

/* =====================================================
   ACTION BUTTONS
===================================================== */

.actions {

    display:flex;
    align-items:center;
    justify-content:center;

    gap:9px;
}

.action-btn {

    display:inline-flex;
    align-items:center;
    justify-content:center;

    gap:7px;

    min-height:36px;

    padding:9px 12px;

    border:1px solid var(--border);
    border-radius:11px;

    background:var(--surface);

    box-shadow:var(--small);

    font-size:12px;
    font-weight:700;

    white-space:nowrap;

    transition:.2s;
}

.approve-btn,
.call-btn {

    color:var(--green);
}

.reject-btn,
.delete-btn {

    color:var(--red);
}

.whatsapp-btn {

    color:#168557;
}

.action-btn:hover {

    transform:translateY(-2px);
}

.action-btn:disabled {

    opacity:.5;

    cursor:default;
}

/* =====================================================
   INCOMPLETE REGISTRATION CARDS
===================================================== */

.incomplete-grid {

    display:grid;

    grid-template-columns:
        repeat(auto-fill,minmax(280px,1fr));

    gap:22px;

    padding:23px;
}

.incomplete-card {

    position:relative;

    min-width:0;

    padding:20px;

    border:1px solid var(--border);

    border-radius:23px;

    background:var(--surface);

    box-shadow:var(--small);

    transition:.2s;
}

.incomplete-top {

    display:flex;
    align-items:center;

    gap:13px;
}

.phone-icon {

    display:grid;
    place-items:center;

    width:49px;
    height:49px;

    flex-shrink:0;

    border:1px solid var(--border);
    border-radius:15px;

    background:var(--surface);

    box-shadow:var(--small);

    color:var(--blue);

    font-size:22px;
}

.incomplete-mobile {

    font-size:17px;
    font-weight:750;

    font-variant-numeric:tabular-nums;

    overflow-wrap:anywhere;
}

.incomplete-id {

    margin-top:6px;

    font-size:11px;

    color:var(--muted);
}

.registration-status {

    display:inline-flex;
    align-items:center;

    gap:6px;

    margin:17px 0 5px;

    padding:7px 11px;

    border-radius:9px;

    background:#eee5d6;

    color:#957039;

    font-size:11px;
    font-weight:700;
}

.info-row {

    display:flex;
    align-items:center;
    justify-content:space-between;

    gap:12px;

    padding:12px 0;

    border-bottom:1px solid #cbd3df90;

    font-size:12px;
}

.info-row span:first-child {

    color:var(--muted);
}

.info-row span:last-child {

    text-align:right;

    font-weight:600;
}

.card-actions {

    display:grid;

    grid-template-columns:1fr 1fr 1fr;

    gap:10px;

    margin-top:19px;
}

.card-actions form {

    display:flex;

    min-width:0;
}

.card-actions .action-btn {

    width:100%;

    padding:11px 7px;
}

.card-actions i {

    font-size:14px;
}

/* =====================================================
   EMPTY STATE
===================================================== */

.empty-state {

    padding:65px 20px;

    text-align:center;
}

.empty-icon {

    display:grid;
    place-items:center;

    width:78px;
    height:78px;

    margin:0 auto 22px;

    border-radius:50%;

    color:var(--blue);

    background:var(--surface);

    box-shadow:var(--raised);

    font-size:31px;
}

.empty-state h3 {

    margin-bottom:8px;

    font-size:18px;
}

.empty-state p {

    color:var(--muted);

    font-size:13px;

    line-height:1.6;
}

.search-empty {

    padding:35px 20px;

    text-align:center;

    color:var(--muted);

    font-size:14px;
}

[hidden] {

    display:none!important;
}

/* =====================================================
   PREMIUM DELETE POPUP
===================================================== */

dialog {

    position:fixed;

    inset:0;

    width:min(
        calc(100% - 36px),
        390px
    );

    max-height:90vh;

    margin:auto;

    padding:28px 23px 24px;

    text-align:center;

    color:var(--ink);

    border:1px solid var(--border);
    border-radius:29px;

    background:var(--surface);

    box-shadow:
        15px 17px 36px #8492a65c,
        -7px -7px 20px #ffffff60;
}

dialog::backdrop {

    background:#8797ad35;

    backdrop-filter:blur(12px);

    -webkit-backdrop-filter:blur(12px);
}

dialog[open] {

    animation:enter .28s ease;
}

.delete-icon {

    width:74px;
    height:74px;

    display:grid;
    place-items:center;

    margin:0 auto 19px;

    border-radius:23px;

    background:var(--surface);

    box-shadow:var(--raised);

    color:var(--red);

    font-size:29px;
}

dialog h2 {

    font-size:21px;

    line-height:1.5;
}

.dialog-mobile {

    padding:13px;

    margin:16px 0;

    color:var(--blue);

    border-radius:15px;

    box-shadow:var(--inset);

    font-size:18px;
    font-weight:700;
}

.dialog-description {

    color:var(--muted);

    font-size:13px;

    line-height:1.7;
}

.dialog-actions {

    display:grid;

    grid-template-columns:1fr 1fr;

    gap:14px;

    margin-top:23px;
}

.dialog-actions button {

    min-height:47px;

    padding:12px;

    border:1px solid var(--border);

    border-radius:14px;

    font-size:14px;
    font-weight:700;

    box-shadow:var(--small);
}

.cancel-btn {

    background:var(--surface);

    color:var(--blue);
}

.confirm-delete {

    color:#ffffff;

    background:linear-gradient(
        145deg,
        #ed8291,
        #ce4c65,
        #b93853
    );
}

.confirm-delete:disabled {

    opacity:.6;
}

@keyframes enter {

    from {

        opacity:0;

        transform:
            translateY(9px)
            scale(.98);
    }

    to {

        opacity:1;

        transform:none;
    }
}

/* =====================================================
   RESPONSIVE
===================================================== */

@media(max-width:700px) {

    body {

        padding:13px;
    }

    .page-header {

        padding:17px;

        border-radius:20px;
    }

    .header-icon {

        width:47px;
        height:47px;

        font-size:20px;

        border-radius:15px;
    }

    .header-left {

        gap:12px;
    }

    .page-header h1 {

        font-size:18px;
    }

    .page-header p {

        font-size:11px;
    }

    .refresh-btn {

        width:100%;
    }

    .tabs {

        gap:8px;

        margin-bottom:20px;
    }

    .tab {

        font-size:12px;

        gap:6px;
    }

    .tab-count {

        min-width:23px;
        height:23px;

        font-size:11px;
    }

    .card-heading {

        padding:17px;
    }

    .search-box {

        width:100%;
    }

    .incomplete-grid {

        grid-template-columns:1fr;

        padding:17px;

        gap:19px;
    }
}

@media(max-width:350px) {

    .incomplete-card {

        padding:15px;
    }

    .incomplete-mobile {

        font-size:15px;
    }

    .card-actions {

        gap:6px;
    }

    .card-actions .action-btn {

        flex-direction:column;

        font-size:11px;
    }

    .tab {

        padding:8px 5px;
    }

    .tab > i {

        display:none;
    }
}

@media(prefers-reduced-motion:reduce) {

    *,
    *::before,
    *::after {

        animation:none!important;

        transition:none!important;
    }
}

</style>

</head>

<body>

<div class="container">

<!-- =================================================
     HEADER
================================================== -->

<header class="page-header">

    <div class="header-left">

        <div class="header-icon">

            <i class="fa-solid fa-user-clock"></i>

        </div>

        <div>

            <h1>Registration Management</h1>

            <p>Manage student registrations</p>

        </div>

    </div>

    <a
        href="pending.php?tab=<?= pjmcPendingEscape($tab) ?>"
        class="refresh-btn"
    >

        <i class="fa-solid fa-rotate-right"></i>

        Refresh

    </a>

</header>

<!-- =================================================
     TABS
================================================== -->

<nav class="tabs"
     aria-label="Registration categories">

    <a
        href="pending.php?tab=pending"
        class="tab <?= $tab === 'pending' ? 'active' : '' ?>"
        <?= $tab === 'pending' ? 'aria-current="page"' : '' ?>
    >

        <i class="fa-solid fa-user-clock"></i>

        Pending

        <span class="tab-count">

            <?= $pendingError ? '—' : $pendingCount ?>

        </span>

    </a>

    <a
        href="pending.php?tab=incomplete"
        class="tab <?= $tab === 'incomplete' ? 'active' : '' ?>"
        <?= $tab === 'incomplete' ? 'aria-current="page"' : '' ?>
    >

        <i class="fa-solid fa-mobile-screen-button"></i>

        Incomplete

        <span class="tab-count">

            <?= $incompleteError ? '—' : $incompleteCount ?>

        </span>

    </a>

</nav>

<!-- =================================================
     FLASH MESSAGE
================================================== -->

<?php if (is_array($flash)): ?>

    <?php

    $flashType = in_array(
        $flash['type'] ?? '',
        ['success', 'error', 'info'],
        true
    ) ? $flash['type'] : 'info';

    ?>

    <div
        class="flash <?= pjmcPendingEscape($flashType) ?>"
        role="status"
    >

        <i class="fa-solid <?= $flashType === 'success'
            ? 'fa-circle-check'
            : 'fa-circle-info' ?>"></i>

        <span>

            <?= pjmcPendingEscape(
                $flash['message'] ?? ''
            ) ?>

        </span>

    </div>

<?php endif; ?>

<!-- =================================================
     PENDING STUDENT TAB
================================================== -->

<?php if ($tab === 'pending'): ?>

<section class="table-card">

    <div class="card-heading">

        <div>

            <h2>Pending Students</h2>

            <p>Registrations awaiting approval</p>

        </div>

        <div class="search-box">

            <i class="fa-solid fa-magnifying-glass"></i>

            <input
                type="search"
                id="searchInput"
                placeholder="Search student or mobile"
                aria-label="Search pending students"
                autocomplete="off"
            >

        </div>

    </div>

    <?php if ($pendingError): ?>

        <div class="empty-state">

            <div class="empty-icon">

                <i class="fa-solid fa-circle-exclamation"></i>

            </div>

            <h3>Unable to load registrations</h3>

            <p>Please refresh and try again.</p>

        </div>

    <?php elseif ($pendingCount > 0): ?>

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>

                        <th>ID</th>

                        <th>Student</th>

                        <th>Father Name</th>

                        <th>Class</th>

                        <th>Mobile</th>

                        <th>Refer By</th>

                        <th>Action</th>

                    </tr>

                </thead>

                <tbody>

                <?php foreach ($students as $row): ?>

                    <tr data-search-item>

                        <td>

                            <span class="id-badge">

                                #<?= pjmcPendingEscape($row['id']) ?>

                            </span>

                        </td>

                        <td>

                            <span class="student-name">

                                <?= pjmcPendingEscape(
                                    $row['student_name']
                                ) ?>

                            </span>

                        </td>

                        <td>

                            <?= pjmcPendingEscape(
                                $row['father_name']
                            ) ?>

                        </td>

                        <td>

                            <span class="class-badge">

                                Class

                                <?= pjmcPendingEscape(
                                    $row['class']
                                ) ?>

                            </span>

                        </td>

                        <td>

                            <span class="mobile-number">

                                <i class="fa-solid fa-phone"></i>

                                <?= pjmcPendingEscape(
                                    $row['mobile']
                                ) ?>

                            </span>

                        </td>

                        <td>

                            <?php if (!empty($row['refer_by'])): ?>

                                <span
                                    class="refer-badge"
                                    title="<?= pjmcPendingEscape(
                                        $row['refer_by']
                                    ) ?>"
                                >

                                    <i class="fa-solid fa-user-plus"></i>

                                    <?= pjmcPendingEscape(
                                        $row['refer_by']
                                    ) ?>

                                </span>

                            <?php else: ?>

                                <span class="no-refer">—</span>

                            <?php endif; ?>

                        </td>

                        <td>

                            <div class="actions">

                                <!-- Existing approval endpoint -->

                                <a
                                    href="approve.php?id=<?= urlencode(
                                        (string) $row['id']
                                    ) ?>"
                                    class="action-btn approve-btn"
                                >

                                    <i class="fa-solid fa-check"></i>

                                    Approve

                                </a>

                                <!-- Existing rejection endpoint -->

                                <a
                                    href="reject.php?id=<?= urlencode(
                                        (string) $row['id']
                                    ) ?>"
                                    class="action-btn reject-btn"
                                    onclick="return confirm('Are you sure you want to reject this student?');"
                                >

                                    <i class="fa-solid fa-xmark"></i>

                                    Reject

                                </a>

                            </div>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

        <div
            id="searchEmpty"
            class="search-empty"
            hidden
        >

            No matching students found.

        </div>

    <?php else: ?>

        <div class="empty-state">

            <div class="empty-icon">

                <i class="fa-solid fa-user-check"></i>

            </div>

            <h3>No Pending Students</h3>

            <p>

                There are currently no registrations
                waiting for approval.

            </p>

        </div>

    <?php endif; ?>

</section>

<!-- =================================================
     INCOMPLETE REGISTRATION TAB
================================================== -->

<?php else: ?>

<section class="table-card">

    <div class="card-heading">

        <div>

            <h2>Incomplete Registrations</h2>

            <p>Mobile numbers submitted before registration completion</p>

        </div>

        <div class="search-box">

            <i class="fa-solid fa-magnifying-glass"></i>

            <input
                type="search"
                id="searchInput"
                placeholder="Search mobile number"
                aria-label="Search incomplete registrations"
                autocomplete="off"
            >

        </div>

    </div>

    <?php if ($incompleteError): ?>

        <div class="empty-state">

            <div class="empty-icon">

                <i class="fa-solid fa-circle-exclamation"></i>

            </div>

            <h3>Unable to load registrations</h3>

            <p>Please refresh and try again.</p>

        </div>

    <?php elseif ($incompleteCount > 0): ?>

        <div class="incomplete-grid">

        <?php foreach ($incomplete as $row): ?>

            <?php

            $mobile = (string) $row['mobile'];

            $validMobile = preg_match(
                '/\A[6-9][0-9]{9}\z/',
                $mobile
            ) === 1;

            $callUrl = 'tel:+91' . $mobile;

            $whatsappUrl =
                'https://wa.me/91' . $mobile;

            ?>

            <article
                class="incomplete-card"
                data-search-item
            >

                <div class="incomplete-top">

                    <div class="phone-icon">

                        <i class="fa-solid fa-mobile-screen-button"></i>

                    </div>

                    <div>

                        <div class="incomplete-mobile">

                            +91 <?= pjmcPendingEscape($mobile) ?>

                        </div>

                        <div class="incomplete-id">

                            #<?= pjmcPendingEscape($row['id']) ?>

                        </div>

                    </div>

                </div>

                <div class="registration-status">

                    <i class="fa-solid fa-clock"></i>

                    Incomplete · Unverified

                </div>

                <!-- LANGUAGE -->

                <div class="info-row">

                    <span>

                        <i class="fa-solid fa-language"></i>

                        Language

                    </span>

                    <span>

                        <?= pjmcPendingEscape(
                            pjmcPendingLanguage(
                                $row['language']
                            )
                        ) ?>

                    </span>

                </div>

                <!-- FIRST SUBMISSION -->

                <div class="info-row">

                    <span>

                        <i class="fa-regular fa-calendar"></i>

                        Submitted

                    </span>

                    <span>

                        <?= pjmcPendingEscape(
                            pjmcPendingDate(
                                $row['created_at']
                            )
                        ) ?>

                    </span>

                </div>

                <!-- LAST SUBMISSION -->

                <div class="info-row">

                    <span>

                        <i class="fa-regular fa-clock"></i>

                        Last submission

                    </span>

                    <span>

                        <?= pjmcPendingEscape(
                            pjmcPendingDate(
                                $row['updated_at']
                            )
                        ) ?>

                    </span>

                </div>

                <!-- ACTION BUTTONS -->

                <div class="card-actions">

                    <?php if ($validMobile): ?>

                        <a
                            href="<?= pjmcPendingEscape($callUrl) ?>"
                            class="action-btn call-btn"
                        >

                            <i class="fa-solid fa-phone"></i>

                            Call

                        </a>

                        <a
                            href="<?= pjmcPendingEscape($whatsappUrl) ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="action-btn whatsapp-btn"
                        >

                            <i class="fa-brands fa-whatsapp"></i>

                            WhatsApp

                        </a>

                    <?php else: ?>

                        <button
                            type="button"
                            class="action-btn call-btn"
                            disabled
                        >

                            <i class="fa-solid fa-phone"></i>

                            Call

                        </button>

                        <button
                            type="button"
                            class="action-btn whatsapp-btn"
                            disabled
                        >

                            <i class="fa-brands fa-whatsapp"></i>

                            WhatsApp

                        </button>

                    <?php endif; ?>

                    <!-- DELETE FORM -->

                    <form
                        method="POST"
                        action="pending.php?tab=incomplete"
                        class="delete-form"
                        data-mobile="<?= pjmcPendingEscape($mobile) ?>"
                    >

                        <input
                            type="hidden"
                            name="action"
                            value="delete_incomplete"
                        >

                        <input
                            type="hidden"
                            name="id"
                            value="<?= pjmcPendingEscape($row['id']) ?>"
                        >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= pjmcPendingEscape($csrf) ?>"
                        >

                        <button
                            type="submit"
                            class="action-btn delete-btn"
                        >

                            <i class="fa-solid fa-trash-can"></i>

                            Delete

                        </button>

                    </form>

                </div>

            </article>

        <?php endforeach; ?>

        </div>

        <div
            id="searchEmpty"
            class="search-empty"
            hidden
        >

            No matching registrations found.

        </div>

    <?php else: ?>

        <div class="empty-state">

            <div class="empty-icon">

                <i class="fa-solid fa-mobile-screen-button"></i>

            </div>

            <h3>No Incomplete Registrations</h3>

            <p>No incomplete registrations are available.</p>

        </div>

    <?php endif; ?>

</section>

<?php endif; ?>

</div>

<!-- =================================================
     PREMIUM DELETE CONFIRMATION
================================================== -->

<dialog
    id="deleteDialog"
    aria-labelledby="deleteTitle"
>

    <div class="delete-icon">

        <i class="fa-solid fa-trash-can"></i>

    </div>

    <h2 id="deleteTitle">

        Delete registration?

    </h2>

    <div
        class="dialog-mobile"
        id="deleteMobile"
    ></div>

    <p class="dialog-description">

        This incomplete registration will be permanently
        removed. Existing student accounts will not
        be affected.

    </p>

    <div class="dialog-actions">

        <button
            type="button"
            class="cancel-btn"
            id="cancelDelete"
            autofocus
        >

            Cancel

        </button>

        <button
            type="button"
            class="confirm-delete"
            id="confirmDelete"
        >

            <i class="fa-solid fa-trash-can"></i>

            Delete

        </button>

    </div>

</dialog>

<script>

'use strict';

/* =====================================================
   LOCAL SEARCH
===================================================== */

const searchInput =
    document.getElementById('searchInput');

const searchEmpty =
    document.getElementById('searchEmpty');

const searchItems = Array.from(
    document.querySelectorAll('[data-search-item]')
);

if (searchInput) {

    searchInput.addEventListener('input', function () {

        const query = this.value

            .trim()

            .toLowerCase();

        let visible = 0;

        searchItems.forEach(item => {

            const content =
                item.textContent.toLowerCase();

            const matched =
                content.includes(query);

            item.hidden = !matched;

            if (matched) {

                visible++;
            }
        });

        if (searchEmpty) {

            searchEmpty.hidden = visible !== 0;
        }
    });
}

/* =====================================================
   PREMIUM DELETE CONFIRMATION
===================================================== */

const deleteDialog =
    document.getElementById('deleteDialog');

const deleteMobile =
    document.getElementById('deleteMobile');

const cancelDelete =
    document.getElementById('cancelDelete');

const confirmDelete =
    document.getElementById('confirmDelete');

let selectedForm = null;

let deleting = false;

document.querySelectorAll('.delete-form')

    .forEach(form => {

        form.addEventListener('submit', function (event) {

            event.preventDefault();

            if (deleting) {

                return;
            }

            selectedForm = this;

            const mobile =
                this.dataset.mobile || '';

            deleteMobile.textContent =
                '+91 ' + mobile;

            if (
                typeof deleteDialog.showModal ===
                'function'
            ) {

                confirmDelete.disabled = false;

                if (!deleteDialog.open) {

                    deleteDialog.showModal();
                }

            } else {

                const confirmed = window.confirm(

                    'Delete incomplete registration for +91 ' +

                    mobile +

                    '?'

                );

                if (confirmed) {

                    deleting = true;

                    HTMLFormElement.prototype.submit.call(
                        selectedForm
                    );

                } else {

                    selectedForm = null;
                }
            }
        });
    });

cancelDelete.addEventListener('click', () => {

    selectedForm = null;

    deleteDialog.close();
});

confirmDelete.addEventListener('click', () => {

    if (!selectedForm || deleting) {

        return;
    }

    deleting = true;

    confirmDelete.disabled = true;

    confirmDelete.textContent = 'Deleting…';

    HTMLFormElement.prototype.submit.call(
        selectedForm
    );
});

deleteDialog.addEventListener('cancel', event => {

    if (deleting) {

        event.preventDefault();

        return;
    }

    selectedForm = null;
});

deleteDialog.addEventListener('close', () => {

    if (!deleting) {

        selectedForm = null;
    }
});

window.addEventListener('pageshow', () => {

    deleting = false;

    selectedForm = null;

    confirmDelete.disabled = false;

    confirmDelete.innerHTML =
        '<i class="fa-solid fa-trash-can"></i> Delete';

    if (deleteDialog.open) {

        deleteDialog.close();
    }
});

</script>

</body>

</html>
