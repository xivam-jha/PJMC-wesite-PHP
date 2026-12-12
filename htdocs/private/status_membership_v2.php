<?php
declare(strict_types=1);

/* PJMC Status Membership Engine V2 — Part 3D.4A
 * private/status_membership_v2.php
 * Project: pjmc-status
 * Conditional writes, retry recovery and smart skip.
 */

if (isset($_SERVER['SCRIPT_FILENAME']) &&
    realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/status_firebase.php';

const PSM2_PROJECT = 'pjmc-status';
const PSM2_COLLECTION = 'pjmc_status_members';
const PSM2_SCHEMA_VERSION = 1;

function psm2ValidateStudentId(int $studentId): void
{
    if ($studentId <= 0) {
        throw new InvalidArgumentException('Invalid student identity.');
    }
}

function psm2StudentUid(int $studentId): string
{
    psm2ValidateStudentId($studentId);
    return 'student_' . $studentId;
}

function psm2DocumentName(int $studentId): string
{
    return pjmcStatusFsDocumentName(PSM2_COLLECTION, psm2StudentUid($studentId));
}

/* Lock the student before locking the membership record. */
function psm2LoadStudent(PDO $conn, int $studentId): ?array
{
    psm2ValidateStudentId($studentId);
    $stmt = $conn->prepare("
        SELECT id, class, status, approval_status
        FROM students WHERE id = ? LIMIT 1 FOR UPDATE
    ");
    $stmt->execute([$studentId]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return is_array($student) ? $student : null;
}

function psm2StudentEligible(?array $student): bool
{
    if ($student === null) {
        return false;
    }
    return trim((string) ($student['status'] ?? '')) === 'Active'
        && trim((string) ($student['approval_status'] ?? '')) === 'Approved'
        && trim((string) ($student['class'] ?? '')) !== '';
}

/* Keep the exact existing field order to preserve stored hashes. */
function psm2DesiredMembership(int $studentId, ?array $student): array
{
    $active = psm2StudentEligible($student);
    return [
        'studentUid' => psm2StudentUid($studentId),
        'studentId' => $studentId,
        'studentClass' => $active ? trim((string) $student['class']) : '',
        'isActive' => $active,
        'schemaVersion' => PSM2_SCHEMA_VERSION
    ];
}

function psm2MembershipHash(array $desired): string
{
    return hash('sha256', pjmcStatusFsJson($desired));
}

function psm2LockRecord(PDO $conn, int $studentId): ?array
{
    $stmt = $conn->prepare("
        SELECT student_id, revision, applied_revision, desired_hash,
               is_active, attempts, last_error, next_retry_at, synced_at
        FROM pjmc_status_membership_v2
        WHERE student_id = ? LIMIT 1 FOR UPDATE
    ");
    $stmt->execute([$studentId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return is_array($row) ? $row : null;
}

function psm2CreateRecord(
    PDO $conn, int $studentId, array $desired, string $hash
): void {
    $stmt = $conn->prepare("
        INSERT INTO pjmc_status_membership_v2
        (student_id, revision, applied_revision, desired_hash, is_active, attempts)
        VALUES (?, 1, 0, ?, ?, 0)
    ");
    $stmt->execute([$studentId, $hash, $desired['isActive'] ? 1 : 0]);
}

function psm2UpdateDesired(
    PDO $conn, int $studentId, array $desired, string $hash
): void {
    $stmt = $conn->prepare("
        UPDATE pjmc_status_membership_v2
        SET revision = revision + 1, desired_hash = ?, is_active = ?,
            attempts = 0, last_error = NULL, next_retry_at = NULL
        WHERE student_id = ?
    ");
    $stmt->execute([$hash, $desired['isActive'] ? 1 : 0, $studentId]);
}

/* Persist the pending revision before any remote operation. */
function psm2Prepare(PDO $conn, int $studentId): array
{
    psm2ValidateStudentId($studentId);
    if ($conn->inTransaction()) {
        throw new RuntimeException('Membership requires a committed transaction.');
    }
    try {
        $conn->beginTransaction();
        $student = psm2LoadStudent($conn, $studentId);
        $record = psm2LockRecord($conn, $studentId);
        if ($student === null && $record === null) {
            throw new RuntimeException('Student record not found.');
        }
        $desired = psm2DesiredMembership($studentId, $student);
        $hash = psm2MembershipHash($desired);
        if ($record === null) {
            psm2CreateRecord($conn, $studentId, $desired, $hash);
        } elseif (!hash_equals((string) $record['desired_hash'], $hash)) {
            psm2UpdateDesired($conn, $studentId, $desired, $hash);
        }
        $record = psm2LockRecord($conn, $studentId);
        if ($record === null) {
            throw new RuntimeException('Membership record unavailable.');
        }
        $conn->commit();
        return $record;
    } catch (Throwable $error) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $error;
    }
}

function psm2FirestoreFields(array $desired, int $revision): array
{
    return [
        'studentUid' => ['stringValue' => $desired['studentUid']],
        'studentId' => ['integerValue' => (string) $desired['studentId']],
        'studentClass' => ['stringValue' => $desired['studentClass']],
        'isActive' => ['booleanValue' => $desired['isActive']],
        'revision' => ['integerValue' => (string) $revision],
        'schemaVersion' => ['integerValue' => (string) PSM2_SCHEMA_VERSION]
    ];
}

/* Count requests, not Firebase billing or whole-project usage. */
function psm2EmptyUsage(): array
{
    return ['reads' => 0, 'attempted' => false, 'confirmed' => false];
}

/* Read exactly one document; explicit missing is not a network error. */
function psm2ReadRemoteMember(int $studentId): ?array
{
    $name = psm2DocumentName($studentId);
    $response = pjmcStatusFsRequest('POST', ':batchGet', ['documents' => [$name]]);
    if (!array_is_list($response)) {
        $response = [$response];
    }
    if (count($response) !== 1 || !is_array($response[0])) {
        throw new RuntimeException('Invalid membership read response.');
    }
    $entry = $response[0];
    if (($entry['missing'] ?? null) === $name && !isset($entry['found'])) {
        return null;
    }
    $doc = $entry['found'] ?? null;
    if (!is_array($doc) || ($doc['name'] ?? null) !== $name ||
        !is_array($doc['fields'] ?? null) ||
        !is_string($doc['updateTime'] ?? null) || $doc['updateTime'] === '') {
        throw new RuntimeException('Invalid remote membership document.');
    }
    return $doc;
}

function psm2RemoteRevision(array $doc): int
{
    $raw = $doc['fields']['revision']['integerValue'] ?? null;
    $revision = (is_string($raw) || is_int($raw))
        ? filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;
    if ($revision === false) {
        throw new RuntimeException('Invalid remote membership revision.');
    }
    return $revision;
}

function psm2RemoteMatches(array $doc, array $fields): bool
{
    foreach ($fields as $key => $value) {
        if (($doc['fields'][$key] ?? null) !== $value) {
            return false;
        }
    }
    return true;
}

/* Conditional commit. Never send a blind overwrite. */
function psm2WriteMembership(
    int $studentId, array $desired, int $revision, ?array &$usage = null
): void {
    $usage = psm2EmptyUsage();
    $fields = psm2FirestoreFields($desired, $revision);
    $usage['reads']++;
    $remote = psm2ReadRemoteMember($studentId);
    $condition = ['exists' => false];

    if ($remote !== null) {
        $remoteRevision = psm2RemoteRevision($remote);
        if ($remoteRevision > $revision) {
            throw new RuntimeException('Remote membership revision is newer.');
        }
        if ($remoteRevision === $revision) {
            if (!psm2RemoteMatches($remote, $fields)) {
                throw new RuntimeException('Remote membership revision conflict.');
            }
            // A previous commit succeeded; acknowledge without another write.
            return;
        }
        $condition = ['updateTime' => $remote['updateTime']];
    }

    $usage['attempted'] = true;
    $response = pjmcStatusFsCommit([[
        'update' => [
            'name' => psm2DocumentName($studentId),
            'fields' => $fields
        ],
        'updateMask' => ['fieldPaths' => array_keys($fields)],
        'currentDocument' => $condition,
        'updateTransforms' => [[
            'fieldPath' => 'updatedAt',
            'setToServerValue' => 'REQUEST_TIME'
        ]]
    ]]);
    if (!is_array($response['writeResults'] ?? null) ||
        count($response['writeResults']) !== 1 ||
        empty($response['writeResults'][0]['updateTime'])) {
        throw new RuntimeException('Membership write not confirmed.');
    }
    $usage['confirmed'] = true;
}

function psm2MarkSynced(PDO $conn, int $studentId, int $revision): void
{
    $stmt = $conn->prepare("
        UPDATE pjmc_status_membership_v2
        SET applied_revision = ?, attempts = 0, last_error = NULL,
            next_retry_at = NULL, synced_at = UTC_TIMESTAMP()
        WHERE student_id = ? AND revision = ? AND applied_revision < revision
    ");
    $stmt->execute([$revision, $studentId, $revision]);
    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException('Membership acknowledgement failed.');
    }
}

function psm2MarkFailed(
    PDO $conn, int $studentId, int $revision, int $attempts,
    string $reason = 'Membership sync unconfirmed.'
): void {
    $delay = min(3600, 60 * (2 ** min(6, max(0, $attempts))));
    $nextRetry = gmdate('Y-m-d H:i:s', time() + (int) $delay);
    $stmt = $conn->prepare("
        UPDATE pjmc_status_membership_v2
        SET attempts = attempts + 1, last_error = ?, next_retry_at = ?
        WHERE student_id = ? AND revision = ? AND applied_revision < revision
    ");
    $stmt->execute([$reason, $nextRetry, $studentId, $revision]);
}

/* Existing result keys remain compatible with panel and admin helper. */
function psm2Result(
    int $studentId, array $desired, array $record, bool $success, string $state,
    bool $writeAttempted = false, bool $writeConfirmed = false, int $reads = 0
): array {
    return [
        'success' => $success,
        'project' => PSM2_PROJECT,
        'student_id' => $studentId,
        'uid' => psm2StudentUid($studentId),
        'student_class' => $desired['studentClass'],
        'is_active' => $desired['isActive'],
        'revision' => (int) $record['revision'],
        'applied_revision' => (int) $record['applied_revision'],
        'state' => $state,
        'firestore_read_requests' => $reads,
        'firestore_write_attempted' => $writeAttempted,
        'firestore_write_confirmed' => $writeConfirmed
    ];
}

function psm2SyncMembership(PDO $conn, int $studentId): array
{
    psm2Prepare($conn, $studentId);
    try {
        $conn->beginTransaction();
        $student = psm2LoadStudent($conn, $studentId);
        $record = psm2LockRecord($conn, $studentId);
        if ($record === null) {
            throw new RuntimeException('Prepared membership unavailable.');
        }
        $desired = psm2DesiredMembership($studentId, $student);
        $hash = psm2MembershipHash($desired);
        if (!hash_equals((string) $record['desired_hash'], $hash)) {
            $conn->commit();
            return psm2Result($studentId, $desired, $record, false, 'changed_retry_required');
        }
        $revision = (int) $record['revision'];
        $applied = (int) $record['applied_revision'];
        if ($revision <= 0 || $applied < 0 || $applied > $revision) {
            throw new RuntimeException('Invalid local membership revision.');
        }

        /* Smart skip: no remote request for unchanged acknowledged state. */
        if ($revision === $applied) {
            $conn->commit();
            return psm2Result($studentId, $desired, $record, true, 'already_synced');
        }
        $retryAt = $record['next_retry_at'] ?? null;
        if ($retryAt !== null && $retryAt > gmdate('Y-m-d H:i:s')) {
            $conn->commit();
            return psm2Result($studentId, $desired, $record, false, 'retry_pending');
        }

        $usage = psm2EmptyUsage();
        try {
            psm2WriteMembership($studentId, $desired, $revision, $usage);
        } catch (Throwable $error) {
            $safeErrors = [
                'Remote membership revision is newer.',
                'Remote membership revision conflict.',
                'Invalid remote membership revision.'
            ];
            $reason = in_array($error->getMessage(), $safeErrors, true)
                ? $error->getMessage() : 'Membership sync unconfirmed.';
            psm2MarkFailed($conn, $studentId, $revision, (int) $record['attempts'], $reason);
            $conn->commit();
            error_log('PJMC Status V2: ' . $reason);
            return psm2Result(
                $studentId, $desired, $record, false, 'sync_failed',
                $usage['attempted'], $usage['confirmed'], $usage['reads']
            );
        }

        /* Both a confirmed commit and an exact remote match are safe to acknowledge. */
        psm2MarkSynced($conn, $studentId, $revision);
        $record['applied_revision'] = $revision;
        $conn->commit();
        return psm2Result(
            $studentId, $desired, $record, true, 'synced',
            $usage['attempted'], $usage['confirmed'], $usage['reads']
        );
    } catch (Throwable $error) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $error;
    }
}
