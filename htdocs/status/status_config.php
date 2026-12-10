<?php

declare(strict_types=1);

/*
 * PJMC Native Status System
 * Part 18D.3B
 * Global Status Configuration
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
header('X-Frame-Options: DENY');

require_once __DIR__ . '/../../config.php';

require_once __DIR__
    . '/../notifications/firebase_notification.php';

$conn->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);


/* =====================================================
   CONFIGURATION CONSTANTS
   ===================================================== */

const PJMC_SC_DOCUMENT =
    'projects/pjmc-live-chat'
    . '/databases/(default)/documents'
    . '/pjmc_status_config/global';

const PJMC_SC_MIN_DURATION = 3;

const PJMC_SC_MAX_DURATION = 120;


/* =====================================================
   SECURITY TOKEN
   ===================================================== */

if (empty($_SESSION['pjmc_status_config_csrf'])) {

    $_SESSION['pjmc_status_config_csrf'] =
        bin2hex(random_bytes(32));

}

$csrf = $_SESSION['pjmc_status_config_csrf'];


/* =====================================================
   HTML ESCAPE
   ===================================================== */

function pjscEscape($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}


/* =====================================================
   LOAD MYSQL CONFIGURATION
   ===================================================== */

function pjscLoad(
    PDO $conn,
    bool $lock = false
): array {

    $sql = "
        SELECT
            id,
            is_enabled,
            default_text_duration,
            default_photo_duration,
            revision,
            updated_at
        FROM pjmc_status_config
        WHERE id = 1
        LIMIT 1
    ";

    if ($lock) {
        $sql .= ' FOR UPDATE';
    }

    $stmt = $conn->query($sql);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    if (!is_array($row)) {

        throw new RuntimeException(
            'Global status configuration is missing.'
        );

    }

    return $row;
}


/* =====================================================
   FIRESTORE CONFIGURATION PAYLOAD
   ===================================================== */

function pjscPayload(array $row): array
{
    return [

        'isEnabled' =>
            (int)$row['is_enabled'] === 1,

        'defaultTextDuration' =>
            (int)$row['default_text_duration'],

        'defaultPhotoDuration' =>
            (int)$row['default_photo_duration'],

        'revision' =>
            (int)$row['revision'],

        'schemaVersion' => 1

    ];
}


/* =====================================================
   BUILD FIRESTORE FIELDS
   ===================================================== */

function pjscFirestoreFields(array $row): array
{
    $data = pjscPayload($row);

    return [

        'isEnabled' => [
            'booleanValue' =>
                $data['isEnabled']
        ],

        'defaultTextDuration' => [
            'integerValue' =>
                (string)$data['defaultTextDuration']
        ],

        'defaultPhotoDuration' => [
            'integerValue' =>
                (string)$data['defaultPhotoDuration']
        ],

        'revision' => [
            'integerValue' =>
                (string)$data['revision']
        ],

        'schemaVersion' => [
            'integerValue' => '1'
        ]

    ];
}


/* =====================================================
   LOAD SYNC QUEUE RECORD
   ===================================================== */

function pjscQueueRecord(
    PDO $conn,
    bool $lock = false
): ?array {

    $sql = "
        SELECT
            id,
            revision,
            applied_revision,
            sync_state,
            attempts,
            last_error,
            synced_at
        FROM pjmc_status_sync_queue
        WHERE entity_type = 'config'
        AND entity_key = 'global'
        LIMIT 1
    ";

    if ($lock) {
        $sql .= ' FOR UPDATE';
    }

    $stmt = $conn->query($sql);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    return is_array($row)
        ? $row
        : null;
}


/* =====================================================
   ENSURE CONFIGURATION SYNC QUEUE

   Called inside a database transaction.
   Configuration row must already be locked.
   ===================================================== */

