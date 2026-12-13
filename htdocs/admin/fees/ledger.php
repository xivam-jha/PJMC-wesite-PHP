<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once("../../config.php");


/* =========================================================
   HELPERS
========================================================= */

function h($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function money($value)
{
    return '₹' . number_format(
        (float)$value,
        2
    );
}


/* =========================================================
   STUDENT ID
========================================================= */

if (empty($_GET['id'])) {
    die("Invalid Student");
}

$studentId = (int)$_GET['id'];


/* =========================================================
   LOAD STUDENT
========================================================= */

$stmt = $conn->prepare("
    SELECT *
    FROM students
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([
    $studentId
]);

$student = $stmt->fetch(
    PDO::FETCH_ASSOC
);

if (!$student) {
    die("Student Not Found");
}


/* =========================================================
   LOAD ALL TRANSACTIONS

   IMPORTANT:
   ASC = पुरानी entry पहले
   नई entry सबसे नीचे
========================================================= */

$stmt = $conn->prepare("
    SELECT *
    FROM fees
    WHERE student_id = ?

    ORDER BY
        COALESCE(
            NULLIF(payment_date, '0000-00-00'),
            entry_date,
            DATE(created_at)
        ) ASC,
        COALESCE(
            NULLIF(payment_time, '00:00:00'),
            entry_time,
            TIME(created_at)
        ) ASC,
        id ASC
");

$stmt->execute([
    $studentId
]);

$transactions = $stmt->fetchAll(
    PDO::FETCH_ASSOC
);


/* =========================================================
   DATE-WISE LEDGER CALCULATION
========================================================= */

/*
 * IMPORTANT:
 * balance_after / advance_after saved earlier in the database can be
 * wrong when an older Payment/Fee is added later.
 *
 * Therefore the ledger is recalculated here in the same order in which
 * transactions are displayed:
 *   payment_date/entry_date -> payment_time/entry_time -> id
 *
 * This makes a back-dated transaction appear at its actual date and also
 * recalculates the balance/status after every transaction.
 */

$runningDue = 0.00;
$runningAdvance = 0.00;

$totalFee = 0.00;
$totalPayment = 0.00;
$totalDiscount = 0.00;

foreach ($transactions as &$row) {

    $cancelled =
        (($row['status'] ?? 'Active') === 'Cancelled');

    $type =
        strtolower(
            trim(
                (string)($row['transaction_type'] ?? '')
            )
        );

    $feeAmount =
        max(
            0,
            (float)($row['amount'] ?? 0)
        );

    $paidAmount =
        max(
            0,
            (float)($row['paid_amount'] ?? 0)
        );

    $discountAmount =
        max(
            0,
            (float)($row['discount'] ?? 0)
        );

    /*
     * Cancelled transactions remain visible,
     * but do not affect the calculation.
     */
    if ($cancelled) {

        $row['balance_after'] =
            max(0, $runningDue);

        $row['advance_after'] =
            max(0, $runningAdvance);

        continue;
    }


    /* ---------------------------------------------------------
       FEE
       --------------------------------------------------------- */

    if ($type === 'fee') {

        $totalFee += $feeAmount;

        /*
         * Existing Advance is used against this Fee first.
         * This keeps Add / Receive / Edit / Delete calculations identical.
         */
        $advanceUsed =
            min(
                $runningAdvance,
                $feeAmount
            );

        $runningAdvance -= $advanceUsed;

        /*
         * Remaining Fee becomes Due.
         */
        $runningDue +=
            ($feeAmount - $advanceUsed);


        /*
         * Legacy discount attached to Fee reduces Due.
         */
        $discountUsed =
            min(
                $discountAmount,
                $runningDue
            );

        $runningDue -= $discountUsed;

        $totalDiscount += $discountAmount;


        /*
         * If Add Fee also contains an initial paid amount,
         * apply it immediately.
         */
        if ($paidAmount > 0) {

            $totalPayment += $paidAmount;

            $paymentUsed =
                min(
                    $paidAmount,
                    $runningDue
                );

            $runningDue -= $paymentUsed;

            $extraPayment =
                max(
                    0,
                    $paidAmount - $paymentUsed
                );

            $runningAdvance += $extraPayment;
        }
    }


    /* ---------------------------------------------------------
       PAYMENT
       --------------------------------------------------------- */

    elseif ($type === 'payment') {

        $totalPayment += $paidAmount;
        $totalDiscount += $discountAmount;


        /*
         * Payment discount reduces current Due first.
         */
        $discountUsed =
            min(
                $discountAmount,
                $runningDue
            );

        $runningDue -= $discountUsed;


        /*
         * Payment reduces Due.
         */
        $paymentUsed =
            min(
                $paidAmount,
                $runningDue
            );

        $runningDue -= $paymentUsed;


        /*
         * Any amount above Due becomes Advance.
         */
        $extraPayment =
            max(
                0,
                $paidAmount - $paymentUsed
            );

        $runningAdvance += $extraPayment;
    }


    /*
     * Store freshly calculated values for display.
     */
    $row['balance_after'] =
        max(
            0,
            $runningDue
        );

    $row['advance_after'] =
        max(
            0,
            $runningAdvance
        );
}

unset($row);


/* =========================================================
   CURRENT BALANCE
========================================================= */

$currentBalance =
    max(
        0,
        $runningDue
    );

$currentAdvance =
    max(
        0,
        $runningAdvance
    );


/* =========================================================
   PHOTO
========================================================= */

$photo =
    "../assets/images/default-user.png";

if (
    !empty($student['photo'])
) {

    $tmp =
        "../../uploads/students/"
        .
        $student['photo'];

    if (
        file_exists($tmp)
    ) {

        $photo = $tmp;
    }
}

?>

<!doctype html>

<html lang="hi">

<head>

<meta charset="utf-8">

<meta
    name="viewport"
    content="
        width=device-width,
        initial-scale=1,
        maximum-scale=1
    "
>

<title>

<?php
echo h(
    $student['student_name']
);
?>

• Fee Ledger

</title>


<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>


<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>


<style>

/* =====================================================
GLOBAL
===================================================== */

*{
    box-sizing:border-box;
}

html{
    scroll-behavior:smooth;
}

body{

    margin:0;

    background:#eef2f7;

    font-family:
        Arial,
        "Noto Sans Devanagari",
        sans-serif;

    color:#172033;
}


/* =====================================================
MAIN
===================================================== */

.ledger{

    max-width:760px;

    min-height:100vh;

    margin:auto;

    background:#f5f7fb;

    box-shadow:
        0 0 35px
        rgba(0,0,0,.08);
}


/* =====================================================
HEADER
===================================================== */

.header{

    color:#fff;

    padding:
        18px
        15px
        20px;

    background:
        linear-gradient(
            145deg,
            #2563eb,
            #4338ca
        );

    border-radius:
        0
        0
        28px
        28px;

    box-shadow:
        0 12px 28px
        rgba(37,99,235,.25);
}


/* =====================================================
TOP
===================================================== */

.top{

    display:flex;

    align-items:center;

    gap:9px;
}


.top-btn{

    width:42px;

    height:42px;

    display:grid;

    place-items:center;

    color:#fff;

    text-decoration:none;

    border-radius:13px;

    background:
        rgba(255,255,255,.14);

    border:
        1px solid
        rgba(255,255,255,.22);

    transition:.2s;
}

.top-btn:hover{

    background:
        rgba(255,255,255,.25);

    transform:
        translateY(-2px);
}


.top-title{

    flex:1;

    min-width:0;
}


.top-title b{

    display:block;

    font-size:17px;
}


.top-title small{

    opacity:.8;

    font-size:11px;
}


/* =====================================================
STUDENT
===================================================== */

.student{

    display:flex;

    align-items:center;

    gap:12px;

    margin-top:17px;
}


.student img{

    width:68px;

    height:68px;

    object-fit:cover;

    border-radius:50%;

    border:
        3px solid #fff;

    box-shadow:
        0 8px 18px
        rgba(0,0,0,.18);
}


.name{

    font-size:20px;

    font-weight:900;
}


.meta{

    font-size:11px;

    opacity:.86;

    line-height:1.55;
}


/* =====================================================
SUMMARY
===================================================== */

.summary{

    margin-top:16px;

    padding:13px;

    border-radius:19px;

    background:
        rgba(255,255,255,.13);

    border:
        1px solid
        rgba(255,255,255,.2);
}


.summary-grid{

    display:grid;

    grid-template-columns:
        repeat(3,1fr);
}


.summary-item{

    text-align:center;

    border-right:
        1px solid
        rgba(255,255,255,.2);
}


.summary-item:last-child{

    border:0;
}


.summary-label{

    font-size:9px;

    opacity:.78;
}


.summary-value{

    font-size:14px;

    font-weight:900;

    margin-top:3px;
}


.due{

    color:#ffe44d;
}


/* =====================================================
TIMELINE
===================================================== */

.timeline{

    padding:
        15px
        12px
        125px;
}


/* =====================================================
DATE
===================================================== */

.date{

    display:flex;

    align-items:center;

    gap:7px;

    margin:
        18px
        0
        12px;
}


.date:before,
.date:after{

    content:"";

    height:1px;

    flex:1;

    background:#dbe3ec;
}


.date span{

    padding:
        6px
        12px;

    border-radius:20px;

    background:#e4eaf1;

    color:#667386;

    font-size:10px;

    font-weight:800;
}


/* =====================================================
TRANSACTION ROW
===================================================== */

.rowtx{

    display:flex;

    margin-bottom:13px;
}


.left{

    justify-content:flex-start;
}


.right{

    justify-content:flex-end;
}


/* =====================================================
TRANSACTION CARD
===================================================== */

.cardtx{

    width:
        min(94%,410px);

    padding:14px;

    background:#fff;

    border:
        1px solid #e4eaf1;

    border-radius:19px;

    box-shadow:
        0 8px 20px
        rgba(15,23,42,.07);

    transition:
        transform .18s ease,
        box-shadow .18s ease;
}


.cardtx:hover{

    transform:
        translateY(-2px);

    box-shadow:
        0 12px 25px
        rgba(15,23,42,.10);
}


.left .cardtx{

    border-left:
        5px solid #2563eb;

    border-bottom-left-radius:6px;
}


.right .cardtx{

    border-right:
        5px solid #16a34a;

    border-bottom-right-radius:6px;

    background:#fbfffc;
}


/* =====================================================
CANCELLED
===================================================== */

.cancelled{

    border:
        1px solid #fecaca !important;

    background:#fff7f7 !important;

    opacity:.82;
}


/* =====================================================
HEADER TRANSACTION
===================================================== */

.txhead{

    display:flex;

    justify-content:space-between;

    gap:8px;
}


.amount{

    font-size:21px;

    font-weight:950;
}


.feeamount{

    color:#2563eb;
}


.payamount{

    color:#16a34a;
}


.cancelamount{

    color:#dc2626;

    text-decoration:
        line-through;
}


/* =====================================================
BADGE
===================================================== */

.badge{

    height:max-content;

    padding:
        5px
        8px;

    border-radius:9px;

    font-size:9px;

    font-weight:900;
}


.badge-fee{

    color:#1d4ed8;

    background:#dbeafe;
}


.badge-pay{

    color:#15803d;

    background:#dcfce7;
}


.badge-cancel{

    color:#b91c1c;

    background:#fee2e2;
}


/* =====================================================
TITLE
===================================================== */

.title{

    margin-top:6px;

    font-size:13px;

    font-weight:850;
}


.time{

    margin-top:4px;

    color:#8793a2;

    font-size:10px;
}


/* =====================================================
INFO
===================================================== */

.info{

    display:grid;

    grid-template-columns:
        1fr 1fr;

    gap:7px;

    margin-top:11px;
}


.info-box{

    padding:8px;

    border-radius:11px;

    background:#f6f8fb;
}


.info-label{

    color:#8a96a5;

    font-size:9px;
}


.info-value{

    margin-top:2px;

    font-size:12px;

    font-weight:800;

    word-break:break-word;
}


/* =====================================================
REMARKS
===================================================== */

.remarks{

    margin-top:10px;

    padding:9px;

    border-radius:11px;

    background:#f6f8fb;

    color:#596577;

    font-size:11px;

    line-height:1.5;
}


/* =====================================================
ACTIONS
===================================================== */

.actions{

    display:flex;

    justify-content:flex-end;

    gap:6px;

    margin-top:11px;

    flex-wrap:wrap;
}


.action{

    min-height:35px;

    padding:
        6px
        10px;

    border-radius:10px;

    border:
        1px solid #dbe3ec;

    background:#fff;

    text-decoration:none;

    font-size:11px;

    font-weight:800;
}


.edit{

    color:#1d4ed8;

    border-color:#bfdbfe;

    background:#eff6ff;
}


.delete{

    color:#b91c1c;

    border-color:#fecaca;

    background:#fff7f7;
}


.receipt{

    color:#15803d;

    border-color:#bbf7d0;

    background:#f0fdf4;
}


/* =====================================================
EMPTY
===================================================== */

.empty{

    text-align:center;

    padding:
        70px
        20px;

    color:#7b8795;
}


/* =====================================================
BOTTOM
===================================================== */

.bottom{

    position:fixed;

    left:50%;

    bottom:0;

    transform:
        translateX(-50%);

    width:
        min(760px,100%);

    padding:
        10px
        12px;

    background:
        rgba(255,255,255,.96);

    border-top:
        1px solid #dfe6ee;

    box-shadow:
        0 -8px 25px
        rgba(0,0,0,.09);

    z-index:999;
}


.bottom-grid{

    display:grid;

    grid-template-columns:
        1fr 1fr;

    gap:8px;
}


.bottom a{

    min-height:53px;

    display:flex;

    align-items:center;

    justify-content:center;

    gap:8px;

    color:#fff;

    text-decoration:none;

    border-radius:15px;

    font-size:14px;

    font-weight:900;

    box-shadow:
        0 8px 18px
        rgba(0,0,0,.13);

    transition:.2s;
}


.bottom a:hover{

    transform:
        translateY(-2px);
}


.bottom a:active{

    transform:
        translateY(2px)
        scale(.98);
}


.payment-btn{

    background:
        linear-gradient(
            145deg,
            #16a34a,
            #15803d
        );
}


.fee-btn{

    background:
        linear-gradient(
            145deg,
            #2563eb,
            #4338ca
        );
}



/* =====================================================
COMPACT TRANSACTION CARDS
===================================================== */

.compact-card{
    padding:12px 14px 10px;
    border-radius:18px;
}

.compact-main{
    display:flex;
    align-items:center;
    gap:10px;
}

.compact-amount{
    flex:0 0 auto;
    font-size:20px;
    font-weight:950;
    white-space:nowrap;
}

.compact-text{
    min-width:0;
    flex:1;
}

.compact-title{
    font-size:14px;
    font-weight:900;
    color:#172033;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
}

.compact-remark{
    margin-top:3px;
    color:#64748b;
    font-size:11px;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
}

.eye-btn{
    flex:0 0 auto;
    width:38px;
    height:38px;
    display:grid;
    place-items:center;
    border:1px solid #dbe4ee;
    border-radius:12px;
    background:#f8fafc;
    color:#2563eb;
    cursor:pointer;
    font-size:15px;
}

.details{
    display:none;
    margin-top:10px;
    padding-top:10px;
    border-top:1px dashed #dbe3ec;
}

.details.open{
    display:block;
}

.details-grid{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:7px;
}

.detail-box{
    padding:9px 10px;
    border-radius:12px;
    background:#f5f7fa;
}

.detail-label{
    color:#94a3b8;
    font-size:10px;
    margin-bottom:3px;
}

.detail-value{
    color:#172033;
    font-size:12px;
    font-weight:850;
    word-break:break-word;
}

.after-status{
    text-align:center;
    margin:7px auto 16px;
    font-size:12px;
    font-weight:900;
}

.status-due{
    color:#dc2626;
}

.status-paid{
    color:#15803d;
}

 .status-advance{
    color:#7c3aed;
}

.status-deleted{
    color:#dc2626;
}

.compact-actions{
    display:flex;
    justify-content:flex-end;
    flex-wrap:wrap;
    gap:6px;
    margin-top:9px;
}

@media(max-width:430px){
    .compact-amount{
        font-size:18px;
    }

    .compact-title{
        font-size:13px;
    }

    .details-grid{
        grid-template-columns:1fr 1fr;
    }

    .compact-card{
        padding:11px 12px 9px;
    }
}

/* =====================================================
MOBILE
===================================================== */

@media(max-width:430px){

    .student img{

        width:60px;

        height:60px;
    }


    .name{

        font-size:17px;
    }


    .summary-value{

        font-size:11px;
    }


    .timeline{

        padding-left:8px;

        padding-right:8px;
    }


    .cardtx{

        width:95%;
    }


    .info{

        grid-template-columns:
            1fr 1fr;
    }


    .action{

        padding:
            6px
            8px;

        font-size:10px;
    }

}

</style>

</head>


<body>


<div class="ledger">


<!-- =====================================================
HEADER
===================================================== -->

<div class="header">


    <div class="top">


        <a
            href="index.php"
            class="top-btn"
        >

            <i
                class="fa-solid
                fa-arrow-left">
            </i>

        </a>


        <div class="top-title">

            <b>
                Fee Ledger
            </b>

            <small>
                Student Payment History
            </small>

        </div>


        <a
            href="receipt_history.php?id=<?php echo $studentId; ?>"
            class="top-btn"
            title="Receipt History"
        >

            <i
                class="fa-solid
                fa-receipt">
            </i>

        </a>


    </div>


    <!-- =================================================
    STUDENT
    ================================================= -->

    <div class="student">


        <img
            src="<?php
                echo h($photo);
            ?>"
            alt="Student"
        >


        <div>


            <div class="name">

                <?php
                echo h(
                    $student[
                        'student_name'
                    ]
                );
                ?>

            </div>


            <div class="meta">


                <?php

                if (
                    !empty(
                        $student[
                            'father_name'
                        ]
                    )
                ) {

                    echo
                        'Father: '
                        .
                        h(
                            $student[
                                'father_name'
                            ]
                        );
                }

                ?>


                <?php

                if (
                    !empty(
                        $student['class']
                    )
                ) {

                    echo
                        ' • Class '
                        .
                        h(
                            $student['class']
                        );
                }

                ?>


                <?php

                if (
                    !empty(
                        $student['roll_no']
                    )
                ) {

                    echo
                        ' • Roll '
                        .
                        h(
                            $student['roll_no']
                        );
                }

                ?>


                <br>


                <?php

                if (
                    !empty(
                        $student[
                            'admission_no'
                        ]
                    )
                ) {

                    echo
                        'Admission: '
                        .
                        h(
                            $student[
                                'admission_no'
                            ]
                        );
                }

                ?>


            </div>


        </div>


    </div>


    <!-- =================================================
    SUMMARY
    ================================================= -->

    <div class="summary">


        <div class="summary-grid">


            <div class="summary-item">


                <div class="summary-label">
                    Fee
                </div>


                <div class="summary-value">

                    <?php
                    echo money(
                        $totalFee
                    );
                    ?>

                </div>


            </div>


            <div class="summary-item">


                <div class="summary-label">
                    Discount
                </div>


                <div class="summary-value">

                    <?php
                    echo money(
                        $totalDiscount
                    );
                    ?>

                </div>


            </div>


            <div class="summary-item">


                <div class="summary-label">
                    Paid
                </div>


                <div class="summary-value">

                    <?php
                    echo money(
                        $totalPayment
                    );
                    ?>

                </div>


            </div>


            <div
                class="summary-item"
                style="border:0;"
            >


                <div class="summary-label">
                    Due
                </div>


                <div class="summary-value due">

                    <?php
                    echo money(
                        $currentBalance
                    );
                    ?>

                </div>


            </div>


        </div>


    </div>


</div>


<!-- =====================================================
TIMELINE
===================================================== -->

<div class="timeline">


<?php

$currentDate = '';

/*
 * IMPORTANT:
 *
 * यहाँ array_reverse() नहीं लगाना है।
 *
 * $transactions पहले से ASC हैं।
 *
 * इसलिए:
 *
 * पुरानी entry
 *       ↓
 * नई entry
 *       ↓
 * सबसे नीचे latest entry
 *
 */

foreach (
    $transactions
    as $row
):

    $cancelled =
        (($row['status'] ?? 'Active') === 'Cancelled');

    $dateValue =
        !empty($row['payment_date'])
        ? $row['payment_date']
        : (
            !empty($row['entry_date'])
            ? $row['entry_date']
            : (
                !empty($row['created_at'])
                ? substr($row['created_at'], 0, 10)
                : date('Y-m-d')
            )
        );

    $timeValue =
        !empty($row['payment_time'])
        ? $row['payment_time']
        : (
            !empty($row['entry_time'])
            ? $row['entry_time']
            : (
                !empty($row['created_at'])
                ? substr($row['created_at'], 11, 8)
                : '00:00:00'
            )
        );

    $dateStamp = strtotime($dateValue);
    $timeStamp = strtotime($timeValue);

    $date = $dateStamp ? date('d/m/y', $dateStamp) : date('d/m/y');
    $time = $timeStamp ? date('h:i A', $timeStamp) : '--:--';

    $type = $row['transaction_type'] ?? '';

    $amount = (float)($row['amount'] ?? 0);
    $paidAmount = (float)($row['paid_amount'] ?? 0);
    $discountAmount = (float)($row['discount'] ?? 0);
    $balanceAfter = max(0, (float)($row['balance_after'] ?? 0));
    $advanceAfter = max(0, (float)($row['advance_after'] ?? 0));

    if ($cancelled) {
        $statusText = 'Deleted';
        $statusClass = 'status-deleted';
    } elseif ($advanceAfter > 0) {
        $statusText = 'Advance ' . money($advanceAfter);
        $statusClass = 'status-advance';
    } elseif ($balanceAfter > 0) {
        $statusText = 'Due ' . money($balanceAfter);
        $statusClass = 'status-due';
    } else {
        $statusText = 'Paid ✓';
        $statusClass = 'status-paid';
    }

    if ($currentDate !== $date):
        $currentDate = $date;
?>
<div class="date">
    <span><?php echo h($date); ?></span>
</div>
<?php endif; ?>

<?php if ($cancelled): ?>

<div class="rowtx <?php echo $type === 'fee' ? 'left' : 'right'; ?>">
    <div class="cardtx cancelled compact-card">

        <div class="compact-main">
            <div class="compact-amount cancelamount">
                <?php echo $type === 'fee' ? '↑ ' . money($amount) : '↓ ' . money($paidAmount); ?>
            </div>

            <div class="compact-text">
                <div class="compact-title">Transaction Deleted</div>

                <?php if (!empty($row['remarks'])): ?>
                    <div class="compact-remark">
                        <?php echo h($row['remarks']); ?>
                    </div>
                <?php endif; ?>
            </div>

            <button type="button" class="eye-btn" onclick="toggleDetails(this)" aria-label="View details">
                <i class="fa-solid fa-eye"></i>
            </button>
        </div>

        <div class="details">
            <div class="details-grid">
                <div class="detail-box">
                    <div class="detail-label">Date</div>
                    <div class="detail-value"><?php echo h($date); ?></div>
                </div>
                <div class="detail-box">
                    <div class="detail-label">Time</div>
                    <div class="detail-value"><?php echo h($time); ?></div>
                </div>
            </div>
        </div>

    </div>
</div>

<?php elseif ($type === 'fee'): ?>

<div class="rowtx left">
    <div class="cardtx compact-card">

        <div class="compact-main">
            <div class="compact-amount feeamount">
                ↑ <?php echo money($amount); ?>
            </div>

            <div class="compact-text">
                <div class="compact-title">Fee Added</div>

                <div class="compact-remark">
                    <i class="fa-solid fa-circle-info"></i>
                    Details देखने के लिए Eye दबाएँ
                </div>
            </div>

            <button type="button" class="eye-btn" onclick="toggleDetails(this)" aria-label="View details">
                <i class="fa-solid fa-eye"></i>
            </button>
        </div>

        <div class="details">

            <div class="details-grid">

                <div class="detail-box">
                    <div class="detail-label">Fee Amount</div>
                    <div class="detail-value"><?php echo money($amount); ?></div>
                </div>

                <div class="detail-box">
                    <div class="detail-label">Fee Type</div>
                    <div class="detail-value"><?php echo h($row['fee_type'] ?? '-'); ?></div>
                </div>

                <div class="detail-box">
                    <div class="detail-label">Month / Year</div>
                    <div class="detail-value">
                        <?php
                        echo h(
                            trim(
                                ($row['month'] ?? '')
                                . (
                                    !empty($row['year'])
                                    ? ' / ' . $row['year']
                                    : ''
                                )
                            ) ?: '-'
                        );
                        ?>
                    </div>
                </div>

                <div class="detail-box">
                    <div class="detail-label">Fee Date</div>
                    <div class="detail-value"><?php echo h($date); ?></div>
                </div>

            </div>

            <div class="compact-actions">

                <a
                    href="#"
                    class="action edit"
                    onclick="openEditConfirm('fee', <?php echo (int)$row['id']; ?>); return false;"
                >
                    <i class="fa-solid fa-pen"></i>
                    Edit
                </a>

                <a
                    href="#"
                    class="action delete"
                    onclick="openDeleteConfirm('fee', <?php echo (int)$row['id']; ?>, <?php echo (int)$studentId; ?>); return false;"
                >
                    <i class="fa-solid fa-trash"></i>
                    Delete
                </a>

            </div>
        </div>

    </div>
</div>

<div class="after-status <?php echo $statusClass; ?>">
    <?php echo h($statusText); ?>
</div>

<?php else: ?>

<div class="rowtx right">
    <div class="cardtx compact-card">

        <div class="compact-main">

            <div class="compact-amount payamount">
                ↓ <?php echo money($paidAmount); ?>
            </div>

            <div class="compact-text">
                <div class="compact-title">Payment Received</div>

                <div class="compact-remark">
                    <i class="fa-solid fa-circle-info"></i>
                    Details देखने के लिए Eye दबाएँ
                </div>
            </div>

            <button type="button" class="eye-btn" onclick="toggleDetails(this)" aria-label="View details">
                <i class="fa-solid fa-eye"></i>
            </button>

        </div>

        <div class="details">

            <div class="details-grid">

                <div class="detail-box">
                    <div class="detail-label">Payment</div>
                    <div class="detail-value" style="color:#15803d;">
                        <?php echo money($paidAmount); ?>
                    </div>
                </div>

                <div class="detail-box">
                    <div class="detail-label">Discount</div>
                    <div class="detail-value" style="color:#7c3aed;">
                        <?php echo money($discountAmount); ?>
                    </div>
                </div>

                <div class="detail-box">
                    <div class="detail-label">Balance After</div>
                    <div class="detail-value" style="color:#dc2626;">
                        <?php echo money($balanceAfter); ?>
                    </div>
                </div>

                <div class="detail-box">
                    <div class="detail-label">Payment Mode</div>
                    <div class="detail-value">
                        <?php echo h($row['payment_mode'] ?? '-'); ?>
                    </div>
                </div>

                <div class="detail-box">
                    <div class="detail-label">Payment Date</div>
                    <div class="detail-value"><?php echo h($date); ?></div>
                </div>

                <div class="detail-box">
                    <div class="detail-label">Time</div>
                    <div class="detail-value"><?php echo h($time); ?></div>
                </div>

                <?php if (!empty($row['receipt_no'])): ?>
                <div class="detail-box" style="grid-column:1/-1;">
                    <div class="detail-label">Receipt No.</div>
                    <div class="detail-value"><?php echo h($row['receipt_no']); ?></div>
                </div>
                <?php endif; ?>

            </div>

            <div class="compact-actions">

                <a
                    href="receipt.php?id=<?php echo (int)$row['id']; ?>"
                    class="action receipt"
                >
                    <i class="fa-solid fa-receipt"></i>
                    Receipt
                </a>

                <a
                    href="#"
                    class="action edit"
                    onclick="openEditConfirm('payment', <?php echo (int)$row['id']; ?>, <?php echo (int)$studentId; ?>); return false;"
                >
                    <i class="fa-solid fa-pen"></i>
                    Edit
                </a>

                <a
                    href="#"
                    class="action delete"
                    onclick="openDeleteConfirm('payment', <?php echo (int)$row['id']; ?>, <?php echo (int)$studentId; ?>); return false;"
                >
                    <i class="fa-solid fa-trash"></i>
                    Delete
                </a>

            </div>
        </div>

    </div>
</div>

<div class="after-status <?php echo $statusClass; ?>">
    <?php echo h($statusText); ?>
</div>

<?php endif; ?>

<?php
endforeach;


?>


<!-- =====================================================
NO TRANSACTION
===================================================== -->

<?php

if (
    count($transactions) === 0
):

?>


<div class="empty">


    <i
        class="fa-solid fa-wallet"
        style="
            font-size:55px;
            color:#b7c1cc;
        "
    >
    </i>


    <h5 class="mt-3">

        No Fee Activity

    </h5>


    <div>

        इस student की अभी कोई
        fee/payment entry नहीं है।

    </div>


</div>


<?php endif; ?>


</div>


<!-- =====================================================
BOTTOM ACTIONS
===================================================== -->

<div class="bottom">


    <div class="bottom-grid">


        <a
            href="receive_fee.php?id=<?php
                echo $studentId;
            ?>"
            class="payment-btn"
        >

            <i
                class="fa-solid
                fa-money-bill-wave">
            </i>

            Payment

        </a>


        <a
            href="add.php?student_id=<?php
                echo (int)$studentId;
            ?>"
            class="fee-btn"
        >

            <i
                class="fa-solid fa-plus">
            </i>

            Add Fee

        </a>


    </div>


</div>


</div>




<!-- =====================================================
     GLASS DELETE CONFIRMATION
===================================================== -->
<div class="modal fade" id="deleteConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content glass-modal">
            <div class="glass-icon danger">
                <i class="fa-solid fa-trash"></i>
            </div>

            <div class="glass-title">Delete Transaction?</div>

            <div class="glass-text" id="deleteConfirmText">
                क्या आप इस transaction को delete करना चाहते हैं?
            </div>

            <div class="glass-actions">
                <button type="button"
                        class="glass-btn glass-cancel"
                        data-bs-dismiss="modal">
                    Cancel
                </button>

                <button type="button"
                        class="glass-btn glass-delete"
                        onclick="openPasswordVerification()">
                    <i class="fa-solid fa-trash"></i>
                    Delete
                </button>
            </div>
        </div>
    </div>
</div>



<!-- =====================================================
     GLASS EDIT CONFIRMATION
===================================================== -->
<div class="modal fade" id="editConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content glass-modal">

            <div class="glass-icon edit-icon">
                <i class="fa-solid fa-pen"></i>
            </div>

            <div class="glass-title">Edit Transaction?</div>

            <div class="glass-text" id="editConfirmText">
                क्या आप इस transaction को edit करना चाहते हैं?
            </div>

            <div class="glass-actions">
                <button type="button"
                        class="glass-btn glass-cancel"
                        data-bs-dismiss="modal">
                    Cancel
                </button>

                <button type="button"
                        class="glass-btn glass-edit"
                        onclick="openEditPasswordVerification()">
                    <i class="fa-solid fa-pen"></i>
                    Edit
                </button>
            </div>

        </div>
    </div>
</div>


<!-- =====================================================
     GLASS ADMIN PASSWORD
===================================================== -->
<div class="modal fade" id="adminPasswordModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content glass-modal">
            <div class="glass-icon lock">
                <i class="fa-solid fa-lock"></i>
            </div>

            <div class="glass-title">Admin Verification</div>

            <div class="glass-text">
                Delete करने के लिए Admin Password डालें।
            </div>

            <div class="password-wrap">
                <input
                    type="password"
                    id="ledgerAdminPassword"
                    class="password-input"
                    placeholder="Admin Password"
                    autocomplete="current-password"
                >

                <button type="button"
                        class="password-eye"
                        onclick="togglePasswordVisibility()">
                    <i class="fa-solid fa-eye" id="passwordEyeIcon"></i>
                </button>
            </div>

            <div id="ledgerPasswordError" class="password-error"></div>

            <div class="glass-actions">
                <button type="button"
                        class="glass-btn glass-cancel"
                        data-bs-dismiss="modal">
                    Cancel
                </button>

                <button type="button"
                        class="glass-btn glass-verify"
                        id="verifyDeleteBtn"
                        onclick="verifyDeletePassword()">
                    <i class="fa-solid fa-shield-halved"></i>
                    Verify & Delete
                </button>
            </div>
        </div>
    </div>
</div>


<style>
.glass-modal{
    position:relative;
    overflow:hidden;
    padding:28px 22px 22px;
    border:1px solid rgba(255,255,255,.55);
    border-radius:28px;
    background:linear-gradient(145deg,rgba(255,255,255,.90),rgba(239,246,255,.78));
    backdrop-filter:blur(24px);
    -webkit-backdrop-filter:blur(24px);
    box-shadow:0 25px 70px rgba(15,23,42,.28),inset 0 1px 0 rgba(255,255,255,.9);
    text-align:center;
}
.glass-modal:before{
    content:"";
    position:absolute;
    width:190px;height:190px;
    top:-105px;right:-85px;
    border-radius:50%;
    background:rgba(255,255,255,.55);
    filter:blur(8px);
    pointer-events:none;
}
.glass-icon{
    width:68px;height:68px;
    margin:0 auto 14px;
    display:grid;place-items:center;
    border-radius:22px;
    font-size:27px;
    position:relative;z-index:1;
}
.glass-icon.danger{
    color:#dc2626;
    background:rgba(254,226,226,.85);
    border:1px solid rgba(248,113,113,.35);
}
.glass-icon.lock{
    color:#2563eb;
    background:rgba(219,234,254,.85);
    border:1px solid rgba(96,165,250,.35);
}
.glass-title{
    position:relative;z-index:1;
    font-size:21px;font-weight:950;color:#172033;
}
.glass-text{
    position:relative;z-index:1;
    margin:8px auto 0;
    max-width:390px;
    color:#64748b;
    font-size:12px;line-height:1.65;
}
.glass-actions{
    position:relative;z-index:1;
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:9px;
    margin-top:20px;
}
.glass-btn{
    min-height:48px;
    border:0;border-radius:14px;
    font-size:13px;font-weight:900;
    cursor:pointer;
}
.glass-cancel{
    color:#475569;
    background:rgba(226,232,240,.82);
    border:1px solid #dbe3ec;
}
.glass-delete{
    color:#fff;
    background:linear-gradient(145deg,#ef4444,#b91c1c);
    box-shadow:0 9px 20px rgba(220,38,38,.22);
}
.glass-verify{
    color:#fff;
    background:linear-gradient(145deg,#2563eb,#4338ca);
    box-shadow:0 9px 20px rgba(37,99,235,.22);
}
.password-wrap{
    position:relative;z-index:1;
    margin-top:16px;
}
.password-input{
    width:100%;height:52px;
    padding:0 50px 0 15px;
    border:1px solid #dbe3ec;
    border-radius:15px;
    outline:none;
    background:rgba(255,255,255,.86);
    font-size:15px;
}
.password-input:focus{
    border-color:#647cff;
    box-shadow:0 0 0 4px rgba(37,99,235,.10);
}
.password-eye{
    position:absolute;top:0;right:0;
    width:48px;height:52px;
    border:0;background:transparent;
    color:#64748b;cursor:pointer;
}
.glass-icon.edit-icon{
    color:#2563eb;
    background:rgba(219,234,254,.85);
    border:1px solid rgba(96,165,250,.35);
}

.glass-edit{
    color:#fff;
    background:linear-gradient(145deg,#2563eb,#4338ca);
    box-shadow:0 9px 20px rgba(37,99,235,.22);
}

.password-error{
    position:relative;z-index:1;
    min-height:18px;
    margin-top:8px;
    color:#dc2626;
    font-size:11px;font-weight:800;
}
</style>


<script>
let deleteType = "";
let deleteId = 0;
let deleteStudentId = 0;


let editType = "";
let editId = 0;
let editReturnId = 0;

function openEditConfirm(type, id, returnId) {
    editType = type;
    editId = id;
    editReturnId = returnId || 0;

    const label = type === "payment" ? "Payment" : "Fee";

    document.getElementById("editConfirmText").innerHTML =
        "क्या आप इस <b>" + label + "</b> को Edit करना चाहते हैं?<br>" +
        "Edit करने से पहले Admin Password verification जरूरी है।";

    const el = document.getElementById("editConfirmModal");
    bootstrap.Modal.getOrCreateInstance(el).show();
}

function openEditPasswordVerification() {
    const firstEl = document.getElementById("editConfirmModal");
    const firstModal = bootstrap.Modal.getInstance(firstEl);
    if (firstModal) firstModal.hide();

    document.getElementById("ledgerAdminPassword").value = "";
    document.getElementById("ledgerPasswordError").textContent = "";

    const btn = document.getElementById("verifyDeleteBtn");
    btn.disabled = false;
    btn.innerHTML = '<i class="fa-solid fa-shield-halved"></i> Verify & Continue';

    setTimeout(function () {
        const el = document.getElementById("adminPasswordModal");
        bootstrap.Modal.getOrCreateInstance(el).show();

        setTimeout(function () {
            document.getElementById("ledgerAdminPassword").focus();
        }, 250);
    }, 180);
}

function openDeleteConfirm(type, id, studentId) {
    deleteType = type;
    deleteId = id;
    deleteStudentId = studentId || 0;

    const label = type === "payment" ? "Payment" : "Fee";

    document.getElementById("deleteConfirmText").innerHTML =
        "क्या आप इस <b>" + label + "</b> को Delete करना चाहते हैं?<br>" +
        "यह Soft Delete होगा और database से permanently delete नहीं होगा।";

    const el = document.getElementById("deleteConfirmModal");
    const modal = bootstrap.Modal.getOrCreateInstance(el);
    modal.show();
}

function openPasswordVerification() {
    const firstEl = document.getElementById("deleteConfirmModal");
    const firstModal = bootstrap.Modal.getInstance(firstEl);
    if (firstModal) firstModal.hide();

    document.getElementById("ledgerAdminPassword").value = "";
    document.getElementById("ledgerPasswordError").textContent = "";

    const btn = document.getElementById("verifyDeleteBtn");
    btn.disabled = false;
    btn.innerHTML = '<i class="fa-solid fa-shield-halved"></i> Verify & Delete';

    setTimeout(function () {
        const el = document.getElementById("adminPasswordModal");
        const modal = bootstrap.Modal.getOrCreateInstance(el);
        modal.show();

        setTimeout(function () {
            document.getElementById("ledgerAdminPassword").focus();
        }, 250);
    }, 180);
}

function togglePasswordVisibility() {
    const input = document.getElementById("ledgerAdminPassword");
    const icon = document.getElementById("passwordEyeIcon");

    if (input.type === "password") {
        input.type = "text";
        icon.className = "fa-solid fa-eye-slash";
    } else {
        input.type = "password";
        icon.className = "fa-solid fa-eye";
    }
}

function verifyDeletePassword() {
    const password = document.getElementById("ledgerAdminPassword").value.trim();
    const errorBox = document.getElementById("ledgerPasswordError");
    const btn = document.getElementById("verifyDeleteBtn");

    errorBox.textContent = "";

    if (!password) {
        errorBox.textContent = "Admin Password डालें।";
        return;
    }

    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Verifying...';

    fetch("/admin/security/verify.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8"
        },
        body: "password=" + encodeURIComponent(password)
    })
    .then(function (response) {
        if (!response.ok) {
            throw new Error("HTTP " + response.status);
        }
        return response.json();
    })
    .then(function (data) {
        if (data.status === "success") {

            if (editType !== "") {

                if (editType === "payment") {
                    window.location.href =
                        "edit_payment.php?id=" +
                        encodeURIComponent(editId) +
                        "&return_id=" +
                        encodeURIComponent(editReturnId);
                } else {
                    window.location.href =
                        "edit_fee.php?id=" + encodeURIComponent(editId);
                }

                return;
            }

            if (deleteType === "payment") {
                window.location.href =
                    "delete_payment.php?id=" + encodeURIComponent(deleteId) + "&student_id=" + encodeURIComponent(deleteStudentId);
            } else {
                window.location.href =
                    "delete_fee.php?id=" + encodeURIComponent(deleteId) + "&student_id=" + encodeURIComponent(deleteStudentId);
            }

            return;
        }

        errorBox.textContent =
            data.message || "Admin Password गलत है।";

        btn.disabled = false;
        btn.innerHTML =
            '<i class="fa-solid fa-shield-halved"></i> Verify & Delete';
    })
    .catch(function (error) {
        console.error(error);
        errorBox.textContent =
            "Security verification में समस्या हुई। कृपया फिर कोशिश करें।";

        btn.disabled = false;
        btn.innerHTML =
            '<i class="fa-solid fa-shield-halved"></i> Verify & Delete';
    });
}

document.addEventListener("keydown", function (event) {
    const modal = document.getElementById("adminPasswordModal");

    if (
        event.key === "Enter" &&
        modal &&
        modal.classList.contains("show")
    ) {
        verifyDeletePassword();
    }
});
</script>

<script>
function toggleDetails(button) {
    const card = button.closest('.cardtx');
    const details = card.querySelector('.details');

    if (!details) return;

    const opened = details.classList.toggle('open');

    button.innerHTML = opened
        ? '<i class="fa-solid fa-eye-slash"></i>'
        : '<i class="fa-solid fa-eye"></i>';

    button.setAttribute(
        'aria-label',
        opened ? 'Hide details' : 'View details'
    );
}
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>