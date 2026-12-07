<?php
error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()===PHP_SESSION_NONE){ session_start(); }
if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}
require_once("../../config.php");

$id=(int)($_GET['id'] ?? $_POST['id'] ?? 0);
if($id<=0){ die("Invalid Fee ID"); }

$stmt=$conn->prepare("SELECT * FROM fees WHERE id=? AND transaction_type='fee' LIMIT 1");
$stmt->execute([$id]);
$row=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$row){ die("Fee Record Not Found"); }

if($_SERVER['REQUEST_METHOD']==='POST'){
    $amount=(float)($_POST['amount'] ?? 0);
    $fee_type=trim($_POST['fee_type'] ?? '');
    $month=trim($_POST['month'] ?? '');
    $year=trim($_POST['year'] ?? '');
    $remarks=trim($_POST['remarks'] ?? '');
    $entry_date=trim($_POST['entry_date'] ?? date('Y-m-d'));

    if($amount<=0){
        $error="Fee Amount ₹0 से अधिक होना चाहिए।";
    }else{
        /* Recalculate the running balance from all active transactions
           up to this record, treating this fee's amount as the new amount. */
        try{
            $conn->beginTransaction();

            $up=$conn->prepare("
                UPDATE fees
                SET amount=?,
                    fee_type=?,
                    month=?,
                    year=?,
                    entry_date=?,
                    remarks=?,
                    updated_at=NOW(),
                    updated_by=?
                WHERE id=? AND transaction_type='fee'
            ");
            $up->execute([
                $amount,$fee_type,$month,$year,$entry_date,$remarks,
                (int)$_SESSION['admin_id'],$id
            ]);

            /* Rebuild balance_after/advance_after for this student's active ledger. */
            $all=$conn->prepare("
                SELECT id, transaction_type, amount, paid_amount, discount
                FROM fees
                WHERE student_id=? AND is_deleted=0 AND status='Active'
                ORDER BY id ASC
            ");
            $all->execute([(int)$row['student_id']]);

            $due=0.0;
            $advance=0.0;

            foreach($all->fetchAll(PDO::FETCH_ASSOC) as $r){
                if($r['transaction_type']==='fee'){
                    $feeAmt=(float)$r['amount'];
                    $use=min($advance,$feeAmt);
                    $advance-=$use;
                    $due+=$feeAmt-$use;
                }else{
                    $pay=(float)$r['paid_amount'];
                    $disc=min((float)$r['discount'],$due);
                    $due=max(0,$due-$disc);
                    $use=min($pay,$due);
                    $due-=$use;
                    $advance+=$pay-$use;
                }

                $bu=$conn->prepare("UPDATE fees SET balance_after=?, advance_after=? WHERE id=?");
                $bu->execute([$due,$advance,(int)$r['id']]);
            }

            $conn->commit();
            header("Location:ledger.php?id=".(int)$row['student_id']);
            exit;
        }catch(PDOException $e){
            if($conn->inTransaction()) $conn->rollBack();
            $error="Database Error: ".$e->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Edit Fee</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#f4f7fb}.wrap{max-width:650px;margin:30px auto;padding:15px}.card{border:0;border-radius:22px;box-shadow:0 15px 35px rgba(15,23,42,.1)}
</style>
</head>
<body>
<div class="wrap">
<div class="card p-4">
<h3 class="mb-1">Edit Fee</h3>
<p class="text-muted">Fee में Discount/Paid Amount नहीं होता।</p>
<?php if(!empty($error)){ ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php } ?>
<form method="post">
<input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
<label class="form-label">Fee Amount</label>
<input class="form-control mb-3" type="number" step="0.01" min="0.01" name="amount" value="<?php echo htmlspecialchars($row['amount']); ?>" required>
<label class="form-label">Fee Type</label>
<input class="form-control mb-3" name="fee_type" value="<?php echo htmlspecialchars($row['fee_type'] ?? ''); ?>">
<label class="form-label">Month</label>
<input class="form-control mb-3" name="month" value="<?php echo htmlspecialchars($row['month'] ?? ''); ?>">
<label class="form-label">Year</label>
<input class="form-control mb-3" type="number" name="year" value="<?php echo htmlspecialchars($row['year'] ?? ''); ?>">
<label class="form-label">Entry Date</label>
<input class="form-control mb-3" type="date" name="entry_date" value="<?php echo htmlspecialchars($row['entry_date']); ?>">
<label class="form-label">Remarks</label>
<textarea class="form-control mb-3" name="remarks" rows="3"><?php echo htmlspecialchars($row['remarks'] ?? ''); ?></textarea>
<button class="btn btn-primary w-100">Save Changes</button>
</form>
<a class="btn btn-outline-secondary w-100 mt-2" href="ledger.php?id=<?php echo (int)$row['student_id']; ?>">Back to Ledger</a>
</div>
</div>
</body>
</html>
