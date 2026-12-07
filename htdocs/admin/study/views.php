<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");


/* =====================================================
   MANUAL CLEAR HISTORY
===================================================== */

if (isset($_POST['clear_history'])) {

    $clearStmt = $conn->prepare("
        DELETE FROM study_material_views
    ");

    if ($clearStmt->execute()) {

        $_SESSION['success'] =
            "Study Material View History successfully cleared.";

    } else {

        $_SESSION['error'] =
            "View History clear नहीं हो सकी.";

    }

    header("Location:views.php");
    exit;
}


/* =====================================================
   AUTO DELETE OLD VIEW RECORDS
   5 DAYS SE OLDER RECORDS DELETE
===================================================== */

$cleanup = $conn->prepare("
    DELETE FROM study_material_views
    WHERE viewed_at < DATE_SUB(NOW(), INTERVAL 5 DAY)
");

$cleanup->execute();


/* =====================================================
   TOTAL VIEWS
===================================================== */

$totalViews = $conn->query("
    SELECT COUNT(*)
    FROM study_material_views
")->fetchColumn();


/* =====================================================
   TODAY VIEWS
===================================================== */

$todayViews = $conn->query("
    SELECT COUNT(*)
    FROM study_material_views
    WHERE DATE(viewed_at) = CURDATE()
")->fetchColumn();


/* =====================================================
   UNIQUE STUDENTS
===================================================== */

$uniqueStudents = $conn->query("
    SELECT COUNT(DISTINCT student_id)
    FROM study_material_views
    WHERE student_id IS NOT NULL
")->fetchColumn();


/* =====================================================
   LOAD VIEW REPORT
===================================================== */

$stmt = $conn->query("

SELECT

    v.id,
    v.viewed_at,
    v.ip_address,

    s.student_name,
    s.class,

    m.title,
    m.subject,
    m.folder_name

FROM study_material_views v

LEFT JOIN students s
    ON s.id = v.student_id

LEFT JOIN study_material m
    ON m.id = v.material_id

ORDER BY v.viewed_at DESC

");

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
name="viewport"
content="width=device-width, initial-scale=1.0">

<meta
name="theme-color"
content="#2563eb">

<title>
Study Material Views
</title>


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

/* =====================================================
   PAGE
===================================================== */

body{

    background:
    radial-gradient(
        circle at top right,
        rgba(37,99,235,.10),
        transparent 35%
    ),
    linear-gradient(
        135deg,
        #eef3fb,
        #f8fafc
    );

}


/* =====================================================
   MAIN REPORT CARD
===================================================== */

.report-card{

    border:none;

    border-radius:22px;

    overflow:hidden;

    background:#fff;

    box-shadow:
    0 15px 40px
    rgba(15,23,42,.10),

    0 4px 10px
    rgba(15,23,42,.05);

}


/* =====================================================
   HEADER
===================================================== */

.report-header{

    background:
    linear-gradient(
        135deg,
        #1d4ed8,
        #2563eb,
        #4f46e5
    );

    color:#fff;

    padding:20px 24px;

    position:relative;

    overflow:hidden;

}


/* Header decorative circle */

.report-header::before{

    content:"";

    position:absolute;

    width:180px;

    height:180px;

    border-radius:50%;

    right:-60px;

    top:-100px;

    background:
    rgba(255,255,255,.10);

}


.report-header::after{

    content:"";

    position:absolute;

    width:100px;

    height:100px;

    border-radius:50%;

    right:90px;

    bottom:-65px;

    background:
    rgba(255,255,255,.06);

}


.report-header-inner{

    position:relative;

    z-index:5;

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:15px;

}


.report-title{

    display:flex;

    align-items:center;

    gap:13px;

}


.report-icon{

    width:52px;

    height:52px;

    flex:0 0 52px;

    border-radius:16px;

    display:flex;

    align-items:center;

    justify-content:center;

    font-size:23px;

    background:
    rgba(255,255,255,.15);

    border:
    1px solid rgba(255,255,255,.15);

    box-shadow:

    inset
    0 1px 0
    rgba(255,255,255,.25),

    0 8px 20px
    rgba(0,0,0,.12);

}


.report-title h4{

    margin:0;

    font-size:20px;

    font-weight:800;

}


.report-title small{

    display:block;

    margin-top:4px;

    font-size:11px;

    color:
    rgba(255,255,255,.78);

}


/* =====================================================
   HEADER ACTIONS
===================================================== */

.report-actions{

    display:flex;

    align-items:center;

    gap:10px;

    position:relative;

    z-index:10;

}


.total-badge{

    display:flex;

    align-items:center;

    gap:7px;

    padding:10px 13px;

    border-radius:12px;

    background:#fff;

    color:#172033;

    font-size:12px;

    font-weight:800;

    white-space:nowrap;

    box-shadow:
    0 8px 18px
    rgba(0,0,0,.15);

}


/* =====================================================
   CLEAR HISTORY BUTTON
===================================================== */

.clear-history-btn{

    border:none;

    min-height:42px;

    padding:0 15px;

    display:flex;

    align-items:center;

    justify-content:center;

    gap:7px;

    border-radius:12px;

    color:#fff;

    background:
    linear-gradient(
        135deg,
        #ef4444,
        #b91c1c
    );

    font-size:12px;

    font-weight:800;

    cursor:pointer;

    box-shadow:

    0 8px 18px
    rgba(185,28,28,.35),

    inset
    0 1px 0
    rgba(255,255,255,.25);

    transition:
    transform .2s ease,
    box-shadow .2s ease;

}


.clear-history-btn:hover{

    transform:
    translateY(-2px);

    box-shadow:

    0 12px 25px
    rgba(185,28,28,.45),

    inset
    0 1px 0
    rgba(255,255,255,.30);

}


/* =====================================================
   SUCCESS / ERROR
===================================================== */

.message-box{

    margin:15px 20px 0;

    padding:12px 15px;

    border-radius:12px;

    font-size:13px;

    font-weight:600;

}


.message-success{

    color:#166534;

    background:#dcfce7;

    border:1px solid #bbf7d0;

}


.message-error{

    color:#991b1b;

    background:#fee2e2;

    border:1px solid #fecaca;

}


/* =====================================================
   STATS
===================================================== */

.stats-row{

    margin-top:20px;

}


.stat-card{

    background:#fff;

    border-radius:17px;

    padding:18px;

    height:100%;

    border:
    1px solid #edf1f7;

    box-shadow:

    0 7px 20px
    rgba(15,23,42,.07),

    inset
    0 1px 0
    #fff;

    transition:
    transform .2s ease,
    box-shadow .2s ease;

}


.stat-card:hover{

    transform:
    translateY(-4px);

    box-shadow:

    0 14px 28px
    rgba(15,23,42,.11);

}


.stat-icon{

    width:45px;

    height:45px;

    border-radius:13px;

    display:flex;

    align-items:center;

    justify-content:center;

    font-size:18px;

    margin-bottom:10px;

}


.stat-total .stat-icon{

    background:#e8f0ff;

    color:#2563eb;

}


.stat-today .stat-icon{

    background:#e8fff3;

    color:#16a34a;

}


.stat-students .stat-icon{

    background:#fff4df;

    color:#d97706;

}


.stat-card h3{

    margin:0;

    font-size:25px;

    font-weight:800;

    color:#172033;

}


.stat-card p{

    margin:4px 0 0;

    color:#718096;

    font-size:13px;

}


/* =====================================================
   TOOLBAR
===================================================== */

.toolbar{

    padding:20px;

    border-bottom:
    1px solid #edf1f7;

    background:#fff;

}


.search-wrapper{

    position:relative;

}


.search-wrapper i{

    position:absolute;

    left:15px;

    top:50%;

    transform:
    translateY(-50%);

    color:#64748b;

}


#searchBox{

    padding-left:43px;

    height:46px;

    border-radius:12px;

    border:
    1px solid #dbe3ef;

}


#searchBox:focus{

    border-color:#2563eb;

    box-shadow:
    0 0 0 3px
    rgba(37,99,235,.10);

}


/* =====================================================
   CLEANUP INFO
===================================================== */

.cleanup-info{

    display:flex;

    align-items:center;

    gap:8px;

    margin-top:12px;

    color:#64748b;

    font-size:12px;

}


.cleanup-info i{

    color:#f59e0b;

}


/* =====================================================
   TABLE
===================================================== */

.table-wrapper{

    background:#fff;

    padding:
    0 20px 20px;

}


#viewTable{

    margin:0;

}


#viewTable thead th{

    background:#172033;

    color:#fff;

    border:none;

    padding:14px 12px;

    font-size:13px;

    white-space:nowrap;

}


#viewTable tbody td{

    padding:13px 12px;

    vertical-align:middle;

    font-size:13px;

    color:#334155;

}


#viewTable tbody tr{

    transition:.2s;

}


