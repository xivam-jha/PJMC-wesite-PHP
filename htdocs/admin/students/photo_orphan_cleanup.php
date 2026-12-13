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

function formatBytes($bytes)
{
    $bytes = (float)$bytes;

    if ($bytes < 1024) return number_format($bytes, 0) . " B";
    if ($bytes < 1024 * 1024) return number_format($bytes / 1024, 2) . " KB";
    if ($bytes < 1024 * 1024 * 1024) return number_format($bytes / (1024 * 1024), 2) . " MB";

    return number_format($bytes / (1024 * 1024 * 1024), 2) . " GB";
}

/* =========================================================
   FIND ORPHAN FILES
========================================================= */

$orphanFiles = [];
$totalBytes = 0;

try {

    $currentSet = [];
    $historySet = [];

    $stmt = $conn->query("
        SELECT photo
        FROM students
        WHERE photo IS NOT NULL AND TRIM(photo) <> ''
    ");

    if ($stmt) {
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $name = basename((string)$row['photo']);
            if ($name !== '') $currentSet[$name] = true;
        }
    }

    $stmt = $conn->query("
        SELECT photo
        FROM student_photo_history
        WHERE photo IS NOT NULL AND TRIM(photo) <> ''
    ");

    if ($stmt) {
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $name = basename((string)$row['photo']);
            if ($name !== '') $historySet[$name] = true;
        }
    }

    $dir = realpath(__DIR__ . "/../../uploads/students");

    if ($dir && is_dir($dir)) {

        $allowed = ['jpg','jpeg','png','webp','gif'];
        $files = scandir($dir);

        if ($files !== false) {

            foreach ($files as $name) {

                if ($name === '.' || $name === '..') continue;

                $path = $dir . DIRECTORY_SEPARATOR . $name;

                if (!is_file($path)) continue;

                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

                if (!in_array($ext, $allowed, true)) continue;

                if (isset($currentSet[$name]) || isset($historySet[$name])) continue;

                $size = filesize($path);

                if ($size === false) $size = 0;

                $orphanFiles[] = [
                    'name' => $name,
                    'size' => (int)$size
                ];

                $totalBytes += (int)$size;
            }
        }
    }

    usort($orphanFiles, function($a, $b){
        return $b['size'] <=> $a['size'];
    });

} catch (Throwable $e) {

    $orphanFiles = [];
    $totalBytes = 0;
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

<title>Orphan Photo Cleanup</title>

<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>

<link rel="stylesheet" href="../assets/css/admin.css">

<style>

body{
    background:#f4f7fb;
}

.cleanup-card{
    border:0;
    border-radius:18px;
    box-shadow:0 10px 28px rgba(15,23,42,.08);
}

.cleanup-toolbar{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    flex-wrap:wrap;
    padding:12px 14px;
    border:1px solid rgba(255,255,255,.4);
    border-radius:16px;
    background:rgba(255,255,255,.72);
    backdrop-filter:blur(14px);
    -webkit-backdrop-filter:blur(14px);
}

.cleanup-select{
    width:18px;
    height:18px;
    cursor:pointer;
    accent-color:#dc2626;
}

.cleanup-delete-btn{
    min-height:42px;
    border:0;
    border-radius:12px;
    padding:9px 15px;
    color:#fff;
    background:linear-gradient(135deg,#ef4444,#b91c1c);
    box-shadow:0 9px 20px rgba(220,38,38,.22);
    font-weight:900;
}

.cleanup-delete-btn:disabled{
    opacity:.45;
    cursor:not-allowed;
    box-shadow:none;
}

.file-row{
    transition:.18s ease;
}

.file-row.selected{
    background:#fff7f7;
}

.file-name{
    max-width:420px;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
    font-family:monospace;
    font-size:12px;
}

.glass-modal{
    position:fixed;
    inset:0;
    z-index:5000;
    display:none;
    align-items:center;
    justify-content:center;
    padding:18px;
    background:rgba(15,23,42,.46);
    backdrop-filter:blur(9px);
    -webkit-backdrop-filter:blur(9px);
}

.glass-modal.show{
    display:flex;
}

.glass-dialog{
    width:min(440px,100%);
    padding:22px;
    border:1px solid rgba(255,255,255,.45);
    border-radius:24px;
    background:linear-gradient(
        180deg,
        rgba(255,255,255,.86),
        rgba(248,250,252,.72)
    );
    backdrop-filter:blur(24px);
    -webkit-backdrop-filter:blur(24px);
    box-shadow:
        0 30px 70px rgba(15,23,42,.28),
        inset 0 1px 0 rgba(255,255,255,.82);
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
    background:rgba(254,226,226,.92);
    font-size:22px;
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
    background:rgba(255,255,255,.84);
    border:1px solid rgba(148,163,184,.25);
}

.glass-confirm{
    color:#fff;
    background:linear-gradient(135deg,#ef4444,#b91c1c);
    box-shadow:0 10px 22px rgba(239,68,68,.24);
}

.empty-state{
    padding:55px 20px;
    text-align:center;
    color:#64748b;
}

@media(max-width:700px){

    .file-name{
        max-width:180px;
    }

    .glass-dialog{
        padding:18px;
        border-radius:20px;
    }

    .glass-actions{
        flex-direction:column;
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

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>
            <h2 class="mb-1">
                <i class="fa-solid fa-broom text-danger"></i>
                Orphan Photo Cleanup
            </h2>

            <div class="text-muted small">
                केवल वही image files दिखाई जा रही हैं जो current student photo
                या photo history से linked नहीं हैं।
            </div>
        </div>

        <a
            href="photo_storage.php"
            class="btn btn-secondary"
        >
            <i class="fa-solid fa-arrow-left"></i>
            Photo Storage
        </a>

    </div>

    <div class="card cleanup-card mb-4">
        <div class="card-body">

            <div class="row g-3">

                <div class="col-md-4">
                    <div class="text-muted small">
                        Orphan Files
                    </div>
                    <div class="fs-3 fw-bold">
                        <?php echo count($orphanFiles); ?>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="text-muted small">
                        Storage
                    </div>
                    <div class="fs-3 fw-bold">
                        <?php echo h(formatBytes($totalBytes)); ?>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="text-muted small">
                        Safety
                    </div>
                    <div class="fs-6 fw-bold text-success mt-2">
                        <i class="fa-solid fa-shield-halved"></i>
                        Linked photos सुरक्षित
                    </div>
                </div>

            </div>

        </div>
    </div>

    <div class="card cleanup-card">

        <div class="card-header bg-dark text-white">
            <h5 class="mb-0">
                <i class="fa-solid fa-file-circle-xmark"></i>
                Unlinked Image Files
            </h5>
        </div>

        <div class="card-body">

            <?php if (empty($orphanFiles)): ?>

                <div class="empty-state">

                    <i class="fa-solid fa-circle-check fa-3x mb-3 text-success"></i>

                    <h5>
                        कोई orphan photo नहीं मिली।
                    </h5>

                    <p class="mb-0">
                        Photo storage साफ है।
                    </p>

                </div>

            <?php else: ?>

                <div class="cleanup-toolbar mb-3">

                    <div class="d-flex align-items-center gap-2 flex-wrap">

                        <input
                            type="checkbox"
                            id="selectAllOrphans"
                            class="cleanup-select"
                        >

                        <label
                            for="selectAllOrphans"
                            class="mb-0"
                            style="font-weight:900;cursor:pointer;"
                        >
                            सभी Orphan Photos चुनें
                        </label>

                        <span
                            id="selectedCount"
                            class="text-muted small fw-bold"
                        >
                            0 चयनित
                        </span>

                    </div>

                    <button
                        type="button"
                        id="deleteSelectedBtn"
                        class="cleanup-delete-btn"
                        disabled
                    >
                        <i class="fa-solid fa-trash"></i>
                        चयनित Files Delete करें
                    </button>

                </div>

                <form
                    id="orphanDeleteForm"
                    action="delete_orphan_photos.php"
                    method="POST"
                >

                    <div class="table-responsive">

                        <table class="table table-hover align-middle mb-0">

                            <thead class="table-light">

                                <tr>

                                    <th style="width:55px;"></th>

                                    <th>#</th>

                                    <th>File</th>

                                    <th class="text-end">
                                        Size
                                    </th>

                                </tr>

                            </thead>

                            <tbody>

                            <?php foreach ($orphanFiles as $index => $file): ?>

                                <tr class="file-row">

                                    <td>

                                        <input
                                            type="checkbox"
                                            class="cleanup-select orphan-check"
                                            name="files[]"
                                            value="<?php echo h($file['name']); ?>"
                                        >

                                    </td>

                                    <td>
                                        <?php echo $index + 1; ?>
                                    </td>

                                    <td>
                                        <div class="file-name">
                                            <?php echo h($file['name']); ?>
                                        </div>
                                    </td>

                                    <td class="text-end">
                                        <?php
                                        echo h(
                                            formatBytes(
                                                $file['size']
                                            )
                                        );
                                        ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                </form>

            <?php endif; ?>

        </div>

    </div>

</div>

</div>

<!-- Premium glass confirmation modal -->

<div
    class="glass-modal"
    id="cleanupConfirmModal"
    aria-hidden="true"
>

    <div
        class="glass-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="cleanupModalTitle"
    >

        <div class="glass-icon">
            <i class="fa-solid fa-broom"></i>
        </div>

        <h3
            class="glass-title"
            id="cleanupModalTitle"
        >
            Files Delete करें?
        </h3>

        <p
            class="glass-text"
            id="cleanupModalText"
        >
            चयनित orphan files permanently delete होंगी।
        </p>

        <div class="glass-actions">

            <button
                type="button"
                class="glass-btn glass-cancel"
                id="cleanupCancelBtn"
            >
                रद्द करें
            </button>

            <button
                type="button"
                class="glass-btn glass-confirm"
                id="cleanupConfirmBtn"
            >
                हाँ, Delete करें
            </button>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>

(function(){

    const all = document.getElementById('selectAllOrphans');
    const items = () => Array.from(
        document.querySelectorAll('.orphan-check')
    );

    const count = document.getElementById('selectedCount');
    const deleteBtn = document.getElementById('deleteSelectedBtn');
    const form = document.getElementById('orphanDeleteForm');

    const modal = document.getElementById('cleanupConfirmModal');
    const modalText = document.getElementById('cleanupModalText');
    const cancel = document.getElementById('cleanupCancelBtn');
    const confirm = document.getElementById('cleanupConfirmBtn');

    function refresh(){

        const checked = items().filter(
            checkbox => checkbox.checked
        );

        count.textContent =
            checked.length + ' चयनित';

        deleteBtn.disabled =
            checked.length === 0;

        if(all){

            all.checked =
                items().length > 0 &&
                checked.length === items().length;

            all.indeterminate =
                checked.length > 0 &&
                checked.length < items().length;
        }

        document.querySelectorAll('.file-row').forEach(function(row){

            const checkbox =
                row.querySelector('.orphan-check');

            row.classList.toggle(
                'selected',
                !!checkbox && checkbox.checked
            );

        });

    }

    function openModal(){

        const number = items().filter(
            checkbox => checkbox.checked
        ).length;

        modalText.textContent =
            number +
            ' orphan image files permanently delete होने वाली हैं। ' +
            'क्या आप जारी रखना चाहते हैं?';

        modal.classList.add('show');
        modal.setAttribute('aria-hidden','false');

        document.body.style.overflow='hidden';

        setTimeout(() => confirm.focus(), 30);
    }

    function closeModal(){

        modal.classList.remove('show');
        modal.setAttribute('aria-hidden','true');

        document.body.style.overflow='';

    }

    if(all){

        all.addEventListener('change',function(){

            items().forEach(
                checkbox => checkbox.checked = all.checked
            );

            refresh();

        });

    }

    items().forEach(function(checkbox){

        checkbox.addEventListener(
            'change',
            refresh
        );

    });

    if(deleteBtn){

        deleteBtn.addEventListener(
            'click',
            function(){

                if(items().some(
                    checkbox => checkbox.checked
                )){
                    openModal();
                }

            }
        );

    }

    cancel.addEventListener(
        'click',
        closeModal
    );

    confirm.addEventListener(
        'click',
        function(){

            closeModal();

            deleteBtn.disabled = true;
            deleteBtn.innerHTML =
                '<i class="fa-solid fa-spinner fa-spin"></i> Delete हो रहा है...';

            form.submit();

        }
    );

    modal.addEventListener(
        'click',
        function(event){

            if(event.target === modal){
                closeModal();
            }

        }
    );

    document.addEventListener(
        'keydown',
        function(event){

            if(
                event.key === 'Escape' &&
                modal.classList.contains('show')
            ){
                closeModal();
            }

        }
    );

    refresh();

})();

</script>

</body>
</html>
