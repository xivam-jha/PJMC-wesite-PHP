<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

session_start();

if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

function h($value){
    return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
}

$q=trim($_GET['q'] ?? '');
$classFilter=trim($_GET['class'] ?? '');
$statusFilter=trim($_GET['status'] ?? '');

$where=[];
$params=[];

if($q!==''){
    $where[]="(
        student_name LIKE ?
        OR admission_no LIKE ?
        OR mobile LIKE ?
    )";
    $like='%'.$q.'%';
    $params[]=$like;
    $params[]=$like;
    $params[]=$like;
}

if($classFilter!==''){
    $where[]="class=?";
    $params[]=$classFilter;
}

if($statusFilter!==''){
    $where[]="status=?";
    $params[]=$statusFilter;
}

$whereSql=$where ? 'WHERE '.implode(' AND ',$where) : '';

$students=[];
$error='';

try{
    $sql="
        SELECT
            id,
            student_name,
            admission_no,
            class,
            roll_no,
            mobile,
            status,
            photo
        FROM students
        $whereSql
        ORDER BY student_name ASC, id ASC
        LIMIT 2000
    ";

    $stmt=$conn->prepare($sql);
    $stmt->execute($params);
    $students=$stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach($students as &$student){
        try{
            $countStmt=$conn->prepare("
                SELECT COUNT(DISTINCT gp.album_id)
                FROM gallery_permissions gp
                INNER JOIN gallery_albums ga
                    ON ga.id=gp.album_id
                WHERE gp.student_id=?
                  AND ga.visibility='student'
            ");
            $countStmt->execute([(int)$student['id']]);
            $student['personal_album_count']=(int)$countStmt->fetchColumn();
        }catch(Throwable $e){
            $student['personal_album_count']=0;
        }
    }
    unset($student);

}catch(Throwable $e){
    $error=$e->getMessage();
}

/* ==========================
   Filter options
   ========================== */

try{
    $classOptions=$conn->query("
        SELECT DISTINCT class
        FROM students
        WHERE class IS NOT NULL
          AND TRIM(class)<>''
        ORDER BY class+0 ASC, class ASC
    ")->fetchAll(PDO::FETCH_COLUMN);
}catch(Throwable $e){
    $classOptions=[];
}

try{
    $statusOptions=$conn->query("
        SELECT DISTINCT status
        FROM students
        WHERE status IS NOT NULL
          AND TRIM(status)<>''
        ORDER BY status ASC
    ")->fetchAll(PDO::FETCH_COLUMN);
}catch(Throwable $e){
    $statusOptions=[];
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Personal Student Albums</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<link rel="stylesheet" href="../assets/css/admin.css">
<style>

.student-card{
    border:none;
    border-radius:20px;
    overflow:hidden;
    box-shadow:0 10px 25px rgba(0,0,0,.07);
    height:100%;
    transition:.2s;
}

.student-card:hover{
    transform:translateY(-3px);
}

.student-photo{
    width:82px;
    height:82px;
    border-radius:18px;
    object-fit:cover;
    background:#eef2f7;
    border:3px solid #fff;
    box-shadow:0 5px 16px rgba(0,0,0,.08);
}

.student-photo-placeholder{
    width:82px;
    height:82px;
    border-radius:18px;
    display:flex;
    align-items:center;
    justify-content:center;
    background:#eef2f7;
    color:#94a3b8;
    font-size:28px;
}

.detail-label{
    font-size:11px;
    text-transform:uppercase;
    letter-spacing:.04em;
    color:#94a3b8;
}

.detail-value{
    font-weight:600;
    color:#1e293b;
    word-break:break-word;
}

.filter-card{
    border:none;
    border-radius:18px;
    box-shadow:0 8px 20px rgba(0,0,0,.06);
}

.empty-box{
    border-radius:18px;
    padding:60px 20px;
    background:#fff;
    box-shadow:0 8px 20px rgba(0,0,0,.06);
    text-align:center;
    color:#64748b;
}

</style>
</head>
<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">
<?php include("../includes/topbar.php"); ?>

<div class="container-fluid mt-4">

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
<div>
<h3 class="mb-1"><i class="fa-solid fa-user-lock text-primary"></i> Personal Albums</h3>
<p class="text-muted mb-0">Student-wise personal gallery management</p>
</div>

<a href="index.php" class="btn btn-secondary">
<i class="fa-solid fa-arrow-left"></i> Gallery
</a>
</div>

<div class="card filter-card mb-4">
<div class="card-body p-3 p-md-4">
<form method="get">
<div class="row g-2">

<div class="col-lg-5 col-md-6">
<input
    type="search"
    name="q"
    value="<?php echo h($q); ?>"
    class="form-control"
    placeholder="Student name, admission no. or mobile...">
</div>

<div class="col-lg-2 col-md-3">
<select name="class" class="form-select">
<option value="">All Classes</option>
<?php foreach($classOptions as $class){ ?>
<option value="<?php echo h($class); ?>" <?php echo $classFilter===(string)$class?'selected':''; ?>>
Class <?php echo h($class); ?>
</option>
<?php } ?>
</select>
</div>

<div class="col-lg-2 col-md-3">
<select name="status" class="form-select">
<option value="">All Status</option>
<?php foreach($statusOptions as $status){ ?>
<option value="<?php echo h($status); ?>" <?php echo $statusFilter===(string)$status?'selected':''; ?>>
<?php echo h($status); ?>
</option>
<?php } ?>
</select>
</div>

<div class="col-lg-2 col-md-6">
<button type="submit" class="btn btn-primary w-100">
<i class="fa-solid fa-filter"></i> Search / Filter
</button>
</div>

<div class="col-lg-1 col-md-6">
<a href="personal_students.php" class="btn btn-outline-secondary w-100" title="Reset">
<i class="fa-solid fa-rotate-left"></i>
</a>
</div>

</div>
</form>
</div>
</div>

<?php if($error!==''){ ?>
<div class="alert alert-danger">
<strong>Unable to load students.</strong><br>
<?php echo h($error); ?>
</div>
<?php } ?>

<div class="d-flex justify-content-between align-items-center mb-3">
<h5 class="mb-0"><i class="fa-solid fa-users text-primary"></i> Students</h5>
<span class="badge bg-primary"><?php echo count($students); ?> Found</span>
</div>

<?php if(!$students){ ?>
<div class="empty-box">
<i class="fa-regular fa-user fa-3x mb-3"></i>
<h5>No student found</h5>
<p class="mb-0">Search/filter बदलकर फिर देखें।</p>
</div>
<?php }else{ ?>

<div class="row">
<?php foreach($students as $student){
    $photo='';
    if(!empty($student['photo'])){
        $candidate='../../uploads/students/'.basename($student['photo']);
        $absolute=__DIR__.'/../../uploads/students/'.basename($student['photo']);
        if(is_file($absolute)){
            $photo=$candidate;
        }
    }
?>

<div class="col-xl-4 col-lg-6 mb-4">
<div class="card student-card">
<div class="card-body p-4">

<div class="d-flex align-items-center gap-3 mb-4">

<?php if($photo!==''){ ?>
<img src="<?php echo h($photo); ?>" class="student-photo" alt="Student Photo">
<?php }else{ ?>
<div class="student-photo-placeholder">
<i class="fa-solid fa-user"></i>
</div>
<?php } ?>

<div class="min-width-0">
<h5 class="mb-1"><?php echo h($student['student_name']); ?></h5>
<div class="text-muted small">
Admission: <?php echo h($student['admission_no']); ?>
</div>
<span class="badge bg-primary mt-2">Class <?php echo h($student['class']); ?></span>
<span class="badge bg-secondary mt-2"><?php echo h($student['status']); ?></span>
</div>

</div>

<div class="row g-3 mb-4">
<div class="col-6">
<div class="detail-label">Roll No.</div>
<div class="detail-value"><?php echo h($student['roll_no'] ?? 'N/A'); ?></div>
</div>
<div class="col-6">
<div class="detail-label">Mobile</div>
<div class="detail-value"><?php echo h($student['mobile'] ?? ''); ?></div>
</div>
<div class="col-6">
<div class="detail-label">Admission No.</div>
<div class="detail-value"><?php echo h($student['admission_no'] ?? ''); ?></div>
</div>
<div class="col-6">
<div class="detail-label">Personal Albums</div>
<div class="detail-value text-primary"><?php echo (int)$student['personal_album_count']; ?></div>
</div>
</div>

<div class="d-grid">
<a
href="student_albums.php?student_id=<?php echo (int)$student['id']; ?>"
class="btn btn-primary">
<i class="fa-solid fa-images"></i>
Manage This Student's Albums
</a>
</div>

</div>
</div>
</div>

<?php } ?>
</div>

<?php } ?>

</div>
</div>
</body>
</html>
