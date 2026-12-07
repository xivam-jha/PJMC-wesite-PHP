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
try {
    $conn->exec("SET time_zone = '+05:30'");
} catch (Throwable $e) {
    error_log("Timezone setup: " . $e->getMessage());
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function formatDateTime($value) {
    if (!$value) return '-';
    $t = strtotime($value);
    return $t ? date('d M Y, h:i A', $t) : h($value);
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

/*
 * LIVE STATUS RULE
 *
 * logout_time IS NOT NULL
 *     => Logged Out
 *
 * logout_time IS NULL AND last_active >= NOW() - 5 MINUTE
 *     => Online
 *
 * logout_time IS NULL AND last_active < NOW() - 5 MINUTE
 *     => Auto Logged Out
 *
 * Cron की जरूरत नहीं है। Status हर बार admin page खुलने पर live SQL
 * से calculate होता है।
 * Auto timeout होने पर पुरानी row को कभी live नहीं माना जाएगा।
 */

$search = trim($_GET['q'] ?? '');
$status = strtolower(trim($_GET['status'] ?? 'all'));
$period = trim($_GET['period'] ?? 'all');

if (!in_array($status, ['all', 'online', 'logged_out', 'auto_logged_out'], true)) {
    $status = 'all';
}

if (!in_array($period, ['all', 'today', '7', '30'], true)) {
    $period = 'all';
}

$where = [];
$params = [];

if ($search !== '') {
    $where[] = "(
        s.student_name LIKE ?
        OR s.admission_no LIKE ?
        OR s.mobile LIKE ?
    )";

    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

/* Latest session का login_time filter */
if ($period === 'today') {
    $where[] = "ls.login_time >= CURDATE()";
} elseif ($period === '7') {
    $where[] = "ls.login_time >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
} elseif ($period === '30') {
    $where[] = "ls.login_time >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
}

/* Live status filter */
if ($status === 'online') {
    $where[] = "(
        ls.logout_time IS NULL
        AND ls.last_active >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)
    )";
} elseif ($status === 'logged_out') {
    $where[] = "ls.logout_time IS NOT NULL";
} elseif ($status === 'auto_logged_out') {
    $where[] = "(
        ls.logout_time IS NULL
        AND ls.last_active < DATE_SUB(NOW(), INTERVAL 5 MINUTE)
    )";
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$rows = [];
$tableError = '';

try {
    /*
     * login_sessions की हर student की latest activity row निकालते हैं।
     * Authentication और activity अलग रखे गए हैं:
     *
     * - Student का 30-day authentication valid हो सकता है।
     * - Activity timeout होने पर पुरानी row बंद/अलग रहेगी।
     * - अगली बार heartbeat नई row बनाएगा।
     *
     * इसलिए admin हमेशा latest activity session दिखाएगा।
     */
    $sql = "
        SELECT
            s.id AS student_id,
            s.student_name,
            s.admission_no,
            s.mobile,
            s.class,

            ls.id AS activity_id,
            ls.login_time AS login_at,
            ls.logout_time AS logout_at,
            ls.last_active AS last_seen,
            ls.ip_address,

            CASE
                WHEN ls.logout_time IS NOT NULL
                    THEN 'logged_out'

                WHEN ls.last_active >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)
                    THEN 'online'

                ELSE 'auto_logged_out'
            END AS session_status,

            CASE
                WHEN ls.logout_time IS NOT NULL
                    THEN GREATEST(
                        0,
                        TIMESTAMPDIFF(
                            SECOND,
                            ls.login_time,
                            ls.logout_time
                        )
                    )

                WHEN ls.last_active >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)
                    THEN GREATEST(
                        0,
                        TIMESTAMPDIFF(
                            SECOND,
                            ls.login_time,
                            NOW()
                        )
                    )

                ELSE GREATEST(
                    0,
                    TIMESTAMPDIFF(
                        SECOND,
                        ls.login_time,
                        ls.last_active
                    )
                )
            END AS duration_seconds,

            totals.total_logins,
            totals.total_active_seconds

        FROM students s

        LEFT JOIN login_sessions ls
            ON ls.id = (
                SELECT x.id
                FROM login_sessions x
                WHERE x.student_id = s.id
                ORDER BY x.login_time DESC, x.id DESC
                LIMIT 1
            )

        LEFT JOIN (
            SELECT
                student_id,
                COUNT(*) AS total_logins,
                COALESCE(
                    SUM(
                        CASE
                            WHEN logout_time IS NOT NULL
                                THEN GREATEST(
                                    0,
                                    TIMESTAMPDIFF(
                                        SECOND,
                                        login_time,
                                        logout_time
                                    )
                                )

                            ELSE GREATEST(
                                0,
                                TIMESTAMPDIFF(
                                    SECOND,
                                    login_time,
                                    last_active
                                )
                            )
                        END
                    ),
                    0
                ) AS total_active_seconds
            FROM login_sessions
            GROUP BY student_id
        ) totals
            ON totals.student_id = s.id

        $whereSql

        ORDER BY
            CASE
                WHEN ls.last_active IS NULL THEN 1
                ELSE 0
            END ASC,
            ls.last_active DESC,
            s.student_name ASC

        LIMIT 1000
    ";

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    $tableError = $e->getMessage();
}

