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
    header('Location:pending_results.php');
    exit;
}

$name=trim($_POST['result_name']??'');
$action=$_POST['action']??'publish';

if($name===''){
    header('Location:pending_results.php');
    exit;
}

try{ 

    $conn->beginTransaction(); 

    /*
    ============================================================
    UNPUBLISH
    ============================================================
    */
    if($action==='unpublish'){ 

        $up=$conn->prepare(
            'UPDATE results SET is_live=0 WHERE result_name=?'
        );

        $up->execute([$name]);

        $conn->commit();

        header('Location:pending_results.php?unpublished=1');
        exit; 
    } 


    /*
    ============================================================
    GET PENDING RESULTS
    ============================================================
    */
    $q=$conn->prepare(
        'SELECT 
            id,
            student_id,
            exam_name,
            marks,
            total_marks,
            percentage,
            result_status,
            rank_position
         FROM results
         WHERE result_name=?
           AND COALESCE(is_live,0)=0'
    );

    $q->execute([$name]);

    $rows=$q->fetchAll(PDO::FETCH_ASSOC); 


    /*
    ============================================================
    NO PENDING RESULTS
    ============================================================
    */
    if(!$rows){

        $conn->rollBack();

        header('Location:pending_results.php');
        exit;
    } 


    /*
    ============================================================
    PUBLISH ONLY PENDING RESULTS
    ============================================================
    */
    $up=$conn->prepare(
        'UPDATE results 
         SET is_live=1 
         WHERE result_name=? 
           AND COALESCE(is_live,0)=0'
    );

    $up->execute([$name]); 


    /*
    ============================================================
    NOTIFICATION
    ============================================================
    */

    $title='📊 नया परिणाम उपलब्ध है';

    /*
     * Student ka working result page:
     * /student/results.php
     *
     * Notification isi page par jayegi.
     */
    $notificationLink='results.php';


    /*
    ============================================================
    INSERT NOTIFICATIONS
    ============================================================
    */

    $n=$conn->prepare(
        'INSERT INTO notifications 
        (
            student_id,
            class,
            title,
            message,
            icon,
            link,
            is_read,
            created_at
        )
        VALUES
        (?,NULL,?,?,?,?,0,?)'
    );


    foreach($rows as $r){

        $msg=
            "आपका नया परिणाम उपलब्ध किया गया है।\n\n".
            "परिणाम: {$name}\n".
            "परीक्षा: {$r['exam_name']}\n".
            "अंक: ".
            number_format((float)$r['marks'],2).
            " / ".
            number_format((float)$r['total_marks'],2).
            "\n".
            "प्रतिशत: ".
            number_format((float)$r['percentage'],2).
            "%\n".
            "स्थिति: {$r['result_status']}";


        if(
            $r['rank_position']!==null &&
            $r['rank_position']!==''
        ){
            $msg.="\nरैंक: {$r['rank_position']}";
        }


        try{

            $n->execute([
                (int)$r['student_id'],
                $title,
                $msg,
                'fa-chart-line',
                $notificationLink,
                date('Y-m-d H:i:s')
            ]);

        }catch(Throwable $e){

            error_log(
                'Result notification error: '.
                $e->getMessage()
            );
        }
    }


    /*
    ============================================================
    COMMIT
    ============================================================
    */

    $conn->commit();


    /*
    ============================================================
    FCM PUSH
    ============================================================
    */

    try{

        require_once('../../includes/fcm.php');

        if(function_exists('sendPjmcPushToStudents')){

            $ids=array_map(
                fn($r)=>(int)$r['student_id'],
                $rows
            );

            sendPjmcPushToStudents(
                $conn,
                $ids,
                $title,
                'नया परिणाम उपलब्ध है: '.$name,
                'fa-chart-line',
                $notificationLink
            );
        }

    }catch(Throwable $e){

        error_log(
            'Result FCM error: '.
            $e->getMessage()
        );
    }


    /*
    ============================================================
    SUCCESS
    ============================================================
    */

    header('Location:pending_results.php?published=1');
    exit; 


}catch(Throwable $e){

    if($conn->inTransaction()){
        $conn->rollBack();
    }

    die(
        'Could not publish result: '.
        htmlspecialchars($e->getMessage())
    );
}
?>