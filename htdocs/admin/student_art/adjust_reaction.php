<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../../config.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['admin_id'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

$csrf = (string)($_POST['csrf'] ?? '');
$sessionCsrf = (string)($_SESSION['student_art_csrf'] ?? '');
if ($csrf === '' || $sessionCsrf === '' || !hash_equals($sessionCsrf, $csrf)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'CSRF validation failed']);
    exit;
}

$id = (int)($_POST['id'] ?? 0);
$reaction = strtolower(trim((string)($_POST['reaction'] ?? '')));
$delta = (int)($_POST['delta'] ?? 0);

$allowed = [
    'love' => 'admin_reaction_love_adjustment',
    'wow' => 'admin_reaction_wow_adjustment',
    'creative' => 'admin_reaction_creative_adjustment',
    'inspiring' => 'admin_reaction_inspiring_adjustment',
    'clap' => 'admin_reaction_clap_adjustment'
];

if ($id <= 0 || !isset($allowed[$reaction]) || !in_array($delta, [1, -1], true)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid data']);
    exit;
}

$column = $allowed[$reaction];

try {
    $stmt = $conn->prepare("SELECT `$column` FROM website_student_art WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Artwork not found']);
        exit;
    }

    $current = (int)($row[$column] ?? 0);
    $newValue = $current + $delta;
    if ($newValue < -1000000) $newValue = -1000000;

    $update = $conn->prepare("UPDATE website_student_art SET `$column` = ? WHERE id = ?");
    $update->execute([$newValue, $id]);

    $actualStmt = $conn->prepare("SELECT COUNT(*) FROM student_art_reactions WHERE art_id = ? AND reaction = ?");
    $actualStmt->execute([$id, $reaction]);
    $actual = (int)$actualStmt->fetchColumn();

    $final = max(0, $actual + $newValue);

    echo json_encode([
        'success' => true,
        'reaction' => $reaction,
        'reaction_count' => $final,
        'admin_adjustment' => $newValue
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
