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
GET SUBJECT
=========================================*/

$subject=trim($_GET['subject'] ?? '');

if($subject==''){
    header("Location:index.php");
    exit;
}

/*=========================================
TOTAL FOLDERS
=========================================*/

$totalFolders=$conn->prepare("

SELECT COUNT(DISTINCT folder_name)

FROM study_material

WHERE subject=?
AND folder_name IS NOT NULL
AND folder_name!=''

");

$totalFolders->execute([$subject]);

$totalFolderCount=$totalFolders->fetchColumn();

/*=========================================
TOTAL FILES
=========================================*/

$totalFiles=$conn->prepare("

SELECT COUNT(*)

FROM study_material

WHERE subject=?

");

$totalFiles->execute([$subject]);

$totalFileCount=$totalFiles->fetchColumn();

/*=========================================
LOAD FOLDERS
=========================================*/

$stmt=$conn->prepare("

SELECT

folder_name,

COUNT(*) total

FROM study_material

WHERE subject=?
AND folder_name IS NOT NULL
AND folder_name!=''

GROUP BY folder_name

ORDER BY folder_name ASC

");

$stmt->execute([$subject]);

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width,initial-scale=1">

<title>

<?php echo htmlspecialchars($subject); ?>

Folders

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

.card-box{

border:none;

border-radius:18px;

box-shadow:0 5px 18px rgba(0,0,0,.08);

}

.folder-card{

border:none;

border-radius:18px;

transition:.25s;

cursor:pointer;

box-shadow:0 5px 15px rgba(0,0,0,.08);

}

.folder-card:hover{

transform:translateY(-6px);

}

.folder-icon{

font-size:65px;

color:#ffc107;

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

<h2>

<i class="fa-solid fa-folder-open text-warning"></i>

<?php echo htmlspecialchars($subject); ?>

</h2>

<p class="text-muted">

Manage Subject Folders

</p>

</div>

<div>

<a
href="upload.php?subject=<?php echo urlencode($subject); ?>"
class="btn btn-primary">

<i class="fa-solid fa-cloud-arrow-up"></i>

Upload Material

</a>

<a
href="index.php"
class="btn btn-secondary">

<i class="fa-solid fa-arrow-left"></i>

Back

</a>

</div>

</div>

<div class="row">
<!-- =========================
STATISTICS
========================= -->

<div class="col-lg-6 mb-4">

<div class="card card-box">

<div class="card-body d-flex justify-content-between align-items-center">

<div>

<h6 class="text-muted">

Total Folders

</h6>

<h2>

<?php echo $totalFolderCount; ?>

</h2>

</div>

<div>

<i class="fa-solid fa-folder-tree fa-4x text-warning"></i>

</div>

</div>

</div>

</div>

<div class="col-lg-6 mb-4">

<div class="card card-box">

<div class="card-body d-flex justify-content-between align-items-center">

<div>

<h6 class="text-muted">

Total Files

</h6>

<h2>

<?php echo $totalFileCount; ?>

</h2>

</div>

<div>

<i class="fa-solid fa-file-pdf fa-4x text-danger"></i>

</div>

</div>

</div>

</div>

<!-- =========================
CREATE NEW FOLDER CARD
========================= -->

<div class="col-xl-3 col-lg-4 col-md-6 mb-4">

<div class="card folder-card border-primary">

<div class="card-body text-center">

<div class="folder-icon text-primary">

<i class="fa-solid fa-folder-plus"></i>

</div>

<h5 class="mt-3">

Create Folder

</h5>

<p class="text-muted">

Create a new folder inside

<b><?php echo htmlspecialchars($subject); ?></b>

</p>

<a

href="upload.php?subject=<?php echo urlencode($subject); ?>"

class="btn btn-primary">

<i class="fa-solid fa-plus"></i>

New Folder

</a>

</div>

</div>

</div>

<!-- =========================
ALL FOLDERS
========================= -->

<?php

$colors=[

"warning",

"primary",

"success",

"danger",

"info",

"secondary"

];

$i=0;

while($row=$stmt->fetch(PDO::FETCH_ASSOC)){

$color=$colors[$i%count($colors)];

?>

<div class="col-xl-3 col-lg-4 col-md-6 mb-4">

<a

href="materials.php?subject=<?php echo urlencode($subject); ?>&folder=<?php echo urlencode($row['folder_name']); ?>"

style="text-decoration:none;">

<div class="card folder-card">

<div class="card-body text-center">

<div class="folder-icon text-<?php echo $color; ?>">

<i class="fa-solid fa-folder"></i>

</div>

<h5 class="mt-3 text-dark">

<?php echo htmlspecialchars($row['folder_name']); ?>

</h5>

<p class="text-muted">

<?php echo $row['total']; ?>

Files

</p>

<span class="btn btn-outline-primary btn-sm">

Open Folder

</span>

</div>

</div>

</a>

</div>

<?php

$i++;

}

?>
<!-- =========================
NO FOLDER FOUND
========================= -->

<?php

if($totalFolderCount==0){

?>

<div class="col-12">

<div class="card card-box">

<div class="card-body text-center py-5">

<i class="fa-solid fa-folder-open fa-5x text-warning mb-4"></i>

<h3>

No Folder Available

</h3>

<p class="text-muted">

There are no folders in

<b><?php echo htmlspecialchars($subject); ?></b>

Create your first folder and upload study materials.

</p>

<a
href="upload.php?subject=<?php echo urlencode($subject); ?>"
class="btn btn-primary btn-lg">

<i class="fa-solid fa-folder-plus"></i>

Create First Folder

</a>

</div>

</div>

</div>

<?php

}

?>

</div>

<hr class="my-4">

<!-- =========================
RECENT MATERIALS
========================= -->

<h4 class="mb-4">

<i class="fa-solid fa-clock text-primary"></i>

Recent Uploads

</h4>

<div class="card card-box">

<div class="card-body">

<table class="table table-hover align-middle">

<thead class="table-light">

<tr>

<th>Title</th>

<th>Folder</th>

<th>Date</th>

</tr>

</thead>

<tbody>

<?php

$recent=$conn->prepare("

SELECT

title,
folder_name,
created_at

FROM study_material

WHERE subject=?

ORDER BY created_at DESC

LIMIT 5

");

$recent->execute([$subject]);

while($file=$recent->fetch(PDO::FETCH_ASSOC)){

?>

<tr>

<td>

<i class="fa-solid fa-file-pdf text-danger"></i>

<?php echo htmlspecialchars($file['title']); ?>

</td>

<td>

<?php

echo $file['folder_name']==''

? "-"

: htmlspecialchars($file['folder_name']);

?>

</td>

<td>

<?php

echo date("d M Y",strtotime($file['created_at']));

?>

</td>

</tr>

<?php

}

?>

</tbody>

</table>

</div>

</div>

<div class="mt-4">

<a
href="index.php"
class="btn btn-secondary">

<i class="fa-solid fa-arrow-left"></i>

Back to Dashboard

</a>

<a
href="upload.php?subject=<?php echo urlencode($subject); ?>"
class="btn btn-primary">

<i class="fa-solid fa-cloud-arrow-up"></i>

Upload Material

</a>

</div>

</div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>