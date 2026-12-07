<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

$studentId = (int)($_GET['id'] ?? 0);

if ($studentId <= 0) {
    die("Invalid Student ID");
}

/* =========================
   FIND LAST PAYMENT
========================= */

$stmt = $conn->prepare("
    SELECT id
    FROM fees
    WHERE student_id = ?
      AND transaction_type = 'payment'
      AND COALESCE(is_deleted,0) = 0
    ORDER BY
        COALESCE(NULLIF(payment_date,'0000-00-00'), entry_date) DESC,
        COALESCE(NULLIF(payment_time,''), entry_time) DESC,
        id DESC
    LIMIT 1
");

$stmt->execute([$studentId]);

$paymentId = (int)$stmt->fetchColumn();

if ($paymentId <= 0) {
    /* कोई payment नहीं मिली तो student ledger खोलें */
    header("Location:ledger.php?id=" . $studentId);
    exit;
}

/* =========================
   OPEN LAST PAYMENT THERMAL BILL
========================= */

header("Location: thermal_print.php?id=" . $paymentId);
exit;