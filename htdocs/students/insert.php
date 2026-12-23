<?php

/*
 * PJMC ERP - Add New Student
 * Part 18D.2C.4D
 *
 * Student Registration
 * Automatic Firebase Status Membership
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');


/* =====================================================
   ADMIN SESSION
   ===================================================== */

if (session_status() === PHP_SESSION_NONE) {

    session_start();

}

if (empty($_SESSION['admin_id'])) {

    header('Location: ../login.php');

    exit;

}

require_once __DIR__ . '/../../config.php';


/* =====================================================
   MEMBERSHIP ADMIN HELPER
   ===================================================== */

if (!defined('PJMC_STATUS_ADMIN_INTERNAL')) {

    define('PJMC_STATUS_ADMIN_INTERNAL', true);

}

require_once __DIR__
    . '/../status/membership_admin_helper.php';


/* =====================================================
   REQUEST VERIFICATION
   ===================================================== */

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {

    header('Location: add.php');

    exit;

}


/* =====================================================
   FORM DATA
   ===================================================== */

$admission_no = trim(
    (string)($_POST['admission_no'] ?? '')
);

$student_name = trim(
    (string)($_POST['student_name'] ?? '')
);

$father_name = trim(
    (string)($_POST['father_name'] ?? '')
);

$mother_name = trim(
    (string)($_POST['mother_name'] ?? '')
);

$class = trim(
    (string)($_POST['class'] ?? '')
);

$section = trim(
    (string)($_POST['section'] ?? '')
);

$rollInput = trim(
    (string)($_POST['roll_no'] ?? '')
);

$mobile = trim(
    (string)($_POST['mobile'] ?? '')
);

$aadhaar_number = trim(
    (string)($_POST['aadhaar_number'] ?? '')
);

$dobInput = trim(
    (string)($_POST['dob'] ?? '')
);

$gender = trim(
    (string)($_POST['gender'] ?? '')
);

$address = trim(
    (string)($_POST['address'] ?? '')
);

$plainPassword = trim(
    (string)($_POST['password'] ?? '')
);


/* =====================================================
   EXISTING ACCOUNT DEFAULTS
   ===================================================== */

$email = '';

$blood_group = '';

$username = $admission_no;

$status = 'Active';

$fee_status = 'Pending';

$approval_status = 'Approved';


/* =====================================================
   REQUIRED FIELDS
   ===================================================== */

if (

    $admission_no === ''

    || $student_name === ''

    || $class === ''

    || $plainPassword === ''

) {

    $_SESSION['error'] =

        'Admission Number, Student Name, Class and Password are required.';

    header('Location: add.php');

    exit;

}


/* =====================================================
   MOBILE MAXIMUM 10 DIGITS
   ===================================================== */

$mobile = preg_replace(

    '/[^0-9]/',

    '',

    $mobile

);

$mobile = substr(

    $mobile,

    0,

    10

);


/* =====================================================
   AADHAAR NUMBER
   ===================================================== */

$aadhaar_number = preg_replace(

    '/[^0-9]/',

    '',

    $aadhaar_number

);

$aadhaar_number = substr(

    $aadhaar_number,

    0,

    12

);


/* =====================================================
   ROLL NUMBER VALIDATION
   ===================================================== */

$roll_no = null;

if ($rollInput !== '') {

    if (!ctype_digit($rollInput)) {

        $_SESSION['error'] =

            'Roll Number must contain digits only.';

        header('Location: add.php');

        exit;

    }

    $normalizedRoll = ltrim(

        $rollInput,

        '0'

    );

    $normalizedRoll =

        $normalizedRoll === ''

            ? '0'

            : $normalizedRoll;

    if (

        strlen($normalizedRoll) > 10

        || (

            strlen($normalizedRoll) === 10

            && strcmp(

                $normalizedRoll,

                '2147483647'

            ) > 0

        )

    ) {

        $_SESSION['error'] =

            'Roll Number is too large.';

        header('Location: add.php');

        exit;

    }

    $roll_no = (int)$normalizedRoll;

}


