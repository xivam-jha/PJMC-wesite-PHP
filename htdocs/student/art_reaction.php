<?php
/*
=========================================================
PJMC STUDENT PORTAL
STUDENT ART REACTION ENDPOINT

File:
student/art_reaction.php

Purpose:
- Logged-in student can select/change/remove one reaction
  on an APPROVED artwork.
- One student has only one reaction per artwork.
- Reactions are stored separately in student_art_reactions.
- Final like count is NOT modified here.
=========================================================
*/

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

function jsonResponse(bool $success, string $message = '', array $data = [], int $status = 200): void
{
    http_response_code($status);

    echo json_encode(
        array_merge([
            'success' => $success,
            'message' => $message
        ], $data),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    exit;
}

/* =========================================================
   LOGIN CHECK
========================================================= */

if (empty($_SESSION['student_id'])) {
    jsonResponse(false, 'Login required.', [], 401);
}

/* =========================================================
   METHOD CHECK
========================================================= */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Invalid request method.', [], 405);
}

require_once('../config.php');
date_default_timezone_set('Asia/Kolkata');

/* =========================================================
   INPUT
========================================================= */

$studentId = (int)$_SESSION['student_id'];
$artId     = isset($_POST['art_id']) ? (int)$_POST['art_id'] : 0;
$reaction  = trim((string)($_POST['reaction'] ?? ''));

/*
 * These are the reaction choices shown in the student UI.
 * Keep this list fixed so arbitrary values cannot be stored.
 */
$allowedReactions = [
    'love',
    'wow',
    'creative',
    'inspiring',
    'clap'
];

if ($studentId <= 0 || $artId <= 0) {
    jsonResponse(false, 'Invalid artwork.', [], 400);
}

if ($reaction !== '' && !in_array($reaction, $allowedReactions, true)) {
    jsonResponse(false, 'Invalid reaction.', [], 400);
}

try {

    /* =====================================================
       VERIFY STUDENT
    ===================================================== */

    $studentStmt = $conn->prepare("
        SELECT id
        FROM students
        WHERE id = ?
        LIMIT 1
    ");

    $studentStmt->execute([$studentId]);

    if (!$studentStmt->fetchColumn()) {
        jsonResponse(false, 'Student not found.', [], 403);
    }

    /* =====================================================
       VERIFY PUBLIC ARTWORK
    ===================================================== */

    $artStmt = $conn->prepare("
        SELECT id
        FROM website_student_art
        WHERE id = ?
          AND is_active = 1
          AND (
                approval_status = 'approved'
                OR approval_status IS NULL
              )
        LIMIT 1
    ");

    $artStmt->execute([$artId]);

    if (!$artStmt->fetchColumn()) {
        jsonResponse(false, 'This artwork is not available for reaction.', [], 404);
    }

    /* =====================================================
       GET CURRENT STUDENT REACTION
    ===================================================== */

    $currentStmt = $conn->prepare("
        SELECT id, reaction
        FROM student_art_reactions
        WHERE art_id = ?
          AND student_id = ?
        LIMIT 1
    ");

    $currentStmt->execute([$artId, $studentId]);
    $current = $currentStmt->fetch(PDO::FETCH_ASSOC);

    /*
     * Empty reaction = remove existing reaction.
     * Same reaction again = remove it as a toggle.
     * Different reaction = change it.
     * New reaction = insert it.
     */

    $conn->beginTransaction();

    if ($reaction === '') {

        if ($current) {
            $deleteStmt = $conn->prepare("
                DELETE FROM student_art_reactions
                WHERE id = ?
                LIMIT 1
            ");

            $deleteStmt->execute([(int)$current['id']]);
        }

        $myReaction = null;

    } elseif ($current) {

        if ((string)$current['reaction'] === $reaction) {

            $deleteStmt = $conn->prepare("
                DELETE FROM student_art_reactions
                WHERE id = ?
                LIMIT 1
            ");

            $deleteStmt->execute([(int)$current['id']]);

            $myReaction = null;

        } else {

            $updateStmt = $conn->prepare("
                UPDATE student_art_reactions
                SET reaction = ?,
                    updated_at = ?
                WHERE id = ?
                LIMIT 1
            ");

            $updateStmt->execute([
                $reaction,
                date('Y-m-d H:i:s'),
                (int)$current['id']
            ]);

            $myReaction = $reaction;
        }

    } else {

        try {

            $insertStmt = $conn->prepare("
                INSERT INTO student_art_reactions
                    (art_id, student_id, reaction, created_at, updated_at)
                VALUES
                    (?, ?, ?, ?, NULL)
            ");

            $insertStmt->execute([
                $artId,
                $studentId,
                $reaction,
                date('Y-m-d H:i:s')
            ]);

            $myReaction = $reaction;

        } catch (PDOException $e) {

            /*
             * Protection for a simultaneous request hitting
             * the UNIQUE (art_id, student_id) key.
             */
            $recheckStmt = $conn->prepare("
                SELECT id, reaction
                FROM student_art_reactions
                WHERE art_id = ?
                  AND student_id = ?
                LIMIT 1
            ");

            $recheckStmt->execute([$artId, $studentId]);
            $recheck = $recheckStmt->fetch(PDO::FETCH_ASSOC);

            if (!$recheck) {
                throw $e;
            }

            $updateStmt = $conn->prepare("
                UPDATE student_art_reactions
                SET reaction = ?,
                    updated_at = ?
                WHERE id = ?
                LIMIT 1
            ");

            $updateStmt->execute([
                $reaction,
                date('Y-m-d H:i:s'),
                (int)$recheck['id']
            ]);

            $myReaction = $reaction;
        }
    }

    /* =====================================================
       REACTION TOTALS
    ===================================================== */

    $reactionStmt = $conn->prepare("
        SELECT reaction, COUNT(*) AS total
        FROM student_art_reactions
        WHERE art_id = ?
        GROUP BY reaction
    ");

    $reactionStmt->execute([$artId]);

    $reactionCounts = [
        'love'      => 0,
        'wow'       => 0,
        'creative' => 0,
        'inspiring'=> 0,
        'clap'     => 0
    ];

    while ($row = $reactionStmt->fetch(PDO::FETCH_ASSOC)) {
        $type = (string)$row['reaction'];

        if (array_key_exists($type, $reactionCounts)) {
            $reactionCounts[$type] = (int)$row['total'];
        }
    }

    $totalReactions = array_sum($reactionCounts);

    $conn->commit();

    jsonResponse(
        true,
        $myReaction === null
            ? 'Reaction removed.'
            : 'Reaction updated.',
        [
            'art_id' => $artId,
            'my_reaction' => $myReaction,
            'reaction_counts' => $reactionCounts,
            'total_reactions' => $totalReactions
        ]
    );

} catch (Throwable $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    error_log('Student Art Reaction Error: ' . $e->getMessage());

    jsonResponse(
        false,
        'Reaction update नहीं हो सका. बाद में फिर कोशिश करें.',
        [],
        500
    );
}
?>