#viewTable tbody tr:hover{

    background:#f7faff;

}


/* =====================================================
   STUDENT
===================================================== */

.student-cell{

    display:flex;

    align-items:center;

    gap:9px;

    font-weight:600;

    color:#172033;

}


.student-icon{

    width:32px;

    height:32px;

    border-radius:9px;

    background:#e8f0ff;

    color:#2563eb;

    display:flex;

    align-items:center;

    justify-content:center;

}


/* =====================================================
   CLASS
===================================================== */

.class-badge{

    display:inline-flex;

    padding:6px 10px;

    border-radius:8px;

    background:#ecfdf5;

    color:#047857;

    font-weight:600;

    font-size:12px;

}


/* =====================================================
   SUBJECT
===================================================== */

.subject-badge{

    display:inline-flex;

    padding:6px 10px;

    border-radius:8px;

    background:#eef2ff;

    color:#4338ca;

    font-weight:600;

    font-size:12px;

}


/* =====================================================
   MATERIAL
===================================================== */

.material-title{

    font-weight:600;

    color:#172033;

}


.folder-name{

    color:#94a3b8;

    font-size:11px;

    margin-top:3px;

}


/* =====================================================
   DATE
===================================================== */

.date-cell{

    white-space:nowrap;

}


.date-cell .date{

    font-weight:600;

    color:#334155;

}