/* =====================================================
   DATE OF BIRTH VALIDATION
   ===================================================== */

$dob = null;

if ($dobInput !== '') {

    $parsedDate = DateTime::createFromFormat(

        '!Y-m-d',

        $dobInput

    );

    if (

        !$parsedDate

        || $parsedDate->format('Y-m-d') !== $dobInput

    ) {

        $_SESSION['error'] =

            'Invalid Date of Birth.';

        header('Location: add.php');

        exit;

    }

    $dob = $dobInput;

}


/* =====================================================
   PHOTO VARIABLES
   ===================================================== */

$photo = '';

$newPhotoPath = '';

$uploadDir = __DIR__
    . '/../../uploads/students/';


/* =====================================================
   OPTIONAL STUDENT PHOTO UPLOAD
   ===================================================== */

if (

    isset($_FILES['photo'])

    && is_array($_FILES['photo'])

) {

    $uploadError = (int)(

        $_FILES['photo']['error']

        ?? UPLOAD_ERR_NO_FILE

    );

    if ($uploadError !== UPLOAD_ERR_NO_FILE) {

        if ($uploadError !== UPLOAD_ERR_OK) {

            $_SESSION['error'] =

                'Student photo upload failed.';

            header('Location: add.php');

            exit;

        }

        $originalName = (string)(

            $_FILES['photo']['name'] ?? ''

        );

        $tempFile = (string)(

            $_FILES['photo']['tmp_name'] ?? ''

        );

        $ext = strtolower(

            pathinfo(

                $originalName,

                PATHINFO_EXTENSION

            )

        );

        $mimeByExt = [

            'jpg' => 'image/jpeg',

            'jpeg' => 'image/jpeg',

            'png' => 'image/png',

            'webp' => 'image/webp'

        ];

        if (!isset($mimeByExt[$ext])) {

            $_SESSION['error'] =

                'Only JPG, JPEG, PNG and WEBP photos are allowed.';

            header('Location: add.php');

            exit;

        }


        /* Validate actual image content. */

        $imageInfo = (

            $tempFile !== ''

            && is_uploaded_file($tempFile)

        )

            ? @getimagesize($tempFile)

            : false;

        if (

            $imageInfo === false

            || ($imageInfo['mime'] ?? '')
                !== $mimeByExt[$ext]

        ) {

            $_SESSION['error'] =

                'Invalid student photo.';

            header('Location: add.php');

            exit;

        }


        /* Create upload directory if required. */

        if (

            !is_dir($uploadDir)

            && !mkdir($uploadDir, 0775, true)

            && !is_dir($uploadDir)

        ) {

            $_SESSION['error'] =

                'Student photo folder unavailable.';

            header('Location: add.php');

            exit;

        }


        /* Generate a unique filename. */

        try {

            $photo =

                date('YmdHis')

                . '_'

                . bin2hex(random_bytes(8))

                . '.'

                . $ext;

        } catch (Throwable $error) {

            $photo =

                date('YmdHis')

                . '_'

                . uniqid('', true)

                . '.'

                . $ext;

        }

        $newPhotoPath =

            $uploadDir . $photo;


        /* Save photo. */

        if (!move_uploaded_file(

            $tempFile,

            $newPhotoPath

        )) {

            $_SESSION['error'] =

                'Unable to save student photo.';

            header('Location: add.php');

            exit;

        }

    }

}


/* =====================================================
   STUDENT DATABASE TRANSACTION
   ===================================================== */

$studentId = 0;

