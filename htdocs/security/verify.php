<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header("Content-Type: application/json; charset=UTF-8");

/* =====================================================
   ADMIN LOGIN CHECK
===================================================== */

if (!isset($_SESSION['admin_id'])) {

    echo json_encode([
        "status"  => "error",
        "message" => "Unauthorized Access"
    ]);

    exit;
}

/* =====================================================
   DATABASE
===================================================== */

require_once("../config.php");

/* =====================================================
   ONLY POST REQUEST
===================================================== */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    echo json_encode([
        "status"  => "error",
        "message" => "Invalid Request"
    ]);

    exit;
}

/* =====================================================
   PASSWORD
===================================================== */

$password = trim($_POST['password'] ?? '');

if ($password === '') {

    echo json_encode([
        "status"  => "error",
        "message" => "Password Required"
    ]);

    exit;
}

/* =====================================================
   GET ADMIN
===================================================== */

$stmt = $conn->prepare("
    SELECT
        id,
        password
    FROM admins
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([
    (int)$_SESSION['admin_id']
]);

$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin) {

    echo json_encode([
        "status"  => "error",
        "message" => "Admin Not Found"
    ]);

    exit;
}

/* =====================================================
   VERIFY PASSWORD
===================================================== */

/*
 * अभी तुम्हारे database में password जिस तरह stored है,
 * उसी हिसाब से direct comparison रखा गया है।
 */

if ($password === (string)$admin['password']) {

    $_SESSION['security_verified'] = true;
    $_SESSION['security_verified_time'] = time();

    echo json_encode([
        "status"  => "success",
        "message" => "Password Verified"
    ]);

    exit;
}

/* =====================================================
   WRONG PASSWORD
===================================================== */

echo json_encode([
    "status"  => "failed",
    "message" => "Incorrect Password"
]);

exit;
?>