.date-cell .time{

    font-size:11px;

    color:#94a3b8;

    margin-top:2px;

}


/* =====================================================
   IP
===================================================== */

.ip-badge{

    font-family:monospace;

    background:#f1f5f9;

    color:#475569;

    padding:6px 9px;

    border-radius:7px;

    font-size:11px;

}


/* =====================================================
   EMPTY
===================================================== */

.empty-state{

    text-align:center;

    padding:60px 20px;

}


.empty-icon{

    width:70px;

    height:70px;

    margin:
    0 auto 15px;

    border-radius:50%;

    background:#eef4ff;

    color:#2563eb;

    display:flex;

    align-items:center;

    justify-content:center;

    font-size:28px;

}


.empty-state h5{

    color:#334155;

    font-weight:700;

}


.empty-state p{

    color:#94a3b8;

    font-size:13px;

}


/* =====================================================
   3D POPUP OVERLAY
===================================================== */

.clear-popup-overlay{

    position:fixed;

    inset:0;

    z-index:99999;

    display:flex;

    align-items:center;

    justify-content:center;

    padding:20px;

    background:
    rgba(15,23,42,.70);

    backdrop-filter:
    blur(9px);

    opacity:0;

    visibility:hidden;

    transition:
    opacity .25s ease,
    visibility .25s ease;

}


