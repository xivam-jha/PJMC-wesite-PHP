<?php

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');


/* =====================================================
   ADMIN SESSION & SECURITY
   ===================================================== */

define('PJMC_STATUS_ADMIN_INTERNAL', true);

require_once __DIR__
    . '/../status/membership_admin_helper.php';

pjmcMemberAdminRequireLogin();

$id = pjmcMemberAdminRequest('reject');

require_once __DIR__ . '/../../config.php';

if (!isset($conn) || !($conn instanceof PDO)) {

    http_response_code(503);
    exit('Database unavailable.');

}

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$rejectionChanged = false;
$membershipSynced = false;


/* =====================================================
   STUDENT REJECTION
   ===================================================== */

try {

    $conn->beginTransaction();


    /* =================================================
       VERIFY STUDENT
       ================================================= */

    $check = $conn->prepare("

        SELECT id, approval_status

        FROM students

        WHERE id = ?

        LIMIT 1

        FOR UPDATE

    ");

    $check->execute([$id]);

    $student = $check->fetch(PDO::FETCH_ASSOC);

    $check->closeCursor();

    if (!$student) {

        throw new RuntimeException(
            'Student Not Found.'
        );

    }


    /* =================================================
       EXISTING REJECTION SYSTEM
       ================================================= */

    if (($student['approval_status'] ?? '') !== 'Rejected') {

        $stmt = $conn->prepare("

            UPDATE students

            SET approval_status = 'Rejected'

            WHERE id = ?

        ");

        $stmt->execute([$id]);

        $rejectionChanged = true;

        /* Queue both projects during migration. */
        pjmcMemberAdminQueue(

            $conn,

            $id

        );

    } else {

        /* Reconcile V2 without a duplicate legacy queue update. */
        pjmcMemberAdminQueueV2(

            $conn,

            $id

        );

    }


    /* =====================================================
       COMMIT DATABASE UPDATE
       ===================================================== */

    $conn->commit();

} catch (Throwable $error) {

    if ($conn->inTransaction()) {

        $conn->rollBack();

    }

    error_log(
        'PJMC Student Rejection: Database update failed.'
    );

    http_response_code(500);

    exit('Student rejection failed. Please try again.');

}


/* =====================================================
   IMMEDIATE FIREBASE MEMBERSHIP REVOCATION
   ===================================================== */

try {

    $membershipSynced = pjmcMemberAdminSync(

        $conn,

        $id

    );

} catch (Throwable $error) {

    $membershipSynced = false;

    error_log('PJMC Student Rejection: Membership sync pending.');

}


/* =====================================================
   EXISTING FCM NOTIFICATION
   ===================================================== */

if ($rejectionChanged) {

    try {

        require_once __DIR__
            . '/../includes/fcm.php';

        $title = 'Registration Update';

        $message =

            'आपके PJMC Student registration को review '

            . 'के बाद reject किया गया है। '

            . 'कृपया admin से संपर्क करें।';

        sendPjmcPushToStudents(

            $conn,

            [$id],

            $title,

            $message,

            'fa-circle-xmark',

            'profile'

        );

    } catch (Throwable $error) {

        error_log(
            'Rejection FCM: ' . $error->getMessage()
        );

    }

}


/* =====================================================
   BACK TO PENDING
   ===================================================== */

pjmcMemberAdminFinish(

    $membershipSynced,

    'pending.php'

);