<?php
/*
===========================================================
 PJMC GAMES — SAVE RESULT API
 File: student/games/save_result.php

 Permanent result storage for:
 - Leaderboard
 - Topper Slider
 - Class Champion
 - Subject Champion
 - Student Progress
 - Weekly / All-Time rankings

 Student photo is NOT copied into this table.
 It is always read through student_id from students.photo.
===========================================================
*/

if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (empty($_SESSION['student_id'])) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Student login required.'
    ]);
    exit;
}

$config = __DIR__ . '/../../config.php';

if (!is_file($config)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'config.php not found.'
    ]);
    exit;
}

require_once $config;

if (!isset($conn) || !($conn instanceof PDO)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database connection not available.'
    ]);
    exit;
}

function clean_text($value, $max = 255) {
    $value = trim((string)$value);
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max, 'UTF-8');
    }
    return substr($value, 0, $max);
}

function json_response($success, $message, $extra = []) {
    echo json_encode(
        array_merge([
            'success' => $success,
            'message' => $message
        ], $extra),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

$studentId = (int)($_SESSION['student_id'] ?? 0);

if ($studentId <= 0) {
    http_response_code(401);
    json_response(false, 'Invalid student session.');
}

/* Read JSON request. */
$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '', true);

if (!is_array($data)) {
    /* Also accept normal POST as a fallback. */
    $data = $_POST;
}

$studentName = clean_text(
    $data['student_name'] ?? $_SESSION['student_name'] ?? 'Student',
    150
);

$board = clean_text(
    $data['board']
        ?? $_SESSION['board']
        ?? $_SESSION['student_board']
        ?? '',
    80
);

$className = clean_text(
    $data['class']
        ?? $_SESSION['class']
        ?? $_SESSION['student_class']
        ?? $_SESSION['class_name']
        ?? '',
    40
);

$subject = clean_text(
    $data['subject']
        ?? $data['game_name']
        ?? '',
    100
);

$gameName = clean_text(
    $data['game_name']
        ?? $subject,
    100
);

$category = clean_text(
    $data['category'] ?? '',
    100
);

$total = max(0, (int)($data['total'] ?? 0));
$correct = max(0, (int)($data['correct'] ?? 0));
$wrong = max(0, (int)($data['wrong'] ?? 0));
$unanswered = max(0, (int)($data['unanswered'] ?? ($total - $correct - $wrong)));

$score = (float)($data['score'] ?? 0);
$percentage = max(0, min(100, (int)($data['percentage'] ?? 0)));
$timeUsed = max(0, (int)($data['time_used'] ?? 0));
$timeUp = !empty($data['time_up']) ? 1 : 0;

/*
 * Basic server-side sanity checks.
 * The score formula currently used by play.php is:
 * correct × 2 - wrong × 0.5
 */
if ($total > 0) {
    $correct = min($correct, $total);
    $wrong = min($wrong, $total - $correct);
    $unanswered = max(0, $total - $correct - $wrong);
}

if ($subject === '') {
    http_response_code(422);
    json_response(false, 'Subject is missing.');
}

/*
 * Keep answers as JSON for future review/analytics.
 * No student photo is stored here.
 */
$answers = $data['answers'] ?? [];
$answersJson = json_encode(
    $answers,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);

if ($answersJson === false) {
    $answersJson = '[]';
}

/*
 * Create OR migrate the result table.
 * The live installation may already have the OLD schema:
 * id, student_id, game_name, score, total, correct, wrong,
 * percentage, attempt_date.
 * We must migrate that table instead of relying on CREATE TABLE IF NOT EXISTS.
 */
try {
    $tableExists = false;
    $check = $conn->query("SHOW TABLES LIKE 'game_results'");
    if ($check) {
        $tableExists = (bool)$check->fetchColumn();
    }

    if ($tableExists) {
        $existing = [];
        $cols = $conn->query("SHOW COLUMNS FROM game_results");
        while ($cols && ($row = $cols->fetch(PDO::FETCH_ASSOC))) {
            $existing[$row['Field']] = true;
        }

        $add = [
            'student_name'   => "ADD COLUMN student_name VARCHAR(150) NOT NULL DEFAULT ''",
            'board'          => "ADD COLUMN board VARCHAR(80) NOT NULL DEFAULT ''",
            'class_name'     => "ADD COLUMN class_name VARCHAR(40) NOT NULL DEFAULT ''",
            'category'       => "ADD COLUMN category VARCHAR(100) NOT NULL DEFAULT ''",
            'subject'        => "ADD COLUMN subject VARCHAR(100) NOT NULL DEFAULT ''",
            'total_questions'=> "ADD COLUMN total_questions INT NOT NULL DEFAULT 0",
            'attempted'      => "ADD COLUMN attempted INT NOT NULL DEFAULT 0",
            'correct_answers'=> "ADD COLUMN correct_answers INT NOT NULL DEFAULT 0",
            'wrong_answers'  => "ADD COLUMN wrong_answers INT NOT NULL DEFAULT 0",
            'unanswered'     => "ADD COLUMN unanswered INT NOT NULL DEFAULT 0",
            'time_used'      => "ADD COLUMN time_used INT NOT NULL DEFAULT 0",
            'time_up'        => "ADD COLUMN time_up TINYINT(1) NOT NULL DEFAULT 0",
            'answers_json'   => "ADD COLUMN answers_json LONGTEXT NULL",
            'played_at'      => "ADD COLUMN played_at DATETIME NULL"
        ];

        foreach ($add as $column => $definition) {
            if (!isset($existing[$column])) {
                $conn->exec("ALTER TABLE game_results {$definition}");
            }
        }

        /* Copy the old data into the new fields. */
        $conn->exec("UPDATE game_results SET
            total_questions = COALESCE(total_questions, total, 0),
            attempted = CASE
                WHEN attempted = 0 THEN COALESCE(total,0)
                ELSE attempted
            END,
            correct_answers = COALESCE(correct_answers, correct, 0),
            wrong_answers = COALESCE(wrong_answers, wrong, 0),
            unanswered = CASE
                WHEN unanswered = 0 THEN GREATEST(COALESCE(total,0)-COALESCE(correct,0)-COALESCE(wrong,0),0)
                ELSE unanswered
            END,
            subject = CASE WHEN subject = '' THEN COALESCE(game_name,'') ELSE subject END,
            played_at = COALESCE(played_at, attempt_date)");

        /* Make played_at usable for future rows. */
        try {
            $conn->exec("ALTER TABLE game_results MODIFY played_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
        } catch (Throwable $ignore) {
            /* Some MySQL versions/hosting setups may reject MODIFY; nullable is still usable. */
        }

    } else {
        $conn->exec("CREATE TABLE game_results (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id INT NOT NULL,
            student_name VARCHAR(150) NOT NULL DEFAULT '',
            board VARCHAR(80) NOT NULL DEFAULT '',
            class_name VARCHAR(40) NOT NULL DEFAULT '',
            category VARCHAR(100) NOT NULL DEFAULT '',
            subject VARCHAR(100) NOT NULL DEFAULT '',
            game_name VARCHAR(100) NOT NULL DEFAULT '',
            total_questions INT NOT NULL DEFAULT 0,
            attempted INT NOT NULL DEFAULT 0,
            correct_answers INT NOT NULL DEFAULT 0,
            wrong_answers INT NOT NULL DEFAULT 0,
            unanswered INT NOT NULL DEFAULT 0,
            score DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            percentage DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            time_used INT NOT NULL DEFAULT 0,
            time_up TINYINT(1) NOT NULL DEFAULT 0,
            answers_json LONGTEXT NULL,
            played_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_student (student_id),
            KEY idx_board_class (board, class_name),
            KEY idx_subject (subject),
            KEY idx_played_at (played_at),
            KEY idx_score (score),
            KEY idx_percentage (percentage)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
} catch (Throwable $e) {
    error_log('PJMC GAME RESULTS TABLE ERROR: ' . $e->getMessage());
    http_response_code(500);
    json_response(false, 'Could not prepare game results table.');
}

/*
 * Always take the student identity from the logged-in account.
 * The browser is not allowed to save a result for another student.
 */
try {
    $studentStmt = $conn->prepare("
        SELECT id, student_name
        FROM students
        WHERE id = ?
        LIMIT 1
    ");
    $studentStmt->execute([$studentId]);
    $dbStudent = $studentStmt->fetch(PDO::FETCH_ASSOC);

    if (!$dbStudent) {
        http_response_code(403);
        json_response(false, 'Student account not found.');
    }

    $studentName = clean_text(
        $dbStudent['student_name'] ?? $studentName,
        150
    );
} catch (Throwable $e) {
    http_response_code(500);
    json_response(false, 'Could not verify student account.');
}

$attempted = max(0, $total - $unanswered);

/*
 * Insert the permanent result.
 */
try {
    $insert = $conn->prepare("
        INSERT INTO game_results (
            student_id,
            student_name,
            board,
            class_name,
            category,
            subject,
            game_name,
            total_questions,
            attempted,
            correct_answers,
            wrong_answers,
            unanswered,
            score,
            percentage,
            time_used,
            time_up,
            answers_json
        ) VALUES (
            ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?
        )
    ");

    $insert->execute([
        $studentId,
        $studentName,
        $board,
        $className,
        $category,
        $subject,
        $gameName,
        $total,
        $attempted,
        $correct,
        $wrong,
        $unanswered,
        $score,
        $percentage,
        $timeUsed,
        $timeUp,
        $answersJson
    ]);

    $resultId = (int)$conn->lastInsertId();

    json_response(true, 'Result saved successfully.', [
        'result_id' => $resultId,
        'student_id' => $studentId
    ]);

} catch (Throwable $e) {
    error_log('PJMC GAME RESULT SAVE ERROR: ' . $e->getMessage());

    http_response_code(500);
    json_response(false, 'Result could not be saved.');
}
?>
