<?php

// =========================================================
// PJMC TOP PERFORMER API
// =========================================================

header('Content-Type: application/json; charset=utf-8');

require_once("../config.php");


// =========================================================
// GAME NAME
// =========================================================

$gameName = trim(
    (string)($_GET['game_name'] ?? 'Bihar GK')
);

if ($gameName === '') {
    $gameName = 'Bihar GK';
}


// =========================================================
// GET TOP PERFORMER
// =========================================================
//
// सबसे ज्यादा percentage वाला result
// अगर percentage बराबर है तो:
// 1. ज्यादा score
// 2. latest attempt
//
// =========================================================

try {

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

        WHERE gr.game_name = ?

        ORDER BY
            gr.percentage DESC,
            gr.score DESC,
            gr.attempt_date DESC,
            gr.id DESC

        LIMIT 1
    ");

    $stmt->execute([
        $gameName
    ]);

    $result =
        $stmt->fetch(PDO::FETCH_ASSOC);


    // =====================================================
    // NO RESULT
    // =====================================================

    if (!$result) {

        echo json_encode([
            "success" => false,
            "message" => "अभी कोई game result उपलब्ध नहीं है",
            "game_name" => $gameName
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }


    // =====================================================
    // PHOTO
    // =====================================================

    $photoFileName =
        trim(
            (string)($result['photo'] ?? '')
        );


    if ($photoFileName === '') {
        $photoFileName = 'default.png';
    }


    $photoDiskPath =
        __DIR__ .
        '/../uploads/students/' .
        basename($photoFileName);


    if (!is_file($photoDiskPath)) {
        $photoFileName = 'default.png';
    }


    // =====================================================
    // WEBSITE BASE URL
    // =====================================================

    $baseUrl =
        'https://shivamonline.gt.tc';


    // =====================================================
    // FULL PHOTO URL
    // =====================================================

    $studentPhoto =
        $baseUrl .
        '/uploads/students/' .
        rawurlencode(
            basename($photoFileName)
        );


    // =====================================================
    // SUCCESS
    // =====================================================

    echo json_encode([

        "success" => true,

        "message" =>
            "Top performer found",

        "game_name" =>
            $result['game_name'],

        "result_id" =>
            (int)$result['result_id'],

        "student_id" =>
            (int)$result['student_id'],

        "student_name" =>
            $result['student_name'],

        "admission_no" =>
            $result['admission_no'],

        "student_photo" =>
            $studentPhoto,

        "score" =>
            (int)$result['score'],

        "total" =>
            (int)$result['total'],

        "correct" =>
            (int)$result['correct'],

        "wrong" =>
            (int)$result['wrong'],

        "percentage" =>
            (float)$result['percentage'],

        "attempt_date" =>
            $result['attempt_date']

    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

    exit;


} catch (Throwable $e) {

    echo json_encode([

        "success" => false,

        "message" =>
            "Top performer fetch error",

        "error" =>
            $e->getMessage()

    ], JSON_UNESCAPED_UNICODE);

    exit;
}