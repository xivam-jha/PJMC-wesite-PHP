<?php
error_reporting(E_ALL);
ini_set('display_errors',1);
if(session_status()===PHP_SESSION_NONE) session_start();
if(!isset($_SESSION['admin_id'])){header('Location:../login.php');exit;}
require_once('../../config.php');
$class=$_GET['class']??'';
$search=trim($_GET['search']??'');
$result_name=trim($_GET['result_name']??'');
$sql="SELECT r.*,s.student_name,s.father_name,s.admission_no,s.class
      FROM results r INNER JOIN students s ON s.id=r.student_id WHERE 1=1";
$params=[];
if($class!==''){ $sql.=' AND s.class=?'; $params[]=$class; }
if($result_name!==''){ $sql.=' AND r.result_name=?'; $params[]=$result_name; }
if($search!==''){
  $sql.=' AND (s.student_name LIKE ? OR s.father_name LIKE ? OR s.admission_no LIKE ? OR r.exam_name LIKE ? OR r.result_name LIKE ?)';
  $like="%$search%"; $params=array_merge($params,[$like,$like,$like,$like,$like]);
}
$sql.=' ORDER BY r.id DESC';
$stmt=$conn->prepare($sql); $stmt->execute($params);
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$deleted_all=isset($_GET['deleted_all']);
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>All Results</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<link rel="stylesheet" href="premium.css">
</head><body>
<div class="app-shell">
<header class="topbar mb-4">
 <div class="d-flex flex-column flex-md-row justify-content-between gap-3 align-items-md-center">
  <div><div class="small text-white-50 fw-semibold">RESULT MANAGEMENT</div><h2 class="mb-1 fw-bold"><i class="fa-solid fa-list-check me-2"></i>All Results</h2><p class="mb-0 text-white-50">View, edit, filter and delete individual results.</p></div>
  <div class="action-row"><a href="pending_results.php" class="btn btn-light">Approval Center</a><a href="upload_result.php" class="btn btn-outline-light">New Result</a></div>
 </div>
</header>
<?php if($deleted_all): ?><div class="alert alert-success glass border-0"><i class="fa-solid fa-circle-check me-2"></i>All results deleted successfully.</div><?php endif; ?>
<div class="glass p-4">
 <div class="d-flex flex-column flex-lg-row justify-content-between gap-3 mb-4">
  <form class="row g-2 flex-grow-1">
   <input type="hidden" name="result_name" value="<?= h($result_name) ?>">
   <div class="col-md-3"><select name="class" class="form-select"><option value="">All Classes</option><?php for($i=1;$i<=10;$i++): ?><option value="<?= $i ?>" <?php if($class==(string)$i) echo 'selected'; ?>>Class <?= $i ?></option><?php endfor; ?></select></div>
   <div class="col-md-7"><input name="search" value="<?= h($search) ?>" class="form-control" placeholder="Student / Father / Admission / Exam / Result Name"></div>
   <div class="col-md-2 d-grid"><button class="btn btn-primary">Search</button></div>
  </form>
  <div><form method="post" action="delete_all_results.php" onsubmit="return confirm('WARNING: This will permanently delete ALL results and uploaded answer PDFs. Continue?')"><button class="btn btn-outline-danger"><i class="fa-solid fa-trash-can me-1"></i>Delete All Results</button></form></div>
 </div>
 <div class="table-responsive"><table class="table table-hover align-middle">
  <thead><tr><th>#</th><th>Result Name</th><th>Student</th><th>Exam</th><th>Marks</th><th>%</th><th>Status</th><th>PDF</th><th>Action</th></tr></thead>
  <tbody>
<?php
$sn=1; $found=false;
while($row=$stmt->fetch(PDO::FETCH_ASSOC)){
 $found=true;
?>
<tr>
 <td><?= $sn++ ?></td>
 <td><strong><?= h($row['result_name']) ?></strong><br><?php if((int)$row['is_live']): ?><span class="badge-soft soft-live">LIVE</span><?php else: ?><span class="badge-soft soft-pending">PENDING</span><?php endif; ?></td>
 <td><strong><?= h($row['student_name']) ?></strong><br><small class="muted"><?= h($row['father_name']) ?> • <?= h($row['admission_no']) ?></small></td>
 <td><?= h($row['exam_name']) ?></td>
 <td><?= h($row['marks']) ?> / <?= h($row['total_marks']) ?></td>
 <td><?= h($row['percentage']) ?>%</td>
 <td><?php if($row['result_status']==='PASS'): ?><span class="badge-soft soft-live">PASS</span><?php else: ?><span class="badge-soft" style="background:#fee2e2;color:#991b1b">FAIL</span><?php endif; ?></td>
 <td><?php if(!empty($row['answer_copy'])): ?><a class="btn btn-sm btn-outline-info" target="_blank" href="../../uploads/results/<?= rawurlencode($row['answer_copy']) ?>">View</a><?php endif; ?></td>
 <td class="text-nowrap"><a class="btn btn-sm btn-outline-warning" href="edit_result.php?id=<?= (int)$row['id'] ?>"><i class="fa-solid fa-pen"></i></a> <a class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this result?')" href="delete_result.php?id=<?= (int)$row['id'] ?>"><i class="fa-solid fa-trash"></i></a></td>
</tr>
<?php
}
if(!$found){
 echo '<tr><td colspan="9"><div class="empty-state py-5"><h5>No results found</h5><p class="muted mb-0">Try another search or create a new result.</p></div></td></tr>';
}
?>
  </tbody></table></div>
</div>
<div class="text-center mt-4"><a href="index.php" class="btn btn-secondary">Back</a></div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
