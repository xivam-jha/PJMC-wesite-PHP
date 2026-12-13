<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once("../../config.php");

function h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$studentId = (int)($_GET['student_id'] ?? 0);

if ($studentId <= 0) {
    die("Invalid Student ID");
}

$conn->exec("
    CREATE TABLE IF NOT EXISTS student_photo_history (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        student_id INT NOT NULL,
        photo VARCHAR(255) NOT NULL,
        uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_student_id (student_id),
        KEY idx_uploaded_at (uploaded_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$studentStmt = $conn->prepare("
    SELECT id, student_name, father_name, admission_no, class, section, photo
    FROM students
    WHERE id = ?
    LIMIT 1
");
$studentStmt->execute([$studentId]);

$student = $studentStmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("Student Not Found");
}


/* =========================================================
   ENSURE CURRENT PHOTO IS ALSO PRESENT IN HISTORY
   ---------------------------------------------------------
   Existing students जिनकी photo कभी change नहीं हुई थी,
   उनकी current photo पहले history table में नहीं थी।

   इसलिए history page खुलते समय current photo को एक बार
   safely backfill किया जाता है:
   - default.png को history में नहीं डालेंगे
   - physical file मौजूद होनी चाहिए
   - वही student + वही filename पहले से मौजूद हो तो duplicate नहीं
   - uploaded_at के लिए physical file का mtime इस्तेमाल करेंगे
   - history/archive file को बाद में delete नहीं किया जाएगा
   ========================================================= */

try {

    $currentPhotoName = basename(
        trim((string)($student['photo'] ?? ''))
    );

    if (
        $currentPhotoName !== '' &&
        strtolower($currentPhotoName) !== 'default.png'
    ) {

        $currentPhotoPath =
            "../../uploads/students/" . $currentPhotoName;

        if (is_file($currentPhotoPath)) {

            $historyCheck = $conn->prepare("
                SELECT id
                FROM student_photo_history
                WHERE student_id = ?
                  AND photo = ?
                LIMIT 1
            ");

            $historyCheck->execute([
                $studentId,
                $currentPhotoName
            ]);

            if (!$historyCheck->fetchColumn()) {

                $uploadedAt = date(
                    'Y-m-d H:i:s',
                    (int)@filemtime($currentPhotoPath)
                );

                $historyInsert = $conn->prepare("
                    INSERT INTO student_photo_history
                        (student_id, photo, uploaded_at)
                    VALUES
                        (?, ?, ?)
                ");

                $historyInsert->execute([
                    $studentId,
                    $currentPhotoName,
                    $uploadedAt
                ]);
            }
        }
    }

} catch (Throwable $e) {

    /*
     * History backfill failure से पूरा page fail नहीं होगा।
     * Existing history normal तरीके से load होगी।
     */
    error_log(
        "Student Current Photo History Backfill Error: " .
        $e->getMessage()
    );
}


$historyStmt = $conn->prepare("
    SELECT id, photo, uploaded_at
    FROM student_photo_history
    WHERE student_id = ?
    ORDER BY uploaded_at DESC, id DESC
");
$historyStmt->execute([$studentId]);

$history = $historyStmt->fetchAll(PDO::FETCH_ASSOC);

$totalPhotos = count($history);
$storageBytes = 0;

foreach ($history as $item) {
    $filePath = "../../uploads/students/" . basename((string)$item['photo']);

    if (is_file($filePath)) {
        $size = filesize($filePath);
        if ($size !== false) {
            $storageBytes += $size;
        }
    }
}

function formatBytes($bytes)
{
    $bytes = (float)$bytes;

    if ($bytes < 1024) {
        return number_format($bytes, 0) . " B";
    }

    if ($bytes < 1024 * 1024) {
        return number_format($bytes / 1024, 2) . " KB";
    }

    if ($bytes < 1024 * 1024 * 1024) {
        return number_format($bytes / (1024 * 1024), 2) . " MB";
    }

    return number_format($bytes / (1024 * 1024 * 1024), 2) . " GB";
}

$currentPhoto = "../../uploads/students/default.png";

if (!empty($student['photo'])) {
    $candidate = "../../uploads/students/" . basename((string)$student['photo']);

    if (is_file($candidate)) {
        $currentPhoto = $candidate;
    }
}

$classText = trim((string)($student['class'] ?? ''));

if (!empty($student['section'])) {
    $classText .= " - " . trim((string)$student['section']);
}

$success = $_SESSION['success'] ?? '';
$error = $_SESSION['error'] ?? '';

unset($_SESSION['success'], $_SESSION['error']);

?>
<!doctype html>
<html lang="hi">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">

<title>Photo History - <?php echo h($student['student_name']); ?></title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link rel="stylesheet" href="../assets/css/admin.css">

<style>
body{
    background:#f4f7fb;
}

.history-card{
    border:0;
    border-radius:18px;
    box-shadow:0 10px 28px rgba(15,23,42,.08);
}

.student-mini{
    display:flex;
    align-items:center;
    gap:15px;
}

.student-mini img{
    width:82px;
    height:82px;
    border-radius:16px;
    object-fit:cover;
    border:3px solid #fff;
    box-shadow:0 5px 16px rgba(15,23,42,.14);
}

.history-grid{
    display:grid;
    grid-template-columns:repeat(auto-fill,minmax(200px,1fr));
    gap:18px;
}

.photo-card{
    overflow:hidden;
    background:#fff;
    border:1px solid #e5e7eb;
    border-radius:16px;
    box-shadow:0 8px 22px rgba(15,23,42,.06);
}

.photo-wrap{
    aspect-ratio:1/1;
    background:#f8fafc;
    display:flex;
    align-items:center;
    justify-content:center;
    overflow:hidden;
}

.photo-wrap img{
    width:100%;
    height:100%;
    object-fit:cover;
}

.photo-body{
    padding:12px;
}

.photo-date{
    font-size:12px;
    color:#64748b;
    line-height:1.5;
}

.empty-box{
    padding:45px 20px;
    text-align:center;
    color:#64748b;
}

.delete-btn{
    width:100%;
}

.bulk-toolbar{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    flex-wrap:wrap;
    padding:12px 14px;
    margin-bottom:16px;
    border:1px solid rgba(255,255,255,.35);
    border-radius:16px;
    background:rgba(255,255,255,.72);
    backdrop-filter:blur(14px);
    -webkit-backdrop-filter:blur(14px);
    box-shadow:0 10px 26px rgba(15,23,42,.08);
}

.bulk-left{
    display:flex;
    align-items:center;
    gap:10px;
    flex-wrap:wrap;
}

.bulk-check{
    width:18px;
    height:18px;
    cursor:pointer;
}

.bulk-count{
    color:#475569;
    font-size:12px;
    font-weight:800;
}

.bulk-delete{
    min-height:40px;
    border:0;
    border-radius:12px;
    padding:9px 14px;
    color:#fff;
    background:linear-gradient(135deg,#ef4444,#dc2626);
    box-shadow:0 8px 18px rgba(239,68,68,.25);
    font-weight:900;
}

.bulk-delete:disabled{
    opacity:.45;
    cursor:not-allowed;
    box-shadow:none;
}

.photo-select{
    position:absolute;
    top:10px;
    left:10px;
    z-index:5;
    width:20px;
    height:20px;
    cursor:pointer;
    accent-color:#2563eb;
}

.photo-card{
    position:relative;
}

.photo-card.is-selected{
    outline:3px solid rgba(37,99,235,.35);
    box-shadow:0 12px 28px rgba(37,99,235,.16);
}

.glass-modal{
    position:fixed;
    inset:0;
    z-index:5000;
    display:none;
    align-items:center;
    justify-content:center;
    padding:18px;
    background:rgba(15,23,42,.44);
    backdrop-filter:blur(8px);
    -webkit-backdrop-filter:blur(8px);
}

.glass-modal.show{
    display:flex;
}

.glass-dialog{
    width:min(430px,100%);
    padding:22px;
    border:1px solid rgba(255,255,255,.4);
    border-radius:24px;
    background:linear-gradient(180deg,rgba(255,255,255,.82),rgba(248,250,252,.68));
    backdrop-filter:blur(22px);
    -webkit-backdrop-filter:blur(22px);
    box-shadow:
        0 30px 70px rgba(15,23,42,.26),
        inset 0 1px 0 rgba(255,255,255,.78);
}

.glass-icon{
    width:58px;
    height:58px;
    margin:0 auto 12px;
    display:flex;
    align-items:center;
    justify-content:center;
    border-radius:18px;
    color:#dc2626;
    background:rgba(254,226,226,.9);
    font-size:22px;
    box-shadow:inset 0 1px 0 rgba(255,255,255,.9);
}

.glass-title{
    margin:0;
    text-align:center;
    color:#0f172a;
    font-size:20px;
    font-weight:950;
}

.glass-text{
    margin:8px 0 0;
    color:#64748b;
    text-align:center;
    font-size:13px;
    line-height:1.55;
}

.glass-actions{
    display:flex;
    gap:10px;
    margin-top:18px;
}

.glass-btn{
    flex:1;
    min-height:44px;
    border:0;
    border-radius:13px;
    font-weight:900;
    cursor:pointer;
}

.glass-cancel{
    color:#334155;
    background:rgba(255,255,255,.82);
    border:1px solid rgba(148,163,184,.25);
}

.glass-confirm{
    color:#fff;
    background:linear-gradient(135deg,#ef4444,#b91c1c);
    box-shadow:0 10px 22px rgba(239,68,68,.24);
}

@media(max-width:700px){
    .history-grid{
        grid-template-columns:repeat(2,minmax(0,1fr));
        gap:12px;
    }
}

/* =========================================================
   PREMIUM / MOBILE PHOTO HISTORY UI
   ========================================================= */

.history-card{
    overflow:hidden;
}

.history-card .card-body{
    min-width:0;
}

.history-grid{
    align-items:start;
}

.photo-card{
    transition:
        transform .22s ease,
        box-shadow .22s ease,
        border-color .22s ease;
}

.photo-card:hover{
    transform:translateY(-4px);
    box-shadow:0 16px 34px rgba(15,23,42,.12);
    border-color:#cbd5e1;
}

.photo-wrap{
    position:relative;
}

.photo-wrap.history-photo-clickable{
    cursor:zoom-in;
}

.history-photo-hint{
    position:absolute;
    right:10px;
    bottom:10px;
    width:36px;
    height:36px;
    display:flex;
    align-items:center;
    justify-content:center;
    border-radius:12px;
    color:#fff;
    background:rgba(15,23,42,.66);
    border:1px solid rgba(255,255,255,.24);
    backdrop-filter:blur(10px);
    -webkit-backdrop-filter:blur(10px);
    box-shadow:0 8px 18px rgba(15,23,42,.22);
    pointer-events:none;
}

.history-photo-clickable img{
    transition:transform .25s ease;
}

.history-photo-clickable:hover img{
    transform:scale(1.035);
}

/* Fullscreen viewer */
.history-image-viewer{
    position:fixed;
    inset:0;
    z-index:10000;
    display:none;
    align-items:center;
    justify-content:center;
    padding:20px;
    background:
        radial-gradient(
            circle at 50% 40%,
            rgba(30,41,59,.72),
            rgba(2,6,23,.96) 72%
        );
    backdrop-filter:blur(16px);
    -webkit-backdrop-filter:blur(16px);
}

.history-image-viewer.show{
    display:flex;
}

.history-image-viewer-backdrop{
    position:absolute;
    inset:0;
}

.history-image-dialog{
    position:relative;
    z-index:2;
    width:min(96vw,1100px);
    height:min(92vh,900px);
    display:flex;
    flex-direction:column;
    justify-content:center;
    align-items:center;
    gap:12px;
    padding:16px;
    border-radius:24px;
    border:1px solid rgba(255,255,255,.14);
    background:rgba(15,23,42,.28);
    box-shadow:
        0 30px 80px rgba(0,0,0,.38),
        inset 0 1px 0 rgba(255,255,255,.08);
}

.history-image-viewer-img{
    max-width:100%;
    max-height:calc(100% - 62px);
    width:auto;
    height:auto;
    display:block;
    object-fit:contain;
    border-radius:18px;
    box-shadow:
        0 20px 50px rgba(0,0,0,.38),
        0 0 0 1px rgba(255,255,255,.08);
    user-select:none;
    -webkit-user-drag:none;
}

.history-image-viewer-caption{
    width:100%;
    text-align:center;
    color:rgba(255,255,255,.84);
    font-size:12px;
    line-height:1.5;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
}

.history-image-viewer-close{
    position:absolute;
    top:14px;
    right:14px;
    z-index:3;
    width:44px;
    height:44px;
    display:flex;
    align-items:center;
    justify-content:center;
    border:1px solid rgba(255,255,255,.18);
    border-radius:14px;
    color:#fff;
    background:rgba(15,23,42,.56);
    cursor:pointer;
    font-size:18px;
    box-shadow:0 10px 22px rgba(0,0,0,.22);
    transition:
        transform .18s ease,
        background .18s ease;
}

.history-image-viewer-close:hover{
    transform:scale(1.04);
    background:rgba(15,23,42,.80);
}

.history-image-viewer-close:active{
    transform:scale(.96);
}

.history-image-viewer-open{
    position:absolute;
    top:14px;
    left:14px;
    z-index:3;
    min-height:44px;
    padding:0 14px;
    display:flex;
    align-items:center;
    gap:8px;
    border:1px solid rgba(255,255,255,.18);
    border-radius:14px;
    color:#fff;
    background:rgba(15,23,42,.56);
    text-decoration:none;
    font-size:12px;
    font-weight:900;
    box-shadow:0 10px 22px rgba(0,0,0,.22);
}

.history-image-viewer-open:hover{
    color:#fff;
    background:rgba(15,23,42,.80);
}

body.history-viewer-open{
    overflow:hidden;
}

@media(max-width:700px){

    .container-fluid{
        padding-left:10px;
        padding-right:10px;
    }

    .history-card{
        border-radius:15px;
    }

    .student-mini{
        align-items:flex-start;
        gap:11px;
    }

    .student-mini img{
        width:66px;
        height:66px;
        border-radius:14px;
    }

    .history-grid{
        grid-template-columns:repeat(2,minmax(0,1fr));
        gap:10px;
    }

    .photo-body{
        padding:10px;
    }

    .photo-date{
        font-size:11px;
        overflow-wrap:anywhere;
    }

    .delete-btn{
        min-height:40px;
        font-size:11px;
    }

    .bulk-toolbar{
        padding:10px;
        gap:8px;
    }

    .bulk-left{
        width:100%;
    }

    .bulk-delete{
        width:100%;
    }

    .history-image-viewer{
        padding:10px;
    }

    .history-image-dialog{
        width:100%;
        height:92vh;
        padding:12px;
        border-radius:18px;
    }

    .history-image-viewer-img{
        max-height:calc(100% - 72px);
        border-radius:14px;
    }

    .history-image-viewer-close{
        top:9px;
        right:9px;
        width:42px;
        height:42px;
    }

    .history-image-viewer-open{
        top:9px;
        left:9px;
        min-height:42px;
        padding:0 11px;
    }

    .history-image-viewer-caption{
        font-size:11px;
        padding:0 4px;
    }

}

@media(min-width:701px){
    .history-image-viewer-dialog{
        min-height:0;
    }
}
</style>

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid mt-4">

<?php if ($success !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <i class="fa-solid fa-circle-check"></i>
        <?php echo h($success); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <i class="fa-solid fa-circle-exclamation"></i>
        <?php echo h($error); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="card history-card mb-4">
    <div class="card-body">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

            <div class="student-mini">

                <img src="<?php echo h($currentPhoto); ?>" alt="Current Photo">

                <div>
                    <div class="text-muted small mb-1">
                        <i class="fa-solid fa-camera"></i>
                        Student Photo History
                    </div>

                    <h3 class="mb-1">
                        <?php echo h($student['student_name']); ?>
                    </h3>

                    <div class="text-muted">
                        पिता: <?php echo h($student['father_name']); ?>
                        &nbsp; | &nbsp;
                        Admission No: <?php echo h($student['admission_no']); ?>
                        &nbsp; | &nbsp;
                        Class: <?php echo h($classText); ?>
                    </div>
                </div>

            </div>

            <div class="d-flex gap-2 flex-wrap">

                <a href="profile.php?id=<?php echo $studentId; ?>"
                   class="btn btn-secondary">
                    <i class="fa-solid fa-arrow-left"></i>
                    Profile
                </a>

                <a href="edit.php?id=<?php echo $studentId; ?>"
                   class="btn btn-primary">
                    <i class="fa-solid fa-pen"></i>
                    Edit Photo
                </a>

            </div>

        </div>

    </div>
</div>

<div class="row g-3 mb-4">

    <div class="col-md-4">
        <div class="card history-card">
            <div class="card-body">
                <div class="text-muted small">पुरानी Photos</div>
                <div class="fs-3 fw-bold">
                    <?php echo $totalPhotos; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card history-card">
            <div class="card-body">
                <div class="text-muted small">History Storage</div>
                <div class="fs-3 fw-bold">
                    <?php echo h(formatBytes($storageBytes)); ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card history-card">
            <div class="card-body">
                <div class="text-muted small">Current Photo</div>
                <div class="fs-6 fw-bold text-success mt-2">
                    <i class="fa-solid fa-circle-check"></i>
                    Active
                </div>
            </div>
        </div>
    </div>

</div>

<div class="card history-card">

    <div class="card-header bg-dark text-white">
        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <h5 class="mb-0">
                <i class="fa-solid fa-images"></i>
                पुरानी Photo History
            </h5>

            <?php if (!empty($history)): ?>
                <span class="small">PJMC Student's Photo</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="card-body">

        <?php if (!empty($history)): ?>
            <div class="bulk-toolbar">
                <div class="bulk-left">
                    <input
                        type="checkbox"
                        class="bulk-check"
                        id="selectAllPhotos"
                    >
                    <label
                        for="selectAllPhotos"
                        class="mb-0"
                        style="cursor:pointer;font-weight:900;color:#0f172a;"
                    >
                        सभी पुरानी Photos चुनें
                    </label>

                    <span class="bulk-count" id="selectedCount">
                        0 चयनित
                    </span>
                </div>

                <button
                    type="button"
                    class="bulk-delete"
                    id="bulkDeleteBtn"
                    disabled
                >
                    <i class="fa-solid fa-trash"></i>
                    चयनित Photos Delete करें
                </button>
            </div>

            <form
                method="POST"
                action="delete_photo_history.php"
                id="bulkDeleteForm"
            >
                <input type="hidden" name="student_id" value="<?php echo $studentId; ?>">
                <div id="bulkInputs"></div>
            </form>

        <?php endif; ?>

        <?php if (empty($history)): ?>

            <div class="empty-box">
                <i class="fa-regular fa-images fa-3x mb-3"></i>
                <h5>अभी कोई पुरानी Photo History नहीं है।</h5>
                <p class="mb-0">
                    Student की photo बदलने के बाद पुरानी photo यहाँ अपने-आप सुरक्षित होगी।
                </p>
            </div>

        <?php else: ?>

            <div class="history-grid">

                <?php foreach ($history as $item): ?>

                    <?php
                        $fileName = basename((string)$item['photo']);
                        $filePath = "../../uploads/students/" . $fileName;
                        $exists = is_file($filePath);

                        $fileSize = $exists ? filesize($filePath) : false;
                    ?>

                    <div class="photo-card">

                        <input
                            type="checkbox"
                            class="photo-select"
                            value="<?php echo (int)$item['id']; ?>"
                            aria-label="Select photo"
                        >

                        <div class="photo-wrap">

                            <?php if ($exists): ?>

                                <div
                                    class="history-photo-clickable"
                                    role="button"
                                    tabindex="0"
                                    data-full-image="<?php echo h($filePath); ?>"
                                    data-photo-file="<?php echo h($fileName); ?>"
                                    aria-label="Open photo fullscreen"
                                >
                                    <img
                                        src="<?php echo h($filePath); ?>"
                                        alt="Old Student Photo"
                                        loading="lazy"
                                    >

                                    <span
                                        class="history-photo-hint"
                                        aria-hidden="true"
                                    >
                                        <i class="fa-solid fa-expand"></i>
                                    </span>
                                </div>

                            <?php else: ?>

                                <div class="text-center text-muted p-3">
                                    <i class="fa-solid fa-image-slash fa-2x mb-2"></i>
                                    <div>Photo file नहीं मिली</div>
                                </div>

                            <?php endif; ?>

                        </div>

                        <div class="photo-body">

                            <div class="photo-date mb-2">
                                <strong>अपलोड:</strong>
                                <?php
                                    $uploadedStamp = strtotime((string)$item['uploaded_at']);
                                    echo $uploadedStamp
                                        ? h(date('d/m/Y h:i A', $uploadedStamp))
                                        : h($item['uploaded_at']);
                                ?>
                            </div>

                            <div class="photo-date mb-3">
                                <strong>File:</strong>
                                <?php echo h($fileName); ?>
                                <br>
                                <strong>Size:</strong>
                                <?php
                                    echo $fileSize !== false
                                        ? h(formatBytes($fileSize))
                                        : 'N/A';
                                ?>
                            </div>

                            <button
                                type="button"
                                class="btn btn-danger btn-sm delete-btn single-delete-btn"
                                data-photo-id="<?php echo (int)$item['id']; ?>"
                            >
                                <i class="fa-solid fa-trash"></i>
                                Photo Delete करें
                            </button>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </div>

</div>

</div>
</div>

<!-- =========================================================
     FULLSCREEN HISTORY PHOTO VIEWER
     No page navigation; browser Back also closes the viewer.
     ========================================================= -->
<div
    class="history-image-viewer"
    id="historyImageViewer"
    aria-hidden="true"
>
    <div
        class="history-image-viewer-backdrop"
        id="historyImageViewerBackdrop"
    ></div>

    <div
        class="history-image-dialog"
        role="dialog"
        aria-modal="true"
        aria-label="Photo fullscreen view"
    >
        <button
            type="button"
            class="history-image-viewer-close"
            id="historyImageViewerClose"
            aria-label="Close photo viewer"
            title="Close"
        >
            <i class="fa-solid fa-xmark"></i>
        </button>

        <a
            href="#"
            class="history-image-viewer-open"
            id="historyImageViewerOpen"
            target="_blank"
            rel="noopener"
            aria-label="Open photo in new tab"
            title="Open photo in new tab"
        >
            <i class="fa-solid fa-up-right-and-down-left-from-center"></i>
            Open
        </a>

        <img
            src=""
            class="history-image-viewer-img"
            id="historyImageViewerImg"
            alt="Student Photo Fullscreen"
        >

        <div
            class="history-image-viewer-caption"
            id="historyImageViewerCaption"
        ></div>
    </div>
</div>


<!-- Premium glass confirmation modal -->
<div class="glass-modal" id="deleteConfirmModal" aria-hidden="true">
    <div class="glass-dialog" role="dialog" aria-modal="true" aria-labelledby="deleteModalTitle">

        <div class="glass-icon">
            <i class="fa-solid fa-trash-can"></i>
        </div>

        <h3 class="glass-title" id="deleteModalTitle">
            Photo Delete करें?
        </h3>

        <p class="glass-text" id="deleteModalText">
            चुनी गई पुरानी photo हमेशा के लिए delete हो जाएगी।
        </p>

        <div class="glass-actions">
            <button
                type="button"
                class="glass-btn glass-cancel"
                id="deleteCancelBtn"
            >
                रद्द करें
            </button>

            <button
                type="button"
                class="glass-btn glass-confirm"
                id="deleteConfirmBtn"
            >
                हाँ, Delete करें
            </button>
        </div>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
(function(){

    const viewer =
        document.getElementById('historyImageViewer');

    const viewerImg =
        document.getElementById('historyImageViewerImg');

    const viewerCaption =
        document.getElementById('historyImageViewerCaption');

    const viewerClose =
        document.getElementById('historyImageViewerClose');

    const viewerBackdrop =
        document.getElementById('historyImageViewerBackdrop');

    const viewerOpen =
        document.getElementById('historyImageViewerOpen');

    let viewerHistoryState = false;

    function openHistoryImage(src, fileName){

        if(!viewer || !viewerImg){
            return;
        }

        viewerImg.src = src;
        viewerImg.alt = fileName
            ? ('Student Photo - ' + fileName)
            : 'Student Photo Fullscreen';

        if(viewerCaption){
            viewerCaption.textContent =
                fileName || 'Student Photo';
        }

        if(viewerOpen){
            viewerOpen.href = src;
        }

        viewer.classList.add('show');
        viewer.setAttribute('aria-hidden','false');
        document.body.classList.add('history-viewer-open');

        if(!viewerHistoryState){

            history.pushState(
                {
                    photoHistoryViewer:true
                },
                '',
                window.location.href
            );

            viewerHistoryState = true;
        }

        setTimeout(function(){
            if(viewerClose){
                viewerClose.focus();
            }
        },30);
    }

    function closeHistoryImage(useBrowserBack){

        if(!viewer){
            return;
        }

        viewer.classList.remove('show');
        viewer.setAttribute('aria-hidden','true');
        document.body.classList.remove('history-viewer-open');

        if(viewerImg){
            viewerImg.src = '';
        }

        if(viewerOpen){
            viewerOpen.removeAttribute('href');
        }

        const shouldGoBack =
            useBrowserBack &&
            viewerHistoryState;

        viewerHistoryState = false;

        if(shouldGoBack){

            /*
             * This removes only the temporary viewer history state,
             * keeping the user on the existing photo history page.
             */
            history.back();
        }
    }

    document
        .querySelectorAll('.history-photo-clickable')
        .forEach(function(photoWrap){

            function activate(){

                const src =
                    photoWrap.getAttribute(
                        'data-full-image'
                    );

                const fileName =
                    photoWrap.getAttribute(
                        'data-photo-file'
                    ) || '';

                if(src){
                    openHistoryImage(
                        src,
                        fileName
                    );
                }
            }

            photoWrap.addEventListener(
                'click',
                activate
            );

            photoWrap.addEventListener(
                'keydown',
                function(event){

                    if(
                        event.key === 'Enter' ||
                        event.key === ' '
                    ){

                        event.preventDefault();

                        activate();
                    }
                }
            );
        });

    if(viewerClose){
        viewerClose.addEventListener(
            'click',
            function(){
                closeHistoryImage(true);
            }
        );
    }

    if(viewerBackdrop){
        viewerBackdrop.addEventListener(
            'click',
            function(){
                closeHistoryImage(true);
            }
        );
    }

    document.addEventListener(
        'keydown',
        function(event){

            if(
                event.key === 'Escape' &&
                viewer &&
                viewer.classList.contains('show')
            ){
                closeHistoryImage(true);
            }
        }
    );

    window.addEventListener(
        'popstate',
        function(){

            if(
                viewerHistoryState &&
                viewer &&
                viewer.classList.contains('show')
            ){
                closeHistoryImage(false);
            }
        }
    );

})();
</script>

<script>
(function(){

    const selectAll = document.getElementById('selectAllPhotos');
    const selectedCount = document.getElementById('selectedCount');
    const bulkDeleteBtn = document.getElementById('bulkDeleteBtn');
    const bulkInputs = document.getElementById('bulkInputs');
    const bulkDeleteForm = document.getElementById('bulkDeleteForm');

    const modal = document.getElementById('deleteConfirmModal');
    const modalText = document.getElementById('deleteModalText');
    const modalCancel = document.getElementById('deleteCancelBtn');
    const modalConfirm = document.getElementById('deleteConfirmBtn');

    let pendingAction = null;

    function selectedBoxes(){
        return Array.from(document.querySelectorAll('.photo-select:checked'));
    }

    function refreshSelection(){

        const boxes = Array.from(document.querySelectorAll('.photo-select'));
        const checked = selectedBoxes();

        document.querySelectorAll('.photo-card').forEach(function(card){
            const box = card.querySelector('.photo-select');

            if(box && box.checked){
                card.classList.add('is-selected');
            }else{
                card.classList.remove('is-selected');
            }
        });

        if(selectedCount){
            selectedCount.textContent = checked.length + ' चयनित';
        }

        if(bulkDeleteBtn){
            bulkDeleteBtn.disabled = checked.length === 0;
        }

        if(selectAll){
            selectAll.checked =
                boxes.length > 0 &&
                checked.length === boxes.length;

            selectAll.indeterminate =
                checked.length > 0 &&
                checked.length < boxes.length;
        }
    }

    function openModal(text, callback){

        pendingAction = callback;

        modalText.textContent = text;
        modal.classList.add('show');
        modal.setAttribute('aria-hidden','false');

        document.body.style.overflow = 'hidden';

        setTimeout(function(){
            modalConfirm.focus();
        }, 30);
    }

    function closeModal(){

        modal.classList.remove('show');
        modal.setAttribute('aria-hidden','true');

        document.body.style.overflow = '';

        pendingAction = null;
    }

    document.querySelectorAll('.photo-select').forEach(function(box){
        box.addEventListener('change', refreshSelection);
    });

    if(selectAll){
        selectAll.addEventListener('change', function(){

            document.querySelectorAll('.photo-select').forEach(function(box){
                box.checked = selectAll.checked;
            });

            refreshSelection();
        });
    }

    document.querySelectorAll('.photo-card').forEach(function(card){

        card.addEventListener('click', function(event){

            if(
                event.target.closest('button') ||
                event.target.closest('a') ||
                event.target.closest('input') ||
                event.target.closest('.history-photo-clickable')
            ){
                return;
            }

            const box = card.querySelector('.photo-select');

            if(box){
                box.checked = !box.checked;
                refreshSelection();
            }

        });

    });

    document.querySelectorAll('.single-delete-btn').forEach(function(button){

        button.addEventListener('click', function(){

            const photoId = parseInt(
                button.getAttribute('data-photo-id') || '0',
                10
            );

            if(photoId <= 0){
                return;
            }

            openModal(
                'यह पुरानी photo और उसका database record हमेशा के लिए delete हो जाएगा।',
                function(){

                    bulkInputs.innerHTML = '';

                    const input = document.createElement('input');

                    input.type = 'hidden';
                    input.name = 'ids[]';
                    input.value = String(photoId);

                    bulkInputs.appendChild(input);

                    bulkDeleteForm.submit();

                }
            );

        });

    });

    if(bulkDeleteBtn){

        bulkDeleteBtn.addEventListener('click', function(){

            const checked = selectedBoxes();

            if(checked.length === 0){
                return;
            }

            openModal(
                checked.length +
                ' पुरानी photos हमेशा के लिए delete होने वाली हैं। क्या आप जारी रखना चाहते हैं?',
                function(){

                    bulkInputs.innerHTML = '';

                    checked.forEach(function(box){

                        const input = document.createElement('input');

                        input.type = 'hidden';
                        input.name = 'ids[]';
                        input.value = box.value;

                        bulkInputs.appendChild(input);

                    });

                    bulkDeleteForm.submit();

                }
            );

        });

    }

    modalCancel.addEventListener('click', closeModal);

    modalConfirm.addEventListener('click', function(){

        if(typeof pendingAction === 'function'){
            const action = pendingAction;
            closeModal();
            action();
        }

    });

    modal.addEventListener('click', function(event){

        if(event.target === modal){
            closeModal();
        }

    });

    document.addEventListener('keydown', function(event){

        if(event.key === 'Escape' && modal.classList.contains('show')){
            closeModal();
        }

    });

    refreshSelection();

})();
</script>

</body>
</html>
