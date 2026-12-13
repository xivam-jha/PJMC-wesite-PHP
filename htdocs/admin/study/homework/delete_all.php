<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()===PHP_SESSION_NONE){
    session_start();
}

if(!isset($_SESSION['admin_id'])){
    header("Location:../../login.php");
    exit;
}

require_once("../../../config.php");

try{

    $conn->beginTransaction();

    $stmt=$conn->prepare("
        DELETE FROM homework
    ");

    $stmt->execute();

    $conn->commit();

    header("Location:index.php?deleted=all");
    exit;

}catch(Throwable $e){

    if($conn->inTransaction()){
        $conn->rollBack();
    }

    die(
        "Delete All Homework failed: "
        .htmlspecialchars($e->getMessage())
    );
}
