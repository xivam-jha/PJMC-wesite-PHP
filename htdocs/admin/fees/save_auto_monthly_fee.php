<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

date_default_timezone_set('Asia/Kolkata');

session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");


/* =========================================================
   ONLY POST REQUEST
========================================================= */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    header("Location:auto_monthly_fee.php");
    exit;

}


/* =========================================================
   GET DATA
========================================================= */

$student_id = (int)($_POST['student_id'] ?? 0);

$amount = (float)($_POST['amount'] ?? 0);

$day_of_month = (int)($_POST['day_of_month'] ?? 0);

$run_time = trim($_POST['run_time'] ?? '');

$status = trim($_POST['status'] ?? 'Active');


/* =========================================================
   VALIDATION
========================================================= */

if ($student_id <= 0) {

    $_SESSION['error'] =
        "Please select a student.";

    header("Location:auto_monthly_fee.php");
    exit;

}


if ($amount <= 0) {

    $_SESSION['error'] =
        "Please enter a valid monthly fee amount.";

    header("Location:auto_monthly_fee.php");
    exit;

}


if (
    $day_of_month < 1 ||
    $day_of_month > 31
) {

    $_SESSION['error'] =
        "Monthly date must be between 1 and 31.";

    header("Location:auto_monthly_fee.php");
    exit;

}


if ($run_time === '') {

    $_SESSION['error'] =
        "Please select automatic fee time.";

    header("Location:auto_monthly_fee.php");
    exit;

}


if (
    !in_array(
        $status,
        ['Active', 'Inactive'],
        true
    )
) {

    $status = 'Active';

}


/* =========================================================
   CHECK STUDENT EXISTS
========================================================= */

$studentCheck = $conn->prepare("

    SELECT
        id,
        student_name,
        admission_no,
        class

    FROM students

    WHERE id = ?

    LIMIT 1

");

$studentCheck->execute([
    $student_id
]);

$student = $studentCheck->fetch(PDO::FETCH_ASSOC);


if (!$student) {

    $_SESSION['error'] =
        "Selected student was not found.";

    header("Location:auto_monthly_fee.php");
    exit;

}


/* =========================================================
   CHECK EXISTING AUTOMATION
========================================================= */

$existing = $conn->prepare("

    SELECT
        id

    FROM auto_monthly_fees

    WHERE student_id = ?

    LIMIT 1

");

$existing->execute([
    $student_id
]);

$existingRow = $existing->fetch(PDO::FETCH_ASSOC);


/* =========================================================
   CALCULATE NEXT RUN DATE
========================================================= */

$today = new DateTime(
    date('Y-m-d')
);

$currentYear =
    (int)$today->format('Y');

$currentMonth =
    (int)$today->format('m');


/*
 * Current month में requested day मौजूद है या नहीं
 */

$daysInCurrentMonth =
    cal_days_in_month(
        CAL_GREGORIAN,
        $currentMonth,
        $currentYear
    );


$currentDay =
    min(
        $day_of_month,
        $daysInCurrentMonth
    );


$nextRun =
    new DateTime(
        sprintf(
            '%04d-%02d-%02d',
            $currentYear,
            $currentMonth,
            $currentDay
        )
    );


/*
 * अगर current month की तारीख निकल चुकी है
 * तो next month में जाएगा।
 */

if (
    $nextRun < $today
) {

    $nextRun->modify('+1 month');

    $nextYear =
        (int)$nextRun->format('Y');

    $nextMonth =
        (int)$nextRun->format('m');


    $daysInNextMonth =
        cal_days_in_month(
            CAL_GREGORIAN,
            $nextMonth,
            $nextYear
        );


    $nextDay =
        min(
            $day_of_month,
            $daysInNextMonth
        );


    $nextRun =
        new DateTime(
            sprintf(
                '%04d-%02d-%02d',
                $nextYear,
                $nextMonth,
                $nextDay
            )
        );

}


$next_run_date =
    $nextRun->format('Y-m-d');


/* =========================================================
   SAVE
========================================================= */

try {

    /*
     * Transaction
     */

    $conn->beginTransaction();


    /* =====================================================
       EXISTING SETTING FOUND
    ===================================================== */

    if ($existingRow) {

        $update = $conn->prepare("

            UPDATE auto_monthly_fees

            SET

                amount = ?,

                day_of_month = ?,

                run_time = ?,

                status = ?,

                next_run_date = ?,

                updated_at = NOW()

            WHERE id = ?

        ");


        $update->execute([

            $amount,

            $day_of_month,

            $run_time,

            $status,

            $next_run_date,

            $existingRow['id']

        ]);


        $message =
            "Automatic monthly fee updated successfully.";

    }


    /* =====================================================
       NEW SETTING
    ===================================================== */

    else {

        $insert = $conn->prepare("

            INSERT INTO auto_monthly_fees

            (

                student_id,

                amount,

                day_of_month,

                run_time,

                status,

                last_run_month,

                last_run_at,

                next_run_date,

                created_at,

                updated_at

            )

            VALUES

            (

                ?,
                ?,
                ?,
                ?,
                ?,
                NULL,
                NULL,
                ?,
                NOW(),
                NOW()

            )

        ");


        $insert->execute([

            $student_id,

            $amount,

            $day_of_month,

            $run_time,

            $status,

            $next_run_date

        ]);


        $message =
            "Automatic monthly fee added successfully.";

    }


    /*
     * Commit
     */

    $conn->commit();


    $_SESSION['success'] =
        $message;


    header(
        "Location:auto_monthly_fee.php"
    );

    exit;


}
catch (PDOException $e) {

    /*
     * Rollback
     */

    if (
        $conn->inTransaction()
    ) {

        $conn->rollBack();

    }


    $_SESSION['error'] =
        "Database Error : " .
        $e->getMessage();


    header(
        "Location:auto_monthly_fee.php"
    );

    exit;

}

?>