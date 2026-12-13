<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

date_default_timezone_set('Asia/Kolkata');

require_once("../../config.php");


/* =========================================================
   CHECK DATABASE
========================================================= */

try {

    $dbName = $conn->query("
        SELECT DATABASE()
    ")->fetchColumn();

}
catch(Throwable $e){

    die(
        "Database Error: "
        .
        htmlspecialchars(
            $e->getMessage()
        )
    );

}


/* =========================================================
   CHECK TABLE
========================================================= */

try {

    $tableCheck = $conn->query("
        SHOW TABLES LIKE 'auto_monthly_fees'
    ")->fetchColumn();

}
catch(Throwable $e){

    die(
        "Table Check Error: "
        .
        htmlspecialchars(
            $e->getMessage()
        )
    );

}


/* =========================================================
   GET ALL AUTO FEES
========================================================= */

$rows = [];

if($tableCheck){

    $stmt = $conn->query("

        SELECT *

        FROM auto_monthly_fees

        ORDER BY id DESC

    ");

    $rows =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

}


/* =========================================================
   GET REQUESTED ID
========================================================= */

$requestedId =
    (int)($_GET['id'] ?? 0);


/* =========================================================
   CHECK REQUESTED ID
========================================================= */

$requestedRow = null;

if(
    $requestedId > 0
    &&
    $tableCheck
){

    $stmt = $conn->prepare("

        SELECT *

        FROM auto_monthly_fees

        WHERE id = ?

        LIMIT 1

    ");

    $stmt->execute([
        $requestedId
    ]);

    $requestedRow =
        $stmt->fetch(
            PDO::FETCH_ASSOC
        );

}

?>

<!DOCTYPE html>

<html lang="hi">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width,initial-scale=1"
>

<title>
Auto Fee Database Check
</title>

<style>

*{
    box-sizing:border-box;
}

body{

    margin:0;

    padding:30px;

    background:#f4f7fb;

    font-family:
        Arial,
        sans-serif;

}

.container{

    max-width:1100px;

    margin:auto;

}

.card{

    background:#fff;

    border-radius:18px;

    padding:25px;

    margin-bottom:20px;

    box-shadow:
        0 10px 30px
        rgba(0,0,0,.08);

}

h2{

    margin-top:0;

    color:#17202a;

}

.info{

    display:grid;

    grid-template-columns:
        repeat(
            auto-fit,
            minmax(220px,1fr)
        );

    gap:15px;

}

.info-box{

    padding:18px;

    border-radius:12px;

    background:#f7f9fc;

}

.label{

    color:#777;

    font-size:13px;

    margin-bottom:5px;

}

.value{

    font-size:18px;

    font-weight:bold;

}

.success{

    background:#d1e7dd;

    color:#0f5132;

}

.danger{

    background:#f8d7da;

    color:#842029;

}

.warning{

    background:#fff3cd;

    color:#664d03;

}

table{

    width:100%;

    border-collapse:collapse;

}

th,
td{

    padding:12px;

    border-bottom:
        1px solid #eee;

    text-align:left;

}

th{

    background:#17202a;

    color:white;

}

.badge{

    display:inline-block;

    padding:5px 10px;

    border-radius:20px;

    font-size:12px;

    font-weight:bold;

}

.active{

    background:#d1e7dd;

    color:#0f5132;

}

.inactive{

    background:#f8d7da;

    color:#842029;

}

pre{

    background:#111827;

    color:#fff;

    padding:20px;

    border-radius:12px;

    overflow:auto;

}

.btn{

    display:inline-block;

    padding:11px 18px;

    background:#0d6efd;

    color:white;

    text-decoration:none;

    border-radius:9px;

    font-weight:bold;

}

</style>

</head>


<body>


<div class="container">


<div class="card">

<h2>
🔍 Auto Fee Database Check
</h2>

<div class="info">


<div class="info-box">

<div class="label">
Connected Database
</div>

<div class="value">

<?php

echo htmlspecialchars(
    $dbName ?: 'Unknown'
);

?>

</div>

</div>


<div class="info-box">

<div class="label">
Table
</div>

<div class="value">

<?php

if($tableCheck){

    echo "
        <span class='badge active'>
            FOUND
        </span>
    ";

}
else{

    echo "
        <span class='badge inactive'>
            NOT FOUND
        </span>
    ";

}

?>

</div>

</div>


<div class="info-box">

<div class="label">
Total Auto Fee Records
</div>

<div class="value">

<?php

echo count($rows);

?>

</div>

</div>


<div class="info-box">

<div class="label">
Requested ID
</div>

<div class="value">

<?php

echo $requestedId > 0
    ? $requestedId
    : 'Not Provided';

?>

</div>

</div>


</div>

</div>


<?php if($requestedId > 0): ?>


<div class="card">


<?php if($requestedRow): ?>

<div class="success"
     style="
        padding:18px;
        border-radius:12px;
     ">

    <h3 style="margin-top:0;">

        ✅ Auto Fee ID
        <?php echo $requestedId; ?>
        मिली

    </h3>

    <p>

        Database में यह Auto Fee record मौजूद है।

    </p>

</div>


<pre><?php

echo htmlspecialchars(
    print_r(
        $requestedRow,
        true
    )
);

?></pre>


<?php else: ?>


<div class="danger"
     style="
        padding:18px;
        border-radius:12px;
     ">

    <h3 style="margin-top:0;">

        ❌ Auto Fee ID
        <?php echo $requestedId; ?>
        नहीं मिली

    </h3>

    <p>

        इसका मतलब इस connected database की
        <strong>auto_monthly_fees</strong>
        table में ID
        <strong><?php echo $requestedId; ?></strong>
        मौजूद नहीं है।

    </p>

</div>


<?php endif; ?>


</div>

<?php endif; ?>


<div class="card">

<h2>
📋 सभी Auto Fee Records
</h2>


<?php if(empty($rows)): ?>

<div class="warning"
     style="
        padding:18px;
        border-radius:12px;
     ">

    <strong>
        कोई Auto Fee record नहीं मिला।
    </strong>

    <p>

        इसका मतलब इस database की
        <strong>
            auto_monthly_fees
        </strong>
        table अभी खाली है।

    </p>

</div>


<?php else: ?>


<div style="overflow-x:auto;">

<table>

<thead>

<tr>

<th>ID</th>

<th>Student ID</th>

<th>Amount</th>

<th>Day</th>

<th>Time</th>

<th>Status</th>

<th>Last Run</th>

<th>Next Run</th>

</tr>

</thead>


<tbody>

<?php foreach($rows as $row): ?>

<tr>

<td>

<strong>

<?php

echo (int)$row['id'];

?>

</strong>

</td>


<td>

<?php

echo htmlspecialchars(
    (string)$row['student_id']
);

?>

</td>


<td>

₹<?php

echo number_format(
    (float)$row['amount'],
    2
);

?>

</td>


<td>

<?php

echo htmlspecialchars(
    (string)$row['day_of_month']
);

?>

</td>


<td>

<?php

echo htmlspecialchars(
    (string)$row['run_time']
);

?>

</td>


<td>

<?php

if(
    ($row['status'] ?? '')
    ===
    'Active'
){

    echo "
        <span class='badge active'>
            Active
        </span>
    ";

}
else{

    echo "
        <span class='badge inactive'>
            Inactive
        </span>
    ";

}

?>

</td>


<td>

<?php

echo htmlspecialchars(
    (string)(
        $row['last_run_month']
        ??
        '-'
    )
);

?>

</td>


<td>

<?php

echo htmlspecialchars(
    (string)(
        $row['next_run_date']
        ??
        '-'
    )
);

?>

</td>

</tr>

<?php endforeach; ?>

</tbody>

</table>

</div>


<?php endif; ?>


</div>


<div class="card">

<h2>
🧪 Test
</h2>

<p>

अगर ऊपर list में कोई ID दिखाई देती है,
तो उसी ID से test करो।

उदाहरण:

</p>

<pre>test_auto_monthly_fee.php?id=यहाँ-ID</pre>


<a
    href="auto_monthly_fee.php"
    class="btn"
>

← Auto Fee Panel

</a>

</div>


</div>

</body>

</html>