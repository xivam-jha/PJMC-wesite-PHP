<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()==PHP_SESSION_NONE){
    session_start();
}

if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

/*=========================================
POST CHECK
=========================================*/

if($_SERVER['REQUEST_METHOD']!="POST"){
    exit("Invalid Request");
}

/*=========================================
GET FORM DATA
=========================================*/

$uploadType = trim($_POST['upload_type'] ?? '');

$studentId = (int)($_POST['student_id'] ?? 0);

$class = trim($_POST['class'] ?? '');

$categoryId = (int)($_POST['category_id'] ?? 0);

$documentName = trim($_POST['document_name'] ?? '');

$description = trim($_POST['description'] ?? '');

$uploadedBy = $_SESSION['admin_id'];
$notifyStudentIds = [];

/*=========================================
VALIDATION
=========================================*/

if($uploadType==""){

    exit("Upload Type Missing");

}

if($categoryId<=0){

    exit("Category Required");

}

if($documentName==""){

    exit("Document Name Required");

}

if(!isset($_FILES['document'])){

    exit("Please Select File");

}

if($_FILES['document']['error']!=0){

    exit("File Upload Failed");

}

/*=========================================
FILE SIZE
MAX 3 MB
=========================================*/

$maxSize = 3 * 1024 * 1024;

if($_FILES['document']['size'] > $maxSize){

    exit("Maximum File Size is 3 MB");

}

/*=========================================
FILE TYPE
=========================================*/

$allowed = [

'pdf',

'jpg',

'jpeg',

'png'

];

$extension = strtolower(

pathinfo(

$_FILES['document']['name'],

PATHINFO_EXTENSION

)

);

if(!in_array($extension,$allowed)){

    exit("Only PDF, JPG, JPEG and PNG Allowed");

}

/*=========================================
UPLOAD FOLDER
=========================================*/

$uploadFolder="../../uploads/documents/";

if(!is_dir($uploadFolder)){

    mkdir($uploadFolder,0777,true);

}

/*=========================================
NEW FILE NAME
=========================================*/

$newFileName=

time()

."_"

.rand(1000,9999)

."."

.$extension;

$filePath=$uploadFolder.$newFileName;
/*=========================================
MOVE FILE
=========================================*/

if(!move_uploaded_file($_FILES['document']['tmp_name'],$filePath)){

    exit("Unable To Upload File");

}

$fileType=$_FILES['document']['type'];

$fileSize=$_FILES['document']['size'];

/*=========================================
PARTICULAR STUDENT
=========================================*/

if($uploadType=="student"){

    if($studentId<=0){

        exit("Please Select Student");

    }

    $insert=$conn->prepare("

    INSERT INTO documents(

    student_id,
    category_id,
    class,
    upload_type,
    document_name,
    file_name,
    file_type,
    file_size,
    description,
    uploaded_by,
    status

    )

    VALUES(

    ?,?,?,?,?,?,?,?,?,?,
    'Approved'

    )

    ");

    $saved=$insert->execute([

        $studentId,
        $categoryId,
        NULL,
        "student",
        $documentName,
        $newFileName,
        $fileType,
        $fileSize,
        $description,
        $uploadedBy

    ]);

    if(!$saved){

        echo "<pre>";

        print_r($insert->errorInfo());

        exit;

    }

    $notifyStudentIds[] = $studentId;

}

/*=========================================
WHOLE CLASS
=========================================*/

elseif($uploadType=="class"){

    if($class==""){

        exit("Please Select Class");

    }

    $students=$conn->prepare("

    SELECT id

    FROM students

    WHERE class=?
    AND status='Active'
    AND approval_status='Approved'

    ");

    $students->execute([$class]);

    while($row=$students->fetch(PDO::FETCH_ASSOC)){

        $insert=$conn->prepare("

        INSERT INTO documents(

        student_id,
        category_id,
        class,
        upload_type,
        document_name,
        file_name,
        file_type,
        file_size,
        description,
        uploaded_by,
        status

        )

        VALUES(

        ?,?,?,?,?,?,?,?,?,?,
        'Approved'

        )

        ");

        $insert->execute([

            $row['id'],
            $categoryId,
            $class,
            "class",
            $documentName,
            $newFileName,
            $fileType,
            $fileSize,
            $description,
            $uploadedBy

        ]);
        $notifyStudentIds[] = (int)$row['id'];

    }

}
/*=========================================
ALL STUDENTS
=========================================*/

elseif($uploadType=="all"){

    $students=$conn->prepare("

    SELECT id,class

    FROM students

    WHERE status='Active'
    AND approval_status='Approved'

    ");

    $students->execute();

    while($row=$students->fetch(PDO::FETCH_ASSOC)){

        $insert=$conn->prepare("

        INSERT INTO documents(

        student_id,
        category_id,
        class,
        upload_type,
        document_name,
        file_name,
        file_type,
        file_size,
        description,
        uploaded_by,
        status

        )

        VALUES(

        ?,?,?,?,?,?,?,?,?,?,
        'Approved'

        )

        ");

        $insert->execute([

            $row['id'],
            $categoryId,
            $row['class'],
            "all",
            $documentName,
            $newFileName,
            $fileType,
            $fileSize,
            $description,
            $uploadedBy

        ]);
        $notifyStudentIds[] = (int)$row['id'];

    }

}

/*=========================================
INVALID TYPE
=========================================*/

else{

    if(file_exists($filePath)){
        unlink($filePath);
    }

    exit("Invalid Upload Type");

}

/*=========================================
APP + IN-APP NOTIFICATION
=========================================*/
if($notifyStudentIds){
    try{
        $notificationTitle = "📄 नया Document";
        $notificationMessage = "आपके लिए नया document उपलब्ध किया गया है: " . $documentName;
        $notice = $conn->prepare("INSERT INTO notifications(student_id,class,title,message,icon,link,is_read,created_at) VALUES(?,?,?,?,?,?,0,NOW())");
        foreach(array_values(array_unique(array_map('intval',$notifyStudentIds))) as $sid){
            $notice->execute([$sid, $class!==''?$class:null, $notificationTitle, $notificationMessage, 'fa-file-arrow-up', 'documents.php']);
        }
        require_once('../includes/fcm.php');
        sendPjmcPushToStudents($conn, $notifyStudentIds, $notificationTitle, $notificationMessage, 'fa-file-arrow-up', 'documents.php');
    }catch(Throwable $notificationError){
        error_log('Document Notification Error: '.$notificationError->getMessage());
    }
}

/*=========================================
SUCCESS
=========================================*/

header("Location:all_documents.php?success=1");

exit;