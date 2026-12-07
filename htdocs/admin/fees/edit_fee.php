<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

require_once('../../config.php');

function e($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) die('Invalid Fee ID');

/* Load fee */
$stmt = $conn->prepare("SELECT * FROM fees WHERE id=? AND transaction_type='fee' AND is_deleted=0 AND status='Active' LIMIT 1");
$stmt->execute([$id]);
$fee = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$fee) die('Fee record not found.');

$studentId = (int)$fee['student_id'];

/* Load student */
$stmt = $conn->prepare("SELECT * FROM students WHERE id=? LIMIT 1");
$stmt->execute([$studentId]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$student) die('Student Not Found');

$error = '';

$amount = (float)($fee['amount'] ?? 0);
$entryDate = $fee['entry_date'] ?? date('Y-m-d');
$remarks = $fee['remarks'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $amount = (float)($_POST['amount'] ?? 0);
    $entryDate = trim($_POST['entry_date'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');

    if ($amount <= 0) {
        $error = 'Fee Amount ₹0 से अधिक होना चाहिए।';
    } elseif ($entryDate === '') {
        $error = 'Fee Date चुनें।';
    } else {
        $d = DateTime::createFromFormat('Y-m-d', $entryDate);
        if (!$d || $d->format('Y-m-d') !== $entryDate) {
            $error = 'Invalid Fee Date.';
        }
    }

    if ($error === '') {
        try {
            $conn->beginTransaction();

            /*
             * केवल Fee के अपने fields update होंगे.
             * Paid Amount / Discount / Payment Mode को बिल्कुल नहीं छेड़ना है.
             * Fee Type / Month / Year भी इस database structure में use नहीं किए जा रहे.
             */
            $update = $conn->prepare(""
                . "UPDATE fees SET "
                . "amount=?, "
                . "entry_date=?, "
                . "remarks=?, "
                . "updated_at=NOW(), "
                . "updated_by=? "
                . "WHERE id=? AND transaction_type='fee' AND is_deleted=0 AND status='Active'"
            );

            $update->execute([
                $amount,
                $entryDate,
                $remarks,
                (int)$_SESSION['admin_id'],
                $id
            ]);

            /*
             * Fee edit के बाद इस student की पूरी active history को
             * chronological order में फिर से calculate करें.
             * Fee = Due बढ़ाता है.
             * Payment = पहले Due घटाता है, बचा हुआ actual payment Advance बनता है.
             * Discount = केवल Payment पर Due घटाता है; Advance नहीं बनाता.
             */
            $tx = $conn->prepare(""
                . "SELECT id, transaction_type, amount, paid_amount, discount, "
                . "entry_date, entry_time, payment_date, payment_time "
                . "FROM fees "
                . "WHERE student_id=? AND is_deleted=0 AND status='Active' "
                . "ORDER BY "
                . "CASE WHEN transaction_type='payment' THEN COALESCE(payment_date, entry_date) ELSE entry_date END ASC, "
                . "CASE WHEN transaction_type='payment' THEN COALESCE(payment_time, entry_time) ELSE entry_time END ASC, "
                . "id ASC FOR UPDATE"
            );
            $tx->execute([$studentId]);
            $rows = $tx->fetchAll(PDO::FETCH_ASSOC);

            $due = 0.0;
            $advance = 0.0;

            $bal = $conn->prepare("UPDATE fees SET balance_after=?, advance_after=? WHERE id=?");

            foreach ($rows as $r) {
                if (($r['transaction_type'] ?? '') === 'fee') {
                    $feeAmount = max(0, (float)($r['amount'] ?? 0));

                    /* Existing advance first adjusts new fee. */
                    $adjust = min($advance, $feeAmount);
                    $advance -= $adjust;
                    $due += ($feeAmount - $adjust);
                } elseif (($r['transaction_type'] ?? '') === 'payment') {
                    $payment = max(0, (float)($r['paid_amount'] ?? 0));
                    $discount = max(0, (float)($r['discount'] ?? 0));

                    /* Discount is allowed only against current Due. */
                    $discountUsed = min($discount, $due);
                    $due -= $discountUsed;

                    $paymentUsed = min($payment, $due);
                    $due -= $paymentUsed;

                    $advance += max(0, $payment - $paymentUsed);
                }

                $bal->execute([
                    round(max(0, $due), 2),
                    round(max(0, $advance), 2),
                    (int)$r['id']
                ]);
            }

            $conn->commit();

            header('Location: ledger.php?id=' . $studentId . '&updated=1');
            exit;

        } catch (Throwable $ex) {
            if ($conn->inTransaction()) $conn->rollBack();
            $error = 'Fee update failed: ' . $ex->getMessage();
        }
    }
}

$photo = '../assets/images/default-user.png';
if (!empty($student['photo'])) {
    $tmp = '../../uploads/students/' . $student['photo'];
    if (file_exists($tmp)) $photo = $tmp;
}
?>
<!doctype html>
<html lang="hi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Edit Fee • PJMC</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<style>
*{box-sizing:border-box}
body{margin:0;background:#f3f6fb;font-family:Arial,sans-serif;color:#14213d}
.page{max-width:820px;margin:auto;padding:18px 12px 40px}
.top{display:flex;align-items:center;gap:12px;margin-bottom:16px}
.icon{width:52px;height:52px;border-radius:16px;display:grid;place-items:center;color:#fff;background:linear-gradient(145deg,#2563eb,#4338ca);font-size:21px}
.top h2{margin:0;font-size:22px;font-weight:900}.top small{color:#718096}
.back{margin-left:auto;width:46px;height:46px;border-radius:15px;background:#fff;border:1px solid #e3e8f0;display:grid;place-items:center;color:#334155;text-decoration:none}
.cardx{background:#fff;border-radius:24px;padding:20px;box-shadow:0 15px 40px rgba(15,23,42,.08)}
.student{display:flex;align-items:center;gap:13px;padding:13px;border-radius:18px;background:#eef5ff;border:1px solid #d8e7ff;margin-bottom:20px}
.student img{width:62px;height:62px;border-radius:50%;object-fit:cover;border:3px solid #fff}.student b{font-size:17px}.student small{display:block;color:#64748b;margin-top:4px}
.note{padding:12px 14px;border-radius:14px;background:#eef6ff;border:1px solid #cfe0ff;color:#3158b7;font-size:13px;margin-bottom:20px}
label{font-weight:800;font-size:14px;margin-bottom:7px;color:#334155}.form-control{height:53px;border-radius:15px;font-size:17px}.form-control:focus{box-shadow:0 0 0 4px rgba(37,99,235,.1);border-color:#647cff}
textarea.form-control{height:auto}.error{padding:13px;border-radius:14px;background:#fff1f2;border:1px solid #fecdd3;color:#991b1b;margin-bottom:15px;font-size:13px}
.save{width:100%;height:56px;border:0;border-radius:16px;color:#fff;font-weight:900;font-size:17px;background:linear-gradient(145deg,#2563eb,#4338ca);box-shadow:0 10px 22px rgba(37,99,235,.22)}
@media(max-width:600px){.page{padding:10px 8px 30px}.cardx{padding:14px;border-radius:20px}.top h2{font-size:20px}}
</style>
</head>
<body>
<div class="page">
    <div class="top">
        <div class="icon"><i class="fa-solid fa-pen-to-square"></i></div>
        <div><h2>Edit Fee</h2><small>इस Student की Fee Entry बदलें</small></div>
        <a class="back" href="ledger.php?id=<?php echo (int)$studentId; ?>"><i class="fa-solid fa-arrow-left"></i></a>
    </div>

    <?php if ($error): ?>
        <div class="error"><i class="fa-solid fa-circle-exclamation me-2"></i><?php echo e($error); ?></div>
    <?php endif; ?>

    <div class="cardx">
        <div class="student">
            <img src="<?php echo e($photo); ?>" alt="Student">
            <div>
                <b><?php echo e($student['student_name'] ?? ''); ?></b>
                <small>
                    <?php
                    $parts=[];
                    if (!empty($student['father_name'])) $parts[]='Father: '.e($student['father_name']);
                    if (!empty($student['class'])) $parts[]='Class '.e($student['class']);
                    if (!empty($student['roll_no'])) $parts[]='Roll '.e($student['roll_no']);
                    echo implode(' • ', $parts);
                    ?>
                </small>
            </div>
        </div>

        <div class="note">
            <i class="fa-solid fa-circle-info me-1"></i>
            यहाँ केवल <b>Fee Amount, Fee Date और Remarks</b> edit होंगे।
            Payment, Discount और Payment Mode इस page पर नहीं हैं।
        </div>

        <form method="post" id="feeForm">
            <input type="hidden" name="id" value="<?php echo (int)$id; ?>">

            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label for="amount">Fee Amount *</label>
                    <input type="number" name="amount" id="amount" class="form-control" min="0.01" step="0.01" value="<?php echo e($amount); ?>" required>
                </div>

                <div class="col-12 col-md-6">
                    <label for="entry_date">Fee Date *</label>
                    <input type="date" name="entry_date" id="entry_date" class="form-control" value="<?php echo e($entryDate); ?>" required>
                </div>

                <div class="col-12">
                    <label for="remarks">Remarks</label>
                    <textarea name="remarks" id="remarks" class="form-control" rows="4" placeholder="कोई अतिरिक्त जानकारी..."><?php echo e($remarks); ?></textarea>
                </div>

                <div class="col-12 mt-2">
                    <button type="submit" class="save" id="saveBtn">
                        <i class="fa-solid fa-floppy-disk me-2"></i> Update Fee
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
<script>
document.getElementById('feeForm').addEventListener('submit',function(){
    const b=document.getElementById('saveBtn');
    b.disabled=true;
    b.innerHTML='<i class="fa-solid fa-spinner fa-spin me-2"></i> Updating...';
});
</script>
</body>
</html>
