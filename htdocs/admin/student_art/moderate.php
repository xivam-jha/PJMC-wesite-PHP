<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../../config.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$csrf = (string)($_POST['csrf'] ?? '');
if (
    empty($_SESSION['student_art_csrf']) ||
    !hash_equals($_SESSION['student_art_csrf'], $csrf)
) {
    http_response_code(403);
    exit('Invalid request. Please refresh and try again.');
}

$id = (int)($_POST['id'] ?? 0);
$action = strtolower(trim((string)($_POST['action'] ?? '')));
$reason = trim((string)($_POST['rejected_reason'] ?? ''));

if ($id <= 0 || !in_array($action, ['approve', 'reject'], true)) {
    header('Location: index.php');
    exit;
}

$stmt = $conn->prepare("\n    SELECT id, approval_status, submitted_by_student\n    FROM website_student_art\n    WHERE id = ?\n    LIMIT 1\n");
$stmt->execute([$id]);
$art = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$art) {
    exit('Artwork not found.');
}

if ((int)($art['submitted_by_student'] ?? 0) !== 1) {
    header('Location: index.php');
    exit;
}

if ($action === 'approve') {
    $update = $conn->prepare("\n        UPDATE website_student_art\n        SET\n            approval_status = 'approved',\n            is_active = 1,\n            rejected_reason = NULL,\n            approved_at = NOW(),\n            approved_by = ?\n        WHERE id = ?\n        LIMIT 1\n    ");
    $update->execute([(int)$_SESSION['admin_id'], $id]);
} else {
    if ($reason === '') {
        exit('Reject reason is required.');
    }

    $update = $conn->prepare("\n        UPDATE website_student_art\n        SET\n            approval_status = 'rejected',\n            is_active = 0,\n            rejected_reason = ?,\n            approved_at = NULL,\n            approved_by = NULL\n        WHERE id = ?\n        LIMIT 1\n    ");
    $update->execute([$reason, $id]);
}

header('Location: index.php');
exit;
