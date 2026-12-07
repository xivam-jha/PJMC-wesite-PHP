<?php
error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()==PHP_SESSION_NONE){
    session_start();
}

if(!isset($_SESSION['admin_id'])){
    header('Location:../login.php');
    exit;
}

require_once('../../config.php');

if($_SERVER['REQUEST_METHOD']!=='POST'){
    exit('Invalid Request');
}

$result_name=trim($_POST['result_name']??'');
$exam_name=trim($_POST['exam_name']??'');
$total=(float)($_POST['total_marks']??0);
$students=$_POST['students']??[];
$files=$_FILES['answer_copy']??null;

if($result_name===''||$exam_name===''||$total<=0||!is_array($students)||!count($students)){
    header('Location:upload_result.php?error='.urlencode('Please fill Result Name, Exam Name, Total Marks and add at least one student.'));
    exit;
}

/*
 * Result Name is used ONLY as the folder name.
 * It is NEVER saved into answer_copy when no PDF is uploaded.
 */
$base='../../uploads/results/';
$safe=preg_replace('/[^A-Za-z0-9_-]+/','_',trim($result_name));
$safe=trim($safe,'_');
if($safe===''){
    $safe='result';
}

$folder=$base.$safe.'/';
$uploaded=[];

try{
    $conn->beginTransaction();

    $insert=$conn->prepare(
        'INSERT INTO results
        (student_id,result_name,is_live,exam_name,marks,total_marks,percentage,result_status,rank_position,remarks,answer_copy)
        VALUES (?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    $checkStudent=$conn->prepare(
        "SELECT id FROM students
         WHERE id=?
           AND status='Active'
           AND approval_status='Approved'
         LIMIT 1"
    );

    $checkResult=$conn->prepare(
        'SELECT id FROM results WHERE student_id=? AND result_name=? LIMIT 1'
    );

    $valid=0;

    foreach($students as $s){

        $sid=(int)($s['id']??0);
        if($sid<=0){
            continue;
        }

        $checkStudent->execute([$sid]);

        if(!$checkStudent->fetch()){
            throw new Exception('One selected student is not active/approved.');
        }

        $checkResult->execute([$sid,$result_name]);

        if($checkResult->fetch()){
            throw new Exception('A result already exists for one selected student in this Result Name.');
        }

        $marks=(float)($s['marks']??0);

        if($marks<0||$marks>$total){
            throw new Exception('Obtained marks must be between 0 and Total Marks.');
        }

        $pct=round(($marks/$total)*100,2);
        $status=$pct>=33?'PASS':'FAIL';
        $rank=trim($s['rank_position']??'')!==''?(int)$s['rank_position']:null;
        $remarks=trim($s['remarks']??'');

        /*
         * IMPORTANT:
         * No PDF = empty answer_copy.
         * PDF exists = result_folder/filename.pdf
         */
        $pdf='';

        if(
            $files
            && isset($files['error'][$sid])
            && $files['error'][$sid]===UPLOAD_ERR_OK
        ){

            $ext=strtolower(
                pathinfo(
                    $files['name'][$sid],
                    PATHINFO_EXTENSION
                )
            );

            if($ext!=='pdf'){
                throw new Exception('Only PDF files are allowed.');
            }

            if(($files['size'][$sid]??0)>15*1024*1024){
                throw new Exception('PDF size must be 15 MB or less.');
            }

            /* Create the result folder only when a PDF is actually uploaded. */
            if(!is_dir($folder) && !mkdir($folder,0777,true)){
                throw new Exception('Could not create result folder.');
            }

            $pdf='RESULT_'.$sid.'_'.date('Ymd_His').'_'.bin2hex(random_bytes(3)).'.pdf';

            if(!move_uploaded_file(
                $files['tmp_name'][$sid],
                $folder.$pdf
            )){
                throw new Exception('PDF upload failed.');
            }

            $uploaded[]=$folder.$pdf;
        }

        /*
         * THIS IS THE KEY FIX:
         * previously $safe.'/'.$pdf was saved even when $pdf was empty,
         * producing values like "Monthly_Exam/".
         */
        $answerCopyValue =
            ($pdf!=='')
                ? $safe.'/'.$pdf
                : '';

        $insert->execute([
            $sid,
            $result_name,
            $exam_name,
            $marks,
            $total,
            $pct,
            $status,
            $rank,
            $remarks,
            $answerCopyValue
        ]);

        $valid++;
    }

    if(!$valid){
        throw new Exception('No valid student was selected.');
    }

    $conn->commit();

    header('Location:pending_results.php?saved=1');
    exit;

}catch(Throwable $e){

    if($conn->inTransaction()){
        $conn->rollBack();
    }

    foreach($uploaded as $f){
        if(is_file($f)){
            @unlink($f);
        }
    }

    header('Location:upload_result.php?error='.urlencode($e->getMessage()));
    exit;
}
