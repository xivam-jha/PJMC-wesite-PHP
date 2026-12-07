<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

require_once('../../config.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: all_results.php');
    exit;
}

try {
    $conn->beginTransaction();

    $stmt = $conn->query("
        SELECT answer_copy
        FROM results
        WHERE answer_copy IS NOT NULL
          AND TRIM(answer_copy) <> ''
    ");

    $files = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $conn->exec("DELETE FROM results");

    $conn->commit();

    foreach ($files as $file) {
        $file = trim((string)$file);
        if ($file === '') {
            continue;
        }

        $fullPath = __DIR__ . '/../../uploads/results/' . ltrim($file, '/\\');

        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    header('Location: all_results.php?deleted_all=1');
    exit;

} catch (Throwable $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    die(
        'Could not delete all results: ' .
        htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')
    );
}
