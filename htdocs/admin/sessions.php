<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location:login.php");
    exit;
}

require_once("../config.php");

/*
=========================================================
LIVE STUDENT LOGIN SESSIONS
=========================================================

5 मिनट से ज्यादा heartbeat न मिलने पर:
Auto Logged Out

इसमें cron की जरूरत नहीं है।
Status हर बार page खुलने पर SQL से calculate होगा।
=========================================================
*/

$statusFilter = trim($_GET['status'] ?? '');
$search = trim($_GET['search'] ?? '');

$params = [];

$sql = "
    SELECT
        ls.id,
        ls.student_id,

        s.student_name,
        s.admission_no,
        s.class,

        ls.login_time,
        ls.last_active,
        ls.logout_time,
        ls.ip_address,

        CASE

            WHEN ls.logout_time IS NOT NULL
                THEN 'Logged Out'

            WHEN ls.last_active < DATE_SUB(NOW(), INTERVAL 5 MINUTE)
                THEN 'Auto Logged Out'

            ELSE 'Online'

        END AS live_status,

        CASE

            WHEN ls.logout_time IS NOT NULL
                THEN TIMESTAMPDIFF(
                    SECOND,
                    ls.login_time,
                    ls.logout_time
                )

            WHEN ls.last_active < DATE_SUB(NOW(), INTERVAL 5 MINUTE)
                THEN TIMESTAMPDIFF(
                    SECOND,
                    ls.login_time,
                    ls.last_active
                )

            ELSE TIMESTAMPDIFF(
                SECOND,
                ls.login_time,
                NOW()
            )

        END AS duration_seconds

    FROM login_sessions ls

    INNER JOIN students s
        ON s.id = ls.student_id

    WHERE 1=1
";

/*
=========================================================
SEARCH
=========================================================
*/

