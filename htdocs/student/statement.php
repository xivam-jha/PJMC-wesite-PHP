<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
session_start();
}

if (!isset($_SESSION['student_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once("../config.php");

/* -------------------------------------------------------------------------
 | Statement button -> Latest Payment Thermal Bill
 | The logged-in student ID is NOT used as the receipt ID.
 | We first find this student's latest valid payment and use fees.id.
 * ------------------------------------------------------------------------- */
$latestPaymentStmt = $conn->prepare("
    SELECT id
    FROM fees
    WHERE student_id = ?
      AND transaction_type = 'payment'
      AND COALESCE(is_deleted, 0) = 0
      AND COALESCE(status, '') <> 'Cancelled'
    ORDER BY
        COALESCE(NULLIF(payment_date, '0000-00-00'), entry_date) DESC,
        COALESCE(NULLIF(payment_time, ''), entry_time, '00:00:00') DESC,
        id DESC
    LIMIT 1
");
$latestPaymentStmt->execute([(int)$_SESSION['student_id']]);
$latestPaymentId = (int)$latestPaymentStmt->fetchColumn();

if ($latestPaymentId > 0) {
    header("Location: ../admin/fees/thermal_print.php?id=" . $latestPaymentId);
    exit;
}

function h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function money($value)
{
    return '₹' . number_format((float)$value, 2);
}

function displayDate($date)
{
    if (!$date) return '';

    $time = strtotime($date);

    if (!$time) return h($date);

    return date('d/m/Y', $time);
}

function displayTime($time)
{
    if (!$time) return '';

    $stamp = strtotime($time);

    if (!$stamp) return h($time);

    return date('h:i A', $stamp);
}

$studentId = (int)$_SESSION['student_id'];

/*
|--------------------------------------------------------------------------
| STUDENT
|--------------------------------------------------------------------------
*/
$stmt = $conn->prepare("
    SELECT *
    FROM students
    WHERE id = ?
    LIMIT 1
");
$stmt->execute([$studentId]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    session_destroy();
    header("Location: ../login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| ALL TRANSACTIONS
|--------------------------------------------------------------------------
| Same date/time ordering used by the Fees page.
|--------------------------------------------------------------------------
*/
$stmt = $conn->prepare("
    SELECT *
    FROM fees
    WHERE student_id = ?
    ORDER BY
        CASE
            WHEN transaction_type = 'payment'
                THEN COALESCE(payment_date, entry_date)
            ELSE
                COALESCE(entry_date, payment_date)
        END ASC,

        CASE
            WHEN transaction_type = 'payment'
                THEN COALESCE(payment_time, entry_time)
            ELSE
                COALESCE(entry_time, payment_time)
        END ASC,

        id ASC
");

$stmt->execute([$studentId]);

$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| LEDGER CALCULATION
|--------------------------------------------------------------------------
*/
$runningDue = 0.00;
$runningAdvance = 0.00;

$totalFee = 0.00;
$totalPayment = 0.00;
$totalDiscount = 0.00;

$calculatedTransactions = [];

foreach ($transactions as $row) {

    $type = strtolower(trim((string)($row['transaction_type'] ?? '')));

    $inactive =
        ((int)($row['is_deleted'] ?? 0) === 1) ||
        (($row['status'] ?? '') === 'Cancelled');

    $feeAmount = 0.00;
    $paidAmount = 0.00;
    $discount = 0.00;

    $paymentUsed = 0.00;
    $discountUsed = 0.00;
    $extraPayment = 0.00;

    if ($type === 'fee' && !$inactive) {

        $feeAmount = max(
            0,
            (float)($row['amount'] ?? 0)
        );

        $feePaidAtAdd = max(
            0,
            (float)($row['paid_amount'] ?? 0)
        );

        $feeDiscountAtAdd = max(
            0,
            (float)($row['discount'] ?? 0)
        );

        $totalFee += $feeAmount;

        $discountUsed = min(
            $feeDiscountAtAdd,
            $runningDue + $feeAmount
        );

        $runningDue +=
            $feeAmount -
            $discountUsed;

        if ($feePaidAtAdd > 0) {

            $totalPayment += $feePaidAtAdd;
            $totalDiscount += $feeDiscountAtAdd;

            $paymentUsed = min(
                $feePaidAtAdd,
                $runningDue
            );

            $runningDue -= $paymentUsed;

            $extraPayment = max(
                0,
                $feePaidAtAdd -
                $paymentUsed
            );

            $runningAdvance += $extraPayment;

        } else {

            $totalDiscount += $feeDiscountAtAdd;
        }

    } elseif ($type === 'payment' && !$inactive) {

        $paidAmount = max(
            0,
            (float)($row['paid_amount'] ?? 0)
        );

        $discount = max(
            0,
            (float)($row['discount'] ?? 0)
        );

        $totalPayment += $paidAmount;
        $totalDiscount += $discount;

        $discountUsed = min(
            $discount,
            $runningDue
        );

        $runningDue -= $discountUsed;

        $paymentUsed = min(
            $paidAmount,
            $runningDue
        );

        $runningDue -= $paymentUsed;

        $extraPayment = max(
            0,
            $paidAmount -
            $paymentUsed
        );

        $runningAdvance += $extraPayment;
    }

    $row['_calculated_due'] = max(0, $runningDue);
    $row['_calculated_advance'] = max(0, $runningAdvance);
    $row['_inactive'] = $inactive;
    $row['_fee_amount'] = $feeAmount;
    $row['_paid_amount'] = $paidAmount;
    $row['_discount'] = $discount;
    $row['_payment_used'] = $paymentUsed;
    $row['_extra_payment'] = $extraPayment;

    $calculatedTransactions[] = $row;
}

$currentDue = max(0, $runningDue);
$currentAdvance = max(0, $runningAdvance);

/*
|--------------------------------------------------------------------------
| STUDENT DETAILS
|--------------------------------------------------------------------------
*/
$photo = "../assets/images/default-user.png";

if (!empty($student['photo'])) {
    $photoPath = "../uploads/students/" . $student['photo'];

    if (file_exists($photoPath)) {
        $photo = $photoPath;
    }
}

$studentName = $student['student_name'] ?? '';
$studentCode = $student['student_id'] ?? $student['id'] ?? $studentId;
$className = $student['class'] ?? $student['class_name'] ?? '—';
$rollNo = $student['roll_no'] ?? $student['roll_number'] ?? '—';
$guardian = $student['father_name']
    ?? $student['guardian_name']
    ?? $student['parent_name']
    ?? '—';

$generatedAt = date('d/m/Y h:i A');

?>
<!doctype html>
<html lang="hi">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>
    Fee Statement • <?php echo h($studentName); ?>
</title>

<style>

*{
    box-sizing:border-box;
}

@page{
    size:A4;
    margin:14mm 12mm 22mm 12mm;
}

html,
body{
    margin:0;
    padding:0;
    background:#eef2f7;
    color:#172033;
    font-family:
        Arial,
        "Noto Sans Devanagari",
        sans-serif;
    font-size:11px;
}

.page{
    width:210mm;
    min-height:297mm;
    margin:18px auto;
    padding:0;
    background:#fff;
    position:relative;
    box-shadow:0 10px 40px rgba(15,23,42,.14);
}

.sheet{
    padding:13mm 12mm 25mm;
}

/* =====================================================
   HEADER
===================================================== */

.brand{
    display:flex;
    align-items:center;
    gap:13px;
    padding:16px 18px;
    border-radius:18px;
    color:#fff;
    background:
        linear-gradient(135deg,#1d4ed8,#4338ca 58%,#7c3aed);
    box-shadow:0 8px 22px rgba(37,99,235,.22);
}

.logo{
    width:58px;
    height:58px;
    flex:0 0 58px;
    display:grid;
    place-items:center;
    border:3px solid rgba(255,255,255,.88);
    border-radius:17px;
    background:rgba(255,255,255,.14);
    box-shadow:
        inset 0 0 0 4px rgba(255,255,255,.08),
        0 5px 16px rgba(15,23,42,.18);
    text-align:center;
}

.logo strong{
    display:block;
    font-size:17px;
    line-height:1;
    letter-spacing:1px;
}

.logo small{
    display:block;
    margin-top:3px;
    font-size:6px;
    font-weight:900;
    letter-spacing:.7px;
}

.brand-info{
    flex:1;
}

.brand-name{
    font-size:21px;
    font-weight:950;
    letter-spacing:.2px;
}

.brand-sub{
    margin-top:4px;
    font-size:10px;
    opacity:.9;
}

.brand-contact{
    margin-top:7px;
    font-size:9px;
    font-weight:800;
}

.generated{
    text-align:right;
    font-size:8px;
    line-height:1.6;
    opacity:.9;
}

/* =====================================================
   TITLE
===================================================== */

.statement-title{
    margin:18px 0 12px;
    text-align:center;
}

.statement-title h1{
    margin:0;
    color:#1e3a8a;
    font-size:20px;
    font-weight:950;
    letter-spacing:1px;
}

.statement-title p{
    margin:4px 0 0;
    color:#64748b;
    font-size:10px;
    font-weight:800;
}

/* =====================================================
   STUDENT
===================================================== */

.student-card{
    display:flex;
    align-items:center;
    gap:12px;
    padding:12px;
    margin-bottom:12px;
    border:1px solid #dbe4f0;
    border-radius:15px;
    background:#f8fbff;
}

.student-photo{
    width:58px;
    height:58px;
    object-fit:cover;
    border-radius:14px;
    border:2px solid #dbe4f0;
}

.student-details{
    flex:1;
}

.student-name{
    color:#172033;
    font-size:16px;
    font-weight:950;
}

.student-meta{
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:5px 16px;
    margin-top:6px;
}

.meta-item{
    color:#64748b;
    font-size:8px;
}

.meta-item b{
    display:block;
    margin-top:2px;
    color:#334155;
    font-size:10px;
}

/* =====================================================
   SUMMARY
===================================================== */

.summary{
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:9px;
    margin-bottom:16px;
}

.summary-box{
    padding:12px;
    text-align:center;
    border:1px solid #e2e8f0;
    border-radius:14px;
    background:#fff;
}

.summary-box small{
    display:block;
    color:#64748b;
    font-size:8px;
    font-weight:900;
    text-transform:uppercase;
}

.summary-box strong{
    display:block;
    margin-top:5px;
    font-size:17px;
    font-weight:950;
}

.total-fee strong{
    color:#2563eb;
}

.total-paid strong{
    color:#15803d;
}

.total-due{
    background:#fff7f7;
    border-color:#fecaca;
}

.total-due strong{
    color:#dc2626;
}

/* =====================================================
   TABLE
===================================================== */

.section-title{
    display:flex;
    align-items:center;
    gap:7px;
    margin:14px 0 7px;
    padding-bottom:6px;
    color:#1e3a8a;
    border-bottom:2px solid #dbeafe;
    font-size:12px;
    font-weight:950;
}

table{
    width:100%;
    border-collapse:collapse;
    table-layout:fixed;
}

thead{
    display:table-header-group;
}

thead th{
    padding:8px 6px;
    color:#fff;
    background:#1e40af;
    border:1px solid #1e40af;
    font-size:8px;
    font-weight:950;
}

tbody td{
    padding:7px 6px;
    border:1px solid #e2e8f0;
    color:#334155;
    font-size:8.5px;
    vertical-align:middle;
}

tbody tr:nth-child(even){
    background:#f8fafc;
}

.center{
    text-align:center;
}

.right{
    text-align:right;
}

.amount{
    color:#15803d;
    font-weight:950;
}

.date{
    white-space:nowrap;
}

.status{
    display:inline-block;
    padding:3px 7px;
    border-radius:999px;
    color:#166534;
    background:#dcfce7;
    font-size:7px;
    font-weight:950;
}

.status.fee{
    color:#b91c1c;
    background:#fee2e2;
}

.status.deleted{
    color:#991b1b;
    background:#fee2e2;
}

/* =====================================================
   FINAL TOTAL
===================================================== */

.final-box{
    display:flex;
    justify-content:flex-end;
    margin-top:13px;
}

.final-inner{
    width:290px;
    border:1px solid #dbe4f0;
    border-radius:14px;
    overflow:hidden;
}

.final-row{
    display:flex;
    justify-content:space-between;
    gap:20px;
    padding:7px 11px;
    border-bottom:1px solid #edf2f7;
    font-size:9px;
}

.final-row:last-child{
    border-bottom:0;
}

.final-row b{
    font-size:10px;
}

.final-due{
    color:#dc2626;
    background:#fff7f7;
}

/* =====================================================
   FOOTER / STAMP
===================================================== */

.print-footer{
    position:fixed;
    left:0;
    right:0;
    bottom:5mm;
    height:19mm;
    display:flex;
    align-items:center;
    justify-content:space-between;
    padding:0 12mm;
    pointer-events:none;
}

.footer-text{
    color:#94a3b8;
    font-size:7px;
}

.stamp{
    width:72px;
    height:42px;
    display:flex;
    align-items:center;
    justify-content:center;
    text-align:center;
    color:#1d4ed8;
    border:2px solid #1d4ed8;
    border-radius:50%;
    transform:rotate(-9deg);
    font-size:7px;
    font-weight:950;
    line-height:1.25;
    opacity:.75;
}

.stamp-inner{
    border:1px solid #1d4ed8;
    border-radius:50%;
    padding:5px 7px;
}

/* =====================================================
   DOWNLOAD BUTTON
===================================================== */

.download-bar{
    width:210mm;
    margin:0 auto 18px;
    text-align:center;
}

.download-btn{
    display:inline-flex;
    align-items:center;
    gap:8px;
    padding:11px 20px;
    color:#fff;
    background:linear-gradient(135deg,#2563eb,#4338ca);
    border:0;
    border-radius:12px;
    box-shadow:0 8px 20px rgba(37,99,235,.25);
    cursor:pointer;
    font-size:11px;
    font-weight:950;
}

@media print{

    html,
    body{
        background:#fff;
    }

    .page{
        width:auto;
        min-height:auto;
        margin:0;
        box-shadow:none;
    }

    .sheet{
        padding-top:0;
    }

    .download-bar{
        display:none;
    }

    .tx-row{
        break-inside:avoid;
        page-break-inside:avoid;
    }

    .section-title{
        break-after:avoid;
        page-break-after:avoid;
    }
}

@media(max-width:800px){

    body{
        background:#fff;
    }

    .page,
    .download-bar{
        width:100%;
    }

    .sheet{
        padding:15px;
    }

    .brand{
        border-radius:0 0 16px 16px;
    }

    .student-meta{
        grid-template-columns:repeat(2,1fr);
    }

    .generated{
        display:none;
    }

}

</style>

</head>

<body>

<div class="page">

<div class="sheet">

    <!-- =================================================
         PROFESSIONAL HEADER
    ================================================= -->

    <div class="brand">

        <div class="logo">
            <div>
                <strong>PJ</strong>
                <small>MATHS</small>
            </div>
        </div>

        <div class="brand-info">

            <div class="brand-name">
                Pawan Jha Mathematics Classes
            </div>

            <div class="brand-sub">
                Quality Education • Mathematics • Student Fee Management
            </div>

            <div class="brand-contact">
                Shivam Kashyap
                &nbsp; | &nbsp;
                Mobile: 9117921793
                &nbsp; | &nbsp;
                Ward No-01, Sukhpur, Supaul, Bihar-852130
            </div>

        </div>

        <div class="generated">
            Statement Generated<br>
            <?php echo h($generatedAt); ?>
        </div>

    </div>


    <!-- =================================================
         TITLE
    ================================================= -->

    <div class="statement-title">

        <h1>
            FEE PAYMENT STATEMENT
        </h1>

        <p>
            शुल्क भुगतान विवरण
        </p>

    </div>


    <!-- =================================================
         STUDENT INFORMATION
    ================================================= -->

    <div class="student-card">

        <img
            src="<?php echo h($photo); ?>"
            class="student-photo"
            alt="Student"
        >

        <div class="student-details">

            <div class="student-name">
                <?php echo h($studentName); ?>
            </div>

            <div class="student-meta">

                <div class="meta-item">
                    Student ID
                    <b>#<?php echo h($studentCode); ?></b>
                </div>

                <div class="meta-item">
                    Class
                    <b><?php echo h($className); ?></b>
                </div>

                <div class="meta-item">
                    Roll No.
                    <b><?php echo h($rollNo); ?></b>
                </div>

                <div class="meta-item">
                    Guardian
                    <b><?php echo h($guardian); ?></b>
                </div>

                <div class="meta-item">
                    Session
                    <b><?php echo h($student['session'] ?? '—'); ?></b>
                </div>

                <div class="meta-item">
                    Statement Date
                    <b><?php echo h(date('d/m/Y')); ?></b>
                </div>

            </div>

        </div>

    </div>


    <!-- =================================================
         SUMMARY
    ================================================= -->

    <div class="summary">

        <div class="summary-box total-fee">

            <small>Total Fees</small>

            <strong>
                <?php echo money($totalFee); ?>
            </strong>

        </div>

        <div class="summary-box total-paid">

            <small>Total Paid</small>

            <strong>
                <?php echo money($totalPayment); ?>
            </strong>

        </div>

        <div class="summary-box total-due">

            <small>Total Due</small>

            <strong>
                <?php echo money($currentDue); ?>
            </strong>

        </div>

    </div>


    <!-- =================================================
         PAYMENT HISTORY
    ================================================= -->

    <div class="section-title">

        <span>▣</span>

        Payment / Fee History
        <span style="font-size:9px;color:#64748b;">
            • Date Wise
        </span>

    </div>

    <table>

        <thead>

            <tr>

                <th style="width:7%;">S.No.</th>

                <th style="width:13%;">Date</th>

                <th style="width:10%;">Time</th>

                <th style="width:24%;">Description</th>

                <th style="width:14%;">Mode</th>

                <th style="width:13%;">Receipt No.</th>

                <th style="width:19%;">Amount</th>

            </tr>

        </thead>

        <tbody>

        <?php if (empty($calculatedTransactions)): ?>

            <tr>

                <td colspan="7"
                    class="center"
                    style="padding:20px;color:#94a3b8;">

                    कोई Fee / Payment record उपलब्ध नहीं है।

                </td>

            </tr>

        <?php else: ?>

            <?php foreach ($calculatedTransactions as $i => $row): ?>

                <?php

                $type = strtolower(
                    trim(
                        (string)($row['transaction_type'] ?? '')
                    )
                );

                $isPayment = ($type === 'payment');

                $inactive = !empty($row['_inactive']);

                $date =
                    $row['payment_date']
                    ?? $row['entry_date']
                    ?? '';

                $time =
                    $row['payment_time']
                    ?? $row['entry_time']
                    ?? '';

                $amount = $isPayment
                    ? (float)($row['_paid_amount'] ?? 0)
                    : (float)($row['_fee_amount'] ?? 0);

                $description = $isPayment
                    ? 'Payment Received'
                    : 'Fee Added';

                $mode = $row['payment_mode'] ?? '—';

                $receiptNo =
                    $row['receipt_no']
                    ?? '—';

                ?>

                <tr class="tx-row">

                    <td class="center">
                        <?php echo $i + 1; ?>
                    </td>

                    <td class="center date">
                        <?php
                        echo $date
                            ? displayDate($date)
                            : '—';
                        ?>
                    </td>

                    <td class="center">
                        <?php
                        echo $time
                            ? displayTime($time)
                            : '—';
                        ?>
                    </td>

                    <td>

                        <strong>
                            <?php echo h($description); ?>
                        </strong>

                        <?php if ($inactive): ?>

                            <span class="status deleted">
                                DELETED
                            </span>

                        <?php elseif ($isPayment): ?>

                            <span class="status">
                                PAID
                            </span>

                        <?php else: ?>

                            <span class="status fee">
                                FEE
                            </span>

                        <?php endif; ?>

                    </td>

                    <td class="center">
                        <?php echo h($mode); ?>
                    </td>

                    <td class="center">
                        <?php echo h($receiptNo); ?>
                    </td>

                    <td class="right amount">
                        <?php echo money($amount); ?>
                    </td>

                </tr>

            <?php endforeach; ?>

        <?php endif; ?>

        </tbody>

    </table>


    <!-- =================================================
         FINAL TOTALS
    ================================================= -->

    <div class="section-title">
        Final Summary
    </div>

    <div class="final-box">

        <div class="final-inner">

            <div class="final-row">

                <span>Total Fees</span>

                <b>
                    <?php echo money($totalFee); ?>
                </b>

            </div>

            <div class="final-row">

                <span>Total Paid</span>

                <b style="color:#15803d;">
                    <?php echo money($totalPayment); ?>
                </b>

            </div>

            <?php if ($totalDiscount > 0): ?>

            <div class="final-row">

                <span>Total Discount</span>

                <b style="color:#7c3aed;">
                    <?php echo money($totalDiscount); ?>
                </b>

            </div>

            <?php endif; ?>

            <div class="final-row final-due">

                <span>
                    <strong>Total Dues</strong>
                </span>

                <b>
                    <?php echo money($currentDue); ?>
                </b>

            </div>

        </div>

    </div>

</div>


<!-- =================================================
     EVERY-PAGE FOOTER / STAMP
================================================= -->

<div class="print-footer">

    <div class="footer-text">
        Computer Generated Fee Statement •
        Pawan Jha Mathematics Classes
    </div>

    <div class="stamp">

        <div class="stamp-inner">
            PAWAN JHA<br>
            MATHEMATICS CLASSES<br>
            <span style="font-size:6px;">
                OFFICIAL STATEMENT
            </span>
        </div>

    </div>

</div>

</div>


<!-- =================================================
     DOWNLOAD / PRINT
================================================= -->

<div class="download-bar">

    <button
        type="button"
        class="download-btn"
        onclick="window.print()"
    >
        ⬇ Download / Save PDF
    </button>

</div>



<!-- Common Fixed Bottom Navigation -->
<?php require_once __DIR__ . '/bottom_nav.php'; ?>


<script src="/student/global-language.js"></script>
</body>
</html>
