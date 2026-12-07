<?php
error_reporting(E_ALL);
ini_set('display_errors','0');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../../config.php';
header('Content-Type: application/json; charset=utf-8');

function respond($success, $message='', $data=[], $status=200){
    http_response_code($status);
    echo json_encode(array_merge(['success'=>$success,'message'=>$message],$data), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
}

if (!isset($_SESSION['admin_id'])) {
    respond(false,'Admin login required.',[],401);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(false,'Invalid request method.',[],405);
}

$csrf=(string)($_POST['csrf']??'');
if (empty($_SESSION['student_art_csrf']) || !hash_equals($_SESSION['student_art_csrf'],$csrf)) {
    respond(false,'Invalid request token.',[],403);
}

$id=(int)($_POST['id']??0);
$delta=(int)($_POST['delta']??0);

if ($id<=0 || !in_array($delta,[-1,1],true)) {
    respond(false,'Invalid like adjustment.',[],400);
}

try {
    $stmt=$conn->prepare("SELECT id, admin_like_adjustment FROM website_student_art WHERE id=? LIMIT 1");
    $stmt->execute([$id]);
    $art=$stmt->fetch(PDO::FETCH_ASSOC);
    if(!$art){ respond(false,'Artwork not found.',[],404); }

    $conn->beginTransaction();

    $update=$conn->prepare("\n        UPDATE website_student_art\n        SET admin_like_adjustment = COALESCE(admin_like_adjustment,0) + ?\n        WHERE id=?\n        LIMIT 1\n    ");
    $update->execute([$delta,$id]);

    $stmt=$conn->prepare("SELECT GREATEST(0, COALESCE((SELECT COUNT(*) FROM student_art_likes WHERE art_id=?),0) + COALESCE(admin_like_adjustment,0)) FROM website_student_art WHERE id=? LIMIT 1");
    $stmt->execute([$id,$id]);
    $final=(int)$stmt->fetchColumn();

    $conn->commit();
    respond(true,$delta>0?'Like increased.':'Like decreased.',['like_count'=>$final]);
} catch(Throwable $e){
    if($conn->inTransaction()) $conn->rollBack();
    error_log('Admin Art Like Adjustment Error: '.$e->getMessage());
    respond(false,'Like update नहीं हो सका.',[],500);
}
