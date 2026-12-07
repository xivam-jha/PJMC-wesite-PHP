<?php

// =========================================================
// PJMC GAME RESULT API
// =========================================================

header('Content-Type: application/json; charset=utf-8');

require_once("../config.php");


// =========================================================
// ONLY POST REQUEST
// =========================================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    echo json_encode([
        "success" => false,
        "message" => "Only POST request allowed"
    ], JSON_UNESCAPED_UNICODE);

    exit;
}


// =========================================================
// READ POST DATA
// =========================================================

$studentId = (int)($_POST['student_id'] ?? 0);

$gameName = trim(
    (string)($_POST['game_name'] ?? 'Bihar GK')
);

$score = (int)($_POST['score'] ?? 0);

$total = (int)($_POST['total'] ?? 0);

$correct = (int)($_POST['correct'] ?? 0);

$wrong = (int)($_POST['wrong'] ?? 0);


// =========================================================
// BASIC VALIDATION
// =========================================================

if ($studentId <= 0) {

    echo json_encode([
        "success" => false,
        "message" => "Invalid student ID"
    ], JSON_UNESCAPED_UNICODE);

    exit;
}


if ($gameName === '') {
    $gameName = 'Bihar GK';
}


if ($total <= 0) {

    echo json_encode([
        "success" => false,
        "message" => "Invalid total questions"
    ], JSON_UNESCAPED_UNICODE);

    exit;
}


if ($score < 0) {
    $score = 0;
}

if ($correct < 0) {
    $correct = 0;
}

if ($wrong < 0) {
    $wrong = 0;
}


// =========================================================
// LIMIT VALUES
// =========================================================

if ($correct > $total) {
    $correct = $total;
}

if ($wrong > $total) {
    $wrong = $total;
}

if ($score > $total) {
    $score = $total;
}


// =========================================================
// CHECK STUDENT
// =========================================================

try {

    $studentStmt = $conn->prepare("
        SELECT
            id,
            student_name,
            photo
        FROM students
        WHERE id = ?
        LIMIT 1
    ");

    $studentStmt->execute([
        $studentId
    ]);

    $student = $studentStmt->fetch(PDO::FETCH_ASSOC);


    if (!$student) {

        echo json_encode([
            "success" => false,
            "message" => "Student not found"
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }


// =========================================================
// CALCULATE PERCENTAGE
// =========================================================

    $percentage =
        round(
            ($score / $total) * 100,
            2
        );


// =========================================================
// SAVE RESULT
// =========================================================

    $stmt = $conn->prepare("
        INSERT INTO game_results
        (
            student_id,
            game_name,
            score,
            total,
            correct,
            wrong,
            percentage,
            attempt_date
        )
        VALUES
        (
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            NOW()
        )
    ");

    $stmt->execute([
        $studentId,
        $gameName,
        $score,
        $total,
        $correct,
        $wrong,
        $percentage
    ]);


// =========================================================
// SUCCESS RESPONSE
// =========================================================

    echo json_encode([
        "success" => true,

        "message" => "Game result saved successfully",

        "result_id" =>
            (int)$conn->lastInsertId(),

        "student_id" =>
            (int)$student['id'],

        "student_name" =>
            $student['student_name'],

        "score" =>
            $score,

        "total" =>
            $total,

        "correct" =>
            $correct,

        "wrong" =>
            $wrong,

        "percentage" =>
            $percentage,

        "game_name" =>
            $gameName

    ], JSON_UNESCAPED_UNICODE);

    exit;


} catch (Throwable $e) {

    echo json_encode([
        "success" => false,
        "message" => "Result save error",
        "error" => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);

    exit;
}