.clear-popup-overlay.show{

    opacity:1;

    visibility:visible;

}


/* =====================================================
   3D POPUP
===================================================== */

.clear-popup{

    width:100%;

    max-width:430px;

    position:relative;

    padding:
    32px 28px 27px;

    border-radius:28px;

    text-align:center;

    background:
    linear-gradient(
        145deg,
        #ffffff,
        #f8fafc
    );

    border:
    1px solid
    rgba(255,255,255,.95);

    box-shadow:

    0 40px 90px
    rgba(15,23,42,.40),

    0 15px 35px
    rgba(15,23,42,.18),

    inset
    0 1px 0
    #fff;

    transform:
    translateY(35px)
    scale(.88)
    rotateX(10deg);

    transition:
    transform .35s
    cubic-bezier(.2,.8,.2,1);

}


.clear-popup-overlay.show
.clear-popup{

    transform:
    translateY(0)
    scale(1)
    rotateX(0);

}


/* =====================================================
   POPUP CLOSE
===================================================== */

.popup-close{

    position:absolute;

    top:14px;

    right:14px;

    width:35px;

    height:35px;

    border:none;

    border-radius:11px;

    display:flex;

    align-items:center;

    justify-content:center;

    background:#f1f5f9;

    color:#64748b;

    cursor:pointer;

    transition:.2s;

}


.popup-close:hover{

    background:#e2e8f0;

    color:#0f172a;

    transform:
    rotate(90deg);

}


/* =====================================================
   POPUP ICON OUTER
===================================================== */

.popup-icon-wrap{

    width:100px;

    height:100px;

    margin:
    0 auto 20px;

    border-radius:30px;

    display:flex;

    align-items:center;

    justify-content:center;

    background:
    linear-gradient(
        145deg,
        #fee2e2,
        #fecaca
    );

    box-shadow:

    0 16px 32px
    rgba(239,68,68,.20),

    inset
    0 2px 4px
    rgba(255,255,255,.85),

    inset
    0 -6px 12px
    rgba(185,28,28,.08);

    animation:
    popupIconFloat
    2.5s ease-in-out infinite;

}


@keyframes popupIconFloat{

    0%,
    100%{

        transform:
        translateY(0)
        rotate(0deg);

    }

    50%{

        transform:
        translateY(-5px)
        rotate(-2deg);

    }

}


/* =====================================================
   POPUP ICON
===================================================== */

.popup-icon{

    width:65px;

    height:65px;

    border-radius:21px;

    display:flex;

    align-items:center;

    justify-content:center;

    font-size:28px;

    color:#fff;

    background:
    linear-gradient(
        145deg,
        #ef4444,
        #b91c1c
    );

    box-shadow:

    0 13px 25px
    rgba(185,28,28,.35),

    inset
    0 2px 4px
    rgba(255,255,255,.30);

}


/* =====================================================
   POPUP TEXT
===================================================== */

.clear-popup h3{

    margin:0;

    color:#111827;

    font-size:23px;

    font-weight:800;

}


.clear-popup > p{

    margin:
    10px auto 18px;

    max-width:350px;

    color:#64748b;

    font-size:13px;

    line-height:1.65;

}


/* =====================================================
   WARNING
===================================================== */

.warning-box{

    display:flex;

    align-items:center;

    justify-content:center;

    gap:8px;

    padding:11px;

    margin-bottom:22px;

    border-radius:13px;

    background:#fff7ed;

    border:
    1px solid #fed7aa;

    color:#c2410c;

    font-size:11px;

    font-weight:700;

}


.warning-box i{

    font-size:14px;

}


/* =====================================================
   POPUP BUTTONS
===================================================== */

.popup-buttons{

    display:grid;

    grid-template-columns:
    1fr 1.35fr;

    gap:10px;

}


.cancel-btn,
.confirm-clear-btn{

    min-height:46px;

    border:none;

    border-radius:13px;

    font-size:13px;

    font-weight:800;

    cursor:pointer;

    transition:
    transform .2s ease,
    box-shadow .2s ease;

}


