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
FILTERS
=========================================*/

$search=trim($_GET['search'] ?? '');

$class=trim($_GET['class'] ?? '');

$category=(int)($_GET['category'] ?? 0);

$sort=trim($_GET['sort'] ?? 'recent');

/*=========================================
LOAD CATEGORIES
=========================================*/

$catStmt=$conn->prepare("
SELECT *
FROM document_categories
WHERE status=1
ORDER BY category_name ASC
");

$catStmt->execute();

$categories=$catStmt->fetchAll(PDO::FETCH_ASSOC);

/*=========================================
DASHBOARD COUNTS
=========================================*/

$totalDocuments=$conn->query("
SELECT COUNT(*)
FROM documents
")->fetchColumn();

$totalStudents=$conn->query("
SELECT COUNT(DISTINCT student_id)
FROM documents
")->fetchColumn();

$totalStorage=$conn->query("
SELECT IFNULL(SUM(file_size),0)
FROM documents
")->fetchColumn();

$todayUploads=$conn->query("
SELECT COUNT(*)
FROM documents
WHERE DATE(uploaded_at)=CURDATE()
")->fetchColumn();

/*=========================================
FORMAT STORAGE
=========================================*/

function formatSize($bytes){

    if($bytes>=1073741824){
        return round($bytes/1073741824,2)." GB";
    }

    if($bytes>=1048576){
        return round($bytes/1048576,2)." MB";
    }

    if($bytes>=1024){
        return round($bytes/1024,2)." KB";
    }

    return $bytes." B";

}

?>
<!DOCTYPE html>

<html>

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>All Documents</title>

<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet">

<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

body{
background:#f5f7fb;
}

.header{
background:linear-gradient(135deg,#0d6efd,#2563eb);
color:#fff;
padding:25px;
border-radius:0 0 20px 20px;
}

.stat-card{
background:#fff;
border-radius:18px;
padding:20px;
text-align:center;
box-shadow:0 5px 18px rgba(0,0,0,.08);
transition:.3s;
}

.stat-card:hover{
transform:translateY(-4px);
}

.stat-icon{
font-size:40px;
margin-bottom:10px;
}

.stat-value{
font-size:28px;
font-weight:bold;
}

.filter-card{
background:#fff;
border-radius:18px;
padding:20px;
margin-top:25px;
box-shadow:0 5px 18px rgba(0,0,0,.08);
}

.table-card{
background:#fff;
border-radius:18px;
padding:20px;
margin-top:25px;
box-shadow:0 5px 18px rgba(0,0,0,.08);
}

</style>

</head>

<body>

<div class="header">

<div class="container">

<h2>

<i class="fa-solid fa-folder-open"></i>

All Documents

</h2>

<p class="mb-0">

Manage Student Documents & Storage

</p>

</div>

</div>

<div class="container py-4">
<?php

if(isset($_GET['success'])){

echo '

<div class="alert alert-success alert-dismissible fade show">

<i class="fa-solid fa-circle-check"></i>

Document Uploaded Successfully.

<button
type="button"
class="btn-close"
data-bs-dismiss="alert">
</button>

</div>

';

}

if(isset($_GET['delete'])){

echo '

<div class="alert alert-danger alert-dismissible fade show">

<i class="fa-solid fa-trash"></i>

Document Deleted Successfully.

<button
type="button"
class="btn-close"
data-bs-dismiss="alert">
</button>

</div>

';

}

?>
<div class="row">

<div class="col-md-3 mb-3">

<div class="stat-card">

<div class="stat-icon text-primary">

<i class="fa-solid fa-folder"></i>

</div>

<div class="stat-value">

<?php echo $totalDocuments; ?>

</div>

<div>Total Documents</div>

</div>

</div>

<div class="col-md-3 mb-3">

<div class="stat-card">

<div class="stat-icon text-success">

<i class="fa-solid fa-users"></i>

</div>

<div class="stat-value">

<?php echo $totalStudents; ?>

</div>

<div>Students Using Storage</div>

</div>

</div>

<div class="col-md-3 mb-3">

<div class="stat-card">

<div class="stat-icon text-warning">

<i class="fa-solid fa-hard-drive"></i>

</div>

<div class="stat-value">

<?php echo formatSize($totalStorage); ?>

</div>

<div>Total Storage</div>

</div>

</div>

<div class="col-md-3 mb-3">

<div class="stat-card">

<div class="stat-icon text-danger">

<i class="fa-solid fa-cloud-arrow-up"></i>

</div>

<div class="stat-value">

<?php echo $todayUploads; ?>

</div>

<div>Today's Upload</div>

</div>

</div>

</div>
<div class="filter-card">

<form method="get">

<div class="row">

<div class="col-md-3 mb-3">

<label class="form-label fw-bold">

Search Student

</label>

<input
type="text"
name="search"
class="form-control"
placeholder="Name / Father / Admission No"
value="<?php echo htmlspecialchars($search); ?>">

</div>

<div class="col-md-2 mb-3">

<label class="form-label fw-bold">

Class

</label>

<select
name="class"
class="form-select">

<option value="">

All

</option>

<?php
for($i=1;$i<=10;$i++){
?>

<option
value="<?php echo $i;?>"
<?php if($class==$i) echo "selected"; ?>>

<?php echo "Class ".$i;?>

</option>

<?php
}
?>

</select>

</div>

<div class="col-md-3 mb-3">

<label class="form-label fw-bold">

Category

</label>

<select
name="category"
class="form-select">

<option value="">

All Categories

</option>

<?php
foreach($categories as $cat){
?>

<option
value="<?php echo $cat['id'];?>"
<?php if($category==$cat['id']) echo "selected"; ?>>

<?php echo htmlspecialchars($cat['category_name']);?>

</option>

<?php
}
?>

</select>

</div>

<div class="col-md-2 mb-3">

<label class="form-label fw-bold">

Sort

</label>

<select
name="sort"
class="form-select">

<option value="recent"
<?php if($sort=="recent") echo "selected";?>>

Recent Upload

</option>

<option value="oldest"
<?php if($sort=="oldest") echo "selected";?>>

Oldest

</option>

<option value="largest"
<?php if($sort=="largest") echo "selected";?>>

Highest Storage

</option>

<option value="smallest"
<?php if($sort=="smallest") echo "selected";?>>

Lowest Storage

</option>

</select>

</div>

<div class="col-md-2 d-grid align-self-end">

<button
class="btn btn-primary">

<i class="fa-solid fa-magnifying-glass"></i>

Search

</button>

</div>

</div>

<div class="row mt-2">

<div class="col-md-12 text-end">

<a
href="all_documents.php"
class="btn btn-outline-secondary">

<i class="fa-solid fa-rotate"></i>

Reset Filters

</a>

</div>

</div>

</form>

</div>

<?php

/*=========================================
LOAD DOCUMENTS
=========================================*/

$sql="

SELECT

documents.*,

students.student_name,

students.father_name,

students.admission_no,

document_categories.category_name

FROM documents

LEFT JOIN students

ON students.id=documents.student_id

LEFT JOIN document_categories

ON document_categories.id=documents.category_id

WHERE 1=1

";

$params=[];

if($search!=""){

$sql.="

AND (

students.student_name LIKE ?

OR students.father_name LIKE ?

OR students.admission_no LIKE ?

)

";

$like="%".$search."%";

$params[]=$like;
$params[]=$like;
$params[]=$like;

}

if($class!=""){

$sql.=" AND documents.class=? ";

$params[]=$class;

}

if($category>0){

$sql.=" AND documents.category_id=? ";

$params[]=$category;

}

switch($sort){

case "largest":

$sql.=" ORDER BY file_size DESC";

break;

case "smallest":

$sql.=" ORDER BY file_size ASC";

break;

case "oldest":

$sql.=" ORDER BY uploaded_at ASC";

break;

default:

$sql.=" ORDER BY uploaded_at DESC";

}

$stmt=$conn->prepare($sql);

$stmt->execute($params);

?>

<div class="table-card">

<h4 class="mb-4">

<i class="fa-solid fa-folder-open"></i>

Documents List

</h4>
<?php

if($stmt->rowCount()==0){

echo '

<div class="alert alert-warning text-center">

<h5 class="mb-2">

<i class="fa-solid fa-folder-open"></i>

No Documents Found

</h5>

No document matched your filters.

</div>

';

}else{

?>

<div class="table-responsive">

<table class="table table-hover align-middle">

<thead class="table-dark">

<tr>

<th>#</th>

<th>Student</th>

<th>Category</th>

<th>Document</th>

<th>Size</th>

<th>Uploaded</th>

<th>Storage Used</th>

<th class="text-center">

Action

</th>

</tr>

</thead>

<tbody>

<?php

$i=1;

while($row=$stmt->fetch(PDO::FETCH_ASSOC)){

/*==========================
STUDENT STORAGE
==========================*/

$storageStmt=$conn->prepare("

SELECT IFNULL(SUM(file_size),0)

FROM documents

WHERE student_id=?

");

$storageStmt->execute([$row['student_id']]);

$studentStorage=$storageStmt->fetchColumn();

?>

<tr>

<td>

<?php echo $i++; ?>

</td>

<td>

<b>

<?php echo htmlspecialchars($row['student_name']); ?>

</b>

<br>

<small>

<?php echo htmlspecialchars($row['admission_no']); ?>

</small>

</td>

<td>

<span class="badge bg-primary">

<?php echo htmlspecialchars($row['category_name']); ?>

</span>

</td>

<td>

<i class="fa-solid fa-file"></i>

<?php echo htmlspecialchars($row['document_name']); ?>

</td>

<td>

<?php echo formatSize($row['file_size']); ?>

</td>

<td>

<?php echo date("d M Y",strtotime($row['uploaded_at'])); ?>

<br>

<small>

<?php echo date("h:i A",strtotime($row['uploaded_at'])); ?>

</small>

</td>

<td>

<b>

<?php echo formatSize($studentStorage); ?>

</b>

</td>

<td class="text-center">

<a

href="../../uploads/documents/<?php echo urlencode($row['file_name']); ?>"

target="_blank"

class="btn btn-success btn-sm">

<i class="fa-solid fa-eye"></i>

</a>

<a

href="../../uploads/documents/<?php echo urlencode($row['file_name']); ?>"

download

class="btn btn-primary btn-sm">

<i class="fa-solid fa-download"></i>

</a>

<a

href="delete_document.php?id=<?php echo $row['id']; ?>"

class="btn btn-danger btn-sm"

onclick="return confirm('Delete this document?')">

<i class="fa-solid fa-trash"></i>

</a>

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
<hr class="my-4">

<div class="row">

<!-- TOP STORAGE USERS -->

<div class="col-lg-6 mb-4">

<div class="card shadow-sm border-0">

<div class="card-header bg-primary text-white">

<i class="fa-solid fa-hard-drive"></i>

Top Storage Users

</div>

<div class="card-body">

<?php

$top=$conn->query("

SELECT

students.student_name,

students.class,

SUM(documents.file_size) AS total_storage

FROM documents

INNER JOIN students

ON students.id=documents.student_id

GROUP BY documents.student_id

ORDER BY total_storage DESC

LIMIT 10

");

if($top->rowCount()>0){

?>

<table class="table table-sm table-hover">

<thead>

<tr>

<th>#</th>

<th>Student</th>

<th>Class</th>

<th>Storage</th>

</tr>

</thead>

<tbody>

<?php

$n=1;

while($r=$top->fetch(PDO::FETCH_ASSOC)){

?>

<tr>

<td><?php echo $n++; ?></td>

<td><?php echo htmlspecialchars($r['student_name']); ?></td>

<td><?php echo htmlspecialchars($r['class']); ?></td>

<td>

<b>

<?php echo formatSize($r['total_storage']); ?>

</b>

</td>

</tr>

<?php

}

?>

</tbody>

</table>

<?php

}else{

echo "<div class='alert alert-warning mb-0'>No Data Available</div>";

}

?>

</div>

</div>

</div>

<!-- RECENT UPLOADS -->

<div class="col-lg-6 mb-4">

<div class="card shadow-sm border-0">

<div class="card-header bg-success text-white">

<i class="fa-solid fa-clock"></i>

Recent Uploads

</div>

<div class="card-body">

<?php

$recent=$conn->query("

SELECT

documents.document_name,

documents.uploaded_at,

students.student_name

FROM documents

LEFT JOIN students

ON students.id=documents.student_id

ORDER BY documents.uploaded_at DESC

LIMIT 10

");

if($recent->rowCount()>0){

?>

<table class="table table-sm table-hover">

<thead>

<tr>

<th>Student</th>

<th>Document</th>

<th>Date</th>

</tr>

</thead>

<tbody>

<?php

while($r=$recent->fetch(PDO::FETCH_ASSOC)){

?>

<tr>

<td>

<?php echo htmlspecialchars($r['student_name']); ?>

</td>

<td>

<?php echo htmlspecialchars($r['document_name']); ?>

</td>

<td>

<?php echo date("d M Y",strtotime($r['uploaded_at'])); ?>

</td>

</tr>

<?php

}

?>

</tbody>

</table>

<?php

}else{

echo "<div class='alert alert-warning mb-0'>No Uploads Yet</div>";

}

?>

</div>

</div>

</div>

</div>

<div class="text-center mt-4 mb-5">

<a
href="index.php"
class="btn btn-secondary btn-lg">

<i class="fa-solid fa-arrow-left"></i>

Back to Document Dashboard

</a>

</div>

</div>

</body>

</html>