if ($search !== '') {

    $sql .= "
        AND (
            s.student_name LIKE ?
            OR s.admission_no LIKE ?
            OR s.mobile LIKE ?
        )
    ";

    $like = '%' . $search . '%';

    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

/*
=========================================================
LATEST LOGIN FIRST
=========================================================
*/

$sql .= "
    ORDER BY
        ls.login_time DESC,
        ls.id DESC
";

$stmt = $conn->prepare($sql);
$stmt->execute($params);

$allSessions = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
=========================================================
SUMMARY
=========================================================
*/

$onlineCount = 0;
$loggedOutCount = 0;
$autoLoggedOutCount = 0;

foreach ($allSessions as $row) {

    if ($row['live_status'] === 'Online') {

        $onlineCount++;

    } elseif ($row['live_status'] === 'Logged Out') {

        $loggedOutCount++;

    } elseif ($row['live_status'] === 'Auto Logged Out') {

        $autoLoggedOutCount++;
    }
}


/*
=========================================================
STATUS FILTER
=========================================================
*/

$sessions = $allSessions;

if ($statusFilter !== '') {

    $sessions = array_values(
        array_filter(
            $sessions,
            function ($row) use ($statusFilter) {

                return $row['live_status'] === $statusFilter;

            }
        )
    );
}


/*
=========================================================
DURATION FORMAT
=========================================================
*/

function formatDuration($seconds)
{

    $seconds = max(0, (int)$seconds);

    $minutes = intdiv($seconds, 60);

    $remainingSeconds = $seconds % 60;


    if ($minutes < 1) {

        return $remainingSeconds . 's';
    }


    $hours = intdiv($minutes, 60);

    $remainingMinutes = $minutes % 60;


    if ($hours > 0) {

        return
            $hours . 'h ' .
            $remainingMinutes . 'm';
    }


    return
        $minutes . 'm ' .
        $remainingSeconds . 's';
}


/*
=========================================================
DATE FORMAT
=========================================================
*/

function formatDateTime($value)
{

    if (empty($value)) {

        return '-';
    }


    $time = strtotime($value);


    if (!$time) {

        return htmlspecialchars($value);
    }


    return date(
        'd/m/Y h:i:s A',
        $time
    );
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<meta
    name="theme-color"
    content="#111827"
>

<title>
    Student Login Sessions | PJMC ERP
</title>


<!-- Bootstrap -->

<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>


<!-- Font Awesome -->

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>


<!-- Admin CSS -->

<link
    rel="stylesheet"
    href="assets/css/admin.css"
>


<style>

/* =========================================================
   GLOBAL
========================================================= */

:root{

    --primary:#2563eb;
    --text:#172033;
    --muted:#64748b;
    --bg:#eef3fb;

}


*{

    box-sizing:border-box;

}


body{

    margin:0;

    background:

        radial-gradient(
            circle at top right,
            rgba(37,99,235,.10),
            transparent 35%
        ),

        linear-gradient(
            135deg,
            #eef3fb,
            #f8fafc
        );

    color:var(--text);

    overflow-x:hidden;

}


/* =========================================================
   MAIN WRAPPER
========================================================= */

.sessions-wrapper{

    max-width:1600px;

    margin:auto;

    padding-bottom:35px;

}


/* =========================================================
   HEADER
========================================================= */

.page-header{

    position:relative;

    overflow:hidden;

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:15px;

    margin-bottom:20px;

    padding:22px 24px;

    border-radius:23px;

    background:

        linear-gradient(
            135deg,
            #172554,
            #1d4ed8,
            #4338ca
        );

    color:#fff;

    box-shadow:

        0 18px 40px
        rgba(30,64,175,.22),

        inset 0 1px 0
        rgba(255,255,255,.18);

}


.page-header::before{

    content:"";

    position:absolute;

    width:220px;

    height:220px;

    right:-70px;

    top:-110px;

    border-radius:50%;

    background:
        rgba(255,255,255,.09);

}


.page-header-content{

    position:relative;

    z-index:2;

}


.page-header h2{

    margin:0;

    font-size:25px;

    font-weight:800;

}


.page-header p{

    margin:6px 0 0;

    color:
        rgba(255,255,255,.75);

    font-size:12px;

}


.page-header-icon{

    position:relative;

    z-index:2;

    width:58px;

    height:58px;

    flex:0 0 58px;

    border-radius:17px;

    display:flex;

    align-items:center;

    justify-content:center;

    font-size:24px;

    background:
        rgba(255,255,255,.14);

    border:
        1px solid
        rgba(255,255,255,.18);

}


/* =========================================================
   SUMMARY
========================================================= */

.summary-grid{

    display:grid;

    grid-template-columns:
        repeat(3,1fr);

    gap:16px;

    margin-bottom:18px;

}


.summary-card{

    min-height:105px;

    padding:18px;

    border-radius:20px;

    background:#fff;

    border:
        1px solid #e6ebf3;

    box-shadow:
        0 12px 28px
        rgba(15,23,42,.07);

    display:flex;

    align-items:center;

    gap:14px;

}


.summary-icon{

    width:48px;

    height:48px;

    flex:0 0 48px;

    border-radius:14px;

    display:flex;

    align-items:center;

    justify-content:center;

    font-size:20px;

}


.summary-online
.summary-icon{

    background:#dcfce7;

    color:#059669;

}


.summary-logout
.summary-icon{

    background:#e0e7ff;

    color:#4f46e5;

}


.summary-auto
.summary-icon{

    background:#fee2e2;

    color:#dc2626;

}


.summary-card strong{

    display:block;

    font-size:27px;

    font-weight:800;

}


.summary-card span{

    display:block;

    margin-top:2px;

    color:#64748b;

    font-size:12px;

}


/* =========================================================
   FILTER
========================================================= */

.filter-panel{

    background:#fff;

    border:
        1px solid #e6ebf3;

    border-radius:20px;

    padding:16px;

    margin-bottom:18px;

    box-shadow:
        0 10px 25px
        rgba(15,23,42,.06);

}


.filter-form{

    display:grid;

    grid-template-columns:
        1fr 190px auto;

    gap:10px;

}


.form-control,
.form-select{

    min-height:45px;

    border-radius:12px;

    border-color:#dbe3ef;

    box-shadow:none !important;

}


.btn-search{

    min-height:45px;

    border:0;

    border-radius:12px;

    padding:0 22px;

    background:

        linear-gradient(
            135deg,
            #2563eb,
            #4338ca
        );

    color:#fff;

    font-weight:700;

}


.btn-clear{

    margin-left:8px;

    min-height:45px;

    border-radius:12px;

}


/* =========================================================
   TABLE
========================================================= */

.table-panel{

    background:#fff;

    border:
        1px solid #e6ebf3;

    border-radius:22px;

    overflow:hidden;

    box-shadow:
        0 13px 32px
        rgba(15,23,42,.08);

}


.table-header{

    padding:18px 20px;

    border-bottom:
        1px solid #edf1f7;

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:10px;

}


.table-title{

    display:flex;

    align-items:center;

    gap:10px;

}


.table-title-icon{

    width:42px;

    height:42px;

    border-radius:12px;

    display:flex;

    align-items:center;

    justify-content:center;

    background:#eff6ff;

    color:#2563eb;

}


.table-header h5{

    margin:0;

    font-size:16px;

    font-weight:800;

}


.table-header small{

    color:#94a3b8;

    font-size:11px;

}


.table-responsive{

    width:100%;

    overflow-x:auto;

}


.sessions-table{

    width:100%;

    min-width:1050px;

    border-collapse:collapse;

}


.sessions-table th{

    padding:14px 16px;

    background:#f8fafc;

    color:#64748b;

    font-size:11px;

    font-weight:800;

    text-transform:uppercase;

    letter-spacing:.3px;

    white-space:nowrap;

    border-bottom:
        1px solid #e8edf4;

}


.sessions-table td{

    padding:15px 16px;

    border-bottom:
        1px solid #edf1f7;

    vertical-align:middle;

    font-size:12px;

}


.sessions-table tbody tr:hover{

    background:#f8fbff;

}


/* =========================================================
   STUDENT
========================================================= */

.student-cell{

    display:flex;

    align-items:center;

    gap:10px;

    min-width:190px;

}


.student-avatar{

    width:42px;

    height:42px;

    flex:0 0 42px;

    border-radius:12px;

    display:flex;

    align-items:center;

    justify-content:center;

    background:

        linear-gradient(
            135deg,
            #dbeafe,
            #e0e7ff
        );

    color:#2563eb;

    font-weight:800;

}


.student-name{

    display:block;

    color:#172033;

    font-weight:800;

}


.student-meta{

    display:block;

    margin-top:3px;

    color:#94a3b8;

    font-size:10px;

}


.datetime{

    color:#334155;

    font-weight:600;

    white-space:nowrap;

}


.last-active{

    color:#475569;

    white-space:nowrap;

}


.ip{

    color:#64748b;

    font-family:monospace;

    font-size:11px;

}


/* =========================================================
   STATUS
========================================================= */

.status-badge{

    display:inline-flex;

    align-items:center;

    gap:6px;

    padding:7px 10px;

    border-radius:999px;

    font-size:10px;

    font-weight:800;

    white-space:nowrap;

}


.status-badge i{

    font-size:7px;

}


.status-online{

    background:#ecfdf5;

    color:#047857;

}


.status-logout{

    background:#eef2ff;

    color:#4338ca;

}


.status-auto{

    background:#fef2f2;

    color:#dc2626;

}


.duration{

    font-weight:800;

    color:#172033;

    white-space:nowrap;

}


/* =========================================================
   EMPTY
========================================================= */

.empty-state{

    text-align:center;

    padding:55px 20px;

    color:#94a3b8;

}


.empty-state i{

    display:block;

    font-size:38px;

    margin-bottom:12px;

    color:#cbd5e1;

}


.empty-state p{

    margin:0;

    font-size:13px;

}


/* =========================================================
   MOBILE
========================================================= */

@media(max-width:768px){

    .main-content{

        margin-left:0 !important;

        padding-top:65px;

    }


    .sessions-wrapper{

        padding:
            8px 10px 25px;

    }


    .page-header{

        padding:17px;

        border-radius:19px;

    }


    .page-header h2{

        font-size:19px;

    }


    .page-header p{

        font-size:10px;

    }


    .page-header-icon{

        width:47px;

        height:47px;

        flex-basis:47px;

        border-radius:14px;

        font-size:19px;

    }


    .summary-grid{

        grid-template-columns:1fr;

        gap:10px;

    }


    .summary-card{

        min-height:82px;

        padding:14px;

    }


    .summary-card strong{

        font-size:23px;

    }


    .filter-form{

        grid-template-columns:1fr;

    }


    .btn-clear{

        margin-left:0;

    }


    .table-header{

        padding:15px;

    }

}

</style>

</head>


<body>


<?php include("includes/sidebar.php"); ?>


<div class="main-content">


<?php include("includes/topbar.php"); ?>


<div class="container-fluid">


<div class="sessions-wrapper">


<!-- =====================================================
     PAGE HEADER
===================================================== -->

<div class="page-header">

    <div class="page-header-content">

        <h2>

            <i
                class="fa-solid fa-user-clock me-2">
            </i>

            Student Login Sessions

        </h2>

        <p>

            Live login, online status and session duration

        </p>

    </div>


    <div class="page-header-icon">

        <i
            class="fa-solid fa-chart-line">
        </i>

    </div>

</div>



<!-- =====================================================
     SUMMARY
===================================================== -->

<div class="summary-grid">


    <div class="summary-card summary-online">

        <div class="summary-icon">

            <i
                class="fa-solid fa-circle-check">
            </i>

        </div>

        <div>

            <strong>

                <?= number_format(
                    $onlineCount
                ); ?>

            </strong>

            <span>
                Currently Online
            </span>

        </div>

    </div>



    <div class="summary-card summary-logout">

        <div class="summary-icon">

            <i
                class="fa-solid fa-right-from-bracket">
            </i>

        </div>

        <div>

            <strong>

                <?= number_format(
                    $loggedOutCount
                ); ?>

            </strong>

            <span>
                Logged Out
            </span>

        </div>

    </div>



    <div class="summary-card summary-auto">

        <div class="summary-icon">

            <i
                class="fa-solid fa-clock-rotate-left">
            </i>

        </div>

        <div>

            <strong>

                <?= number_format(
                    $autoLoggedOutCount
                ); ?>

            </strong>

            <span>
                Auto Logged Out
            </span>

        </div>

    </div>


</div>



<!-- =====================================================
     SEARCH + FILTER
===================================================== -->

<div class="filter-panel">


<form
    method="GET"
    class="filter-form"
>


<input
    type="text"
    name="search"
    class="form-control"

    placeholder="
        Student name, admission no. or mobile search...
    "

    value="<?=
        htmlspecialchars(
            $search
        );
    ?>"
>



<select
    name="status"
    class="form-select"
>

    <option value="">
        All Status
    </option>


    <option
        value="Online"

        <?=
            $statusFilter === 'Online'
            ? 'selected'
            : '';
        ?>
    >

        Online

    </option>


    <option
        value="Logged Out"

        <?=
            $statusFilter === 'Logged Out'
            ? 'selected'
            : '';
        ?>
    >

        Logged Out

    </option>


    <option
        value="Auto Logged Out"

        <?=
            $statusFilter === 'Auto Logged Out'
            ? 'selected'
            : '';
        ?>
    >

        Auto Logged Out

    </option>

</select>



<div>

<button
    type="submit"
    class="btn-search"
>

    <i
        class="fa-solid fa-magnifying-glass me-1">
    </i>

    Search

</button>


<a
    href="sessions.php"
    class="btn btn-outline-secondary btn-clear"
>

    Clear

</a>

</div>


</form>

</div>



<!-- =====================================================
     TABLE
===================================================== -->

<div class="table-panel">


<div class="table-header">


<div class="table-title">


<div class="table-title-icon">

    <i
        class="fa-solid fa-list-check">
    </i>

</div>


<div>

    <h5>
        Login History
    </h5>

    <small>
        Latest login first • 5 minute auto-timeout
    </small>

</div>


</div>


<a
    href="student_activity.php"
    class="btn btn-sm btn-outline-primary"
>

    <i
        class="fa-solid fa-user-clock me-1">
    </i>

    Activity

</a>


</div>



<?php if (!empty($sessions)): ?>


<div class="table-responsive">


<table class="sessions-table">


<thead>

<tr>

    <th>
        #
    </th>

    <th>
        Student
    </th>

    <th>
        Login Time
    </th>

    <th>
        Last Active
    </th>

    <th>
        Logout Time
    </th>

    <th>
        Status
    </th>

    <th>
        Duration
    </th>

    <th>
        IP Address
    </th>

</tr>

</thead>


<tbody>


<?php foreach (
    $sessions
    as $index => $row
): ?>


<?php

$studentName =
    $row['student_name']
    ?? 'Student';


$firstLetter =
    function_exists('mb_substr')

    ? mb_substr(
        $studentName,
        0,
        1
    )

    : substr(
        $studentName,
        0,
        1
    );


$status =
    $row['live_status'];


$statusClass =
    'status-online';


$statusIcon =
    'fa-circle';


if (
    $status ===
    'Logged Out'
) {

    $statusClass =
        'status-logout';

    $statusIcon =
        'fa-circle-check';

}


elseif (
    $status ===
    'Auto Logged Out'
) {

    $statusClass =
        'status-auto';

    $statusIcon =
        'fa-clock-rotate-left';

}

?>


<tr>


<td>

    <strong>

        <?= $index + 1; ?>

    </strong>

</td>



<td>


<div class="student-cell">


<div class="student-avatar">

    <?= htmlspecialchars(
        strtoupper(
            $firstLetter
        )
    ); ?>

</div>


<div>

<span class="student-name">

    <?= htmlspecialchars(
        $studentName
    ); ?>

</span>


<span class="student-meta">

    <?= htmlspecialchars(
        $row['admission_no']
        ?? '-'
    ); ?>

    • Class

    <?= htmlspecialchars(
        $row['class']
        ?? '-'
    ); ?>

</span>

</div>


</div>


</td>



<td>

<span class="datetime">

    <?= formatDateTime(
        $row['login_time']
    ); ?>

</span>

</td>



<td>

<span class="last-active">

    <?= formatDateTime(
        $row['last_active']
    ); ?>

</span>

</td>



<td>

<span class="datetime">

    <?= formatDateTime(
        $row['logout_time']
    ); ?>

</span>

</td>



<td>


<span
    class="
        status-badge
        <?= $statusClass; ?>
    "
>


<i
    class="
        fa-solid
        <?= $statusIcon; ?>
    "
></i>


<?= htmlspecialchars(
    $status
); ?>


</span>


</td>



<td>

<span class="duration">

    <?= formatDuration(
        $row['duration_seconds']
    ); ?>

</span>

</td>



<td>

<span class="ip">

    <?= htmlspecialchars(
        $row['ip_address']
        ?? '-'
    ); ?>

</span>

</td>


</tr>


<?php endforeach; ?>


</tbody>


</table>


</div>


<?php else: ?>


<div class="empty-state">

    <i
        class="
            fa-solid
            fa-clock-rotate-left
        ">
    </i>

    <p>
        No login sessions found.
    </p>

</div>


<?php endif; ?>


</div>


</div>


</div>


</div>


<script
    src="
    https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js
    "
></script>


</body>

</html>