.cancel-btn{

    background:#f1f5f9;

    color:#475569;

}


.cancel-btn:hover{

    background:#e2e8f0;

    transform:
    translateY(-2px);

}


.confirm-clear-btn{

    width:100%;

    padding:0 12px;

    color:#fff;

    background:
    linear-gradient(
        135deg,
        #ef4444,
        #b91c1c
    );

    box-shadow:

    0 9px 20px
    rgba(185,28,28,.28),

    inset
    0 1px 0
    rgba(255,255,255,.25);

}


.confirm-clear-btn:hover{

    transform:
    translateY(-2px);

    box-shadow:

    0 13px 28px
    rgba(185,28,28,.38);

}


/* =====================================================
   MOBILE
===================================================== */

@media(max-width:768px){

    .main-content{

        margin-left:0 !important;

    }


    .report-header{

        padding:17px;

    }


    .report-header-inner{

        align-items:flex-start;

        flex-direction:column;

    }


    .report-title h4{

        font-size:18px;

    }


    .report-actions{

        width:100%;

    }


    .total-badge{

        flex:1;

        justify-content:center;

    }


    .clear-history-btn{

        flex:1;

    }


    .stat-card{

        padding:15px;

    }


    .table-wrapper{

        padding:
        0 10px 15px;

    }


    #viewTable{

        min-width:950px;

    }


    .clear-popup{

        max-width:360px;

        padding:
        27px 18px 20px;

        border-radius:24px;

    }


    .popup-icon-wrap{

        width:84px;

        height:84px;

        border-radius:25px;

        margin-bottom:16px;

    }


    .popup-icon{

        width:57px;

        height:57px;

        border-radius:18px;

        font-size:23px;

    }


    .clear-popup h3{

        font-size:20px;

    }


    .clear-popup > p{

        font-size:12px;

    }

}


/* =====================================================
   SMALL MOBILE
===================================================== */

@media(max-width:380px){

    .report-actions{

        flex-direction:column;

    }


    .total-badge,
    .clear-history-btn{

        width:100%;

    }


    .popup-buttons{

        grid-template-columns:1fr;

    }


    .cancel-btn,
    .confirm-clear-btn{

        min-height:48px;

    }

}


/* =====================================================
   PRINT
===================================================== */

@media print{

    body{

        background:#fff;

    }


    .toolbar,
    .stats-row,
    .sidebar,
    .topbar,
    .clear-history-btn{

        display:none !important;

    }


    .report-card{

        box-shadow:none;

    }

}

</style>

</head>


<body>


<?php include(__DIR__ . '/../includes/sidebar.php'); ?>


<div class="main-content">


<?php include(__DIR__ . '/../includes/topbar.php'); ?>


<div class="container-fluid mt-4">


<div class="report-card">


<!-- =====================================================
     HEADER
===================================================== -->

<div class="report-header">

    <div class="report-header-inner">


        <div class="report-title">

            <div class="report-icon">

                <i class="fa-solid fa-chart-line"></i>

            </div>


            <div>

                <h4>
                    Study Material View Report
                </h4>

                <small>
                    Student study material activity
                </small>

            </div>

        </div>


        <!-- ACTIONS -->

        <div class="report-actions">


            <span class="total-badge">

                <i class="fa-solid fa-eye"></i>

                Total:
                <?= number_format($totalViews); ?>

            </span>


            <button
                type="button"
                class="clear-history-btn"
                onclick="openClearPopup()">

                <i class="fa-solid fa-trash-can"></i>

                Clear History

            </button>


        </div>


    </div>

</div>



<!-- =====================================================
     SUCCESS / ERROR MESSAGE
===================================================== -->

