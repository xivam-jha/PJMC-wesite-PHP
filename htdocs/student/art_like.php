<?php
/*
=========================================================
PJMC STUDENT PORTAL
STUDENT ART LIKE ENDPOINT

File:
student/art_like.php

Purpose:
- Logged-in student can like/unlike an APPROVED artwork.
- One student can have only one like per artwork.
- Student likes are stored separately in:
    student_art_likes
- Admin adjustment remains in:
    website_student_art.admin_like_adjustment
- Response exposes only FINAL like total to the student.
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

if ($studentId <= 0 || $artId <= 0) {
    jsonResponse(false, 'Invalid artwork.', [], 400);
}

/* =========================================================
   VERIFY STUDENT
========================================================= */

try {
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
       VERIFY ARTWORK IS PUBLICLY AVAILABLE
    ===================================================== */

    $artStmt = $conn->prepare("
        SELECT
            id,
            COALESCE(admin_like_adjustment, 0) AS admin_like_adjustment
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
    $art = $artStmt->fetch(PDO::FETCH_ASSOC);

    if (!$art) {
        jsonResponse(false, 'This artwork is not available for liking.', [], 404);
    }

    /* =====================================================
       TOGGLE LIKE
    ===================================================== */

    $conn->beginTransaction();

    $existingStmt = $conn->prepare("
        SELECT id
        FROM student_art_likes
        WHERE art_id = ?
          AND student_id = ?
        LIMIT 1
    ");

    $existingStmt->execute([$artId, $studentId]);
    $existingLikeId = $existingStmt->fetchColumn();

    if ($existingLikeId) {
        $deleteStmt = $conn->prepare("
            DELETE FROM student_art_likes
            WHERE id = ?
            LIMIT 1
        ");

        $deleteStmt->execute([(int)$existingLikeId]);
        $liked = false;
    } else {
        $insertStmt = $conn->prepare("
            INSERT INTO student_art_likes
                (art_id, student_id, created_at)
            VALUES
                (?, ?, ?)
        ");

        try {
            $insertStmt->execute([
                $artId,
                $studentId,
                date('Y-m-d H:i:s')
            ]);

            $liked = true;
        } catch (PDOException $e) {
            /*
             * Unique key protection:
             * if two requests arrive together, simply re-check
             * the final state instead of creating duplicate likes.
             */
            $recheckStmt = $conn->prepare("
                SELECT id
                FROM student_art_likes
                WHERE art_id = ?
                  AND student_id = ?
                LIMIT 1
            ");

            $recheckStmt->execute([$artId, $studentId]);
            $recheckId = $recheckStmt->fetchColumn();

            if ($recheckId) {
                $liked = true;
            } else {
                throw $e;
            }
        }
    }

    /* =====================================================
       FINAL LIKE COUNT
       student likes + admin adjustment
       Never allow a negative final total.
    ===================================================== */

    $countStmt = $conn->prepare("
        SELECT
            COUNT(*) AS student_like_count,
            COALESCE(
                (
                    SELECT admin_like_adjustment
                    FROM website_student_art
                    WHERE id = ?
                    LIMIT 1
                ),
                0
            ) AS admin_adjustment
        FROM student_art_likes
        WHERE art_id = ?
    ");

    $countStmt->execute([$artId, $artId]);
    $counts = $countStmt->fetch(PDO::FETCH_ASSOC);

    $studentLikeCount = (int)($counts['student_like_count'] ?? 0);
    $adminAdjustment  = (int)($counts['admin_adjustment'] ?? 0);

    $finalLikeCount = max(0, $studentLikeCount + $adminAdjustment);

    $conn->commit();

    /* =====================================================
       RESPONSE
       Only final total is exposed; admin adjustment details
       are intentionally NOT returned.
    ===================================================== */

    jsonResponse(
        true,
        $liked ? 'Like added.' : 'Like removed.',
        [
            'art_id' => $artId,
            'liked'  => $liked,
            'like_count' => $finalLikeCount
        ]
    );

} catch (Throwable $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    error_log('Student Art Like Error: ' . $e->getMessage());

    jsonResponse(false, 'Like update नहीं हो सका. बाद में फिर कोशिश करें.', [], 500);
}
?>
