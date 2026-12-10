<?php

declare(strict_types=1);

/*
 * PJMC Native Status System
 * Part 18F.3 — Cover retention and cleanup
 * Status Circle Manager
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

if (!defined('PJMC_STATUS_MEDIA_INTERNAL')) {
    define('PJMC_STATUS_MEDIA_INTERNAL', true);
}
require_once __DIR__ . '/status_cover_media.php';

$conn->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);


/* =====================================================
   CONSTANTS
   ===================================================== */

const PSG_DOCUMENT_ROOT =
    'projects/pjmc-live-chat'
    . '/databases/(default)/documents'
    . '/pjmc_status_groups/';


/* =====================================================
   CSRF PROTECTION
   ===================================================== */

if (empty($_SESSION['pjmc_status_groups_csrf'])) {

    $_SESSION['pjmc_status_groups_csrf'] =
        bin2hex(random_bytes(32));

}

$csrf = $_SESSION['pjmc_status_groups_csrf'];


/* =====================================================
   HTML ESCAPE
   ===================================================== */

function psgEscape($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}


/* =====================================================
   POSITIVE ID
   ===================================================== */

function psgId($value): int
{
    $id = filter_var(

        $value,

        FILTER_VALIDATE_INT,

        [
            'options' => [
                'min_range' => 1
            ]
        ]

    );

    if ($id === false) {

        throw new DomainException(
            'Invalid circle identity.'
        );

    }

    return (int)$id;
}


/* =====================================================
   CIRCLE NAME
   ===================================================== */

function psgName($value): string
{
    if (!is_string($value)) {

        throw new DomainException(
            'Invalid circle name.'
        );

    }

    $name = trim($value);

    $count = preg_match_all(
        '/./us',
        $name,
        $matches
    );

    if (
        $count === false
        || $count < 1
        || $count > 100
        || preg_match('/[\x00-\x1F\x7F]/u', $name)
    ) {

        throw new DomainException(
            'Circle name must contain 1 to 100 characters.'
        );

    }

    return $name;
}


/* =====================================================
   COVER IMAGE URL
   ===================================================== */

function psgCoverUrl($value): ?string
{
    if (!is_string($value)) {

        throw new DomainException(
            'Invalid cover image.'
        );

    }

    $url = trim($value);

    if ($url === '') {
        return null;
    }

    $parts = parse_url($url);

    if (

        strlen($url) > 2048

        || filter_var(
            $url,
            FILTER_VALIDATE_URL
        ) === false

        || !is_array($parts)

        || strtolower(
            (string)($parts['scheme'] ?? '')
        ) !== 'https'

        || empty($parts['host'])

        || isset($parts['user'])

        || isset($parts['pass'])

    ) {

        throw new DomainException(
            'Enter a valid HTTPS image URL.'
        );

    }

    return $url;
}


/* =====================================================
   SORT ORDER
   ===================================================== */

function psgOrder($value): int
{
    $order = filter_var(

        $value,

        FILTER_VALIDATE_INT,

        [
            'options' => [

                'min_range' => 0,

                'max_range' => 1000000

            ]
        ]

    );

    if ($order === false) {

        throw new DomainException(
            'Invalid circle order.'
        );

    }

    return (int)$order;
}


/* =====================================================
   LOAD CIRCLE
   ===================================================== */

function psgLoad(
    PDO $conn,
    int $id,
    bool $lock = false
): array {

    $sql = "
        SELECT *
        FROM pjmc_status_groups
        WHERE id = ?
        LIMIT 1
    ";

    if ($lock) {
        $sql .= ' FOR UPDATE';
    }

    $stmt = $conn->prepare($sql);

    $stmt->execute([$id]);

    $row = $stmt->fetch(
        PDO::FETCH_ASSOC
    );

    $stmt->closeCursor();

    if (!is_array($row)) {

        throw new DomainException(
            'Circle not found.'
        );

    }

    return $row;
}


/* =====================================================
   BUILD CIRCLE PAYLOAD
   ===================================================== */

function psgPayload(array $row): array
{
    $deleted = !empty(
        $row['deleted_at']
    );

    $name = (string)$row['name'];

    return [

        'groupId' =>
            (string)$row['id'],

        'name' => $name,

        'nameHi' =>
            (string)($row['name_hi'] ?: $name),

        'nameMai' =>
            (string)($row['name_mai'] ?: $name),

        'coverUrl' =>
            $deleted
                ? ''
                : (string)($row['cover_url'] ?? ''),

        'sortOrder' =>
            (int)$row['sort_order'],

        'isActive' =>
            !$deleted
            && (int)$row['is_active'] === 1,

        'isPinned' =>
            !$deleted
            && (int)$row['is_pinned'] === 1,

        'isDeleted' =>
            $deleted,

        'revision' =>
            (int)$row['revision'],

        'schemaVersion' => 1

    ];
}


/* =====================================================
   FIRESTORE FIELD ENCODING
   ===================================================== */

function psgFirestoreFields(
    array $row
): array {

    $fields = [];

    foreach (
        psgPayload($row)
        as $key => $value
    ) {

        if (is_bool($value)) {

            $fields[$key] = [
                'booleanValue' => $value
            ];

        } elseif (is_int($value)) {

            $fields[$key] = [
                'integerValue' =>
                    (string)$value
            ];

        } else {

            $fields[$key] = [
                'stringValue' =>
                    (string)$value
            ];

        }

    }

    return $fields;
}


/* =====================================================
   LOAD GROUP SYNC RECORD
   ===================================================== */

function psgQueueRow(
    PDO $conn,
    int $id,
    bool $lock = false
): ?array {

    $sql = "
        SELECT *
        FROM pjmc_status_sync_queue
        WHERE entity_type = 'group'
        AND entity_key = ?
        LIMIT 1
    ";

    if ($lock) {
        $sql .= ' FOR UPDATE';
    }

    $stmt = $conn->prepare($sql);

    $stmt->execute([(string)$id]);

    $row = $stmt->fetch(
        PDO::FETCH_ASSOC
    );

    $stmt->closeCursor();

    return is_array($row)
        ? $row
        : null;
}


/* =====================================================
   ENSURE SYNC QUEUE

   Group row must already be locked.
   ===================================================== */

