<?php

// ===============================
// Database Configuration
// ===============================

$host = "sql303.infinityfree.com";
$dbname = "if0_42506984_pjmc";
$username = "if0_42506984";
$password = "***************";

try {

    $conn = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );

    $conn->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    $conn->setAttribute(
        PDO::ATTR_DEFAULT_FETCH_MODE,
        PDO::FETCH_ASSOC
    );

    // ===============================
    // MySQL Timezone - India
    // ===============================

    $conn->exec("SET time_zone = '+05:30'");

} catch (PDOException $e) {

    die("Database Connection Failed : " . $e->getMessage());

}

// ===============================
// Project Settings
// ===============================

date_default_timezone_set("Asia/Kolkata");

define(
    "SITE_NAME",
    "Pawan Jha Mathematics Classes"
);