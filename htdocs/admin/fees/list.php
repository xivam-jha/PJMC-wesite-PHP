<?php
error_reporting(E_ALL);
ini_set('display_errors',1);
if(session_status()===PHP_SESSION_NONE) session_start();
if(!isset($_SESSION['admin_id'])){ header("Location:../login.php"); exit; }
require_once("../../config.php");

$search=trim($_GET['search']??'');

$sql="
SELECT f.*, s.student_name, s.class
FROM fees f
LEFT JOIN students s ON s.id=f.student_id
WHERE f.is_deleted=0
";
$params=[];
if($search!==""){
    $sql.=" AND (
        s.student_name LIKE ?
        OR s.father_name LIKE ?
        OR s.admission_no LIKE ?
    )";
    $t="%".$search."%";
    $params=[$t,$t,$t];
}
$sql.=" ORDER BY f.id DESC";

$stmt=$conn->prepare($sql);
$stmt->execute($params);
$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);

$total=$conn->query("
SELECT COALESCE(SUM(paid_amount),0)
FROM fees
WHERE transaction_type='payment'
  AND is_deleted=0
  AND status='Active'
")->fetchColumn();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Fee History</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-4">
<div class="d-flex justify-content-between align-items-center mb-3">
<h2>Fee & Payment History</h2>
<a href="index.php" class="btn btn-primary">Fees Dashboard</a>
</div>
<div class="alert alert-primary"><b>Total Collection:</b> ₹<?php echo number_format($total,2); ?></div>
<form class="mb-3">
<input class="form-control" name="search" placeholder="Search Student..." value="<?php echo htmlspecialchars($search); ?>">
</form>
<div class="table-responsive bg-white">
<table class="table table-bordered table-striped align-middle">
<thead class="table-dark">
<tr>
<th>ID</th><th>Student</th><th>Class</th><th>Type</th><th>Amount</th><th>Discount</th><th>Due After</th><th>Advance</th><th>Date</th><th>Action</th>
</tr>
</thead>
<tbody>
<?php foreach($rows as $r):
$isPayment=$r['transaction_type']==='payment';
$date=$isPayment?($r['payment_date']?:$r['entry_date']):$r['entry_date'];
?>
<tr>
<td><?= (int)$r['id'] ?></td>
<td><?= htmlspecialchars($r['student_name']??'-') ?></td>
<td><?= htmlspecialchars($r['class']??'-') ?></td>
<td><?= $isPayment?'<span class="badge bg-success">Payment</span>':'<span class="badge bg-primary">Fee</span>' ?></td>
<td>₹<?= number_format($isPayment?$r['paid_amount']:$r['amount'],2) ?></td>
<td><?= $isPayment?'₹'.number_format($r['discount'],2):'—' ?></td>
<td>₹<?= number_format($r['balance_after'],2) ?></td>
<td>₹<?= number_format($r['advance_after'],2) ?></td>
<td><?= $date?date('d/m/y',strtotime($date)):'-' ?></td>
<td>
<a class="btn btn-sm btn-primary" href="ledger.php?id=<?= (int)$r['student_id'] ?>">Ledger</a>
<?php if($isPayment): ?>
<a class="btn btn-sm btn-success" href="receipt.php?id=<?= (int)$r['id'] ?>" target="_blank">Receipt</a>
<?php else: ?>
<a class="btn btn-sm btn-warning" href="edit.php?id=<?= (int)$r['id'] ?>">Edit</a>
<?php endif; ?>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>
</body>
</html>
