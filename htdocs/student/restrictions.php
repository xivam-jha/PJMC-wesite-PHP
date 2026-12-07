<?php
declare(strict_types=1);

/**
 * PJMC Student ERP — Step 2: student restriction helpers.
 *
 * REQUIREMENT: Import pjmc_student_restrictions_step1.sql first.
 *
 * Usage (after config.php and student session validation):
 *
 *   require_once __DIR__ . '/restrictions.php';
 *   $restrictions = pjmcGetStudentRestrictions($conn, (int)$_SESSION['student_id']);
 *
 *   // Always check on the server BEFORE processing a protected POST:
 *   $blockedBy = pjmcStudentActionBlockType($restrictions, 'photo');
 *   if ($blockedBy !== null) {
 *       http_response_code(403);
 *       exit('This action is restricted by the administrator.');
 *   }
 *
 * Action names are chosen by trusted PHP code, NOT directly from $_POST.
 * Login is intentionally NOT blocked. Account restrictions lock the
 * dashboard and its protected actions; a separate logout remains allowed.
 */

/**
 * Read both restrictions for the authenticated student in one query.
 * Expired restrictions are treated as unblocked without a cron job.
 * Database errors intentionally propagate: never silently allow writes.
 *
 * @return array{
 *   account: array<string, mixed>,
 *   photo: array<string, mixed>,
 *   server_now_unix: int
 * }
 */
function pjmcGetStudentRestrictions(PDO $conn, int $studentId): array
{
    if ($studentId <= 0) {
        throw new InvalidArgumentException('Invalid student ID.');
    }

    // Match the Asia/Kolkata timezone used in the existing heartbeat.php.
    // The future admin write endpoint MUST use the same DB connection timezone.
    $conn->exec("SET time_zone = '+05:30'");

    $blank = [
        'blocked' => false,
        'reason' => null,
        'blocked_from' => null,
        'blocked_until' => null,
        'blocked_until_unix' => null,
    ];

    $result = [
        'account' => $blank,
        'photo' => $blank,
        'server_now_unix' => time(),
    ];

    $stmt = $conn->prepare(<<<'SQL'
        SELECT
            restriction_type,
            reason,
            blocked_from,
            blocked_until,
            UNIX_TIMESTAMP(blocked_until) AS blocked_until_unix,
            CASE
                WHEN is_active = 1
                 AND (blocked_until IS NULL OR blocked_until > NOW())
                THEN 1 ELSE 0
            END AS effective_block
        FROM student_restrictions
        WHERE student_id = :student_id
          AND restriction_type IN ('account', 'photo')
        LIMIT 2
        SQL);

    $stmt->execute(['student_id' => $studentId]);

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $type = (string)$row['restriction_type'];
        if ($type !== 'account' && $type !== 'photo') {
            continue;
        }

        $blocked = (int)$row['effective_block'] === 1;

        // Do not expose an old reason or deadline after an unblock/expiry.
        $result[$type] = $blocked ? [
            'blocked' => true,
            'reason' => $row['reason'] !== null ? (string)$row['reason'] : null,
            'blocked_from' => (string)$row['blocked_from'],
            'blocked_until' => $row['blocked_until'] !== null
                ? (string)$row['blocked_until'] : null,
            'blocked_until_unix' => $row['blocked_until_unix'] !== null
                ? (int)$row['blocked_until_unix'] : null,
        ] : $blank;
    }

    return $result;
}

/**
 * Returns 'account' / 'photo' when a protected action must be rejected,
 * or null when allowed. 'general' covers non-photo POST actions.
 * Callers MUST return HTTP 403 for blocked POST requests.
 *
 * @param array<string, mixed> $restrictions Result of pjmcGetStudentRestrictions().
 */
function pjmcStudentActionBlockType(array $restrictions, string $action = 'general'): ?string
{
    if ($action !== 'general' && $action !== 'photo') {
        throw new InvalidArgumentException('Unknown protected student action.');
    }

    if (!empty($restrictions['account']['blocked'])) {
        return 'account';
    }

    if ($action === 'photo' && !empty($restrictions['photo']['blocked'])) {
        return 'photo';
    }

    return null;
}