function pjscEnsureQueue(
    PDO $conn,
    array $config
): array {

    if (!$conn->inTransaction()) {

        throw new RuntimeException(
            'Configuration transaction required.'
        );

    }

    $revision = (int)$config['revision'];

    $payload = json_encode(
        pjscPayload($config),
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_THROW_ON_ERROR
    );

    $queue = pjscQueueRecord($conn, true);

    if ($queue === null) {

        $stmt = $conn->prepare("
            INSERT INTO pjmc_status_sync_queue
            (
                entity_type,
                entity_key,
                operation,
                revision,
                applied_revision,
                sync_state,
                payload,
                attempts,
                created_at,
                updated_at
            )
            VALUES
            (
                'config',
                'global',
                'upsert',
                ?,
                0,
                'pending',
                ?,
                0,
                UTC_TIMESTAMP(),
                UTC_TIMESTAMP()
            )
        ");

        $stmt->execute([
            $revision,
            $payload
        ]);

    } else {

        $queueRevision = (int)$queue['revision'];

        if ($queueRevision > $revision) {

            throw new RuntimeException(
                'Configuration queue revision is newer.'
            );

        }

        if ($queueRevision < $revision) {

            $stmt = $conn->prepare("
                UPDATE pjmc_status_sync_queue
                SET
                    operation = 'upsert',
                    revision = ?,
                    payload = ?,
                    sync_state = 'pending',
                    attempts = 0,
                    last_error = NULL,
                    next_retry_at = NULL,
                    locked_at = NULL,
                    lock_token = NULL,
                    updated_at = UTC_TIMESTAMP()
                WHERE id = ?
            ");

            $stmt->execute([
                $revision,
                $payload,
                (int)$queue['id']
            ]);

        }

    }

    $queue = pjscQueueRecord($conn, true);

    if ($queue === null) {

        throw new RuntimeException(
            'Configuration queue unavailable.'
        );

    }

    return $queue;
}


/* =====================================================
   SAVE CONFIGURATION
   ===================================================== */

function pjscSave(
    PDO $conn,
    bool $enabled,
    int $textDuration,
    int $photoDuration,
    int $expectedRevision,
    int $adminId
): void {

    try {

        $conn->beginTransaction();

        $current = pjscLoad($conn, true);

        $revision = (int)$current['revision'];

        if ($revision !== $expectedRevision) {

            throw new DomainException(
                'Settings have changed. Refresh and try again.'
            );

        }

        $changed =

            (int)$current['is_enabled']
                !== (int)$enabled

            || (int)$current['default_text_duration']
                !== $textDuration

            || (int)$current['default_photo_duration']
                !== $photoDuration;

        if ($changed) {

            $stmt = $conn->prepare("
                UPDATE pjmc_status_config
                SET
                    is_enabled = ?,
                    default_text_duration = ?,
                    default_photo_duration = ?,
                    revision = revision + 1,
                    updated_by = ?,
                    updated_at = UTC_TIMESTAMP()
                WHERE id = 1
                AND revision = ?
            ");

            $stmt->execute([

                (int)$enabled,

                $textDuration,

                $photoDuration,

                $adminId,

                $revision

            ]);

            if ($stmt->rowCount() !== 1) {

                throw new RuntimeException(
                    'Configuration revision changed.'
                );

            }

        }

        $latest = pjscLoad($conn, true);

        pjscEnsureQueue($conn, $latest);

        $conn->commit();

    } catch (Throwable $error) {

        if ($conn->inTransaction()) {

            $conn->rollBack();

        }

        throw $error;

    }
}


/* =====================================================
   READ EXISTING FIRESTORE CONFIGURATION
   ===================================================== */

function pjscReadRemote(): ?array
{
    $response = pjmcFsRequest(

        'POST',

        ':batchGet',

        [
            'documents' => [
                PJMC_SC_DOCUMENT
            ]
        ]

    );

    foreach ($response as $entry) {

        if (!is_array($entry)) {
            continue;
        }

        if (
            isset($entry['found']['name'])
            && $entry['found']['name']
                === PJMC_SC_DOCUMENT
        ) {

            if (empty($entry['found']['updateTime'])) {

                throw new RuntimeException(
                    'Remote configuration update time missing.'
                );

            }

            return $entry['found'];

        }

        if (
            isset($entry['missing'])
            && $entry['missing']
                === PJMC_SC_DOCUMENT
        ) {

            return null;

        }

    }

    throw new RuntimeException(
        'Incomplete configuration lookup.'
    );
}


/* =====================================================
   WRITE FIRESTORE CONFIGURATION
   ===================================================== */

function pjscWriteRemote(array $config): void
{
    $revision = (int)$config['revision'];

    $remote = pjscReadRemote();

    if ($remote !== null) {

        $remoteRevision = (int)(
            $remote['fields']['revision']['integerValue']
            ?? 0
        );

        if ($remoteRevision > $revision) {

            throw new RuntimeException(
                'Remote configuration revision is newer.'
            );

        }

    }

    $write = [

        'update' => [

            'name' => PJMC_SC_DOCUMENT,

            'fields' =>
                pjscFirestoreFields($config)

        ],

        'updateTransforms' => [

            [

                'fieldPath' => 'updatedAt',

                'setToServerValue' => 'REQUEST_TIME'

            ]

        ]

    ];

    /*
     * Protect against concurrent remote writes.
     */

    if ($remote === null) {

        $write['currentDocument'] = [
            'exists' => false
        ];

    } else {

        $write['currentDocument'] = [
            'updateTime' =>
                $remote['updateTime']
        ];

    }

    $response = pjmcFsCommit([$write]);

    if (

        !isset($response['writeResults'])

        || !is_array($response['writeResults'])

        || count($response['writeResults']) !== 1

    ) {

        throw new RuntimeException(
            'Configuration sync not confirmed.'
        );

    }
}


/* =====================================================
   CONFIGURATION SYNC ENGINE
   ===================================================== */

function pjscSync(PDO $conn): bool
{
    try {

        $conn->beginTransaction();

        /*
         * Lock order:
         * Configuration first, queue second.
         */

        $config = pjscLoad($conn, true);

        $queue = pjscEnsureQueue($conn, $config);

        $revision = (int)$config['revision'];

        $queueId = (int)$queue['id'];

        if (

            (int)$queue['applied_revision']
                === $revision

            && $queue['sync_state'] === 'synced'

        ) {

            $conn->commit();

            return true;

        }

        try {

            pjscWriteRemote($config);

        } catch (Throwable $error) {

            $failed = $conn->prepare("
                UPDATE pjmc_status_sync_queue
                SET
                    sync_state = 'failed',
                    attempts = attempts + 1,
                    last_error = ?,
                    next_retry_at = DATE_ADD(
                        UTC_TIMESTAMP(),
                        INTERVAL 1 MINUTE
                    ),
                    locked_at = NULL,
                    lock_token = NULL,
                    updated_at = UTC_TIMESTAMP()
                WHERE id = ?
                AND revision = ?
            ");

            $failed->execute([

                'Configuration sync unconfirmed.',

                $queueId,

                $revision

            ]);

            $conn->commit();

            error_log(
                'PJMC Status: Configuration sync failed.'
            );

            return false;

        }


        /* Mark only the confirmed revision as synced. */

        $done = $conn->prepare("
            UPDATE pjmc_status_sync_queue
            SET
                applied_revision = ?,
                sync_state = 'synced',
                attempts = 0,
                last_error = NULL,
                next_retry_at = NULL,
                locked_at = NULL,
                lock_token = NULL,
                synced_at = UTC_TIMESTAMP(),
                updated_at = UTC_TIMESTAMP()
            WHERE id = ?
            AND revision = ?
        ");

        $done->execute([

            $revision,

            $queueId,

            $revision

        ]);

        $conn->commit();

        return true;

    } catch (Throwable $error) {

        if ($conn->inTransaction()) {

            $conn->rollBack();

        }

        error_log(
            'PJMC Status: Configuration synchronization unconfirmed.'
        );

        return false;

    }
}


/* =====================================================
   FLASH MESSAGE
   ===================================================== */

function pjscFinish(
    string $message,
    string $type = 'success'
): void {

    $_SESSION['pjmc_sc_message'] = [
        'message' => $message,
        'type' => $type
    ];

    header(
        'Location: status_config.php',
        true,
        303
    );

    exit;
}


/* =====================================================
   VALIDATE DURATION
   ===================================================== */

function pjscDuration($value): int
{
    $duration = filter_var(

        $value,

        FILTER_VALIDATE_INT,

        [

            'options' => [

                'min_range' =>
                    PJMC_SC_MIN_DURATION,

                'max_range' =>
                    PJMC_SC_MAX_DURATION

            ]

        ]

    );

    if ($duration === false) {

        throw new DomainException(
            'Duration must be between 3 and 120 seconds.'
        );

    }

    return (int)$duration;
}


/* =====================================================
   POST REQUEST HANDLER
   ===================================================== */

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {

    $submitted = $_POST['csrf_token'] ?? '';

    if (

        !is_string($submitted)

        || !hash_equals($csrf, $submitted)

    ) {

        http_response_code(403);

        exit('Invalid request. Refresh the page.');

    }

    $action = $_POST['action'] ?? '';

    try {

        if ($action === 'save') {

            $enabled =

                ($_POST['is_enabled'] ?? '') === '1';

            $textDuration = pjscDuration(
                $_POST['text_duration'] ?? null
            );

            $photoDuration = pjscDuration(
                $_POST['photo_duration'] ?? null
            );

            $expectedRevision = filter_var(

                $_POST['revision'] ?? null,

                FILTER_VALIDATE_INT,

                [
                    'options' => [
                        'min_range' => 1
                    ]
                ]

            );

            if ($expectedRevision === false) {

                throw new DomainException(
                    'Invalid configuration revision.'
                );

            }

            pjscSave(

                $conn,

                $enabled,

                $textDuration,

                $photoDuration,

                (int)$expectedRevision,

                (int)$_SESSION['admin_id']

            );

            $synced = pjscSync($conn);

            if ($synced) {

                pjscFinish(
                    'Settings saved and synchronized.'
                );

            }

            pjscFinish(

                'Settings saved. Firebase sync pending.',

                'warning'

            );

        }


        /* Manual initial sync or retry. */

        if ($action === 'sync') {

            $synced = pjscSync($conn);

            pjscFinish(

                $synced

                    ? 'Configuration synchronized.'

                    : 'Synchronization failed. Please retry.',

                $synced

                    ? 'success'

                    : 'warning'

            );

        }

        http_response_code(400);

        exit('Invalid action.');

    } catch (DomainException $error) {

        pjscFinish(
            $error->getMessage(),
            'warning'
        );

    } catch (Throwable $error) {

        error_log(
            'PJMC Status: Configuration request failed.'
        );

        pjscFinish(
            'Unable to save settings.',
            'error'
        );

    }

}

if ($method !== 'GET') {

    header('Allow: GET, POST');

    http_response_code(405);

    exit;

}


/* =====================================================
   LOAD PAGE DATA
   ===================================================== */

$config = null;

$queue = null;

$loadError = false;

try {

    $config = pjscLoad($conn);

    $queue = pjscQueueRecord($conn);

} catch (Throwable $error) {

    $loadError = true;

}

$flash = $_SESSION['pjmc_sc_message'] ?? null;

unset($_SESSION['pjmc_sc_message']);

$enabled =

    $config !== null

    && (int)$config['is_enabled'] === 1;

$isSynced =

    $config !== null

    && $queue !== null

    && (int)$queue['applied_revision']
        === (int)$config['revision']

    && $queue['sync_state'] === 'synced';

$syncLabel = 'Not synchronized';

$syncClass = 'pending';

if ($isSynced) {

    $syncLabel = 'Synchronized';

    $syncClass = 'synced';

} elseif (
    $queue !== null
    && $queue['sync_state'] === 'failed'
) {

    $syncLabel = 'Sync failed';

    $syncClass = 'failed';

} elseif ($queue !== null) {

    $syncLabel = 'Sync pending';

}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>Status Settings | PJMC</title>

<link rel="stylesheet"
      href="../assets/css/admin.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

/* =====================================================
   PJMC STATUS CONFIGURATION UI
   ===================================================== */

.sc-page {

    --sc-surface: #f2f5fb;
    --sc-background: #eaf0f7;
    --sc-blue: #5673d5;
    --sc-ink: #27354c;
    --sc-muted: #78859b;
    --sc-green: #278b68;
    --sc-orange: #b17c30;
    --sc-red: #bf5366;

    max-width: 950px;

    margin: 22px auto;

    padding: 20px;

    color: var(--sc-ink);

    font-family: "Segoe UI", Arial, sans-serif;

    box-sizing: border-box;

}

.sc-page * {

    box-sizing: border-box;

}

.sc-shell {

    background: var(--sc-background);

    border-radius: 28px;

    padding: 24px;

}

.sc-header,
.sc-panel {

    border-radius: 22px;

    background: var(--sc-surface);

    border: 1px solid #ffffff;

    box-shadow:
        7px 7px 18px #cdd6e480,
        -7px -7px 18px #ffffff;

    padding: 22px;

}

.sc-header {

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 15px;

    flex-wrap: wrap;

}

.sc-heading {

    display: flex;

    align-items: center;

    gap: 15px;

}

.sc-heading-icon {

    width: 58px;

    height: 58px;

    border-radius: 19px;

    background: #e4ebfb;

    color: var(--sc-blue);

    display: grid;

    place-items: center;

    font-size: 24px;

}

.sc-heading h1 {

    margin: 0;

    font-size: 23px;

}

.sc-heading p {

    margin: 5px 0 0;

    color: var(--sc-muted);

    font-size: 12px;

}

.sc-back {

    color: var(--sc-blue);

    font-size: 13px;

    text-decoration: none;

    font-weight: 600;

}

.sc-panel {

    margin-top: 20px;

}

.sc-setting {

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 15px;

    padding: 20px 0;

    border-bottom: 1px solid #dde4ef;

}

.sc-setting:first-child {

    padding-top: 5px;

}

.sc-setting:last-of-type {

    border-bottom: 0;

}

.sc-label {

    display: flex;

    gap: 13px;

    align-items: center;

}

.sc-label-icon {

    width: 42px;

    height: 42px;

    display: grid;

    place-items: center;

    background: #e8edf7;

    border-radius: 13px;

    color: var(--sc-blue);

}

.sc-label strong {

    font-size: 14px;

}

.sc-value {

    display: flex;

    gap: 7px;

    align-items: center;

}

.sc-value input {

    width: 80px;

    padding: 10px;

    text-align: center;

    border: 1px solid #d5deed;

    border-radius: 11px;

    background: #eaf0f8;

    color: var(--sc-ink);

    font: inherit;

    box-shadow:
        inset 2px 2px 5px #d1d9e680,
        inset -2px -2px 5px #ffffff;

}

.sc-value span {

    color: var(--sc-muted);

    font-size: 12px;

}


/* =====================================================
   ACCESSIBLE SWITCH
   ===================================================== */

.sc-switch {

    display: inline-block;

    position: relative;

    width: 50px;

    height: 28px;

    flex-shrink: 0;

}

.sc-switch input {

    position: absolute;

    opacity: 0;

    width: 100%;

    height: 100%;

    margin: 0;

    cursor: pointer;

    z-index: 2;

}

.sc-track {

    position: absolute;

    inset: 0;

    background: #aab4c4;

    border-radius: 30px;

    transition: background .2s ease;

}

.sc-track::after {

    content: "";

    position: absolute;

    width: 22px;

    height: 22px;

    top: 3px;

    left: 3px;

    border-radius: 50%;

    background: white;

    box-shadow: 0 2px 5px #00000020;

    transition: transform .2s ease;

}

.sc-switch input:checked + .sc-track {

    background: var(--sc-blue);

}

.sc-switch input:checked + .sc-track::after {

    transform: translateX(22px);

}

.sc-switch input:focus-visible + .sc-track {

    outline: 2px solid var(--sc-blue);

    outline-offset: 4px;

}


/* =====================================================
   BUTTONS
   ===================================================== */

.sc-button {

    display: inline-flex;

    align-items: center;

    justify-content: center;

    gap: 8px;

    border: 0;

    border-radius: 12px;

    padding: 13px 18px;

    color: var(--sc-ink);

    background: #e5ebf6;

    font-family: inherit;

    font-weight: 600;

    cursor: pointer;

}

.sc-primary {

    background: var(--sc-blue);

    color: #ffffff;

}

.sc-button:disabled {

    opacity: .5;

    cursor: not-allowed;

}

.sc-actions {

    display: flex;

    justify-content: flex-end;

    margin-top: 22px;

}


/* =====================================================
   SYNC PANEL
   ===================================================== */

.sc-sync-heading {

    display: flex;

    justify-content: space-between;

    align-items: center;

    flex-wrap: wrap;

    gap: 12px;

}

.sc-sync-heading strong {

    font-size: 15px;

}

.sc-sync-state {

    font-size: 12px;

    padding: 7px 10px;

    border-radius: 9px;

    font-weight: 600;

    background: #f4e8d3;

    color: var(--sc-orange);

}

.sc-sync-state.synced {

    background: #e0f1e9;

    color: var(--sc-green);

}

.sc-sync-state.failed {

    background: #f7e4e8;

    color: var(--sc-red);

}

.sc-sync-details {

    margin: 18px 0;

    font-size: 13px;

    line-height: 1.8;

    color: var(--sc-muted);

}

.sc-message {

    padding: 15px;

    margin-top: 16px;

    border-radius: 12px;

    background: #e0f1e9;

    color: var(--sc-green);

    font-size: 13px;

    line-height: 1.6;

}

.sc-message.warning {

    background: #f8eedb;

    color: var(--sc-orange);

}

.sc-message.error {

    background: #f8e3e7;

    color: var(--sc-red);

}

.sc-footer {

    font-size: 12px;

    color: var(--sc-muted);

    text-align: center;

    margin-top: 22px;

}

@media(max-width: 600px) {

    .sc-page {

        padding: 8px;

        margin: 8px auto;

    }

    .sc-shell {

        padding: 12px;

        border-radius: 20px;

    }

    .sc-header,
    .sc-panel {

        padding: 16px;

        border-radius: 17px;

    }

    .sc-heading h1 {

        font-size: 19px;

    }

    .sc-label-icon {

        width: 36px;

        height: 36px;

    }

    .sc-value input {

        width: 65px;

    }

    .sc-label strong {

        font-size: 13px;

    }

}

@media(prefers-reduced-motion: reduce) {

    .sc-page * {

        transition: none !important;

    }

}

</style>

</head>

<body>

<?php include __DIR__ . '/../includes/sidebar.php'; ?>

<div class="main-content">

<?php include __DIR__ . '/../includes/topbar.php'; ?>

<main class="sc-page">

<div class="sc-shell">

    <header class="sc-header">

        <div class="sc-heading">

            <div class="sc-heading-icon">

                <i class="fa-solid fa-sliders"></i>

            </div>

            <div>

                <h1>Status Settings</h1>

                <p>PJMC Status System</p>

            </div>

        </div>

        <a href="../dashboard.php"
           class="sc-back">

            <i class="fa-solid fa-arrow-left"></i>

            Dashboard

        </a>

    </header>


    <?php if (is_array($flash)): ?>

        <div class="sc-message <?= pjscEscape(
            $flash['type'] ?? ''
        ) ?>"
             role="status">

            <?= pjscEscape(
                $flash['message'] ?? ''
            ) ?>

        </div>

    <?php endif; ?>


    <?php if ($loadError): ?>

        <div class="sc-message error">

            Unable to load status configuration.
            Verify the database tables.

        </div>

    <?php else: ?>


    <!-- GLOBAL STATUS SETTINGS -->

    <section class="sc-panel">

        <form method="POST"
              action="status_config.php"
              class="sc-form">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= pjscEscape($csrf) ?>">

            <input type="hidden"
                   name="action"
                   value="save">

            <input type="hidden"
                   name="revision"
                   value="<?= (int)$config['revision'] ?>">


            <!-- STATUS SYSTEM -->

            <div class="sc-setting">

                <div class="sc-label">

                    <div class="sc-label-icon">

                        <i class="fa-solid fa-layer-group"></i>

                    </div>

                    <strong>Status System</strong>

                </div>

                <label class="sc-switch">

                    <input type="checkbox"
                           name="is_enabled"
                           value="1"
                           aria-label="Enable status system"
                           <?= $enabled ? 'checked' : '' ?>>

                    <span class="sc-track"></span>

                </label>

            </div>


            <!-- TEXT DURATION -->

            <div class="sc-setting">

                <label class="sc-label"
                       for="text_duration">

                    <span class="sc-label-icon">

                        <i class="fa-solid fa-font"></i>

                    </span>

                    <strong>Text Duration</strong>

                </label>

                <div class="sc-value">

                    <input type="number"
                           id="text_duration"
                           name="text_duration"
                           min="3"
                           max="120"
                           step="1"
                           value="<?= (int)$config[
                               'default_text_duration'
                           ] ?>"
                           required>

                    <span>sec</span>

                </div>

            </div>


            <!-- PHOTO DURATION -->

            <div class="sc-setting">

                <label class="sc-label"
                       for="photo_duration">

                    <span class="sc-label-icon">

                        <i class="fa-regular fa-image"></i>

                    </span>

                    <strong>Photo Duration</strong>

                </label>

                <div class="sc-value">

                    <input type="number"
                           id="photo_duration"
                           name="photo_duration"
                           min="3"
                           max="120"
                           step="1"
                           value="<?= (int)$config[
                               'default_photo_duration'
                           ] ?>"
                           required>

                    <span>sec</span>

                </div>

            </div>


            <!-- SAVE SETTINGS -->

            <div class="sc-actions">

                <button type="submit"
                        class="sc-button sc-primary">

                    <i class="fa-solid fa-check"></i>

                    Save Changes

                </button>

            </div>

        </form>

    </section>


    <!-- FIREBASE CONFIGURATION SYNC -->

    <section class="sc-panel">

        <div class="sc-sync-heading">

            <strong>

                <i class="fa-solid fa-cloud"></i>

                Firebase Sync

            </strong>

            <span class="sc-sync-state <?= pjscEscape(
                $syncClass
            ) ?>">

                <?= pjscEscape($syncLabel) ?>

            </span>

        </div>

        <div class="sc-sync-details">

            Configuration Revision:

            <?= (int)$config['revision'] ?>

            <br>

            Applied Revision:

            <?= (int)(
                $queue['applied_revision'] ?? 0
            ) ?>

            <?php if (!empty($queue['synced_at'])): ?>

                <br>

                <?php

                $syncDate = DateTimeImmutable::createFromFormat(

                    'Y-m-d H:i:s',

                    (string)$queue['synced_at'],

                    new DateTimeZone('UTC')

                );

                ?>

                Last Sync:

                <?= $syncDate

                    ? pjscEscape(

                        $syncDate

                            ->setTimezone(
                                new DateTimeZone(
                                    'Asia/Kolkata'
                                )
                            )

                            ->format('d M Y, h:i A')

                    )

                    : '—'

                ?>

            <?php endif; ?>

        </div>

        <?php if (!$isSynced): ?>

            <form method="POST"
                  action="status_config.php"
                  class="sc-form">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= pjscEscape($csrf) ?>">

                <input type="hidden"
                       name="action"
                       value="sync">

                <button type="submit"
                        class="sc-button">

                    <i class="fa-solid fa-rotate"></i>

                    <?= $queue === null

                        ? 'Sync Configuration'

                        : 'Retry Sync'

                    ?>

                </button>

            </form>

        <?php endif; ?>

    </section>

    <?php endif; ?>


    <footer class="sc-footer">

        PJMC · Status Settings

    </footer>

</div>

</main>

</div>


<script>

document.querySelectorAll('.sc-form').forEach(form => {

    form.addEventListener('submit', () => {

        form.querySelectorAll(
            'button[type="submit"]'
        ).forEach(button => {

            button.disabled = true;

            button.textContent = 'Saving...';

        });

    });

});

</script>

</body>

</html>