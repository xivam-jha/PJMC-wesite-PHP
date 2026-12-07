<?php
error_reporting(E_ALL);
ini_set('display_errors','1');

if(session_status()===PHP_SESSION_NONE){
    session_name('PJMC_STUDENT_SESSION');
    session_set_cookie_params([
        'lifetime'=>60*60*24*30,
        'path'=>'/',
        'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off',
        'httponly'=>true,
        'samesite'=>'Lax'
    ]);
    session_start();
}

if(empty($_SESSION['student_id'])){
    header('Location: login.php');
    exit;
}

require_once '../config.php';
date_default_timezone_set('Asia/Kolkata');

$studentId=(int)$_SESSION['student_id'];

$stmt=$conn->prepare("SELECT id,student_name,class,section,photo FROM students WHERE id=? LIMIT 1");
$stmt->execute([$studentId]);
$student=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$student){
    session_unset();
    session_destroy();
    header('Location: login.php');
    exit;
}

if(empty($_SESSION['student_art_csrf'])){
    $_SESSION['student_art_csrf']=bin2hex(random_bytes(24));
}

$csrf=$_SESSION['student_art_csrf'];

$myStmt=$conn->prepare("SELECT id,title,image_name,approval_status,submitted_at,rejected_reason FROM website_student_art WHERE student_id=? AND submitted_by_student=1 ORDER BY id DESC LIMIT 20");
$myStmt->execute([$studentId]);
$myArts=$myStmt->fetchAll(PDO::FETCH_ASSOC);

function h($v){ return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }
?>
<!doctype html>
<html lang="hi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>अपना Art जोड़ें - PJMC</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
<style>
body{margin:0;background:#f4f7fb;color:#172033;font-family:Arial,sans-serif}
.wrap{width:min(900px,calc(100% - 24px));margin:18px auto 60px}
.top{padding:22px;border-radius:24px;background:linear-gradient(135deg,#07132d,#1e3a8a);color:#fff;box-shadow:0 20px 55px rgba(8,21,47,.18)}
.back{display:inline-flex;gap:8px;align-items:center;color:#fff;text-decoration:none;font-size:12px;font-weight:800;padding:9px 13px;border:1px solid rgba(255,255,255,.15);border-radius:12px;background:rgba(255,255,255,.08)}
.title{margin:18px 0 5px;font-size:28px;font-weight:900}.sub{margin:0;color:#dbeafe;font-size:12px;line-height:1.6}
.cardx{margin-top:18px;padding:20px;border-radius:22px;background:#fff;border:1px solid #e2e8f0;box-shadow:0 10px 30px rgba(15,23,42,.06)}
label{font-size:11px;font-weight:900;color:#334155}.form-control{border-radius:12px;font-size:12px}.form-control:focus{border-color:#2563eb;box-shadow:0 0 0 .2rem rgba(37,99,235,.08)}textarea{min-height:95px;resize:vertical}
.submit{min-height:44px;border:0;border-radius:12px;padding:10px 18px;color:#fff;font-size:12px;font-weight:900;background:linear-gradient(135deg,#2563eb,#4338ca)}
.art-item{display:grid;grid-template-columns:86px minmax(0,1fr) auto;gap:12px;align-items:center;padding:10px;border:1px solid #e5e7eb;border-radius:15px;margin-top:10px}.thumb{width:86px;height:68px;object-fit:cover;border-radius:11px;background:#eef2f7}.name{font-size:12px;font-weight:900}.meta{font-size:10px;color:#64748b;margin-top:3px}.pill{display:inline-block;padding:6px 9px;border-radius:999px;font-size:8px;font-weight:900}.pending{background:#fef3c7;color:#92400e}.approved{background:#dcfce7;color:#166534}.rejected{background:#fee2e2;color:#991b1b}
@media(max-width:600px){.wrap{width:min(100%,calc(100% - 18px));margin-top:9px}.top{padding:18px;border-radius:20px}.title{font-size:23px}.cardx{padding:15px;border-radius:18px}.art-item{grid-template-columns:64px minmax(0,1fr);}.thumb{width:64px;height:54px}.art-item .pill{grid-column:1/-1;justify-self:start}}
</style>
</head>
<body>
<div class="wrap">
    <div class="top">
        <a class="back" href="website_art.php"><i class="fa-solid fa-arrow-left"></i> Student Art Gallery</a>
        <div class="title">अपना Art जोड़ें</div>
        <p class="sub">अपना artwork submit करें। Admin approval के बाद यह सभी students की Art Gallery में दिखाई देगा।</p>
    </div>

    <div class="cardx">
        <form action="submit_my_art.php" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?=h($csrf)?>">

            <div class="mb-3">
                <label class="form-label">Art Image *</label>
                <input type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif" required>
                <div class="form-text">JPG, PNG, WEBP या GIF • अधिकतम 10 MB</div>
            </div>

            <div class="mb-3">
                <label class="form-label">Art Title *</label>
                <input type="text" name="title" class="form-control" maxlength="150" required>
            </div>

            <div class="mb-3"><label class="form-label">About My Art</label><textarea name="about_art" class="form-control" maxlength="2000"></textarea></div>
            <div class="mb-3"><label class="form-label">My Inspiration</label><textarea name="inspiration" class="form-control" maxlength="2000"></textarea></div>
            <div class="mb-3"><label class="form-label">My Dream</label><textarea name="dream" class="form-control" maxlength="2000"></textarea></div>
            <div class="mb-3"><label class="form-label">A Little Note</label><textarea name="student_note" class="form-control" maxlength="2000"></textarea></div>

            <button type="submit" class="submit"><i class="fa-solid fa-paper-plane me-1"></i> Submit for Approval</button>
        </form>
    </div>

    <div class="cardx">
        <h5 class="mb-1" style="font-size:17px;font-weight:900">मेरे Submitted Arts</h5>
        <div class="text-muted" style="font-size:11px">Admin approval status यहाँ दिखाई देगा।</div>

        <?php if(!$myArts): ?>
            <div class="text-muted mt-3" style="font-size:12px">अभी आपने कोई art submit नहीं किया है।</div>
        <?php else: ?>
            <?php foreach($myArts as $art):
                $status=strtolower((string)($art['approval_status'] ?? 'pending'));
                $cls=$status==='approved'?'approved':($status==='rejected'?'rejected':'pending');
                $label=$status==='approved'?'Approved':($status==='rejected'?'Rejected':'Pending Approval');
            ?>
            <div class="art-item">
                <img class="thumb" src="../uploads/student-art/<?=h(basename((string)$art['image_name']))?>" alt="Art">
                <div>
                    <div class="name"><?=h($art['title'])?></div>
                    <div class="meta">Submitted: <?=h($art['submitted_at'] ?: '—')?></div>
                </div>
                <span class="pill <?=$cls?>"><?=$label?></span>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
