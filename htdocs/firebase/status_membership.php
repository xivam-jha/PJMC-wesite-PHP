<?php

declare(strict_types=1);

/*
 * PJMC Native Status System
 * Part 18D.2C.2
 * Membership Verification & Sync Engine
 */

if (!defined('PJMC_STATUS_INTERNAL')) {
    http_response_code(403);
    exit;
}

require_once dirname(__DIR__)
    . '/admin/notifications/firebase_notification.php';

if (!defined('PJMC_STATUS_REVISION_INTERNAL')) define('PJMC_STATUS_REVISION_INTERNAL', true);
require_once dirname(__DIR__) . '/admin/status/status_revision.php';


/* =====================================================
   STUDENT UID
   ===================================================== */

function pjmcStatusStudentUid(int $studentId): string
{
    if ($studentId <= 0) {
        throw new InvalidArgumentException(
            'Invalid student identity.'
        );
    }

    return 'student_' . $studentId;
}


/* =====================================================
   FIRESTORE DOCUMENT NAME
   ===================================================== */

function pjmcStatusMemberName(int $studentId): string
{
    return
        'projects/pjmc-live-chat'
        . '/databases/(default)/documents'
        . '/pjmc_status_members/'
        . pjmcStatusStudentUid($studentId);
}


/* =====================================================
   NORMALIZE CLASS
   ===================================================== */

function pjmcStatusNormalizeClass($value): string
{
    return trim((string) $value);
}


/* =====================================================
   LOAD VERIFIED STUDENT
   ===================================================== */

function pjmcStatusLoadStudent(
    PDO $conn,
    int $studentId,
    bool $lock = false
): ?array {

    if ($studentId <= 0) {
        return null;
    }

    $sql = "
        SELECT
            id,
            class,
            status,
            approval_status
        FROM students
        WHERE id = ?
        LIMIT 1
    ";

    if ($lock) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $conn->prepare($sql);

    $stmt->execute([$studentId]);

    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    return is_array($student)
        ? $student
        : null;
}


/* =====================================================
   ACCOUNT ELIGIBILITY
   ===================================================== */

function pjmcStatusStudentEligible(
    ?array $student
): bool {

    if ($student === null) {
        return false;
    }

    $approval = strtolower(
        trim(
            (string) (
                $student['approval_status'] ?? ''
            )
        )
    );

    $accountStatus = strtolower(
        trim(
            (string) (
                $student['status'] ?? ''
            )
        )
    );

    $studentClass = pjmcStatusNormalizeClass(
        $student['class'] ?? ''
    );

    return $approval === 'approved'
        && $accountStatus === 'active'
        && $studentClass !== '';
}


/* =====================================================
   BUILD MEMBERSHIP DOCUMENT
   ===================================================== */

function pjmcStatusMembershipFields(
    int $studentId,
    ?array $student,
    int $revision = 1
): array {

    $eligible = pjmcStatusStudentEligible(
        $student
    );

    $studentClass = $eligible
        ? pjmcStatusNormalizeClass(
            $student['class'] ?? ''
        )
        : '';

    return [

        'studentUid' => [
            'stringValue' =>
                pjmcStatusStudentUid($studentId)
        ],

        'studentId' => [
            'integerValue' =>
                (string) $studentId
        ],

        'studentClass' => [
            'stringValue' => $studentClass
        ],

        'isActive' => [
            'booleanValue' => $eligible
        ],

        'revision' => [
            'integerValue' =>
                (string) $revision
        ],

        'schemaVersion' => [
            'integerValue' => '1'
        ]

    ];
}


/* =====================================================
   ENSURE MEMBERSHIP QUEUE ENTRY
   ===================================================== */

