<?php
// Existing receipt links are intentionally routed to the Hindi thermal bill.
// This keeps old bookmarks/buttons working while using the new thermal receipt.
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['admin_id'])) {
    header("Location:../login.php");
    exit;
}
$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { die("Invalid Receipt ID"); }
header("Location: thermal_print.php?id=" . $id);
exit;
