<?php

/* =========================================================
   PJMC ERP
   AUTOMATIC MONTHLY FEE CRON
   ========================================================= */

date_default_timezone_set('Asia/Kolkata');

error_reporting(E_ALL);
ini_set('display_errors', 1);


/* =========================================================
   DATABASE
========================================================= */

require_once("../../config.php");


/* =========================================================
   CURRENT DATE / TIME
========================================================= */

$now = new DateTime(
    'now',
    new DateTimeZone('Asia/Kolkata')
);

$currentDate = $now->format('Y-m-d');

$currentTime = $now->format('H:i:s');

$currentMonth = $now->format('Y-m');

$currentDay = (int)$now->format('d');

$daysInCurrentMonth =
    (int)$now->format('t');


/* =========================================================
   RESULT COUNTERS
========================================================= */

$successCount = 0;

$skipCount = 0;

$errorCount = 0;


/* =========================================================
   GET ACTIVE AUTO FEE SETTINGS
========================================================= */

try {

    $stmt = $conn->prepare("

        SELECT

            amf.*,

            s.student_name,

            s.class

        FROM auto_monthly_fees amf

        INNER JOIN students s

            ON s.id = amf.student_id

        WHERE

            amf.status = 'Active'

        AND

            amf.run_time <= ?

        AND

        (

            amf.last_run_month IS NULL

            OR

            amf.last_run_month <> ?

        )

        ORDER BY amf.id ASC

    ");


    $stmt->execute([

        $currentTime,

        $currentMonth

    ]);


    $autoFees =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

}
catch (Throwable $e) {

    echo
        "AUTO FEE ERROR: "
        .
        $e->getMessage();

    exit;

}


/* =========================================================
   PROCESS EACH AUTO FEE
========================================================= */

foreach ($autoFees as $auto) {

    $autoId =
        (int)$auto['id'];

    $studentId =
        (int)$auto['student_id'];

    $amount =
        (float)$auto['amount'];

    $configuredDay =
        (int)$auto['day_of_month'];

    $runTime =
        $auto['run_time'];

    $studentName =
        $auto['student_name'] ?? '';

    $studentClass =
        $auto['class'] ?? '';


    /* =====================================================
       BASIC VALIDATION
    ===================================================== */

    if (
        $autoId <= 0
        ||
        $studentId <= 0
        ||
        $amount <= 0
        ||
        $configuredDay < 1
        ||
        $configuredDay > 31
    ) {

        $skipCount++;

        continue;
    }


    /* =====================================================
       MONTH END HANDLING

       Example:

       Date = 31

       February = 28/29
       April    = 30

       तो उस महीने की आखिरी तारीख पर fee चलेगी।
    ===================================================== */

    $effectiveDay =
        min(
            $configuredDay,
            $daysInCurrentMonth
        );


    /* =====================================================
       TODAY'S DATE NOT REACHED
    ===================================================== */

    if (
        $currentDay < $effectiveDay
    ) {

        $skipCount++;

        continue;
    }


    /* =====================================================
       EXACT DATE/TIME CHECK

       अगर आज date आ चुकी है लेकिन time नहीं आया,
       तो अभी fee नहीं जुड़ेगी।
    ===================================================== */

    if (
        $currentDay == $effectiveDay
        &&
        $currentTime < $runTime
    ) {

        $skipCount++;

        continue;
    }


    /* =====================================================
       TRANSACTION START
    ===================================================== */

    try {

        $conn->beginTransaction();


        /* =================================================
           LOCK AUTO FEE ROW

           Duplicate cron execution से protection।
        ================================================= */

        $lock = $conn->prepare("

            SELECT *

            FROM auto_monthly_fees

            WHERE id = ?

            LIMIT 1

            FOR UPDATE

        ");


        $lock->execute([

            $autoId

        ]);


        $lockedAuto =
            $lock->fetch(
                PDO::FETCH_ASSOC
            );


        if (!$lockedAuto) {

            $conn->rollBack();

            $skipCount++;

            continue;
        }


        /* =================================================
           ACTIVE CHECK
        ================================================= */

        if (
            $lockedAuto['status']
            !==
            'Active'
        ) {

            $conn->rollBack();

            $skipCount++;

            continue;
        }


        /* =================================================
           DUPLICATE MONTH CHECK
        ================================================= */

        if (
            !empty(
                $lockedAuto['last_run_month']
            )
            &&
            $lockedAuto['last_run_month']
            ===
            $currentMonth
        ) {

            $conn->rollBack();

            $skipCount++;

            continue;
        }


        /* =================================================
           LATEST BALANCE

           Existing Add Fee की तरह latest
           balance_after और advance_after लिया जाएगा।
        ================================================= */

        $balanceStmt = $conn->prepare("

            SELECT

                balance_after,

                advance_after

            FROM fees

            WHERE

                student_id = ?

            AND

                is_deleted = 0

            AND

                status = 'Active'

            ORDER BY id DESC

            LIMIT 1

            FOR UPDATE

        ");


        $balanceStmt->execute([

            $studentId

        ]);


        $lastBalance =
            $balanceStmt->fetch(
                PDO::FETCH_ASSOC
            );


        /* =================================================
           OLD BALANCE
        ================================================= */

        $oldDue = 0;

        $oldAdvance = 0;


        if ($lastBalance) {

            $oldDue = max(
                0,
                (float)(
                    $lastBalance[
                        'balance_after'
                    ]
                    ??
                    0
                )
            );


            $oldAdvance = max(
                0,
                (float)(
                    $lastBalance[
                        'advance_after'
                    ]
                    ??
                    0
                )
            );

        }


        /* =================================================
           DISCOUNT

           Automatic monthly fee में अभी discount नहीं।
        ================================================= */

        $discount = 0;


        /* =================================================
           ADVANCE ADJUSTMENT
        ================================================= */

        $advanceUsed =
            min(
                $oldAdvance,
                $amount
            );


        /* =================================================
           NEW ADVANCE
        ================================================= */

        $newAdvance =
            max(
                0,
                $oldAdvance
                -
                $advanceUsed
            );


        /* =================================================
           NEW DUE

           Old Due
           +
           Monthly Fee
           -
           Advance Adjustment
        ================================================= */

        $newDue =
            max(
                0,
                $oldDue
                +
                $amount
                -
                $advanceUsed
            );


        /* =================================================
           REMARKS
        ================================================= */

        $remarks =
            "Automatic Monthly Fee - "
            .
            $currentMonth;


        /* =================================================
           INSERT INTO FEES

           Existing Add Fee structure के अनुसार।
        ================================================= */

        $insert = $conn->prepare("

            INSERT INTO fees

            (

                student_id,

                transaction_type,

                entry_date,

                entry_time,

                payment_date,

                payment_time,

                amount,

                paid_amount,

                discount,

                balance_after,

                advance_after,

                payment_mode,

                receipt_no,

                remarks,

                status,

                is_deleted,

                created_by

            )

            VALUES

            (

                ?,

                'fee',

                ?,

                ?,

                NULL,

                NULL,

                ?,

                0,

                ?,

                ?,

                ?,

                NULL,

                NULL,

                ?,

                'Active',

                0,

                NULL

            )

        ");


        $insert->execute([

            $studentId,

            $currentDate,

            $currentTime,

            $amount,

            $discount,

            $newDue,

            $newAdvance,

            $remarks

        ]);


        /* =================================================
           NOTIFICATION

           केवल इसी student को जाएगी।
        ================================================= */

        try {

            $notificationTitle =
                "💰 मासिक फीस अपडेट";


            $notificationMessage =

                "आपके खाते में इस महीने की फीस "
                .
                "स्वतः जोड़ दी गई है।"

                .

                "\n\n"

                .

                "जुड़ी हुई फीस: ₹"
                .
                number_format(
                    $amount,
                    2
                )

                .

                "\n"

                .

                "Advance से समायोजन: ₹"
                .
                number_format(
                    $advanceUsed,
                    2
                )

                .

                "\n"

                .

                "कुल बकाया: ₹"
                .
                number_format(
                    $newDue,
                    2
                );


            if (
                $studentName !== ''
            ) {

                $notificationMessage .=

                    "\n\n"

                    .

                    "विद्यार्थी: "
                    .
                    $studentName;

            }


            $notification = $conn->prepare("

                INSERT INTO notifications

                (

                    student_id,

                    class,

                    title,

                    message,

                    type,

                    icon,

                    link,

                    is_read,

                    created_at

                )

                VALUES

                (

                    ?,

                    ?,

                    ?,

                    ?,

                    'fees',

                    'fa-indian-rupee-sign',

                    'fees.php',

                    0,

                    NOW()

                )

            ");


            $notification->execute([

                $studentId,

                (
                    $studentClass !== ''
                    ?
                    (string)$studentClass
                    :
                    null
                ),

                $notificationTitle,

                $notificationMessage

            ]);

        }
        catch (Throwable $notificationError) {

            /*
             * Notification fail होने पर
             * fee save को fail नहीं करेंगे।
             */

            error_log(

                "Automatic Fee Notification Error: "

                .

                $notificationError->getMessage()

            );

        }


        /* =================================================
           NEXT MONTH DATE
        ================================================= */

        $nextMonthDate =
            new DateTime(
                'first day of next month',
                new DateTimeZone(
                    'Asia/Kolkata'
                )
            );


        $nextMonthDays =
            (int)$nextMonthDate->format('t');


        $nextDay =
            min(
                $configuredDay,
                $nextMonthDays
            );


        $nextRunDate =

            $nextMonthDate->format(
                'Y-m-'
            )

            .

            str_pad(
                $nextDay,
                2,
                '0',
                STR_PAD_LEFT
            );


        /* =================================================
           UPDATE AUTO FEE

           इस महीने की processing complete।
        ================================================= */

        $updateAuto = $conn->prepare("

            UPDATE auto_monthly_fees

            SET

                last_run_month = ?,

                last_run_at = ?,

                next_run_date = ?,

                updated_at = NOW()

            WHERE id = ?

        ");


        $updateAuto->execute([

            $currentMonth,

            $currentDate
            .
            ' '
            .
            $currentTime,

            $nextRunDate,

            $autoId

        ]);


        /* =================================================
           COMMIT
        ================================================= */

        $conn->commit();


        $successCount++;


    }
    catch (Throwable $e) {

        if (
            $conn->inTransaction()
        ) {

            $conn->rollBack();

        }


        $errorCount++;


        error_log(

            "Automatic Monthly Fee Error"

            .

            " | Auto ID: "
            .
            $autoId

            .

            " | Student ID: "
            .
            $studentId

            .

            " | Error: "
            .
            $e->getMessage()

        );

    }

}


/* =========================================================
   RESULT
========================================================= */

echo "

<!DOCTYPE html>

<html>

<head>

<meta charset='UTF-8'>

<title>Automatic Fee Cron</title>

<style>

body{

    font-family:Arial,sans-serif;

    background:#f5f7fb;

    padding:40px;

}

.box{

    max-width:600px;

    margin:auto;

    background:#fff;

    padding:30px;

    border-radius:18px;

    box-shadow:
        0 10px 30px
        rgba(0,0,0,.08);

}

h2{

    margin-top:0;

    color:#1e3a8a;

}

.row{

    padding:12px 0;

    border-bottom:1px solid #eee;

}

.success{

    color:#198754;

}

.skip{

    color:#6c757d;

}

.error{

    color:#dc3545;

}

.time{

    color:#777;

    font-size:13px;

    margin-top:20px;

}

</style>

</head>

<body>

<div class='box'>

<h2>
Automatic Monthly Fee
</h2>

<div class='row success'>

<strong>
Successful:
</strong>

{$successCount}

</div>

<div class='row skip'>

<strong>
Skipped:
</strong>

{$skipCount}

</div>

<div class='row error'>

<strong>
Errors:
</strong>

{$errorCount}

</div>

<div class='time'>

Date:
{$currentDate}

<br>

Time:
{$currentTime}

</div>

</div>

</body>

</html>

";

?>