<?php

error_reporting(E_ALL);
ini_set('display_errors', '0');


/* =====================================================
   ADMIN SESSION & SECURITY
   ===================================================== */

define('PJMC_STATUS_ADMIN_INTERNAL', true);

require_once __DIR__
    . '/../status/membership_admin_helper.php';

pjmcMemberAdminRequireLogin();

$id = pjmcMemberAdminRequest('approve');

require_once __DIR__ . '/../../config.php';


/* =====================================================
   STUDENT APPROVAL
   ===================================================== */

try {

    $conn->beginTransaction();


    /* =================================================
       STUDENT FIND
       ================================================= */

    $stmt = $conn->prepare("

        SELECT id

        FROM students

        WHERE id = ?

        LIMIT 1

        FOR UPDATE

    ");

    $stmt->execute([$id]);

    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    if (!$student) {

        throw new RuntimeException(
            'Student Not Found.'
        );

    }


    /* =================================================
       ADMISSION NUMBER GENERATE
       ================================================= */

    $admissionNo =

        "PJMC"

        . date("Y")

        . str_pad($id, 4, "0", STR_PAD_LEFT);


    /* =================================================
       USER ID
       ================================================= */

    $username = $admissionNo;


    /* =================================================
       APPROVE STUDENT

       Existing password remains unchanged.
       ================================================= */

    $update = $conn->prepare("

        UPDATE students

        SET

            admission_no = ?,

            username = ?,

            status = 'Active',

            approval_status = 'Approved'

        WHERE id = ?

    ");

    $update->execute([

        $admissionNo,

        $username,

        $id

    ]);


    /* =================================================
       MEMBERSHIP SYNC QUEUE
       ================================================= */

    pjmcMemberAdminQueue(

        $conn,

        $id

    );


    /* =================================================
       COMMIT DATABASE UPDATE
       ================================================= */

    $conn->commit();

} catch (Throwable $error) {

    if ($conn->inTransaction()) {

        $conn->rollBack();

    }

    error_log(
        'PJMC Student Approval: Database update failed.'
    );

    http_response_code(500);

    exit('Student approval failed. Please try again.');

}


/* =====================================================
   IMMEDIATE FIREBASE MEMBERSHIP SYNC
   ===================================================== */

$membershipSynced = pjmcMemberAdminSync(

    $conn,

    $id

);


/* =====================================================
   EXISTING FCM NOTIFICATION
   ===================================================== */

try {

    require_once __DIR__
        . '/../includes/fcm.php';

    $title = '🎉 Registration Approved';

    $message =

        'आपका PJMC Student registration approve हो गया है। '

        . 'आपकी User ID ' . $username . ' है। '

        . 'अब आप app में login कर सकते हैं।';

    sendPjmcPushToStudents(

        $conn,

        [$id],

        $title,

        $message,

        'fa-user-check',

        'profile'

    );

} catch (Throwable $error) {

    error_log(
        'Approval FCM: ' . $error->getMessage()
    );

}


/* =====================================================
   BACK TO PENDING
   ===================================================== */

pjmcMemberAdminFinish(

    $membershipSynced,

    'pending.php'

);