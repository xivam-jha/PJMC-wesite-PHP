<?php
require_once __DIR__ . '/_bootstrap.php';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    redirectVideoOffer('index.php');
}

$stmt = $conn->prepare("SELECT * FROM dashboard_video_offers WHERE id = ?");
$stmt->execute([$id]);
$offer = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$offer) {
    flash('danger', 'Offer नहीं मिला.');
    redirectVideoOffer('index.php');
}

$targetValues = json_decode((string)($offer['target_value'] ?? ''), true);
if (!is_array($targetValues)) {
    $targetValues = [];
}
$targetValues = array_map('strval', $targetValues);

$students = $conn->query("
    SELECT id, student_name, class
    FROM students
    ORDER BY student_name ASC
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Edit Offer Video</title>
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
.current-media{width:150px;height:95px;object-fit:cover;border-radius:12px;background:#0f172a}
</style>
</head>
<body>
<?php include("../includes/sidebar.php"); ?>
<div class="main-content">
<?php include("../includes/topbar.php"); ?>

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
        <div>
            <h3 class="fw-bold mb-1">✏️ Edit Offer Video</h3>
            <div class="text-muted"><?= e($offer['title']) ?></div>
        </div>
        <a href="index.php" class="btn btn-outline-secondary rounded-pill">
            <i class="fa-solid fa-arrow-left me-1"></i> Back
        </a>
    </div>

    <form action="update.php" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(videoOfferCsrf()) ?>">
        <input type="hidden" name="id" value="<?= (int)$offer['id'] ?>">

        <div class="card form-card mb-4">
            <div class="card-body p-4">
                <h5 class="section-title"><i class="fa-solid fa-circle-info me-1"></i> Basic Information</h5>
                <div class="row g-3">
                    <div class="col-lg-8">
                        <label class="form-label fw-bold">Offer Title <span class="required">*</span></label>
                        <input type="text" name="title" class="form-control form-control-lg" maxlength="255" required value="<?= e($offer['title']) ?>">
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label fw-bold">Display Order</label>
                        <input type="number" name="display_order" class="form-control form-control-lg" min="0" max="9999" value="<?= (int)$offer['display_order'] ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-bold">Description</label>
                        <textarea name="description" class="form-control" rows="4" maxlength="5000"><?= e($offer['description']) ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card form-card mb-4">
            <div class="card-body p-4">
                <h5 class="section-title"><i class="fa-solid fa-photo-film me-1"></i> Media</h5>
                <div class="row g-4">
                    <div class="col-lg-4">
                        <label class="form-label fw-bold">Current Poster</label><br>
                        <img class="current-media" src="<?= e(PJMC_VIDEO_OFFER_POSTER_URL . '/' . basename($offer['poster'])) ?>" alt="Current Poster">
                        <div class="mt-3">
                            <label class="form-label fw-bold">Replace Poster</label>
                            <input type="file" name="poster" class="form-control" accept="image/jpeg,image/png,image/webp">
                            <div class="helper mt-1">Leave blank to keep current poster.</div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <label class="form-label fw-bold">Current Video</label>
                        <div>
                            <video class="current-media" src="<?= e(PJMC_VIDEO_OFFER_VIDEO_URL . '/' . basename($offer['video'])) ?>" controls playsinline></video>
                        </div>
                        <div class="mt-3">
                            <label class="form-label fw-bold">Replace Video</label>
                            <input type="file" name="video" class="form-control" accept="video/mp4,video/webm,video/quicktime">
                            <div class="helper mt-1">Leave blank to keep current video.</div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <label class="form-label fw-bold">Current Voice</label>
                        <?php if (!empty($offer['voice'])): ?>
                            <audio src="<?= e(PJMC_VIDEO_OFFER_VOICE_URL . '/' . basename($offer['voice'])) ?>" controls class="w-100"></audio>
                        <?php else: ?>
                            <div class="text-muted">No separate voice uploaded.</div>
                        <?php endif; ?>

                        <div class="mt-3">
                            <label class="form-label fw-bold">Replace Voice</label>
                            <input type="file" name="voice" class="form-control" accept="audio/mpeg,audio/mp3,audio/wav,audio/x-wav,audio/mp4,audio/x-m4a,audio/aac">
                            <div class="helper mt-1">Upload a new file to replace. Leave blank to keep current.</div>
                        </div>

                        <div class="form-check mt-3">
                            <input class="form-check-input" type="checkbox" name="remove_voice" value="1" id="remove_voice">
                            <label class="form-check-label text-danger" for="remove_voice">Remove existing voice</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card form-card mb-4">
            <div class="card-body p-4">
                <h5 class="section-title"><i class="fa-solid fa-users me-1"></i> Student Target</h5>
                <div class="box">
                    <?php
                    $targetType = (string)$offer['target_type'];
                    ?>
                    <div class="form-check mb-3">
                        <input class="form-check-input target-radio" type="radio" name="target_type" value="all" id="targetAll" <?= $targetType === 'all' ? 'checked' : '' ?>>
                        <label class="form-check-label fw-bold" for="targetAll">🌍 All Students</label>
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input target-radio" type="radio" name="target_type" value="class" id="targetClass" <?= $targetType === 'class' ? 'checked' : '' ?>>
                        <label class="form-check-label fw-bold" for="targetClass">🏫 Selected Classes</label>
                    </div>

                    <div class="form-check">
                        <input class="form-check-input target-radio" type="radio" name="target_type" value="student" id="targetStudent" <?= $targetType === 'student' ? 'checked' : '' ?>>
                        <label class="form-check-label fw-bold" for="targetStudent">👨‍🎓 Selected Students</label>
                    </div>
                </div>

                <div id="classBox" class="box mt-3" style="<?= $targetType === 'class' ? '' : 'display:none' ?>">
                    <label class="form-label fw-bold">Select Classes <span class="required">*</span></label>
                    <div class="row">
                        <?php for ($i = 1; $i <= 12; $i++): ?>
                            <div class="col-xl-2 col-md-3 col-6 mb-2">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="classes[]" value="<?= $i ?>" id="class<?= $i ?>"
                                        <?= in_array((string)$i, $targetValues, true) ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="class<?= $i ?>">Class <?= $i ?></label>
                                </div>
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>

                <div id="studentBox" class="box mt-3" style="<?= $targetType === 'student' ? '' : 'display:none' ?>">
                    <label class="form-label fw-bold">Select Students <span class="required">*</span></label>
                    <input type="text" id="studentSearch" class="form-control mb-3" placeholder="Search student...">
                    <div id="studentListWrap">
                        <?php foreach ($students as $stu): ?>
                            <div class="student-row border rounded p-2 mb-2">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox"
                                           name="students[]" value="<?= (int)$stu['id'] ?>"
                                           id="stu<?= (int)$stu['id'] ?>"
                                           <?= in_array((string)$stu['id'], $targetValues, true) ? 'checked' : '' ?>>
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
                        <input type="number" name="display_delay_seconds" class="form-control form-control-lg" min="0" max="600" value="<?= (int)$offer['display_delay_seconds'] ?>" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-bold">Show Frequency</label>
                        <select name="frequency_type" id="frequency_type" class="form-select form-select-lg">
                            <option value="every_login" <?= $offer['frequency_type'] === 'every_login' ? 'selected' : '' ?>>Every Login</option>
                            <option value="once" <?= $offer['frequency_type'] === 'once' ? 'selected' : '' ?>>Once Only</option>
                            <option value="daily" <?= $offer['frequency_type'] === 'daily' ? 'selected' : '' ?>>Once Daily</option>
                            <option value="every_hours" <?= $offer['frequency_type'] === 'every_hours' ? 'selected' : '' ?>>Every X Hours</option>
                        </select>
                    </div>

                    <div class="col-md-4" id="hoursWrap" style="<?= $offer['frequency_type'] === 'every_hours' ? '' : 'display:none' ?>">
                        <label class="form-label fw-bold">Every How Many Hours?</label>
                        <input type="number" name="frequency_value" id="frequency_value" class="form-control form-control-lg"
                               min="1" max="720" value="<?= (int)($offer['frequency_value'] ?: 24) ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold">Show From</label>
                        <input type="datetime-local" name="show_from" class="form-control" value="<?= e(dbToDatetimeLocal($offer['show_from'])) ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold">Show Until</label>
                        <input type="datetime-local" name="show_until" class="form-control" value="<?= e(dbToDatetimeLocal($offer['show_until'])) ?>">
                    </div>
                </div>
            </div>
        </div>

        <div class="card form-card mb-4">
            <div class="card-body p-4">
                <h5 class="section-title"><i class="fa-solid fa-toggle-on me-1"></i> Status</h5>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" name="is_active" id="is_active" <?= (int)$offer['is_active'] === 1 ? 'checked' : '' ?>>
                    <label class="form-check-label fw-bold" for="is_active">Offer Active</label>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2 flex-wrap pb-4">
            <button class="btn btn-primary btn-lg rounded-pill px-4" type="submit">
                <i class="fa-solid fa-floppy-disk me-1"></i> Save Changes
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
</script>
</body>
</html>
