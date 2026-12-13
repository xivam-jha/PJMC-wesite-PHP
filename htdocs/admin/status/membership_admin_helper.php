<?php
declare(strict_types=1);

/*
=========================================================
PJMC STATUS SYSTEM

Part 3D.3A
Admin Membership Integration

New Project: pjmc-status
Legacy Project: pjmc-live-chat

File:
admin/status/membership_admin_helper.php
=========================================================
*/

if (!defined('PJMC_STATUS_ADMIN_INTERNAL')) {
    http_response_code(403);
    exit;
}

/*
=========================================================
HTML ESCAPE
=========================================================
*/

function pjmcMemberAdminEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/*
=========================================================
ADMIN SESSION
=========================================================
*/

function pjmcMemberAdminRequireLogin(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (empty($_SESSION['admin_id'])) {
        header('Location: ../login.php');
        exit;
    }

    header('Cache-Control: no-store, private');

    header('X-Content-Type-Options: nosniff');

    header('X-Frame-Options: DENY');
}

/*
=========================================================
CONFIRMATION & CSRF PROTECTION
=========================================================
*/

function pjmcMemberAdminRequest(string $action): int
{
    if (!in_array($action, ['approve', 'reject'], true)) {

        http_response_code(400);

        exit('Invalid action.');
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? '';

    if (!in_array($method, ['GET', 'POST'], true)) {

        header('Allow: GET, POST');

        http_response_code(405);

        exit;
    }

    $source = $method === 'POST'
        ? $_POST
        : $_GET;

    $rawId = $source['id'] ?? null;

    $id = is_string($rawId) || is_int($rawId)

        ? filter_var(

            $rawId,

            FILTER_VALIDATE_INT,

            [
                'options' => [
                    'min_range' => 1,
                    'max_range' => 2147483647
                ]
            ]

        )

        : false;

    if ($id === false) {

        http_response_code(422);

        exit('Invalid Student ID.');
    }

    if (empty($_SESSION['pjmc_member_action_secret'])) {

        $_SESSION['pjmc_member_action_secret'] =
            bin2hex(random_bytes(32));
    }

    $csrf = hash_hmac(

        'sha256',

        $action . ':' . $id,

        $_SESSION['pjmc_member_action_secret']

    );

    /*
    =====================================================
    POST AUTHORIZATION
    =====================================================
    */

    if ($method === 'POST') {

        $submitted = $_POST['csrf_token'] ?? '';

        if (

            !is_string($submitted)

            || !hash_equals($csrf, $submitted)

        ) {

            http_response_code(403);

            exit('Invalid request. Please try again.');
        }

        unset($_SESSION['pjmc_member_action_secret']);

        return (int) $id;
    }

    /*
    =====================================================
    GET CONFIRMATION PAGE
    =====================================================
    */

    $title = $action === 'approve'

        ? 'Approve Student'

        : 'Reject Student';

    $buttonColor = $action === 'approve'

        ? '#28966f'

        : '#c95465';

    ?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>
    <?= pjmcMemberAdminEscape($title) ?> | PJMC
</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    min-height: 100vh;
    display: grid;
    place-items: center;
    padding: 20px;
    background: #e8edf5;
    color: #263550;
    font-family: "Segoe UI", Arial, sans-serif;
}

.panel {
    width: 100%;
    max-width: 410px;
    padding: 30px;
    background: #f2f5fb;
    border-radius: 26px;
    text-align: center;
    box-shadow:
        12px 12px 28px #c8d0df,
        -12px -12px 28px #ffffff;
}

h2 {
    margin: 0 0 12px;
}

p {
    color: #748197;
    font-size: 14px;
    margin-bottom: 25px;
}

.actions {
    display: flex;
    gap: 12px;
}

button, a {
    flex: 1;
    border: 0;
    border-radius: 14px;
    padding: 14px;
    font: inherit;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
}

a {
    background: #e4e9f2;
    color: #45536a;
}

button {
    background: <?= $buttonColor ?>;
    color: white;
}

button:disabled {
    opacity: .6;
}

</style>

</head>

<body>

<section class="panel">

    <h2>

        <?= pjmcMemberAdminEscape($title) ?>

    </h2>

    <p>

        Student ID: <?= (int) $id ?>

    </p>

    <form method="POST"
          action="<?= pjmcMemberAdminEscape($action) ?>.php">

        <input type="hidden"
               name="id"
               value="<?= (int) $id ?>">

        <input type="hidden"
               name="csrf_token"
               value="<?= pjmcMemberAdminEscape($csrf) ?>">

        <div class="actions">

            <a href="pending.php">

                Cancel

            </a>

            <button type="submit">

                <?= $action === 'approve'

                    ? 'Approve'

                    : 'Reject' ?>

            </button>

        </div>

    </form>

</section>

<script>

document.querySelector('form')
    .addEventListener('submit', function () {

        this.querySelector('button').disabled = true;

    });

</script>

</body>

</html>

    <?php

    exit;
}

