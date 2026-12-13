<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()==PHP_SESSION_NONE){
    session_start();
}

if(!isset($_SESSION['admin_id'])){
    header("Location:../../login.php");
    exit;
}

require_once("../../../config.php");


/*=========================================
TOTAL HOMEWORK
=========================================*/

$totalHomework=$conn->query("
SELECT COUNT(*)
FROM homework
")->fetchColumn();


/*=========================================
TODAY HOMEWORK
=========================================*/

$todayHomework=$conn->query("
SELECT COUNT(*)
FROM homework
WHERE DATE(created_at)=CURDATE()
")->fetchColumn();


/*=========================================
TOTAL SUBJECTS
=========================================*/

$totalSubjects=4;


/*=========================================
SUBJECTS
=========================================*/

$subjects=[
    "Mathematics",
    "Science",
    "Social Science",
    "Other"
];


$subjectIcons=[
    "Mathematics"=>"fa-square-root-variable",
    "Science"=>"fa-flask",
    "Social Science"=>"fa-earth-asia",
    "Other"=>"fa-book"
];


$subjectClasses=[
    "Mathematics"=>"math",
    "Science"=>"science",
    "Social Science"=>"social",
    "Other"=>"other"
];

?>
<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
name="viewport"
content="width=device-width,initial-scale=1">

<title>Homework Dashboard</title>


<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet">


<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">


<link
rel="stylesheet"
href="../../assets/css/admin.css">


<style>

/*==================================================
GLOBAL
==================================================*/

body{

    background:
    linear-gradient(
        135deg,
        #eef3fb 0%,
        #f8faff 50%,
        #eef4ff 100%
    );

    min-height:100vh;

}


/*==================================================
PAGE
==================================================*/

.homework-page{

    padding-bottom:50px;

}


/*==================================================
HERO
==================================================*/

.homework-hero{

    position:relative;

    overflow:hidden;

    border-radius:28px;

    padding:30px;

    margin-bottom:25px;

    color:#fff;

    background:
    linear-gradient(
        135deg,
        #0d6efd,
        #4f46e5,
        #7c3aed
    );

    box-shadow:
    0 15px 40px rgba(49,91,180,.22);

}


.homework-hero::before{

    content:"";

    position:absolute;

    width:260px;
    height:260px;

    border-radius:50%;

    right:-80px;
    top:-130px;

    background:
    rgba(255,255,255,.10);

}


.homework-hero::after{

    content:"";

    position:absolute;

    width:170px;
    height:170px;

    border-radius:50%;

    left:35%;
    bottom:-120px;

    background:
    rgba(255,255,255,.07);

}


.hero-content{

    position:relative;

    z-index:2;

}


.hero-icon{

    width:58px;
    height:58px;

    border-radius:18px;

    display:flex;

    align-items:center;
    justify-content:center;

    font-size:25px;

    background:
    rgba(255,255,255,.16);

    border:
    1px solid rgba(255,255,255,.25);

    backdrop-filter:blur(8px);

}


.hero-title{

    font-size:28px;

    font-weight:800;

    margin:0;

}


.hero-subtitle{

    margin:5px 0 0;

    opacity:.85;

}


.add-homework-btn{

    display:inline-flex;

    align-items:center;
    justify-content:center;

    gap:8px;

    padding:13px 20px;

    border-radius:14px;

    color:#fff;

    text-decoration:none;

    font-weight:800;

    background:
    rgba(255,255,255,.16);

    border:
    1px solid rgba(255,255,255,.28);

    backdrop-filter:blur(8px);

    transition:.25s;

}


.add-homework-btn:hover{

    color:#fff;

    transform:translateY(-2px);

    background:
    rgba(255,255,255,.25);

}


/*==================================================
STAT CARDS
==================================================*/

.stat-card{

    border:none;

    border-radius:22px;

    background:#fff;

    box-shadow:
    0 8px 28px rgba(30,60,100,.08);

    transition:.28s;

}


.stat-card:hover{

    transform:translateY(-5px);

    box-shadow:
    0 16px 35px rgba(30,60,100,.13);

}


.stat-card-body{

    padding:22px;

}


.stat-label{

    font-size:13px;

    font-weight:700;

    color:#7b8494;

    margin-bottom:5px;

}


.stat-number{

    font-size:30px;

    line-height:1;

    font-weight:850;

    color:#202a3b;

}


.stat-icon{

    width:58px;
    height:58px;

    border-radius:18px;

    display:flex;

    align-items:center;
    justify-content:center;

    font-size:23px;

}


.stat-blue{

    color:#0d6efd;

    background:#eaf2ff;

}


.stat-green{

    color:#198754;

    background:#e8f8f0;

}


.stat-orange{

    color:#fd7e14;

    background:#fff2e7;

}


/*==================================================
SECTION
==================================================*/

.section-header{

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:15px;

    margin:30px 0 18px;

}


.section-title{

    display:flex;

    align-items:center;

    gap:10px;

    font-weight:800;

    color:#202b3c;

    margin:0;

}


.section-title-icon{

    width:40px;
    height:40px;

    display:flex;

    align-items:center;
    justify-content:center;

    border-radius:13px;

    color:#fff;

    background:
    linear-gradient(
        135deg,
        #0d6efd,
        #6610f2
    );

}


/*==================================================
SUBJECT CARDS
==================================================*/

.subject-card{

    position:relative;

    overflow:hidden;

    height:100%;

    border:none;

    border-radius:23px;

    background:#fff;

    text-decoration:none;

    box-shadow:
    0 8px 28px rgba(30,60,100,.07);

    transition:.3s;

}


.subject-card:hover{

    transform:translateY(-7px);

    box-shadow:
    0 18px 38px rgba(30,60,100,.14);

}


.subject-body{

    padding:24px;

}


.subject-icon{

    width:70px;
    height:70px;

    border-radius:21px;

    display:flex;

    align-items:center;
    justify-content:center;

    font-size:28px;

    margin-bottom:18px;

}


.subject-math .subject-icon{

    color:#0d6efd;
    background:#eaf2ff;

}


.subject-science .subject-icon{

    color:#198754;
    background:#e8f8f0;

}


.subject-social .subject-icon{

    color:#fd7e14;
    background:#fff2e7;

}


.subject-other .subject-icon{

    color:#6f42c1;
    background:#f1eaff;

}


.subject-name{

    font-size:19px;

    font-weight:800;

    color:#202a3b;

}


.subject-count{

    font-size:13px;

    color:#8992a3;

    margin-top:5px;

}


.subject-open{

    display:inline-flex;

    align-items:center;

    gap:6px;

    margin-top:16px;

    padding:8px 13px;

    border-radius:10px;

    font-size:12px;

    font-weight:800;

    background:#f2f5fa;

    color:#475467;

}


/*==================================================
RECENT CARD
==================================================*/

.premium-card{

    border:none;

    border-radius:24px;

    background:#fff;

    box-shadow:
    0 8px 28px rgba(30,60,100,.07);

    overflow:hidden;

}


.premium-card-header{

    padding:20px 22px;

    border-bottom:1px solid #edf0f5;

    display:flex;

    align-items:center;

    justify-content:space-between;

}


.premium-card-title{

    margin:0;

    font-size:17px;

    font-weight:800;

    color:#202a3b;

}


.recent-badge{

    padding:7px 11px;

    border-radius:10px;

    font-size:11px;

    font-weight:800;

    color:#0d6efd;

    background:#eaf2ff;

}


/*==================================================
TABLE
==================================================*/

.homework-table{

    margin:0;

}


.homework-table thead th{

    border:0;

    padding:15px 18px;

    background:#f7f9fc;

    color:#6f7785;

    font-size:12px;

    font-weight:800;

    white-space:nowrap;

}


.homework-table tbody td{

    padding:16px 18px;

    border-color:#edf0f5;

    vertical-align:middle;

}


.homework-title{

    font-weight:750;

    color:#202a3b;

}


.subject-pill{

    display:inline-flex;

    padding:6px 10px;

    border-radius:9px;

    background:#f1f4f9;

    color:#536074;

    font-size:11px;

    font-weight:750;

}


.class-pill{

    display:inline-flex;

    align-items:center;

    gap:5px;

    padding:6px 10px;

    border-radius:9px;

    color:#0d6efd;

    background:#eaf2ff;

    font-size:11px;

    font-weight:800;

    white-space:nowrap;

}


.date-text{

    color:#667085;

    font-size:12px;

}


.action-group{

    display:flex;

    gap:6px;

}


.action-btn{

    width:36px;
    height:36px;

    display:inline-flex;

    align-items:center;
    justify-content:center;

    border-radius:10px;

    text-decoration:none;

    border:0;

    transition:.2s;

}


.action-btn:hover{

    transform:translateY(-2px);

}


.action-edit{

    color:#0d6efd;

    background:#eaf2ff;

}


.action-delete{

    color:#dc3545;

    background:#fff0f1;

}


.action-view{

    color:#198754;

    background:#e8f8f0;

}


/*==================================================
BOTTOM CARDS
==================================================*/

.bottom-card{

    height:100%;

}


.quick-action{

    display:flex;

    align-items:center;

    gap:13px;

    padding:14px;

    border-radius:15px;

    text-decoration:none;

    font-weight:750;

    color:#354052;

    background:#f7f9fc;

    transition:.25s;

}


.quick-action:hover{

    color:#0d6efd;

    background:#edf4ff;

    transform:translateX(3px);

}


.quick-icon{

    width:42px;
    height:42px;

    flex:none;

    display:flex;

    align-items:center;
    justify-content:center;

    border-radius:13px;

    color:#fff;

    background:
    linear-gradient(
        135deg,
        #0d6efd,
        #6610f2
    );

}


.info-row{

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:10px;

    padding:13px 0;

    border-bottom:1px solid #edf0f5;

}


.info-row:last-child{

    border-bottom:0;

}


.info-label{

    color:#7b8494;

    font-size:13px;

}


.info-value{

    font-weight:800;

    color:#273244;

}


/*==================================================
EMPTY
==================================================*/

.empty-state{

    padding:45px 20px;

    text-align:center;

    color:#8992a3;

}


.empty-icon{

    width:70px;
    height:70px;

    margin:0 auto 15px;

    display:flex;

    align-items:center;
    justify-content:center;

    border-radius:22px;

    color:#0d6efd;

    background:#eaf2ff;

    font-size:28px;

}


/*==================================================
DELETE ALL HOMEWORK BUTTON
==================================================*/

.delete-all-homework-btn{

    display:inline-flex;

    align-items:center;
    justify-content:center;

    gap:8px;

    padding:13px 20px;

    border-radius:14px;

    color:#fff;

    text-decoration:none;

    font-weight:800;

    background:
    linear-gradient(
        135deg,
        #dc3545,
        #b91c1c
    );

    border:
    1px solid rgba(255,255,255,.20);

    box-shadow:
    0 8px 20px rgba(220,53,69,.22);

    transition:.25s;

}

.delete-all-homework-btn:hover{

    color:#fff;

    transform:translateY(-2px);

    background:
    linear-gradient(
        135deg,
        #b91c1c,
        #991b1b
    );

    box-shadow:
    0 12px 25px rgba(220,53,69,.30);

}

/*==================================================
MOBILE
==================================================*/

@media(max-width:767px){

    .homework-page{

        padding-left:5px;
        padding-right:5px;

    }


    .homework-hero{

        padding:22px;

        border-radius:22px;

    }


    .hero-title{

        font-size:22px;

    }


    .hero-subtitle{

        font-size:12px;

    }


    .add-homework-btn{

        width:100%;

        margin-top:18px;

    }


    .stat-card-body{

        padding:18px;

    }


    .stat-number{

        font-size:25px;

    }


    .stat-icon{

        width:50px;
        height:50px;

    }


    .subject-body{

        padding:20px;

    }


    .subject-icon{

        width:62px;
        height:62px;

    }


    .premium-card-header{

        padding:17px;

    }


    .table-responsive{

        border-radius:
        0 0 24px 24px;

    }


    .homework-table{

        min-width:760px;

    }


    .bottom-card{

        margin-bottom:18px;

    }

}


/*==================================================
SMALL MOBILE
==================================================*/

@media(max-width:450px){

    .hero-title{

        font-size:20px;

    }


    .hero-subtitle{

        font-size:11px;

    }


    .subject-name{

        font-size:17px;

    }

}

</style>

</head>


<body>


<?php include("../../includes/sidebar.php"); ?>


<div class="main-content">


<?php include("../../includes/topbar.php"); ?>


<div class="container-fluid mt-4 homework-page">


<!--=================================================
HERO
==================================================-->

<div class="homework-hero">

<div class="hero-content">

<div class="row align-items-center">

<div class="col-lg-8">

<div class="d-flex align-items-center gap-3">

<div class="hero-icon">

<i class="fa-solid fa-book-open-reader"></i>

</div>

<div>

<h1 class="hero-title">

Homework Dashboard

</h1>

<p class="hero-subtitle">

Create, manage and track student homework easily.

</p>

</div>

</div>

</div>


<div class="col-lg-4 text-lg-end d-flex justify-content-lg-end gap-2 flex-wrap">

<a
    href="add.php"
    class="add-homework-btn">

    <i class="fa-solid fa-plus"></i>

    Add Homework

</a>

<a
    href="delete_all.php"
    class="delete-all-homework-btn"
    onclick="return confirm('⚠️ क्या आप सभी Homework को हमेशा के लिए Delete करना चाहते हैं?\\n\\nयह action वापस नहीं किया जा सकता।');">

    <i class="fa-solid fa-trash-can"></i>

    Delete All

</a>

</div>

</div>

</div>

</div>


<!--=================================================
STATISTICS
==================================================-->

<div class="row g-3 mb-2">


<div class="col-12 col-md-4">

<div class="stat-card">

<div class="stat-card-body">

<div class="d-flex justify-content-between align-items-center">

<div>

<div class="stat-label">

Total Homework

</div>

<div class="stat-number">

<?php echo $totalHomework; ?>

</div>

</div>

<div class="stat-icon stat-blue">

<i class="fa-solid fa-book"></i>

</div>

</div>

</div>

</div>

</div>


<div class="col-12 col-md-4">

<div class="stat-card">

<div class="stat-card-body">

<div class="d-flex justify-content-between align-items-center">

<div>

<div class="stat-label">

Today's Homework

</div>

<div class="stat-number">

<?php echo $todayHomework; ?>

</div>

</div>

<div class="stat-icon stat-green">

<i class="fa-solid fa-calendar-day"></i>

</div>

</div>

</div>

</div>

</div>


<div class="col-12 col-md-4">

<div class="stat-card">

<div class="stat-card-body">

<div class="d-flex justify-content-between align-items-center">

<div>

<div class="stat-label">

Subjects

</div>

<div class="stat-number">

<?php echo $totalSubjects; ?>

</div>

</div>

<div class="stat-icon stat-orange">

<i class="fa-solid fa-layer-group"></i>

</div>

</div>

</div>

</div>

</div>


</div>


<!--=================================================
SUBJECTS
==================================================-->

<div class="section-header">

<h4 class="section-title">

<span class="section-title-icon">

<i class="fa-solid fa-book-open"></i>

</span>

Subjects

</h4>

</div>


<div class="row g-3">


<?php

$countStmt=$conn->prepare("
SELECT COUNT(*)
FROM homework
WHERE subject=?
");


foreach($subjects as $subject){

    $countStmt->execute([$subject]);

    $total=$countStmt->fetchColumn();

    $subjectClass=$subjectClasses[$subject];

    $icon=$subjectIcons[$subject];

?>


<div class="col-12 col-sm-6 col-xl-3">


<a
href="add.php?subject=<?php echo urlencode($subject); ?>"
style="text-decoration:none;"
>


<div class="
subject-card
subject-<?php echo $subjectClass; ?>
">


<div class="subject-body">


<div class="subject-icon">

<i class="fa-solid <?php echo $icon; ?>"></i>

</div>


<div class="subject-name">

<?php

echo htmlspecialchars($subject);

?>

</div>


<div class="subject-count">

<?php echo $total; ?>

Homework Available

</div>


<div class="subject-open">

Open

<i class="fa-solid fa-arrow-right"></i>

</div>


</div>

</div>


</a>


</div>


<?php

}

?>


</div>


<!--=================================================
RECENT HOMEWORK
==================================================-->

<div class="section-header">

<h4 class="section-title">

<span class="section-title-icon">

<i class="fa-solid fa-clock"></i>

</span>

Recent Homework

</h4>

</div>


<?php

$recent=$conn->query("

SELECT *

FROM homework

ORDER BY created_at DESC

LIMIT 10

");

?>


<div class="premium-card">


<div class="premium-card-header">

<h5 class="premium-card-title">

<i class="fa-solid fa-list-check text-primary"></i>

&nbsp; Latest Homework

</h5>


<span class="recent-badge">

Latest 10

</span>

</div>


<div class="table-responsive">

<table class="table homework-table">


<thead>

<tr>

<th>Homework</th>

<th>Subject</th>

<th>Class</th>

<th>Due Date</th>

<th>Created</th>

<th>Action</th>

</tr>

</thead>


<tbody>


<?php

if($recent->rowCount()==0){

?>

<tr>

<td colspan="6">

<div class="empty-state">

<div class="empty-icon">

<i class="fa-solid fa-folder-open"></i>

</div>

<div class="fw-bold">

No Homework Available

</div>

<div class="small">

Create your first homework to get started.

</div>

</div>

</td>

</tr>

<?php

}else{


while($row=$recent->fetch(PDO::FETCH_ASSOC)){

?>


<tr>


<td>

<div class="homework-title">

<?php

echo htmlspecialchars(
    $row['title']
);

?>

</div>

</td>


<td>

<span class="subject-pill">

<?php

echo htmlspecialchars(
    $row['subject']
);

?>

</span>

</td>


<td>

<span class="class-pill">

<i class="fa-solid fa-users"></i>

<?php

$classes=explode(
    ",",
    $row['class']
);

$displayClasses=[];


foreach($classes as $classValue){

    $classValue=trim($classValue);

    if($classValue!==""){

        $displayClasses[]=
            "Class "
            .htmlspecialchars($classValue);

    }

}


echo implode(
    " • ",
    $displayClasses
);

?>

</span>

</td>


<td>

<span class="date-text">

<?php

if(empty($row['due_date'])){

    echo "No Due Date";

}else{

    echo date(
        "d M Y",
        strtotime($row['due_date'])
    );

}

?>

</span>

</td>


<td>

<span class="date-text">

<?php

echo date(
    "d M Y",
    strtotime($row['created_at'])
);

?>

</span>

</td>


<td>

<div class="action-group">


<a
href="edit.php?id=<?php echo $row['id']; ?>"
class="action-btn action-edit"
title="Edit Homework"
>

<i class="fa-solid fa-pen"></i>

</a>


<a
href="delete.php?id=<?php echo $row['id']; ?>"
class="action-btn action-delete"
title="Delete Homework"
onclick="return confirm('Delete this Homework?');"
>

<i class="fa-solid fa-trash"></i>

</a>


<a
href="views.php?id=<?php echo $row['id']; ?>"
class="action-btn action-view"
title="View Homework"
>

<i class="fa-solid fa-eye"></i>

</a>


</div>

</td>


</tr>


<?php

}

}

?>


</tbody>

</table>

</div>

</div>


<!--=================================================
BOTTOM CARDS
==================================================-->

<div class="row g-3 mt-1">


<div class="col-12 col-lg-6">


<div class="premium-card bottom-card">


<div class="premium-card-header">

<h5 class="premium-card-title">

<i class="fa-solid fa-bolt text-warning"></i>

&nbsp; Quick Actions

</h5>

</div>


<div class="p-3">


<div class="d-grid gap-2">


<a
href="add.php"
class="quick-action"
>

<span class="quick-icon">

<i class="fa-solid fa-plus"></i>

</span>

<span>

Add New Homework

</span>

<i class="fa-solid fa-chevron-right ms-auto"></i>

</a>


<a
href="views.php"
class="quick-action"
>

<span class="quick-icon">

<i class="fa-solid fa-eye"></i>

</span>

<span>

Homework Report

</span>

<i class="fa-solid fa-chevron-right ms-auto"></i>

</a>


</div>

</div>

</div>


</div>


<div class="col-12 col-lg-6">


<div class="premium-card bottom-card">


<div class="premium-card-header">

<h5 class="premium-card-title">

<i class="fa-solid fa-circle-info text-primary"></i>

&nbsp; System Information

</h5>

</div>


<div class="px-3 pb-2">


<div class="info-row">

<span class="info-label">

Total Homework

</span>

<span class="info-value">

<?php echo $totalHomework; ?>

</span>

</div>


<div class="info-row">

<span class="info-label">

Today's Homework

</span>

<span class="info-value">

<?php echo $todayHomework; ?>

</span>

</div>


<div class="info-row">

<span class="info-label">

Total Subjects

</span>

<span class="info-value">

<?php echo $totalSubjects; ?>

</span>

</div>


<div class="info-row">

<span class="info-label">

Updated

</span>

<span class="info-value">

<?php echo date("d M Y"); ?>

</span>

</div>


</div>

</div>


</div>


</div>


</div>

</div>


<script
src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>


</body>

</html>