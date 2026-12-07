<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()===PHP_SESSION_NONE){
    session_start();
}

header("Content-Type: application/json");

if(!isset($_SESSION['admin_id'])){
    echo json_encode([
        "status"=>"error",
        "message"=>"Unauthorized Access."
    ]);
    exit;
}

require_once("../../config.php");

/* ==========================
POST CHECK
========================== */

if($_SERVER['REQUEST_METHOD']!="POST"){

    echo json_encode([
        "status"=>"error",
        "message"=>"Invalid Request."
    ]);

    exit;
}

/* ==========================
GET DATA
========================== */

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$monthly_fee = isset($_POST['monthly_fee']) ? (float)$_POST['monthly_fee'] : 0;

/* ==========================
VALIDATION
========================== */

if($id<=0){

    echo json_encode([
        "status"=>"error",
        "message"=>"Invalid Class ID."
    ]);

    exit;

}

if($monthly_fee<0){

    echo json_encode([
        "status"=>"error",
        "message"=>"Invalid Fee Amount."
    ]);

    exit;

}

/* ==========================
UPDATE DATABASE
========================== */

try{

    $stmt=$conn->prepare("
        UPDATE monthly_fee_structure
        SET monthly_fee=?
        WHERE id=?
    ");

    $stmt->execute([
        $monthly_fee,
        $id
    ]);

    if($stmt->rowCount()>0){

        echo json_encode([
            "status"=>"success",
            "message"=>"Monthly Fee Updated Successfully."
        ]);

    }else{

        echo json_encode([
            "status"=>"error",
            "message"=>"No Changes Found."
        ]);

    }

}catch(PDOException $e){

    echo json_encode([
        "status"=>"error",
        "message"=>$e->getMessage()
    ]);

}

exit;

?>