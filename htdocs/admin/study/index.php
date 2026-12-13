<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()==PHP_SESSION_NONE){
    session_start();
}

if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

/*=========================================
TOTAL FILES
=========================================*/

$totalFiles=$conn->query("
SELECT COUNT(*)
FROM study_material
")->fetchColumn();

/*=========================================
TOTAL SUBJECTS
=========================================*/

$totalSubjects=$conn->query("
SELECT COUNT(DISTINCT subject)
FROM study_material
")->fetchColumn();

/*=========================================
TOTAL FOLDERS
=========================================*/

$totalFolders=$conn->query("
SELECT COUNT(DISTINCT folder_name)
FROM study_material
WHERE folder_name IS NOT NULL
AND folder_name!=''
")->fetchColumn();

/*=========================================
RECENT FILES
=========================================*/

$recent=$conn->query("
SELECT
title,
subject,
folder_name,
created_at
FROM study_material
ORDER BY created_at DESC
LIMIT 5
");

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
name="viewport"
content="width=device-width,initial-scale=1">

<title>

Study Material Dashboard

</title>

<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet">

<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link
rel="stylesheet"
href="../assets/css/admin.css">

<style>

body{

background:#eef3fb;

}

.dashboard-card{

border:none;

border-radius:18px;

box-shadow:0 5px 18px rgba(0,0,0,.08);

transition:.3s;

}

.dashboard-card:hover{

transform:translateY(-5px);

}

.icon-box{

width:65px;

height:65px;

border-radius:15px;

display:flex;

align-items:center;

justify-content:center;

font-size:28px;

color:#fff;

}

.bg-blue{

background:#0d6efd;

}

.bg-green{

background:#198754;

}

.bg-orange{

background:#fd7e14;

}

.bg-purple{

background:#6f42c1;

}

.section-title{

font-weight:700;

color:#0d6efd;

}

</style>

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid mt-4">

<div class="d-flex justify-content-between align-items-center mb-4">

<div>

<h2 class="fw-bold">

<i class="fa-solid fa-book-open text-primary"></i>

Study Material Dashboard

</h2>

<p class="text-muted mb-0">

Manage Subjects, Folders and Study Materials

</p>

</div>

<div>

<a
href="upload.php"
class="btn btn-primary">

<i class="fa-solid fa-cloud-arrow-up"></i>

Upload Material

</a>

<a
href="folders.php"
class="btn btn-success">

<i class="fa-solid fa-folder-plus"></i>

Manage Folders

</a>

</div>

</div>

<div class="row">
<!-- =========================
STATISTICS CARDS
========================= -->

<div class="col-xl-4 col-md-6 mb-4">

<div class="card dashboard-card">

<div class="card-body">

<div class="d-flex justify-content-between align-items-center">

<div>

<h6 class="text-muted">

Total Materials

</h6>

<h2>

<?php echo $totalFiles; ?>

</h2>

</div>

<div class="icon-box bg-blue">

<i class="fa-solid fa-file-pdf"></i>

</div>

</div>

</div>

</div>

</div>

<div class="col-xl-4 col-md-6 mb-4">

<div class="card dashboard-card">

<div class="card-body">

<div class="d-flex justify-content-between align-items-center">

<div>

<h6 class="text-muted">

Subjects

</h6>

<h2>

<?php echo $totalSubjects; ?>

</h2>

</div>

<div class="icon-box bg-green">

<i class="fa-solid fa-book"></i>

</div>

</div>

</div>

</div>

</div>

<div class="col-xl-4 col-md-6 mb-4">

<div class="card dashboard-card">

<div class="card-body">

<div class="d-flex justify-content-between align-items-center">

<div>

<h6 class="text-muted">

Folders

</h6>

<h2>

<?php echo $totalFolders; ?>

</h2>

</div>

<div class="icon-box bg-orange">

<i class="fa-solid fa-folder"></i>

</div>

</div>

</div>

</div>

</div>

</div>

<h4 class="section-title mb-4">

<i class="fa-solid fa-folder-tree"></i>

Subjects

</h4>

<div class="row">

<?php

$subjects=[
"Mathematics",
"Science",
"English",
"Hindi",
"Social Science",
"Computer",
"Physics",
"Chemistry",
"Biology",
"History",
"Geography",
"Political Science",
"Economics",
"Business Studies",
"Accountancy"
];

$colors=[
"primary",
"success",
"warning",
"danger",
"info",
"secondary"
];

$i=0;

$countStmt=$conn->prepare("

SELECT COUNT(*)

FROM study_material

WHERE subject=?

");

foreach($subjects as $subject){

$countStmt->execute([$subject]);

$total=$countStmt->fetchColumn();

$color=$colors[$i%count($colors)];

?>

<div class="col-xl-3 col-lg-4 col-md-6 mb-4">

<a
href="folders.php?subject=<?php echo urlencode($subject); ?>"
style="text-decoration:none;">

<div class="card dashboard-card">

<div class="card-body text-center">

<i class="fa-solid fa-folder-open fa-3x text-<?php echo $color; ?> mb-3"></i>

<h5 class="text-dark">

<?php echo htmlspecialchars($subject); ?>

</h5>

<p class="text-muted">

<?php echo $total; ?> Materials

</p>

</div>

</div>

</a>

</div>

<?php

$i++;

}

?>

</div>

<hr class="my-4">

<h4 class="section-title">

<i class="fa-solid fa-clock"></i>

Recent Uploads

</h4>

<div class="card dashboard-card">

<div class="card-body">

<table class="table table-hover">

<thead>

<tr>

<th>Title</th>

<th>Subject</th>

<th>Folder</th>

<th>Date</th>

</tr>

</thead>

<tbody>

<?php

while($row=$recent->fetch(PDO::FETCH_ASSOC)){

?>

<tr>

<td>

<?php echo htmlspecialchars($row['title']); ?>

</td>

<td>

<?php echo htmlspecialchars($row['subject']); ?>

</td>

<td>

<?php

echo ($row['folder_name']=="")?

"-":

htmlspecialchars($row['folder_name']);

?>

</td>

<td>

<?php echo date("d M Y",strtotime($row['created_at'])); ?>

</td>

</tr>

<?php

}

?>

</tbody>

</table>

</div>

</div>

<div class="row mt-4">
<!-- =========================
QUICK ACTIONS
========================= -->

<div class="col-lg-6 mb-4">

<div class="card dashboard-card">

<div class="card-header bg-white">

<h5 class="mb-0">

<i class="fa-solid fa-bolt text-warning"></i>

Quick Actions

</h5>

<div>

<a
href="upload.php"
class="btn btn-primary">

<i class="fa-solid fa-cloud-arrow-up"></i>

Upload Material

</a>

</div>

</div>

</div>

</div>

<!-- =========================
SYSTEM INFORMATION
========================= -->

<div class="col-lg-6 mb-4">

<div class="card dashboard-card">

<div class="card-header bg-white">

<h5 class="mb-0">

<i class="fa-solid fa-circle-info text-primary"></i>

System Information

</h5>

</div>

<div class="card-body">

<table class="table table-borderless mb-0">

<tr>

<th>Total Materials</th>

<td><?php echo $totalFiles; ?></td>

</tr>

<tr>

<th>Total Subjects</th>

<td><?php echo $totalSubjects; ?></td>

</tr>

<tr>

<th>Total Folders</th>

<td><?php echo $totalFolders; ?></td>

</tr>

<tr>

<th>Last Updated</th>

<td><?php echo date("d M Y"); ?></td>

</tr>

</table>

</div>

</div>

</div>

</div>

</div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>