<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
if (session_status() === PHP_SESSION_NONE) session_name('PJMC_STUDENT_SESSION');
session_start();
header("Content-Type: application/json; charset=UTF-8");

if (!isset($_SESSION['student_id'], $_SESSION['student_activity_id'])) {
    echo json_encode(["status"=>"expired","redirect"=>"login.php"]); exit;
}

require_once("../config.php");
date_default_timezone_set('Asia/Kolkata');
try { $conn->exec("SET time_zone = '+05:30'"); } catch (Throwable $e) {}

$studentId = (int)$_SESSION['student_id'];
$activityId = (int)$_SESSION['student_activity_id'];
$action = strtolower(trim($_POST['action'] ?? $_GET['action'] ?? ''));

function destroyStudentSession(): void {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time()-42000, $p["path"], $p["domain"] ?? '', $p["secure"], $p["httponly"]);
    }
    session_destroy();
}

try {
    $q = $conn->prepare("SELECT id,student_id,login_at,last_activity,logout_at,status FROM student_login_activity WHERE id=? AND student_id=? LIMIT 1");
    $q->execute([$activityId,$studentId]);
    $a = $q->fetch(PDO::FETCH_ASSOC);

    if (!$a) {
        destroyStudentSession();
        echo json_encode(["status"=>"expired","redirect"=>"login.php"]); exit;
    }

    if ($a['status'] === 'pending') {
        $since = strtotime($a['last_activity']);
        if ($since && time()-$since >= 180) {
            $u = $conn->prepare("UPDATE student_login_activity SET status='offline',logout_at=NOW(),last_activity=NOW(),duration_seconds=GREATEST(0,TIMESTAMPDIFF(SECOND,login_at,NOW())) WHERE id=? AND student_id=? AND status='pending'");
            $u->execute([$activityId,$studentId]);
            destroyStudentSession();
            echo json_encode(["status"=>"expired","redirect"=>"login.php?session=expired"]); exit;
        }
    }

    if ($action === 'status') {
        if ($a['status'] === 'offline') {
            destroyStudentSession();
            echo json_encode(["status"=>"expired","redirect"=>"login.php"]); exit;
        }
        $until = null;
        if ($a['status'] === 'pending') $until = date('c', strtotime($a['last_activity'])+180);
        echo json_encode(["status"=>"success","activity_status"=>$a['status'],"pending_until"=>$until]); exit;
    }

    if ($action === 'pending') {
        if ($a['status'] !== 'online') {
            echo json_encode(["status"=>"expired","redirect"=>"login.php"]); exit;
        }
        $u=$conn->prepare("UPDATE student_login_activity SET status='pending',last_activity=NOW() WHERE id=? AND student_id=? AND status='online'");
        $u->execute([$activityId,$studentId]);
        echo json_encode(["status"=>"success","activity_status"=>"pending","pending_until"=>date('c',time()+180)]); exit;
    }

    if ($action === 'yes') {
        if ($a['status'] !== 'pending') {
            echo json_encode(["status"=>"expired","redirect"=>"login.php"]); exit;
        }
        $u=$conn->prepare("UPDATE student_login_activity SET status='online',last_activity=NOW(),logout_at=NULL WHERE id=? AND student_id=? AND status='pending'");
        $u->execute([$activityId,$studentId]);
        echo json_encode(["status"=>"success"]); exit;
    }

    if (in_array($action,['no','timeout','logout'],true)) {
        $u=$conn->prepare("UPDATE student_login_activity SET status='offline',logout_at=NOW(),last_activity=NOW(),duration_seconds=GREATEST(0,TIMESTAMPDIFF(SECOND,login_at,NOW())) WHERE id=? AND student_id=? AND status<>'offline'");
        $u->execute([$activityId,$studentId]);
        destroyStudentSession();
        echo json_encode(["status"=>"success","redirect"=>"login.php"]); exit;
    }

    if ($action === 'heartbeat') {
        if ($a['status'] !== 'online') {
            echo json_encode(["status"=>"expired","redirect"=>"login.php"]); exit;
        }
        $u=$conn->prepare("UPDATE student_login_activity SET last_activity=NOW() WHERE id=? AND student_id=? AND status='online'");
        $u->execute([$activityId,$studentId]);
        echo json_encode(["status"=>"success"]); exit;
    }

    echo json_encode(["status"=>"error","message"=>"Invalid action"]);
} catch (Throwable $e) {
    error_log("Student Activity Verify Error: ".$e->getMessage());
    echo json_encode(["status"=>"error","message"=>"Server error"]);
}
?>