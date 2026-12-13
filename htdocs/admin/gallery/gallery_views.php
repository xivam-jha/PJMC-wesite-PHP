<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

session_start();

if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

/* =========================================================
   CREATE VIEW HISTORY TABLE IF NEEDED
========================================================= */

$conn->exec("
CREATE TABLE IF NOT EXISTS gallery_view_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id INT NOT NULL,
    album_id INT NOT NULL,
    opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_student_id (student_id),
    KEY idx_album_id (album_id),
    KEY idx_opened_at (opened_at)
) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci
");

function h($value){
    return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
}

/* =========================================================
   FILTERS
========================================================= */

$filter = $_GET['filter'] ?? 'all';

$allowedFilters = [
    'all',
    'today',
    'yesterday',
    'week',
    'month'
];

if(!in_array($filter,$allowedFilters,true)){
    $filter='all';
}

$whereParts = [];
$params = [];

/* Date filter */
switch($filter){

    case 'today':
        $whereParts[] = "DATE(gvh.opened_at)=CURDATE()";
        break;

    case 'yesterday':
        $whereParts[] = "DATE(gvh.opened_at)=DATE_SUB(CURDATE(),INTERVAL 1 DAY)";
        break;

    case 'week':
        $whereParts[] = "gvh.opened_at >= DATE_SUB(NOW(),INTERVAL 7 DAY)";
        break;

    case 'month':
        $whereParts[] = "gvh.opened_at >= DATE_SUB(NOW(),INTERVAL 30 DAY)";
        break;
}

/* Student search */
$studentSearch = trim((string)($_GET['student'] ?? ''));

if($studentSearch !== ''){

    if(ctype_digit($studentSearch)){

        $whereParts[] = "gvh.student_id = ?";
        $params[] = (int)$studentSearch;

    }else{

        $whereParts[] = "s.student_name LIKE ?";
        $params[] = "%".$studentSearch."%";

    }
}

/* Album filter */
$albumSearch = trim((string)($_GET['album'] ?? ''));

if($albumSearch !== ''){

    $whereParts[] = "ga.title = ?";
    $params[] = $albumSearch;
}

$where = '';

if(!empty($whereParts)){
    $where = "WHERE " . implode(" AND ",$whereParts);
}

/* =========================================================
   FILTER OPTIONS
========================================================= */

$studentOptions=[];

