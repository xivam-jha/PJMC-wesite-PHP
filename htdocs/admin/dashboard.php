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


/* =========================================================
   TOTAL APPROVED STUDENTS
========================================================= */

$totalStudents = 0;

$q = $conn->query("
    SELECT COUNT(*)
    FROM students
    WHERE approval_status='Approved'
");

if ($q) {
    $totalStudents = (int)$q->fetchColumn();
}


/* =========================================================
   NOTIFICATIONS
========================================================= */

$totalNotifications = 0;

$q = $conn->query("
    SELECT COUNT(*)
    FROM notifications
");

if ($q) {
    $totalNotifications = (int)$q->fetchColumn();
}


/* =========================================================
   TODAY COLLECTION
========================================================= */

$todayCollection = 0;

$q = $conn->prepare("
    SELECT COALESCE(SUM(paid_amount),0)
    FROM fees
    WHERE transaction_type='payment'
      AND is_deleted=0
      AND status='Active'
      AND payment_date=CURDATE()
");

$q->execute();

$todayCollection = (float)$q->fetchColumn();


/* =========================================================
   MONTH COLLECTION
========================================================= */

$monthCollection = 0;

$q = $conn->prepare("
    SELECT COALESCE(SUM(paid_amount),0)
    FROM fees
    WHERE transaction_type='payment'
      AND is_deleted=0
      AND status='Active'
      AND MONTH(payment_date)=MONTH(CURDATE())
      AND YEAR(payment_date)=YEAR(CURDATE())
");

$q->execute();

$monthCollection = (float)$q->fetchColumn();


/* =========================================================
   TOTAL DUE
========================================================= */

$totalDue = 0;

$q = $conn->query("
    SELECT COALESCE(SUM(GREATEST(0, total_fee-total_paid-total_discount)),0)
    FROM (
        SELECT
            student_id,
            SUM(CASE WHEN transaction_type='fee' AND is_deleted=0 AND status='Active' THEN amount ELSE 0 END) AS total_fee,
            SUM(CASE WHEN transaction_type='payment' AND is_deleted=0 AND status='Active' THEN paid_amount ELSE 0 END) AS total_paid,
            SUM(CASE WHEN is_deleted=0 AND status='Active' THEN discount ELSE 0 END) AS total_discount
        FROM fees
        GROUP BY student_id
    ) x
    INNER JOIN students s ON s.id=x.student_id
    WHERE s.approval_status='Approved'
");

if ($q) {
    $totalDue = (float)$q->fetchColumn();
}


/* Dashboard-only presentation helpers. Existing SQL above is unchanged. */
$pjmcEscape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$pjmcAdminName = trim((string)($_SESSION['admin_name'] ?? 'Administrator'));
if ($pjmcAdminName === '') { $pjmcAdminName = 'Administrator'; }
$pjmcInitial = function_exists('mb_substr') ? mb_substr($pjmcAdminName, 0, 1, 'UTF-8') : (preg_match('/^./u', $pjmcAdminName, $m) ? $m[0] : 'A');
$pjmcNow = new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata'));
$pjmcHour = (int)$pjmcNow->format('G');
$pjmcGreeting = $pjmcHour < 12 ? 'Good Morning' : ($pjmcHour < 17 ? 'Good Afternoon' : 'Good Evening');
$pjmcGreetingIcon = ($pjmcHour >= 19 || $pjmcHour < 5) ? 'fa-moon' : 'fa-sun';
// The dashboard lives inside admin/. Use a relative URL so installations
// in a subdirectory work too. Upload the JPEG to admin/profilephoto/.
$pjmcPhotoFile = __DIR__ . '/profilephoto/profilephoto.jpg';
$pjmcAdminPhoto = '';
if (is_file($pjmcPhotoFile) && is_readable($pjmcPhotoFile)) {
    $pjmcPhotoVersion = @filemtime($pjmcPhotoFile);
    $pjmcAdminPhoto = 'profilephoto/profilephoto.jpg';
    if ($pjmcPhotoVersion !== false) {
        $pjmcAdminPhoto .= '?v=' . $pjmcPhotoVersion;
    }
}
$pjmcMoney = static function ($value) { return '₹' . number_format((float)$value, 0); };
$pjmcCards = [
    ['Total Students', 'fa-user-graduate', 'students/index.php', $totalStudents, false, 'blue', 'Approved students'],
    ['Notifications', 'fa-bell', 'notifications/add.php', $totalNotifications, false, 'blue', 'Total notifications'],
    ["Today's Collection", 'fa-indian-rupee-sign', 'fees/index.php', $todayCollection, true, 'green', 'Payments today'],
    ['This Month Collection', 'fa-calendar-days', 'fees/index.php', $monthCollection, true, 'green', 'Payments this month'],
    ['Pending Fees', 'fa-triangle-exclamation', 'fees/index.php', $totalDue, true, 'red', 'Outstanding balance'],
    ['Student Activity', 'fa-user-clock', 'student_activity.php', null, false, 'blue', 'Login · Online · Session'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#eaf1fa">
<title>PJMC ERP Dashboard</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<link rel="stylesheet" href="assets/css/admin.css">
<style>
/* Dashboard-only light glass / soft neumorphism. Shared sidebar CSS remains intact. */
body.pjmc-dashboard-page {
    margin:0;
    background:radial-gradient(ellipse at 15% 5%,#f7f9fc 0,transparent 48%),linear-gradient(145deg,#e7eaf0,#edf0f5 65%,#e2e7ee);
    color:#273246;
}

.pjmc-dashboard-page .main-content > .container-fluid {
    min-width:0;
}

.pjmc-dash {
    --ink:#273246;
    --muted:#657184;
    --blue:#3969da;
    --green:#14804c;
    --red:#c63842;
    --surface:#e8ebf0;
    --soft:9px 10px 23px rgba(167,177,193,.40),-8px -8px 20px rgba(255,255,255,.86);
    --inset:inset 5px 5px 11px rgba(161,172,187,.38),inset -6px -6px 13px rgba(255,255,255,.94);
    max-width:1450px;
    margin:0 auto;
    padding:12px 8px 18px;
    font-family:system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;
    color:var(--ink);
}

.pjmc-dash *, .pjmc-dash *::before,.pjmc-dash *::after {
    box-sizing:border-box;
}

.pjmc-dash a {
    text-decoration:none;
    color:inherit;
    -webkit-tap-highlight-color:transparent;
}

.pjmc-dash a:focus-visible {
    outline:3px solid #376ee8;
    outline-offset:4px;
}

.pjmc-dash .glass {
    background:linear-gradient(145deg,rgba(245,247,251,.72),rgba(225,230,238,.82));
    border:1px solid rgba(255,255,255,.82);
    border-radius:27px;
    box-shadow:var(--soft);
}

@supports ((backdrop-filter:blur(8px)) or (-webkit-backdrop-filter:blur(8px))) {
    .pjmc-dash .glass {
        -webkit-backdrop-filter:blur(8px);
        backdrop-filter:blur(8px);
    }
}

.pjmc-dash .reveal {
    animation:pjmcEnter .55s cubic-bezier(.22,.68,.3,1) both;
    animation-delay:var(--delay,0ms);
}

@keyframes pjmcEnter {
    from {
        opacity:0;
        transform:translateY(12px);
    }
    to {
        opacity:1;
        transform:translateY(0);
    }
}

.pjmc-dash .hero {
    padding:26px;
    margin-bottom:23px;
    display:grid;
    grid-template-columns:118px minmax(0,1fr);
    grid-template-areas:"brand brand" "avatar greet" "avatar identity";
    gap:16px 24px;
    align-items:center;
}

.pjmc-dash .hero-brand {
    grid-area:brand;
    display:flex;
    align-items:center;
    justify-content:space-between;
    flex-wrap:wrap;
    gap:8px;
    color:var(--muted);
    font-size:12px;
    font-weight:650;
}

.pjmc-dash .hero-brand strong {
    color:var(--ink);
    font-size:14px;
    letter-spacing:.025em;
}

.pjmc-dash .hero-brand i {
    color:var(--blue);
    margin-right:6px;
}

.pjmc-dash .avatar-ring {
    grid-area:avatar;
    width:118px;
    aspect-ratio:1;
    position:relative;
    display:grid;
    place-items:center;
    isolation:isolate;
    border-radius:50%;
    box-shadow:0 9px 25px #6b8bc52e;
}

.pjmc-dash .avatar-ring::before {
    content:"";
    position:absolute;
    inset:0;
    border-radius:50%;
    background:conic-gradient(from 40deg,#70d6c0,#6aa4e5,#9b86ea,#c7d4f4,#70d6c0);
    animation:pjmcRing 9s linear infinite;
    z-index:-1;
}

@keyframes pjmcRing {
    to {
        transform:rotate(360deg);
    }
}

.pjmc-dash .avatar-inner {
    width:86%;
    height:86%;
    display:grid;
    place-items:center;
    border:5px solid #f4f6fa;
    border-radius:50%;
    overflow:hidden;
    background:#e6ebf3;
    color:var(--blue);
    font-weight:750;
    font-size:42px;
    box-shadow:var(--inset);
}

.pjmc-dash .avatar-inner img {
    width:100%;
    height:100%;
    object-fit:cover;
}

.pjmc-dash .greeting {
    grid-area:greet;
    border-radius:22px;
    padding:17px 19px;
    display:flex;
    align-items:center;
    gap:13px;
    min-width:0;
    background:#e7ebf1;
    box-shadow:var(--inset);
}

.pjmc-dash .greeting > i {
    flex:none;
    font-size:29px;
    color:#c38713;
    animation:pjmcFloat 4s ease-in-out infinite;
}

@keyframes pjmcFloat {
    0%,100% {
        transform:translateY(0);
    }
    50% {
        transform:translateY(-3px);
    }
}

.pjmc-dash .greeting h1 {
    margin:0 0 4px;
    font-size:clamp(17px,2.5vw,24px);
    font-weight:750;
    line-height:1.2;
}

.pjmc-dash .greeting p,.pjmc-dash .identity p {
    margin:0;
    color:var(--muted);
    font-size:13px;
    line-height:1.5;
    overflow-wrap:anywhere;
}

.pjmc-dash .identity {
    grid-area:identity;
    min-width:0;
}

.pjmc-dash .identity h2 {
    margin:0 0 5px;
    font-size:clamp(19px,3vw,28px);
    font-weight:750;
    overflow-wrap:anywhere;
}

.pjmc-dash .identity .role {
    color:var(--blue);
    font-weight:650;
}

.pjmc-dash .identity .role i {
    margin-right:5px;
}

.pjmc-dash .stats {
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:19px;
}

.pjmc-dash .tile-link {
    min-width:0;
    display:block;
}

.pjmc-dash .tile {
    min-height:173px;
    height:100%;
    padding:20px;
    display:flex;
    flex-direction:column;
    align-items:flex-start;
    gap:8px;
    transition:transform .22s ease,box-shadow .22s ease;
    position:relative;
    overflow:hidden;
}

.pjmc-dash .tile::after {
    content:"";
    position:absolute;
    inset:0;
    pointer-events:none;
    border-radius:inherit;
    background:linear-gradient(125deg,transparent 25%,rgba(255,255,255,.7) 48%,transparent 70%);
    transform:translateX(-120%);
    transition:transform .65s ease;
}

.pjmc-dash .icon-well {
    display:grid;
    place-items:center;
    width:52px;
    height:52px;
    flex:0 0 52px;
    border-radius:17px;
    background:#e6eaf1;
    color:var(--blue);
    font-size:23px;
    box-shadow:var(--inset);
    transition:transform .22s ease;
}

.pjmc-dash .tile-label {
    font-size:15px;
    font-weight:650;
    line-height:1.3;
    margin:4px 0 0;
    color:var(--ink);
    overflow-wrap:anywhere;
}

.pjmc-dash .tile-value {
    color:var(--blue);
    font-size:clamp(22px,3.3vw,30px);
    font-weight:780;
    line-height:1.1;
    font-variant-numeric:tabular-nums;
    overflow-wrap:anywhere;
    max-width:100%;
}

.pjmc-dash .tone-green {
    color:var(--green);
}

.pjmc-dash .tone-red {
    color:var(--red);
}

.pjmc-dash .tile-sub {
    color:var(--muted);
    font-size:11px;
    line-height:1.35;
    margin-top:auto;
    overflow-wrap:anywhere;
}

.pjmc-dash .tile-value.activity-value {
    font-size:19px;
}

@media(hover:hover) and (pointer:fine) {
    .pjmc-dash .tile-link:hover .tile {
        transform:translateY(-4px);
        box-shadow:11px 14px 25px #a7b1c166,-6px -6px 18px #fff;
    }
    .pjmc-dash .tile-link:hover .tile::after {
        transform:translateX(120%);
    }
    .pjmc-dash .tile-link:hover .icon-well {
        transform:scale(1.07);
    }
}

.pjmc-dash .tile-link:active .tile {
    transform:scale(.97);
    box-shadow:var(--inset);
}

@media(max-width:1100px) {
    .pjmc-dash .stats {
        grid-template-columns:repeat(2,minmax(0,1fr));
    }
}

@media(max-width:768px) {
    .pjmc-dashboard-page .main-content {
        margin-left:0!important;
        padding-top:65px;
    }
    .pjmc-dashboard-page .main-content > .container-fluid {
        padding-inline:10px;
    }
    .pjmc-dash {
        padding:8px 3px 14px;
    }
    .pjmc-dash .hero {
        padding:18px 15px;
        grid-template-columns:88px minmax(0,1fr);
        gap:13px 12px;
        margin-bottom:18px;
    }
    .pjmc-dash .avatar-ring {
        width:88px;
    }
    .pjmc-dash .avatar-inner {
        font-size:30px;
        border-width:4px;
    }
    .pjmc-dash .greeting {
        padding:12px;
        gap:8px;
        border-radius:17px;
    }
    .pjmc-dash .greeting > i {
        font-size:21px;
    }
    .pjmc-dash .greeting p,.pjmc-dash .identity p {
        font-size:12px;
    }
    .pjmc-dash .stats {
        gap:13px;
    }
    .pjmc-dash .tile {
        min-height:143px;
        padding:15px;
        border-radius:23px;
        gap:6px;
    }
    .pjmc-dash .icon-well {
        width:44px;
        height:44px;
        flex-basis:44px;
        font-size:20px;
        border-radius:14px;
    }
    .pjmc-dash .tile-label {
        font-size:13px;
    }
    .pjmc-dash .tile-sub {
        font-size:10px;
    }
}

@media(max-width:360px) {
    .pjmc-dash .hero {
        grid-template-columns:69px minmax(0,1fr);
        padding:12px;
        gap:10px;
    }
    .pjmc-dash .avatar-ring {
        width:69px;
    }
    .pjmc-dash .greeting {
        padding:10px;
    }
    .pjmc-dash .greeting > i {
        font-size:17px;
    }
    .pjmc-dash .tile {
        padding:12px;
        min-height:138px;
    }
    .pjmc-dash .tile-value {
        font-size:20px;
    }
}

@media(prefers-reduced-motion:reduce) {
    .pjmc-dash *, .pjmc-dash *::before,.pjmc-dash *::after {
        animation:none!important;
        transition:none!important;
    }
}

/* =========================================================
PJMC PREMIUM LIGHT GLASS — dashboard-specific enhancements
No shared sidebar or topbar files are changed here.
========================================================= */
body.pjmc-dashboard-page {
    background: radial-gradient(ellipse at 8% 12%, #dceaff 0, transparent 45%), radial-gradient(ellipse at 95% 25%, #e9e1ff 0, transparent 38%), linear-gradient(145deg, #f7faff, #e7edf6 68%, #f2f6fb);
    min-height: 100vh;
}

.pjmc-dash {
    --ink: #202e48;
    --muted: #586984;
    --blue: #285bc9;
    --green: #12764b;
    --red: #bb354b;
    --soft: 0 12px 26px rgba(91,113,153,.17), 0 3px 6px rgba(91,113,153,.10), inset 0 2px 1px rgba(255,255,255,.96);
    --inset: inset 3px 4px 9px rgba(105,128,166,.16), inset -4px -4px 9px rgba(255,255,255,.94), 0 1px 1px rgba(255,255,255,.9);
}

.pjmc-dash .glass {
    background: linear-gradient(145deg, rgba(255,255,255,.91), rgba(241,246,253,.78) 53%, rgba(220,231,247,.72));
    border: 1px solid rgba(255,255,255,.96);
    box-shadow: var(--soft);
    position: relative;
}

.pjmc-dash .hero {
    grid-template-columns: 150px minmax(0,1fr);
    gap: 16px 28px;
    padding: 25px 30px;
    background: radial-gradient(ellipse at 95% 0%, #dce9ff9c, transparent 65%), linear-gradient(140deg,#ffffffeb,#e2ecf8cf);
    overflow: hidden;
}

.pjmc-dash .hero-brand {
    padding-bottom: 11px;
    border-bottom: 1px solid rgba(109,132,174,.13);
}

.pjmc-dash .avatar-ring {
    width: 150px;
    box-shadow: 0 12px 26px rgba(65,98,169,.25), 0 0 0 5px rgba(255,255,255,.76);
}

.pjmc-dash .avatar-ring::before {
    background: conic-gradient(#54c8bb,#76b7f6,#8b7de9,#efb6d6,#f5d781,#54c8bb);
    animation-duration: 7s;
}

.pjmc-dash .avatar-inner {
    position: relative;
    width: 90%;
    height: 90%;
    border: 5px solid #fff;
    background: linear-gradient(145deg,#f4f8ff,#dbe7f8);
}

.pjmc-dash .avatar-fallback {
    position: absolute;
    inset: 0;
    display: grid;
    place-items: center;
}

.pjmc-dash .avatar-inner img {
    position: absolute;
    inset: 0;
    display: block;
    object-position: center;
}

.pjmc-dash .avatar-inner img[hidden] {
    display: none !important;
}

.pjmc-dash .greeting {
    background: linear-gradient(135deg,#f5f8fd,#e7effb);
    border: 1px solid rgba(255,255,255,.87);
    box-shadow: var(--inset);
}

.pjmc-dash .greeting > i {
    color: #d89816;
    filter: drop-shadow(0 4px 5px #e6ad3550);
}

.pjmc-dash .identity h2 {
    letter-spacing: -.45px;
}

.pjmc-dash .tile {
    isolation: isolate;
    border-radius: 25px;
    min-height: 165px;
    padding: 18px 20px;
    box-shadow: var(--soft), inset 0 -2px 1px rgba(129,152,190,.09);
}

.pjmc-dash .tile::before {
    content: "";
    position: absolute;
    width: 130px;
    height: 130px;
    border-radius: 50%;
    right: -57px;
    top: -55px;
    background: radial-gradient(circle,rgba(157,191,253,.30),transparent 72%);
    z-index: -1;
    pointer-events: none;
}

.pjmc-dash .tile::after {
    background: linear-gradient(115deg,transparent 28%,rgba(255,255,255,.58) 48%,transparent 66%);
    animation: pjmcGlassSweep 7s ease-in-out 1 both;
    animation-delay: var(--delay,0ms);
}

@keyframes pjmcGlassSweep {
    0%, 18% {
        transform: translateX(-125%);
    }
    53%, 100% {
        transform: translateX(125%);
    }
}

.pjmc-dash .icon-well {
    background: linear-gradient(145deg,#fff,#e4edfc 60%,#d6e4fb);
    border: 1px solid #ffffffd9;
    box-shadow: 4px 5px 10px #a5b7d53d, inset 0 2px 1px #fff, inset 0 -2px 2px #b6c9e64d;
}

.pjmc-dash .icon-well i {
    filter: drop-shadow(0 2px 2px rgba(40,91,201,.22));
}

.pjmc-dash .tile-value {
    letter-spacing: -.5px;
}

@media (hover:hover) and (pointer:fine) {
    .pjmc-dash .tile-link:hover .tile {
        transform: perspective(850px) translateY(-5px) rotateX(2deg);
        box-shadow: 0 20px 35px #607aa438,0 5px 10px #607aa41c,inset 0 2px 1px #fff;
    }
}

.pjmc-dash .tile-link:active .tile {
    transform: scale(.97);
    box-shadow: var(--inset);
}

@media (max-width:768px) {
    .pjmc-dash .hero {
        grid-template-columns: 104px minmax(0,1fr);
        gap: 12px 14px;
        padding: 17px 15px;
    }
    .pjmc-dash .avatar-ring {
        width: 104px;
    }
    .pjmc-dash .tile {
        min-height: 141px;
        padding: 14px;
        border-radius: 22px;
    }
}

@media (max-width:360px) {
    .pjmc-dash .hero {
        grid-template-columns: 76px minmax(0,1fr);
        gap: 9px;
        padding: 12px;
    }
    .pjmc-dash .avatar-ring {
        width: 76px;
    }
    .pjmc-dash .tile {
        padding: 11px;
    }
    .pjmc-dash .tile-label {
        font-size: 12px;
    }
}

/* =========================================================
   FINAL HEADER / FOOTER INTEGRATION
   Header manages its own measured spacer; footer manages the
   bottom spacer. Keep document scrolling, not nested scrolling.
========================================================= */
.pjmc-dashboard-page .main-content {
    min-width: 0;
}
.pjmc-dashboard-page #pjmcTopbarSlot {
    margin-inline: 10px;
}
.pjmc-dash .pjmc-overview-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin: 0 2px 13px;
    color: var(--blue);
}
.pjmc-dash .pjmc-overview-heading h2 {
    font-size: 17px;
    font-weight: 750;
    color: var(--ink);
    margin: 0;
}
@media (max-width: 768px) {
    .pjmc-dashboard-page #pjmcTopbarSlot {
        margin-inline: 8px;
    }
    .pjmc-dashboard-page.pjmc-topbar-connected .main-content {
        padding-top: max(8px, env(safe-area-inset-top, 0px)) !important;
    }
}
</style>
</head>
<body class="pjmc-dashboard-page">
<?php require __DIR__ . "/includes/sidebar.php"; ?>
<div class="main-content">
<?php require __DIR__ . "/includes/topbar.php"; ?>
<div class="container-fluid">
<main class="pjmc-dash" aria-label="PJMC Admin Dashboard">
<section class="glass hero reveal" aria-label="Admin welcome">
    <div class="hero-brand"><strong><i class="fa-solid fa-school" aria-hidden="true"></i>PJMC Control Pannel ·</strong>
    <span><?= $pjmcEscape($pjmcNow->format('d M Y')) ?></span>
    </div>
    <div class="avatar-ring">
    <div class="avatar-inner">
        <span class="avatar-fallback" aria-hidden="true"><?= $pjmcEscape($pjmcInitial) ?></span>
        <?php if ($pjmcAdminPhoto !== ''): ?>
            <img src="<?= $pjmcEscape($pjmcAdminPhoto) ?>"
                 alt="Admin profile photo"
                 onerror="this.hidden=true">
        <?php endif; ?>
    </div>
    </div>
    <div class="greeting"><i class="fa-solid <?= $pjmcEscape($pjmcGreetingIcon) ?>" aria-hidden="true"></i>
    <div>
    <h1><?= $pjmcEscape($pjmcGreeting) ?></h1>
    <p>Welcome back, <?= $pjmcEscape($pjmcAdminName) ?></p>
    </div>
    </div>
    <div class="identity">
    <h2><?= $pjmcEscape($pjmcAdminName) ?></h2>
    <p class="role"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i>Administrator</p>
    <p>Controler Shivam Kashyap</p>
    </div>
</section>
<div class="pjmc-overview-heading reveal" style="--delay:45ms">
    <h2>Dashboard Overview</h2>
    <i class="fa-solid fa-table-cells-large" aria-hidden="true"></i>
</div>
<section class="stats" aria-label="Dashboard statistics">
    <?php foreach ($pjmcCards as $i => $card): [$label,$icon,$url,$value,$money,$tone,$sub] = $card; ?>
    <div class="reveal" style="--delay:<?= 55 + $i * 55 ?>ms">
        <a class="tile-link" href="<?= $pjmcEscape($url) ?>" style="height:100%">
            <div class="glass tile">
                <span class="icon-well"><i class="fa-solid <?= $pjmcEscape($icon) ?>" aria-hidden="true"></i></span>
                <h2 class="tile-label"><?= $pjmcEscape($label) ?></h2>
                <?php if ($value !== null): ?>
                <strong class="tile-value tone-<?= $pjmcEscape($tone) ?>" data-count="<?= $pjmcEscape(round($value)) ?>" data-prefix="<?= $money ? '₹' : '' ?>"><?= $money ? $pjmcMoney($value) : number_format($value) ?></strong>
                <?php else: ?><strong class="tile-value activity-value">View Activity <i class="fa-solid fa-angle-right" aria-hidden="true"></i></strong><?php endif; ?>
                <span class="tile-sub"><?= $pjmcEscape($sub) ?></span>
            </div>
        </a>
    </div>
    <?php endforeach; ?>
</section>
</main>
</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
/* Count-up enhancement: server-rendered amounts remain visible without JS. */
(function(){
    if (!window.requestAnimationFrame || (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)) return;
    var nodes = document.querySelectorAll('.pjmc-dash [data-count]');
    Array.prototype.forEach.call(nodes,function(el){
        var target = Number(el.getAttribute('data-count'));
        if (!Number.isFinite(target) || target === 0) return;
        var prefix = el.getAttribute('data-prefix') || '';
        var finalText = el.textContent;
        var start = null;
        function tick(time){
            if(start === null) start = time;
            var p = Math.min(1,(time-start)/720);
            var n = Math.round(target*(1-Math.pow(1-p,3)));
            el.textContent = p === 1 ? finalText : prefix+n.toLocaleString('en-US');
            if(p < 1) window.requestAnimationFrame(tick);
        }
        window.requestAnimationFrame(tick);
    });
})();
</script>

<script>
(function () {
    try {
        fetch('fees/process_auto_monthly_fees.php?_auto=' + Date.now(), {
            method: 'GET',
            cache: 'no-store',
            credentials: 'same-origin'
        }).catch(function () {
            // Background error होने पर Dashboard normal चलेगा।
        });
    } catch (e) {
        // Auto Fee processor fail होने पर Dashboard normal चलेगा।
    }
})();
</script>

<!-- Shared fixed navigation: Students, Fees, Notice and Messages. -->
<?php require __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
