<?php
require_once __DIR__ . '/_bootstrap.php';

$students = $conn->query("
    SELECT id, student_name, class
    FROM students
    ORDER BY student_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$defaultFrom = (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d\TH:i');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Create New Offer Video</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<link rel="stylesheet" href="../assets/css/admin.css">
<style>
body{background:#f5f7fb}
.form-card{border:0;border-radius:22px;box-shadow:0 12px 35px rgba(15,23,42,.08)}
.section-title{font-weight:800;color:#0d6efd;margin:4px 0 14px}
.required{color:#dc3545}
.box{border:1px solid #e2e8f0;border-radius:16px;padding:16px;background:#fff}
.helper{font-size:12px;color:#64748b}
#studentListWrap{max-height:280px;overflow:auto}
.preview-box{border:1px dashed #94a3b8;border-radius:16px;padding:12px;background:#f8fafc}
.preview-box img,.preview-box video{width:100%;max-height:240px;object-fit:contain;border-radius:12px;background:#0f172a}
</style>
</head>
<body>
<?php include("../includes/sidebar.php"); ?>
<div class="main-content">
<?php include("../includes/topbar.php"); ?>

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
        <div>
            <h3 class="fw-bold mb-1">🎬 Create New Offer Video</h3>
            <div class="text-muted">Student Dashboard के लिए नया premium video offer बनाएँ।</div>
        </div>
        <a href="index.php" class="btn btn-outline-secondary rounded-pill">
            <i class="fa-solid fa-arrow-left me-1"></i> Back
        </a>
    </div>

    <form action="insert.php" method="post" enctype="multipart/form-data" id="offerForm">
        <input type="hidden" name="csrf_token" value="<?= e(videoOfferCsrf()) ?>">

        <div class="card form-card mb-4">
            <div class="card-body p-4">
                <h5 class="section-title"><i class="fa-solid fa-circle-info me-1"></i> Basic Information</h5>
                <div class="row g-3">
                    <div class="col-lg-6">
                        <label class="form-label fw-bold">Offer Title <span class="required">*</span></label>
                        <input type="text" name="title" class="form-control form-control-lg" maxlength="255" required
                               placeholder="Example: Class 10 Special Offer">
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label fw-bold">Display Order</label>
                        <input type="number" name="display_order" class="form-control form-control-lg"
                               min="0" max="9999" value="0">
                        <div class="helper mt-1">छोटा number = पहले priority.</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-bold">Description</label>
                        <textarea name="description" class="form-control" rows="4" maxlength="5000"
                                  placeholder="Short offer description..."></textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card form-card mb-4">
            <div class="card-body p-4">
                <h5 class="section-title"><i class="fa-solid fa-photo-film me-1"></i> Media</h5>
                <div class="row g-4">
                    <div class="col-lg-4">
                        <label class="form-label fw-bold">Poster Image <span class="required">*</span></label>
                        <input type="file" name="poster" id="poster" class="form-control" accept="image/jpeg,image/png,image/webp" required>
                        <div class="helper mt-1">JPG / PNG / WEBP · Max 5 MB</div>
                        <div class="preview-box mt-3" id="posterPreview">Poster preview</div>
                    </div>

                    <div class="col-lg-4">
                        <label class="form-label fw-bold">Offer Video <span class="required">*</span></label>
                        <input type="file" name="video" id="video" class="form-control" accept="video/mp4,video/webm,video/quicktime" required>
                        <div class="helper mt-1">Recommended: MP4 (H.264) · Max 100 MB</div>
                        <div class="preview-box mt-3" id="videoPreview">Video preview</div>
                    </div>

                    <div class="col-lg-4">
                        <label class="form-label fw-bold">Optional Voice / Audio</label>
                        <input type="file" name="voice" class="form-control" accept="audio/mpeg,audio/mp3,audio/wav,audio/x-wav,audio/mp4,audio/x-m4a,audio/aac">
                        <div class="helper mt-1">अगर video में voice है तो इसे खाली छोड़ सकते हैं · Max 20 MB</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card form-card mb-4">
            <div class="card-body p-4">
                <h5 class="section-title"><i class="fa-solid fa-users me-1"></i> Student Target</h5>

                <div class="box">
                    <div class="form-check mb-3">
                        <input class="form-check-input target-radio" type="radio" name="target_type" value="all" id="targetAll" checked>
                        <label class="form-check-label fw-bold" for="targetAll">🌍 All Students</label>
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input target-radio" type="radio" name="target_type" value="class" id="targetClass">
                        <label class="form-check-label fw-bold" for="targetClass">🏫 Selected Classes</label>
                    </div>

                    <div class="form-check">
                        <input class="form-check-input target-radio" type="radio" name="target_type" value="student" id="targetStudent">
                        <label class="form-check-label fw-bold" for="targetStudent">👨‍🎓 Selected Students</label>
                    </div>
                </div>

                <div id="classBox" class="box mt-3" style="display:none">
                    <label class="form-label fw-bold">Select Classes <span class="required">*</span></label>
                    <div class="row">
                        <?php for ($i = 1; $i <= 12; $i++): ?>
                            <div class="col-xl-2 col-md-3 col-6 mb-2">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="classes[]" value="<?= $i ?>" id="class<?= $i ?>">
                                    <label class="form-check-label" for="class<?= $i ?>">Class <?= $i ?></label>
                                </div>
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>

                <div id="studentBox" class="box mt-3" style="display:none">
                    <label class="form-label fw-bold">Select Students <span class="required">*</span></label>
                    <input type="text" id="studentSearch" class="form-control mb-3" placeholder="Search student...">
                    <div id="studentListWrap">
                        <?php foreach ($students as $stu): ?>
                            <div class="student-row border rounded p-2 mb-2">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox"
                                           name="students[]" value="<?= (int)$stu['id'] ?>"
                                           id="stu<?= (int)$stu['id'] ?>">
                                    <label class="form-check-label" for="stu<?= (int)$stu['id'] ?>">
                                        <strong><?= e($stu['student_name']) ?></strong>
                                        <small class="text-muted">(Class <?= e($stu['class']) ?>)</small>
                                    </label>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="card form-card mb-4">
            <div class="card-body p-4">
                <h5 class="section-title"><i class="fa-solid fa-clock me-1"></i> Timing & Frequency</h5>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-bold">Dashboard Delay (Seconds)</label>
                        <input type="number" name="display_delay_seconds" class="form-control form-control-lg"
                               min="0" max="600" value="10" required>
                        <div class="helper mt-1">Dashboard खुलने के बाद poster कितनी देर में दिखे।</div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-bold">Show Frequency</label>
                        <select name="frequency_type" id="frequency_type" class="form-select form-select-lg">
                            <option value="every_login">Every Login</option>
                            <option value="once">Once Only</option>
                            <option value="daily" selected>Once Daily</option>
                            <option value="every_hours">Every X Hours</option>
                        </select>
                    </div>

                    <div class="col-md-4" id="hoursWrap" style="display:none">
                        <label class="form-label fw-bold">Every How Many Hours?</label>
                        <input type="number" name="frequency_value" id="frequency_value"
                               class="form-control form-control-lg" min="1" max="720" value="24">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold">Show From</label>
                        <input type="datetime-local" name="show_from" class="form-control" value="<?= e($defaultFrom) ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold">Show Until</label>
                        <input type="datetime-local" name="show_until" class="form-control">
                        <div class="helper mt-1">Blank रखने पर कोई end date नहीं होगी।</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card form-card mb-4">
            <div class="card-body p-4">
                <h5 class="section-title"><i class="fa-solid fa-toggle-on me-1"></i> Status</h5>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" name="is_active" id="is_active" checked>
                    <label class="form-check-label fw-bold" for="is_active">Offer Active रखें</label>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2 flex-wrap pb-4">
            <button class="btn btn-success btn-lg rounded-pill px-4" type="submit">
                <i class="fa-solid fa-floppy-disk me-1"></i> Create Offer
            </button>
            <a href="index.php" class="btn btn-outline-secondary btn-lg rounded-pill px-4">Cancel</a>
        </div>
    </form>
</div>
</div>

<script>
const targetRadios = document.querySelectorAll('.target-radio');
const classBox = document.getElementById('classBox');
const studentBox = document.getElementById('studentBox');
const frequencyType = document.getElementById('frequency_type');
const hoursWrap = document.getElementById('hoursWrap');
const studentSearch = document.getElementById('studentSearch');

function refreshTargetBoxes(){
    const selected = document.querySelector('.target-radio:checked')?.value;
    classBox.style.display = selected === 'class' ? 'block' : 'none';
    studentBox.style.display = selected === 'student' ? 'block' : 'none';
}
targetRadios.forEach(r => r.addEventListener('change', refreshTargetBoxes));
refreshTargetBoxes();

function refreshFrequency(){
    hoursWrap.style.display = frequencyType.value === 'every_hours' ? 'block' : 'none';
}
frequencyType.addEventListener('change', refreshFrequency);
refreshFrequency();

if(studentSearch){
    studentSearch.addEventListener('input', function(){
        const q = this.value.toLowerCase().trim();
        document.querySelectorAll('.student-row').forEach(row => {
            row.style.display = row.innerText.toLowerCase().includes(q) ? '' : 'none';
        });
    });
}

document.getElementById('poster').addEventListener('change', function(){
    const file = this.files[0];
    const box = document.getElementById('posterPreview');
    if(!file){ box.textContent = 'Poster preview'; return; }
    const url = URL.createObjectURL(file);
    box.innerHTML = '<img src="' + url + '" alt="Poster preview">';
});

document.getElementById('video').addEventListener('change', function(){
    const file = this.files[0];
    const box = document.getElementById('videoPreview');
    if(!file){ box.textContent = 'Video preview'; return; }
    const url = URL.createObjectURL(file);
    box.innerHTML = '<video src="' + url + '" controls playsinline></video>';
});

document.getElementById('offerForm').addEventListener('submit', function(e){
    const target = document.querySelector('.target-radio:checked')?.value;
    if(target === 'class' && !document.querySelectorAll('input[name="classes[]"]:checked').length){
        e.preventDefault();
        alert('कम-से-कम एक class select करें।');
        return;
    }
    if(target === 'student' && !document.querySelectorAll('input[name="students[]"]:checked').length){
        e.preventDefault();
        alert('कम-से-कम एक student select करें।');
        return;
    }

    const from = document.querySelector('[name="show_from"]').value;
    const until = document.querySelector('[name="show_until"]').value;
    if(from && until && new Date(until) < new Date(from)){
        e.preventDefault();
        alert('Show Until, Show From से बाद का होना चाहिए।');
    }
});
</script>
</body>
</html>