function psgEnsureQueue(
    PDO $conn,
    array $group
): array {

    if (!$conn->inTransaction()) {

        throw new RuntimeException(
            'Circle transaction required.'
        );

    }

    $id = (int)$group['id'];

    $revision = (int)$group['revision'];

    $payload = json_encode(

        psgPayload($group),

        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_THROW_ON_ERROR

    );

    $queue = psgQueueRow(
        $conn,
        $id,
        true
    );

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
                'group',
                ?,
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

            (string)$id,

            $revision,

            $payload

        ]);

    } else {

        $queueRevision =
            (int)$queue['revision'];

        if ($queueRevision > $revision) {

            throw new RuntimeException(
                'Circle queue revision conflict.'
            );

        }

        if ($queueRevision < $revision) {

            $stmt = $conn->prepare("

                UPDATE pjmc_status_sync_queue

                SET

                    revision = ?,

                    operation = 'upsert',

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

    $queue = psgQueueRow(
        $conn,
        $id,
        true
    );

    if ($queue === null) {

        throw new RuntimeException(
            'Circle sync queue unavailable.'
        );

    }

    return $queue;
}


/* =====================================================
   MANAGED COVER RETIREMENT
   Serialize all circle mutations and cleanup on the same
   singleton row. No network calls while this lock is held.
   ===================================================== */

function psgCoverLock(PDO $conn): void
{
    $stmt = $conn->query('SELECT id FROM pjmc_status_config WHERE id = 1 FOR UPDATE');
    $id = $stmt->fetchColumn();
    $stmt->closeCursor();
    if ((int)$id !== 1) {
        throw new RuntimeException('Status configuration missing.');
    }
}

function psgManagedCoverKey(?string $url, ?string $key = null): ?string
{
    if ($key !== null && pjmcCoverManagedFilename($key) !== null) {
        return $key;
    }
    if ($url === null || $url === '') return null;
    // Only the configured upload origin and exact managed path may be retired.
    $base = parse_url(PJMC_COVER_BASE_URL);
    $parts = parse_url($url);
    if (!is_array($base) || !is_array($parts)
        || strtolower((string)($parts['scheme'] ?? '')) !== 'https'
        || strcasecmp((string)($parts['host'] ?? ''), (string)($base['host'] ?? '')) !== 0
        || (int)($parts['port'] ?? 443) !== (int)($base['port'] ?? 443)) return null;
    $path = rawurldecode((string)($parts['path'] ?? ''));
    $prefix = (string)($base['path'] ?? '');
    if (strpos($path, $prefix) !== 0) return null;
    $candidate = 'status/covers/' . substr($path, strlen($prefix));
    return pjmcCoverManagedFilename($candidate) !== null ? $candidate : null;
}

function psgCoverRetire(PDO $conn, array $old): void
{
    $key = psgManagedCoverKey($old['cover_url'] ?? null, $old['cover_storage_key'] ?? null);
    if ($key === null) return;
    $stmt = $conn->prepare("
        INSERT INTO pjmc_status_cover_cleanup (storage_key, retired_at, safe_after)
        VALUES (?, UTC_TIMESTAMP(), NULL)
        ON DUPLICATE KEY UPDATE retired_at = UTC_TIMESTAMP(), safe_after = NULL
    ");
    $stmt->execute([$key]);
}

function psgCoverValidateLocal(PDO $conn, ?string $url): void
{
    $key = psgManagedCoverKey($url);
    if ($key === null) return;
    $filename = pjmcCoverManagedFilename($key);
    $path = pjmcCoverDirectory() . $filename;
    if (!is_file($path) || is_link($path)) {
        throw new DomainException('This cover photo is no longer available. Choose another photo.');
    }
    // Reusing an existing managed cover cancels its retirement.
    $stmt = $conn->prepare('DELETE FROM pjmc_status_cover_cleanup WHERE storage_key = ?');
    $stmt->execute([$key]);
}

/* =====================================================
   CLEANUP — REQUEST DRIVEN, FAIL CLOSED
   No file is removed until all circle revisions are synced,
   a 24-hour grace period has elapsed and no current record
   references that managed filename. No directory-wide scan.
   ===================================================== */

function psgCleanupCovers(PDO $conn): array
{
    $result = ['removed' => 0, 'waiting' => 0, 'referenced' => 0,
               'failed' => 0, 'sync_pending' => false];
    if ($conn->inTransaction()) {
        throw new RuntimeException('Cover cleanup needs a committed transaction.');
    }
    try {
        $conn->beginTransaction();
        psgCoverLock($conn);

        $stmt = $conn->query("
            SELECT COUNT(*) FROM pjmc_status_groups g
            LEFT JOIN pjmc_status_sync_queue q
              ON q.entity_type = 'group' AND q.entity_key = CAST(g.id AS CHAR)
            WHERE q.id IS NULL OR q.revision <> g.revision
              OR q.applied_revision <> g.revision OR q.sync_state <> 'synced'
        ");
        $pending = (int)$stmt->fetchColumn();
        $stmt->closeCursor();
        if ($pending > 0) {
            // Restart grace after the latest unresolved circle changes settle.
            $conn->exec('UPDATE pjmc_status_cover_cleanup SET safe_after = NULL WHERE safe_after IS NOT NULL');
            $result['sync_pending'] = true;
            $conn->commit();
            return $result;
        }

        $stmt = $conn->query("
            SELECT storage_key, safe_after,
                   CASE WHEN safe_after <= UTC_TIMESTAMP() THEN 1 ELSE 0 END AS ready
            FROM pjmc_status_cover_cleanup
            ORDER BY retired_at ASC, storage_key ASC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        if (!$rows) {
            $conn->commit();
            return $result;
        }

        // Include hidden circles and any status item, even archived ones.
        // Match decoded URLs too, so query strings/encoded paths do not bypass protection.
        $refs = $conn->query("
            SELECT cover_url AS a, cover_storage_key AS b, NULL AS c, NULL AS d
            FROM pjmc_status_groups WHERE deleted_at IS NULL
            UNION ALL
            SELECT media_url, media_storage_key, thumbnail_url, action_url
            FROM pjmc_status_items
        ");
        $used = [];
        while ($ref = $refs->fetch(PDO::FETCH_NUM)) {
            foreach ($ref as $value) {
                if (!is_string($value) || $value === '') continue;
                $value = rawurldecode(rawurldecode($value));
                if (preg_match_all('/cover_[a-f0-9]{32}\.jpg/i', $value, $matches)) {
                    foreach ($matches[0] as $filename) $used[strtolower($filename)] = true;
                }
            }
        }
        $refs->closeCursor();

        $arm = $conn->prepare('UPDATE pjmc_status_cover_cleanup SET safe_after = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 24 HOUR) WHERE storage_key = ? AND safe_after IS NULL');
        $reset = $conn->prepare('UPDATE pjmc_status_cover_cleanup SET safe_after = NULL WHERE storage_key = ?');
        $forget = $conn->prepare('DELETE FROM pjmc_status_cover_cleanup WHERE storage_key = ?');
        $deletionBudget = 10;

        foreach ($rows as $row) {
            $key = (string)$row['storage_key'];
            $filename = pjmcCoverManagedFilename($key);
            if ($filename === null) {
                $result['failed']++;
                continue;
            }
            if (isset($used[strtolower($filename)])) {
                $reset->execute([$key]);
                $result['referenced']++;
                continue;
            }
            if ($row['safe_after'] === null) {
                $arm->execute([$key]);
                $result['waiting']++;
                continue;
            }
            if ((int)$row['ready'] !== 1 || $deletionBudget <= 0) {
                $result['waiting']++;
                continue;
            }
            $deletionBudget--;
            $path = pjmcCoverDirectory() . $filename;
            clearstatcache(true, $path);
            if (is_link($path) || (file_exists($path) && !is_file($path))) {
                $result['failed']++;
                continue;
            }
            // Deletion is idempotent: if a previous request deleted the file
            // but did not commit the queue update, the next pass removes the row.
            if (is_file($path) && !@unlink($path)) {
                $result['failed']++;
                continue;
            }
            $forget->execute([$key]);
            $result['removed']++;
        }
        $conn->commit();
        return $result;
    } catch (Throwable $error) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $error;
    }
}

function psgCleanupQuietly(PDO $conn): void
{
    try {
        psgCleanupCovers($conn);
    } catch (Throwable $error) {
        // A storage cleanup failure does not undo a confirmed circle update.
        error_log('PJMC Status: Cover cleanup deferred.');
    }
}

/* =====================================================
   CREATE / UPDATE CIRCLE
   ===================================================== */

function psgSave(
    PDO $conn,
    array $input,
    int $adminId,
    ?array $uploadedCover = null
): int {

    $rawId = $input['id'] ?? '0';

    $id = (string)$rawId === '0'
        ? 0
        : psgId($rawId);

    $name = psgName(
        $input['name'] ?? ''
    );

    $cover = $uploadedCover !== null
        ? $uploadedCover['url']
        : psgCoverUrl($input['cover_url'] ?? '');
    $newStorageKey = $uploadedCover['storage_key'] ?? psgManagedCoverKey($cover);

    $order = psgOrder(
        $input['sort_order'] ?? 0
    );

    $active =
        ($input['is_active'] ?? '') === '1'
            ? 1
            : 0;

    $pinned =
        ($input['is_pinned'] ?? '') === '1'
            ? 1
            : 0;

    try {

        $conn->beginTransaction();
        psgCoverLock($conn);
        psgCoverValidateLocal($conn, $cover);


        /* CREATE NEW CIRCLE */

        if ($id === 0) {

            $stmt = $conn->prepare("

                INSERT INTO pjmc_status_groups
                (
                    name,
                    cover_url,
                    cover_storage_key,
                    sort_order,
                    is_active,
                    is_pinned,
                    revision,
                    created_by,
                    updated_by,
                    created_at,
                    updated_at
                )
                VALUES
                (
                    ?, ?, ?, ?, ?, ?,
                    1, ?, ?,
                    UTC_TIMESTAMP(),
                    UTC_TIMESTAMP()
                )

            ");

            $stmt->execute([

                $name,

                $cover,

                $newStorageKey,

                $order,

                $active,

                $pinned,

                $adminId,

                $adminId

            ]);

            $id = (int)$conn->lastInsertId();

            if ($id <= 0) {

                throw new RuntimeException(
                    'Circle creation failed.'
                );

            }

        } else {


            /* EDIT EXISTING CIRCLE */

            $old = psgLoad(
                $conn,
                $id,
                true
            );

            if (!empty($old['deleted_at'])) {

                throw new DomainException(
                    'Deleted circle cannot be edited.'
                );

            }

            $expected = psgId(
                $input['revision'] ?? null
            );

            if (
                (int)$old['revision']
                !== $expected
            ) {

                throw new DomainException(
                    'Circle has changed. Refresh and try again.'
                );

            }

            $oldCover =
                $old['cover_url'] ?: null;

            $coverChanged =
                $oldCover !== $cover;

            $changed =

                $old['name'] !== $name

                || $coverChanged

                || (int)$old['sort_order'] !== $order

                || (int)$old['is_active'] !== $active

                || (int)$old['is_pinned'] !== $pinned;

            if ($changed) {

                $storageKey = $coverChanged || $uploadedCover !== null
                    ? $newStorageKey
                    : $old['cover_storage_key'];
                if ($coverChanged && psgManagedCoverKey($oldCover, $old['cover_storage_key'] ?? null) !== psgManagedCoverKey($cover, $storageKey)) {
                    psgCoverRetire($conn, $old);
                }

                $stmt = $conn->prepare("

                    UPDATE pjmc_status_groups

                    SET

                        name = ?,

                        cover_url = ?,

                        cover_storage_key = ?,

                        sort_order = ?,

                        is_active = ?,

                        is_pinned = ?,

                        revision = revision + 1,

                        updated_by = ?,

                        updated_at = UTC_TIMESTAMP()

                    WHERE id = ?

                    AND revision = ?

                    AND deleted_at IS NULL

                ");

                $stmt->execute([

                    $name,

                    $cover,

                    $storageKey,

                    $order,

                    $active,

                    $pinned,

                    $adminId,

                    $id,

                    $expected

                ]);

                if ($stmt->rowCount() !== 1) {

                    throw new RuntimeException(
                        'Circle update conflict.'
                    );

                }

            }

        }


        /* SAVE QUEUE WITH DATABASE CHANGE */

        $group = psgLoad(
            $conn,
            $id,
            true
        );

        psgEnsureQueue(
            $conn,
            $group
        );

        $conn->commit();

        return $id;

    } catch (Throwable $error) {

        if ($conn->inTransaction()) {

            $conn->rollBack();

        }

        throw $error;

    }
}


/* =====================================================
   PIN / HIDE / SHOW / DELETE
   ===================================================== */

function psgChange(
    PDO $conn,
    int $id,
    int $revision,
    string $action,
    int $adminId
): void {

    try {

        $conn->beginTransaction();
        psgCoverLock($conn);

        $group = psgLoad(
            $conn,
            $id,
            true
        );

        if (!empty($group['deleted_at'])) {

            throw new DomainException(
                'Circle has already been deleted.'
            );

        }

        if (
            (int)$group['revision']
            !== $revision
        ) {

            throw new DomainException(
                'Circle has changed. Refresh the page.'
            );

        }

        switch ($action) {

            case 'pin':

                $change = 'is_pinned = 1';

                break;

            case 'unpin':

                $change = 'is_pinned = 0';

                break;

            case 'hide':

                $change = 'is_active = 0';

                break;

            case 'show':

                $change = 'is_active = 1';

                break;

            case 'delete':

                psgCoverRetire($conn, $group);

                /*
                 * Soft delete.
                 * Retain related status records.
                 */

                $change = "
                    is_active = 0,
                    is_pinned = 0,
                    deleted_at = UTC_TIMESTAMP()
                ";

                break;

            default:

                throw new DomainException(
                    'Invalid circle action.'
                );

        }

        /*
         * $change contains only fixed,
         * server-defined SQL expressions.
         */

        $stmt = $conn->prepare("

            UPDATE pjmc_status_groups

            SET

                {$change},

                revision = revision + 1,

                updated_by = ?,

                updated_at = UTC_TIMESTAMP()

            WHERE id = ?

            AND revision = ?

            AND deleted_at IS NULL

        ");

        $stmt->execute([

            $adminId,

            $id,

            $revision

        ]);

        if ($stmt->rowCount() !== 1) {

            throw new RuntimeException(
                'Circle action conflict.'
            );

        }

        $latest = psgLoad(
            $conn,
            $id,
            true
        );

        psgEnsureQueue(
            $conn,
            $latest
        );

        $conn->commit();

    } catch (Throwable $error) {

        if ($conn->inTransaction()) {

            $conn->rollBack();

        }

        throw $error;

    }
}


/* =====================================================
   READ FIRESTORE CIRCLE
   ===================================================== */

function psgReadRemote(
    int $id
): ?array {

    $name = PSG_DOCUMENT_ROOT
        . $id;

    $response = pjmcFsRequest(

        'POST',

        ':batchGet',

        [
            'documents' => [$name]
        ]

    );

    foreach ($response as $entry) {

        if (!is_array($entry)) {

            continue;

        }

        if (
            isset($entry['found']['name'])
            && $entry['found']['name'] === $name
        ) {

            if (
                empty($entry['found']['updateTime'])
            ) {

                throw new RuntimeException(
                    'Remote circle update time missing.'
                );

            }

            return $entry['found'];

        }

        if (
            isset($entry['missing'])
            && $entry['missing'] === $name
        ) {

            return null;

        }

    }

    throw new RuntimeException(
        'Incomplete circle lookup.'
    );
}


/* =====================================================
   WRITE FIRESTORE CIRCLE
   ===================================================== */

function psgWriteRemote(
    array $group
): void {

    $id = (int)$group['id'];

    $revision = (int)$group['revision'];

    $remote = psgReadRemote($id);

    if ($remote !== null) {

        $remoteRevision = (int)(

            $remote['fields']['revision']['integerValue']

            ?? 0

        );

        if ($remoteRevision > $revision) {

            throw new RuntimeException(
                'Remote circle revision is newer.'
            );

        }

    }

    $write = [

        'update' => [

            'name' =>
                PSG_DOCUMENT_ROOT . $id,

            'fields' =>
                psgFirestoreFields($group)

        ],

        'updateTransforms' => [

            [

                'fieldPath' => 'updatedAt',

                'setToServerValue' => 'REQUEST_TIME'

            ]

        ]

    ];


    /* Remote concurrency protection. */

    $write['currentDocument'] =

        $remote === null

        ? ['exists' => false]

        : [

            'updateTime' =>
                $remote['updateTime']

        ];

    $response = pjmcFsCommit(
        [$write]
    );

    if (

        !isset($response['writeResults'])

        || !is_array($response['writeResults'])

        || count($response['writeResults']) !== 1

    ) {

        throw new RuntimeException(
            'Circle synchronization unconfirmed.'
        );

    }
}


/* =====================================================
   CIRCLE SYNCHRONIZATION ENGINE
   ===================================================== */

function psgSync(
    PDO $conn,
    int $id
): bool {

    try {

        $conn->beginTransaction();

        /*
         * Always load the current MySQL state.
         */

        $group = psgLoad(
            $conn,
            $id,
            true
        );

        $queue = psgEnsureQueue(
            $conn,
            $group
        );

        $revision =
            (int)$group['revision'];

        $queueId =
            (int)$queue['id'];

        if (

            (int)$queue['applied_revision']
                === $revision

            && $queue['sync_state'] === 'synced'

        ) {

            $conn->commit();

            return true;

        }

        try {

            psgWriteRemote($group);

        } catch (Throwable $error) {

            $attempts = (int)$queue['attempts'];

            $delay = min(

                3600,

                60 * (2 ** min(6, $attempts))

            );

            $nextRetry = gmdate(

                'Y-m-d H:i:s',

                time() + (int)$delay

            );

            $stmt = $conn->prepare("

                UPDATE pjmc_status_sync_queue

                SET

                    sync_state = 'failed',

                    attempts = attempts + 1,

                    last_error = ?,

                    next_retry_at = ?,

                    locked_at = NULL,

                    lock_token = NULL,

                    updated_at = UTC_TIMESTAMP()

                WHERE id = ?

                AND revision = ?

            ");

            $stmt->execute([

                'Circle sync unconfirmed.',

                $nextRetry,

                $queueId,

                $revision

            ]);

            $conn->commit();

            error_log(
                'PJMC Status: Circle sync failed.'
            );

            return false;

        }


        /* Mark acknowledged revision as synced. */

        $stmt = $conn->prepare("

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

        $stmt->execute([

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
            'PJMC Status: Circle sync incomplete.'
        );

        return false;

    }
}


/* =====================================================
   FLASH MESSAGE
   ===================================================== */

function psgFinish(
    string $message,
    string $type = 'success'
): void {

    $_SESSION['pjmc_status_group_flash'] = [

        'message' => $message,

        'type' => $type

    ];

    header(
        'Location: status_groups.php',
        true,
        303
    );

    exit;
}


/* =====================================================
   POST ACTION HANDLER
   ===================================================== */

$method =
    $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {

    $submitted =
        $_POST['csrf_token'] ?? '';

    if (

        !is_string($submitted)

        || !hash_equals($csrf, $submitted)

    ) {

        http_response_code(403);

        exit('Invalid request.');

    }

    $action = $_POST['action'] ?? '';

    $adminId = (int)$_SESSION['admin_id'];

    try {

        if ($action === 'save') {

            $uploadedCover = null;
            $file = $_FILES['cover_file'] ?? null;
            if ($file !== null) {
                if (!is_array($file) || !isset($file['error'])
                    || !is_int($file['error'])
                    || ($file['error'] === UPLOAD_ERR_OK
                        && !is_string($file['tmp_name'] ?? null))) {
                    throw new DomainException('Invalid cover upload.');
                }
                $uploadedCover = pjmcCoverUpload($file);
            }

            try {
                $id = psgSave($conn, $_POST, $adminId, $uploadedCover);
            } catch (Throwable $error) {
                // Only a newly uploaded, unreferenced file may be removed.
                // Previously published covers are kept until safe GC.
                if ($uploadedCover !== null) {
                    pjmcCoverDiscardNew($conn, $uploadedCover['storage_key']);
                }
                throw $error;
            }

            $synced = psgSync(
                $conn,
                $id
            );
            psgCleanupQuietly($conn);

            psgFinish(

                $synced

                    ? 'Circle saved.'

                    : 'Circle saved. Firebase sync pending.',

                $synced

                    ? 'success'

                    : 'warning'

            );

        }

        if ($action === 'cleanup') {
            $result = psgCleanupCovers($conn);
            if ($result['sync_pending']) {
                psgFinish('Cover cleanup waiting for circle synchronization.', 'warning');
            }
            $message = $result['removed'] . ' retired cover(s) cleared.';
            if ($result['waiting'] > 0) $message .= ' ' . $result['waiting'] . ' waiting for safe cleanup.';
            if ($result['referenced'] > 0) $message .= ' ' . $result['referenced'] . ' still in use.';
            if ($result['failed'] > 0) $message .= ' ' . $result['failed'] . ' could not be removed.';
            psgFinish($message, $result['failed'] > 0 ? 'warning' : 'success');
        }

        if ($action === 'sync') {

            $id = psgId(
                $_POST['id'] ?? null
            );

            $synced = psgSync(
                $conn,
                $id
            );
            psgCleanupQuietly($conn);

            psgFinish(

                $synced

                    ? 'Circle synchronized.'

                    : 'Synchronization failed. Please retry.',

                $synced

                    ? 'success'

                    : 'warning'

            );

        }

        if (in_array(

            $action,

            [
                'pin',
                'unpin',
                'hide',
                'show',
                'delete'
            ],

            true

        )) {

            $id = psgId(
                $_POST['id'] ?? null
            );

            $revision = psgId(
                $_POST['revision'] ?? null
            );

            psgChange(

                $conn,

                $id,

                $revision,

                $action,

                $adminId

            );

            $synced = psgSync(
                $conn,
                $id
            );
            psgCleanupQuietly($conn);

            $messages = [

                'pin' => 'Circle pinned.',

                'unpin' => 'Circle unpinned.',

                'hide' => 'Circle hidden.',

                'show' => 'Circle enabled.',

                'delete' => 'Circle deleted.'

            ];

            psgFinish(

                $messages[$action]

                . (

                    $synced

                        ? ''

                        : ' Firebase sync pending.'

                ),

                $synced

                    ? 'success'

                    : 'warning'

            );

        }

        http_response_code(400);

        exit('Invalid action.');

    } catch (DomainException $error) {

        psgFinish(
            $error->getMessage(),
            'warning'
        );

    } catch (Throwable $error) {

        error_log(
            'PJMC Status: Circle action failed.'
        );

        psgFinish(
            'Unable to complete circle action.',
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
   LOAD CIRCLES
   ===================================================== */

$circles = [];

$loadError = false;

$edit = null;

$nextOrder = 1;
$cleanupCount = null;
try {
    $cleanupCount = (int)$conn->query("SELECT COUNT(*) FROM pjmc_status_cover_cleanup")->fetchColumn();
} catch (Throwable $error) {
    error_log("PJMC Status: Cover cleanup queue unavailable.");
}

try {

    $stmt = $conn->query("

        SELECT

            g.*,

            q.sync_state,

            q.applied_revision,

            (
                SELECT COUNT(*)

                FROM pjmc_status_items i

                WHERE i.group_id = g.id

                AND i.deleted_at IS NULL

            ) AS item_count

        FROM pjmc_status_groups g

        LEFT JOIN pjmc_status_sync_queue q

            ON q.entity_type = 'group'

            AND q.entity_key = CAST(g.id AS CHAR)

        WHERE

            g.deleted_at IS NULL

            OR q.id IS NULL

            OR q.applied_revision < g.revision

            OR q.sync_state <> 'synced'

        ORDER BY

            (g.deleted_at IS NOT NULL) ASC,

            g.is_pinned DESC,

            g.sort_order ASC,

            g.id ASC

    ");

    $circles = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    $stmt->closeCursor();

    foreach ($circles as $circle) {

        if (empty($circle['deleted_at'])) {

            $nextOrder = max(

                $nextOrder,

                min(
                    1000000,
                    (int)$circle['sort_order'] + 1
                )

            );

        }

    }

    if (isset($_GET['edit'])) {

        try {

            $editId = psgId(
                $_GET['edit']
            );

            $candidate = psgLoad(
                $conn,
                $editId
            );

            if (!empty($candidate['deleted_at'])) {

                throw new DomainException(
                    'Deleted circle cannot be edited.'
                );

            }

            $edit = $candidate;

        } catch (DomainException $error) {

            psgFinish(
                $error->getMessage(),
                'warning'
            );

        }

    }

} catch (Throwable $error) {

    $loadError = true;

    error_log(
        'PJMC Status: Circle list unavailable.'
    );

}


/* =====================================================
   CIRCLE AVATAR INITIAL
   ===================================================== */

function psgInitial(
    string $name
): string {

    if (preg_match(
        '/^./us',
        trim($name),
        $match
    )) {

        return strtoupper(
            $match[0]
        );

    }

    return 'P';
}


/* =====================================================
   SYNC STATE
   ===================================================== */

function psgIsSynced(
    array $group
): bool {

    return

        ($group['sync_state'] ?? '') === 'synced'

        && (int)($group['applied_revision'] ?? 0)

            === (int)$group['revision'];
}


/* =====================================================
   FLASH & COUNTERS
   ===================================================== */

$flash =
    $_SESSION['pjmc_status_group_flash']
    ?? null;

unset(
    $_SESSION['pjmc_status_group_flash']
);

$total = 0;

$activeCount = 0;

$pinnedCount = 0;

$pendingCount = 0;

foreach ($circles as $circle) {

    if (!psgIsSynced($circle)) {

        $pendingCount++;

    }

    if (!empty($circle['deleted_at'])) {

        continue;

    }

    $total++;

    if ((int)$circle['is_active'] === 1) {

        $activeCount++;

    }

    if ((int)$circle['is_pinned'] === 1) {

        $pinnedCount++;

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>Status Circles | PJMC</title>

<link rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link rel="stylesheet"
      href="../assets/css/admin.css">

<style>

/* =====================================================
   PJMC CIRCLE MANAGER THEME
   ===================================================== */

.psg-page {

    --psg-bg: #eaf0f8;
    --psg-card: #f3f6fc;
    --psg-blue: #526ed5;
    --psg-ink: #283952;
    --psg-muted: #78859b;
    --psg-green: #258e6b;
    --psg-red: #c4596b;
    --psg-orange: #b58239;

    max-width: 1250px;
    margin: 12px auto 30px;
    padding: 12px;
    color: var(--psg-ink);
    font-family: "Segoe UI", Arial, sans-serif;

}

.psg-page * {

    box-sizing: border-box;

}

.psg-page a {

    text-decoration: none;

}

.psg-shell {

    padding: 24px;
    background: var(--psg-bg);
    border-radius: 27px;

}

.psg-header,
.psg-panel,
.psg-stat {

    border-radius: 21px;
    background: var(--psg-card);
    border: 1px solid #ffffff;

    box-shadow:
        7px 7px 18px #cbd5e580,
        -7px -7px 18px #ffffffb0;

}

.psg-header {

    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    flex-wrap: wrap;
    padding: 22px;

}

.psg-heading {

    display: flex;
    align-items: center;
    gap: 15px;

}

.psg-heading-icon {

    display: grid;
    place-items: center;
    width: 55px;
    height: 55px;
    flex-shrink: 0;
    color: var(--psg-blue);
    background: #e2eafa;
    border-radius: 17px;
    font-size: 25px;

}

.psg-heading h1 {

    font-size: 24px;
    font-weight: 750;
    margin: 0;

}

.psg-heading p {

    font-size: 12px;
    color: var(--psg-muted);
    margin: 5px 0 0;

}

.psg-button {

    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    background: #e4ebf8;
    color: var(--psg-blue);
    border: none;
    border-radius: 12px;
    padding: 11px 15px;
    font: inherit;
    font-size: 13px;
    font-weight: 650;
    cursor: pointer;

    transition:
        transform .16s ease,
        background .16s ease;

}

.psg-button:active {

    transform: scale(.97);

}

.psg-primary {

    background: var(--psg-blue);
    color: white;

}

.psg-primary:hover {

    color: white;

}

.psg-button:disabled {

    opacity: .5;
    cursor: not-allowed;

}

.psg-stats {

    display: grid;

    grid-template-columns:
        repeat(4, minmax(0, 1fr));

    gap: 13px;
    margin: 20px 0;

}

.psg-stat {

    padding: 16px;

}

.psg-stat span {

    display: block;
    color: var(--psg-muted);
    font-size: 12px;

}

.psg-stat strong {

    display: block;
    font-size: 28px;
    margin-top: 5px;
    font-variant-numeric: tabular-nums;

}

.psg-panel {

    padding: 21px;
    margin-top: 20px;

}

.psg-panel h2 {

    font-size: 17px;
    font-weight: 700;
    margin: 0 0 20px;

}


/* =====================================================
   CIRCLE FORM
   ===================================================== */

.psg-form-grid {

    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;

}

.psg-full {

    grid-column: 1 / -1;

}

.psg-field label {

    display: block;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 8px;

}

.psg-input {

    width: 100%;
    min-width: 0;
    padding: 12px 14px;
    border: 1px solid #dce4f1;
    border-radius: 12px;
    background: #eaf0f8;
    color: var(--psg-ink);
    font: inherit;
    font-size: 14px;

    box-shadow:
        inset 2px 2px 6px #cbd5e480,
        inset -2px -2px 6px #ffffff;

}

.psg-input:focus {

    outline: 2px solid #8ca4ed;
    outline-offset: 1px;

}

.psg-preview {

    display: flex;
    align-items: center;
    justify-content: center;
    padding: 8px 0 20px;

}

.psg-preview-inner {

    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 10px;

}

.psg-avatar {

    position: relative;
    width: 72px;
    height: 72px;
    flex-shrink: 0;
    padding: 4px;
    border: 3px solid #a8b8d0;
    border-radius: 50%;

}

.psg-avatar.live {

    border-color: var(--psg-blue);

}

.psg-avatar.large {

    width: 94px;
    height: 94px;

}

.psg-avatar-inner {

    position: relative;
    width: 100%;
    height: 100%;
    display: grid;
    place-items: center;
    overflow: hidden;
    border-radius: 50%;
    background: #e0e9fa;
    color: var(--psg-blue);
    font-size: 25px;
    font-weight: 750;

}

.psg-avatar-inner img {

    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 50%;

}

.psg-avatar-inner img[hidden] {

    display: none !important;

}

#psgPreviewName {

    max-width: 240px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 13px;
    font-weight: 650;

}


/* =====================================================
   SWITCHES
   ===================================================== */

.psg-switch-row {

    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    padding: 12px;
    border-radius: 12px;
    background: #e9eff8;
    font-size: 13px;
    font-weight: 600;

}

.psg-switch {

    position: relative;
    width: 46px;
    height: 26px;
    flex-shrink: 0;

}

.psg-switch input {

    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    opacity: 0;
    margin: 0;
    z-index: 2;
    cursor: pointer;

}

.psg-track {

    position: absolute;
    inset: 0;
    background: #aab5c7;
    border-radius: 30px;
    transition: background .2s ease;

}

.psg-track::after {

    content: "";
    position: absolute;
    width: 20px;
    height: 20px;
    top: 3px;
    left: 3px;
    background: #ffffff;
    border-radius: 50%;
    box-shadow: 0 2px 5px #00000020;
    transition: transform .2s ease;

}

.psg-switch input:checked + .psg-track {

    background: var(--psg-blue);

}

.psg-switch input:checked + .psg-track::after {

    transform: translateX(20px);

}

.psg-switch input:focus-visible + .psg-track {

    outline: 2px solid var(--psg-blue);
    outline-offset: 3px;

}

.psg-form-actions {

    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 20px;

}


/* =====================================================
   CIRCLE LIST
   ===================================================== */

.psg-list {

    display: grid;
    gap: 11px;

}

.psg-item {

    display: flex;
    align-items: center;
    gap: 15px;
    padding: 15px;
    border: 1px solid white;
    border-radius: 17px;
    background: #edf2fa;

}

.psg-item.deleted {

    background: #f5e9ee;

}

.psg-item-info {

    flex: 1;
    min-width: 0;

}

.psg-item-name {

    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 7px;
    font-size: 15px;
    font-weight: 700;
    overflow-wrap: anywhere;

}

.psg-item-meta {

    display: flex;
    flex-wrap: wrap;
    gap: 7px;
    margin-top: 7px;
    color: var(--psg-muted);
    font-size: 11px;

}

.psg-state {

    display: inline-block;
    border-radius: 7px;
    padding: 4px 7px;
    font-size: 10px;
    font-weight: 650;

}

.psg-state.green {

    background: #dff0e8;
    color: var(--psg-green);

}

.psg-state.gray {

    background: #e0e6ef;
    color: #728095;

}

.psg-state.orange {

    background: #f5ead6;
    color: var(--psg-orange);

}

.psg-state.red {

    background: #f4dfe5;
    color: var(--psg-red);

}

.psg-actions {

    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: flex-end;
    gap: 7px;

}

.psg-actions form {

    margin: 0;

}

.psg-icon-button {

    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    border: 0;
    border-radius: 11px;
    background: #e1e9f7;
    color: var(--psg-blue);
    font-size: 14px;
    cursor: pointer;

}

.psg-icon-button.pinned {

    color: #8969c5;
    background: #ede5f9;

}

.psg-icon-button.danger {

    color: var(--psg-red);
    background: #f3dfe5;

}

.psg-icon-button.retry {

    color: var(--psg-orange);
    background: #f5ead6;

}

.psg-icon-button:disabled {

    opacity: .5;

}

.psg-empty {

    text-align: center;
    padding: 32px 10px;
    font-size: 13px;
    color: var(--psg-muted);

}

.psg-empty i {

    display: block;
    font-size: 29px;
    margin-bottom: 12px;

}


/* =====================================================
   FLASH MESSAGES
   ===================================================== */

.psg-message {

    margin-top: 15px;
    border-radius: 12px;
    padding: 14px;
    font-size: 13px;
    color: var(--psg-green);
    background: #dff0e8;

}

.psg-message.warning {

    color: var(--psg-orange);
    background: #f6ebd7;

}

.psg-message.error {

    color: var(--psg-red);
    background: #f4dfe5;

}


/* =====================================================
   DELETE CONFIRMATION DIALOG
   ===================================================== */

.psg-dialog {

    border: 1px solid #ffffff;
    border-radius: 23px;
    padding: 25px;
    width: min(390px, calc(100vw - 32px));
    color: var(--psg-ink);
    background: #f3f6fc;
    box-shadow: 0 15px 45px #344c7440;

}

.psg-dialog::backdrop {

    background: #5d72904d;
    backdrop-filter: blur(6px);

}

.psg-dialog-icon {

    display: grid;
    place-items: center;
    width: 50px;
    height: 50px;
    border-radius: 16px;
    background: #f5e1e7;
    color: var(--psg-red);
    font-size: 23px;
    margin: 0 auto 16px;

}

.psg-dialog h3 {

    text-align: center;
    font-size: 19px;
    font-weight: 700;

}

.psg-dialog p {

    text-align: center;
    font-size: 13px;
    color: var(--psg-muted);
    overflow-wrap: anywhere;

}

.psg-dialog-actions {

    display: flex;
    gap: 10px;
    margin-top: 20px;

}

.psg-dialog-actions button {

    flex: 1;

}

.psg-delete-button {

    background: var(--psg-red);
    color: #ffffff;

}

.psg-footer {

    margin: 22px 0 0;
    text-align: center;
    color: var(--psg-muted);
    font-size: 12px;

}


/* =====================================================
   RESPONSIVE DESIGN
   ===================================================== */

@media(max-width: 700px) {

    .psg-page {

        margin: 5px auto;
        padding: 5px;

    }

    .psg-shell {

        padding: 12px;
        border-radius: 20px;

    }

    .psg-header,
    .psg-panel {

        padding: 15px;
        border-radius: 17px;

    }

    .psg-heading h1 {

        font-size: 20px;

    }

    .psg-heading-icon {

        width: 45px;
        height: 45px;
        font-size: 20px;

    }

    .psg-stats {

        grid-template-columns: 1fr 1fr;
        gap: 10px;

    }

    .psg-stat {

        padding: 13px;
        border-radius: 16px;

    }

    .psg-form-grid {

        grid-template-columns: 1fr;
        gap: 13px;

    }

    .psg-item {

        flex-wrap: wrap;
        gap: 12px;
        padding: 12px;

    }

    .psg-item .psg-avatar {

        width: 60px;
        height: 60px;

    }

    .psg-item-info {

        flex-basis: calc(100% - 85px);

    }

    .psg-actions {

        width: 100%;
        justify-content: flex-end;
        padding-top: 10px;
        border-top: 1px solid #dce4f1;

    }

    .psg-icon-button {

        width: 42px;
        height: 42px;

    }

}

@media(prefers-reduced-motion: reduce) {

    .psg-page * {

        transition: none !important;
        animation: none !important;

    }

}


/* Cover upload and crop: scoped to Circle Manager. */
.psg-page [hidden] { display: none !important; }
.psg-cover-tools { display:flex; flex-wrap:wrap; gap:10px; align-items:center; }
.psg-cover-tools .psg-pick { margin:0; cursor:pointer; }
.psg-file-input { position:absolute; width:1px; height:1px; opacity:0; overflow:hidden; }
.psg-cover-tools:focus-within .psg-pick { outline:2px solid var(--psg-blue); outline-offset:3px; }
.psg-crop-panel { display:grid; grid-template-columns:minmax(0, 260px) minmax(0,1fr); gap:20px; align-items:center; margin-top:16px; padding:16px; border-radius:18px; background:#e7edf7; }
#psgCropCanvas { display:block; width:100%; max-width:260px; aspect-ratio:1; border-radius:50%; border:3px solid var(--psg-blue); touch-action:none; cursor:grab; background:#fff; }
#psgCropCanvas:active { cursor:grabbing; }
.psg-crop-controls { min-width:0; }
.psg-crop-controls label { display:flex; justify-content:space-between; margin:7px 0 4px; }
.psg-crop-controls input[type=range] { width:100%; accent-color:var(--psg-blue); margin:0 0 9px; }
.psg-crop-controls button { margin:4px 5px 0 0; }
.psg-cover-url { margin-top:15px; font-size:13px; }
.psg-cover-url summary { color:var(--psg-blue); cursor:pointer; margin-bottom:8px; }
.psg-cover-message { margin:10px 0 0; font-size:13px; color:var(--psg-red); }
@media(max-width:700px) {
    .psg-crop-panel { grid-template-columns:1fr; padding:12px; gap:12px; }
    #psgCropCanvas { margin:auto; }
}

</style>

</head>

<body>

<?php require __DIR__ . '/../includes/sidebar.php'; ?>

<div class="main-content">

<?php require __DIR__ . '/../includes/topbar.php'; ?>

<main class="psg-page">

<div class="psg-shell">


    <!-- HEADER -->

    <header class="psg-header">

        <div class="psg-heading">

            <div class="psg-heading-icon">

                <i class="fa-solid fa-circle-notch"></i>

            </div>

            <div>

                <h1>Status Circles</h1>

                <p>PJMC Status</p>

            </div>

        </div>

        <a href="status_manager.php"
           class="psg-button">

            <i class="fa-solid fa-arrow-left"></i>

            Dashboard

        </a>

    </header>


    <!-- FLASH -->

    <?php if (is_array($flash)): ?>

        <div class="psg-message <?= psgEscape(
            $flash['type'] ?? ''
        ) ?>"
             role="status">

            <?= psgEscape(
                $flash['message'] ?? ''
            ) ?>

        </div>

    <?php endif; ?>


    <?php if ($loadError): ?>

        <div class="psg-message error">

            Unable to load circles.
            Refresh the page and try again.

        </div>

    <?php else: ?>


    <!-- CIRCLE STATISTICS -->

    <section class="psg-stats">

        <div class="psg-stat">

            <span>Total Circles</span>

            <strong><?= $total ?></strong>

        </div>

        <div class="psg-stat">

            <span>Enabled</span>

            <strong style="color:#258e6b">

                <?= $activeCount ?>

            </strong>

        </div>

        <div class="psg-stat">

            <span>Pinned</span>

            <strong style="color:#8969c5">

                <?= $pinnedCount ?>

            </strong>

        </div>

        <div class="psg-stat">

            <span>Sync Pending</span>

            <strong style="color:#b58239">

                <?= $pendingCount ?>

            </strong>

        </div>

    </section>


    <?php if ($cleanupCount === null): ?>
        <div class="psg-message warning">Cover cleanup queue unavailable. Install the cleanup table before changing covers.</div>
    <?php elseif ($cleanupCount > 0): ?>
        <section class="psg-panel" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
            <div>
                <strong>Retired covers: <?= $cleanupCount ?></strong>
                <div style="font-size:12px;color:var(--psg-muted);margin-top:5px">Cleanup after synchronization and a 24-hour grace period.</div>
            </div>
            <form method="POST" action="status_groups.php" class="psg-submit-form">
                <input type="hidden" name="csrf_token" value="<?= psgEscape($csrf) ?>">
                <input type="hidden" name="action" value="cleanup">
                <button type="submit" class="psg-button"><i class="fa-solid fa-broom"></i> Clean up</button>
            </form>
        </section>
    <?php endif; ?>

    <!-- CREATE / EDIT FORM -->

    <section class="psg-panel"
             id="circleForm">

        <h2>

            <?= $edit !== null

                ? 'Edit Circle'

                : 'Create Circle'

            ?>

        </h2>


        <!-- LIVE COVER PREVIEW -->

        <div class="psg-preview">

            <div class="psg-preview-inner">

                <div class="psg-avatar large live">

                    <div class="psg-avatar-inner">

                        <span id="psgPreviewInitial">

                            <?= psgEscape(
                                psgInitial(
                                    (string)($edit['name'] ?? 'P')
                                )
                            ) ?>

                        </span>

                        <img id="psgPreviewImage"
                             alt=""
                             referrerpolicy="no-referrer"
                             hidden>

                    </div>

                </div>

                <span id="psgPreviewName">

                    <?= psgEscape(
                        $edit['name'] ?? 'Circle Name'
                    ) ?>

                </span>

            </div>

        </div>


        <form method="POST"
              action="status_groups.php"
              enctype="multipart/form-data"
              id="psgCircleSaveForm"
              class="psg-submit-form">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= psgEscape($csrf) ?>">

            <input type="hidden"
                   name="action"
                   value="save">

            <input type="hidden"
                   name="id"
                   value="<?= (int)($edit['id'] ?? 0) ?>">

            <input type="hidden"
                   name="revision"
                   value="<?= (int)($edit['revision'] ?? 0) ?>">


            <div class="psg-form-grid">

                <div class="psg-field">

                    <label for="psgName">

                        Circle Name

                    </label>

                    <input class="psg-input"
                           type="text"
                           id="psgName"
                           name="name"
                           maxlength="100"
                           value="<?= psgEscape(
                               $edit['name'] ?? ''
                           ) ?>"
                           placeholder="Enter circle name"
                           required>

                </div>


                <div class="psg-field">

                    <label for="psgOrder">

                        Display Order

                    </label>

                    <input class="psg-input"
                           type="number"
                           id="psgOrder"
                           name="sort_order"
                           min="0"
                           max="1000000"
                           value="<?= (int)(
                               $edit['sort_order']
                               ?? $nextOrder
                           ) ?>"
                           required>

                </div>


                <div class="psg-field psg-full">
                    <label for="psgCoverFile">Cover Photo</label>
                    <div class="psg-cover-tools">
                        <label class="psg-button psg-pick" for="psgCoverFile">
                            <i class="fa-solid fa-image" aria-hidden="true"></i> Choose Photo
                        </label>
                        <input type="file" id="psgCoverFile" name="cover_file"
                               accept="image/jpeg,image/png,image/webp" class="psg-file-input">
                        <button type="button" class="psg-button" id="psgCoverRemove">
                            <i class="fa-regular fa-trash-can" aria-hidden="true"></i> Remove
                        </button>
                    </div>
                    <div id="psgCropPanel" class="psg-crop-panel" hidden>
                        <canvas id="psgCropCanvas" width="512" height="512"
                                aria-label="Cover crop preview. Drag to reposition or use the sliders."></canvas>
                        <div class="psg-crop-controls">
                            <label for="psgCropZoom">Zoom <output id="psgZoomValue">1.0×</output></label>
                            <input type="range" id="psgCropZoom" min="1" max="4" step="0.05" value="1">
                            <label for="psgCropX">Horizontal position</label>
                            <input type="range" id="psgCropX" min="0" max="100" value="50">
                            <label for="psgCropY">Vertical position</label>
                            <input type="range" id="psgCropY" min="0" max="100" value="50">
                            <button type="button" class="psg-button" id="psgCropReset">Reset</button>
                            <button type="button" class="psg-button" id="psgCropCancel">Cancel Photo</button>
                        </div>
                    </div>
                    <p id="psgCoverMessage" class="psg-cover-message" role="status" aria-live="polite" hidden></p>
                    <details class="psg-cover-url">
                        <summary>Use image URL</summary>
                        <label for="psgCover">HTTPS Image URL</label>
                        <input class="psg-input" type="url" id="psgCover" name="cover_url"
                               maxlength="2048" value="<?= psgEscape($edit['cover_url'] ?? '') ?>"
                               placeholder="https://">
                    </details>
                </div>


                <div class="psg-switch-row">

                    <span>

                        <i class="fa-regular fa-eye"></i>

                        Enabled

                    </span>

                    <label class="psg-switch">

                        <input type="checkbox"
                               name="is_active"
                               value="1"
                               aria-label="Enable circle"
                               <?= (int)($edit['is_active'] ?? 1) === 1
                                   ? 'checked'
                                   : '' ?>>

                        <span class="psg-track"></span>

                    </label>

                </div>


                <div class="psg-switch-row">

                    <span>

                        <i class="fa-solid fa-thumbtack"></i>

                        Pin Circle

                    </span>

                    <label class="psg-switch">

                        <input type="checkbox"
                               name="is_pinned"
                               value="1"
                               aria-label="Pin circle"
                               <?= (int)($edit['is_pinned'] ?? 0) === 1
                                   ? 'checked'
                                   : '' ?>>

                        <span class="psg-track"></span>

                    </label>

                </div>

            </div>


            <div class="psg-form-actions">

                <?php if ($edit !== null): ?>

                    <a href="status_groups.php"
                       class="psg-button">

                        Cancel

                    </a>

                <?php endif; ?>

                <button type="submit"
                        class="psg-button psg-primary">

                    <i class="fa-solid <?= $edit !== null
                        ? 'fa-check'
                        : 'fa-plus' ?>"></i>

                    <?= $edit !== null

                        ? 'Save Changes'

                        : 'Create Circle'

                    ?>

                </button>

            </div>

        </form>

    </section>


    <!-- EXISTING CIRCLES -->

    <section class="psg-panel">

        <h2>Manage Circles</h2>

        <?php if (empty($circles)): ?>

            <div class="psg-empty">

                <i class="fa-solid fa-circle-notch"></i>

                No circles created yet.

            </div>

        <?php else: ?>

        <div class="psg-list">

            <?php foreach ($circles as $circle): ?>

                <?php

                $id = (int)$circle['id'];

                $revision = (int)$circle['revision'];

                $deleted =
                    !empty($circle['deleted_at']);

                $active =
                    (int)$circle['is_active'] === 1
                    && !$deleted;

                $pinned =
                    (int)$circle['is_pinned'] === 1;

                $synced =
                    psgIsSynced($circle);

                ?>

                <article class="psg-item <?= $deleted
                    ? 'deleted'
                    : '' ?>">

                    <!-- CIRCLE COVER -->

                    <div class="psg-avatar <?= $active
                        ? 'live'
                        : '' ?>">

                        <div class="psg-avatar-inner">

                            <?= psgEscape(
                                psgInitial(
                                    (string)$circle['name']
                                )
                            ) ?>

                            <?php if (
                                !$deleted
                                && !empty($circle['cover_url'])
                            ): ?>

                                <img src="<?= psgEscape(
                                    $circle['cover_url']
                                ) ?>"
                                     alt=""
                                     loading="lazy"
                                     referrerpolicy="no-referrer"
                                     class="psg-cover-image">

                            <?php endif; ?>

                        </div>

                    </div>


                    <!-- CIRCLE DETAILS -->

                    <div class="psg-item-info">

                        <div class="psg-item-name">

                            <?= psgEscape(
                                $circle['name']
                            ) ?>

                            <?php if ($pinned && !$deleted): ?>

                                <i class="fa-solid fa-thumbtack"
                                   style="color:#8969c5"
                                   title="Pinned"></i>

                            <?php endif; ?>

                            <span class="psg-state <?= $deleted
                                ? 'red'
                                : ($active ? 'green' : 'gray') ?>">

                                <?= $deleted

                                    ? 'Deleted'

                                    : ($active
                                        ? 'Enabled'
                                        : 'Hidden')

                                ?>

                            </span>

                        </div>

                        <div class="psg-item-meta">

                            <span>

                                Order: <?= (int)$circle['sort_order'] ?>

                            </span>

                            <span>·</span>

                            <span>

                                <?= (int)$circle['item_count'] ?>

                                status

                            </span>

                            <?php if (!$synced): ?>

                                <span class="psg-state orange">

                                    Sync pending

                                </span>

                            <?php endif; ?>

                        </div>

                    </div>


                    <!-- CIRCLE ACTIONS -->

                    <div class="psg-actions">

                        <?php if (!$deleted): ?>


                            <!-- EDIT -->

                            <a href="status_groups.php?edit=<?= $id ?>#circleForm"
                               class="psg-icon-button"
                               title="Edit circle"
                               aria-label="Edit circle">

                                <i class="fa-solid fa-pen"></i>

                            </a>


                            <!-- PIN / UNPIN -->

                            <form method="POST"
                                  class="psg-submit-form">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= psgEscape($csrf) ?>">

                                <input type="hidden"
                                       name="id"
                                       value="<?= $id ?>">

                                <input type="hidden"
                                       name="revision"
                                       value="<?= $revision ?>">

                                <input type="hidden"
                                       name="action"
                                       value="<?= $pinned
                                           ? 'unpin'
                                           : 'pin' ?>">

                                <button type="submit"
                                        class="psg-icon-button <?= $pinned
                                            ? 'pinned'
                                            : '' ?>"
                                        title="<?= $pinned
                                            ? 'Unpin circle'
                                            : 'Pin circle' ?>"
                                        aria-label="<?= $pinned
                                            ? 'Unpin circle'
                                            : 'Pin circle' ?>">

                                    <i class="fa-solid fa-thumbtack"></i>

                                </button>

                            </form>


                            <!-- SHOW / HIDE -->

                            <form method="POST"
                                  class="psg-submit-form">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= psgEscape($csrf) ?>">

                                <input type="hidden"
                                       name="id"
                                       value="<?= $id ?>">

                                <input type="hidden"
                                       name="revision"
                                       value="<?= $revision ?>">

                                <input type="hidden"
                                       name="action"
                                       value="<?= $active
                                           ? 'hide'
                                           : 'show' ?>">

                                <button type="submit"
                                        class="psg-icon-button"
                                        title="<?= $active
                                            ? 'Hide circle'
                                            : 'Show circle' ?>"
                                        aria-label="<?= $active
                                            ? 'Hide circle'
                                            : 'Show circle' ?>">

                                    <i class="fa-solid <?= $active

                                        ? 'fa-eye-slash'

                                        : 'fa-eye'

                                    ?>"></i>

                                </button>

                            </form>


                            <!-- DELETE -->

                            <button type="button"
                                    class="psg-icon-button danger psg-delete-trigger"
                                    data-id="<?= $id ?>"
                                    data-revision="<?= $revision ?>"
                                    data-name="<?= psgEscape(
                                        $circle['name']
                                    ) ?>"
                                    title="Delete circle"
                                    aria-label="Delete circle">

                                <i class="fa-solid fa-trash"></i>

                            </button>

                        <?php endif; ?>


                        <!-- RETRY FAILED SYNC -->

                        <?php if (!$synced): ?>

                            <form method="POST"
                                  class="psg-submit-form">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= psgEscape($csrf) ?>">

                                <input type="hidden"
                                       name="id"
                                       value="<?= $id ?>">

                                <input type="hidden"
                                       name="action"
                                       value="sync">

                                <button type="submit"
                                        class="psg-icon-button retry"
                                        title="Retry synchronization"
                                        aria-label="Retry synchronization">

                                    <i class="fa-solid fa-rotate"></i>

                                </button>

                            </form>

                        <?php endif; ?>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

        <?php endif; ?>

    </section>

    <?php endif; ?>


    <!-- DELETE DIALOG -->

    <dialog class="psg-dialog"
            id="psgDeleteDialog">

        <div class="psg-dialog-icon">

            <i class="fa-solid fa-trash"></i>

        </div>

        <h3>Delete Circle?</h3>

        <p id="psgDeleteName"></p>

        <p>

            This circle will be removed from Status.
            Existing records will be retained.

        </p>

        <form method="POST"
              action="status_groups.php"
              class="psg-submit-form">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= psgEscape($csrf) ?>">

            <input type="hidden"
                   name="action"
                   value="delete">

            <input type="hidden"
                   name="id"
                   id="psgDeleteId">

            <input type="hidden"
                   name="revision"
                   id="psgDeleteRevision">

            <div class="psg-dialog-actions">

                <button type="button"
                        class="psg-button"
                        id="psgDeleteCancel">

                    Cancel

                </button>

                <button type="submit"
                        class="psg-button psg-delete-button">

                    Delete

                </button>

            </div>

        </form>

    </dialog>


    <footer class="psg-footer">

        PJMC · Status Circles

    </footer>

</div>

</main>

</div>


<script>

(function () {

    'use strict';

    const nameInput =
        document.getElementById('psgName');

    const coverInput =
        document.getElementById('psgCover');

    const previewImage =
        document.getElementById('psgPreviewImage');

    const previewName =
        document.getElementById('psgPreviewName');

    const previewInitial =
        document.getElementById('psgPreviewInitial');


    /* =================================================
       CIRCLE NAME PREVIEW
       ================================================= */

    function updateName() {

        if (!nameInput || !previewName) return;

        const value =
            nameInput.value.trim();

        previewName.textContent =
            value || 'Circle Name';

        previewInitial.textContent =
            Array.from(value)[0]?.toUpperCase()
            || 'P';

    }


    /* =================================================
       COVER PHOTO PREVIEW
       ================================================= */

    function updateCover() {

        if (!coverInput || !previewImage) return;

        const value =
            coverInput.value.trim();

        previewImage.hidden = true;

        previewImage.removeAttribute('src');

        if (!value) return;

        try {

            const url = new URL(value);

            if (
                url.protocol !== 'https:'
                || url.username
                || url.password
            ) {
                return;
            }

            previewImage.src = url.href;

        } catch (error) {

            previewImage.hidden = true;

        }

    }

    if (previewImage) {

        previewImage.addEventListener(
            'load',
            function () {

                previewImage.hidden = false;

            }
        );

        previewImage.addEventListener(
            'error',
            function () {

                previewImage.hidden = true;

            }
        );

    }

    if (nameInput) {

        nameInput.addEventListener(
            'input',
            updateName
        );

    }

    if (coverInput) {

        coverInput.addEventListener(
            'change',
            function () { if (!sourceImage && !loadingPhoto) updateCover(); }
        );

    }

    updateName();

    updateCover();


    /* Cover upload / crop editor. The server revalidates every image. */
    const saveForm = document.getElementById('psgCircleSaveForm');
    const fileInput = document.getElementById('psgCoverFile');
    const cropPanel = document.getElementById('psgCropPanel');
    const canvas = document.getElementById('psgCropCanvas');
    const coverMessage = document.getElementById('psgCoverMessage');
    const zoomInput = document.getElementById('psgCropZoom');
    const xInput = document.getElementById('psgCropX');
    const yInput = document.getElementById('psgCropY');
    const zoomValue = document.getElementById('psgZoomValue');
    let sourceImage = null;
    let selectionVersion = 0;
    let loadingPhoto = false;
    let submitting = false;
    let drag = null;

    function coverError(message = '') {
        if (!coverMessage) return;
        coverMessage.textContent = message;
        coverMessage.hidden = !message;
    }

    function cropGeometry() {
        const width = sourceImage.naturalWidth;
        const height = sourceImage.naturalHeight;
        const size = Math.min(width, height) / Number(zoomInput.value);
        return {size, maxX: width - size, maxY: height - size,
            x: (width - size) * Number(xInput.value) / 100,
            y: (height - size) * Number(yInput.value) / 100};
    }

    function renderCrop() {
        if (!sourceImage) return;
        const c = cropGeometry();
        const ctx = canvas.getContext('2d', {alpha:false});
        if (!ctx) throw new Error('Crop editor is unavailable.');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(sourceImage, c.x, c.y, c.size, c.size,
            0, 0, canvas.width, canvas.height);
        zoomValue.textContent = Number(zoomInput.value).toFixed(1) + '×';
        xInput.disabled = c.maxX < 0.01;
        yInput.disabled = c.maxY < 0.01;
        previewImage.src = canvas.toDataURL('image/jpeg', 0.80);
    }

    function resetCrop() {
        zoomInput.value = '1';
        xInput.value = yInput.value = '50';
        renderCrop();
    }

    function cancelPhoto(removeCover = false) {
        selectionVersion++;
        loadingPhoto = false;
        sourceImage = null;
        drag = null;
        fileInput.value = '';
        cropPanel.hidden = true;
        if (removeCover) coverInput.value = '';
        coverError();
        updateCover();
    }

    if (saveForm && fileInput && canvas) {
        fileInput.addEventListener('change', async () => {
            const version = ++selectionVersion;
            const file = fileInput.files && fileInput.files[0];
            sourceImage = null;
            loadingPhoto = false;
            cropPanel.hidden = true;
            coverError();
            updateCover();
            if (!file) return;
            if (file.size > 20 * 1024 * 1024 || file.size === 0) {
                cancelPhoto();
                coverError('Choose a photo up to 20 MB.');
                return;
            }
            if (!/^(image\/(jpeg|png|webp))$/i.test(file.type)
                && !/\.(jpe?g|png|webp)$/i.test(file.name)) {
                cancelPhoto();
                coverError('Choose a JPG, PNG or WEBP photo.');
                return;
            }
            loadingPhoto = true;
            const objectUrl = URL.createObjectURL(file);
            try {
                const image = new Image();
                await new Promise((resolve, reject) => {
                    image.onload = resolve;
                    image.onerror = () => reject(new Error('Unable to open photo.'));
                    image.src = objectUrl;
                });
                if (version !== selectionVersion) return;
                if (!image.naturalWidth || !image.naturalHeight
                    || image.naturalWidth * image.naturalHeight > 40000000) {
                    throw new Error('Choose a photo below 40 megapixels.');
                }
                sourceImage = image;
                cropPanel.hidden = false;
                resetCrop();
            } catch (error) {
                if (version === selectionVersion) {
                    cancelPhoto();
                    coverError(error.message || 'Unable to open photo.');
                }
            } finally {
                URL.revokeObjectURL(objectUrl);
                if (version === selectionVersion) loadingPhoto = false;
            }
        });

        [zoomInput, xInput, yInput].forEach(input => input.addEventListener('input', renderCrop));
        document.getElementById('psgCropReset').addEventListener('click', resetCrop);
        document.getElementById('psgCropCancel').addEventListener('click', () => cancelPhoto());
        document.getElementById('psgCoverRemove').addEventListener('click', () => cancelPhoto(true));
        coverInput.addEventListener('input', () => {
            if (fileInput.files.length || loadingPhoto || sourceImage) cancelPhoto();
        });

        canvas.addEventListener('pointerdown', event => {
            if (!sourceImage || drag !== null) return;
            const c = cropGeometry();
            drag = {id:event.pointerId, x:event.clientX, y:event.clientY,
                startX:c.x, startY:c.y};
            canvas.setPointerCapture(event.pointerId);
        });
        canvas.addEventListener('pointermove', event => {
            if (!drag || drag.id !== event.pointerId || !sourceImage) return;
            const c = cropGeometry();
            const scale = c.size / Math.max(1, canvas.getBoundingClientRect().width - 6);
            const clamp = v => Math.max(0, Math.min(100, v));
            if (c.maxX > 0) xInput.value = String(clamp((drag.startX - (event.clientX - drag.x) * scale) / c.maxX * 100));
            if (c.maxY > 0) yInput.value = String(clamp((drag.startY - (event.clientY - drag.y) * scale) / c.maxY * 100));
            renderCrop();
        });
        ['pointerup','pointercancel','lostpointercapture'].forEach(type => {
            canvas.addEventListener(type, event => { if (drag && drag.id === event.pointerId) drag = null; });
        });

        saveForm.addEventListener('submit', async event => {
            if (submitting) { event.preventDefault(); return; }
            if (loadingPhoto) {
                event.preventDefault();
                coverError('Photo is loading. Try again.');
                return;
            }
            if (!sourceImage) return; // normal URL / no cover submission
            event.preventDefault();
            submitting = true;
            const controls = Array.from(saveForm.querySelectorAll('button, input'));
            const disabled = controls.map(control => control.disabled);
            // Prevent edits while encoding, without losing successful form fields.
            controls.forEach(control => { control.disabled = true; });
            coverError();
            try {
                renderCrop();
                const blob = await new Promise((resolve, reject) => {
                    canvas.toBlob(value => value ? resolve(value) : reject(new Error('Unable to prepare photo.')), 'image/jpeg', 0.91);
                });
                const transfer = new DataTransfer();
                transfer.items.add(new File([blob], 'cover.jpg', {type:'image/jpeg'}));
                fileInput.files = transfer.files;
                if (fileInput.files.length !== 1 || fileInput.files[0].name !== 'cover.jpg') {
                    throw new Error('Unable to attach cropped photo.');
                }
                controls.forEach((control, index) => { control.disabled = disabled[index]; });
                saveForm.querySelectorAll('button[type="submit"]').forEach(button => { button.disabled = true; });
                HTMLFormElement.prototype.submit.call(saveForm);
            } catch (error) {
                controls.forEach((control, index) => { control.disabled = disabled[index]; });
                submitting = false;
                coverError('Unable to prepare cropped photo. Try another browser or photo.');
            }
        });
    }

    /* =================================================
       BROKEN IMAGE FALLBACK
       ================================================= */

    document.querySelectorAll(
        '.psg-cover-image'
    ).forEach(image => {

        function hideBrokenImage() {

            image.hidden = true;

        }

        image.addEventListener(
            'error',
            hideBrokenImage
        );

        if (
            image.complete
            && !image.naturalWidth
        ) {

            hideBrokenImage();

        }

    });


    /* =================================================
       DELETE CONFIRMATION
       ================================================= */

    const dialog =
        document.getElementById(
            'psgDeleteDialog'
        );

    document.querySelectorAll(
        '.psg-delete-trigger'
    ).forEach(button => {

        button.addEventListener(
            'click',
            function () {

                document.getElementById(
                    'psgDeleteId'
                ).value = button.dataset.id;

                document.getElementById(
                    'psgDeleteRevision'
                ).value = button.dataset.revision;

                document.getElementById(
                    'psgDeleteName'
                ).textContent =
                    button.dataset.name;

                if (
                    typeof dialog.showModal
                    === 'function'
                ) {

                    dialog.showModal();

                } else if (
                    confirm(
                        'Delete ' + button.dataset.name + '?'
                    )
                ) {

                    dialog.querySelector(
                        'form'
                    ).requestSubmit();

                }

            }
        );

    });

    document.getElementById(
        'psgDeleteCancel'
    ).addEventListener(
        'click',
        function () {

            dialog.close();

        }
    );


    /* =================================================
       PREVENT DUPLICATE FORM SUBMISSION
       ================================================= */

    document.querySelectorAll(
        '.psg-submit-form'
    ).forEach(form => {

        form.addEventListener(
            'submit',
            function (event) {

                if (event.defaultPrevented) return;

                form.querySelectorAll(
                    'button[type="submit"]'
                ).forEach(button => {

                    button.disabled = true;

                });

            }
        );

    });

})();

</script>

</body>

</html>
