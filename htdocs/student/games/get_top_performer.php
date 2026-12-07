<?php
/*
===========================================================
 PJMC GAMES — DYNAMIC TOPPER API
 File: student/get_top_performer.php

 PURPOSE
 ----------------------------------------------------------
 Returns the CURRENT topper for:
   Board + Class + Subject

 Supports:
   Bihar Board  Class 6-10
   CBSE         Class 6-10
   Other games/categories
   Overall

 IMPORTANT
 ----------------------------------------------------------
 This API does NOT create any topper card.
 It only returns the best saved result.
 The INDEX creates a card only when success=true.

 Accepted requests:

 1) New / subject-wise:
    ?board=bihar_board&class=10&subject=mathematics

 2) Existing class key:
    ?key=bihar_board_10

 3) Game/category:
    ?game_name=Bihar GK

 Database:
    game_results
    students
===========================================================
*/

if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$config = __DIR__ . '/../../config.php';

if (!is_file($config)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'config.php not found.'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

require_once $config;

if (!isset($conn) || !($conn instanceof PDO)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database connection not available.'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ---------------------------------------------------------
   INPUT
--------------------------------------------------------- */

$key       = trim((string)($_GET['key'] ?? ''));
$board     = trim((string)($_GET['board'] ?? ''));
$class     = trim((string)($_GET['class'] ?? ''));
$subject   = trim((string)($_GET['subject'] ?? ''));
$gameName  = trim((string)($_GET['game_name'] ?? ''));

/* ---------------------------------------------------------
   GAME/CATEGORY KEY ALIASES
   ---------------------------------------------------------
   Allow the INDEX to use a simple key such as:
     ?key=bihar_gk
   without affecting the existing Board/Class/Subject logic.
*/
if ($gameName === '' && $key !== '') {
    $normalizedKey = strtolower(trim($key));
    $normalizedKey = str_replace(['-', ' '], '_', $normalizedKey);

    $gameKeyAliases = [
        'bihar_gk' => 'Bihar GK',
        'bihargk'  => 'Bihar GK'
    ];

    if (isset($gameKeyAliases[$normalizedKey])) {
        $gameName = $gameKeyAliases[$normalizedKey];
    }
}

/* ---------------------------------------------------------
   HELPERS
--------------------------------------------------------- */

function pjmc_json($data, $status = 200)
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

    exit;
}

function pjmc_normalize_board($value)
{
    $v = strtolower(trim((string)$value));

    $v = str_replace(
        [' ', '-', '_'],
        '',
        $v
    );

    if (
        $v === 'biharboard' ||
        $v === 'bseb' ||
        $v === 'bihar'
    ) {
        return 'bihar_board';
    }

    if (
        $v === 'cbse'
    ) {
        return 'cbse';
    }

    return strtolower(trim((string)$value));
}

function pjmc_normalize_class($value)
{
    $v = strtolower(trim((string)$value));

    $v = str_replace(
        ['class', 'standard', 'std', 'th', 'st', 'nd', 'rd', ' '],
        '',
        $v
    );

    if (preg_match('/([6-9]|10)/', $v, $m)) {
        return $m[1];
    }

    return trim((string)$value);
}

function pjmc_normalize_subject($value)
{
    $v = strtolower(trim((string)$value));

    $v = str_replace(
        ['-', ' '],
        '_',
        $v
    );

    $aliases = [
        'math'            => 'mathematics',
        'maths'           => 'mathematics',
        'mathematics'     => 'mathematics',

        'sci'             => 'science',
        'science'         => 'science',

        'socialscience'   => 'social_science',
        'social_science'  => 'social_science',
        'sst'             => 'social_science',
        'social'          => 'social_science',

        'hindi'           => 'hindi',
        'english'         => 'english',
        'maithili'        => 'maithili',
        'sanskrit'        => 'sanskrit'
    ];

    return $aliases[$v] ?? $v;
}

function pjmc_subject_sql($column, $subject)
{
    /*
     * Match common stored forms:
     * Mathematics
     * mathematics
     * Maths
     * math
     * Social Science
     * social_science
     */
    $s = pjmc_normalize_subject($subject);

    $aliases = [
        'mathematics' => [
            'mathematics',
            'math',
            'maths'
        ],
        'science' => [
            'science',
            'sci'
        ],
        'social_science' => [
            'social_science',
            'social science',
            'socialscience',
            'sst',
            'social'
        ],
        'hindi' => ['hindi'],
        'english' => ['english'],
        'maithili' => ['maithili'],
        'sanskrit' => ['sanskrit']
    ];

    $values = $aliases[$s] ?? [$s];

    $parts = [];

    foreach ($values as $v) {
        $parts[] = "LOWER(REPLACE(REPLACE(TRIM($column),' ','_'),'-','_')) = ?";
    }

    return [
        '(' . implode(' OR ', $parts) . ')',
        $values
    ];
}

function pjmc_photo_url($photo)
{
    $photo = trim((string)$photo);

    if ($photo === '') {
        return '';
    }

    /*
     * Absolute URL.
     */
    if (preg_match('/^https?:\/\//i', $photo)) {
        return $photo;
    }

    /*
     * Keep only the filename when a DB value contains a path.
     */
    $normalized = str_replace('\\', '/', $photo);
    $file = basename($normalized);

    if ($file === '' || $file === '.' || $file === '..') {
        return '';
    }

    /*
     * Try the common student-photo locations.
     * The first existing file is used.
     */
    $relativeCandidates = [
        '/uploads/students/' . rawurlencode($file),
        '/student/uploads/students/' . rawurlencode($file),
        '/student/uploads/' . rawurlencode($file),
        '/uploads/' . rawurlencode($file)
    ];

    $diskCandidates = [
        __DIR__ . '/uploads/students/' . $file,
        __DIR__ . '/../uploads/students/' . $file,
        __DIR__ . '/../uploads/' . $file,
        __DIR__ . '/uploads/' . $file
    ];

    $selected = '';

    foreach ($diskCandidates as $i => $disk) {
        if (is_file($disk)) {
            $selected = $relativeCandidates[$i];
            break;
        }
    }

    /*
     * If the file cannot be checked because the site stores the
     * image outside this folder, still try the common URL.
     */
    if ($selected === '') {
        $selected = $relativeCandidates[0];
    }

    $scheme = (
        !empty($_SERVER['HTTPS']) &&
        $_SERVER['HTTPS'] !== 'off'
    ) ? 'https' : 'http';

    $host = $_SERVER['HTTP_HOST'] ?? '';

    if ($host !== '') {
        return $scheme . '://' . $host . $selected;
    }

    return $selected;
}

/* ---------------------------------------------------------
   MAIN
--------------------------------------------------------- */

try {

    /*
     * Read actual game_results columns first.
     * This keeps the API compatible with the upgraded table.
     */
    $columns = [];

    $q = $conn->query("SHOW COLUMNS FROM game_results");

    if ($q) {
        while ($row = $q->fetch(PDO::FETCH_ASSOC)) {
            $columns[$row['Field']] = true;
        }
    }

    if (!$columns) {
        pjmc_json([
            'success' => false,
            'message' => 'game_results table not found or has no columns.'
        ], 500);
    }

    $hasNewFields =
        isset($columns['class_name']) &&
        isset($columns['subject']) &&
        isset($columns['played_at']);

    $hasOldFields =
        isset($columns['total']) &&
        isset($columns['correct']) &&
        isset($columns['wrong']) &&
        isset($columns['attempt_date']);

    /*
     * =======================================================
     * NEW SCHEMA
     * =======================================================
     */
    if ($hasNewFields) {

        /*
         * If only key is supplied, decode it.
         *
         * bihar_board_10
         * cbse_10
         */
        if ($key !== '' && ($board === '' || $class === '')) {

            if (
                preg_match(
                    '/^(bihar_board|cbse)_(6|7|8|9|10)$/i',
                    $key,
                    $m
                )
            ) {
                $board = $m[1];
                $class = $m[2];
            }
        }

        $where  = [];
        $params = [];

        /*
         * BOARD
         */
        if ($board !== '') {

            $normalizedBoard =
                pjmc_normalize_board($board);

            $boardAliases = [
                'bihar_board' => [
                    'bihar_board',
                    'bihar board',
                    'bseb',
                    'bihar'
                ],
                'cbse' => [
                    'cbse',
                    'c.b.s.e',
                    'central board of secondary education'
                ]
            ];

            $aliases =
                $boardAliases[$normalizedBoard]
                ?? [$normalizedBoard];

            $boardParts = [];

            foreach ($aliases as $v) {
                $boardParts[] =
                    "LOWER(REPLACE(REPLACE(TRIM(gr.board),' ','_'),'-','_')) = ?";

                $params[] =
                    str_replace(
                        ' ',
                        '_',
                        strtolower(trim($v))
                    );
            }

            $where[] =
                '(' . implode(' OR ', $boardParts) . ')';
        }

        /*
         * CLASS
         */
        if ($class !== '') {

            $normalizedClass =
                pjmc_normalize_class($class);

            /*
             * Remove common formatting from class_name:
             * Class 10
             * class10
             * 10th
             * 10
             */
            $where[] = "
                REGEXP_REPLACE(
                    LOWER(TRIM(gr.class_name)),
                    '[^0-9]',
                    ''
                ) = ?
            ";

            $params[] = $normalizedClass;
        }

        /*
         * SUBJECT
         */
        if ($subject !== '') {

            [$subjectSql, $subjectParams] =
                pjmc_subject_sql(
                    'gr.subject',
                    $subject
                );

            $where[] = $subjectSql;

            foreach ($subjectParams as $p) {
                $params[] = $p;
            }
        }

        /*
         * GAME NAME
         *
         * Only use this when no board/class/subject filter
         * was requested, or explicitly supplied as an
         * additional category request.
         */
        if (
            $gameName !== '' &&
            $board === '' &&
            $class === '' &&
            $subject === ''
        ) {
            $where[] =
                "LOWER(TRIM(gr.game_name)) = LOWER(?)";

            $params[] = $gameName;
        }

        /*
         * OVERALL:
         * key=overall or no filter
         */
        if (
            $key === 'overall' &&
            $board === '' &&
            $class === '' &&
            $subject === '' &&
            $gameName === ''
        ) {
            $where = [];
            $params = [];
        }

        /*
         * Select only columns that exist.
         * New upgraded database should have these fields.
         */
        $totalColumn =
            isset($columns['total_questions'])
            ? 'gr.total_questions'
            : '0';

        $correctColumn =
            isset($columns['correct_answers'])
            ? 'gr.correct_answers'
            : (
                isset($columns['correct'])
                ? 'gr.correct'
                : '0'
            );

        $wrongColumn =
            isset($columns['wrong_answers'])
            ? 'gr.wrong_answers'
            : (
                isset($columns['wrong'])
                ? 'gr.wrong'
                : '0'
            );

        $percentageColumn =
            isset($columns['percentage'])
            ? 'gr.percentage'
            : '0';

        $playedColumn =
            isset($columns['played_at'])
            ? 'gr.played_at'
            : 'NULL';

        /*
         * BEST ATTEMPT PER STUDENT
         *
         * The same student may have played many times.
         * A result row is eligible as that student's representative
         * only when there is NO better result for the same student
         * in the same Board + Class + Subject.
         *
         * Tie-break:
         *   1. percentage DESC
         *   2. score DESC
         *   3. correct answers DESC
         *   4. earlier played_at wins
         *   5. lower id wins
         */
        $outerWhere = $where
            ? implode(" AND ", $where)
            : "1=1";

        $innerWhere = $where
            ? implode(
                " AND ",
                array_map(
                    function($condition) {
                        return preg_replace(
                            '/\bgr\./',
                            'better.',
                            $condition
                        );
                    },
                    $where
                )
            )
            : "1=1";

        $sql = "
            SELECT
                gr.id AS result_id,
                gr.student_id,
                gr.game_name,
                gr.board,
                gr.class_name,
                gr.subject,
                gr.score,
                $totalColumn AS total_questions,
                $correctColumn AS correct_answers,
                $wrongColumn AS wrong_answers,
                $percentageColumn AS percentage,
                $playedColumn AS played_at,
                s.student_name,
                s.admission_no,
                s.photo
            FROM game_results gr
            INNER JOIN students s
                ON s.id = gr.student_id
            WHERE
                $outerWhere
                AND NOT EXISTS (
                    SELECT 1
                    FROM game_results better
                    WHERE
                        better.student_id = gr.student_id
                        AND $innerWhere
                        AND (
                            CAST(better.percentage AS DECIMAL(10,2))
                                > CAST(gr.percentage AS DECIMAL(10,2))

                            OR (
                                CAST(better.percentage AS DECIMAL(10,2))
                                    = CAST(gr.percentage AS DECIMAL(10,2))
                                AND CAST(better.score AS DECIMAL(10,2))
                                    > CAST(gr.score AS DECIMAL(10,2))
                            )

                            OR (
                                CAST(better.percentage AS DECIMAL(10,2))
                                    = CAST(gr.percentage AS DECIMAL(10,2))
                                AND CAST(better.score AS DECIMAL(10,2))
                                    = CAST(gr.score AS DECIMAL(10,2))
                                AND COALESCE(better.correct_answers,0)
                                    > COALESCE(gr.correct_answers,0)
                            )

                            OR (
                                CAST(better.percentage AS DECIMAL(10,2))
                                    = CAST(gr.percentage AS DECIMAL(10,2))
                                AND CAST(better.score AS DECIMAL(10,2))
                                    = CAST(gr.score AS DECIMAL(10,2))
                                AND COALESCE(better.correct_answers,0)
                                    = COALESCE(gr.correct_answers,0)
                                AND better.played_at < gr.played_at
                            )

                            OR (
                                CAST(better.percentage AS DECIMAL(10,2))
                                    = CAST(gr.percentage AS DECIMAL(10,2))
                                AND CAST(better.score AS DECIMAL(10,2))
                                    = CAST(gr.score AS DECIMAL(10,2))
                                AND COALESCE(better.correct_answers,0)
                                    = COALESCE(gr.correct_answers,0)
                                AND better.played_at = gr.played_at
                                AND better.id < gr.id
                            )
                        )
                )
            ORDER BY
                CAST(gr.percentage AS DECIMAL(10,2)) DESC,
                CAST(gr.score AS DECIMAL(10,2)) DESC,
                COALESCE($correctColumn,0) DESC,
                $playedColumn ASC,
                gr.id ASC
            LIMIT 1
        ";

        /*
         * $where placeholders occur twice:
         * once for the selected attempt and once for the
         * "better attempt" subquery.
         */
        $sqlParams = array_merge($params, $params);

        $stmt = $conn->prepare($sql);
        $stmt->execute($sqlParams);

        $result =
            $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$result) {
            pjmc_json([
                'success' => false,
                'message' => 'इस Board/Class/Subject का अभी कोई result नहीं है.',
                'key' => $key,
                'board' => $board,
                'class' => $class,
                'subject' => $subject,
                'game_name' => $gameName
            ]);
        }

        $photoUrl =
            pjmc_photo_url(
                $result['photo'] ?? ''
            );

        pjmc_json([
            'success' => true,

            'result_id' =>
                (int)$result['result_id'],

            'student_id' =>
                (int)$result['student_id'],

            'student_name' =>
                (string)$result['student_name'],

            'admission_no' =>
                (string)($result['admission_no'] ?? ''),

            'student_photo' =>
                $photoUrl,

            'game_name' =>
                (string)($result['game_name'] ?? ''),

            'board' =>
                (string)($result['board'] ?? ''),

            'class_name' =>
                (string)($result['class_name'] ?? ''),

            'subject' =>
                (string)($result['subject'] ?? ''),

            'score' =>
                (float)($result['score'] ?? 0),

            'total' =>
                (int)($result['total_questions'] ?? 0),

            'correct' =>
                (int)($result['correct_answers'] ?? 0),

            'wrong' =>
                (int)($result['wrong_answers'] ?? 0),

            'percentage' =>
                (float)($result['percentage'] ?? 0),

            'attempt_date' =>
                $result['played_at'] ?? null
        ]);
    }

    /*
     * =======================================================
     * OLD SCHEMA COMPATIBILITY
     * =======================================================
     *
     * This section is only used if the upgraded columns do not
     * exist.
     */
    if ($hasOldFields) {

        if ($gameName === '' && $key !== '') {
            $gameName = $key;
        }

        if ($gameName === '') {
            pjmc_json([
                'success' => false,
                'message' => 'Old database requires game_name.'
            ]);
        }

        $stmt = $conn->prepare("
            SELECT
                gr.id AS result_id,
                gr.student_id,
                gr.game_name,
                gr.score,
                gr.total,
                gr.correct,
                gr.wrong,
                gr.percentage,
                gr.attempt_date,
                s.student_name,
                s.admission_no,
                s.photo
            FROM game_results gr
            INNER JOIN students s
                ON s.id = gr.student_id
            WHERE LOWER(TRIM(gr.game_name))
                  = LOWER(TRIM(?))
            ORDER BY
                gr.percentage DESC,
                gr.score DESC,
                gr.correct DESC,
                gr.attempt_date ASC,
                gr.id ASC
            LIMIT 1
        ");

        $stmt->execute([$gameName]);

        $result =
            $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$result) {
            pjmc_json([
                'success' => false,
                'message' => 'इस game का अभी कोई result नहीं है.',
                'game_name' => $gameName
            ]);
        }

        pjmc_json([
            'success' => true,

            'result_id' =>
                (int)$result['result_id'],

            'student_id' =>
                (int)$result['student_id'],

            'student_name' =>
                (string)$result['student_name'],

            'admission_no' =>
                (string)($result['admission_no'] ?? ''),

            'student_photo' =>
                pjmc_photo_url(
                    $result['photo'] ?? ''
                ),

            'game_name' =>
                (string)$result['game_name'],

            'board' => '',

            'class_name' => '',

            'subject' => '',

            'score' =>
                (float)$result['score'],

            'total' =>
                (int)$result['total'],

            'correct' =>
                (int)$result['correct'],

            'wrong' =>
                (int)$result['wrong'],

            'percentage' =>
                (float)$result['percentage'],

            'attempt_date' =>
                $result['attempt_date']
        ]);
    }

    pjmc_json([
        'success' => false,
        'message' => 'game_results table schema is not supported.'
    ], 500);

} catch (Throwable $e) {

    error_log(
        'PJMC TOPPER API ERROR: ' .
        $e->getMessage()
    );

    /*
     * During testing, return the actual database error.
     * This makes debugging much easier.
     */
    pjmc_json([
        'success' => false,
        'message' => 'Top performer fetch error.',
        'error' => $e->getMessage()
    ], 500);
}
?>
