<?php
error_reporting(E_ALL);ini_set('display_errors',1);
if(session_status()===PHP_SESSION_NONE) session_start();
if(!isset($_SESSION['admin_id'])){header('Location:../login.php');exit;}
require_once('../../config.php');
if($_SERVER['REQUEST_METHOD']!=='POST') exit('Invalid Request');

$result_name=trim($_POST['result_name']??'');
$exam_name=trim($_POST['exam_name']??'');
$total=(float)($_POST['total_marks']??0);
$students=$_POST['students']??[];
$return_group=$result_name!=='' ? '&result_name='.urlencode($result_name) : '';

if($result_name===''||$exam_name===''||$total<=0||!is_array($students)||!count($students)){
    header('Location:upload_result.php?error='.urlencode('Please fill Result Name, Exam Name, Total Marks and add at least one student.'.$return_group));exit;
}

$folder='../../uploads/results/';
if(!is_dir($folder) && !mkdir($folder,0777,true) && !is_dir($folder)){
    header('Location:upload_result.php?error='.urlencode('Result upload folder could not be created.'));exit;
}
$files=$_FILES['answer_copy']??null;
$createdFiles=[];

try{
    $conn->beginTransaction();
    $insert=$conn->prepare("INSERT INTO results (student_id,result_name,is_live,exam_name,marks,total_marks,percentage,result_status,rank_position,remarks,answer_copy) VALUES (?,?,0,?,?,?,?,?,?,?,?)");
    $added=0;

    foreach($students as $s){
        $sid=(int)($s['id']??0);
        if($sid<=0) continue;
        $marks=max(0,(float)($s['marks']??0));
        if($marks>$total) throw new Exception('Obtained marks cannot be greater than Total Marks.');
        $pct=round(($marks/$total)*100,2);
        $status=$pct>=33?'PASS':'FAIL';
        $rank=trim((string)($s['rank_position']??''))!==''?(int)$s['rank_position']:null;
        $remarks=trim((string)($s['remarks']??''));

        $studentCheck=$conn->prepare("SELECT id FROM students WHERE id=? AND status='Active' AND approval_status='Approved' LIMIT 1");
        $studentCheck->execute([$sid]);
        if(!$studentCheck->fetch()) throw new Exception('Selected student is not active/approved.');

        $chk=$conn->prepare('SELECT id FROM results WHERE student_id=? AND result_name=? LIMIT 1');
        $chk->execute([$sid,$result_name]);
        if($chk->fetch()) throw new Exception('Result already exists for one of the selected students in this Result Name.');

        $pdf='';
        if($files && isset($files['error'][$sid]) && $files['error'][$sid]===UPLOAD_ERR_OK){
            $ext=strtolower(pathinfo($files['name'][$sid],PATHINFO_EXTENSION));
            if($ext!=='pdf') throw new Exception('Only PDF files are allowed.');
            if($files['size'][$sid] > 15*1024*1024) throw new Exception('PDF must be 15MB or smaller.');
            $pdf='RESULT_'.$sid.'_'.date('YmdHis').'_'.bin2hex(random_bytes(4)).'.pdf';
            if(!move_uploaded_file($files['tmp_name'][$sid],$folder.$pdf)) throw new Exception('PDF upload failed.');
            $createdFiles[]=$folder.$pdf;
        }
        $insert->execute([$sid,$result_name,0,$exam_name,$marks,$total,$pct,$status,$rank,$remarks,$pdf]);
        $added++;
    }

    if($added===0) throw new Exception('No valid student was selected.');
    $conn->commit();
    header('Location:pending_results.php?msg=saved');exit;
}catch(Throwable $e){
    if($conn->inTransaction()) $conn->rollBack();
    foreach($createdFiles as $f){if(is_file($f)) @unlink($f);}
    header('Location:upload_result.php?error='.urlencode($e->getMessage()).'&result_name='.urlencode($result_name).'&exam_name='.urlencode($exam_name).'&total_marks='.urlencode($total));exit;
}
