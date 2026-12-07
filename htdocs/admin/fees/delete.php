<?php
error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()===PHP_SESSION_NONE){ session_start(); }
if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}
require_once("../../config.php");

$id=(int)($_GET['id'] ?? 0);
if($id<=0){ die("Invalid Request"); }

$stmt=$conn->prepare("
    SELECT student_id
    FROM fees
    WHERE id=?
    LIMIT 1
");
$stmt->execute([$id]);
$studentId=(int)($stmt->fetchColumn() ?: 0);

if($studentId<=0){ die("Transaction Not Found"); }

$up=$conn->prepare("
    UPDATE fees
    SET is_deleted=1,
        status='Cancelled',
        deleted_at=NOW(),
        deleted_by=?,
        updated_at=NOW(),
        updated_by=?
    WHERE id=?
");
$up->execute([
    (int)$_SESSION['admin_id'],
    (int)$_SESSION['admin_id'],
    $id
]);

header("Location:ledger.php?id=".$studentId);
exit;
