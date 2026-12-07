<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

// Student ID se latest payment ki actual ID automatic nikalo
$studentId = (int)($_GET['student_id'] ?? 0);

if ($studentId <= 0) {
    die("Invalid Student ID");
}

$stmt = $conn->prepare("
    SELECT id
    FROM fees
    WHERE student_id = ?
      AND transaction_type = 'payment'
      AND COALESCE(is_deleted, 0) = 0
    ORDER BY
        COALESCE(NULLIF(payment_date, '0000-00-00'), entry_date) DESC,
        COALESCE(NULLIF(payment_time, ''), entry_time, '00:00:00') DESC,
        id DESC
    LIMIT 1
");

$stmt->execute([$studentId]);

$latestPayment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$latestPayment) {
    die("इस विद्यार्थी की कोई भुगतान रसीद उपलब्ध नहीं है।");
}

$paymentId = (int)$latestPayment['id'];

header("Location: thermal_print.php?id=" . $paymentId);
exit;
