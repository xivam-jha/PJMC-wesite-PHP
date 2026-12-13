<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode([
        'status' => 'error',
        'message' => 'Admin session expired. Please login again.'
    ]);
    exit;
}

require_once('../../config.php');

$password = trim((string)($_POST['password'] ?? ''));

if ($password === '') {
    echo json_encode([
        'status' => 'error',
        'message' => 'Please enter Admin Password.'
    ]);
    exit;
}

try {
    // The project intentionally uses plain-text admin passwords.
    // Do not query optional columns such as admins.status here because
    // the live schema is not guaranteed to contain them.
    $stmt = $conn->prepare('SELECT password FROM admins WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$_SESSION['admin_id']]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$admin) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Admin account not found.'
        ]);
        exit;
    }

    if ($password !== (string)$admin['password']) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Incorrect Admin Password.'
        ]);
        exit;
    }

    $_SESSION['security_verified'] = true;
    $_SESSION['security_verified_time'] = time();

    echo json_encode([
        'status' => 'success',
        'message' => 'Verification successful.'
    ]);
    exit;
} catch (Throwable $e) {
    error_log('Admin security verification error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Server Error. Please try again.'
    ]);
    exit;
}