/* Summary */
$onlineCount = 0;
$todayLogins = 0;
$totalStudentsShown = count($rows);

try {
    /*
     * Today's Logins = आज login करने वाले UNIQUE students की count.
     * एक student ने आज कितनी भी बार login/reopen किया हो,
     * उसे आज के count में सिर्फ 1 बार गिना जाएगा।
     */
    $todayLoginStmt = $conn->query("
        SELECT COUNT(DISTINCT student_id)
        FROM login_sessions
        WHERE login_time >= CURDATE()
          AND login_time < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
    ");

    $todayLogins = (int)$todayLoginStmt->fetchColumn();

} catch (Throwable $e) {
    $todayLogins = 0;
}

try {
    $allStudentsStmt = $conn->query("SELECT COUNT(*) FROM students");
    $totalAllStudents = (int)$allStudentsStmt->fetchColumn();
} catch (Throwable $e) {
    $totalAllStudents = 0;
}

/*
 * Currently Online = अभी वास्तव में active students.
 * इसे rendered $rows से count नहीं करना है, क्योंकि $rows
 * filters/latest-row query के कारण summary से mismatch हो सकता है.
 * यहाँ DB से सीधे distinct active students count होंगे.
 */
try {
    $onlineStmt = $conn->query("
        SELECT COUNT(DISTINCT student_id)
        FROM login_sessions
        WHERE logout_time IS NULL
          AND last_active >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)
    ");

    $onlineCount = (int)$onlineStmt->fetchColumn();
} catch (Throwable $e) {
    $onlineCount = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#111827">
<title>Student Activity | PJMC ERP</title>

<link rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<link rel="stylesheet" href="assets/css/admin.css">

<style>
:root{
    --primary:#2563eb;
    --text:#172033;
    --muted:#64748b;
    --bg:#eef3fb;
}

body{
    margin:0;
    background:
        radial-gradient(circle at top right,rgba(37,99,235,.10),transparent 35%),
        linear-gradient(135deg,#eef3fb,#f8fafc);
    color:var(--text);
    overflow-x:hidden;
}

.activity-wrapper{
    max-width:1600px;
    margin:auto;
    padding:0 0 35px;
}

.page-head{
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:15px;
    margin-bottom:18px;
    padding:20px 22px;
    border-radius:22px;
    color:#fff;
    background:linear-gradient(135deg,#172554,#1d4ed8,#4338ca);
    box-shadow:0 15px 35px rgba(30,64,175,.22);
}

.page-head h2{
    margin:0;
    font-size:25px;
    font-weight:800;
}

.page-head p{
    margin:5px 0 0;
    opacity:.78;
    font-size:12px;
}

.head-icon{
    width:55px;
    height:55px;
    border-radius:17px;
    display:flex;
    align-items:center;
    justify-content:center;
    background:rgba(255,255,255,.14);
    font-size:23px;
}

.summary-grid{
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:15px;
    margin-bottom:18px;
}

.summary-card{
    background:#fff;
    border:1px solid #e5e7eb;
    border-radius:18px;
    padding:18px;
    box-shadow:0 10px 25px rgba(15,23,42,.06);
}

.summary-card .label{
    color:#64748b;
    font-size:12px;
    font-weight:600;
}

.summary-card .value{
    margin-top:5px;
    font-size:25px;
    font-weight:800;
}

.green{color:#059669}
.blue{color:#2563eb}
.purple{color:#7c3aed}

.filter-panel{
    background:#fff;
    border-radius:20px;
    padding:17px;
    margin-bottom:18px;
    box-shadow:0 10px 25px rgba(15,23,42,.06);
    border:1px solid #e5e7eb;
}

.filter-grid{
    display:grid;
    grid-template-columns:minmax(220px,1fr) 180px 180px auto;
    gap:10px;
}

.form-control,.form-select{
    min-height:44px;
    border-radius:12px;
    border-color:#dbe3ef;
}

.btn-filter{
    min-height:44px;
    border-radius:12px;
    padding:0 20px;
    font-weight:700;
}

.activity-panel{
    background:#fff;
    border-radius:20px;
    overflow:hidden;
    border:1px solid #e5e7eb;
    box-shadow:0 10px 25px rgba(15,23,42,.06);
}

.panel-head{
    padding:17px 20px;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    border-bottom:1px solid #edf1f7;
}

.panel-head h5{
    margin:0;
    font-size:16px;
    font-weight:800;
}

.activity-row{
    display:grid;
    grid-template-columns:2fr 1.35fr 1.25fr 1fr 1fr 1fr 80px;
    align-items:center;
    gap:12px;
    padding:15px 18px;
    border-bottom:1px solid #edf1f7;
}

.activity-row:last-child{border-bottom:0}

.activity-row:hover{background:#f8fbff}

.student-box{
    min-width:0;
    display:flex;
    align-items:center;
    gap:10px;
}

.avatar{
    width:43px;
    height:43px;
    flex:0 0 43px;
    border-radius:13px;
    display:flex;
    align-items:center;
    justify-content:center;
    background:linear-gradient(135deg,#dbeafe,#e0e7ff);
    color:#2563eb;
    font-weight:800;
}

.student-name{
    font-size:13px;
    font-weight:800;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
}

.student-meta,.cell-muted{
    margin-top:3px;
    color:#94a3b8;
    font-size:10px;
}

.cell-title{
    font-size:11px;
    color:#94a3b8;
    margin-bottom:3px;
}

.cell-value{
    font-size:12px;
    font-weight:700;
    color:#172033;
}

.status-pill{
    display:inline-flex;
    align-items:center;
    gap:5px;
    padding:6px 9px;
    border-radius:999px;
    font-size:10px;
    font-weight:800;
}

.status-online{
    color:#047857;
    background:#ecfdf5;
}

.status-offline{
    color:#64748b;
    background:#f1f5f9;
}

.status-auto{
    color:#c2410c;
    background:#fff7ed;
}

.dot{
    width:7px;
    height:7px;
    border-radius:50%;
    background:currentColor;
}

.view-btn{
    width:38px;
    height:38px;
    border-radius:11px;
    border:1px solid #bfdbfe;
    background:#eff6ff;
    color:#2563eb;
    display:flex;
    align-items:center;
    justify-content:center;
    text-decoration:none;
}

.empty{
    padding:50px 20px;
    text-align:center;
    color:#94a3b8;
}

.error-box{
    margin:18px;
    padding:14px;
    border-radius:12px;
    color:#991b1b;
    background:#fef2f2;
    border:1px solid #fecaca;
    font-size:13px;
}

@media(max-width:1100px){
    .activity-row{
        grid-template-columns:2fr 1.2fr 1fr 1fr;
    }
    .activity-row > .optional-col{display:none}
    .filter-grid{
        grid-template-columns:1fr 1fr;
    }
}

@media(max-width:768px){
    .main-content{
        margin-left:0 !important;
        padding-top:65px;
    }

    .activity-wrapper{
        padding:8px 10px 25px;
    }

    .page-head{
        padding:16px;
        border-radius:18px;
    }

    .page-head h2{font-size:19px}
    .head-icon{width:45px;height:45px;font-size:19px}

    .summary-grid{
        grid-template-columns:repeat(3,1fr);
        gap:8px;
    }

    .summary-card{
        padding:12px 9px;
        border-radius:14px;
    }

    .summary-card .value{font-size:18px}
    .summary-card .label{font-size:9px}

    .filter-grid{
        grid-template-columns:1fr;
    }

    .activity-panel{
        border-radius:16px;
    }

    .panel-head{
        padding:14px;
    }

    .activity-row{
        grid-template-columns:1fr auto;
        gap:10px;
        padding:14px;
    }

    .activity-row > .desktop-cell{
        display:none;
    }

    .student-box{
        min-width:0;
    }

    .avatar{
        width:39px;
        height:39px;
        flex-basis:39px;
    }
}
</style>
</head>

<body>

<?php include("includes/sidebar.php"); ?>

<div class="main-content">

<?php include("includes/topbar.php"); ?>

<div class="container-fluid">
<div class="activity-wrapper">

    <div class="page-head">
        <div>
            <h2><i class="fa-solid fa-user-clock me-2"></i>Student Activity</h2>
            <p>Live Login • Last Active • Session • History</p>
        </div>
        <div class="head-icon">
            <i class="fa-solid fa-chart-line"></i>
        </div>
    </div>

    <div class="summary-grid">
        <div class="summary-card">
            <div class="label">Currently Online</div>
            <div class="value green"><?= number_format($onlineCount); ?></div>
        </div>

        <div class="summary-card">
            <div class="label">Today's Logins</div>
            <div class="value blue"><?= number_format($todayLogins); ?></div>
        </div>

        <div class="summary-card">
            <div class="label">Students Shown</div>
            <div class="value purple"><?= number_format($totalStudentsShown); ?></div>
        </div>
    </div>

    <form class="filter-panel" method="get">
        <div class="filter-grid">

            <input
                type="search"
                name="q"
                class="form-control"
                placeholder="Student name, admission no. or mobile..."
                value="<?= h($search); ?>">

            <select name="status" class="form-select">
                <option value="all" <?= $status==='all'?'selected':''; ?>>All Status</option>
                <option value="online" <?= $status==='online'?'selected':''; ?>>🟢 Online</option>
                <option value="logged_out" <?= $status==='logged_out'?'selected':''; ?>>⚫ Logged Out</option>
                <option value="auto_logged_out" <?= $status==='auto_logged_out'?'selected':''; ?>>🟠 Auto Logged Out</option>
            </select>

            <select name="period" class="form-select">
                <option value="all" <?= $period==='all'?'selected':''; ?>>All Time</option>
                <option value="today" <?= $period==='today'?'selected':''; ?>>Today</option>
                <option value="7" <?= $period==='7'?'selected':''; ?>>Last 7 Days</option>
                <option value="30" <?= $period==='30'?'selected':''; ?>>Last 30 Days</option>
            </select>

            <button class="btn btn-primary btn-filter" type="submit">
                <i class="fa-solid fa-filter me-1"></i> Filter
            </button>

        </div>
    </form>

    <div class="activity-panel">

        <div class="panel-head">
            <h5>
                <i class="fa-solid fa-list-check me-2 text-primary"></i>
                All Students — Latest Seen First
            </h5>

            <a href="student_activity.php"
               class="btn btn-sm btn-outline-secondary">
                Reset
            </a>
        </div>

        <?php if ($tableError): ?>

            <div class="error-box">
                <strong>Student Activity table नहीं मिली।</strong><br>
                पहले provided SQL को phpMyAdmin में run करें।
                <br><br>
                <?= h($tableError); ?>
            </div>

        <?php elseif (!$rows): ?>

            <div class="empty">
                <i class="fa-solid fa-users fa-2x mb-3"></i>
                <div>कोई student नहीं मिला।</div>
                <?php if ($search !== '' || $status !== 'all' || $period !== 'all'): ?>
                    <div class="mt-2">Filter हटाकर फिर देखें।</div>
                <?php endif; ?>
            </div>

        <?php else: ?>

            <?php foreach ($rows as $r): ?>

                <?php
                    $name = $r['student_name'] ?: 'Student';
                    $letter = function_exists('mb_substr')
                        ? mb_substr($name, 0, 1)
                        : substr($name, 0, 1);

                    $isOnline = (($r['session_status'] ?? '') === 'online');

                    $lastSeen = $r['last_seen'] ?? null;

                    $sessionDuration = durationText(
                        (int)($r['duration_seconds'] ?? 0)
                    );
                ?>

                <div class="activity-row">

                    <div class="student-box">
                        <div class="avatar">
                            <?= h(strtoupper($letter)); ?>
                        </div>

                        <div style="min-width:0;">
                            <div class="student-name"><?= h($name); ?></div>
                            <div class="student-meta">
                                <?= h($r['admission_no'] ?? '-'); ?>
                                • Class <?= h($r['class'] ?? '-'); ?>
                            </div>
                        </div>
                    </div>

                    <div class="desktop-cell">
                        <div class="cell-title">Last Seen</div>
                        <div class="cell-value">
                            <?= $lastSeen ? formatDateTime($lastSeen) : 'Never logged in'; ?>
                        </div>
                    </div>

                    <div class="desktop-cell">
                        <div class="cell-title">Last Login</div>
                        <div class="cell-value">
                            <?= $r['login_at'] ? formatDateTime($r['login_at']) : '-'; ?>
                        </div>
                    </div>

                    <div class="desktop-cell">
                        <div class="cell-title">Total Logins</div>
                        <div class="cell-value">
                            <?= number_format((int)($r['total_logins'] ?? 0)); ?>
                        </div>
                    </div>

                    <div class="desktop-cell">
                        <div class="cell-title">Active Time</div>
                        <div class="cell-value">
                            <?= h($sessionDuration); ?>
                        </div>
                    </div>

                    <div>
                        <div class="cell-title">Status</div>
                        <span class="status-pill <?= $isOnline ? 'status-online' : (($r['session_status'] ?? '') === 'auto_logged_out' ? 'status-auto' : 'status-offline'); ?>">
                            <span class="dot"></span>
                            <?php
                                if ($isOnline) {
                                    echo 'Online';
                                } elseif (($r['session_status'] ?? '') === 'auto_logged_out') {
                                    echo 'Auto Logged Out';
                                } else {
                                    echo 'Logged Out';
                                }
                            ?>
                        </span>
                    </div>

                    <a
                        class="view-btn"
                        title="View Activity"
                        href="student_activity_history.php?student_id=<?= (int)$r['student_id']; ?>">
                        <i class="fa-solid fa-eye"></i>
                    </a>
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
