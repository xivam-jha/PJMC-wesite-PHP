<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");


/* =========================================================
   STUDENTS
========================================================= */

$students = $conn->query("
    SELECT
        id,
        student_name,
        admission_no,
        mobile,
        class
    FROM students
    ORDER BY student_name ASC
")->fetchAll(PDO::FETCH_ASSOC);


/* =========================================================
   AUTO FEE SETTINGS
========================================================= */

$settings = $conn->query("
    SELECT
        a.*,
        s.student_name,
        s.admission_no,
        s.mobile,
        s.class
    FROM auto_monthly_fees a

    LEFT JOIN students s
        ON s.id = a.student_id

    ORDER BY
        a.status DESC,
        a.day_of_month ASC,
        a.run_time ASC
")->fetchAll(PDO::FETCH_ASSOC);


/* =========================================================
   MESSAGES
========================================================= */

$success = $_SESSION['success'] ?? '';
$error   = $_SESSION['error'] ?? '';

unset($_SESSION['success']);
unset($_SESSION['error']);

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>Auto Monthly Fee</title>


<!-- Bootstrap -->

<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet">


<!-- Font Awesome -->

<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">


<!-- Admin CSS -->

<link
rel="stylesheet"
href="../assets/css/admin.css">


<style>

/* =========================================================
   PAGE
========================================================= */

.auto-fee-page{

    padding-bottom:40px;

}


/* =========================================================
   HERO
========================================================= */

.auto-fee-hero{

    background:
        linear-gradient(
            135deg,
            #0d6efd,
            #084298
        );

    border-radius:24px;

    padding:28px;

    color:#fff;

    margin-bottom:24px;

    box-shadow:
        0 15px 35px
        rgba(13,110,253,.20);

}


.auto-fee-hero-inner{

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:20px;

}


.auto-fee-icon{

    width:58px;

    height:58px;

    border-radius:18px;

    display:flex;

    align-items:center;

    justify-content:center;

    background:
        rgba(255,255,255,.18);

    font-size:25px;

}


.auto-fee-title{

    font-size:26px;

    font-weight:800;

    margin:0;

}


.auto-fee-subtitle{

    margin:6px 0 0;

    opacity:.88;

    font-size:14px;

}


/* =========================================================
   MAIN CARD
========================================================= */

.premium-card{

    background:#fff;

    border-radius:22px;

    border:1px solid #e9ecef;

    box-shadow:
        0 10px 30px
        rgba(0,0,0,.07);

    overflow:hidden;

    margin-bottom:24px;

}


.premium-card-header{

    padding:20px 22px;

    border-bottom:1px solid #edf0f3;

    display:flex;

    align-items:center;

    gap:12px;

}


.premium-card-header-icon{

    width:42px;

    height:42px;

    border-radius:13px;

    background:#eaf2ff;

    color:#0d6efd;

    display:flex;

    align-items:center;

    justify-content:center;

}


.premium-card-header h5{

    margin:0;

    font-weight:800;

}


.premium-card-header p{

    margin:3px 0 0;

    color:#7b8490;

    font-size:12px;

}


.premium-card-body{

    padding:24px;

}


/* =========================================================
   FORM
========================================================= */

.form-label{

    font-weight:700;

    font-size:14px;

    color:#303640;

}


.form-control,
.form-select{

    min-height:46px;

    border-radius:12px;

    border:1px solid #dfe3e8;

}


.form-control:focus,
.form-select:focus{

    border-color:#0d6efd;

    box-shadow:
        0 0 0 .2rem
        rgba(13,110,253,.10);

}


.input-group-text{

    border-radius:12px 0 0 12px;

    background:#f6f8fa;

    border-color:#dfe3e8;

    font-weight:700;

}


/* =========================================================
   STUDENT SEARCH
========================================================= */

.student-search-box{

    position:relative;

}


.student-search-box i{

    position:absolute;

    left:15px;

    top:15px;

    color:#8a939e;

}


.student-search-box input{

    padding-left:43px;

}


/* =========================================================
   INFO BOX
========================================================= */

.info-box{

    background:#f7faff;

    border:1px solid #dce9ff;

    border-radius:15px;

    padding:15px;

    color:#38516f;

    font-size:13px;

}


.info-box i{

    color:#0d6efd;

    margin-right:6px;

}


/* =========================================================
   BUTTON
========================================================= */

.btn-save{

    min-height:47px;

    padding:0 24px;

    border-radius:12px;

    font-weight:700;

}


/* =========================================================
   TABLE
========================================================= */

.table-card{

    overflow:hidden;

}


.table-responsive{

    overflow-x:auto;

}


.auto-fee-table{

    margin:0;

    min-width:900px;

}


.auto-fee-table thead th{

    background:#f7f9fc;

    color:#56606d;

    font-size:12px;

    text-transform:uppercase;

    letter-spacing:.4px;

    padding:15px;

    white-space:nowrap;

}


.auto-fee-table tbody td{

    padding:15px;

    vertical-align:middle;

    border-color:#edf0f3;

}


.student-name{

    font-weight:800;

    color:#20252b;

}


.student-meta{

    font-size:11px;

    color:#8a939e;

    margin-top:3px;

}


.amount-badge{

    font-size:14px;

    font-weight:800;

    color:#198754;

}


.schedule-badge{

    background:#eef5ff;

    color:#0d6efd;

    padding:7px 11px;

    border-radius:10px;

    font-size:12px;

    font-weight:700;

    display:inline-block;

}


.status-active{

    background:#e8f7ef;

    color:#198754;

    padding:7px 11px;

    border-radius:20px;

    font-size:12px;

    font-weight:700;

}


.status-inactive{

    background:#f1f3f5;

    color:#6c757d;

    padding:7px 11px;

    border-radius:20px;

    font-size:12px;

    font-weight:700;

}


/* =========================================================
   EMPTY
========================================================= */

.empty-box{

    text-align:center;

    padding:55px 20px;

    color:#7c8794;

}


.empty-icon{

    width:65px;

    height:65px;

    margin:0 auto 15px;

    border-radius:20px;

    background:#f1f5f9;

    display:flex;

    align-items:center;

    justify-content:center;

    font-size:25px;

    color:#8a96a3;

}


/* =========================================================
   MOBILE
========================================================= */

@media(max-width:767px){

    .auto-fee-hero{

        padding:22px;

        border-radius:20px;

    }


    .auto-fee-hero-inner{

        align-items:flex-start;

    }


    .auto-fee-title{

        font-size:21px;

    }


    .auto-fee-subtitle{

        font-size:12px;

    }


    .premium-card-body{

        padding:18px;

    }


    .auto-fee-icon{

        width:48px;

        height:48px;

        flex-shrink:0;

    }

}

</style>

</head>


<body>


<?php include("../includes/sidebar.php"); ?>


<div class="main-content">


<?php include("../includes/topbar.php"); ?>


<div class="container-fluid mt-4 auto-fee-page">


<!-- =====================================================
     HERO
===================================================== -->

<div class="auto-fee-hero">

    <div class="auto-fee-hero-inner">

        <div class="d-flex align-items-center gap-3">

            <div class="auto-fee-icon">

                <i class="fa-solid fa-calendar-days"></i>

            </div>

            <div>

                <h1 class="auto-fee-title">

                    Auto Monthly Fee

                </h1>

                <p class="auto-fee-subtitle">

                    Set a monthly fee schedule for each student.

                </p>

            </div>

        </div>

    </div>

</div>


<!-- =====================================================
     ALERTS
===================================================== -->

<?php if($success!=""){ ?>

<div class="alert alert-success alert-dismissible fade show">

    <i class="fa-solid fa-circle-check me-2"></i>

    <?php echo htmlspecialchars($success); ?>

    <button
        type="button"
        class="btn-close"
        data-bs-dismiss="alert">
    </button>

</div>

<?php } ?>


<?php if($error!=""){ ?>

<div class="alert alert-danger alert-dismissible fade show">

    <i class="fa-solid fa-circle-exclamation me-2"></i>

    <?php echo htmlspecialchars($error); ?>

    <button
        type="button"
        class="btn-close"
        data-bs-dismiss="alert">
    </button>

</div>

<?php } ?>


<!-- =====================================================
     ADD AUTO FEE
===================================================== -->

<div class="premium-card">


    <div class="premium-card-header">

        <div class="premium-card-header-icon">

            <i class="fa-solid fa-plus"></i>

        </div>

        <div>

            <h5>
                Add Monthly Fee Automation
            </h5>

            <p>
                Configure automatic monthly fee for a student.
            </p>

        </div>

    </div>


    <div class="premium-card-body">


        <form
            action="save_auto_monthly_fee.php"
            method="POST">


            <div class="row g-4">


                <!-- STUDENT -->

                <div class="col-lg-6">

                    <label class="form-label">

                        Student

                    </label>


                    <div class="student-search-box">

                        <i class="fa-solid fa-magnifying-glass"></i>


                        <input
                            type="text"
                            id="studentSearch"
                            class="form-control"
                            placeholder="Search student by name, admission no or mobile">


                    </div>


                    <select
                        name="student_id"
                        id="studentSelect"
                        class="form-select mt-2"
                        required>


                        <option value="">

                            Select Student

                        </option>


                        <?php foreach(
                            $students
                            as $student
                        ){ ?>


                        <option
                            value="<?php echo (int)$student['id']; ?>"
                            data-search="<?php echo htmlspecialchars(
                                strtolower(
                                    $student['student_name']
                                    ." "
                                    .$student['admission_no']
                                    ." "
                                    .$student['mobile']
                                    ." "
                                    .$student['class']
                                )
                            ); ?>">

                            <?php echo htmlspecialchars(
                                $student['student_name']
                            ); ?>

                            —

                            Class <?php echo htmlspecialchars(
                                $student['class']
                            ); ?>

                            —

                            <?php echo htmlspecialchars(
                                $student['admission_no']
                            ); ?>

                        </option>


                        <?php } ?>

                    </select>

                </div>


                <!-- AMOUNT -->

                <div class="col-lg-3">

                    <label class="form-label">

                        Monthly Fee

                    </label>


                    <div class="input-group">

                        <span class="input-group-text">

                            ₹

                        </span>


                        <input
                            type="number"
                            name="amount"
                            class="form-control"
                            min="1"
                            step="0.01"
                            placeholder="1000"
                            required>

                    </div>

                </div>


                <!-- DAY -->

                <div class="col-lg-3">

                    <label class="form-label">

                        Monthly Date

                    </label>


                    <select
                        name="day_of_month"
                        class="form-select"
                        required>

                        <option value="">
                            Select Date
                        </option>


                        <?php for(
                            $day=1;
                            $day<=31;
                            $day++
                        ){ ?>

                            <option
                                value="<?php echo $day; ?>">

                                <?php echo $day; ?><?php

                                if(
                                    $day==1
                                ){

                                    echo "st";

                                }
                                elseif(
                                    $day==2
                                ){

                                    echo "nd";

                                }
                                elseif(
                                    $day==3
                                ){

                                    echo "rd";

                                }
                                else{

                                    echo "th";

                                }

                                ?>

                            </option>

                        <?php } ?>

                    </select>

                </div>


                <!-- TIME -->

                <div class="col-lg-4">

                    <label class="form-label">

                        Automatic Add Time

                    </label>


                    <input
                        type="time"
                        name="run_time"
                        class="form-control"
                        value="08:00"
                        required>

                </div>


                <!-- STATUS -->

                <div class="col-lg-4">

                    <label class="form-label">

                        Status

                    </label>


                    <select
                        name="status"
                        class="form-select"
                        required>

                        <option value="Active">

                            Active — Automatic ON

                        </option>

                        <option value="Inactive">

                            Inactive — Automatic OFF

                        </option>

                    </select>

                </div>


                <!-- INFO -->

                <div class="col-lg-4">

                    <label class="form-label">

                        Schedule Preview

                    </label>


                    <div
                        class="info-box"
                        id="schedulePreview">

                        <i class="fa-solid fa-clock"></i>

                        Select date and time

                    </div>

                </div>


                <!-- BUTTON -->

                <div class="col-12">

                    <div class="d-flex justify-content-end gap-2">


                        <a
                            href="index.php"
                            class="btn btn-light btn-save">

                            <i class="fa-solid fa-arrow-left me-1"></i>

                            Back

                        </a>


                        <button
                            type="submit"
                            class="btn btn-primary btn-save">

                            <i class="fa-solid fa-calendar-plus me-1"></i>

                            Save Auto Fee

                        </button>


                    </div>

                </div>


            </div>


        </form>

    </div>

</div>


<!-- =====================================================
     EXISTING SETTINGS
===================================================== -->

<div class="premium-card table-card">


    <div class="premium-card-header">

        <div class="premium-card-header-icon">

            <i class="fa-solid fa-list-check"></i>

        </div>

        <div>

            <h5>
                Monthly Fee Automation
            </h5>

            <p>
                Manage existing automatic fee schedules.
            </p>

        </div>

    </div>


    <?php if(
        empty($settings)
    ){ ?>


        <div class="empty-box">

            <div class="empty-icon">

                <i class="fa-regular fa-calendar-xmark"></i>

            </div>

            <h5>
                No Automatic Fee Found
            </h5>

            <p class="mb-0">

                Add a student above to create
                a monthly fee schedule.

            </p>

        </div>


    <?php } else { ?>


    <div class="table-responsive">

        <table
            class="table auto-fee-table">


            <thead>

                <tr>

                    <th>
                        Student
                    </th>

                    <th>
                        Monthly Fee
                    </th>

                    <th>
                        Schedule
                    </th>

                    <th>
                        Status
                    </th>

                    <th>
                        Last Run
                    </th>

                    <th>
                        Next Run
                    </th>

                    <th class="text-end">
                        Action
                    </th>

                </tr>

            </thead>


            <tbody>


            <?php foreach(
                $settings
                as $row
            ){ ?>


            <tr>


                <!-- STUDENT -->

                <td>

                    <div class="student-name">

                        <?php echo htmlspecialchars(
                            $row['student_name']
                            ?? 'Student Deleted'
                        ); ?>

                    </div>


                    <div class="student-meta">

                        Class
                        <?php echo htmlspecialchars(
                            $row['class']
                            ?? '-'
                        ); ?>

                        &nbsp; • &nbsp;

                        <?php echo htmlspecialchars(
                            $row['admission_no']
                            ?? '-'
                        ); ?>

                    </div>

                </td>


                <!-- AMOUNT -->

                <td>

                    <span class="amount-badge">

                        ₹<?php echo number_format(
                            (float)$row['amount'],
                            2
                        ); ?>

                    </span>

                </td>


                <!-- SCHEDULE -->

                <td>

                    <span class="schedule-badge">

                        <i class="fa-regular fa-calendar me-1"></i>

                        <?php echo (int)$row['day_of_month']; ?>

                        every month

                        <br>

                        <i class="fa-regular fa-clock me-1"></i>

                        <?php echo date(
                            "h:i A",
                            strtotime(
                                $row['run_time']
                            )
                        ); ?>

                    </span>

                </td>


                <!-- STATUS -->

                <td>

                    <?php if(
                        $row['status']
                        ==
                        'Active'
                    ){ ?>

                        <span class="status-active">

                            <i class="fa-solid fa-circle-check me-1"></i>

                            Active

                        </span>

                    <?php } else { ?>

                        <span class="status-inactive">

                            <i class="fa-solid fa-circle-pause me-1"></i>

                            Inactive

                        </span>

                    <?php } ?>

                </td>


                <!-- LAST RUN -->

                <td>

                    <?php

                    if(
                        !empty(
                            $row['last_run_at']
                        )
                    ){

                        echo date(
                            "d M Y, h:i A",
                            strtotime(
                                $row['last_run_at']
                            )
                        );

                    } else {

                        echo '<span class="text-muted">
                                Never
                              </span>';

                    }

                    ?>

                </td>


                <!-- NEXT RUN -->

                <td>

                    <?php

                    if(
                        !empty(
                            $row['next_run_date']
                        )
                    ){

                        echo date(
                            "d M Y",
                            strtotime(
                                $row['next_run_date']
                            )
                        );

                    } else {

                        echo '<span class="text-muted">
                                Not calculated
                              </span>';

                    }

                    ?>

                </td>


                <!-- ACTION -->

                <td class="text-end">

                    <a
                        href="view_auto_fee.php?id=<?php echo (int)$row['id']; ?>"
                        class="btn btn-info btn-sm text-white"
                        title="View Fee History">

                        <i class="fa-solid fa-eye"></i>

                    </a>


                    <a
                        href="edit_auto_monthly_fee.php?id=<?php echo (int)$row['id']; ?>"
                        class="btn btn-warning btn-sm"
                        title="Edit Auto Fee">

                        <i class="fa-solid fa-pen"></i>

                    </a>


                    <a
                        href="delete_auto_monthly_fee.php?id=<?php echo (int)$row['id']; ?>"
                        class="btn btn-danger btn-sm"
                        title="Delete Auto Fee"
                        onclick="return confirm('Delete this automatic fee setting?');">

                        <i class="fa-solid fa-trash"></i>

                    </a>

                </td>


            </tr>


            <?php } ?>


            </tbody>

        </table>

    </div>


    <?php } ?>


</div>


</div>

</div>


<script>

/* =========================================================
   STUDENT SEARCH
========================================================= */

const studentSearch =
    document.getElementById(
        "studentSearch"
    );

const studentSelect =
    document.getElementById(
        "studentSelect"
    );


studentSearch.addEventListener(
    "input",
    function(){

        const search =
            this.value
                .toLowerCase()
                .trim();


        const options =
            studentSelect.querySelectorAll(
                "option"
            );


        options.forEach(
            function(option){

                if(
                    option.value === ""
                ){

                    return;

                }


                const text =
                    option.dataset.search
                    || "";


                option.hidden =
                    search !== ""
                    &&
                    !text.includes(
                        search
                    );

            }
        );


        /*
         * Search करने पर पहले matching
         * student को select नहीं करेंगे।
         * Admin खुद student चुनेगा।
         */

    }
);


/* =========================================================
   DATE + TIME PREVIEW
========================================================= */

const daySelect =
    document.querySelector(
        'select[name="day_of_month"]'
    );


const timeInput =
    document.querySelector(
        'input[name="run_time"]'
    );


const preview =
    document.getElementById(
        "schedulePreview"
    );


function updateSchedulePreview(){

    const day =
        daySelect.value;

    const time =
        timeInput.value;


    if(
        !day ||
        !time
    ){

        preview.innerHTML =

            '<i class="fa-solid fa-clock"></i> ' +
            'Select date and time';

        return;

    }


    let parts =
        time.split(":");


    let hour =
        parseInt(
            parts[0]
        );


    const minute =
        parts[1];


    const ampm =
        hour >= 12
        ? "PM"
        : "AM";


    hour =
        hour % 12
        || 12;


    preview.innerHTML =

        '<i class="fa-solid fa-circle-check"></i> ' +

        'Every month on ' +

        '<strong>' +
        day +
        '</strong>' +

        ' at ' +

        '<strong>' +
        hour +
        ':' +
        minute +
        ' ' +
        ampm +
        '</strong>';

}


daySelect.addEventListener(
    "change",
    updateSchedulePreview
);


timeInput.addEventListener(
    "change",
    updateSchedulePreview
);

</script>


<script
src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>


</body>

</html>