function pjmcStatusEnsureQueue(
    PDO $conn,
    int $studentId
): void {

    if ($studentId <= 0) {
        throw new InvalidArgumentException(
            'Invalid member identity.'
        );
    }

    $stmt = $conn->prepare("
        INSERT IGNORE INTO
            pjmc_status_membership_outbox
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
    ");

    $stmt->execute([$studentId]);
}


/* =====================================================
   LOCK QUEUE ENTRY
   ===================================================== */

function pjmcStatusLockQueue(
    PDO $conn,
    int $studentId
): array {

    $stmt = $conn->prepare("
        SELECT
            member_id,
            revision,
            applied_revision,
            attempts,
            next_retry_at
        FROM pjmc_status_membership_outbox
        WHERE member_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([$studentId]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    if (!is_array($row)) {
        throw new RuntimeException(
            'Membership queue entry unavailable.'
        );
    }

    return $row;
}


/* =====================================================
   LOAD CURRENT FIRESTORE DOCUMENT
   ===================================================== */

function pjmcStatusReadRemoteMember(
    int $studentId
): ?array {

    $name = pjmcStatusMemberName($studentId);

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
                empty(
                    $entry['found']['updateTime']
                )
            ) {

                throw new RuntimeException(
                    'Membership update time missing.'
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
        'Incomplete membership lookup.'
    );
}


/* =====================================================
   WRITE MEMBERSHIP TO FIRESTORE
   ===================================================== */

function pjmcStatusWriteMembership(
    int $studentId,
    array $fields,
    int $revision
): void {

    $name = pjmcStatusMemberName($studentId);

    $remote = pjmcStatusReadRemoteMember(
        $studentId
    );

    if ($remote !== null) {

        $remoteRevision = (int) (
            $remote['fields']['revision']['integerValue']
            ?? 0
        );

        if ($remoteRevision > $revision) {

            throw new RuntimeException(
                'Remote membership revision is newer.'
            );

        }
    }

    $write = [

        'update' => [

            'name' => $name,

            'fields' => $fields

        ],

        'updateTransforms' => [

            [

                'fieldPath' => 'updatedAt',

                'setToServerValue' => 'REQUEST_TIME'

            ]

        ]

    ];

    /*
     * Prevent an older write from overwriting
     * a newer Firestore document.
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
            'Membership sync not confirmed.'
        );

    }
}


/* =====================================================
   MARK MEMBERSHIP SYNC SUCCESS
   ===================================================== */

function pjmcStatusMarkSynced(
    PDO $conn,
    int $studentId,
    int $revision
): void {

    $stmt = $conn->prepare("
        UPDATE pjmc_status_membership_outbox
        SET

            applied_revision = ?,

            attempts = 0,

            last_error = NULL,

            next_retry_at = NULL,

            synced_at = UTC_TIMESTAMP()

        WHERE

            member_id = ?

            AND revision = ?

            AND applied_revision < revision
    ");

    $stmt->execute([

        $revision,

        $studentId,

        $revision

    ]);

    if ($stmt->rowCount() !== 1) {

        throw new RuntimeException(
            'Membership revision changed.'
        );

    }
}


/* =====================================================
   MARK MEMBERSHIP SYNC FAILURE
   ===================================================== */

function pjmcStatusMarkFailed(
    PDO $conn,
    int $studentId,
    int $revision,
    int $attempts
): void {

    $delay = min(

        3600,

        60 * (2 ** min(6, max(0, $attempts)))

    );

    $nextRetry = gmdate(

        'Y-m-d H:i:s',

        time() + (int) $delay

    );

    $stmt = $conn->prepare("
        UPDATE pjmc_status_membership_outbox
        SET

            attempts = attempts + 1,

            last_error = ?,

            next_retry_at = ?

        WHERE

            member_id = ?

            AND revision = ?

            AND applied_revision < revision
    ");

    $stmt->execute([

        'Membership sync unconfirmed.',

        $nextRetry,

        $studentId,

        $revision

    ]);
}


/* =====================================================
   BUILD SYNC RESPONSE
   ===================================================== */

function pjmcStatusMembershipResult(
    int $studentId,
    array $fields,
    int $revision,
    bool $success,
    string $state
): array {

    return [

        'success' => $success,

        'state' => $state,

        'studentUid' =>
            pjmcStatusStudentUid($studentId),

        'studentId' => $studentId,

        'studentClass' =>
            $fields['studentClass']['stringValue'],

        'isActive' =>
            $fields['isActive']['booleanValue'],

        'revision' => $revision

    ];
}


/* =====================================================
   MAIN MEMBERSHIP SYNC ENGINE
   ===================================================== */

function pjmcStatusSyncMembership(
    PDO $conn,
    int $studentId,
    bool $force = false
): array {

    if ($studentId <= 0) {

        throw new InvalidArgumentException(
            'Invalid student identity.'
        );

    }

    if ($conn->inTransaction()) {

        throw new RuntimeException(
            'Membership sync requires a committed student update.'
        );

    }

    try {

        $conn->beginTransaction();

        /*
         * Lock order:
         * Student first, membership queue second.
         *
         * Matches the order used by student updates
         * and database triggers.
         */

        $student = pjmcStatusLoadStudent(

            $conn,

            $studentId,

            true

        );

        pjmcStatusEnsureQueue(

            $conn,

            $studentId

        );

        $queue = pjmcStatusLockQueue(

            $conn,

            $studentId

        );

        $revision = (int) $queue['revision'];

        $applied = (int) $queue['applied_revision'];

        $attempts = (int) $queue['attempts'];

        $fields = pjmcStatusMembershipFields(

            $studentId,

            $student,

            $revision

        );


        /* Already synchronized. */

        if ($applied === $revision) {

            $conn->commit();

            return pjmcStatusMembershipResult(

                $studentId,

                $fields,

                $revision,

                true,

                'already_synced'

            );

        }


        /* Retry cooldown. */

        $retryAt = $queue['next_retry_at'] ?? null;

        if (

            !$force

            && $retryAt !== null

            && $retryAt > gmdate('Y-m-d H:i:s')

        ) {

            $conn->commit();

            return pjmcStatusMembershipResult(

                $studentId,

                $fields,

                $revision,

                false,

                'retry_pending'

            );

        }


        // A revoked student is already ineligible in the SQL manifest.
        if ($fields['isActive']['booleanValue'] === false) {
            pjmcStatusRecordChange($conn, 'member', $studentId, $revision, 'withdraw');
        }

        /* Firestore synchronization. */

        try {

            pjmcStatusWriteMembership(

                $studentId,

                $fields,

                $revision

            );

        } catch (Throwable $error) {

            pjmcStatusMarkFailed(

                $conn,

                $studentId,

                $revision,

                $attempts

            );

            $conn->commit();

            error_log(
                'PJMC Status: Membership sync unconfirmed.'
            );

            return pjmcStatusMembershipResult(

                $studentId,

                $fields,

                $revision,

                false,

                'failed'

            );

        }


        /* Firestore acknowledged the write. */

        pjmcStatusMarkSynced(

            $conn,

            $studentId,

            $revision

        );

        if ($fields['isActive']['booleanValue'] === true) {
            pjmcStatusRecordChange($conn, 'member', $studentId, $revision, 'ready');
        }
        $conn->commit();

        return pjmcStatusMembershipResult(

            $studentId,

            $fields,

            $revision,

            true,

            'synced'

        );

    } catch (Throwable $error) {

        if ($conn->inTransaction()) {

            $conn->rollBack();

        }

        throw $error;

    }
}


/* =====================================================
   REVOKE STUDENT MEMBERSHIP
   ===================================================== */

function pjmcStatusRevokeMembership(
    int $studentId
): bool {

    global $conn;

    if (

        $studentId <= 0

        || !isset($conn)

        || !($conn instanceof PDO)

    ) {

        return false;

    }

    /*
     * Always use the current MySQL account state.
     * Never revoke using stale student information.
     */

    $result = pjmcStatusSyncMembership(

        $conn,

        $studentId,

        true

    );

    return

        ($result['success'] ?? false) === true

        && ($result['isActive'] ?? true) === false;

}


/* =====================================================
   GET MEMBERSHIP SYNC STATISTICS
   ===================================================== */

function pjmcStatusMembershipStats(
    PDO $conn
): array {

    $stmt = $conn->query("
        SELECT

            COUNT(*) AS total,

            COALESCE(
                SUM(revision > applied_revision),
                0
            ) AS pending,

            COALESCE(
                SUM(revision = applied_revision),
                0
            ) AS synced,

            COALESCE(
                SUM(
                    revision > applied_revision
                    AND last_error IS NOT NULL
                ),
                0
            ) AS failed

        FROM pjmc_status_membership_outbox
    ");

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    return [

        'total' => (int) ($row['total'] ?? 0),

        'pending' => (int) ($row['pending'] ?? 0),

        'synced' => (int) ($row['synced'] ?? 0),

        'failed' => (int) ($row['failed'] ?? 0)

    ];
}


/* =====================================================
   PROCESS PENDING MEMBERSHIP BATCH
   ===================================================== */

function pjmcStatusProcessMembershipQueue(
    PDO $conn,
    int $limit = 5
): array {

    $limit = max(1, min(10, $limit));

    $stmt = $conn->query("
        SELECT member_id

        FROM pjmc_status_membership_outbox

        WHERE

            revision > applied_revision

            AND (

                next_retry_at IS NULL

                OR next_retry_at <= UTC_TIMESTAMP()

            )

        ORDER BY

            attempts ASC,

            queued_at ASC,

            member_id ASC

        LIMIT " . $limit
    );

    $members = $stmt->fetchAll(
        PDO::FETCH_COLUMN
    );

    $stmt->closeCursor();

    $result = [

        'selected' => count($members),

        'synced' => 0,

        'failed' => 0,

        'skipped' => 0

    ];

    foreach ($members as $memberId) {

        try {

            $sync = pjmcStatusSyncMembership(

                $conn,

                (int) $memberId

            );

            if (

                ($sync['success'] ?? false) === true

            ) {

                $result['synced']++;

            } elseif (

                ($sync['state'] ?? '') === 'retry_pending'

            ) {

                $result['skipped']++;

            } else {

                $result['failed']++;

            }

        } catch (Throwable $error) {

            $result['failed']++;

            error_log(
                'PJMC Status: Membership batch failed.'
            );

            /*
             * Stop on an unexpected database or
             * transaction error.
             */

            break;

        }
    }

    return $result;
}