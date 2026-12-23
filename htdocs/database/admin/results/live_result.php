<?php
error_reporting(E_ALL);
ini_set('display_errors',1);
if(session_status()===PHP_SESSION_NONE) session_start();
if(!isset($_SESSION['admin_id'])){ header('Location:../login.php'); exit; }
require_once('../../config.php');

$name=trim($_POST['result_name'] ?? $_GET['result_name'] ?? '');
$action=strtolower(trim($_POST['action'] ?? $_GET['action'] ?? 'publish'));
if($name==='') die('Invalid Result Name');
if(!in_array($action,['publish','unpublish'],true)) die('Invalid action');

try{
    $conn->beginTransaction();

    if($action==='publish'){
        $q=$conn->prepare("SELECT id,student_id,exam_name,marks,total_marks,percentage,result_status,rank_position FROM results WHERE result_name=? AND COALESCE(is_live,0)=0");
        $q->execute([$name]);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(!$rows){
            $conn->rollBack();
            header('Location:pending_results.php?msg=nothing_to_publish'); exit;
        }

        $up=$conn->prepare("UPDATE results SET is_live=1 WHERE result_name=? AND COALESCE(is_live,0)=0");
        $up->execute([$name]);

        $title='📊 नया परिणाम उपलब्ध है';
        $ins=$conn->prepare("INSERT INTO notifications (student_id,class,title,message,icon,link,is_read,created_at) VALUES (?,NULL,?,?,?,?,0,?)");
        $now=date('Y-m-d H:i:s');
        $ids=[];
        foreach($rows as $r){
            $msg="आपका नया परिणाम उपलब्ध किया गया है।\n\nपरिणाम: {$name}\nपरीक्षा: {$r['exam_name']}\nअंक: ".number_format((float)$r['marks'],2)." / ".number_format((float)$r['total_marks'],2)."\nप्रतिशत: ".number_format((float)$r['percentage'],2)."%\nस्थिति: {$r['result_status']}";
            if($r['rank_position']!==null && $r['rank_position']!=='') $msg.="\nरैंक: {$r['rank_position']}";
            try{$ins->execute([(int)$r['student_id'],$title,$msg,'fa-chart-line','results/index.php',$now]);}catch(Throwable $e){error_log('Result notification error: '.$e->getMessage());}
            $ids[]=(int)$r['student_id'];
        }
        $conn->commit();

        try{
            require_once('../../includes/fcm.php');
            if(function_exists('sendPjmcPushToStudents') && $ids){
                sendPjmcPushToStudents($conn,array_values(array_unique($ids)),$title,'नया परिणाम उपलब्ध है: '.$name,'fa-chart-line','results/index.php');
            }
        }catch(Throwable $e){error_log('Result FCM error: '.$e->getMessage());}

        header('Location:pending_results.php?msg=published'); exit;
    }

    $up=$conn->prepare("UPDATE results SET is_live=0 WHERE result_name=? AND COALESCE(is_live,0)=1");
    $up->execute([$name]);
    $affected=$up->rowCount();
    $conn->commit();
    header('Location:pending_results.php?msg='.($affected?'unpublished':'nothing_to_unpublish')); exit;

}catch(Throwable $e){
    if($conn->inTransaction()) $conn->rollBack();
    die('Could not update result status: '.htmlspecialchars($e->getMessage(),ENT_QUOTES,'UTF-8'));
}