/*
=========================================================
LOAD NEW STATUS MEMBERSHIP ENGINE
=========================================================
*/

function pjmcMemberAdminLoadV2(): void
{
    require_once dirname(__DIR__, 2)

        . '/private/status_membership_v2.php';

    $requiredFunctions = [

        'psm2LoadStudent',

        'psm2DesiredMembership',

        'psm2MembershipHash',

        'psm2LockRecord',

        'psm2CreateRecord',

        'psm2UpdateDesired',

        'psm2SyncMembership'

    ];

    foreach ($requiredFunctions as $function) {

        if (!function_exists($function)) {

            throw new RuntimeException(

                'Status membership engine unavailable.'

            );
        }
    }
}

/*
=========================================================
QUEUE NEW PROJECT MEMBERSHIP

Must run inside existing student update transaction.

No Firebase request.
=========================================================
*/

function pjmcMemberAdminQueueV2(

    PDO $conn,

    int $studentId

): array {

    if ($studentId <= 0) {

        throw new InvalidArgumentException(

            'Invalid student identity.'

        );
    }

    if (!$conn->inTransaction()) {

        throw new RuntimeException(

            'Membership queue requires an active transaction.'

        );
    }

    pjmcMemberAdminLoadV2();

    /*
    =====================================================
    LOCK CURRENT STUDENT
    =====================================================
    */

    $student = psm2LoadStudent(

        $conn,

        $studentId

    );

    /*
    =====================================================
    LOCK EXISTING MEMBERSHIP
    =====================================================
    */

    $record = psm2LockRecord(

        $conn,

        $studentId

    );

    /*
    =====================================================
    BUILD CURRENT MEMBERSHIP
    =====================================================
    */

    $desired = psm2DesiredMembership(

        $studentId,

        $student

    );

    $hash = psm2MembershipHash($desired);

    /*
    =====================================================
    FIRST MEMBERSHIP
    =====================================================
    */

    if ($record === null) {

        psm2CreateRecord(

            $conn,

            $studentId,

            $desired,

            $hash

        );

        return [

            'changed' => true,

            'state' => 'created',

            'is_active' => $desired['isActive'],

            'revision' => 1

        ];
    }

    /*
    =====================================================
    SMART CHANGE DETECTION
    =====================================================
    */

    $storedHash =

        (string) ($record['desired_hash'] ?? '');

    if (

        $storedHash !== ''

        && hash_equals($storedHash, $hash)

    ) {

        $synced =

            (int) $record['revision']

            ===

            (int) $record['applied_revision'];

        return [

            'changed' => false,

            'state' => $synced

                ? 'unchanged'

                : 'already_pending',

            'is_active' => $desired['isActive'],

            'revision' =>

                (int) $record['revision']

        ];
    }

    /*
    =====================================================
    MEMBERSHIP CHANGED

    Class / Active / Approval / Deleted account.
    =====================================================
    */

    psm2UpdateDesired(

        $conn,

        $studentId,

        $desired,

        $hash

    );

    return [

        'changed' => true,

        'state' => 'updated',

        'is_active' => $desired['isActive'],

        'revision' =>

            (int) $record['revision'] + 1

    ];
}

