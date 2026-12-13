<?php

date_default_timezone_set('Asia/Kolkata');

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once("../../config.php");


/* =========================================================
   HELPER
========================================================= */

function h($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}


/* =========================================================
   STUDENT ID
========================================================= */

$studentId = isset($_GET['id'])
    ? (int)$_GET['id']
    : (int)($_POST['student_id'] ?? 0);


if ($studentId <= 0) {
    die("Invalid Student");
}


/* =========================================================
   LOAD STUDENT
========================================================= */

$stmt = $conn->prepare("
    SELECT *
    FROM students
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([
    $studentId
]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("Student Not Found");
}


/* =========================================================
   PHOTO
========================================================= */

$photo = "../assets/images/default-user.png";

if (!empty($student['photo'])) {

    $photoPath =
        "../../uploads/students/" .
        $student['photo'];

    if (file_exists($photoPath)) {
        $photo = $photoPath;
    }
}


/* =========================================================
   CURRENT DUE + ADVANCE
========================================================= */

$balanceStmt = $conn->prepare("
    SELECT
        balance_after,
        advance_after
    FROM fees
    WHERE student_id = ?
      AND is_deleted = 0
      AND status = 'Active'
    ORDER BY
        CASE
            WHEN transaction_type = 'payment'
                THEN COALESCE(payment_date, entry_date)
            ELSE
                COALESCE(entry_date, payment_date)
        END DESC,
        CASE
            WHEN transaction_type = 'payment'
                THEN COALESCE(payment_time, entry_time)
            ELSE
                COALESCE(entry_time, payment_time)
        END DESC,
        id DESC
    LIMIT 1
");

$balanceStmt->execute([
    $studentId
]);

$lastBalance = $balanceStmt->fetch(PDO::FETCH_ASSOC);

$currentDue = 0;
$currentAdvance = 0;

if ($lastBalance) {

    $currentDue =
        max(
            0,
            (float)($lastBalance['balance_after'] ?? 0)
        );

    $currentAdvance =
        max(
            0,
            (float)($lastBalance['advance_after'] ?? 0)
        );
}


/* =========================================================
   ERROR
========================================================= */

$error = "";


/* =========================================================
   SAVE PAYMENT
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $studentId =
        (int)($_POST['student_id'] ?? 0);

    $paymentAmount =
        (float)($_POST['payment_amount'] ?? 0);

    // Entry date/time are automatic and are not shown to the user.
    $entryDate = date('Y-m-d');
    $entryTime = date('H:i:s');

    $paymentDate = $_POST['payment_date'] ?? date('Y-m-d');

$paymentTime =
        $_POST['payment_time']
        ?? date('H:i:s');

    $paymentMode =
        trim(
            $_POST['payment_mode']
            ?? 'Cash'
        );

    $remarks =
        trim(
            $_POST['remarks']
            ?? ''
        );


    /* =====================================================
       VALIDATION
    ===================================================== */

    if ($paymentAmount <= 0) {

        $error =
            "Payment Amount ₹0 से अधिक होना चाहिए।";
    }


    /* =====================================================
       SAVE
    ===================================================== */

    if ($error === '') {

        try {

            $conn->beginTransaction();


            /* =================================================
               LATEST BALANCE

               Transaction शुरू होने के समय
               सबसे latest Active record निकालेंगे।
            ================================================= */

            $stmt = $conn->prepare("
                SELECT
                    balance_after,
                    advance_after
                FROM fees
                WHERE student_id = ?
                  AND is_deleted = 0
                  AND status = 'Active'
                ORDER BY
                    CASE
                        WHEN transaction_type = 'payment'
                            THEN COALESCE(payment_date, entry_date)
                        ELSE
                            COALESCE(entry_date, payment_date)
                    END DESC,
                    CASE
                        WHEN transaction_type = 'payment'
                            THEN COALESCE(payment_time, entry_time)
                        ELSE
                            COALESCE(entry_time, payment_time)
                    END DESC,
                    id DESC
                LIMIT 1
                FOR UPDATE
            ");

            $stmt->execute([
                $studentId
            ]);

            $last = $stmt->fetch(
                PDO::FETCH_ASSOC
            );


            $oldDue = 0;
            $oldAdvance = 0;

            if ($last) {

                $oldDue =
                    max(
                        0,
                        (float)(
                            $last['balance_after']
                            ?? 0
                        )
                    );

                $oldAdvance =
                    max(
                        0,
                        (float)(
                            $last['advance_after']
                            ?? 0
                        )
                    );
            }


            /* =================================================
               PAYMENT LOGIC

               पहले Due को payment से कम करेंगे।

               Payment > Due हुआ तो
               extra Advance में जाएगा।
            ================================================= */

            $paymentUsedForDue =
                min(
                    $paymentAmount,
                    $oldDue
                );


            $extraPayment =
                max(
                    0,
                    $paymentAmount
                    -
                    $oldDue
                );


            $newDue =
                max(
                    0,
                    $oldDue
                    -
                    $paymentAmount
                );


            /*
             * पुराना Advance भी सुरक्षित रहेगा।
             *
             * Payment खुद Advance को कम नहीं करता।
             * Advance पहले से जमा रकम है।
             */

            $newAdvance =
                $oldAdvance
                +
                $extraPayment;


            /* =================================================
               RECEIPT NUMBER
            ================================================= */

            $receiptNo =
                'PJMC'
                .
                date('YmdHis')
                .
                random_int(
                    100,
                    999
                );


            /* =================================================
               CREATED BY
            ================================================= */

            $createdBy =
                (int)$_SESSION['admin_id'];


            /* =================================================
               INSERT PAYMENT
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
                    'payment',
                    ?,
                    ?,
                    ?,
                    ?,
                    0,
                    ?,
                    0,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    'Active',
                    0,
                    ?
                )
            ");

            $insert->execute([

                $studentId,

                $entryDate,

                $entryTime,

                $paymentDate,

                $paymentTime,

                $paymentAmount,

                $newDue,

                $newAdvance,

                $paymentMode,

                $receiptNo,

                $remarks,

                $createdBy

            ]);


            /* =================================================
               AUTOMATIC PAYMENT NOTIFICATION

               Existing notifications table structure only.
               No extra notification columns required.
            ================================================= */

            try {

                $notificationTitle =
                    "💰 फीस भुगतान प्राप्त हुआ";

                $notificationMessage =
                    "आपका फीस भुगतान सफलतापूर्वक दर्ज किया गया है।"
                    . "\n\n"
                    . "जमा राशि: ₹"
                    . number_format($paymentAmount, 2)
                    . "\n"
                    . "भुगतान माध्यम: "
                    . $paymentMode
                    . "\n"
                    . "वर्तमान बकाया: ₹"
                    . number_format($newDue, 2);

                if ($newAdvance > 0) {

                    $notificationMessage .=
                        "\n"
                        . "एडवांस: ₹"
                        . number_format($newAdvance, 2);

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
                        ?,
                        ?,
                        0,
                        ?
                    )
                ");

                $notificationTime = date('Y-m-d H:i:s');

                $notification->execute([
                    $studentId,
                    !empty($student['class'])
                        ? (string)$student['class']
                        : null,
                    $notificationTitle,
                    $notificationMessage,
                    'fa-indian-rupee-sign',
                    'fees.php',
                    $notificationTime
                ]);

            } catch (Throwable $notificationError) {

                /*
                 * Payment save को notification की वजह से
                 * fail नहीं करेंगे।
                 */
                error_log(
                    "Payment Notification Error: "
                    . $notificationError->getMessage()
                );
            }


            /* =================================================
               COMMIT
            ================================================= */

            $conn->commit();


            /* =================================================
               SAME STUDENT LEDGER
            ================================================= */

            require_once('../includes/fcm.php');
try{
    if(!empty($notificationTitle) && !empty($notificationMessage)){
        sendPjmcPushToStudents($conn, [$studentId], $notificationTitle, $notificationMessage, 'fa-indian-rupee-sign', 'fees/index.php');
    }
}catch(Throwable $pushError){ error_log('Payment FCM Error: '.$pushError->getMessage()); }

header(
                "Location: ledger.php?id="
                . $studentId
                . "&payment=success"
            );

            exit;


        } catch (Throwable $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $error =
                "DATABASE ERROR: "
                . $e->getMessage();
        }
    }
}

?>


<!doctype html>

<html lang="hi">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="
        width=device-width,
        initial-scale=1,
        maximum-scale=1
    "
>

<title>
    Payment • PJMC
</title>


<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>


<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>


<style>

*{
    box-sizing:border-box;
}

body{

    margin:0;

    min-height:100vh;

    font-family:
        Arial,
        "Noto Sans Devanagari",
        sans-serif;

    background:

        radial-gradient(
            circle at 10% 0%,
            rgba(22,163,74,.10),
            transparent 30%
        ),

        radial-gradient(
            circle at 90% 0%,
            rgba(37,99,235,.10),
            transparent 30%
        ),

        #f3f6fb;

    color:#172033;
}


.page{

    width:100%;

    max-width:800px;

    margin:auto;

    padding:
        15px
        12px
        50px;
}


/* =====================================================
HEADER
===================================================== */

.header{

    display:flex;

    align-items:center;

    gap:12px;

    margin-bottom:15px;
}


.icon{

    width:50px;

    height:50px;

    flex:0 0 50px;

    display:grid;

    place-items:center;

    color:#fff;

    border-radius:16px;

    background:
        linear-gradient(
            145deg,
            #16a34a,
            #15803d
        );

    box-shadow:
        0 10px 25px
        rgba(22,163,74,.25);
}


.header h2{

    margin:0;

    font-size:22px;

    font-weight:900;
}


.header small{

    color:#718096;

    font-size:11px;
}


.back{

    margin-left:auto;

    width:44px;

    height:44px;

    display:grid;

    place-items:center;

    color:#475569;

    text-decoration:none;

    border-radius:14px;

    background:#fff;

    border:
        1px solid #e1e8f0;

    box-shadow:
        0 7px 18px
        rgba(15,23,42,.08);
}


/* =====================================================
MAIN CARD
===================================================== */

.main-card{

    background:#fff;

    border-radius:25px;

    padding:18px;

    box-shadow:
        0 20px 45px
        rgba(15,23,42,.09);
}


/* =====================================================
SECTION
===================================================== */

.section{

    padding:
        5px
        0
        20px;

    margin-bottom:20px;

    border-bottom:
        1px solid #e8edf3;
}


.section:last-child{

    border-bottom:0;

    margin-bottom:0;
}


.section-title{

    display:flex;

    align-items:center;

    gap:10px;

    margin-bottom:13px;

    font-size:17px;

    font-weight:900;
}


.section-title span{

    width:35px;

    height:35px;

    display:grid;

    place-items:center;

    color:#fff;

    border-radius:11px;

    background:
        linear-gradient(
            145deg,
            #16a34a,
            #15803d
        );
}


/* =====================================================
STUDENT
===================================================== */

.student{

    display:flex;

    align-items:center;

    gap:13px;

    padding:13px;

    border-radius:19px;

    background:
        linear-gradient(
            145deg,
            #f8fffa,
            #ecfdf3
        );

    border:
        1px solid #d3f1dd;
}


.student img{

    width:62px;

    height:62px;

    flex:0 0 62px;

    object-fit:cover;

    border-radius:50%;

    border:3px solid #fff;

    box-shadow:
        0 6px 16px
        rgba(0,0,0,.15);
}


.student-name{

    font-size:17px;

    font-weight:900;
}


.student-info{

    margin-top:3px;

    color:#718096;

    font-size:11px;

    line-height:1.7;
}


/* =====================================================
CURRENT BALANCE
===================================================== */

.balance-grid{

    display:grid;

    grid-template-columns:
        1fr 1fr;

    gap:10px;

    margin-top:12px;
}


.balance-box{

    padding:14px;

    text-align:center;

    border-radius:16px;

    background:#f8fafc;

    border:
        1px solid #e3eaf1;
}


.balance-box small{

    display:block;

    color:#7b8794;

    font-size:10px;
}


.balance-box strong{

    display:block;

    margin-top:4px;

    font-size:20px;
}


.due-value{

    color:#dc2626;
}


.advance-value{

    color:#2563eb;
}


/* =====================================================
PAYMENT BOX
===================================================== */

.payment-box{

    padding:16px;

    border-radius:20px;

    background:
        linear-gradient(
            145deg,
            #f8fffa,
            #ecfdf3
        );

    border:
        1px solid #d3f1dd;
}


label{

    display:block;

    margin-bottom:6px;

    color:#475569;

    font-size:13px;

    font-weight:800;
}


.form-control,
.form-select{

    min-height:50px;

    border-radius:15px;

    border:
        1px solid #dce5ef;

    font-size:16px;
}


.form-control:focus,
.form-select:focus{

    border-color:#22c55e;

    box-shadow:
        0 0 0 4px
        rgba(22,163,74,.10);
}


/* =====================================================
   PAYMENT MODE + DATE
===================================================== */

.payment-fields{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:12px;
}

.field-group{
    min-width:0;
}

.field-help{
    display:block;
    margin-top:6px;
    color:#718096;
    font-size:10px;
    line-height:1.5;
}

.form-select{
    width:100%;
    appearance:auto;
    -webkit-appearance:menulist;
    background-color:#fff;
    color:#172033;
    cursor:pointer;
}

@media(max-width:600px){

    .payment-fields{
        grid-template-columns:1fr;
        gap:14px;
    }

    .field-group .form-control,
    .field-group .form-select{
        width:100%;
        min-height:50px;
        font-size:16px;
    }

    .field-help{
        font-size:10px;
    }
}


/* =====================================================
LIVE RESULT
===================================================== */

.result{

    display:grid;

    grid-template-columns:
        repeat(3,1fr);

    gap:8px;

    margin-top:12px;
}


.result-box{

    padding:11px 5px;

    text-align:center;

    border-radius:14px;

    background:#fff;

    border:
        1px solid #e4eaf1;
}


.result-box small{

    display:block;

    color:#7b8794;

    font-size:9px;
}


.result-box strong{

    display:block;

    margin-top:3px;

    font-size:14px;
}


.payment-result{

    color:#16a34a;
}


.due-result{

    color:#dc2626;
}


.advance-result{

    color:#2563eb;
}


/* =====================================================
INFO
===================================================== */

.info{

    margin-top:11px;

    padding:11px 13px;

    color:#64748b;

    background:#f8fafc;

    border-radius:13px;

    font-size:11px;

    line-height:1.6;
}


/* =====================================================
ERROR
===================================================== */

.error{

    margin-bottom:14px;

    padding:13px;

    color:#991b1b;

    background:#fff1f2;

    border:
        1px solid #fecdd3;

    border-radius:15px;

    font-size:12px;

    word-break:break-word;
}


/* =====================================================
SAVE
===================================================== */

.save{

    width:100%;

    min-height:57px;

    border:0;

    border-radius:17px;

    color:#fff;

    font-size:17px;

    font-weight:900;

    background:
        linear-gradient(
            145deg,
            #16a34a,
            #15803d
        );

    box-shadow:
        0 12px 25px
        rgba(22,163,74,.25);

    transition:.2s;
}


.save:hover{

    transform:
        translateY(-2px);
}


.save:active{

    transform:
        translateY(2px);
}


.save:disabled{

    opacity:.7;

    transform:none;
}


/* =====================================================
MOBILE
===================================================== */

@media(max-width:600px){

    html,
    body{
        width:100%;
        max-width:100%;
        overflow-x:hidden;
    }

    .page{

        padding:
            10px
            8px
            35px;
    }


    .main-card{

        padding:13px;

        border-radius:21px;
    }


    .header h2{

        font-size:20px;
    }


    .icon{

        width:45px;

        height:45px;

        flex-basis:45px;
    }


    .student{

        padding:11px;

        border-radius:17px;
    }


    .student img{

        width:55px;

        height:55px;

        flex-basis:55px;
    }


    .student-name{

        font-size:15px;
    }


    .student-info{

        font-size:10px;
    }


    .balance-box strong{

        font-size:17px;
    }


    .result-box strong{

        font-size:12px;
    }

}

</style>

</head>


<body>


<div class="page">


<!-- =====================================================
HEADER
===================================================== -->

<div class="header">


    <div class="icon">

        <i
            class="fa-solid
            fa-money-bill-wave">
        </i>

    </div>


    <div>

        <h2>
            Payment
        </h2>

        <small>
            इसी Student के Ledger में Payment जोड़ें
        </small>

    </div>


    <a
        href="ledger.php?id=<?php
            echo $studentId;
        ?>"
        class="back"
    >

        <i
            class="fa-solid
            fa-arrow-left">
        </i>

    </a>


</div>


<!-- =====================================================
ERROR
===================================================== -->

<?php if ($error): ?>

<div class="error">

    <i
        class="fa-solid
        fa-circle-exclamation
        me-2">
    </i>

    <?php echo h($error); ?>

</div>

<?php endif; ?>


<!-- =====================================================
MAIN CARD
===================================================== -->

<div class="main-card">


<form
    method="post"
    id="paymentForm"
>


<input
    type="hidden"
    name="student_id"
    value="<?php
        echo $studentId;
    ?>"
>


<!-- =====================================================
STUDENT
===================================================== -->

<div class="section">


    <div class="section-title">

        <span>

            <i
                class="fa-solid
                fa-user-check">
            </i>

        </span>

        Selected Student

    </div>


    <div class="student">


        <img
            src="<?php
                echo h($photo);
            ?>"
            alt="Student"
        >


        <div>


            <div class="student-name">

                <?php

                echo h(
                    $student[
                        'student_name'
                    ]
                );

                ?>

            </div>


            <div class="student-info">


                <?php

                if (
                    !empty(
                        $student[
                            'father_name'
                        ]
                    )
                ) {

                    echo
                        'Father: '
                        .
                        h(
                            $student[
                                'father_name'
                            ]
                        );
                }

                ?>


                <?php

                if (
                    !empty(
                        $student['class']
                    )
                ) {

                    echo
                        ' • Class '
                        .
                        h(
                            $student['class']
                        );
                }

                ?>


                <?php

                if (
                    !empty(
                        $student['roll_no']
                    )
                ) {

                    echo
                        ' • Roll '
                        .
                        h(
                            $student['roll_no']
                        );
                }

                ?>


                <br>


                <?php

                if (
                    !empty(
                        $student[
                            'admission_no'
                        ]
                    )
                ) {

                    echo
                        'Admission: '
                        .
                        h(
                            $student[
                                'admission_no'
                            ]
                        );
                }

                ?>


            </div>


        </div>


    </div>


</div>


<!-- =====================================================
CURRENT BALANCE
===================================================== -->

<div class="section">


    <div class="section-title">


        <span>

            <i
                class="fa-solid
                fa-wallet">
            </i>

        </span>


        Current Balance


    </div>


    <div class="balance-grid">


        <div class="balance-box">


            <small>
                Current Due
            </small>


            <strong
                class="due-value"
            >

                ₹<?php
                echo number_format(
                    $currentDue,
                    2
                );
                ?>

            </strong>


        </div>


        <div class="balance-box">


            <small>
                Advance
            </small>


            <strong
                class="advance-value"
            >

                ₹<?php
                echo number_format(
                    $currentAdvance,
                    2
                );
                ?>

            </strong>


        </div>


    </div>


</div>


<!-- =====================================================
PAYMENT
===================================================== -->

<div class="section">


    <div class="section-title">


        <span>

            <i
                class="fa-solid
                fa-indian-rupee-sign">
            </i>

        </span>


        Payment Details


    </div>


    <div class="payment-box">


        <label>

            Payment Amount *

        </label>


        <input
            type="number"
            name="payment_amount"
            id="payment_amount"
            class="form-control"
            min="0"
            step="0.01"
            inputmode="decimal"
            placeholder="₹ 0.00"
            value="<?php

                echo h(
                    $_POST[
                        'payment_amount'
                    ]
                    ?? ''
                );

            ?>"
            required
        >


        <div class="result">


            <div class="result-box">


                <small>
                    Payment
                </small>


                <strong
                    class="payment-result"
                    id="paymentResult"
                >

                    ₹0.00

                </strong>


            </div>


            <div class="result-box">


                <small>
                    New Due
                </small>


                <strong
                    class="due-result"
                    id="dueResult"
                >

                    ₹<?php

                    echo number_format(
                        $currentDue,
                        2
                    );

                    ?>

                </strong>


            </div>


            <div class="result-box">


                <small>
                    New Advance
                </small>


                <strong
                    class="advance-result"
                    id="advanceResult"
                >

                    ₹<?php

                    echo number_format(
                        $currentAdvance,
                        2
                    );

                    ?>

                </strong>


            </div>


        </div>


        <div class="info">

            <i
                class="fa-solid
                fa-circle-info
                me-1">
            </i>

            अगर Payment Due से अधिक हुआ,
            तो अतिरिक्त रकम automatically
            <b>Advance</b> में चली जाएगी।

        </div>


    </div>


</div>


<!-- =====================================================
PAYMENT MODE + PAYMENT DATE
===================================================== -->

<div class="section">

    <div class="section-title">
        <span>
            <i class="fa-solid fa-credit-card"></i>
        </span>
        Payment Details
    </div>

    <div class="payment-fields">

        <div class="field-group">

            <label for="payment_mode">
                <i class="fa-solid fa-wallet"></i>
                Payment Mode
            </label>

            <select
                name="payment_mode"
                id="payment_mode"
                class="form-select"
                required
            >

                <option value="Cash"
                    <?php echo (($_POST['payment_mode'] ?? 'Cash') === 'Cash') ? 'selected' : ''; ?>>
                    Cash
                </option>

                <option value="UPI"
                    <?php echo (($_POST['payment_mode'] ?? '') === 'UPI') ? 'selected' : ''; ?>>
                    UPI
                </option>

                <option value="Bank Transfer"
                    <?php echo (($_POST['payment_mode'] ?? '') === 'Bank Transfer') ? 'selected' : ''; ?>>
                    Bank Transfer
                </option>

                <option value="Other"
                    <?php echo (($_POST['payment_mode'] ?? '') === 'Other') ? 'selected' : ''; ?>>
                    Other
                </option>

            </select>

        </div>


        <div class="field-group">

            <label for="payment_date">
                <i class="fa-solid fa-calendar-days"></i>
                Payment Date
            </label>

            <input
                type="date"
                name="payment_date"
                id="payment_date"
                class="form-control"
                value="<?php
                    echo htmlspecialchars(
                        $_POST['payment_date'] ?? date('Y-m-d'),
                        ENT_QUOTES,
                        'UTF-8'
                    );
                ?>"
                required
            >

            <small class="field-help">
                आज की तारीख अपने-आप आएगी। जरूरत होने पर Admin calendar से तारीख बदल सकता है।
            </small>

        </div>

    </div>

</div>


<!-- =====================================================
REMARKS
===================================================== -->

<div class="section">


    <div class="section-title">


        <span>

            <i
                class="fa-regular
                fa-note-sticky">
            </i>

        </span>


        Remarks


    </div>


    <textarea
        name="remarks"
        class="form-control"
        rows="3"
        placeholder="Payment के बारे में कोई जानकारी..."
    ><?php

        echo h(
            $_POST[
                'remarks'
            ]
            ?? ''
        );

    ?></textarea>


</div>


<!-- =====================================================
SAVE
===================================================== -->

<div class="section">


    <button
        type="submit"
        class="save"
        id="saveBtn"
    >

        <i
            class="fa-solid
            fa-circle-check
            me-2">
        </i>

        Save Payment

    </button>


</div>


</form>


</div>


</div>


<script>

/* =====================================================
CURRENT VALUES
===================================================== */

const currentDue =
    <?php
    echo json_encode(
        $currentDue
    );
    ?>;

const currentAdvance =
    <?php
    echo json_encode(
        $currentAdvance
    );
    ?>;


/* =====================================================
CALCULATE PAYMENT
===================================================== */

function calculatePayment(){

    const payment =
        parseFloat(
            document.getElementById(
                "payment_amount"
            ).value
        ) || 0;


    /*
     * Due पहले कम होगा
     */

    const newDue =
        Math.max(
            0,
            currentDue
            -
            payment
        );


    /*
     * Due से ज्यादा payment
     * = Advance
     */

    const extra =
        Math.max(
            0,
            payment
            -
            currentDue
        );


    const newAdvance =
        currentAdvance
        +
        extra;


    document.getElementById(
        "paymentResult"
    ).textContent =
        "₹" +
        payment.toLocaleString(
            "en-IN",
            {
                minimumFractionDigits:2,
                maximumFractionDigits:2
            }
        );


    document.getElementById(
        "dueResult"
    ).textContent =
        "₹" +
        newDue.toLocaleString(
            "en-IN",
            {
                minimumFractionDigits:2,
                maximumFractionDigits:2
            }
        );


    document.getElementById(
        "advanceResult"
    ).textContent =
        "₹" +
        newAdvance.toLocaleString(
            "en-IN",
            {
                minimumFractionDigits:2,
                maximumFractionDigits:2
            }
        );
}


/* =====================================================
INPUT
===================================================== */

document
    .getElementById(
        "payment_amount"
    )
    .addEventListener(
        "input",
        calculatePayment
    );


calculatePayment();


/* =====================================================
DOUBLE SUBMIT PROTECTION
===================================================== */

document
    .getElementById(
        "paymentForm"
    )
    .addEventListener(
        "submit",
        function(e){

            const amount =
                parseFloat(
                    document.getElementById(
                        "payment_amount"
                    ).value
                ) || 0;


            if (amount <= 0) {

                e.preventDefault();

                alert(
                    "कृपया Payment Amount भरें।"
                );

                return;
            }


            const button =
                document.getElementById(
                    "saveBtn"
                );


            button.disabled = true;


            button.innerHTML =
                '<i class="fa-solid fa-spinner fa-spin me-2"></i>' +
                ' Saving...';

        }
    );

</script>


</body>

</html>