<?php if(isset($_SESSION['success'])){ ?>

<div class="message-box message-success">

    <i class="fa-solid fa-circle-check"></i>

    <?= htmlspecialchars($_SESSION['success']); ?>

</div>

<?php unset($_SESSION['success']); } ?>


<?php if(isset($_SESSION['error'])){ ?>

<div class="message-box message-error">

    <i class="fa-solid fa-circle-exclamation"></i>

    <?= htmlspecialchars($_SESSION['error']); ?>

</div>

<?php unset($_SESSION['error']); } ?>



<!-- =====================================================
     STATS
===================================================== -->

<div class="row g-3 stats-row px-3">


    <!-- TOTAL -->

    <div class="col-md-4">

        <div class="stat-card stat-total">

            <div class="stat-icon">

                <i class="fa-solid fa-eye"></i>

            </div>

            <h3>
                <?= number_format($totalViews); ?>
            </h3>

            <p>
                Total Views
            </p>

        </div>

    </div>


    <!-- TODAY -->

    <div class="col-md-4">

        <div class="stat-card stat-today">

            <div class="stat-icon">

                <i class="fa-solid fa-calendar-day"></i>

            </div>

            <h3>
                <?= number_format($todayViews); ?>
            </h3>

            <p>
                Today's Views
            </p>

        </div>

    </div>


    <!-- STUDENTS -->

    <div class="col-md-4">

        <div class="stat-card stat-students">

            <div class="stat-icon">

                <i class="fa-solid fa-users"></i>

            </div>

            <h3>
                <?= number_format($uniqueStudents); ?>
            </h3>

            <p>
                Students Viewed Material
            </p>

        </div>

    </div>


</div>



<!-- =====================================================
     SEARCH TOOLBAR
===================================================== -->

<div class="toolbar mt-3">


    <div class="search-wrapper">

        <i class="fa-solid fa-magnifying-glass"></i>

        <input
            type="text"
            id="searchBox"
            class="form-control"
            placeholder="Search Student / Subject / Material / Folder..."
            autocomplete="off">

    </div>


    <div class="cleanup-info">

        <i class="fa-solid fa-clock"></i>

        View history older than

        <strong>
            5 days
        </strong>

        is automatically removed.

    </div>


</div>



<!-- =====================================================
     TABLE
===================================================== -->

<div class="table-wrapper">


<div class="table-responsive">


<table
class="table table-hover align-middle"
id="viewTable">


<thead>

<tr>

<th>#</th>

<th>Student</th>

<th>Class</th>

<th>Subject</th>

<th>Folder</th>

<th>Material</th>

<th>Viewed On</th>

<th>IP Address</th>

</tr>

</thead>


<tbody>


<?php

$sn = 1;

while($row = $stmt->fetch(PDO::FETCH_ASSOC)){

?>


<tr>


<!-- NUMBER -->

<td>

<?= $sn++; ?>

</td>



<!-- STUDENT -->

<td>

<div class="student-cell">

    <div class="student-icon">

        <i class="fa-solid fa-user"></i>

    </div>


    <div>

        <?= htmlspecialchars(
            $row['student_name']
            ?? 'Unknown Student'
        ); ?>

    </div>

</div>

</td>



<!-- CLASS -->

<td>

<span class="class-badge">

    Class

    <?= htmlspecialchars(
        $row['class']
        ?? '-'
    ); ?>

</span>

</td>



<!-- SUBJECT -->

<td>

<span class="subject-badge">

    <?= htmlspecialchars(
        $row['subject']
        ?? '-'
    ); ?>

</span>

</td>



<!-- FOLDER -->

<td>

<?= htmlspecialchars(
    $row['folder_name']
    ?? '-'
); ?>

</td>



<!-- MATERIAL -->

<td>

<div class="material-title">

    <?= htmlspecialchars(
        $row['title']
        ?? '-'
    ); ?>

</div>

<div class="folder-name">

    Study Material

</div>

</td>



<!-- DATE -->

<td>

<div class="date-cell">

    <div class="date">

        <?= date(
            "d M Y",
            strtotime($row['viewed_at'])
        ); ?>

    </div>


    <div class="time">

        <?= date(
            "h:i A",
            strtotime($row['viewed_at'])
        ); ?>

    </div>

</div>

</td>



<!-- IP -->

<td>

<span class="ip-badge">

    <?= htmlspecialchars(
        $row['ip_address']
        ?? '-'
    ); ?>

</span>

</td>


</tr>


<?php

}