try {

    $conn->setAttribute(

        PDO::ATTR_ERRMODE,

        PDO::ERRMODE_EXCEPTION

    );

    $conn->beginTransaction();


    /* =================================================
       EXISTING ADMISSION NUMBER / USERNAME CHECK
       ================================================= */

    $check = $conn->prepare("

        SELECT id

        FROM students

        WHERE admission_no = ?

        OR username = ?

        LIMIT 1

    ");

    $check->execute([

        $admission_no,

        $username

    ]);

    $existingStudent = $check->fetchColumn();

    $check->closeCursor();

    if ($existingStudent !== false) {

        throw new DomainException(

            'Admission Number or Username already exists.'

        );

    }


    /* =================================================
       INSERT STUDENT

       Preserve existing database column structure.
       ================================================= */

    $insert = $conn->prepare("

        INSERT INTO students

        (

            admission_no,

            username,

            student_name,

            father_name,

            mother_name,

            class,

            section,

            roll_no,

            mobile,

            aadhaar_number,

            password,

            student_password,

            dob,

            gender,

            address,

            photo,

            email,

            blood_group,

            status,

            fee_status,

            approval_status

        )

        VALUES

        (

            :admission_no,

            :username,

            :student_name,

            :father_name,

            :mother_name,

            :class,

            :section,

            :roll_no,

            :mobile,

            :aadhaar_number,

            :password,

            :student_password,

            :dob,

            :gender,

            :address,

            :photo,

            :email,

            :blood_group,

            :status,

            :fee_status,

            :approval_status

        )

    ");


    /* =================================================
       STUDENT VALUES
       ================================================= */

    $values = [

        ':admission_no' => $admission_no,

        ':username' => $username,

        ':student_name' => $student_name,

        ':father_name' => $father_name,

        ':mother_name' => $mother_name,

        ':class' => $class,

        ':section' => $section,

        ':roll_no' => $roll_no,

        ':mobile' => $mobile,

        ':aadhaar_number' => $aadhaar_number,

        /*
         * Existing PJMC login compatibility.
         * Password storage migration is separate.
         */

        ':password' => $plainPassword,

        ':student_password' => $plainPassword,

        ':dob' => $dob,

        ':gender' => $gender,

        ':address' => $address,

        ':photo' => $photo,

        ':email' => $email,

        ':blood_group' => $blood_group,

        ':status' => $status,

        ':fee_status' => $fee_status,

        ':approval_status' => $approval_status

    ];


    /* =================================================
       BIND DATABASE PARAMETERS
       ================================================= */

    foreach ($values as $key => $value) {

        $type = $value === null

            ? PDO::PARAM_NULL

            : (

                $key === ':roll_no'

                    ? PDO::PARAM_INT

                    : PDO::PARAM_STR

            );

        $insert->bindValue(

            $key,

            $value,

            $type

        );

    }


    /* =================================================
       EXECUTE STUDENT INSERT
       ================================================= */

    $insert->execute();


    /* =================================================
       GET NEW STUDENT ID
       ================================================= */

    $studentId = (int)$conn->lastInsertId();

    if ($studentId <= 0) {

        throw new RuntimeException(

            'Unable to obtain new student ID.'

        );

    }


    /* =================================================
       QUEUE FIREBASE STATUS MEMBERSHIP
       ================================================= */

    pjmcMemberAdminQueue(

        $conn,

        $studentId

    );


    /* =================================================
       COMMIT STUDENT REGISTRATION
       ================================================= */

    $conn->commit();

} catch (Throwable $error) {

    if ($conn->inTransaction()) {

        $conn->rollBack();

    }


    /* Remove orphan photo if registration failed. */

    if (

        $newPhotoPath !== ''

        && is_file($newPhotoPath)

    ) {

        @unlink($newPhotoPath);

    }


    /* Never display raw SQL errors. */

    error_log(

        'PJMC: Student registration failed.'

    );

    $_SESSION['error'] =

        $error instanceof DomainException

            ? $error->getMessage()

            : 'Unable to add student. Please try again.';

    header('Location: add.php');

    exit;

}


/* =====================================================
   IMMEDIATE FIREBASE MEMBERSHIP SYNC

   Execute after MySQL registration is committed.
   ===================================================== */

$membershipSynced = pjmcMemberAdminSync(

    $conn,

    $studentId

);


/* =====================================================
   STUDENT REGISTRATION SUCCESS
   ===================================================== */

$_SESSION['success'] =

    'Student Added Successfully.';


/* =====================================================
   FINAL RESPONSE

   If Firebase fails, keep the registered student
   and display membership retry information.
   ===================================================== */

pjmcMemberAdminFinish(

    $membershipSynced,

    'index.php'

);