<?php
/* PJMC Status — Part 3D.4B
 * Internal membership verification and recovery.
 * File: private/status_membership_recovery.php
 */
if (isset($_SERVER['SCRIPT_FILENAME']) &&
    realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/status_membership_v2.php';

/* Pure decision logic; no database or Firebase operations. */
function psm2RecoveryPlan(?array $record, array $desired, ?array $remote): array
{
    $revision = (int) ($record['revision'] ?? 0);
    $applied = (int) ($record['applied_revision'] ?? 0);
    if ($record !== null && ($revision < 1 || $applied < 0 || $applied > $revision)) {
        throw new RuntimeException('Invalid local membership revision.');
    }
    $hashMatches = $record !== null && hash_equals(
        (string) $record['desired_hash'], psm2MembershipHash($desired)
    );
    $remoteRevision = $remote === null ? 0 : psm2RemoteRevision($remote);
    $matches = $hashMatches && $remote !== null && $remoteRevision === $revision
        && psm2RemoteMatches($remote, psm2FirestoreFields($desired, $revision));

    if ($matches) {
        return ['state' => $applied === $revision ? 'verified' : 'acknowledgement_pending',
            'action' => $applied === $revision ? 'none' : 'acknowledge',
            'target_revision' => $revision, 'remote_revision' => $remoteRevision];
    }
    $state = match (true) {
        $remote === null => 'remote_missing',
        $record === null => 'local_missing',
        $remoteRevision > $revision => 'remote_newer',
        !$hashMatches => 'local_changed',
        $remoteRevision < $revision => 'remote_older',
        default => 'revision_conflict'
    };
    // A suitable pending revision already exists; preserve its retry cooldown.
    if ($hashMatches && $revision > $applied && $revision > $remoteRevision) {
        return ['state' => $state, 'action' => 'keep_pending',
            'target_revision' => $revision, 'remote_revision' => $remoteRevision];
    }
    $highest = max($revision, $remoteRevision);
    if ($highest >= PHP_INT_MAX) {
        throw new RuntimeException('Membership revision exhausted.');
    }
    return ['state' => $state, 'action' => 'queue',
        'target_revision' => $highest + 1, 'remote_revision' => $remoteRevision];
}

/* Internal only. Call from an authenticated admin POST action with CSRF.
 * Audit reads one remote document. Recovery changes MySQL only.
 * The existing conditional sync engine performs any later remote write.
 */
function psm2InspectMembership(PDO $conn, int $studentId, bool $repair = false): array
{
    psm2ValidateStudentId($studentId);
    if ($conn->inTransaction()) {
        throw new RuntimeException('Verification requires its own transaction.');
    }
    try {
        $conn->beginTransaction();
        $student = psm2LoadStudent($conn, $studentId);
        $record = psm2LockRecord($conn, $studentId);
        if ($student === null && $record === null) {
            throw new RuntimeException('Student membership not found.');
        }
        $desired = psm2DesiredMembership($studentId, $student);
        // A failed or invalid read aborts; it is never treated as missing.
        $remote = psm2ReadRemoteMember($studentId);
        $plan = psm2RecoveryPlan($record, $desired, $remote);
        $resultState = $plan['state'];
        $queued = false;

        if ($repair && $plan['action'] === 'acknowledge') {
            // Same remote revision and exact fields were independently verified.
            psm2MarkSynced($conn, $studentId, (int) $record['revision']);
            $resultState = 'acknowledged';
        } elseif ($repair && $plan['action'] === 'queue') {
            $hash = psm2MembershipHash($desired);
            if ($record === null) {
                psm2CreateRecord($conn, $studentId, $desired, $hash);
            }
            $stmt = $conn->prepare("
                UPDATE pjmc_status_membership_v2
                SET revision = ?, desired_hash = ?, is_active = ?,
                    attempts = 0, last_error = NULL, next_retry_at = NULL
                WHERE student_id = ?
            ");
            $stmt->execute([$plan['target_revision'], $hash,
                $desired['isActive'] ? 1 : 0, $studentId]);
            // applied_revision intentionally stays unchanged.
            $resultState = 'recovery_queued';
            $queued = true;
        } elseif ($repair && $plan['action'] === 'keep_pending') {
            $resultState = 'already_pending';
            $queued = true;
        }
        $latest = psm2LockRecord($conn, $studentId);
        $conn->commit();
        return [
            'success' => true, // inspection succeeded, not necessarily synchronized
            'project' => PSM2_PROJECT,
            'student_id' => $studentId,
            'uid' => psm2StudentUid($studentId),
            'is_active' => $desired['isActive'],
            'student_class' => $desired['studentClass'],
            'state' => $resultState,
            'detected_state' => $plan['state'],
            'verified' => in_array($resultState, ['verified', 'acknowledged'], true),
            'recovery_pending' => $queued,
            'revision' => (int) ($latest['revision'] ?? 0),
            'applied_revision' => (int) ($latest['applied_revision'] ?? 0),
            'remote_revision' => $plan['remote_revision'],
            'next_retry_at' => $latest['next_retry_at'] ?? null,
            'firestore_read_requests' => 1,
            'firestore_write_attempted' => false,
            'firestore_write_confirmed' => false
        ];
    } catch (Throwable $error) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $error;
    }
}

function psm2VerifyMembership(PDO $conn, int $studentId): array
{
    return psm2InspectMembership($conn, $studentId, false);
}

function psm2QueueRecovery(PDO $conn, int $studentId): array
{
    return psm2InspectMembership($conn, $studentId, true);
}
