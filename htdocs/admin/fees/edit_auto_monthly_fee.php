<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

date_default_timezone_set('Asia/Kolkata');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


/* =========================================================
   ADMIN LOGIN CHECK
========================================================= */

if (!isset($_SESSION['admin_id'])) {

    header("Location:../login.php");
    exit;

}


require_once("../../config.php");


/* =========================================================
   AUTO FEE ID
========================================================= */

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);


if ($id <= 0) {

    $_SESSION['error'] =
        "Invalid Auto Fee ID.";

    header("Location:auto_monthly_fee.php");
    exit;

}


/* =========================================================
   UPDATE AUTO FEE
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $amount = trim(
        $_POST['amount'] ?? ''
    );

    $dayOfMonth = (int)(
        $_POST['day_of_month'] ?? 0
    );

    $runTime = trim(
        $_POST['run_time'] ?? ''
    );

    $status = trim(
        $_POST['status'] ?? 'Active'
    );


    /* =====================================================
       VALIDATION
    ===================================================== */

    if (
        $amount === ''
        ||
        !is_numeric($amount)
        ||
        (float)$amount <= 0
    ) {

        $_SESSION['error'] =
            "Please enter a valid fee amount.";

        header(
            "Location:edit_auto_monthly_fee.php?id="
            . $id
        );

        exit;

    }


    if (
        $dayOfMonth < 1
        ||
        $dayOfMonth > 31
    ) {

        $_SESSION['error'] =
            "Date must be between 1 and 31.";

        header(
            "Location:edit_auto_monthly_fee.php?id="
            . $id
        );

        exit;

    }


    if (
        !preg_match(
            '/^(?:[01]\d|2[0-3]):[0-5]\d$/',
            $runTime
        )
    ) {

        $_SESSION['error'] =
            "Please select a valid time.";

        header(
            "Location:edit_auto_monthly_fee.php?id="
            . $id
        );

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


    /* =====================================================
       CHECK AUTO FEE EXISTS
    ===================================================== */

    $check = $conn->prepare("

        SELECT
            id,
            student_id

        FROM auto_monthly_fees

        WHERE id = ?

        LIMIT 1

    ");

    $check->execute([
        $id
    ]);

    $existing =
        $check->fetch(
            PDO::FETCH_ASSOC
        );


    if (!$existing) {

        $_SESSION['error'] =
            "Auto Fee setting not found.";

        header(
            "Location:auto_monthly_fee.php"
        );

        exit;

    }


    /* =====================================================
       UPDATE
    ===================================================== */

    try {

        $update = $conn->prepare("

            UPDATE auto_monthly_fees

            SET

                amount = ?,

                day_of_month = ?,

                run_time = ?,

                status = ?,

                updated_at = NOW()

            WHERE id = ?

        ");


        $update->execute([

            number_format(
                (float)$amount,
                2,
                '.',
                ''
            ),

            $dayOfMonth,

            $runTime . ':00',

            $status,

            $id

        ]);


        /*
         * Next Run Date भी update करें।
         */

        $today = new DateTime(
            'now',
            new DateTimeZone(
                'Asia/Kolkata'
            )
        );


        $currentYear =
            (int)$today->format('Y');

        $currentMonth =
            (int)$today->format('m');

        $currentDay =
            (int)$today->format('d');


        /*
         * इस महीने की scheduled date
         */

        $daysInCurrentMonth =
            cal_days_in_month(
                CAL_GREGORIAN,
                $currentMonth,
                $currentYear
            );


        $safeDay = min(
            $dayOfMonth,
            $daysInCurrentMonth
        );


        $currentScheduleDate =
            sprintf(
                '%04d-%02d-%02d',
                $currentYear,
                $currentMonth,
                $safeDay
            );


        /*
         * अगर इस महीने की तारीख निकल चुकी है
         * तो Next Run अगले महीने होगी।
         */

        if (
            $currentDay > $safeDay
        ) {

            $nextMonth =
                $currentMonth + 1;

            $nextYear =
                $currentYear;


            if (
                $nextMonth > 12
            ) {

                $nextMonth = 1;

                $nextYear++;

            }


            $daysInNextMonth =
                cal_days_in_month(
                    CAL_GREGORIAN,
                    $nextMonth,
                    $nextYear
                );


            $nextDay = min(
                $dayOfMonth,
                $daysInNextMonth
            );


            $nextRunDate =
                sprintf(
                    '%04d-%02d-%02d',
                    $nextYear,
                    $nextMonth,
                    $nextDay
                );

        }
        else {

            $nextRunDate =
                $currentScheduleDate;

        }


        /*
         * Inactive होने पर next_run_date null
         */

        if (
            $status === 'Inactive'
        ) {

            $nextRunDate = null;

        }


        $updateNext = $conn->prepare("

            UPDATE auto_monthly_fees

            SET

                next_run_date = ?

            WHERE id = ?

        ");


        $updateNext->execute([

            $nextRunDate,

            $id

        ]);


        $_SESSION['success'] =
            "Auto Fee updated successfully.";


        header(
            "Location:auto_monthly_fee.php"
        );

        exit;

    }
    catch (PDOException $e) {

        $_SESSION['error'] =
            "Database Error: "
            .
            $e->getMessage();


        header(
            "Location:edit_auto_monthly_fee.php?id="
            . $id
        );

        exit;

    }

}


/* =========================================================
   GET CURRENT AUTO FEE
========================================================= */

$stmt = $conn->prepare("

    SELECT

        a.*,

        s.student_name,

        s.admission_no,

        s.class,

        s.mobile

    FROM auto_monthly_fees a

    LEFT JOIN students s

        ON s.id = a.student_id

    WHERE a.id = ?

    LIMIT 1

");

$stmt->execute([
    $id
]);


$autoFee =
    $stmt->fetch(
        PDO::FETCH_ASSOC
    );


if (!$autoFee) {

    $_SESSION['error'] =
        "Auto Fee setting not found.";

    header(
        "Location:auto_monthly_fee.php"
    );

    exit;

}


/* =========================================================
   FORM VALUES
========================================================= */

$amount =
    $autoFee['amount'];

$dayOfMonth =
    (int)$autoFee['day_of_month'];

$runTime =
    substr(
        $autoFee['run_time'],
        0,
        5
    );

$status =
    $autoFee['status'];


/* =========================================================
   SESSION MESSAGE
========================================================= */

$success =
    $_SESSION['success']
    ??
    '';

$error =
    $_SESSION['error']
    ??
    '';


unset(
    $_SESSION['success'],
    $_SESSION['error']
);

?>

<!DOCTYPE html>

<html lang="hi">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>
Edit Auto Fee
</title>


<!-- Bootstrap -->

<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>


<!-- Font Awesome -->

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>


<style>

/* =========================================================
   PAGE
========================================================= */

body{

    background:#f4f7fb;

}


.auto-fee-page{

    padding:
        25px
        0
        40px;

}


/* =========================================================
   MAIN CARD
========================================================= */

.edit-card{

    max-width:850px;

    margin:0 auto;

    background:#fff;

    border-radius:22px;

    box-shadow:
        0 10px 35px
        rgba(0,0,0,.07);

    overflow:hidden;

}


/* =========================================================
   HEADER
========================================================= */

.edit-header{

    background:
        linear-gradient(
            135deg,
            #0d6efd,
            #084298
        );

    color:#fff;

    padding:25px;

}


.edit-header h3{

    margin:0;

    font-weight:800;

}


.edit-header p{

    margin:
        7px
        0
        0;

    opacity:.88;

}


/* =========================================================
   STUDENT INFO
========================================================= */

.student-box{

    background:#f7f9fc;

    border:
        1px solid
        #e9ecef;

    border-radius:16px;

    padding:18px;

    margin-bottom:25px;

}


.student-icon{

    width:50px;

    height:50px;

    border-radius:14px;

    display:flex;

    align-items:center;

    justify-content:center;

    background:#e8f1ff;

    color:#0d6efd;

    font-size:21px;

}


.student-name{

    font-size:18px;

    font-weight:800;

}


.student-meta{

    color:#6c757d;

    font-size:13px;

    margin-top:3px;

}


/* =========================================================
   FORM
========================================================= */

.form-section{

    padding:25px;

}


.form-label{

    font-weight:700;

    color:#343a40;

}


.form-control,
.form-select{

    min-height:50px;

    border-radius:12px;

}


.form-control:focus,
.form-select:focus{

    border-color:#0d6efd;

    box-shadow:
        0 0 0 .2rem
        rgba(
            13,
            110,
            253,
            .12
        );

}


/* =========================================================
   INPUT ICON
========================================================= */

.input-group-text{

    background:#f8f9fa;

    border-radius:
        12px
        0
        0
        12px;

    min-width:50px;

    justify-content:center;

}


/* =========================================================
   INFO
========================================================= */

.info-box{

    background:#eef6ff;

    border:
        1px solid
        #cfe2ff;

    color:#084298;

    border-radius:14px;

    padding:15px;

    font-size:14px;

    margin-top:5px;

}


/* =========================================================
   BUTTONS
========================================================= */

.btn{

    min-height:48px;

    border-radius:12px;

    font-weight:700;

    padding:
        10px
        18px;

}


.btn-save{

    background:#198754;

    color:#fff;

    border:none;

}


.btn-save:hover{

    background:#157347;

    color:#fff;

}


.btn-back{

    background:#f1f3f5;

    color:#343a40;

    border:none;

}


/* =========================================================
   MOBILE
========================================================= */

@media(max-width:767px){

    .auto-fee-page{

        padding:
            15px
            0
            30px;

    }


    .edit-card{

        border-radius:16px;

    }


    .edit-header{

        padding:20px;

    }


    .edit-header h3{

        font-size:21px;

    }


    .form-section{

        padding:18px;

    }


    .student-box{

        padding:15px;

    }


    .student-name{

        font-size:16px;

    }


    .student-meta{

        line-height:1.7;

    }


    .action-buttons{

        display:flex;

        flex-direction:column-reverse;

        gap:10px;

    }


    .action-buttons .btn{

        width:100%;

    }

}

</style>

</head>


<body>


<?php

/*
 * Existing Admin Sidebar
 */

include("../includes/sidebar.php");

?>


<div class="main-content">


<?php

/*
 * Existing Admin Topbar
 */

include("../includes/topbar.php");

?>


<div class="container-fluid auto-fee-page">


<div class="edit-card">


<!-- =====================================================
     HEADER
===================================================== -->

<div class="edit-header">

    <div
        class="d-flex
               align-items-center
               justify-content-between
               gap-3"
    >

        <div>

            <h3>

                <i
                    class="fa-solid
                           fa-pen-to-square
                           me-2"
                ></i>

                Edit Auto Fee

            </h3>

            <p>

                Automatic monthly fee की setting बदलें

            </p>

        </div>


        <div>

            <span
                class="badge
                       rounded-pill
                       bg-light
                       text-primary
                       px-3
                       py-2"
            >

                ID #<?php
                echo $id;
                ?>

            </span>

        </div>

    </div>

</div>


<!-- =====================================================
     FORM
===================================================== -->

<div class="form-section">


<?php if($success !== ''){ ?>

    <div
        class="alert
               alert-success
               alert-dismissible
               fade show"
    >

        <i
            class="fa-solid
                   fa-circle-check
                   me-2"
        ></i>

        <?php
        echo htmlspecialchars(
            $success
        );
        ?>


        <button
            type="button"
            class="btn-close"
            data-bs-dismiss="alert"
        ></button>

    </div>

<?php } ?>


<?php if($error !== ''){ ?>

    <div
        class="alert
               alert-danger
               alert-dismissible
               fade show"
    >

        <i
            class="fa-solid
                   fa-circle-exclamation
                   me-2"
        ></i>

        <?php
        echo htmlspecialchars(
            $error
        );
        ?>


        <button
            type="button"
            class="btn-close"
            data-bs-dismiss="alert"
        ></button>

    </div>

<?php } ?>


<!-- =====================================================
     STUDENT
===================================================== -->

<div class="student-box">


    <div class="d-flex align-items-center gap-3">


        <div class="student-icon">

            <i
                class="fa-solid
                       fa-user-graduate"
            ></i>

        </div>


        <div>

            <div class="student-name">

                <?php

                echo htmlspecialchars(

                    $autoFee[
                        'student_name'
                    ]
                    ??
                    'Student Deleted'

                );

                ?>

            </div>


            <div class="student-meta">

                Class:
                <strong>

                    <?php

                    echo htmlspecialchars(

                        $autoFee[
                            'class'
                        ]
                        ??
                        '-'

                    );

                    ?>

                </strong>

                &nbsp; | &nbsp;

                Admission No:
                <strong>

                    <?php

                    echo htmlspecialchars(

                        $autoFee[
                            'admission_no'
                        ]
                        ??
                        '-'

                    );

                    ?>

                </strong>

                <?php

                if(
                    !empty(
                        $autoFee[
                            'mobile'
                        ]
                    )
                ){

                ?>

                    &nbsp; | &nbsp;

                    Mobile:
                    <strong>

                        <?php

                        echo htmlspecialchars(

                            $autoFee[
                                'mobile'
                            ]

                        );

                        ?>

                    </strong>

                <?php } ?>

            </div>

        </div>

    </div>

</div>


<form
    method="POST"
    action="edit_auto_monthly_fee.php?id=<?php echo $id; ?>"
>


<input
    type="hidden"
    name="id"
    value="<?php echo $id; ?>"
>


<!-- =====================================================
     MONTHLY FEE
===================================================== -->

<div class="mb-4">

    <label class="form-label">

        <i
            class="fa-solid
                   fa-indian-rupee-sign
                   text-success
                   me-1"
        ></i>

        Monthly Fee Amount

    </label>


    <div class="input-group">

        <span class="input-group-text">

            ₹

        </span>


        <input
            type="number"
            name="amount"
            class="form-control"
            value="<?php
                echo htmlspecialchars(
                    $amount
                );
            ?>"
            min="1"
            step="0.01"
            required
        >

    </div>


    <div class="form-text">

        हर महीने student के ledger में यही amount automatic add होगा।

    </div>

</div>


<!-- =====================================================
     DATE
===================================================== -->

<div class="mb-4">

    <label class="form-label">

        <i
            class="fa-solid
                   fa-calendar-days
                   text-primary
                   me-1"
        ></i>

        हर महीने किस तारीख को Fee लगे?

    </label>


    <select
        name="day_of_month"
        class="form-select"
        required
    >

        <option value="">
            Select Date
        </option>


        <?php

        for(
            $day = 1;
            $day <= 31;
            $day++
        ){

            ?>

            <option
                value="<?php echo $day; ?>"
                <?php

                echo
                (
                    $day === $dayOfMonth
                    ?
                    'selected'
                    :
                    ''
                );

                ?>
            >

                <?php
                echo $day;
                ?>

                तारीख

            </option>

            <?php

        }

        ?>

    </select>


    <div class="form-text">

        उदाहरण: 16 चुनने पर हर महीने 16 तारीख को fee due होगी।

    </div>

</div>


<!-- =====================================================
     TIME
===================================================== -->

<div class="mb-4">

    <label class="form-label">

        <i
            class="fa-solid
                   fa-clock
                   text-warning
                   me-1"
        ></i>

        Automatic Fee Time

    </label>


    <input
        type="time"
        name="run_time"
        class="form-control"
        value="<?php
            echo htmlspecialchars(
                $runTime
            );
        ?>"
        required
    >


    <div class="form-text">

        इसी समय के बाद Auto Fee processor fee को due मानेगा।

    </div>

</div>


<!-- =====================================================
     STATUS
===================================================== -->

<div class="mb-4">

    <label class="form-label">

        <i
            class="fa-solid
                   fa-toggle-on
                   text-success
                   me-1"
        ></i>

        Status

    </label>


    <select
        name="status"
        class="form-select"
        required
    >

        <option
            value="Active"
            <?php

            echo
            (
                $status === 'Active'
                ?
                'selected'
                :
                ''
            );

            ?>
        >

            🟢 Active

        </option>


        <option
            value="Inactive"
            <?php

            echo
            (
                $status === 'Inactive'
                ?
                'selected'
                :
                ''
            );

            ?>
        >

            ⚪ Inactive

        </option>

    </select>


    <div class="form-text">

        Inactive करने पर इस student की automatic fee processing रुक जाएगी।

    </div>

</div>


<!-- =====================================================
     INFO
===================================================== -->

<div class="info-box mb-4">

    <div class="d-flex gap-2">

        <i
            class="fa-solid
                   fa-circle-info
                   mt-1"
        ></i>

        <div>

            <strong>
                ध्यान दें:
            </strong>

            Student और Auto Fee का ID नहीं बदलेगा।

            केवल amount, date, time और status update होंगे।

            पहले से ledger में जुड़ी हुई fees पर इसका कोई असर नहीं पड़ेगा।

        </div>

    </div>

</div>


<!-- =====================================================
     BUTTONS
===================================================== -->

<div class="action-buttons d-flex justify-content-between gap-3">


    <a
        href="auto_monthly_fee.php"
        class="btn btn-back"
    >

        <i
            class="fa-solid
                   fa-arrow-left
                   me-1"
        ></i>

        Cancel

    </a>


    <button
        type="submit"
        class="btn btn-save"
    >

        <i
            class="fa-solid
                   fa-floppy-disk
                   me-1"
        ></i>

        Save Changes

    </button>


</div>


</form>


</div>

</div>

</div>

</div>


<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>


</body>

</html>