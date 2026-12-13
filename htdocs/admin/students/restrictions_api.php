<?php
declare(strict_types=1);

/**
 * PJMC Student ERP — Step 3: Admin restriction API.
 * Location: admin/students/restrictions_api.php
 * Requires Step 1 SQL tables. Step 4 will add the admin UI and CSRF token.
 *
 * POST (application/x-www-form-urlencoded):
 *   csrf_token, student_id, restriction_type (account|photo), action
 *   action=get                         -> read state and recent history
 *   action=block: duration (1_hour|1_day|7_days|custom|until_unblock),
 *                 custom_until (YYYY-MM-DDTHH:MM, only for custom),
 *                 reason (optional, max 500 characters)
 *   action=unblock                     -> remove the chosen restriction
 *
 * The authenticated student is still permitted to log in when account-blocked.
 * Restrictions affect dashboard access/actions and photo actions separately.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start(); // Admin uses the normal PHP session (not PJMC_STUDENT_SESSION).
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

/** @param array<string,mixed> $data */
function pjmcRestrictionApiRespond(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    pjmcRestrictionApiRespond(405, ['success' => false, 'message' => 'POST required.']);
}

$adminId = (int)($_SESSION['admin_id'] ?? 0);
if ($adminId < 1) {
    pjmcRestrictionApiRespond(401, ['success' => false, 'message' => 'Admin login required.']);
}

// The Step 4 admin list page must create and include this session token.
$csrfExpected = $_SESSION['pjmc_restriction_csrf'] ?? null;
$csrfGiven = $_POST['csrf_token'] ?? null;
if (!is_string($csrfExpected) || !is_string($csrfGiven)
    || $csrfExpected === '' || !hash_equals($csrfExpected, $csrfGiven)) {
    pjmcRestrictionApiRespond(403, ['success' => false, 'message' => 'Security token invalid. Refresh the page.']);
}

