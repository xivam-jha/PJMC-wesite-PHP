<?php

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config.php';


/* =========================================================
   GET ACTIVE UPDATE
   ========================================================= */

try {

    $stmt = $conn->prepare(
        "SELECT
            id,
            version_name,
            apk_file,
            update_title,
            update_message,
            mandatory,
            created_at
         FROM app_updates
         WHERE is_active = 1
         ORDER BY id DESC
         LIMIT 1"
    );

    $stmt->execute();

    $update = $stmt->fetch(PDO::FETCH_ASSOC);


    /* =====================================================
       NO UPDATE
       ===================================================== */

    if (!$update) {

        echo json_encode([
            "success" => true,
            "update_available" => false
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }


    /* =====================================================
       RESPONSE
       ===================================================== */

    echo json_encode([

        "success" => true,

        "update_available" => true,

        "update" => [

            "id" =>
                (int)$update['id'],

            "version_name" =>
                $update['version_name'],

            "apk_file" =>
                $update['apk_file'],

            "update_title" =>
                $update['update_title'] ?? "",

            "update_message" =>
                $update['update_message'] ?? "",

            "mandatory" =>
                (int)$update['mandatory'],

            "created_at" =>
                $update['created_at']

        ]

    ], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {

    http_response_code(500);

    echo json_encode([

        "success" => false,

        "update_available" => false,

        "message" =>
            "Unable to check app update."

    ], JSON_UNESCAPED_UNICODE);

}