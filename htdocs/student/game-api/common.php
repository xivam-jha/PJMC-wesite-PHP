<?php
declare(strict_types=1);
ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
const GAME_URL = 'https://xivam-jha.github.io/pjmc_solar_system/';
const GAME_ORIGIN = 'https://xivam-jha.github.io';

function reply(int $status, array $payload): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function api_headers(string $method): void {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== GAME_ORIGIN) reply(403, ['error' => 'Origin not allowed']);
    header('Access-Control-Allow-Origin: '.GAME_ORIGIN);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: '.$method.', OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
    if ($_SERVER['REQUEST_METHOD'] !== $method) reply(405, ['error' => 'Method not allowed']);
}
function db(): PDO {
    require __DIR__.'/../../config.php';
    if (!isset($conn) || !($conn instanceof PDO)) throw new RuntimeException('PDO connection unavailable');
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    return $conn;
}
function student(PDO $db, int $id): array {
    $query = $db->prepare('SELECT id, student_name FROM students WHERE id = ?');
    $query->execute([$id]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    if (!$row) reply(401, ['error' => 'Student account unavailable']);
    return ['id' => (string)$row['id'], 'name' => (string)$row['student_name']];
}
function base64url(string $bytes): string {
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}
function token_hash(string $token): string { return hash('sha256', $token); }