$studentId = filter_var(
    $_POST['student_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$type = $_POST['restriction_type'] ?? '';
$action = $_POST['action'] ?? '';

if (!is_int($studentId) || !is_string($type)
    || !in_array($type, ['account', 'photo'], true)
    || !is_string($action) || !in_array($action, ['get', 'block', 'unblock'], true)) {
    pjmcRestrictionApiRespond(422, ['success' => false, 'message' => 'Invalid student or action.']);
}

/** @return array<string,mixed> */
function pjmcAdminReadRestrictionState(PDO $conn, int $studentId): array
{
    $blank = [
        'blocked' => false,
        'reason' => null,
        'blocked_from' => null,
        'blocked_until' => null,
        'blocked_until_unix' => null,
    ];
    $result = ['account' => $blank, 'photo' => $blank];

    $stmt = $conn->prepare(<<<'SQL'
        SELECT restriction_type, reason, blocked_from, blocked_until,
               UNIX_TIMESTAMP(blocked_until) AS blocked_until_unix,
               CASE WHEN is_active = 1
                      AND (blocked_until IS NULL OR blocked_until > NOW())
                    THEN 1 ELSE 0 END AS effective_block
        FROM student_restrictions
        WHERE student_id = ?
        LIMIT 2
        SQL);
    $stmt->execute([$studentId]);

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $key = (string)$row['restriction_type'];
        if ($key !== 'account' && $key !== 'photo') {
            continue;
        }
        if ((int)$row['effective_block'] !== 1) {
            continue;
        }
        $result[$key] = [
            'blocked' => true,
            'reason' => $row['reason'] !== null ? (string)$row['reason'] : null,
            'blocked_from' => (string)$row['blocked_from'],
            'blocked_until' => $row['blocked_until'] !== null
                ? (string)$row['blocked_until'] : null,
            'blocked_until_unix' => $row['blocked_until_unix'] !== null
                ? (int)$row['blocked_until_unix'] : null,
        ];
    }
    return $result;
}

/** @return array<int,array<string,mixed>> */
function pjmcAdminReadRestrictionHistory(PDO $conn, int $studentId): array
{
    $stmt = $conn->prepare(<<<'SQL'
        SELECT restriction_type, action, reason, blocked_until,
               performed_by_admin_id, created_at
        FROM student_restriction_logs
        WHERE student_id = ?
        ORDER BY id DESC
        LIMIT 30
        SQL);
    $stmt->execute([$studentId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

try {
    require_once __DIR__ . '/../../config.php';

    if (!isset($conn) || !($conn instanceof PDO)) {
        throw new RuntimeException('PDO database connection unavailable.');
    }

    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $conn->exec("SET time_zone = '+05:30'");

    // Session alone is insufficient: verify the admin still exists/is active.
    $adminStmt = $conn->prepare('SELECT * FROM admins WHERE id = ? LIMIT 1');
    $adminStmt->execute([$adminId]);
    $admin = $adminStmt->fetch(PDO::FETCH_ASSOC);
    if (!$admin || (isset($admin['status']) && (string)$admin['status'] !== '1')) {
        pjmcRestrictionApiRespond(403, ['success' => false, 'message' => 'Admin access denied.']);
    }

    $studentStmt = $conn->prepare('SELECT id, student_name FROM students WHERE id = ? LIMIT 1');
    $studentStmt->execute([$studentId]);
    $student = $studentStmt->fetch(PDO::FETCH_ASSOC);
    if (!$student) {
        pjmcRestrictionApiRespond(404, ['success' => false, 'message' => 'Student not found.']);
    }

    $message = 'Restriction details loaded.';

    if ($action === 'block') {
        $duration = $_POST['duration'] ?? '';
        $customUntil = $_POST['custom_until'] ?? '';
        $reason = $_POST['reason'] ?? '';

        if (!is_string($duration) || !is_string($customUntil) || !is_string($reason)) {
            pjmcRestrictionApiRespond(422, ['success' => false, 'message' => 'Invalid restriction details.']);
        }

        $reason = trim($reason);
        $characterCount = preg_match_all('/./us', $reason);
        if ($characterCount === false || $characterCount > 500) {
            pjmcRestrictionApiRespond(422, ['success' => false, 'message' => 'Reason must be 500 characters or less.']);
        }
        $reasonToSave = $reason !== '' ? $reason : null;

        $tz = new DateTimeZone('Asia/Kolkata');
        $now = new DateTimeImmutable('now', $tz);
        $until = null;

        if ($duration === '1_hour') {
            $until = $now->modify('+1 hour');
        } elseif ($duration === '1_day') {
            $until = $now->modify('+1 day');
        } elseif ($duration === '7_days') {
            $until = $now->modify('+7 days');
        } elseif ($duration === 'custom') {
            $until = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $customUntil, $tz);
            $issues = DateTimeImmutable::getLastErrors();
            if ($until === false || ($issues !== false && ($issues['error_count'] > 0 || $issues['warning_count'] > 0))
                || $until->format('Y-m-d\TH:i') !== $customUntil || $until <= $now) {
                pjmcRestrictionApiRespond(422, ['success' => false, 'message' => 'Choose a valid future date/time (India time).']);
            }
        } elseif ($duration !== 'until_unblock') {
            pjmcRestrictionApiRespond(422, ['success' => false, 'message' => 'Invalid duration.']);
        }

        $untilSql = $until !== null ? $until->format('Y-m-d H:i:s') : null;

        // Upsert maintains exactly one record per student/type. Audit is append-only.
        $conn->beginTransaction();
        $writeStmt = $conn->prepare(<<<'SQL'
            INSERT INTO student_restrictions
                (student_id, restriction_type, is_active, reason, blocked_from,
                 blocked_until, created_by_admin_id, updated_by_admin_id,
                 created_at, updated_at)
            VALUES (?, ?, 1, ?, NOW(), ?, ?, ?, NOW(), NOW())
            ON DUPLICATE KEY UPDATE
                is_active = 1,
                reason = VALUES(reason),
                blocked_from = VALUES(blocked_from),
                blocked_until = VALUES(blocked_until),
                updated_by_admin_id = VALUES(updated_by_admin_id),
                updated_at = NOW()
            SQL);
        $writeStmt->execute([$studentId, $type, $reasonToSave, $untilSql, $adminId, $adminId]);

        $logStmt = $conn->prepare(<<<'SQL'
            INSERT INTO student_restriction_logs
                (student_id, restriction_type, action, reason, blocked_until,
                 performed_by_admin_id, created_at)
            VALUES (?, ?, 'block', ?, ?, ?, NOW())
            SQL);
        $logStmt->execute([$studentId, $type, $reasonToSave, $untilSql, $adminId]);
        $conn->commit();
        $message = 'Restriction applied successfully.';

    } elseif ($action === 'unblock') {
        $conn->beginTransaction();
        $writeStmt = $conn->prepare(<<<'SQL'
            UPDATE student_restrictions
            SET is_active = 0, updated_by_admin_id = ?, updated_at = NOW()
            WHERE student_id = ? AND restriction_type = ? AND is_active = 1
            SQL);
        $writeStmt->execute([$adminId, $studentId, $type]);

        if ($writeStmt->rowCount() > 0) {
            $logStmt = $conn->prepare(<<<'SQL'
                INSERT INTO student_restriction_logs
                    (student_id, restriction_type, action, reason, blocked_until,
                     performed_by_admin_id, created_at)
                VALUES (?, ?, 'unblock', NULL, NULL, ?, NOW())
                SQL);
            $logStmt->execute([$studentId, $type, $adminId]);
            $message = 'Restriction removed successfully.';
        } else {
            $message = 'Student is already unblocked.';
        }
        $conn->commit();
    }

    pjmcRestrictionApiRespond(200, [
        'success' => true,
        'message' => $message,
        'student_id' => $studentId,
        'student_name' => (string)$student['student_name'],
        'server_now_unix' => time(),
        'restrictions' => pjmcAdminReadRestrictionState($conn, $studentId),
        'history' => pjmcAdminReadRestrictionHistory($conn, $studentId),
    ]);

} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof PDO && $conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('PJMC restriction admin API error: ' . $e->getMessage());
    pjmcRestrictionApiRespond(500, [
        'success' => false,
        'message' => 'Server error. Please retry or contact the developer.',
    ]);
}
