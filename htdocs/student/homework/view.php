<?php

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);

if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
    session_start();
}

if (!isset($_SESSION['student_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once("../../config.php");

$studentId = (int) $_SESSION['student_id'];

$id = isset($_GET['id']) && is_string($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id <= 0) {
    header("Location: index.php");
    exit;
}

$stmt = $conn->prepare("
    SELECT *
    FROM homework
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$id]);

$homework = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$homework) {
    http_response_code(404);
    die("Homework Not Found");
}

$stmt = $conn->prepare("
    SELECT class
    FROM students
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$studentId]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    http_response_code(403);
    die("Student Not Found");
}

$studentClass = trim((string)($student['class'] ?? ''));
$homeworkClassValue = trim((string)($homework['class'] ?? ''));
$homeworkClassList = preg_split('/\s*,\s*/', $homeworkClassValue, -1, PREG_SPLIT_NO_EMPTY);
$homeworkClassList = array_map('trim', $homeworkClassList ?: []);

if ($studentClass === '' || !in_array($studentClass, $homeworkClassList, true)) {
    http_response_code(403);
    die("You are not authorized to view this homework.");
}

$ip = $_SERVER['REMOTE_ADDR'] ?? '';

$check = $conn->prepare("
    SELECT id
    FROM homework_views
    WHERE homework_id = ?
      AND student_id = ?
      AND action = 'view'
    LIMIT 1
");

$check->execute([$id, $studentId]);

if (!$check->fetch(PDO::FETCH_ASSOC)) {

    $save = $conn->prepare("
        INSERT INTO homework_views
        (
            homework_id,
            student_id,
            action,
            ip_address
        )
        VALUES (?, ?, ?, ?)
    ");

    $save->execute([
        $id,
        $studentId,
        'view',
        $ip
    ]);
}

$title = htmlspecialchars(
    $homework['title'] ?? '',
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

$subject = htmlspecialchars(
    $homework['subject'] ?? '',
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

$class = htmlspecialchars(
    (string)($homework['class'] ?? ''),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

$description = trim($homework['description'] ?? '');

$pdfFile = basename($homework['pdf_file'] ?? '');

$hasPdf = $pdfFile !== '';

$pdfUrl = '../../uploads/homework/' . rawurlencode($pdfFile);

$downloadUrl = 'download.php?id=' . (int)$homework['id'];

$dueDate = '';

if (!empty($homework['due_date']) && strpos((string)$homework['due_date'], '0000-00-00') !== 0) {
    $timestamp = strtotime($homework['due_date']);

    if ($timestamp !== false) {
        $dueDate = date('d M Y', $timestamp);
    }
}

$rawSubject = trim((string)($homework['subject'] ?? ''));
$themes = [
    'mathematics' => ['#3269d2','#80aaff','#17418d'],
    'science' => ['#168b78','#72d5b9','#075e51'],
    'social science' => ['#537ca8','#9abfdf','#315477']
];
$subjectKey = strtolower($rawSubject);
list($accent,$light,$dark) = $themes[$subjectKey] ?? ['#9365c8','#c5a0ee','#633a9a'];
$backSubject = isset($themes[$subjectKey]) ? $rawSubject : 'Other';
$backUrl = 'subject.php?subject=' . urlencode($backSubject);
$created = (string)($homework['created_at'] ?? '');
$createdTs = $created !== '' && strpos($created,'0000-00-00') !== 0 ? strtotime($created) : false;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#edf1f7">
<title>View Homework | PJMC Student ERP</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<style>
:root {
    --hv-accent:<?= $accent ?>; --hv-light:<?= $light ?>; --hv-dark:<?= $dark ?>;
    --hv-tint:<?= $light ?>35; --hv-bg:#edf1f7; --hv-text:#26374e; --hv-muted:#65758b;
    --hv-shadow:7px 7px 17px #9eadc252,-7px -7px 17px #ffffffed;
    --hv-inset:inset 3px 3px 7px #dbe3ef,inset -3px -3px 7px #fff;
}
body {margin:0;background:var(--hv-bg);color:var(--hv-text);font-family:system-ui,-apple-system,"Segoe UI",Arial,sans-serif;-webkit-tap-highlight-color:transparent;}
#pjmcHomeworkView {min-height:100vh;padding-bottom:calc(110px + env(safe-area-inset-bottom,0px));}
#pjmcHomeworkView *, .download-overlay * {box-sizing:border-box;}
.hv-header {position:sticky;top:0;z-index:90;background:rgba(237,241,247,.95);backdrop-filter:blur(18px);-webkit-backdrop-filter:blur(18px);border-bottom:1px solid white;}
.hv-header-inner {max-width:920px;margin:auto;padding:14px 20px;display:flex;align-items:center;gap:13px;}
.hv-header-info {flex:1;min-width:0;overflow-wrap:anywhere;}
.hv-header-info h1 {font-size:22px;font-weight:800;margin:0;}
.hv-header-info p {margin:4px 0 0;font-size:12px;color:var(--hv-muted);}
.hv-back,.hv-header-icon {width:44px;height:44px;flex-shrink:0;display:grid;place-items:center;border-radius:15px;border:1px solid #fff;background:#f4f7fc;color:var(--hv-dark);box-shadow:var(--hv-shadow);text-decoration:none;}
.hv-container {max-width:920px;margin:auto;padding:24px 20px;}
.homework-card {padding:23px;border:1px solid #fff;border-radius:26px;background:linear-gradient(145deg,#fafcff,#edf2f8);box-shadow:var(--hv-shadow);}
.hv-title-row {display:flex;align-items:center;gap:15px;}
.hv-date {width:63px;min-height:73px;flex-shrink:0;border:1px solid #fff;border-top:5px solid var(--hv-accent);border-radius:13px;background:linear-gradient(145deg,#fff,var(--hv-tint));display:flex;flex-direction:column;align-items:center;justify-content:center;padding:8px 4px;box-shadow:4px 4px 10px #d4deed,-3px -3px 8px #fff;color:var(--hv-dark);}
.hv-date strong {font-size:26px;line-height:1.1;font-weight:800;}
.hv-date span {font-size:10px;font-weight:700;text-transform:uppercase;}
.hv-date small {font-size:9px;color:var(--hv-muted);}
.hv-title-info {flex:1;min-width:0;}
.hv-title-info h2 {font-size:clamp(19px,4.5vw,28px);font-weight:800;line-height:1.4;margin:0;overflow-wrap:anywhere;}
.hv-subject {font-size:12px;color:var(--hv-dark);margin-top:6px;overflow-wrap:anywhere;}
.hv-due {display:flex;align-items:center;gap:8px;color:#866a35;font-size:12px;margin:18px 0 0;}
.hv-due i {display:grid;place-items:center;width:32px;height:32px;border-radius:10px;background:#f4ebd9;}
.homework-description {position:relative;margin:20px 0;padding:18px 16px 20px 30px;border:1px solid #e5ddcc;border-radius:14px;background:linear-gradient(90deg,#f0eadb,#fffdf5 12%,#fcfaf2);box-shadow:inset 3px 0 8px #67532c0b,0 4px 10px #34445d09;overflow:hidden;}
.homework-description:before {content:"";position:absolute;left:19px;top:0;bottom:0;width:1px;background:#d99ba2;pointer-events:none;}
.hv-brand {text-align:center;padding:3px 0 13px;}
.hv-brand strong {display:block;font:bold italic 21px Georgia,serif;color:#34445d;}
.hv-brand small {display:block;font-size:8px;font-weight:700;letter-spacing:2px;color:#8b7447;margin-top:5px;}
.hv-brand:after {content:"";display:block;width:90px;height:1px;margin:12px auto 0;background:linear-gradient(90deg,transparent,#b69c65,transparent);}
.hv-description-text {font-size:15px;line-height:30px;white-space:pre-wrap;overflow-wrap:anywhere;color:#354965;background:repeating-linear-gradient(180deg,transparent 0,transparent 29px,#c6d5e88c 29px,#c6d5e88c 30px);min-height:60px;}
.hv-description-text.is-empty {font-size:13px;color:var(--hv-muted);}
.hv-paper-footer {font:700 9px Georgia,serif;color:#8b7447;text-align:center;letter-spacing:3px;padding-top:16px;}
.hv-attachment {display:flex;align-items:center;gap:13px;padding:13px;margin-bottom:13px;border-radius:16px;background:#e9eef6;border:1px solid #fff;box-shadow:var(--hv-inset);}
.hv-attachment svg {width:47px;height:58px;flex-shrink:0;filter:drop-shadow(2px 3px 3px #2c405322);}
.hv-attachment-info {flex:1;min-width:0;}
.hv-attachment-info strong {display:block;font-size:14px;}
.hv-attachment-info span {display:block;font-size:12px;color:var(--hv-muted);overflow-wrap:anywhere;margin-top:4px;}
.hv-download,.download-cancel {position:relative;width:100%;min-height:46px;border-radius:14px;border:1px solid #fff;padding:12px 15px;font-size:14px;font-weight:750;cursor:pointer;overflow:hidden;transition:transform .18s,filter .18s;touch-action:manipulation;}
.hv-download {color:#fff;background:linear-gradient(135deg,var(--hv-accent),var(--hv-dark));box-shadow:0 6px 15px #293f682f,inset 0 1px 0 #ffffff55;}
.hv-download i,.download-cancel i {margin-right:6px;}
.hv-download:active,.download-cancel:active,.hv-back:active {transform:scale(.97);}
.hv-no-pdf {font-size:12px;color:var(--hv-muted);display:flex;align-items:center;gap:8px;}
.download-overlay {position:fixed;inset:0;z-index:99999;display:none;align-items:center;justify-content:center;padding:16px;background:rgba(175,190,211,.55);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);}
.download-overlay.active {display:flex;animation:hvFade .2s ease both;}
.download-glass {width:100%;max-width:385px;max-height:92vh;max-height:92dvh;overflow-y:auto;padding:25px 22px 20px;border-radius:28px;border:1px solid #fff;background:linear-gradient(145deg,#fafcff,#e8eef7);box-shadow:15px 20px 45px #52678344,-7px -7px 20px #ffffff88;color:var(--hv-text);text-align:center;}
.download-overlay.active .download-glass {animation:hvDialog .26s cubic-bezier(.2,.75,.25,1) both;}
.download-already-overlay {z-index:100001;}
.download-progress-track {position:relative;width:132px;height:132px;margin:0 auto 18px;display:grid;place-items:center;}
.download-progress-track svg {position:absolute;inset:0;width:100%;height:100%;transform:rotate(-90deg);}
.download-ring-track,.download-ring-value {fill:none;stroke-width:7;}
.download-ring-track {stroke:#dbe3ef;}
.download-ring-value {stroke:var(--hv-accent);stroke-linecap:round;stroke-dasharray:0 100;transition:stroke-dasharray .18s linear;}
.download-progress-fill {position:absolute;width:0;height:0;visibility:hidden;}
.download-ring-center {width:103px;height:103px;border-radius:50%;background:linear-gradient(145deg,#fff,#e7edf6);box-shadow:4px 4px 10px #ccd7e6,-4px -4px 10px #fff;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;border:1px solid white;}
.download-icon {color:var(--hv-dark);font-size:25px;}
.download-percent {font-size:25px;font-weight:800;color:var(--hv-dark);line-height:1.1;}
.download-overlay.indeterminate .download-ring-value {stroke-dasharray:28 100!important;}
.download-overlay.indeterminate .download-progress-track svg {animation:hvSpin 1.4s linear infinite;}
.download-overlay:not(.active) .download-progress-track svg {animation-play-state:paused;}
.download-glass h4 {font-size:20px;font-weight:800;margin:0 0 8px;}
.download-file-name {overflow-wrap:anywhere;color:var(--hv-muted);font-size:13px;margin:0 0 10px;}
.download-status {display:block;color:var(--hv-dark);font-size:12px;overflow-wrap:anywhere;}
.download-stats {display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:11px;margin-top:17px;text-align:left;}
.download-stat {min-width:0;padding:12px;border:1px solid #fff;border-radius:14px;background:#e9eef6;box-shadow:var(--hv-inset);}
.download-stat small {display:block;color:var(--hv-muted);font-size:10px;margin-bottom:6px;}
.download-stat strong {display:block;font-size:12px;color:var(--hv-text);overflow-wrap:anywhere;}
.download-cancel {margin-top:19px;color:var(--hv-dark);background:linear-gradient(145deg,#f9fbff,#e2eaf6);box-shadow:4px 4px 10px #d3ddeb,-4px -4px 10px #fff;}
.download-cancel:disabled {opacity:.5;cursor:not-allowed;}
.download-note {margin:12px 0 0;font-size:11px;color:var(--hv-muted);}
.download-button-processing {opacity:.9;}
.download-button-processing .fa-spinner {animation:hvIconSpin 1s linear infinite;}
@keyframes hvIconSpin {to{transform:rotate(360deg);}}
.download-already-overlay .download-icon {width:68px;height:68px;margin:0 auto 17px;display:grid;place-items:center;border-radius:22px;background:#e6edf8;box-shadow:var(--hv-inset);font-size:29px;}
.download-already-copy {font-size:13px;line-height:1.7;color:var(--hv-text);margin:0;}
.download-already-tip {padding:12px;margin-top:14px;background:#e9eef7;border:1px solid #fff;border-radius:13px;color:var(--hv-dark);font-size:12px;line-height:1.65;}
@keyframes hvSpin {to{transform:rotate(270deg);}}
@keyframes hvFade {from{opacity:0;}to{opacity:1;}}
@keyframes hvDialog {from{opacity:0;transform:translateY(9px) scale(.96);}to{opacity:1;transform:translateY(0) scale(1);}}
@media(max-width:650px){.hv-header-inner{padding:12px 14px;gap:11px;}.hv-header-info h1{font-size:19px;}.hv-container{padding:18px 12px;}.homework-card{padding:15px;border-radius:22px;}.hv-date{width:53px;min-height:66px;}.hv-date strong{font-size:23px;}.homework-description{padding:15px 10px 17px 24px;}.homework-description:before{left:14px;}.hv-description-text{font-size:14px;}.download-glass{padding:21px 17px 18px;}.download-progress-track{width:120px;height:120px;}.download-ring-center{width:93px;height:93px;}}
#pjmcHomeworkView a:focus-visible,#pjmcHomeworkView button:focus-visible,.download-cancel:focus-visible {outline:2px solid var(--hv-accent);outline-offset:3px;}
@media(prefers-reduced-motion:reduce){#pjmcHomeworkView *,.download-overlay,.download-overlay *{animation:none!important;transition:none!important;}}
</style>
</head>
<body>
<main id="pjmcHomeworkView">
<header class="hv-header">
    <div class="hv-header-inner">
        <a href="<?= htmlspecialchars($backUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" class="hv-back" id="hvBack" aria-label="Back"><i class="fa-solid fa-arrow-left"></i></a>
        <div class="hv-header-info"><h1>Homework</h1><p><?= $subject ?></p></div>
        <div class="hv-header-icon" aria-hidden="true"><i class="fa-solid fa-book-open"></i></div>
    </div>
</header>
<div class="hv-container">
    <article class="homework-card">
        <div class="hv-title-row">
            <?php if ($createdTs !== false): ?>
                <time class="hv-date" datetime="<?= date('Y-m-d',$createdTs) ?>"><strong><?= date('d',$createdTs) ?></strong><span><?= date('M',$createdTs) ?></span><small><?= date('Y',$createdTs) ?></small></time>
            <?php else: ?>
                <div class="hv-date" aria-hidden="true"><i class="fa-solid fa-book-open"></i></div>
            <?php endif; ?>
            <div class="hv-title-info"><h2><?= $title ?></h2></div>
        </div>
        <?php if ($dueDate !== ''): ?>
            <div class="hv-due"><i class="fa-regular fa-calendar"></i><span>Last Date: <strong><?= htmlspecialchars($dueDate, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong></span></div>
        <?php endif; ?>
        <section class="homework-description" aria-label="Homework description">
            <div class="hv-brand" translate="no"><strong>Pawan Jha</strong><small>MATHEMATICS Classes</small></div>
            <?php if ($description !== ''): ?>
                <div class="hv-description-text"><?= htmlspecialchars($description, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></div>
            <?php else: ?>
                <div class="hv-description-text is-empty">No Description Available.</div>
            <?php endif; ?>
            <div class="hv-paper-footer" translate="no">PJMC</div>
        </section>
        <?php if ($hasPdf): ?>
            <div class="hv-attachment">
                <svg viewBox="0 0 60 74" aria-hidden="true"><path d="M8 3 H38 L53 18 V66 Q53 71 48 71 H8 Q4 71 4 66 V8 Q4 3 8 3Z" fill="#fff" stroke="#c4cfdf"/><path d="M38 3 V18 H53" fill="#cbd5e3"/><path d="M13 25 H38 M13 32 H43 M13 39 H34" stroke="#b1bfd2" stroke-width="2" stroke-linecap="round"/><rect x="8" y="45" width="48" height="20" rx="4" fill="#d44955"/><text x="32" y="59" font-size="12" font-weight="bold" text-anchor="middle" fill="#fff">PDF</text></svg>
                <div class="hv-attachment-info"><strong>Homework PDF</strong><span><?= htmlspecialchars($pdfFile, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></div>
            </div>
            <button type="button" id="downloadPdfBtn" class="hv-download" data-download-url="<?= htmlspecialchars($downloadUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-file-name="<?= htmlspecialchars($pdfFile, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-lock-key="student-<?= (int)$studentId ?>-homework-<?= (int)$homework['id'] ?>" aria-busy="false"><i class="fa-solid fa-download"></i> Download PDF</button>
        <?php else: ?>
            <div class="hv-no-pdf"><i class="fa-regular fa-file-lines"></i> No PDF is available for this homework.</div>
        <?php endif; ?>
    </article>
</div>
</main>
<div class="download-overlay" id="downloadOverlay" role="dialog" aria-modal="true" aria-labelledby="downloadTitle" aria-hidden="true">
    <div class="download-glass">
        <div class="download-progress-track" id="downloadProgressTrack" role="progressbar" aria-label="PDF download progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
            <svg viewBox="0 0 120 120" aria-hidden="true"><circle class="download-ring-track" cx="60" cy="60" r="54"/><circle class="download-ring-value" id="downloadRing" cx="60" cy="60" r="54" pathLength="100"/></svg>
            <div class="download-ring-center"><div class="download-icon" id="downloadIcon"><i class="fa-solid fa-cloud-arrow-down"></i></div><strong class="download-percent" id="downloadPercent">0%</strong></div>
            <div class="download-progress-fill" id="downloadProgressFill" aria-hidden="true"></div>
        </div>
        <h4 id="downloadTitle">Downloading PDF</h4>
        <p class="download-file-name" id="downloadFileName">Preparing your file...</p>
        <span class="download-status" id="downloadStatus" aria-live="polite">Connecting...</span>
        <div class="download-stats">
            <div class="download-stat"><small><i class="fa-solid fa-file-arrow-down"></i> Downloaded</small><strong id="downloadSize">0 B / --</strong></div>
            <div class="download-stat"><small><i class="fa-solid fa-gauge-high"></i> Internet Speed</small><strong id="downloadSpeed">0 KB/s</strong></div>
            <div class="download-stat"><small><i class="fa-regular fa-clock"></i> Time Remaining</small><strong id="downloadEta">Calculating...</strong></div>
            <div class="download-stat"><small><i class="fa-solid fa-file-pdf"></i> File Type</small><strong>PDF Document</strong></div>
        </div>
        <button type="button" class="download-cancel" id="downloadCancel"><i class="fa-solid fa-xmark"></i> Cancel Download</button>
        <p class="download-note">Please keep this page open until your download is ready.</p>
    </div>
</div>
<div class="download-overlay download-already-overlay" id="downloadAlreadyOverlay" role="alertdialog" aria-modal="true" aria-labelledby="downloadAlreadyTitle" aria-hidden="true">
    <div class="download-glass">
        <div class="download-icon"><i class="fa-solid fa-circle-info"></i></div>
        <h4 id="downloadAlreadyTitle">PDF Already In Progress</h4>
        <p class="download-already-copy">यह PDF पहले से प्रोसेस में है। दोबारा डाउनलोड शुरू करने से पहले उसकी स्थिति देखें।</p>
        <div class="download-already-tip"><i class="fa-solid fa-circle-down"></i> ऊपर नीले गोले से Downloaded PDFs खोलकर डाउनलोड की स्थिति देखें। जरूरत पड़ने पर 5 मिनट बाद दोबारा प्रयास करें।</div>
        <button type="button" class="download-cancel" id="downloadAlreadyClose"><i class="fa-solid fa-check"></i> ठीक है</button>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.getElementById('hvBack').addEventListener('click',function(e){
    if(e.ctrlKey||e.metaKey||e.shiftKey||e.altKey||e.button!==0)return;
    try {const previous=new URL(document.referrer);if(previous.origin===location.origin && previous.pathname===new URL(this.href).pathname && previous.searchParams.get('subject')===new URL(this.href).searchParams.get('subject')){e.preventDefault();history.back();}}catch(error){}
});
</script>
<script>
(() => {
    'use strict';
    const button = document.getElementById('downloadPdfBtn');
    const overlay = document.getElementById('downloadOverlay');
    if (!button || !overlay) {
        return;
    }
    const $ = id => document.getElementById(id);
    let controller = null;
    let running = false;
    let completed = false;
    let objectUrl = null;
    let nativePollTimer = null;
    let nativeLastBytes = null;
    let nativeLastSampleAt = 0;
    let nativeSpeed = 0;
    const downloadLockStorageKey = 'pjmc:homework-download-lock:' +
        (button.dataset.lockKey || button.dataset.downloadUrl || 'homework');
    const DOWNLOAD_LOCK_TTL_MS = 5 * 60 * 1000; // fallback expiry if the app closes before status can be read
    const originalDownloadButtonHtml = button.innerHTML;
    const alreadyOverlay = document.getElementById('downloadAlreadyOverlay');
    const alreadyCloseButton = document.getElementById('downloadAlreadyClose');
    let inMemoryLockExpiresAt = 0;
    let lastLockRefreshAt = 0;
    let nativeReuseChecking = false;
    function readDownloadLock() {
        let stored = null;
        try {
            const raw = window.localStorage.getItem(downloadLockStorageKey);
            if (raw) stored = JSON.parse(raw);
        } catch (e) {
        }
        if (stored && Number(stored.expiresAt) > Date.now()) {
            inMemoryLockExpiresAt = Number(stored.expiresAt);
            return stored;
        }
        if (stored) {
            try { window.localStorage.removeItem(downloadLockStorageKey); } catch (e) {}
        }
        if (inMemoryLockExpiresAt > Date.now()) {
            return { expiresAt: inMemoryLockExpiresAt, status: 'in-progress' };
        }
        inMemoryLockExpiresAt = 0;
        return null;
    }
    function writeDownloadLock(status) {
        const lock = {
            status: String(status || 'in-progress'),
            startedAt: Date.now(),
            expiresAt: Date.now() + DOWNLOAD_LOCK_TTL_MS
        };
        inMemoryLockExpiresAt = lock.expiresAt;
        lastLockRefreshAt = Date.now();
        try { window.localStorage.setItem(downloadLockStorageKey, JSON.stringify(lock)); } catch (e) {}
    }
    function refreshDownloadLock(status) {
        if (Date.now() - lastLockRefreshAt >= 15000) {
            writeDownloadLock(status || 'in-progress');
        }
    }
    function restoreDownloadButton() {
        button.classList.remove('download-button-processing');
        button.setAttribute('aria-busy', 'false');
        button.innerHTML = originalDownloadButtonHtml;
    }
    function markDownloadButtonProcessing() {
        button.classList.add('download-button-processing');
        button.setAttribute('aria-busy', 'true');
        button.innerHTML = '<i class="fa-solid fa-spinner"></i> PDF Processing…';
    }
    function releaseDownloadLock() {
        inMemoryLockExpiresAt = 0;
        lastLockRefreshAt = 0;
        try { window.localStorage.removeItem(downloadLockStorageKey); } catch (e) {}
        restoreDownloadButton();
    }
    function closeAlreadyProcessingPopup() {
        if (!alreadyOverlay) return;
        alreadyOverlay.classList.remove('active');
        alreadyOverlay.setAttribute('aria-hidden', 'true');
    }
    function showAlreadyProcessingPopup() {
        if (!alreadyOverlay) {
            window.alert('यह PDF पहले से प्रोसेस में है। ऊपर नीले Download आइकन को खोलकर Download PDF की स्थिति देखें।');
            return;
        }
        alreadyOverlay.classList.add('active');
        alreadyOverlay.setAttribute('aria-hidden', 'false');
        if (alreadyCloseButton) alreadyCloseButton.focus();
    }
    if (alreadyCloseButton) {
        alreadyCloseButton.addEventListener('click', closeAlreadyProcessingPopup);
    }
    if (alreadyOverlay) {
        alreadyOverlay.addEventListener('click', function(event) {
            if (event.target === alreadyOverlay) closeAlreadyProcessingPopup();
        });
    }
    function formatBytes(bytes) {
        if (!Number.isFinite(bytes) || bytes < 0) {
            return '--';
        }
        if (bytes < 1024) {
            return bytes + ' B';
        }
        const units = ['KB', 'MB', 'GB', 'TB'];
        let value = bytes / 1024;
        let index = 0;
        while (value >= 1024 && index < units.length - 1) {
            value /= 1024;
            index++;
        }
        return value.toFixed(2) + ' ' + units[index];
    }
    function formatTime(seconds) {
        if (!Number.isFinite(seconds) || seconds < 0) {
            return 'Calculating...';
        }
        seconds = Math.ceil(seconds);
        if (seconds < 60) {
            return seconds + ' sec';
        }
        const minutes = Math.floor(seconds / 60);
        const remaining = seconds % 60;
        if (minutes < 60) {
            return minutes + 'm ' + remaining + 's';
        }
        const hours = Math.floor(minutes / 60);
        return hours + 'h ' +
            (minutes % 60) + 'm';
    }
    function stopNativeProgressPolling() {
        if (nativePollTimer !== null) {
            window.clearInterval(nativePollTimer);
            nativePollTimer = null;
        }
    }
    function startNativeProgressPolling() {
        stopNativeProgressPolling();
        nativeLastBytes = null;
        nativeLastSampleAt = Date.now();
        nativeSpeed = 0;
        const poll = () => {
            if (!window.AndroidBridge ||
                typeof window.AndroidBridge.getHomeworkDownloadProgress !== 'function') {
                $('downloadStatus').textContent = 'App update required for live details';
                $('downloadSize').textContent = 'Waiting for app…';
                $('downloadSpeed').textContent = 'Not available';
                $('downloadEta').textContent = 'Not available';
                return;
            }
            let p;
            try {
                p = JSON.parse(window.AndroidBridge.getHomeworkDownloadProgress());
            } catch (e) {
                $('downloadStatus').textContent = 'Reading download status…';
                return;
            }
            if (!p || !p.available) {
                $('downloadStatus').textContent = 'Connecting to Android…';
                $('downloadSize').textContent = '0 B / --';
                $('downloadSpeed').textContent = nativeSpeed > 0 ? formatBytes(nativeSpeed) + '/s' : 'Calculating…';
                $('downloadEta').textContent = 'Waiting for download';
                $('downloadPercent').textContent = '…';
                overlay.classList.add('indeterminate');
                $('downloadProgressTrack').removeAttribute('aria-valuenow');
                return;
            }
            const downloaded = Math.max(0, Number(p.downloaded) || 0);
            const total = Math.max(0, Number(p.total) || 0);
            const now = Date.now();
            const elapsed = Math.max(0.001, (now - nativeLastSampleAt) / 1000);
            if (nativeLastBytes !== null && downloaded >= nativeLastBytes) {
                const instantSpeed = (downloaded - nativeLastBytes) / elapsed;
                nativeSpeed = nativeSpeed === 0
                    ? instantSpeed
                    : (nativeSpeed * 0.55) + (instantSpeed * 0.45);
            }
            nativeLastBytes = downloaded;
            nativeLastSampleAt = now;
            $('downloadSize').textContent = formatBytes(downloaded) + ' / ' +
                (total > 0 ? formatBytes(total) : 'Size unknown');
            $('downloadSpeed').textContent = nativeSpeed > 0
                ? formatBytes(nativeSpeed) + '/s'
                : (p.status === 'running' ? 'Measuring…' : 'Waiting…');
            if (total > 0) {
                const percent = p.status === 'successful'
                    ? 100
                    : Math.max(0, Math.min(99, Math.floor((downloaded / total) * 100)));
                overlay.classList.remove('indeterminate');
                setProgress(percent);
                $('downloadPercent').textContent = percent + '%';
                $('downloadEta').textContent = p.status === 'successful'
                    ? 'Completed'
                    : (nativeSpeed > 0 && total > downloaded
                        ? formatTime((total - downloaded) / nativeSpeed)
                        : (total <= downloaded ? 'Finishing…' : 'Calculating…'));
            } else {
                overlay.classList.add('indeterminate');
                $('downloadProgressTrack').removeAttribute('aria-valuenow');
                $('downloadPercent').textContent = '…';
                $('downloadEta').textContent = 'Calculating…';
            }
            if (p.status === 'pending' || p.status === 'running' || p.status === 'paused') {
                refreshDownloadLock('native-' + p.status);
            }
            switch (p.status) {
                case 'pending':
                    $('downloadStatus').textContent = 'Queued…';
                    $('downloadTitle').textContent = 'Preparing Download';
                    break;
                case 'running':
                    $('downloadStatus').textContent = 'Downloading securely…';
                    $('downloadTitle').textContent = 'Downloading PDF';
                    break;
                case 'paused':
                    $('downloadStatus').textContent = 'Download paused';
                    $('downloadTitle').textContent = 'Download Paused';
                    break;
                case 'successful':
                    stopNativeProgressPolling();
                    releaseDownloadLock();
                    overlay.classList.remove('indeterminate');
                    setProgress(100);
                    $('downloadPercent').textContent = '100%';
                    $('downloadEta').textContent = 'Completed';
                    $('downloadSpeed').textContent = '—';
                    $('downloadStatus').textContent = '100% Complete';
                    $('downloadTitle').textContent = 'Download Complete!';
                    $('downloadIcon').innerHTML = '<i class="fa-solid fa-circle-check"></i>';
                    $('downloadCancel').innerHTML = '<i class="fa-solid fa-check"></i> Close';
                    break;
                case 'failed':
                    stopNativeProgressPolling();
                    releaseDownloadLock();
                    overlay.classList.remove('indeterminate');
                    $('downloadTitle').textContent = 'Download Failed';
                    $('downloadStatus').textContent = 'Please retry';
                    $('downloadIcon').innerHTML = '<i class="fa-solid fa-triangle-exclamation"></i>';
                    $('downloadEta').textContent = '—';
                    $('downloadSpeed').textContent = '—';
                    $('downloadFileName').textContent = (p.reason && Number(p.reason) !== 0)
                        ? ("Download failed (Android error " + p.reason + ") — " + $('downloadFileName').textContent)
                        : $('downloadFileName').textContent;
                    $('downloadCancel').innerHTML = 'Close';
                    button.disabled = false;
                    break;
                default:
                    $('downloadStatus').textContent = 'Checking download…';
            }
        };
        nativePollTimer = window.setInterval(poll, 700);
        poll();
    }
    function setProgress(percent) {
        percent = Math.max(0, Math.min(100, percent));
        $('downloadProgressFill').style.width = percent + '%';
        $('downloadRing').style.strokeDasharray = percent + ' 100';
        overlay.classList.remove('indeterminate');
        $('downloadPercent').textContent = percent + '%';
        $('downloadProgressTrack').setAttribute(
            'aria-valuenow',
            String(percent)
        );
    }
    function openPopup() {
        overlay.classList.add('active');
        overlay.setAttribute('aria-hidden', 'false');
    }
    function closePopup() {
        overlay.classList.remove('active');
        overlay.classList.remove('native-download-mode');
        overlay.classList.remove('indeterminate');
        stopNativeProgressPolling();
        overlay.setAttribute('aria-hidden', 'true');
    }
    function resetPopup() {
        stopNativeProgressPolling();
        overlay.classList.remove('native-download-mode');
        overlay.classList.remove('indeterminate');
        nativeLastBytes = null;
        nativeLastSampleAt = 0;
        nativeSpeed = 0;
        completed = false;
        setProgress(0);
        $('downloadSize').textContent = '0 B / --';
        $('downloadSpeed').textContent = '0 KB/s';
        $('downloadEta').textContent = 'Calculating...';
        $('downloadStatus').textContent = 'Connecting...';
        $('downloadTitle').textContent = 'Downloading PDF';
        $('downloadIcon').innerHTML =
            '<i class="fa-solid fa-cloud-arrow-down"></i>';
        $('downloadCancel').innerHTML =
            '<i class="fa-solid fa-xmark"></i> Cancel Download';
        $('downloadCancel').disabled = false;
    }
    function showError(message) {
        overlay.classList.remove('indeterminate');
        $('downloadTitle').textContent = 'Download Failed';
        $('downloadStatus').textContent = 'Please retry';
        $('downloadIcon').innerHTML =
            '<i class="fa-solid fa-triangle-exclamation"></i>';
        $('downloadEta').textContent = '--';
        $('downloadFileName').textContent = message;
        $('downloadCancel').innerHTML = 'Close';
        console.error('PJMC PDF Download:', message);
    }
    $('downloadCancel').addEventListener('click', () => {
        if (controller && running) {
            controller.abort();
            return;
        }
        closePopup();
    });
    const startupLock = readDownloadLock();
    if (startupLock) {
        markDownloadButtonProcessing();
        if (window.AndroidBridge && typeof window.AndroidBridge.getHomeworkDownloadProgress === 'function') {
            startNativeProgressPolling();
        }
    }
    // Only a verified, completed local PDF can bypass the normal download.
    // MainActivity's origin-bound WebMessagePort fetches fresh server metadata
    // and checks SHA-256 in the background; no filename-only opening here.
    function readNativeDownloadState() {
        try {
            const bridge = window.AndroidBridge;
            if (bridge && typeof bridge.getHomeworkDownloadProgress === 'function') {
                const progress = JSON.parse(bridge.getHomeworkDownloadProgress());
                if (progress && progress.available === true) return progress;
            }
        } catch (_) {}
        return null;
    }
    function isNativeDownloadActive(progress) {
        return !!progress && ['pending', 'running', 'paused'].includes(progress.status);
    }
    function isNativeDownloadFinished(progress) {
        return !!progress && ['successful', 'failed'].includes(progress.status);
    }
    function showActiveDownloadNotice() {
        markDownloadButtonProcessing();
        showAlreadyProcessingPopup();
        if (window.AndroidBridge && nativePollTimer === null &&
            typeof window.AndroidBridge.getHomeworkDownloadProgress === 'function') {
            startNativeProgressPolling();
        }
    }
    async function findSmartReuseBridge() {
        // The native port is installed after the page is ready. Older app
        // versions may not provide it; their original download still works.
        for (let attempt = 0; attempt < 11; attempt++) {
            const api = window.PJMCSmartPdfReuse;
            if (api && typeof api.checkAndOpen === 'function') return api;
            if (attempt < 10) await new Promise(resolve => setTimeout(resolve, 100));
        }
        return null;
    }
    function showReuseBlocked() {
        resetPopup();
        openPopup();
        showError('Unable to verify this PDF. Please try again.');
        $('downloadSpeed').textContent = '—';
        $('downloadSize').textContent = '—';
        $('downloadPercent').textContent = '—';
        $('downloadProgressTrack').removeAttribute('aria-valuenow');
    }
    button.addEventListener('click', async () => {
        // A local file lookup must not be started twice by rapid taps.
        if (nativeReuseChecking) return;
        if (running) {
            showActiveDownloadNotice();
            return;
        }
        if (window.AndroidBridge) {
            const before = readNativeDownloadState();
            if (isNativeDownloadActive(before)) {
                refreshDownloadLock('native-' + before.status);
                showActiveDownloadNotice();
                return;
            }
            if (isNativeDownloadFinished(before) && readDownloadLock()) {
                stopNativeProgressPolling();
                releaseDownloadLock();
            }
            // Do not acquire a download lock or open a download popup until
            // native reuse is resolved. An old, unconfirmed lock may still
            // allow a verified local PDF to open, but never a duplicate queue.
            nativeReuseChecking = true;
            button.setAttribute('aria-busy', 'true');
            button.classList.add('download-button-processing');
            button.innerHTML = '<i class="fa-solid fa-spinner"></i> Checking PDF…';
            let status = 'unavailable';
            try {
                const api = await findSmartReuseBridge();
                if (api) {
                    const result = await api.checkAndOpen();
                    status = result && typeof result.status === 'string'
                        ? result.status : 'blocked';
                }
            } catch (_) {
                // Unknown outcome: never enqueue while the viewer might open.
                status = 'blocked';
            } finally {
                nativeReuseChecking = false;
                restoreDownloadButton();
            }
            if (status === 'opened') {
                releaseDownloadLock();
                closeAlreadyProcessingPopup();
                closePopup();
                return;
            }
            if (status === 'busy') return;
            if (status !== 'miss' && status !== 'unavailable') {
                showReuseBlocked();
                return;
            }
            // Recheck native state and the persistent lock after the lookup.
            const after = readNativeDownloadState();
            if (isNativeDownloadActive(after)) {
                refreshDownloadLock('native-' + after.status);
                showActiveDownloadNotice();
                return;
            }
            if (isNativeDownloadFinished(after) && readDownloadLock()) {
                stopNativeProgressPolling();
                releaseDownloadLock();
            }
        }
        if (readDownloadLock()) {
            showActiveDownloadNotice();
            return;
        }
        writeDownloadLock('starting');
        markDownloadButtonProcessing();
        if (window.AndroidBridge) {
            const nativeDownloadUrl = button.dataset.downloadUrl;
            const nativeFileName = button.dataset.fileName || 'homework.pdf';
            if (!nativeDownloadUrl) {
                releaseDownloadLock();
                return;
            }
            resetPopup();
            openPopup();
            overlay.classList.add('native-download-mode', 'indeterminate');
            $('downloadProgressTrack').removeAttribute('aria-valuenow');
            $('downloadFileName').textContent = nativeFileName;
            $('downloadTitle').textContent = 'Preparing Secure Download';
            $('downloadPercent').textContent = '…';
            $('downloadSize').textContent = '0 B / --';
            $('downloadSpeed').textContent = 'Calculating…';
            $('downloadEta').textContent = 'Waiting for download';
            $('downloadStatus').textContent = 'Starting download…';
            $('downloadProgressFill').style.width = '42%';
            $('downloadCancel').innerHTML = '<i class="fa-solid fa-eye-slash"></i> Hide Progress';
            $('downloadCancel').disabled = false;
            try {
                if (typeof window.AndroidBridge.resetHomeworkDownloadProgress === 'function') {
                    window.AndroidBridge.resetHomeworkDownloadProgress();
                }
            } catch (e) {
            }
            startNativeProgressPolling();
            window.requestAnimationFrame(() => {
                window.requestAnimationFrame(() => {
                    window.setTimeout(() => {
                        $('downloadTitle').textContent = 'Downloading PDF';
                        $('downloadStatus').textContent = 'Waiting for Android…';
                        window.location.href = nativeDownloadUrl;
                    }, 850);
                });
            });
            return;
        }
        if (running) {
            return;
        }
        running = true;
        controller = new AbortController();
        resetPopup();
        openPopup();
        const fileName =
            button.dataset.fileName || 'homework.pdf';
        const downloadUrl =
            button.dataset.downloadUrl;
        $('downloadFileName').textContent = fileName;
        let received = 0;
        let total = 0;
        try {
            const response = await fetch(downloadUrl, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                signal: controller.signal
            });
            if (!response.ok) {
                if (response.status === 403) {
                    throw new Error(
                        'Access denied. Please check your student account.'
                    );
                }
                if (response.status === 404) {
                    throw new Error(
                        'PDF file was not found on the server.'
                    );
                }
                if (response.status === 401) {
                    throw new Error(
                        'Your session may have expired. Please log in again.'
                    );
                }
                throw new Error(
                    'Server error: HTTP ' + response.status
                );
            }
            const contentType =
                response.headers.get('Content-Type') || '';
            if (
                !contentType.toLowerCase().includes('application/pdf')
            ) {
                throw new Error(
                    'The server did not return a PDF. Please log in again if your session expired.'
                );
            }
            if (!response.body) {
                throw new Error(
                    'Streaming is not supported by this browser.'
                );
            }
            total = Number(
                response.headers.get('Content-Length')
            ) || 0;
            const reader = response.body.getReader();
            const chunks = [];
            let lastBytes = 0;
            let lastTime = performance.now();
            let speed = 0;
            $('downloadStatus').textContent = 'Downloading...';
            while (true) {
                const result = await reader.read();
                if (result.done) {
                    break;
                }
                chunks.push(result.value);
                received += result.value.byteLength;
                const now = performance.now();
                const elapsed = (now - lastTime) / 1000;
                if (elapsed >= 0.25) {
                    const instantSpeed =
                        (received - lastBytes) / elapsed;
                    speed = speed === 0
                        ? instantSpeed
                        : speed * 0.65 +
                          instantSpeed * 0.35;
                    lastBytes = received;
                    lastTime = now;
                }
                if (total > 0) {
                    const percent = Math.min(
                        99,
                        Math.floor((received / total) * 100)
                    );
                    setProgress(percent);
                } else {
                    $('downloadPercent').textContent = '...';
                    overlay.classList.add('indeterminate');
                    $('downloadProgressTrack').removeAttribute('aria-valuenow');
                }
                $('downloadSize').textContent =
                    formatBytes(received) + ' / ' +
                    (total > 0
                        ? formatBytes(total)
                        : 'Unknown');
                $('downloadSpeed').textContent =
                    formatBytes(speed) + '/s';
                if (total > 0 && speed > 0) {
                    const remainingBytes =
                        Math.max(0, total - received);
                    $('downloadEta').textContent =
                        formatTime(remainingBytes / speed);
                } else {
                    $('downloadEta').textContent =
                        'Calculating...';
                }
            }
            const blob = new Blob(chunks, {
                type: 'application/pdf'
            });
            if (blob.size === 0) {
                throw new Error(
                    'The downloaded PDF is empty.'
                );
            }
            if (total > 0 && blob.size !== total) {
                throw new Error(
                    'The downloaded file is incomplete. Please try again.'
                );
            }
            setProgress(100);
            $('downloadSize').textContent =
                formatBytes(blob.size) + ' / ' +
                formatBytes(blob.size);
            $('downloadEta').textContent = 'Completed';
            $('downloadStatus').textContent =
                '100% Complete';
            $('downloadTitle').textContent =
                'Download Complete!';
            $('downloadIcon').innerHTML =
                '<i class="fa-solid fa-circle-check"></i>';
            completed = true;
            objectUrl = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = objectUrl;
            link.download = fileName;
            link.style.display = 'none';
            document.body.appendChild(link);
            link.click();
            link.remove();
            $('downloadCancel').innerHTML =
                '<i class="fa-solid fa-check"></i> Close';
            $('downloadStatus').textContent =
                'File ready';
            const urlToRevoke = objectUrl;
            objectUrl = null;
            setTimeout(() => {
                URL.revokeObjectURL(urlToRevoke);
            }, 60000);
        } catch (error) {
            if (error.name === 'AbortError') {
                overlay.classList.remove('indeterminate');
                $('downloadTitle').textContent =
                    'Download Cancelled';
                $('downloadStatus').textContent =
                    'Cancelled';
                $('downloadIcon').innerHTML =
                    '<i class="fa-solid fa-circle-xmark"></i>';
                $('downloadEta').textContent = '--';
                $('downloadCancel').innerHTML = 'Close';
            } else {
                showError(error.message);
            }
        } finally {
            running = false;
            controller = null;
            releaseDownloadLock();
        }
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && alreadyOverlay && alreadyOverlay.classList.contains('active')) {
            closeAlreadyProcessingPopup();
            return;
        }
        if (
            event.key === 'Escape' &&
            overlay.classList.contains('active') &&
            !running
        ) {
            closePopup();
        }
    });
})();
</script>
<?php require_once __DIR__ . '/../bottom_nav.php'; ?>
</body>
</html>
