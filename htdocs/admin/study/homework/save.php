<?php

error_reporting(E_ALL);
ini_set('display_errors',0);

if(session_status()==PHP_SESSION_NONE){
    session_start();
}

if(!isset($_SESSION['admin_id'])){
    header("Location:../../login.php");
    exit;
}

require_once("../../../config.php");
$conn->exec("SET NAMES utf8mb4");

/*=========================================================
 POST CHECK
=========================================================*/

if($_SERVER['REQUEST_METHOD']!="POST"){

    header("Location:index.php");

    exit;

}


/*=========================================================
 GET CLASS DATA
=========================================================*/

$classInput=
    $_POST['class'] ?? [];


$selectedClasses=[];


if(is_array($classInput)){

    foreach($classInput as $classValue){

        $classValue=
            trim(
                (string)$classValue
            );


        if($classValue!=""){

            $selectedClasses[]=
                $classValue;

        }

    }

}else{

    $classInput=
        trim(
            (string)$classInput
        );


    if($classInput!=""){

        $parts=
            explode(
                ",",
                $classInput
            );


        foreach($parts as $classValue){

            $classValue=
                trim(
                    $classValue
                );


            if($classValue!=""){

                $selectedClasses[]=
                    $classValue;

            }

        }

    }

}


/*=========================================================
 REMOVE DUPLICATES
=========================================================*/

$selectedClasses=
    array_values(
        array_unique(
            $selectedClasses
        )
    );


/*=========================================================
 CLASS VALIDATION
=========================================================*/

if(
    count($selectedClasses)==0
){

    die(
        "Please Select At Least One Class"
    );

}


/*=========================================================
 ALLOWED CLASSES
=========================================================*/

$allowedClasses=[];


for($i=1;$i<=12;$i++){

    $allowedClasses[]=
        (string)$i;

}


foreach(
    $selectedClasses
    as $classValue
){

    if(
        !in_array(
            $classValue,
            $allowedClasses,
            true
        )
    ){

        die(
            "Invalid Class Selected: "
            .
            htmlspecialchars(
                $classValue
            )
        );

    }

}


/*=========================================================
 FINAL CLASS VALUE
=========================================================*/

$class=
    implode(
        ",",
        $selectedClasses
    );


/*=========================================================
 SUBJECT
=========================================================*/

$subject=
    trim(
        $_POST['subject'] ?? ''
    );


$otherSubject=
    trim(
        $_POST['other_subject'] ?? ''
    );


$title=
    trim(
        $_POST['title'] ?? ''
    );


$description=
    trim(
        $_POST['description'] ?? ''
    );


$dueDate=
    trim(
        $_POST['due_date'] ?? ''
    );


/*=========================================================
 OTHER SUBJECT
=========================================================*/

if(
    $subject=="Other" &&
    $otherSubject!=""
){

    $subject=
        $otherSubject;

}


/*=========================================================
 VALIDATION
=========================================================*/

if($subject==""){

    die(
        "Please Select Subject"
    );

}


if($title==""){

    die(
        "Please Enter Homework Title"
    );

}


/*=========================================================
 PDF UPLOAD
=========================================================*/

$pdfFile="";


$uploadDir=
    "../../../uploads/homework/";


if(
    isset($_FILES['pdf']) &&
    isset($_FILES['pdf']['error'])
){

    $uploadError=
        (int)$_FILES['pdf']['error'];


    if(
        $uploadError
        !==
        UPLOAD_ERR_NO_FILE
    ){

        if(
            $uploadError
            !==
            UPLOAD_ERR_OK
        ){

            $uploadMessages=[

                UPLOAD_ERR_INI_SIZE=>
                    "Uploaded PDF is larger than server limit.",

                UPLOAD_ERR_FORM_SIZE=>
                    "Uploaded PDF is larger than allowed size.",

                UPLOAD_ERR_PARTIAL=>
                    "PDF upload was incomplete.",

                UPLOAD_ERR_NO_TMP_DIR=>
                    "Temporary upload folder is missing.",

                UPLOAD_ERR_CANT_WRITE=>
                    "Unable to write uploaded PDF.",

                UPLOAD_ERR_EXTENSION=>
                    "PDF upload was stopped by server."

            ];


            die(
                $uploadMessages[
                    $uploadError
                ]
                ??
                "PDF upload failed."
            );

        }


        $ext=
            strtolower(
                pathinfo(
                    $_FILES['pdf']['name'],
                    PATHINFO_EXTENSION
                )
            );


        if($ext!="pdf"){

            die(
                "Only PDF Allowed"
            );

        }


        if(
            $_FILES['pdf']['size']
            >
            20*1024*1024
        ){

            die(
                "Maximum PDF Size 20 MB"
            );

        }


        if(!is_dir($uploadDir)){

            if(
                !mkdir(
                    $uploadDir,
                    0777,
                    true
                )
            ){

                die(
                    "Unable To Create Upload Directory"
                );

            }

        }


        if(
            !is_writable(
                $uploadDir
            )
        ){

            die(
                "Homework Upload Directory Is Not Writable"
            );

        }


        $safeTitle = preg_replace(
    '/[^\p{L}\p{M}\p{N} _-]+/u',
    '-',
    $title
);

$safeTitle = trim($safeTitle ?? '', " -_");

preg_match('/^.{0,40}/u', $safeTitle, $match);

$safeTitle = $match[0] ?: "Homework";

$baseName = $safeTitle . " - " . date("d-m-Y");

$pdfFile = $baseName . ".pdf";

while (file_exists($uploadDir . $pdfFile)) {
    $pdfFile = $baseName . " - " .
        bin2hex(random_bytes(4)) . ".pdf";
}


        if(
            !move_uploaded_file(
                $_FILES['pdf']['tmp_name'],
                $uploadDir.$pdfFile
            )
        ){

            die(
                "Unable To Upload PDF"
            );

        }

    }

}


/*=========================================================
 SAVE HOMEWORK
=========================================================*/

try{

    $stmt=
        $conn->prepare("

            INSERT INTO homework

            (
                class,
                subject,
                title,
                description,
                pdf_file,
                due_date
            )

            VALUES
            (
                ?,?,?,?,?,?
            )

        ");


    $save=
        $stmt->execute([

            $class,

            $subject,

            $title,

            $description,

            $pdfFile,

            (
                $dueDate==""
                ?
                NULL
                :
                $dueDate
            )

        ]);


    if(!$save){

        if(
            $pdfFile!="" &&
            file_exists(
                $uploadDir.$pdfFile
            )
        ){

            unlink(
                $uploadDir.$pdfFile
            );

        }


        die(
            "Database Error"
        );

    }


    $homeworkId=
        (int)$conn->lastInsertId();


}catch(Throwable $e){

    if(
        $pdfFile!="" &&
        file_exists(
            $uploadDir.$pdfFile
        )
    ){

        unlink(
            $uploadDir.$pdfFile
        );

    }


    error_log(
        "Homework Save Error: "
        .
        $e->getMessage()
    );


    die(
        "Database Error While Saving Homework"
    );

}


/*=========================================================
 SUCCESS
=========================================================*/

header(
    "Location:index.php?success=1"
);

exit;

?>