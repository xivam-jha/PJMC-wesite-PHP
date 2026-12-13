<?php

/*
 * PJMC ERP - Student Delete
 * Part 3D.3F
 *
 * Existing Student Cleanup
 * Firebase Status Membership Revocation
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');


/* =========================================================
   ADMIN SESSION
========================================================= */

if (session_status() === PHP_SESSION_NONE) {

    session_start();

}

if (!isset($_SESSION['admin_id'])) {

    header('Location: ../login.php');

    exit;

}

require_once __DIR__ . '/../../config.php';


/* =========================================================
   MEMBERSHIP ADMIN HELPER
========================================================= */

if (!defined('PJMC_STATUS_ADMIN_INTERNAL')) {

    define('PJMC_STATUS_ADMIN_INTERNAL', true);

}

require_once __DIR__
    . '/../status/membership_admin_helper.php';


/* =========================================================
   STUDENT ID VALIDATION
========================================================= */

$id = filter_var(

    $_GET['id'] ?? null,

    FILTER_VALIDATE_INT,

    [

        'options' => [

            'min_range' => 1,

            'max_range' => 2147483647

        ]

    ]

);

if ($id === false) {

    $_SESSION['error'] =
        'Invalid Student ID.';

    header('Location: index.php');

    exit;

}

$id = (int)$id;


/* =========================================================
   REQUIRE ONE-TIME ADMIN VERIFICATION
========================================================= */

$verificationTime = (int)(

    $_SESSION['security_verified_time'] ?? 0

);

$verificationAge = time() - $verificationTime;

$verified = (

    isset($_SESSION['security_verified'])

    && $_SESSION['security_verified'] === true

    && $verificationTime > 0

    && $verificationAge >= 0

    && $verificationAge <= 300

);

if (!$verified) {

    unset(

        $_SESSION['security_verified'],

        $_SESSION['security_verified_time']

    );

    $_SESSION['error'] =

        'Admin Password Verification Required.';

    header('Location: index.php');

    exit;

}


/* Consume one-time admin verification. */

unset(

    $_SESSION['security_verified'],

    $_SESSION['security_verified_time']

);


/* =========================================================
   STUDENT DELETE TRANSACTION
========================================================= */

