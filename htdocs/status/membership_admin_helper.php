<?php

declare(strict_types=1);

/*
 * PJMC Status System
 * Admin Membership Integration
 */

if (!defined('PJMC_STATUS_ADMIN_INTERNAL')) {
    http_response_code(403);
    exit;
}


/* =====================================================
   HTML ESCAPE
   ===================================================== */

function pjmcMemberAdminEscape($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}


/* =====================================================
   ADMIN SESSION
   ===================================================== */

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


/* =====================================================
   CONFIRMATION & CSRF PROTECTION
   ===================================================== */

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

    $id = filter_var(

        $source['id'] ?? null,

        FILTER_VALIDATE_INT,

        [
            'options' => [
                'min_range' => 1,
                'max_range' => 2147483647
            ]
        ]

    );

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


    /* POST: verify authorized action. */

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

        return (int)$id;

    }


    /* GET: confirmation only, no database changes. */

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

        <title><?= pjmcMemberAdminEscape($title) ?> | PJMC</title>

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
                Student ID: <?= (int)$id ?>
            </p>

            <form method="POST"
                  action="<?= pjmcMemberAdminEscape($action) ?>.php">

                <input type="hidden"
                       name="id"
                       value="<?= (int)$id ?>">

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


/* =====================================================
   QUEUE MEMBERSHIP CHANGE

   Must execute inside the student update transaction.
   ===================================================== */

function pjmcMemberAdminQueue(
    PDO $conn,
    int $studentId
): void {

    if (!$conn->inTransaction()) {

        throw new RuntimeException(
            'Membership queue requires an active transaction.'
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


/* =====================================================
   IMMEDIATE FIREBASE SYNC

   Must execute after database commit.
   ===================================================== */

function pjmcMemberAdminSync(
    PDO $conn,
    int $studentId
): bool {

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

        return ($result['success'] ?? false) === true;

    } catch (Throwable $error) {

        error_log(
            'PJMC Admin: Membership sync unconfirmed.'
        );

        return false;

    }
}


/* =====================================================
   FINISH ADMIN ACTION
   ===================================================== */

function pjmcMemberAdminFinish(
    bool $synced,
    string $redirect = 'pending.php'
): void {

    if ($synced) {

        header('Location: ' . $redirect, true, 303);

        exit;

    }

    /*
     * Student update succeeded in MySQL,
     * but Firebase confirmation is pending.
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

            body {
                margin: 0;
                min-height: 100vh;
                display: grid;
                place-items: center;
                padding: 20px;
                background: #e8edf5;
                font-family: "Segoe UI", Arial, sans-serif;
                box-sizing: border-box;
            }

            section {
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
            }

            p {
                font-size: 14px;
                line-height: 1.6;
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
                Firebase synchronization is not confirmed.
                Please retry from Membership Sync.
            </p>

            <a href="../status/membership_sync.php">
                Open Membership Sync
            </a>

            <a href="<?= pjmcMemberAdminEscape($redirect) ?>">
                Back
            </a>

        </section>

    </body>
    </html>

    <?php

    exit;
}