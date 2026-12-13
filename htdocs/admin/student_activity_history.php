<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

require_once("../config.php");
date_default_timezone_set('Asia/Kolkata');
try { $conn->exec("SET time_zone = '+05:30'"); } catch (Throwable $e) { error_log("Timezone setup: ".$e->getMessage()); }


function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function dt($value) {
    if (!$value) return '-';
    $t = strtotime($value);
    return $t ? date('d/m/Y h:i:s A', $t) : h($value);
}

function durationText($seconds) {
    $seconds = max(0, (int)$seconds);
    $d = intdiv($seconds, 86400);
    $seconds %= 86400;
    $h = intdiv($seconds, 3600);
    $seconds %= 3600;
    $m = intdiv($seconds, 60);
    $s = $seconds % 60;

    $parts = [];
    if ($d) $parts[] = $d . 'd';
    if ($h) $parts[] = $h . 'h';
    if ($m) $parts[] = $m . 'm';
    if ($s || !$parts) $parts[] = $s . 's';

    return implode(' ', $parts);
}

$studentId = (int)($_GET['student_id'] ?? 0);

if ($studentId <= 0) {
    header("Location: student_activity.php");
    exit;
}

$stmt = $conn->prepare("
    SELECT *
    FROM students
    WHERE id = ?
    LIMIT 1
");
$stmt->execute([$studentId]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    header("Location: student_activity.php");
    exit;
}

/*
 * =========================================================
 * LOGIN HISTORY - NEW login_sessions SYSTEM
 * =========================================================
 * Old student_login_activity table is intentionally not used.
 * Status is calculated live from login_sessions so that
 * Auto Logged Out works without cron.
 */
$stmt = $conn->prepare("
    SELECT
        id,
        student_id,
        login_time,
        last_active,
        logout_time,
        ip_address,
        CASE
            WHEN logout_time IS NOT NULL THEN 'logged_out'
            WHEN last_active >= DATE_SUB(NOW(), INTERVAL 5 MINUTE) THEN 'online'
            ELSE 'auto_logged_out'
        END AS live_status
    FROM login_sessions
    WHERE student_id = ?
    ORDER BY login_time DESC, id DESC
");
$stmt->execute([$studentId]);
$history = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalLogins = count($history);
$totalSeconds = 0;
$lastSeen = null;

foreach ($history as $row) {
    $loginTs = strtotime($row['login_time'] ?? '');
    $logoutTs = strtotime($row['logout_time'] ?? '');
    $lastActiveTs = strtotime($row['last_active'] ?? '');

    if ($row['live_status'] === 'logged_out' && $loginTs && $logoutTs) {
        $totalSeconds += max(0, $logoutTs - $loginTs);
    } elseif ($row['live_status'] === 'auto_logged_out' && $loginTs && $lastActiveTs) {
        $totalSeconds += max(0, $lastActiveTs - $loginTs);
    } elseif ($row['live_status'] === 'online' && $loginTs) {
        $totalSeconds += max(0, time() - $loginTs);
    }

    $candidate = $row['last_active'] ?? $row['login_time'] ?? null;

    if ($candidate && (!$lastSeen || strtotime($candidate) > strtotime($lastSeen))) {
        $lastSeen = $candidate;
    }
}

$letter = function_exists('mb_substr')
    ? mb_substr($student['student_name'] ?? 'S', 0, 1)
    : substr($student['student_name'] ?? 'S', 0, 1);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Student Login History | PJMC ERP</title>

<link rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<link rel="stylesheet" href="assets/css/admin.css">

<style>
body{
    background:#f3f6fb;
    overflow-x:hidden;
}

.history-wrap{
    max-width:1500px;
    margin:auto;
    padding-bottom:35px;
}

.back-btn{
    display:inline-flex;
    align-items:center;
    gap:7px;
    text-decoration:none;
    color:#2563eb;
    font-weight:700;
    margin-bottom:14px;
}

.student-head{
    background:linear-gradient(135deg,#172554,#2563eb,#4338ca);
    color:#fff;
    border-radius:22px;
    padding:22px;
    display:flex;
    align-items:center;
    gap:15px;
    box-shadow:0 15px 35px rgba(37,99,235,.20);
    margin-bottom:16px;
}

.avatar{
    width:64px;
    height:64px;
    border-radius:18px;
    display:flex;
    align-items:center;
    justify-content:center;
    background:rgba(255,255,255,.15);
    font-size:25px;
    font-weight:900;
}

.student-head h2{
    margin:0;
    font-size:23px;
    font-weight:850;
}

.student-head p{
    margin:5px 0 0;
    opacity:.8;
    font-size:12px;
}

.summary{
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:12px;
    margin-bottom:16px;
}

.summary-card{
    background:#fff;
    border:1px solid #e5e7eb;
    border-radius:17px;
    padding:16px;
    box-shadow:0 8px 22px rgba(15,23,42,.05);
}

.summary-card small{
    color:#64748b;
    font-weight:700;
}

.summary-card strong{
    display:block;
    margin-top:5px;
    font-size:22px;
}

.history-panel{
    background:#fff;
    border:1px solid #e5e7eb;
    border-radius:20px;
    overflow:hidden;
    box-shadow:0 8px 22px rgba(15,23,42,.05);
}

.panel-title{
    padding:17px 20px;
    border-bottom:1px solid #edf1f7;
    font-weight:850;
}

.history-row{
    display:grid;
    grid-template-columns:55px 1.15fr 1.15fr 1.05fr 1fr 1.15fr 125px;
    gap:12px;
    align-items:center;
    padding:15px 18px;
    border-bottom:1px solid #edf1f7;
}

.history-row:last-child{
    border-bottom:0;
}

.history-row:hover{
    background:#f8fbff;
}

.serial{
    font-weight:850;
    color:#64748b;
}

.label{
    color:#94a3b8;
    font-size:10px;
    margin-bottom:3px;
}

.value{
    color:#172033;
    font-size:12px;
    font-weight:750;
}

.status{
    display:inline-flex;
    align-items:center;
    gap:5px;
    padding:6px 9px;
    border-radius:999px;
    font-size:10px;
    font-weight:850;
}

.online{
    color:#047857;
    background:#ecfdf5;
}

.offline{
    color:#64748b;
    background:#f1f5f9;
}

.auto{
    color:#c2410c;
    background:#fff7ed;
}

.dot{
    width:7px;
    height:7px;
    border-radius:50%;
    background:currentColor;
}

.empty{
    padding:50px 20px;
    text-align:center;
    color:#94a3b8;
}

@media(max-width:1000px){
    .history-row{
        grid-template-columns:45px 1.2fr 1.2fr 1fr 1fr;
    }

    .hide-md{
        display:none;
    }
}

@media(max-width:700px){
    .main-content{
        margin-left:0 !important;
    }

    .history-wrap{
        padding:8px 10px 30px;
    }

    .student-head{
        border-radius:17px;
        padding:16px;
    }

    .avatar{
        width:50px;
        height:50px;
        flex-basis:50px;
    }

    .student-head h2{
        font-size:18px;
    }

    .summary{
        grid-template-columns:1fr 1fr 1fr;
        gap:7px;
    }

    .summary-card{
        padding:11px 8px;
        border-radius:13px;
    }

    .summary-card strong{
        font-size:16px;
    }

    .summary-card small{
        font-size:9px;
    }

    .history-row{
        grid-template-columns:34px 1fr auto;
        gap:9px;
        padding:13px;
    }

    .mobile-hide{
        display:none;
    }
}
</style>
</head>

<body>

<?php include("includes/sidebar.php"); ?>

<div class="main-content">

<?php include("includes/topbar.php"); ?>

<div class="container-fluid">
<div class="history-wrap">

    <a href="student_activity.php" class="back-btn">
        <i class="fa-solid fa-arrow-left"></i>
        Back to Student Activity
    </a>

    <div class="student-head">
        <div class="avatar"><?= h(strtoupper($letter)); ?></div>

        <div>
            <h2><?= h($student['student_name'] ?? 'Student'); ?></h2>
            <p>
                Admission No: <?= h($student['admission_no'] ?? '-'); ?>
                • Class: <?= h($student['class'] ?? '-'); ?>
                • Mobile: <?= h($student['mobile'] ?? '-'); ?>
            </p>
        </div>
    </div>

    <div class="summary">
        <div class="summary-card">
            <small>Total Logins</small>
            <strong><?= number_format($totalLogins); ?></strong>
        </div>

        <div class="summary-card">
            <small>Total Active Time</small>
            <strong><?= h(durationText($totalSeconds)); ?></strong>
        </div>

        <div class="summary-card">
            <small>Last Seen</small>
            <strong style="font-size:14px;">
                <?= $lastSeen ? dt($lastSeen) : 'Never'; ?>
            </strong>
        </div>
    </div>

    <div class="history-panel">

        <div class="panel-title">
            <i class="fa-solid fa-clock-rotate-left text-primary me-2"></i>
            Complete Login History — Latest First
        </div>

        <?php if (!$history): ?>

            <div class="empty">
                <i class="fa-solid fa-clock-rotate-left fa-2x mb-3"></i>
                <div>इस student की अभी कोई login history नहीं है।</div>
            </div>

        <?php else: ?>

            <?php foreach ($history as $index => $row): ?>

                <?php
                    $status = $row['live_status'] ?? 'auto_logged_out';

                    $loginTs = strtotime($row['login_time'] ?? '');
                    $logoutTs = strtotime($row['logout_time'] ?? '');
                    $lastActiveTs = strtotime($row['last_active'] ?? '');

                    if ($status === 'logged_out' && $loginTs && $logoutTs) {
                        $rowDuration = $logoutTs - $loginTs;
                    } elseif ($status === 'auto_logged_out' && $loginTs && $lastActiveTs) {
                        $rowDuration = $lastActiveTs - $loginTs;
                    } elseif ($status === 'online' && $loginTs) {
                        $rowDuration = time() - $loginTs;
                    } else {
                        $rowDuration = 0;
                    }

                    $rowDuration = max(0, $rowDuration);

                    if ($status === 'online') {
                        $statusClass = 'online';
                        $statusIcon = '🟢';
                        $statusText = 'Online';
                        $typeText = 'Current Session';
                    } elseif ($status === 'logged_out') {
                        $statusClass = 'offline';
                        $statusIcon = '⚫';
                        $statusText = 'Logged Out';
                        $typeText = 'Normal Logout';
                    } else {
                        $statusClass = 'auto';
                        $statusIcon = '🟠';
                        $statusText = 'Auto Logged Out';
                        $typeText = '5-Minute Timeout';
                    }
                ?>

                <div class="history-row">

                    <div class="serial">
                        <?= $index + 1; ?>
                    </div>

                    <div>
                        <div class="label">Login Date & Time</div>
                        <div class="value"><?= dt($row['login_time']); ?></div>
                    </div>

                    <div>
                        <div class="label">Logout Date & Time</div>
                        <div class="value">
                            <?= $row['logout_time'] ? dt($row['logout_time']) : ($status === 'auto_logged_out' ? 'Auto Timeout' : '-'); ?>
                        </div>
                    </div>

                    <div>
                        <div class="label">Last Active</div>
                        <div class="value"><?= dt($row['last_active']); ?></div>
                    </div>

                    <div>
                        <div class="label">Session Duration</div>
                        <div class="value">
                            <?= h(durationText($rowDuration)); ?>
                        </div>
                    </div>

                    <div class="mobile-hide">
                        <div class="label">Logout Type</div>
                        <div class="value">
                            <?= h($typeText); ?>
                        </div>
                    </div>

                    <div>
                        <div class="label">Status</div>

                        <span class="status <?= h($statusClass); ?>">
                            <span class="dot"></span>
                            <?= h($statusIcon . ' ' . $statusText); ?>
                        </span>
                    </div>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </div>

</div>
</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
