<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()==PHP_SESSION_NONE){
    session_start();
}

if(!isset($_SESSION['admin_id'])){
    exit("Unauthorized");
}

require_once("../../config.php");

/*=========================================
POST CHECK
=========================================*/

if($_SERVER['REQUEST_METHOD']!="POST"){
    exit("Invalid Request");
}

/*=========================================
GET DATA
=========================================*/

$id=(int)($_POST['id'] ?? 0);

$status=(int)($_POST['status'] ?? 0);

if($id<=0){
    exit("Invalid Student");
}

/*=========================================
NEW STATUS
=========================================*/

$newStatus=($status==1)?0:1;

/*=========================================
UPDATE DATABASE
=========================================*/

$stmt=$conn->prepare("

UPDATE students

SET document_upload_permission=?

WHERE id=?

LIMIT 1

");

if($stmt->execute([$newStatus,$id])){

    echo "success";

}else{

    echo "Database Error";

}

?>