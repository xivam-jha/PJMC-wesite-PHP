<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()===PHP_SESSION_NONE){

    session_name('PJMC_STUDENT_SESSION');

    session_start();
}

if(!isset($_SESSION['student_id'])){

    header("Location:login.php");

    exit;
}

require_once("../config.php");

$student_id=$_SESSION['student_id'];


/*=====================================
CHECK FILE
=====================================*/

if(!isset($_FILES['photo'])){

    $_SESSION['error']="Please select a photo.";

    header("Location:profile.php");

    exit;
}

$file=$_FILES['photo'];


/*=====================================
UPLOAD ERROR
=====================================*/

if($file['error']!=0){

    $_SESSION['error']="Photo upload failed.";

    header("Location:profile.php");

    exit;
}


/*=====================================
MAX SIZE — 5 MB
=====================================*/

$maxSize = 5 * 1024 * 1024;

if($file['size'] > $maxSize){

    $_SESSION['error'] =
        "Photo size should be less than 5MB.";

    header("Location:profile.php");

    exit;
}


/*=====================================
ALLOWED TYPES
=====================================*/

$allowed=[

    "jpg",
    "jpeg",
    "png",
    "webp"

];

$ext=strtolower(
    pathinfo(
        $file['name'],
        PATHINFO_EXTENSION
    )
);

if(!in_array($ext,$allowed,true)){

    $_SESSION['error'] =
        "Only JPG, PNG and WEBP allowed.";

    header("Location:profile.php");

    exit;
}


/*=====================================
OLD PHOTO
=====================================*/

$get=$conn->prepare("

    SELECT photo

    FROM students

    WHERE id=?

    LIMIT 1

");
$get->execute([$student_id]);

$row=$get->fetch(PDO::FETCH_ASSOC);

if(!$row){

    $_SESSION['error']="Student not found.";

    header("Location:profile.php");

    exit;
}

$oldPhoto=trim((string)($row['photo'] ?? ''));


/*=====================================
PHOTO HISTORY TABLE
=====================================*/

try{

    $conn->exec("

        CREATE TABLE IF NOT EXISTS student_photo_history (

            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

            student_id INT NOT NULL,

            photo VARCHAR(255) NOT NULL,

            uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

            PRIMARY KEY (id),

            KEY idx_student_id (student_id),

            KEY idx_uploaded_at (uploaded_at)

        ) ENGINE=InnoDB

        DEFAULT CHARSET=utf8mb4

        COLLATE=utf8mb4_unicode_ci

    ");

}catch(Throwable $e){

    $_SESSION['error']="Photo history system unavailable.";

    header("Location:profile.php");

    exit;
}


/*=====================================
NEW FILE NAME
=====================================*/

try{

    $randomPart=bin2hex(random_bytes(4));

}catch(Throwable $e){

    $randomPart=rand(1000,9999);

}

$newName =
    "student_"
    .
    $student_id
    . "_"
    .
    date('YmdHis')
    . "_"
    .
    $randomPart
    .
    "."
    .
    $ext;


$uploadDir="../uploads/students/";


/*=====================================
CREATE DIRECTORY
=====================================*/

if(!is_dir($uploadDir)){

    if(!mkdir(
        $uploadDir,
        0777,
        true
    )){

        $_SESSION['error']="Unable to create photo folder.";

        header("Location:profile.php");

        exit;
    }

}


/*=====================================
UPLOAD FILE
=====================================*/

$target =
    $uploadDir
    .
    $newName;

if(!move_uploaded_file(
    $file['tmp_name'],
    $target
)){

    $_SESSION['error'] =
        "Unable to upload photo.";

    header("Location:profile.php");

    exit;
}


try{

    $conn->beginTransaction();


    /*=================================
    SAVE OLD PHOTO TO HISTORY
    =================================*/

    if(
        $oldPhoto !== ''
        &&
        strtolower(basename($oldPhoto)) !== 'default.png'
    ){

        $oldPhotoName=basename($oldPhoto);

        $oldPath =
            $uploadDir
            .
            $oldPhotoName;

        /*
         * Current/previous photo को history में तभी save करें
         * जब actual photo file मौजूद हो।
         * पहले से history में हो तो duplicate entry नहीं बनाएँगे।
         */
        if(is_file($oldPath)){

            $historyCheck=$conn->prepare("

                SELECT id

                FROM student_photo_history

                WHERE student_id=?

                  AND photo=?

                LIMIT 1

            ");

            $historyCheck->execute([

                $student_id,

                $oldPhotoName

            ]);

            if(!$historyCheck->fetchColumn()){

                $history=$conn->prepare("

                    INSERT INTO student_photo_history

                    (
                        student_id,
                        photo,
                        uploaded_at
                    )

                    VALUES
                    (
                        ?,
                        ?,
                        NOW()
                    )

                ");

                $history->execute([

                    $student_id,

                    $oldPhotoName

                ]);
            }

        }

    }


    /*=================================
    UPDATE CURRENT PHOTO
    =================================*/

    $update=$conn->prepare("

        UPDATE students

        SET photo=?

        WHERE id=?

    ");

    $update->execute([

        $newName,

        $student_id

    ]);


    /*=================================
    SAVE NEW CURRENT PHOTO TO HISTORY
    =================================*/

    /*
     * नई/current photo भी permanent history का हिस्सा रहेगी।
     * इसलिए Admin Photo History में current photo भी दिखाई देगी।
     * Duplicate safety के लिए पहले existence check है।
     */
    $newHistoryCheck=$conn->prepare("

        SELECT id

        FROM student_photo_history

        WHERE student_id=?

          AND photo=?

        LIMIT 1

    ");

    $newHistoryCheck->execute([

        $student_id,

        $newName

    ]);

    if(!$newHistoryCheck->fetchColumn()){

        $newHistory=$conn->prepare("

            INSERT INTO student_photo_history

            (
                student_id,
                photo,
                uploaded_at
            )

            VALUES
            (
                ?,
                ?,
                NOW()
            )

        ");

        $newHistory->execute([

            $student_id,

            $newName

        ]);
    }


    $conn->commit();


    /*
     * IMPORTANT:
     * Old photo file को delete नहीं करेंगे क्योंकि वह अब
     * student_photo_history में permanent archive का हिस्सा है।
     */

    $_SESSION['success'] =
        "Profile photo updated successfully.";

}catch(Throwable $e){

    if($conn->inTransaction()){

        $conn->rollBack();

    }

    /*
     * Database update/history save fail होने पर
     * नई uploaded photo को orphan file नहीं छोड़ेंगे।
     */
    if(is_file($target)){

        @unlink($target);

    }

    $_SESSION['error'] =
        "Unable to update profile photo.";

}


header("Location:profile.php");

exit;

?>