try{

    $studentOptions=$conn->query("
        SELECT DISTINCT
            s.id,
            s.student_name,
            s.class,
            s.section
        FROM students s
        INNER JOIN gallery_view_history gvh
            ON gvh.student_id=s.id
        ORDER BY s.student_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

}catch(Throwable $e){

    $studentOptions=[];

}

$albumOptions=[];

try{

    $albumOptions=$conn->query("
        SELECT DISTINCT
            ga.id,
            ga.title
        FROM gallery_albums ga
        INNER JOIN gallery_view_history gvh
            ON gvh.album_id=ga.id
        ORDER BY ga.title ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

}catch(Throwable $e){

    $albumOptions=[];

}

/* =========================================================
   DAILY STUDENT SUMMARY
   ONE ROW = ONE STUDENT + ONE DATE
   Count = total times the student opened albums on that date.
========================================================= */

$rows=[];

$dailySql="
SELECT
    s.id AS student_id,
    s.student_name,
    s.admission_no,
    s.class,
    s.section,
    DATE(gvh.opened_at) AS view_date,
    COUNT(*) AS view_count,
    MAX(gvh.opened_at) AS last_opened
FROM gallery_view_history gvh
INNER JOIN students s
    ON s.id=gvh.student_id
INNER JOIN gallery_albums ga
    ON ga.id=gvh.album_id
$where
GROUP BY
    s.id,
    s.student_name,
    s.admission_no,
    s.class,
    s.section,
    DATE(gvh.opened_at)
ORDER BY
    view_date DESC,
    view_count DESC,
    s.student_name ASC
LIMIT 1000
";

$stmt=$conn->prepare($dailySql);
$stmt->execute($params);
$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);

$totalDailyRows=count($rows);

/*
 * Total individual openings for the selected filter.
 */
$totalViews=0;

try{

    $countStmt=$conn->prepare("
        SELECT COUNT(*)
        FROM gallery_view_history gvh
        INNER JOIN students s
            ON s.id=gvh.student_id
        INNER JOIN gallery_albums ga
            ON ga.id=gvh.album_id
        $where
    ");

    $countStmt->execute($params);
    $totalViews=(int)$countStmt->fetchColumn();

}catch(Throwable $e){

    $totalViews=0;

}

/* Unique students in selected filter */
$uniqueStudents=[];

foreach($rows as $row){
    $uniqueStudents[(int)$row['student_id']]=true;
}

/* =========================================================
   STUDENT-WISE SUMMARY
========================================================= */

$studentSummary=[];

$stmtStudentSummary=$conn->prepare("
SELECT
    gvh.student_id,
    s.student_name,
    s.admission_no,
    s.class,
    s.section,
    COUNT(*) AS total_views,
    COUNT(DISTINCT DATE(gvh.opened_at)) AS active_days,
    MAX(gvh.opened_at) AS last_opened
FROM gallery_view_history gvh
INNER JOIN students s
    ON s.id=gvh.student_id
INNER JOIN gallery_albums ga
    ON ga.id=gvh.album_id
$where
GROUP BY
    gvh.student_id,
    s.student_name,
    s.admission_no,
    s.class,
    s.section
ORDER BY total_views DESC, s.student_name ASC
");

$stmtStudentSummary->execute($params);
$studentSummary=$stmtStudentSummary->fetchAll(PDO::FETCH_ASSOC);

/* =========================================================
   ALBUM-WISE SUMMARY
========================================================= */

$albumSummary=[];

$stmtAlbumSummary=$conn->prepare("
SELECT
    gvh.album_id,
    ga.title AS album_title,
    COUNT(*) AS total_views,
    COUNT(DISTINCT gvh.student_id) AS unique_students,
    MAX(gvh.opened_at) AS last_opened
FROM gallery_view_history gvh
INNER JOIN students s
    ON s.id=gvh.student_id
INNER JOIN gallery_albums ga
    ON ga.id=gvh.album_id
$where
GROUP BY
    gvh.album_id,
    ga.title
ORDER BY total_views DESC, ga.title ASC
");

$stmtAlbumSummary->execute($params);
$albumSummary=$stmtAlbumSummary->fetchAll(PDO::FETCH_ASSOC);

/* =========================================================
   TODAY TOTAL
========================================================= */

$todayCount=0;

try{

    $todayCount=(int)$conn->query("
        SELECT COUNT(*)
        FROM gallery_view_history
        WHERE DATE(opened_at)=CURDATE()
    ")->fetchColumn();

}catch(Throwable $e){

    $todayCount=0;

}

$filterLabels=[
    'all'=>'सभी',
    'today'=>'आज',
    'yesterday'=>'कल',
    'week'=>'पिछले 7 दिन',
    'month'=>'पिछले 30 दिन'
];

$filterLabel=$filterLabels[$filter] ?? 'सभी';

?>
<!doctype html>
<html lang="hi">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">

<title>Gallery View History</title>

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
    background:#f4f7fb;
}

.views-card{
    border:0;
    border-radius:18px;
    box-shadow:0 10px 28px rgba(15,23,42,.08);
}

.stat-box{
    border:0;
    border-radius:16px;
    padding:18px;
    background:#fff;
    box-shadow:0 8px 22px rgba(15,23,42,.06);
}

.stat-icon{
    width:45px;
    height:45px;
    border-radius:13px;
    display:flex;
    align-items:center;
    justify-content:center;
    color:#fff;
    font-size:18px;
}

.filter-bar{
    display:flex;
    flex-wrap:wrap;
    gap:8px;
}

.filter-btn{
    text-decoration:none;
    border-radius:10px;
    padding:8px 13px;
    font-size:12px;
    font-weight:800;
}

.filter-form{
    display:grid;
    grid-template-columns:1fr 1fr auto;
    gap:10px;
    align-items:end;
}

.filter-field label{
    display:block;
    margin-bottom:6px;
    color:#64748b;
    font-size:11px;
    font-weight:800;
}

.filter-field input,
.filter-field select{
    width:100%;
    min-height:42px;
    border:1px solid #dbe4f0;
    border-radius:11px;
    padding:8px 11px;
    background:#fff;
    outline:none;
}

.filter-field input:focus,
.filter-field select:focus{
    border-color:#2563eb;
    box-shadow:0 0 0 3px rgba(37,99,235,.10);
}

.summary-tabs{
    display:flex;
    gap:8px;
    flex-wrap:wrap;
}

.summary-tab{
    border:0;
    border-radius:10px;
    padding:8px 13px;
    background:#eef2ff;
    color:#4338ca;
    font-size:12px;
    font-weight:900;
}

.summary-tab.active{
    background:#2563eb;
    color:#fff;
}

.table td,
.table th{
    vertical-align:middle;
}

.student-name{
    font-weight:800;
    color:#0f172a;
}

.muted{
    color:#64748b;
    font-size:11px;
}

.time-badge{
    display:inline-block;
    padding:6px 9px;
    border-radius:9px;
    background:#eff6ff;
    color:#1d4ed8;
    font-size:11px;
    font-weight:800;
    white-space:nowrap;
}

.count-badge{
    display:inline-flex;
    min-width:36px;
    height:30px;
    padding:0 9px;
    align-items:center;
    justify-content:center;
    border-radius:10px;
    background:#2563eb;
    color:#fff;
    font-size:12px;
    font-weight:900;
}

.rank-badge{
    min-width:30px;
    height:30px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    border-radius:10px;
    background:#eef2ff;
    color:#4338ca;
    font-size:11px;
    font-weight:900;
}

.date-badge{
    display:inline-block;
    padding:7px 10px;
    border-radius:10px;
    background:#f1f5f9;
    color:#334155;
    font-size:11px;
    font-weight:800;
    white-space:nowrap;
}

.empty-state{
    padding:60px 20px;
    text-align:center;
    color:#64748b;
}

@media(max-width:768px){

    .filter-form{
        grid-template-columns:1fr;
    }

    .filter-bar{
        width:100%;
    }

    .filter-btn{
        flex:1 1 auto;
        text-align:center;
    }

    .table{
        min-width:920px;
    }

}

</style>

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid mt-4">

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

<div>

<h3 class="mb-1">

<i class="fa-solid fa-chart-line text-primary"></i>

Gallery View History

</h3>

<div class="text-muted small">

PJMC Student Gallery Function

</div>

</div>

<a
href="index.php"
class="btn btn-secondary">

<i class="fa-solid fa-arrow-left"></i>

Gallery

</a>

</div>


<!-- =====================================================
     STATS
===================================================== -->

<div class="row g-3 mb-4">

<div class="col-md-4">

<div class="stat-box h-100">

<div class="d-flex align-items-center gap-3">

<div
class="stat-icon"
style="background:#2563eb;">

<i class="fa-solid fa-eye"></i>

</div>

<div>

<div class="muted">
<?php echo h($filterLabel); ?> Individual Opens
</div>

<div class="fs-4 fw-bold">
<?php echo $totalViews; ?>
</div>

</div>

</div>

</div>

</div>

<div class="col-md-4">

<div class="stat-box h-100">

<div class="d-flex align-items-center gap-3">

<div
class="stat-icon"
style="background:#7c3aed;">

<i class="fa-solid fa-user-group"></i>

</div>

<div>

<div class="muted">Unique Students</div>

<div class="fs-4 fw-bold">
<?php echo count($uniqueStudents); ?>
</div>

</div>

</div>

</div>

</div>

<div class="col-md-4">

<div class="stat-box h-100">

<div class="d-flex align-items-center gap-3">

<div
class="stat-icon"
style="background:#16a34a;">

<i class="fa-solid fa-calendar-day"></i>

</div>

<div>

<div class="muted">Today's Views</div>

<div class="fs-4 fw-bold">
<?php echo $todayCount; ?>
</div>

</div>

</div>

</div>

</div>

</div>


<!-- =====================================================
     FILTERS
===================================================== -->

<div class="card views-card mb-4">

<div class="card-body">

<div class="filter-bar mb-3">

<a
href="gallery_views.php?filter=all"
class="filter-btn <?php echo $filter==='all'?'btn btn-primary':'btn btn-outline-secondary'; ?>">
सभी
</a>

<a
href="gallery_views.php?filter=today"
class="filter-btn <?php echo $filter==='today'?'btn btn-primary':'btn btn-outline-secondary'; ?>">
आज
</a>

<a
href="gallery_views.php?filter=yesterday"
class="filter-btn <?php echo $filter==='yesterday'?'btn btn-primary':'btn btn-outline-secondary'; ?>">
कल
</a>

<a
href="gallery_views.php?filter=week"
class="filter-btn <?php echo $filter==='week'?'btn btn-primary':'btn btn-outline-secondary'; ?>">
पिछले 7 दिन
</a>

<a
href="gallery_views.php?filter=month"
class="filter-btn <?php echo $filter==='month'?'btn btn-primary':'btn btn-outline-secondary'; ?>">
पिछले 30 दिन
</a>

</div>

<form
method="GET"
action="gallery_views.php"
class="filter-form">

<input
type="hidden"
name="filter"
value="<?php echo h($filter); ?>">

<div class="filter-field">

<label>
Student Search / ID
</label>

<input
type="text"
name="student"
value="<?php echo h($studentSearch); ?>"
placeholder="Student name या ID">

</div>

<div class="filter-field">

<label>
Album
</label>

<select name="album">

<option value="">
सभी Albums
</option>

<?php foreach($albumOptions as $option): ?>

<option
value="<?php echo h($option['title']); ?>"
<?php echo $albumSearch === $option['title'] ? 'selected' : ''; ?>
>
<?php echo h($option['title']); ?>
</option>

<?php endforeach; ?>

</select>

</div>

<div class="d-flex gap-2">

<button
type="submit"
class="btn btn-primary"
style="min-height:42px;">

<i class="fa-solid fa-filter"></i>
Filter

</button>

<a
href="gallery_views.php"
class="btn btn-outline-secondary"
style="min-height:42px;">

Clear

</a>

</div>

</form>

</div>

</div>


<!-- =====================================================
     SUMMARY TABS
===================================================== -->

<div class="card views-card mb-4">

<div class="card-body">

<div class="summary-tabs">

<button
type="button"
class="summary-tab active"
id="tabHistory">

<i class="fa-solid fa-calendar-days"></i>
&nbsp; Daily History
</button>

<button
type="button"
class="summary-tab"
id="tabStudents">

<i class="fa-solid fa-users"></i>
&nbsp; Student-wise
</button>

<button
type="button"
class="summary-tab"
id="tabAlbums">

<i class="fa-solid fa-images"></i>
&nbsp; Album-wise
</button>

</div>

</div>

</div>


<!-- =====================================================
     DAILY HISTORY
===================================================== -->

<div
class="card views-card mb-4"
id="historyPanel">

<div class="card-header bg-dark text-white">

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

<h5 class="mb-0">

<i class="fa-solid fa-calendar-days"></i>

Student Daily Gallery History

</h5>

<span class="small">

<?php echo $totalDailyRows; ?> Daily Rows

</span>

</div>

</div>

<div class="card-body p-0">

<?php if(empty($rows)): ?>

<div class="empty-state">

<i class="fa-regular fa-eye-slash fa-3x mb-3"></i>

<h5>इस filter में कोई Gallery View नहीं मिला।</h5>

<p class="mb-0">
Student जब album खोलेगा, उसी date पर उसकी एक row बनेगी।
</p>

</div>

<?php else: ?>

<div class="table-responsive">

<table class="table table-hover mb-0">

<thead class="table-light">

<tr>

<th>#</th>
<th>Student</th>
<th>Class</th>
<th>Date</th>
<th class="text-center">Total Visit</th>
<th>Last Opened</th>

</tr>

</thead>

<tbody>

<?php foreach($rows as $i=>$row): ?>

<?php
$lastStamp=strtotime($row['last_opened']);

$classText=trim((string)$row['class']);

if(!empty($row['section'])){
    $classText .=
        " - ".
        trim((string)$row['section']);
}

$dateStamp=strtotime($row['view_date']);
?>

<tr>

<td>
<?php echo $i+1; ?>
</td>

<td>

<div class="student-name">
<?php echo h($row['student_name']); ?>
</div>

<div class="muted">

ID: #<?php echo (int)$row['student_id']; ?>

<?php if(!empty($row['admission_no'])): ?>
&nbsp; | &nbsp;
Adm: <?php echo h($row['admission_no']); ?>
<?php endif; ?>

</div>

</td>

<td>
<?php echo h($classText); ?>
</td>

<td>

<span class="date-badge">

<?php
echo $dateStamp
    ? date('d-m-Y',$dateStamp)
    : h($row['view_date']);
?>

</span>

</td>

<td class="text-center">

<span class="count-badge">
<?php echo (int)$row['view_count']; ?>
</span>

</td>

<td>

<span class="time-badge">

<?php
echo $lastStamp
    ? date('h:i:s A',$lastStamp)
    : '';
?>

</span>

</td>

</tr>

<?php endforeach; ?>

</tbody>

</table>

</div>

<?php endif; ?>

</div>

</div>


<!-- =====================================================
     STUDENT SUMMARY
===================================================== -->

<div
class="card views-card mb-4"
id="studentsPanel"
style="display:none;">

<div class="card-header bg-dark text-white">

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

<h5 class="mb-0">

<i class="fa-solid fa-ranking-star"></i>

Student-wise Gallery Views

</h5>

<span class="small">

<?php echo count($studentSummary); ?> Students

</span>

</div>

</div>

<div class="card-body p-0">

<?php if(empty($studentSummary)): ?>

<div class="empty-state">

<i class="fa-solid fa-user-slash fa-3x mb-3"></i>

<h5>कोई Student View नहीं मिला।</h5>

</div>

<?php else: ?>

<div class="table-responsive">

<table class="table table-hover mb-0">

<thead class="table-light">

<tr>

<th>#</th>
<th>Student</th>
<th>Class</th>
<th class="text-center">Total Views</th>
<th class="text-center">Active Days</th>
<th>Last Opened</th>

</tr>

</thead>

<tbody>

<?php foreach($studentSummary as $index=>$item): ?>

<?php
$classText=trim((string)$item['class']);

if(!empty($item['section'])){
    $classText .= " - ".trim((string)$item['section']);
}

$lastStamp=strtotime($item['last_opened']);
?>

<tr>

<td>

<span class="rank-badge">
<?php echo $index+1; ?>
</span>

</td>

<td>

<div class="student-name">
<?php echo h($item['student_name']); ?>
</div>

<div class="muted">

ID: #<?php echo (int)$item['student_id']; ?>

<?php if(!empty($item['admission_no'])): ?>
&nbsp; | &nbsp;
Adm: <?php echo h($item['admission_no']); ?>
<?php endif; ?>

</div>

</td>

<td>
<?php echo h($classText); ?>
</td>

<td class="text-center">

<span class="count-badge">
<?php echo (int)$item['total_views']; ?>
</span>

</td>

<td class="text-center">

<span class="badge bg-secondary">
<?php echo (int)$item['active_days']; ?>
</span>

</td>

<td>

<?php
echo $lastStamp
    ? date('d-m-Y h:i:s A',$lastStamp)
    : h($item['last_opened']);
?>

</td>

</tr>

<?php endforeach; ?>

</tbody>

</table>

</div>

<?php endif; ?>

</div>

</div>


<!-- =====================================================
     ALBUM SUMMARY
===================================================== -->

<div
class="card views-card"
id="albumsPanel"
style="display:none;">

<div class="card-header bg-dark text-white">

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

<h5 class="mb-0">

<i class="fa-solid fa-images"></i>

Album-wise Gallery Views

</h5>

<span class="small">

<?php echo count($albumSummary); ?> Albums

</span>

</div>

</div>

<div class="card-body p-0">

<?php if(empty($albumSummary)): ?>

<div class="empty-state">

<i class="fa-regular fa-images fa-3x mb-3"></i>

<h5>कोई Album View नहीं मिला।</h5>

</div>

<?php else: ?>

<div class="table-responsive">

<table class="table table-hover mb-0">

<thead class="table-light">

<tr>

<th>#</th>
<th>Album</th>
<th class="text-center">Total Views</th>
<th class="text-center">Unique Students</th>
<th>Last Opened</th>

</tr>

</thead>

<tbody>

<?php foreach($albumSummary as $index=>$item): ?>

<?php
$lastStamp=strtotime($item['last_opened']);
?>

<tr>

<td>

<span class="rank-badge">
<?php echo $index+1; ?>
</span>

</td>

<td>

<strong>
<?php echo h($item['album_title']); ?>
</strong>

<div class="muted">
Album ID: #<?php echo (int)$item['album_id']; ?>
</div>

</td>

<td class="text-center">

<span class="count-badge">
<?php echo (int)$item['total_views']; ?>
</span>

</td>

<td class="text-center">

<span class="badge bg-primary">
<?php echo (int)$item['unique_students']; ?>
</span>

</td>

<td>

<?php
echo $lastStamp
    ? date('d-m-Y h:i:s A',$lastStamp)
    : h($item['last_opened']);
?>

</td>

</tr>

<?php endforeach; ?>

</tbody>

</table>

</div>

<?php endif; ?>

</div>

</div>

</div>

</div>


<script
src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>

<script>

(function(){

    const historyPanel=document.getElementById('historyPanel');
    const studentsPanel=document.getElementById('studentsPanel');
    const albumsPanel=document.getElementById('albumsPanel');

    const tabHistory=document.getElementById('tabHistory');
    const tabStudents=document.getElementById('tabStudents');
    const tabAlbums=document.getElementById('tabAlbums');

    function resetTabs(){

        [tabHistory,tabStudents,tabAlbums].forEach(
            function(tab){
                tab.classList.remove('active');
            }
        );

        historyPanel.style.display='none';
        studentsPanel.style.display='none';
        albumsPanel.style.display='none';

    }

    tabHistory.addEventListener('click',function(){

        resetTabs();
        tabHistory.classList.add('active');
        historyPanel.style.display='block';

    });

    tabStudents.addEventListener('click',function(){

        resetTabs();
        tabStudents.classList.add('active');
        studentsPanel.style.display='block';

    });

    tabAlbums.addEventListener('click',function(){

        resetTabs();
        tabAlbums.classList.add('active');
        albumsPanel.style.display='block';

    });

})();

</script>

</body>
</html>