?>


</tbody>

</table>



<?php

if($sn === 1){

?>

<div class="empty-state">

    <div class="empty-icon">

        <i class="fa-solid fa-eye-slash"></i>

    </div>


    <h5>

        No View Records

    </h5>


    <p>

        अभी तक किसी student ने study material नहीं देखा है।

    </p>

</div>

<?php

}

?>


</div>

</div>


</div>

</div>


</div>



<!-- =====================================================
     3D CLEAR CONFIRMATION POPUP
===================================================== -->

<div
    class="clear-popup-overlay"
    id="clearPopup">


    <div class="clear-popup">


        <!-- CLOSE -->

        <button
            type="button"
            class="popup-close"
            onclick="closeClearPopup()">

            <i class="fa-solid fa-xmark"></i>

        </button>



        <!-- ICON -->

        <div class="popup-icon-wrap">

            <div class="popup-icon">

                <i class="fa-solid fa-trash-can"></i>

            </div>

        </div>



        <!-- TITLE -->

        <h3>

            Clear View History?

        </h3>



        <!-- DESCRIPTION -->

        <p>

            क्या आप सभी Study Material View History
            को अभी delete करना चाहते हैं?

        </p>



        <!-- WARNING -->

        <div class="warning-box">

            <i class="fa-solid fa-triangle-exclamation"></i>

            <span>

                यह action वापस नहीं किया जा सकता।

            </span>

        </div>



        <!-- BUTTONS -->

        <div class="popup-buttons">


            <!-- CANCEL -->

            <button
                type="button"
                class="cancel-btn"
                onclick="closeClearPopup()">

                Cancel

            </button>



            <!-- CONFIRM -->

            <form
                method="POST"
                style="margin:0;">

                <button
                    type="submit"
                    name="clear_history"
                    class="confirm-clear-btn">

                    <i class="fa-solid fa-trash"></i>

                    Yes, Clear Now

                </button>

            </form>


        </div>


    </div>

</div>



<!-- Bootstrap -->

<script
src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>



<script>

/* =====================================================
   LIVE SEARCH
===================================================== */

document
.getElementById("searchBox")
.addEventListener(
    "keyup",
    function(){

        let value =
            this.value
            .toLowerCase()
            .trim();


        let rows =
            document.querySelectorAll(
                "#viewTable tbody tr"
            );


        rows.forEach(
            function(row){

                row.style.display =
                    row.innerText
                    .toLowerCase()
                    .includes(value)
                    ? ""
                    : "none";

            }
        );

    }
);


/* =====================================================
   OPEN POPUP
===================================================== */

function openClearPopup(){

    document
    .getElementById("clearPopup")
    .classList
    .add("show");

    document.body.style.overflow =
        "hidden";

}


/* =====================================================
   CLOSE POPUP
===================================================== */

function closeClearPopup(){

    document
    .getElementById("clearPopup")
    .classList
    .remove("show");

    document.body.style.overflow =
        "";

}


/* =====================================================
   CLICK OUTSIDE POPUP
===================================================== */

document
.getElementById("clearPopup")
.addEventListener(
    "click",
    function(event){

        if(event.target === this){

            closeClearPopup();

        }

    }
);


/* =====================================================
   ESC KEY
===================================================== */

document.addEventListener(
    "keydown",
    function(event){

        if(event.key === "Escape"){

            closeClearPopup();

        }

    }
);

</script>


</body>

</html>