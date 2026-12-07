<?php
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');

    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once __DIR__ . '/../config.php';
date_default_timezone_set('Asia/Kolkata');

function jsonOut(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

function ensureColumn(PDO $conn, string $table, string $column, string $definition): void
{
    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
    ");
    $stmt->execute([$table, $column]);

    if ((int)$stmt->fetchColumn() === 0) {
        $conn->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
    }
}

function ensureIndex(PDO $conn, string $table, string $indexName, string $definition): void
{
    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND INDEX_NAME = ?
    ");
    $stmt->execute([$table, $indexName]);

    if ((int)$stmt->fetchColumn() === 0) {
        try {
            $conn->exec("ALTER TABLE `{$table}` ADD {$definition}");
        } catch (Throwable $e) {
            error_log(
                'PJMC Offer Index Create: ' .
                $indexName . ' / ' . $e->getMessage()
            );
        }
    }
}

function ensureOfferViewsTable(PDO $conn): void
{
    $conn->exec("
        CREATE TABLE IF NOT EXISTS dashboard_video_offer_views (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            offer_id INT UNSIGNED NOT NULL,
            student_id INT NOT NULL,
            login_key VARCHAR(128) NULL,
            shown_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            played_at DATETIME NULL,
            completed_at DATETIME NULL,
            closed_at DATETIME NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB
        DEFAULT CHARSET=utf8mb4
        COLLATE=utf8mb4_unicode_ci
    ");

    /*
     * Existing installations may have an older version of this table.
     * Add missing columns without destroying existing data.
     */
    ensureColumn(
        $conn,
        'dashboard_video_offer_views',
        'offer_id',
        'INT UNSIGNED NOT NULL'
    );

    ensureColumn(
        $conn,
        'dashboard_video_offer_views',
        'student_id',
        'INT NOT NULL'
    );

    ensureColumn(
        $conn,
        'dashboard_video_offer_views',
        'login_key',
        'VARCHAR(128) NULL'
    );

    ensureColumn(
        $conn,
        'dashboard_video_offer_views',
        'shown_at',
        'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP'
    );

    ensureColumn(
        $conn,
        'dashboard_video_offer_views',
        'played_at',
        'DATETIME NULL'
    );

    ensureColumn(
        $conn,
        'dashboard_video_offer_views',
        'completed_at',
        'DATETIME NULL'
    );

    ensureColumn(
        $conn,
        'dashboard_video_offer_views',
        'closed_at',
        'DATETIME NULL'
    );

    ensureIndex(
        $conn,
        'dashboard_video_offer_views',
        'idx_offer_student',
        'INDEX `idx_offer_student` (`offer_id`,`student_id`)'
    );

    ensureIndex(
        $conn,
        'dashboard_video_offer_views',
        'idx_student_offer',
        'INDEX `idx_student_offer` (`student_id`,`offer_id`)'
    );

    ensureIndex(
        $conn,
        'dashboard_video_offer_views',
        'idx_student_shown',
        'INDEX `idx_student_shown` (`student_id`,`shown_at`)'
    );

    ensureIndex(
        $conn,
        'dashboard_video_offer_views',
        'idx_login_offer',
        'INDEX `idx_login_offer` (`login_key`,`offer_id`)'
    );
}

function jsonTarget(?string $value): array
{
    $value = trim((string)$value);

    if ($value === '') {
        return [];
    }

    $decoded = json_decode($value, true);

    if (!is_array($decoded)) {
        return [];
    }

    return array_map('strval', $decoded);
}

function isOfferTargeted(array $offer, array $student): bool
{
    $type = (string)($offer['target_type'] ?? 'all');

    if ($type === 'all') {
        return true;
    }

    $values = jsonTarget($offer['target_value'] ?? null);

    if ($type === 'class') {
        return in_array(
            (string)($student['class'] ?? ''),
            $values,
            true
        );
    }

    if ($type === 'student') {
        return in_array(
            (string)($student['id'] ?? 0),
            $values,
            true
        );
    }

    return false;
}

function getLoginKey(): string
{
    $sessionKey = (string)($_SESSION['session_id'] ?? '');

    if ($sessionKey !== '') {
        return substr('login:' . $sessionKey, 0, 128);
    }

    return substr(
        'php:' . session_name() . ':' . session_id(),
        0,
        128
    );
}

function getLatestView(
    PDO $conn,
    int $offerId,
    int $studentId
): ?array {
    $stmt = $conn->prepare("
        SELECT
            id,
            login_key,
            shown_at,
            played_at,
            completed_at,
            closed_at
        FROM dashboard_video_offer_views
        WHERE offer_id = ?
          AND student_id = ?
        ORDER BY id DESC
        LIMIT 1
    ");

    $stmt->execute([$offerId, $studentId]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}

function getLastLoginView(
    PDO $conn,
    int $offerId,
    int $studentId,
    string $loginKey
): ?array {
    $stmt = $conn->prepare("
        SELECT
            id,
            shown_at,
            played_at,
            completed_at,
            closed_at
        FROM dashboard_video_offer_views
        WHERE offer_id = ?
          AND student_id = ?
          AND login_key = ?
        ORDER BY id DESC
        LIMIT 1
    ");

    $stmt->execute([
        $offerId,
        $studentId,
        $loginKey
    ]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}

function isFrequencyAllowed(
    PDO $conn,
    array $offer,
    int $studentId,
    string $loginKey
): bool {
    $type = (string)($offer['frequency_type'] ?? 'daily');
    $offerId = (int)$offer['id'];

    if ($type === 'every_login') {
        return getLastLoginView(
            $conn,
            $offerId,
            $studentId,
            $loginKey
        ) === null;
    }

    $latest = getLatestView(
        $conn,
        $offerId,
        $studentId
    );

    if (!$latest) {
        return true;
    }

    if ($type === 'once') {
        return false;
    }

    $now = new DateTime(
        'now',
        new DateTimeZone('Asia/Kolkata')
    );

    $shown = new DateTime(
        (string)$latest['shown_at'],
        new DateTimeZone('Asia/Kolkata')
    );

    if ($type === 'daily') {
        return $shown->format('Y-m-d') !== $now->format('Y-m-d');
    }

    if ($type === 'every_hours') {
        $hours = max(
            1,
            (int)($offer['frequency_value'] ?? 1)
        );

        $seconds =
            $now->getTimestamp() -
            $shown->getTimestamp();

        return $seconds >= ($hours * 3600);
    }

    return false;
}

function getEligibleOffer(
    PDO $conn,
    array $student
): ?array {
    $studentId = (int)$student['id'];
    $now = date('Y-m-d H:i:s');
    $loginKey = getLoginKey();

    $stmt = $conn->prepare("
        SELECT
            id,
            title,
            description,
            poster,
            video,
            voice,
            target_type,
            target_value,
            show_from,
            show_until,
            display_delay_seconds,
            frequency_type,
            frequency_value,
            display_order
        FROM dashboard_video_offers
        WHERE is_active = 1
          AND (show_from IS NULL OR show_from <= ?)
          AND (show_until IS NULL OR show_until >= ?)
        ORDER BY display_order ASC, id DESC
    ");

    $stmt->execute([
        $now,
        $now
    ]);

    $offers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($offers as $offer) {
        if (!isOfferTargeted($offer, $student)) {
            continue;
        }

        if (!isFrequencyAllowed(
            $conn,
            $offer,
            $studentId,
            $loginKey
        )) {
            continue;
        }

        return $offer;
    }

    return null;
}

try {
    if (empty($_SESSION['student_id'])) {
        jsonOut([
            'success' => false,
            'code' => 'AUTH_REQUIRED'
        ], 401);
    }

    try {
        $conn->exec("SET time_zone = '+05:30'");
    } catch (Throwable $tzError) {
        error_log(
            'PJMC Video Offer timezone: ' .
            $tzError->getMessage()
        );
    }

    /*
     * Ensure views schema before any eligibility query.
     */
    ensureOfferViewsTable($conn);

    $studentId = (int)$_SESSION['student_id'];

    $studentStmt = $conn->prepare("
        SELECT id, student_name, class
        FROM students
        WHERE id = ?
        LIMIT 1
    ");

    $studentStmt->execute([$studentId]);

    $student = $studentStmt->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        jsonOut([
            'success' => false,
            'code' => 'STUDENT_NOT_FOUND'
        ], 401);
    }

    $action = (string)(
        $_GET['action'] ?? 'eligible'
    );

    $offerId = (int)(
        $_GET['offer_id'] ??
        $_POST['offer_id'] ??
        0
    );

    if ($action === 'eligible') {
        $offer = getEligibleOffer(
            $conn,
            $student
        );

        if (!$offer) {
            jsonOut([
                'success' => true,
                'eligible' => false,
                'student_id' => $studentId,
                'now' => date('Y-m-d H:i:s')
            ]);
        }

        jsonOut([
            'success' => true,
            'eligible' => true,
            'offer' => [
                'id' => (int)$offer['id'],
                'title' => (string)$offer['title'],
                'description' => (string)(
                    $offer['description'] ?? ''
                ),
                'poster_url' =>
                    '/uploads/video_offers/posters/' .
                    rawurlencode(
                        basename(
                            (string)$offer['poster']
                        )
                    ),
                'video_url' =>
                    '/uploads/video_offers/videos/' .
                    rawurlencode(
                        basename(
                            (string)$offer['video']
                        )
                    ),
                'voice_url' =>
                    !empty($offer['voice'])
                        ? '/uploads/video_offers/voices/' .
                          rawurlencode(
                              basename(
                                  (string)$offer['voice']
                              )
                          )
                        : null,
                'display_delay_seconds' => max(
                    0,
                    min(
                        600,
                        (int)$offer[
                            'display_delay_seconds'
                        ]
                    )
                )
            ]
        ]);
    }

    if (!in_array(
        $action,
        ['shown', 'played', 'completed', 'closed'],
        true
    )) {
        jsonOut([
            'success' => false,
            'code' => 'INVALID_ACTION'
        ], 400);
    }

    if ($offerId <= 0) {
        jsonOut([
            'success' => false,
            'code' => 'INVALID_OFFER'
        ], 400);
    }

    $offerStmt = $conn->prepare("
        SELECT *
        FROM dashboard_video_offers
        WHERE id = ?
          AND is_active = 1
        LIMIT 1
    ");

    $offerStmt->execute([$offerId]);

    $offer = $offerStmt->fetch(PDO::FETCH_ASSOC);

    if (!$offer) {
        jsonOut([
            'success' => false,
            'code' => 'OFFER_NOT_ALLOWED'
        ], 403);
    }

    if (!isOfferTargeted(
        $offer,
        $student
    )) {
        jsonOut([
            'success' => false,
            'code' => 'OFFER_NOT_ALLOWED'
        ], 403);
    }

    $loginKey = getLoginKey();

    if ($action === 'shown') {
        if (!isFrequencyAllowed(
            $conn,
            $offer,
            $studentId,
            $loginKey
        )) {
            jsonOut([
                'success' => false,
                'code' => 'FREQUENCY_BLOCKED'
            ], 409);
        }

        $insert = $conn->prepare("
            INSERT INTO dashboard_video_offer_views
                (
                    offer_id,
                    student_id,
                    login_key,
                    shown_at
                )
            VALUES
                (?, ?, ?, NOW())
        ");

        $insert->execute([
            $offerId,
            $studentId,
            $loginKey
        ]);

        jsonOut([
            'success' => true
        ]);
    }

    $viewStmt = $conn->prepare("
        SELECT id
        FROM dashboard_video_offer_views
        WHERE offer_id = ?
          AND student_id = ?
        ORDER BY id DESC
        LIMIT 1
    ");

    $viewStmt->execute([
        $offerId,
        $studentId
    ]);

    $viewId = (int)$viewStmt->fetchColumn();

    if ($viewId <= 0) {
        jsonOut([
            'success' => false,
            'code' => 'VIEW_NOT_FOUND'
        ], 404);
    }

    $column = match ($action) {
        'played' => 'played_at',
        'completed' => 'completed_at',
        'closed' => 'closed_at'
    };

    $update = $conn->prepare("
        UPDATE dashboard_video_offer_views
        SET {$column} = NOW()
        WHERE id = ?
        LIMIT 1
    ");

    $update->execute([$viewId]);

    jsonOut([
        'success' => true
    ]);

} catch (Throwable $e) {
    error_log(
        'PJMC Video Offer API Error: ' .
        $e->getMessage()
    );

    /*
     * During diagnosis return a compact error code.
     * Do not expose DB credentials or SQL query text.
     */
    jsonOut([
        'success' => false,
        'eligible' => false,
        'code' => 'ELIGIBILITY_ERROR',
        'message' => 'Offer eligibility check failed.',
        'detail' => $e->getMessage()
    ], 500);
}