try {

    $conn->setAttribute(

        PDO::ATTR_ERRMODE,

        PDO::ERRMODE_EXCEPTION

    );

    $conn->beginTransaction();


    /* =====================================================
       FIND & LOCK STUDENT
    ===================================================== */

    $stmt = $conn->prepare("

        SELECT

            id,

            student_name,

            photo

        FROM students

        WHERE id = ?

        LIMIT 1

        FOR UPDATE

    ");

    $stmt->execute([$id]);

    $student = $stmt->fetch(

        PDO::FETCH_ASSOC

    );

    $stmt->closeCursor();

    if (!$student) {

        $conn->rollBack();

        $_SESSION['error'] =

            'Student Not Found.';

        header('Location: index.php');

        exit;

    }


    /* =====================================================
       LOAD EXISTING DATABASE TABLES
    ===================================================== */

    $tableStmt = $conn->query("SHOW TABLES");

    $tables = $tableStmt

        ? $tableStmt->fetchAll(PDO::FETCH_COLUMN)

        : [];

    if ($tableStmt) {

        $tableStmt->closeCursor();

    }


    /* =====================================================
       DELETE STUDENT RELATED DATABASE RECORDS

       Preserve the existing automatic cleanup system.

       Both membership queues must survive deletion.
    ===================================================== */

    $protectedTables = [

        'students',

        'pjmc_status_membership_outbox',

        'pjmc_status_membership_v2',

        'pjmc_status_sync_queue'

    ];

    foreach ($tables as $table) {

        $table = (string)$table;

        if (in_array(

            $table,

            $protectedTables,

            true

        )) {

            continue;

        }

        $safeTable = str_replace(

            '`',

            '``',

            $table

        );


        /* Check whether table contains student_id. */

        $colStmt = $conn->prepare(

            "SHOW COLUMNS FROM `{$safeTable}`
             LIKE 'student_id'"

        );

        $colStmt->execute();

        $hasStudentId = $colStmt->fetch(

            PDO::FETCH_ASSOC

        );

        $colStmt->closeCursor();

        if (!$hasStudentId) {

            continue;

        }


        /* Remove the corresponding student's records. */

        $del = $conn->prepare(

            "DELETE FROM `{$safeTable}`
             WHERE student_id = ?"

        );

        $del->execute([$id]);

    }


    /* =====================================================
       DELETE MAIN STUDENT RECORD
    ===================================================== */

    $delete = $conn->prepare("

        DELETE FROM students

        WHERE id = ?

        LIMIT 1

    ");

    $delete->execute([$id]);

    if ($delete->rowCount() !== 1) {

        throw new RuntimeException(

            'Student could not be deleted.'

        );

    }


    /* =====================================================
       QUEUE FIREBASE MEMBERSHIP REVOCATION

       The queue remains available even after
       the student has been deleted from MySQL.
    ===================================================== */

    pjmcMemberAdminQueue(

        $conn,

        $id

    );


    /* =====================================================
       COMMIT DATABASE DELETE
    ===================================================== */

    $conn->commit();

} catch (Throwable $e) {

    if ($conn->inTransaction()) {

        $conn->rollBack();

    }

    error_log(

        'Student delete error [ID '

        . $id

        . ']: '

        . $e->getMessage()

    );

    $_SESSION['error'] =

        'Student delete failed. Please try again.';

    header('Location: index.php');

    exit;

}


/* =========================================================
   REVOKE FIREBASE STATUS MEMBERSHIP

   Executed only after successful MySQL commit.
========================================================= */

$membershipSynced = pjmcMemberAdminSync(

    $conn,

    $id

);


/* =========================================================
   REMOVE STUDENT PHOTO

   Only after successful database deletion.
========================================================= */

try {

    if (!empty($student['photo'])) {

        $photoName = basename(

            (string)$student['photo']

        );

        $protectedPhotos = [

            'default.png',

            'default.jpg',

            'default.jpeg',

            'default.webp'

        ];

        if (

            $photoName !== ''

            && !in_array(

                strtolower($photoName),

                $protectedPhotos,

                true

            )

        ) {

            /*
             * Never remove a photo that is still
             * referenced by another student.
             */

            $photoCheck = $conn->prepare("

                SELECT COUNT(*)

                FROM students

                WHERE photo = ?

            ");

            $photoCheck->execute([$photoName]);

            $photoInUse =

                (int)$photoCheck->fetchColumn() > 0;

            $photoCheck->closeCursor();

            if (!$photoInUse) {

                $photoPaths = [

                    __DIR__
                    . '/../../uploads/students/'
                    . $photoName,

                    __DIR__
                    . '/../../uploads/'
                    . $photoName,

                    __DIR__
                    . '/../../assets/uploads/students/'
                    . $photoName,

                    __DIR__
                    . '/../../assets/uploads/'
                    . $photoName

                ];

                foreach ($photoPaths as $photoPath) {

                    if (is_file($photoPath)) {

                        if (!@unlink($photoPath)) {

                            error_log(

                                'PJMC: Student photo cleanup failed.'

                            );

                        }

                        break;

                    }

                }

            }

        }

    }

} catch (Throwable $e) {

    /*
     * Database deletion is already committed.
     * Photo cleanup failure must not report
     * the student deletion as failed.
     */

    error_log(

        'PJMC: Deleted student photo cleanup incomplete.'

    );

}


/* =========================================================
   FINAL RESPONSE
========================================================= */

$_SESSION['success'] =

    'Student deleted successfully.';


/*
 * If Firebase revocation fails, display the
 * Membership Sync Pending screen.
 *
 * The database deletion remains successful.
 */

pjmcMemberAdminFinish(

    $membershipSynced,

    'index.php'

);
