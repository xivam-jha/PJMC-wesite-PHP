<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    header("Location:auto_monthly_fee.php");
    exit;
}


/* =========================================================
   AUTO FEE SETTING
========================================================= */

$stmt = $conn->prepare("
    SELECT
        a.*,
        s.student_name,
        s.admission_no,
        s.mobile,
        s.class
    FROM auto_monthly_fees a
    LEFT JOIN students s
        ON s.id = a.student_id
    WHERE a.id = ?
    LIMIT 1
");

$stmt->execute([$id]);

$autoFee = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$autoFee) {
    $_SESSION['error'] = "Auto Fee setting not found.";
    header("Location:auto_monthly_fee.php");
    exit;
}

$studentId = (int)$autoFee['student_id'];


/* =========================================================
   FEE HISTORY
   सिर्फ इसी student की automatic monthly fee entries
========================================================= */

$historyStmt = $conn->prepare("
    SELECT
        id,
        entry_date,
        entry_time,
        amount,
        paid_amount,
        discount,
        balance_after,
        advance_after,
        payment_mode,
        receipt_no,
        remarks,
        status
    FROM fees
    WHERE
        student_id = ?
        AND is_deleted = 0
        AND status = 'Active'
        AND (
            remarks LIKE 'Automatic Monthly Fee - %'
            OR transaction_type = 'fee'
               AND remarks LIKE '%Automatic Monthly Fee%'
        )
    ORDER BY entry_date DESC, id DESC
");

$historyStmt->execute([$studentId]);

$history = $historyStmt->fetchAll(PDO::FETCH_ASSOC);


/* =========================================================
   TOTALS
========================================================= */

$totalEntries = count($history);
$totalAdded = 0;

foreach ($history as $item) {
    $totalAdded += (float)$item['amount'];
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1"
>

<title>Auto Fee History</title>

<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>

<link
    rel="stylesheet"
    href="../assets/css/admin.css"
>

<style>

.history-page{
    padding-bottom:40px;
}

.history-hero{
    background:linear-gradient(135deg,#0d6efd,#084298);
    color:#fff;
    border-radius:24px;
    padding:26px;
    margin-bottom:22px;
    box-shadow:0 15px 35px rgba(13,110,253,.20);
}

.history-hero h3{
    font-weight:800;
    margin:0;
}

.history-hero p{
    margin:6px 0 0;
    opacity:.88;
}

.student-card{
    background:#fff;
    border:1px solid #e9ecef;
    border-radius:20px;
    padding:22px;
    box-shadow:0 10px 30px rgba(0,0,0,.06);
    margin-bottom:22px;
}

.student-icon{
    width:55px;
    height:55px;
    border-radius:16px;
    display:flex;
    align-items:center;
    justify-content:center;
    background:#eaf2ff;
    color:#0d6efd;
    font-size:22px;
}

.student-name{
    font-size:20px;
    font-weight:800;
}

.student-meta{
    color:#7b8490;
    font-size:13px;
    margin-top:4px;
}

.info-card{
    background:#f8fafc;
    border:1px solid #edf0f3;
    border-radius:15px;
    padding:15px;
    height:100%;
}

.info-label{
    color:#7b8490;
    font-size:12px;
    margin-bottom:5px;
}

.info-value{
    font-weight:800;
    font-size:17px;
}

.amount{
    color:#198754;
}

.schedule{
    color:#0d6efd;
}

.history-card{
    background:#fff;
    border:1px solid #e9ecef;
    border-radius:20px;
    overflow:hidden;
    box-shadow:0 10px 30px rgba(0,0,0,.06);
}

.history-header{
    padding:20px 22px;
    border-bottom:1px solid #edf0f3;
}

.history-header h5{
    margin:0;
    font-weight:800;
}

.history-table{
    min-width:850px;
}

.history-table thead th{
    background:#f7f9fc;
    color:#56606d;
    font-size:12px;
    text-transform:uppercase;
    letter-spacing:.4px;
    padding:14px;
    white-space:nowrap;
}

.history-table tbody td{
    padding:14px;
    vertical-align:middle;
    border-color:#edf0f3;
}

.month-badge{
    display:inline-block;
    background:#eef5ff;
    color:#0d6efd;
    padding:7px 10px;
    border-radius:9px;
    font-weight:700;
    font-size:12px;
}

.status-badge{
    display:inline-block;
    background:#e8f7ef;
    color:#198754;
    padding:6px 10px;
    border-radius:20px;
    font-size:12px;
    font-weight:700;
}

.empty-history{
    text-align:center;
    padding:55px 20px;
    color:#7c8794;
}

.empty-history i{
    font-size:40px;
    margin-bottom:12px;
    color:#adb5bd;
}

@media(max-width:767px){

    .history-hero{
        padding:21px;
        border-radius:20px;
    }

    .student-card{
        padding:17px;
    }

}

</style>

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid mt-4 history-page">


<!-- =====================================================
     HERO
===================================================== -->

<div class="history-hero">

    <div class="d-flex align-items-center justify-content-between gap-3">

        <div>

            <h3>
                <i class="fa-solid fa-clock-rotate-left me-2"></i>
                Auto Fee History
            </h3>

            <p>
                इस student की automatic monthly fee की पूरी history
            </p>

        </div>

        <a
            href="auto_monthly_fee.php"
            class="btn btn-light"
        >
            <i class="fa-solid fa-arrow-left me-1"></i>
            Back
        </a>

    </div>

</div>


<!-- =====================================================
     STUDENT INFO
===================================================== -->

<div class="student-card">

    <div class="d-flex align-items-center gap-3 mb-4">

        <div class="student-icon">

            <i class="fa-solid fa-user-graduate"></i>

        </div>

        <div>

            <div class="student-name">

                <?php
                echo htmlspecialchars(
                    $autoFee['student_name']
                    ?? 'Student Deleted'
                );
                ?>

            </div>

            <div class="student-meta">

                Class:
                <?php
                echo htmlspecialchars(
                    $autoFee['class'] ?? '-'
                );
                ?>

                &nbsp; • &nbsp;

                Admission No:
                <?php
                echo htmlspecialchars(
                    $autoFee['admission_no'] ?? '-'
                );
                ?>

                &nbsp; • &nbsp;

                Mobile:
                <?php
                echo htmlspecialchars(
                    $autoFee['mobile'] ?? '-'
                );
                ?>

            </div>

        </div>

    </div>


    <div class="row g-3">

        <div class="col-md-3">

            <div class="info-card">

                <div class="info-label">
                    Monthly Fee
                </div>

                <div class="info-value amount">

                    ₹<?php
                    echo number_format(
                        (float)$autoFee['amount'],
                        2
                    );
                    ?>

                </div>

            </div>

        </div>


        <div class="col-md-3">

            <div class="info-card">

                <div class="info-label">
                    Automatic Date
                </div>

                <div class="info-value schedule">

                    <?php
                    echo (int)$autoFee['day_of_month'];
                    ?>
                    Every Month

                </div>

            </div>

        </div>


        <div class="col-md-3">

            <div class="info-card">

                <div class="info-label">
                    Automatic Time
                </div>

                <div class="info-value schedule">

                    <?php
                    echo date(
                        "h:i A",
                        strtotime(
                            $autoFee['run_time']
                        )
                    );
                    ?>

                </div>

            </div>

        </div>


        <div class="col-md-3">

            <div class="info-card">

                <div class="info-label">
                    Total Automatic Entries
                </div>

                <div class="info-value">

                    <?php
                    echo $totalEntries;
                    ?>

                </div>

                <small class="text-muted">

                    Total Added:
                    ₹<?php
                    echo number_format(
                        $totalAdded,
                        2
                    );
                    ?>

                </small>

            </div>

        </div>

    </div>

</div>


<!-- =====================================================
     HISTORY
===================================================== -->

<div class="history-card">

    <div class="history-header">

        <div class="d-flex justify-content-between align-items-center">

            <div>

                <h5>

                    <i class="fa-solid fa-list-check text-primary me-2"></i>

                    Fee Addition History

                </h5>

                <small class="text-muted">

                    Automatic Monthly Fee की सभी entries

                </small>

            </div>

            <span class="badge text-bg-primary">

                <?php echo $totalEntries; ?> Entries

            </span>

        </div>

    </div>


    <?php if(empty($history)){ ?>

        <div class="empty-history">

            <i class="fa-regular fa-folder-open d-block"></i>

            <h5>
                अभी कोई Automatic Fee History नहीं है।
            </h5>

            <p class="mb-0">
                जब automatic fee पहली बार add होगी,
                उसकी entry यहाँ दिखाई देगी।
            </p>

        </div>

    <?php } else { ?>


        <div class="table-responsive">

            <table class="table history-table mb-0">

                <thead>

                    <tr>

                        <th>
                            #
                        </th>

                        <th>
                            Fee Month
                        </th>

                        <th>
                            Fee Date
                        </th>

                        <th>
                            Time
                        </th>

                        <th>
                            Amount
                        </th>

                        <th>
                            Balance After
                        </th>

                        <th>
                            Remarks
                        </th>

                        <th>
                            Status
                        </th>

                    </tr>

                </thead>


                <tbody>

                <?php
                $serial = 1;

                foreach($history as $item){
                ?>

                    <tr>

                        <td>
                            <?php echo $serial++; ?>
                        </td>


                        <td>

                            <span class="month-badge">

                                <?php
                                echo date(
                                    "M Y",
                                    strtotime(
                                        $item['entry_date']
                                    )
                                );
                                ?>

                            </span>

                        </td>


                        <td>

                            <strong>

                                <?php
                                echo date(
                                    "d M Y",
                                    strtotime(
                                        $item['entry_date']
                                    )
                                );
                                ?>

                            </strong>

                        </td>


                        <td>

                            <?php
                            echo date(
                                "h:i A",
                                strtotime(
                                    $item['entry_time']
                                )
                            );
                            ?>

                        </td>


                        <td>

                            <strong class="text-success">

                                ₹<?php
                                echo number_format(
                                    (float)$item['amount'],
                                    2
                                );
                                ?>

                            </strong>

                        </td>


                        <td>

                            ₹<?php
                            echo number_format(
                                (float)$item['balance_after'],
                                2
                            );
                            ?>

                        </td>


                        <td>

                            <small>

                                <?php
                                echo htmlspecialchars(
                                    $item['remarks']
                                    ?? '-'
                                );
                                ?>

                            </small>

                        </td>


                        <td>

                            <span class="status-badge">

                                <i class="fa-solid fa-check me-1"></i>

                                Automatic

                            </span>

                        </td>

                    </tr>

                <?php } ?>

                </tbody>

            </table>

        </div>


    <?php } ?>

</div>


</div>

</div>


<script
src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>

</body>

</html>
