<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location:../../login.php");
    exit;
}

require_once("../../../config.php");

date_default_timezone_set('Asia/Kolkata');


/*=========================================================
HOMEWORK FILTER
=========================================================*/

$homeworkId = (int)($_GET['id'] ?? 0);


/*=========================================================
CLEAR HISTORY
=========================================================*/

if (isset($_POST['clear_homework_history'])) {

    $clear = $conn->prepare("
        DELETE FROM homework_views
    ");

    if ($clear->execute()) {

        $_SESSION['success'] =
            "Homework activity history successfully cleared.";

    } else {

        $_SESSION['error'] =
            "Activity history clear nahi ho saki.";

    }

    header("Location:views.php");
    exit;
}


/*=========================================================
TOTAL HOMEWORK
=========================================================*/

$totalHomework = $conn->query("
    SELECT COUNT(*)
    FROM homework
")->fetchColumn();


/*=========================================================
TOTAL STUDENTS
=========================================================*/

$totalStudents = $conn->query("
    SELECT COUNT(*)
    FROM students
")->fetchColumn();


/*=========================================================
TOTAL VIEWS
=========================================================*/

$totalViews = $conn->query("
    SELECT COUNT(*)
    FROM homework_views
    WHERE action='view'
")->fetchColumn();


/*=========================================================
TOTAL DOWNLOADS
=========================================================*/

$totalDownloads = $conn->query("
    SELECT COUNT(*)
    FROM homework_views
    WHERE action='download'
")->fetchColumn();


/*=========================================================
TODAY VIEWS
=========================================================*/

$todayViews = $conn->query("
    SELECT COUNT(*)
    FROM homework_views
    WHERE action='view'
    AND DATE(viewed_at)=CURDATE()
")->fetchColumn();


/*=========================================================
LOAD HOMEWORK

Latest homework हमेशा ऊपर
=========================================================*/

if ($homeworkId > 0) {

    $homeworkStmt = $conn->prepare("
        SELECT *
        FROM homework
        WHERE id=?
        LIMIT 1
    ");

    $homeworkStmt->execute([
        $homeworkId
    ]);

} else {

    $homeworkStmt = $conn->query("
        SELECT *
        FROM homework
        ORDER BY created_at DESC, id DESC
    ");

}

$homeworks = $homeworkStmt->fetchAll(PDO::FETCH_ASSOC);


/*=========================================================
LOAD ALL STUDENTS ONCE
=========================================================*/

$allStudentsStmt = $conn->query("
    SELECT
        id,
        student_name,
        class
    FROM students
    ORDER BY student_name ASC
");

$allStudents = $allStudentsStmt->fetchAll(
    PDO::FETCH_ASSOC
);


/*=========================================================
BUILD REPORT
=========================================================*/

$report = [];


foreach ($homeworks as $homework) {

    $hwId = (int)$homework['id'];

    $homeworkClass =
        trim((string)$homework['class']);


    /*
    =====================================================
    HOMEWORK MULTIPLE CLASS LIST
    =====================================================
    */

    $classList = array_filter(
        array_map(
            'trim',
            explode(',', $homeworkClass)
        )
    );


    /*
    =====================================================
    LOAD ACTIVITY
    =====================================================
    */

    $activityStmt = $conn->prepare("

        SELECT
            id,
            student_id,
            action,
            viewed_at,
            ip_address

        FROM homework_views

        WHERE homework_id=?

        ORDER BY
            viewed_at DESC,
            id DESC

    ");

    $activityStmt->execute([
        $hwId
    ]);


    /*
    student_id => latest view/download
    */

    $activities = [];


    while ($activity = $activityStmt->fetch(PDO::FETCH_ASSOC)) {

        $sid = (int)$activity['student_id'];


        if (!isset($activities[$sid])) {

            $activities[$sid] = [
                'view' => null,
                'download' => null
            ];

        }


        /*
        Activity DESC में है,
        इसलिए पहला view ही latest view है।
        */

        if (
            $activity['action'] === 'view'
            &&
            $activities[$sid]['view'] === null
        ) {

            $activities[$sid]['view'] = $activity;

        }


        if (
            $activity['action'] === 'download'
            &&
            $activities[$sid]['download'] === null
        ) {

            $activities[$sid]['download'] = $activity;

        }

    }


    /*
    =====================================================
    STUDENTS FILTER
    Multiple classes supported
    =====================================================
    */

    foreach ($allStudents as $student) {

        $studentClass =
            trim((string)$student['class']);


        /*
        Student की class homework की
        selected classes में नहीं है तो skip
        */

        if (
            !in_array(
                $studentClass,
                $classList,
                true
            )
        ) {

            continue;

        }


        $studentId =
            (int)$student['id'];


        $viewRecord =
            $activities[$studentId]['view']
            ?? null;


        $downloadRecord =
            $activities[$studentId]['download']
            ?? null;


        $report[] = [

            'homework_id' =>
                $hwId,

            'homework_title' =>
                $homework['title'],

            'subject' =>
                $homework['subject'],

            'homework_class' =>
                $homework['class'],

            'created_at' =>
                $homework['created_at'],

            'student_id' =>
                $studentId,

            'student_name' =>
                $student['student_name'],

            'student_class' =>
                $studentClass,

            'viewed' =>
                $viewRecord !== null,

            'viewed_at' =>
                $viewRecord
                ? $viewRecord['viewed_at']
                : null,

            'downloaded' =>
                $downloadRecord !== null,

            'downloaded_at' =>
                $downloadRecord
                ? $downloadRecord['viewed_at']
                : null,

            'ip' =>
                $viewRecord['ip_address']
                ??
                (
                    $downloadRecord['ip_address']
                    ?? ''
                )

        ];

    }

}


/*=========================================================
SORT REPORT

1. Seen students पहले
2. Latest viewed student सबसे ऊपर
3. Same time हो तो name
4. Not Seen सबसे नीचे
=========================================================*/

usort(
    $report,
    function ($a, $b) {

        /*
        Seen पहले
        */

        if (
            $a['viewed']
            !==
            $b['viewed']
        ) {

            return $a['viewed']
                ? -1
                : 1;

        }


        /*
        दोनों Seen हैं तो latest
        viewed_at पहले
        */

        if (
            $a['viewed']
            &&
            $b['viewed']
        ) {

            $timeA =
                strtotime(
                    $a['viewed_at']
                );

            $timeB =
                strtotime(
                    $b['viewed_at']
                );


            if ($timeA !== $timeB) {

                return $timeB - $timeA;

            }

        }


        /*
        दोनों Not Seen हैं तो
        student name
        */

        return strcasecmp(
            $a['student_name'],
            $b['student_name']
        );

    }
);


/*=========================================================
COUNTS
=========================================================*/

$seenCount = 0;
$notSeenCount = 0;
$downloadedCount = 0;


foreach ($report as $item) {

    if ($item['viewed']) {

        $seenCount++;

    } else {

        $notSeenCount++;

    }


    if ($item['downloaded']) {

        $downloadedCount++;

    }

}


/*=========================================================
GROUP REPORT BY HOMEWORK
=========================================================*/

$grouped = [];


foreach ($report as $item) {

    $grouped[
        $item['homework_id']
    ][] = $item;

}


/*
=========================================================
हर homework का empty group
=========================================================
*/

foreach ($homeworks as $homework) {

    $hwId =
        (int)$homework['id'];


    if (!isset($grouped[$hwId])) {

        $grouped[$hwId] = [];

    }

}

?>
<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
name="viewport"
content="width=device-width,initial-scale=1"
>

<title>Homework Student Report</title>


<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet"
>


<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>


<link
rel="stylesheet"
href="../../assets/css/admin.css"
>


<style>

/*====================================================
GLOBAL
====================================================*/

body{

    background:
    linear-gradient(
        135deg,
        #eef3fb,
        #f8faff,
        #eef4ff
    );

}


/*====================================================
REPORT CARD
====================================================*/

.report-card{

    border:none;

    border-radius:26px;

    overflow:hidden;

    background:#fff;

    box-shadow:
    0 12px 40px
    rgba(30,60,100,.09);

}


/*====================================================
HEADER
====================================================*/

.report-header{

    position:relative;

    overflow:hidden;

    padding:28px;

    color:#fff;

    background:
    linear-gradient(
        135deg,
        #0d6efd,
        #4f46e5,
        #7c3aed
    );

}


.report-header::before{

    content:"";

    position:absolute;

    width:260px;
    height:260px;

    border-radius:50%;

    right:-100px;
    top:-150px;

    background:
    rgba(255,255,255,.10);

}


.report-header::after{

    content:"";

    position:absolute;

    width:150px;
    height:150px;

    border-radius:50%;

    left:35%;
    bottom:-110px;

    background:
    rgba(255,255,255,.07);

}


.header-content{

    position:relative;

    z-index:2;

}


.report-icon{

    width:60px;
    height:60px;

    border-radius:19px;

    display:flex;

    align-items:center;
    justify-content:center;

    font-size:25px;

    background:
    rgba(255,255,255,.16);

    border:
    1px solid
    rgba(255,255,255,.25);

}


.report-title{

    margin:0;

    font-size:26px;

    font-weight:850;

}


.report-subtitle{

    margin-top:5px;

    font-size:12px;

    opacity:.86;

}


.back-btn{

    display:inline-flex;

    align-items:center;

    gap:8px;

    padding:11px 16px;

    border-radius:13px;

    color:#fff;

    text-decoration:none;

    font-weight:750;

    background:
    rgba(255,255,255,.15);

    border:
    1px solid
    rgba(255,255,255,.25);

}


.back-btn:hover{

    color:#fff;

    background:
    rgba(255,255,255,.25);

}


/*====================================================
STATS
====================================================*/

.stats{

    padding:20px;

}


.stat-card{

    height:100%;

    padding:18px;

    border-radius:19px;

    border:1px solid #edf1f7;

    background:#fff;

    box-shadow:
    0 6px 22px
    rgba(30,60,100,.06);

}


.stat-icon{

    width:48px;
    height:48px;

    border-radius:15px;

    display:flex;

    align-items:center;
    justify-content:center;

    font-size:19px;

    margin-bottom:10px;

}


.blue{

    color:#0d6efd;

    background:#eaf2ff;

}


.green{

    color:#198754;

    background:#e8f8f0;

}


.red{

    color:#dc3545;

    background:#fff0f1;

}


.orange{

    color:#fd7e14;

    background:#fff2e7;

}


.stat-number{

    font-size:25px;

    font-weight:850;

    color:#202a3b;

}


.stat-label{

    color:#8992a3;

    font-size:12px;

}


/*====================================================
TOOLBAR
====================================================*/

.toolbar{

    padding:18px 20px;

    border-top:1px solid #edf1f7;

    border-bottom:1px solid #edf1f7;

}


.search-box{

    position:relative;

}


.search-box i{

    position:absolute;

    left:15px;

    top:50%;

    transform:
    translateY(-50%);

    color:#94a3b8;

}


#searchBox{

    height:46px;

    padding-left:43px;

    border-radius:13px;

    border:1px solid #dbe3ef;

}


#searchBox:focus{

    border-color:#0d6efd;

    box-shadow:
    0 0 0 3px
    rgba(13,110,253,.10);

}


/*====================================================
HOMEWORK BLOCK
====================================================*/

.homework-block{

    margin:20px;

    border:1px solid #e8edf5;

    border-radius:21px;

    overflow:hidden;

    background:#fff;

    box-shadow:
    0 7px 24px
    rgba(30,60,100,.06);

}


.homework-head{

    padding:18px;

    background:
    linear-gradient(
        135deg,
        #f7faff,
        #eef4ff
    );

    border-bottom:
    1px solid #e5ebf4;

}


.homework-name{

    font-size:18px;

    font-weight:850;

    color:#202a3b;

}


.subject-badge,
.class-badge{

    display:inline-flex;

    align-items:center;

    gap:5px;

    padding:6px 10px;

    margin-top:7px;

    border-radius:9px;

    font-size:11px;

    font-weight:800;

}


.subject-badge{

    color:#4338ca;

    background:#eef2ff;

}


.class-badge{

    color:#047857;

    background:#ecfdf5;

}


/*====================================================
SUMMARY
====================================================*/

.homework-summary{

    display:flex;

    flex-wrap:wrap;

    gap:8px;

    margin-top:12px;

}


.summary-pill{

    display:inline-flex;

    align-items:center;

    gap:6px;

    padding:7px 10px;

    border-radius:10px;

    font-size:11px;

    font-weight:800;

}


.summary-seen{

    color:#047857;

    background:#dcfce7;

}


.summary-unseen{

    color:#b91c1c;

    background:#fee2e2;

}


.summary-download{

    color:#1d4ed8;

    background:#dbeafe;

}


/*====================================================
TABLE
====================================================*/

.table-wrap{

    overflow-x:auto;

}


.report-table{

    width:100%;

    min-width:850px;

    margin:0;

}


.report-table thead th{

    padding:13px;

    border:none;

    background:#172033;

    color:#fff;

    font-size:11px;

    white-space:nowrap;

}


.report-table tbody td{

    padding:14px 13px;

    vertical-align:middle;

    border-color:#edf1f7;

    font-size:12px;

}


.report-table tbody tr:hover{

    background:#f8fbff;

}


/*====================================================
STUDENT
====================================================*/

.student-name{

    color:#202a3b;

    font-weight:800;

}


.student-id{

    margin-top:2px;

    color:#94a3b8;

    font-size:10px;

}


/*====================================================
STATUS
====================================================*/

.seen{

    display:inline-flex;

    align-items:center;

    gap:6px;

    padding:7px 10px;

    border-radius:10px;

    color:#047857;

    background:#dcfce7;

    font-size:11px;

    font-weight:800;

}


.not-seen{

    display:inline-flex;

    align-items:center;

    gap:6px;

    padding:7px 10px;

    border-radius:10px;

    color:#b91c1c;

    background:#fee2e2;

    font-size:11px;

    font-weight:800;

}


.downloaded{

    display:inline-flex;

    align-items:center;

    gap:6px;

    padding:6px 9px;

    border-radius:9px;

    color:#1d4ed8;

    background:#dbeafe;

    font-size:10px;

    font-weight:800;

}


.not-downloaded{

    color:#94a3b8;

    font-size:11px;

}


/*====================================================
DATE
====================================================*/

.date-main{

    color:#334155;

    font-weight:750;

}


.date-time{

    margin-top:2px;

    color:#94a3b8;

    font-size:10px;

}


/*====================================================
IP
====================================================*/

.ip{

    padding:5px 8px;

    border-radius:8px;

    color:#475569;

    background:#f1f5f9;

    font-family:monospace;

    font-size:10px;

}


/*====================================================
EMPTY
====================================================*/

.empty{

    padding:50px 20px;

    text-align:center;

    color:#94a3b8;

}


.empty-icon{

    width:70px;
    height:70px;

    margin:
    0 auto 15px;

    border-radius:22px;

    display:flex;

    align-items:center;
    justify-content:center;

    color:#0d6efd;

    background:#eaf2ff;

    font-size:28px;

}


/*====================================================
MOBILE
====================================================*/

@media(max-width:768px){

    .report-header{

        padding:20px;

    }


    .report-title{

        font-size:20px;

    }


    .stats{

        padding:12px;

    }


    .toolbar{

        padding:14px;

    }


    .homework-block{

        margin:12px;

    }


    .homework-head{

        padding:15px;

    }


    .homework-name{

        font-size:15px;

    }


    .report-table{

        min-width:820px;

    }

}

</style>

</head>


<body>


<?php include("../../includes/sidebar.php"); ?>


<div class="main-content">


<?php include("../../includes/topbar.php"); ?>


<div class="container-fluid mt-4 pb-5">


<div class="report-card">


<!--==================================================
HEADER
===================================================-->

<div class="report-header">

<div class="header-content">

<div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">


<div class="d-flex align-items-center gap-3">

<div class="report-icon">

<i class="fa-solid fa-chart-line"></i>

</div>


<div>

<h1 class="report-title">

Homework Student Report

</h1>

<div class="report-subtitle">

किस student ने homework देखा और कब देखा

</div>

</div>

</div>


<a
href="index.php"
class="back-btn"
>

<i class="fa-solid fa-arrow-left"></i>

Homework Dashboard

</a>


</div>

</div>

</div>


<!--==================================================
MESSAGES
===================================================-->

<?php

if(isset($_SESSION['success'])){

?>

<div class="alert alert-success m-3">

<i class="fa-solid fa-circle-check"></i>

<?php

echo htmlspecialchars(
    $_SESSION['success']
);

unset($_SESSION['success']);

?>

</div>

<?php

}


if(isset($_SESSION['error'])){

?>

<div class="alert alert-danger m-3">

<i class="fa-solid fa-circle-exclamation"></i>

<?php

echo htmlspecialchars(
    $_SESSION['error']
);

unset($_SESSION['error']);

?>

</div>

<?php

}

?>


<!--==================================================
STATS
===================================================-->

<div class="stats">

<div class="row g-3">


<div class="col-6 col-lg-3">

<div class="stat-card">

<div class="stat-icon blue">

<i class="fa-solid fa-book"></i>

</div>

<div class="stat-number">

<?php echo $totalHomework; ?>

</div>

<div class="stat-label">

Total Homework

</div>

</div>

</div>


<div class="col-6 col-lg-3">

<div class="stat-card">

<div class="stat-icon green">

<i class="fa-solid fa-eye"></i>

</div>

<div class="stat-number">

<?php echo $seenCount; ?>

</div>

<div class="stat-label">

Students Seen

</div>

</div>

</div>


<div class="col-6 col-lg-3">

<div class="stat-card">

<div class="stat-icon red">

<i class="fa-solid fa-eye-slash"></i>

</div>

<div class="stat-number">

<?php echo $notSeenCount; ?>

</div>

<div class="stat-label">

Not Seen

</div>

</div>

</div>


<div class="col-6 col-lg-3">

<div class="stat-card">

<div class="stat-icon orange">

<i class="fa-solid fa-calendar-day"></i>

</div>

<div class="stat-number">

<?php echo $todayViews; ?>

</div>

<div class="stat-label">

Today's Views

</div>

</div>

</div>


</div>

</div>


<!--==================================================
SEARCH + CLEAR
===================================================-->

<div class="toolbar">

<div class="row g-2 align-items-center">


<div class="col-12 col-lg-8">

<div class="search-box">

<i class="fa-solid fa-magnifying-glass"></i>

<input
type="text"
id="searchBox"
class="form-control"
placeholder="Search student, homework, class or subject..."
autocomplete="off"
>

</div>

</div>


<div class="col-12 col-lg-4 text-lg-end">

<form
method="POST"
onsubmit="return confirmClear();"
>

<button
type="submit"
name="clear_homework_history"
class="btn btn-danger"
>

<i class="fa-solid fa-trash-can"></i>

Clear Activity History

</button>

</form>

</div>


</div>

</div>


<!--==================================================
HOMEWORK REPORT
===================================================-->

<?php

if(count($homeworks)==0){

?>

<div class="empty">

<div class="empty-icon">

<i class="fa-solid fa-book-open"></i>

</div>

<h5>

No Homework Found

</h5>

<p>

अभी कोई homework उपलब्ध नहीं है।

</p>

</div>

<?php

}else{


foreach($homeworks as $homework){

    $hwId =
        (int)$homework['id'];

    $items =
        $grouped[$hwId] ?? [];


    $localSeen = 0;

    $localNotSeen = 0;

    $localDownloads = 0;


    foreach($items as $item){

        if($item['viewed']){

            $localSeen++;

        }else{

            $localNotSeen++;

        }


        if($item['downloaded']){

            $localDownloads++;

        }

    }

?>


<div
class="homework-block report-row"
>


<!--================================================
HOMEWORK HEADER
=================================================-->

<div class="homework-head">


<div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">


<div>

<div class="homework-name">

<i class="fa-solid fa-book-open text-primary"></i>

<?php

echo htmlspecialchars(
    $homework['title']
);

?>

</div>


<span class="subject-badge">

<i class="fa-solid fa-book"></i>

<?php

echo htmlspecialchars(
    $homework['subject']
);

?>

</span>


<span class="class-badge">

<i class="fa-solid fa-users"></i>

Class

<?php

echo htmlspecialchars(
    $homework['class']
);

?>

</span>


<div class="homework-summary">


<span class="summary-pill summary-seen">

<i class="fa-solid fa-circle-check"></i>

<?php echo $localSeen; ?>

Seen

</span>


<span class="summary-pill summary-unseen">

<i class="fa-solid fa-circle-xmark"></i>

<?php echo $localNotSeen; ?>

Not Seen

</span>


<span class="summary-pill summary-download">

<i class="fa-solid fa-download"></i>

<?php echo $localDownloads; ?>

Downloaded

</span>


</div>

</div>


<div>

<span
class="badge text-bg-light"
>

Created:

<?php

echo date(
    "d M Y h:i A",
    strtotime(
        $homework['created_at']
    )
);

?>

</span>

</div>


</div>

</div>


<!--================================================
STUDENT TABLE
=================================================-->

<?php

if(count($items)==0){

?>

<div class="empty">

<div class="empty-icon">

<i class="fa-solid fa-users"></i>

</div>

<h6>

No students found for this homework class.

</h6>

</div>

<?php

}else{

?>


<div class="table-wrap">

<table
class="table report-table"
>


<thead>

<tr>

<th>#</th>

<th>Student</th>

<th>Class</th>

<th>Status</th>

<th>Download</th>

<th>Viewed At</th>

<th>IP Address</th>

</tr>

</thead>


<tbody>


<?php

$n=1;


foreach($items as $item){

?>


<tr class="report-row">


<td>

<?php

echo $n++;

?>

</td>


<td>

<div class="student-name">

<i class="fa-solid fa-user-graduate text-primary"></i>

<?php

echo htmlspecialchars(
    $item['student_name']
);

?>

</div>


<div class="student-id">

Student ID:

<?php

echo $item['student_id'];

?>

</div>

</td>


<td>

<span class="class-badge">

Class

<?php

echo htmlspecialchars(
    $item['student_class']
);

?>

</span>

</td>


<td>


<?php

if($item['viewed']){

?>

<span class="seen">

<i class="fa-solid fa-circle-check"></i>

Seen

</span>

<?php

}else{

?>

<span class="not-seen">

<i class="fa-solid fa-circle-xmark"></i>

Not Seen

</span>

<?php

}

?>


</td>


<td>


<?php

if($item['downloaded']){

?>

<span class="downloaded">

<i class="fa-solid fa-download"></i>

Downloaded

</span>

<?php

}else{

?>

<span class="not-downloaded">

Not Downloaded

</span>

<?php

}

?>


</td>


<td>


<?php

if(
    $item['viewed']
    &&
    !empty($item['viewed_at'])
){

?>

<div class="date-main">

<?php

echo date(
    "d M Y",
    strtotime(
        $item['viewed_at']
    )
);

?>

</div>


<div class="date-time">

<?php

echo date(
    "h:i:s A",
    strtotime(
        $item['viewed_at']
    )
);

?>

</div>

<?php

}else{

?>

<span class="text-muted">

—

</span>

<?php

}

?>


</td>


<td>


<?php

if(!empty($item['ip'])){

?>

<span class="ip">

<?php

echo htmlspecialchars(
    $item['ip']
);

?>

</span>

<?php

}else{

?>

<span class="text-muted">

—

</span>

<?php

}

?>


</td>


</tr>


<?php

}

?>


</tbody>

</table>

</div>


<?php

}

?>


</div>


<?php

}

}


?>


</div>


</div>


</div>


<script
src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>


<script>

/*====================================================
LIVE SEARCH
====================================================*/

const searchBox =
document.getElementById(
    "searchBox"
);


if(searchBox){

    searchBox.addEventListener(
        "input",
        function(){

            const search =
                this.value
                .toLowerCase()
                .trim();


            document
            .querySelectorAll(
                ".homework-block"
            )
            .forEach(
                function(block){

                    const text =
                        block.innerText
                        .toLowerCase();


                    if(
                        text.includes(search)
                    ){

                        block.style.display =
                            "";

                    }else{

                        block.style.display =
                            "none";

                    }

                }
            );

        }
    );

}


/*====================================================
CLEAR CONFIRMATION
====================================================*/

function confirmClear(){

    return confirm(
        "क्या आप सभी Homework Activity History permanently delete करना चाहते हैं?"
    );

}

</script>


</body>

</html>