/*
=========================================================
LEGACY MEMBERSHIP QUEUE

Preserved temporarily for old Android app versions.
=========================================================
*/

function pjmcMemberAdminQueueLegacy(

    PDO $conn,

    int $studentId

): void {

    if (!$conn->inTransaction()) {

        throw new RuntimeException(

            'Legacy membership queue requires a transaction.'

        );
    }

    $stmt = $conn->prepare("

        INSERT INTO pjmc_status_membership_outbox

        (

            member_id,

            revision,

            applied_revision,

            queued_at

        )

        VALUES

        (

            ?,

            1,

            0,

            UTC_TIMESTAMP()

        )

        ON DUPLICATE KEY UPDATE

            revision = revision + 1,

            attempts = 0,

            last_error = NULL,

            next_retry_at = NULL,

            queued_at = UTC_TIMESTAMP()

    ");

    $stmt->execute([$studentId]);
}

/*
=========================================================
EXISTING COMMON MEMBERSHIP QUEUE

Existing function signature preserved.

Queues both projects during migration.
=========================================================
*/

function pjmcMemberAdminQueue(

    PDO $conn,

    int $studentId

): void {

    if (!$conn->inTransaction()) {

        throw new RuntimeException(

            'Membership queue requires an active transaction.'

        );
    }

    /*
    New project membership first.
    */

    pjmcMemberAdminQueueV2(

        $conn,

        $studentId

    );

    /*
    Legacy project remains functional.
    */

    pjmcMemberAdminQueueLegacy(

        $conn,

        $studentId

    );
}

/*
=========================================================
LAST MEMBERSHIP SYNC RESULT

Internal request-level diagnostics.
=========================================================
*/

function pjmcMemberAdminLastSync(

    ?array $result = null

): array {

    static $last = [

        'status' => null,

        'legacy' => null,

        'status_state' => 'not_started'

    ];

    if ($result !== null) {

        $last = $result;
    }

    return $last;
}

/*
=========================================================
IMMEDIATE NEW PROJECT SYNC

Must execute after MySQL commit.
=========================================================
*/

function pjmcMemberAdminSyncV2(

    PDO $conn,

    int $studentId

): array {

    if ($conn->inTransaction()) {

        throw new RuntimeException(

            'Status sync requires a committed transaction.'

        );
    }

    try {

        pjmcMemberAdminLoadV2();

        return psm2SyncMembership(

            $conn,

            $studentId

        );

    } catch (Throwable $error) {

        error_log(

            'PJMC Admin: New Status membership sync pending.'

        );

        return [

            'success' => false,

            'project' => 'pjmc-status',

            'state' => 'sync_failed'

        ];
    }
}

/*
=========================================================
LEGACY FIREBASE MEMBERSHIP SYNC

Do not modify Notification Firebase credentials.
=========================================================
*/

function pjmcMemberAdminSyncLegacy(

    PDO $conn,

    int $studentId

): bool {

    if ($conn->inTransaction()) {

        throw new RuntimeException(

            'Legacy sync requires a committed transaction.'

        );
    }

    try {

        if (!defined('PJMC_STATUS_INTERNAL')) {

            define('PJMC_STATUS_INTERNAL', true);
        }

        require_once dirname(__DIR__, 2)

            . '/firebase/status_membership.php';

        $result = pjmcStatusSyncMembership(

            $conn,

            $studentId,

            true

        );

        return

            ($result['success'] ?? false)

            === true;

    } catch (Throwable $error) {

        error_log(

            'PJMC Admin: Legacy membership sync pending.'

        );

        return false;
    }
}

/*
=========================================================
EXISTING COMMON MEMBERSHIP SYNC

Existing function signature preserved.
=========================================================
*/

function pjmcMemberAdminSync(

    PDO $conn,

    int $studentId

): bool {

    if ($conn->inTransaction()) {

        throw new RuntimeException(

            'Membership sync requires a committed transaction.'

        );
    }

    /*
    =====================================================
    NEW STATUS FIREBASE

    Independent of old Firebase failures.
    =====================================================
    */

    $statusResult = pjmcMemberAdminSyncV2(

        $conn,

        $studentId

    );

    $statusSynced =

        ($statusResult['success'] ?? false)

        === true;

    /*
    =====================================================
    LEGACY PROJECT

    Temporary compatibility during migration.
    =====================================================
    */

    $legacySynced = pjmcMemberAdminSyncLegacy(

        $conn,

        $studentId

    );

    /*
    =====================================================
    SAVE REQUEST RESULT
    =====================================================
    */

    pjmcMemberAdminLastSync([

        'status' => $statusSynced,

        'legacy' => $legacySynced,

        'status_state' =>

            $statusResult['state'] ?? 'unknown'

    ]);

    /*
    Both projects must confirm synchronization
    during the migration period.
    */

    return $statusSynced && $legacySynced;
}

/*
=========================================================
FINISH EXISTING ADMIN ACTION
=========================================================
*/

function pjmcMemberAdminFinish(

    bool $synced,

    string $redirect = 'pending.php'

): void {

    if ($synced) {

        header(

            'Location: ' . $redirect,

            true,

            303

        );

        exit;
    }

    $result = pjmcMemberAdminLastSync();

    $statusSynced = $result['status'] ?? null;

    $legacySynced = $result['legacy'] ?? null;

    /*
    MySQL update succeeded.

    Do not report success for unconfirmed
    Firebase synchronization.
    */

    ?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>Membership Sync Pending | PJMC</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    min-height: 100vh;
    display: grid;
    place-items: center;
    padding: 20px;
    background: #e8edf5;
    font-family: "Segoe UI", Arial, sans-serif;
}

section {
    width: 100%;
    max-width: 400px;
    padding: 28px;
    background: #f3f6fc;
    border-radius: 24px;
    box-shadow:
        10px 10px 25px #cbd3e0,
        -10px -10px 25px #ffffff;
    color: #283751;
}

h2 {
    color: #ae7930;
    margin-top: 0;
}

p {
    font-size: 14px;
    line-height: 1.6;
}

.sync-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    font-size: 13px;
    padding: 13px 0;
    border-bottom: 1px solid #e0e6ef;
}

