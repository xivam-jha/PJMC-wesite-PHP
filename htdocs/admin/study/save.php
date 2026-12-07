<?php

date_default_timezone_set('Asia/Kolkata');

error_reporting(E_ALL);
ini_set('display_errors',1);

session_start();

if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

if($_SERVER['REQUEST_METHOD']!="POST"){
    header("Location:upload.php");
    exit;
}

/*=========================
GET DATA
=========================*/

$classes=$_POST['classes'] ?? [];

$subject=trim($_POST['subject'] ?? '');
$title=trim($_POST['title'] ?? '');
$description=trim($_POST['description'] ?? '');
$videoLink=trim($_POST['video_link'] ?? '');

$folderName=trim($_POST['folder_name'] ?? '');
$newFolder=trim($_POST['new_folder'] ?? '');

/*=========================
NEW FOLDER HAS PRIORITY
=========================*/

if($newFolder!=""){
    $folderName=$newFolder;
}

/*=========================
VALIDATION
=========================*/

if(
    empty($classes) ||
    empty($subject) ||
    empty($title) ||
    empty($folderName)
){
    die("Required fields are missing.");
}

if(!isset($_FILES['pdf']) || $_FILES['pdf']['error']!=0){
    die("Please select PDF.");
}

$ext=strtolower(pathinfo($_FILES['pdf']['name'],PATHINFO_EXTENSION));

if($ext!="pdf"){
    die("Only PDF allowed.");
}

/*=========================
UPLOAD
=========================*/

$uploadDir="../../uploads/study/";

if(!is_dir($uploadDir)){
    mkdir($uploadDir,0777,true);
}

$fileName=time()."_".uniqid().".pdf";

if(!move_uploaded_file(
    $_FILES['pdf']['tmp_name'],
    $uploadDir.$fileName
)){
    die("Upload failed.");
}

/*=========================
INSERT
=========================*/

$sql="
INSERT INTO study_material
(
class,
subject,
folder_name,
title,
description,
file_name,
video_link
)
VALUES
(
?,
?,
?,
?,
?,
?,
?
)
";

$stmt=$conn->prepare($sql);

foreach($classes as $class){

    if(!$stmt->execute([

        trim($class),
        $subject,
        $folderName,
        $title,
        $description,
        $fileName,
        $videoLink

    ])){

        unlink($uploadDir.$fileName);

        die("Database Error");

    }


    /*=========================================================
      AUTOMATIC STUDY MATERIAL NOTIFICATION
      इसी class के students को notification जाएगा।
      Existing notifications table के columns ही इस्तेमाल होंगे।
    =========================================================*/

    try{

        $notificationTitle =
            "📚 नए Notes उपलब्ध हैं";

        $notificationMessage =
            "कक्षा "
            . trim($class)
            . " के लिए नए अध्ययन Notes उपलब्ध किए गए हैं।"
            . "\n\n"
            . "विषय: "
            . $subject
            . "\n"
            . "शीर्षक: "
            . $title;

        if($folderName!=""){

            $notificationMessage .=
                "\n"
                . "फोल्डर: "
                . $folderName;

        }

        if($description!=""){

            $notificationMessage .=
                "\n\n"
                . "विवरण: "
                . $description;

        }

        $notification = $conn->prepare("

            INSERT INTO notifications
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
            (
                NULL,
                ?,
                ?,
                ?,
                ?,
                ?,
                0,
                ?
            )

        ");

        $notificationTime = date('Y-m-d H:i:s');

$notification->execute([

            trim($class),

            $notificationTitle,

            $notificationMessage,

            'fa-book-open',

            'study/index.php',
                    $notificationTime
]);

        require_once('../includes/fcm.php');
        $idsStmt=$conn->prepare("SELECT id FROM students WHERE class=? AND approval_status='Approved'");
        $idsStmt->execute([trim($class)]);
        $ids=array_map('intval',$idsStmt->fetchAll(PDO::FETCH_COLUMN));
        sendPjmcPushToStudents($conn, $ids, $notificationTitle, $notificationMessage, 'fa-book-open', 'study/index.php');

    }catch(Throwable $notificationError){

        /*
         * Notes save को notification की वजह से fail नहीं करेंगे।
         * Error PHP error log में चला जाएगा।
         */
        error_log(
            "Study Material Notification Error: "
            . $notificationError->getMessage()
        );

    }

}

/*=========================
REDIRECT
=========================*/

header(
"Location:materials.php?subject="
.urlencode($subject).
"&folder="
.urlencode($folderName)
);

exit;

?>