.synced {
    color: #24956f;
    font-weight: 600;
}

.pending {
    color: #b78030;
    font-weight: 600;
}

a {
    display: block;
    margin-top: 12px;
    padding: 13px;
    background: #e3eafb;
    border-radius: 12px;
    color: #4862b6;
    text-align: center;
    text-decoration: none;
    font-weight: 600;
}

</style>

</head>

<body>

<section>

    <h2>Membership Sync Pending</h2>

    <p>

        Student data has been updated.

        Firebase synchronization is not fully confirmed.

    </p>

    <?php if ($statusSynced !== null): ?>

        <div class="sync-row">

            <span>Status</span>

            <span class="<?= $statusSynced

                ? 'synced'

                : 'pending' ?>">

                <?= $statusSynced

                    ? 'Synced'

                    : 'Pending' ?>

            </span>

        </div>

    <?php endif; ?>

    <?php if ($legacySynced !== null): ?>

        <div class="sync-row">

            <span>Legacy Status</span>

            <span class="<?= $legacySynced

                ? 'synced'

                : 'pending' ?>">

                <?= $legacySynced

                    ? 'Synced'

                    : 'Pending' ?>

            </span>

        </div>

    <?php endif; ?>

    <?php if ($statusSynced !== true): ?>

        <a href="../status/membership_sync.php">

            Open Membership Sync

        </a>

    <?php endif; ?>

    <?php if ($legacySynced === false): ?>

        <p>

            Legacy membership is still pending.

            Existing app access may not yet be updated.

        </p>

    <?php endif; ?>

    <a href="<?= pjmcMemberAdminEscape($redirect) ?>">

        Back

    </a>

</section>

</body>

</html>

    <?php

    exit;
}

/*
=========================================================
END OF PJMC ADMIN MEMBERSHIP INTEGRATION
=========================================================
*/
