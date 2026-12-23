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

/* =========================================================
   PHOTO HISTORY TABLE
========================================================= */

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

/* =========================================================
   SUMMARY
========================================================= */

$totalHistoryPhotos = 0;
$totalStorageBytes = 0;
$totalStudentsWithHistory = 0;

try {

    $totalHistoryPhotos = (int)$conn->query("
        SELECT COUNT(*)
        FROM student_photo_history
    ")->fetchColumn();

    $totalStudentsWithHistory = (int)$conn->query("
        SELECT COUNT(DISTINCT student_id)
        FROM student_photo_history
    ")->fetchColumn();

    $storageStmt = $conn->query("
        SELECT photo
        FROM student_photo_history
    ");

    if ($storageStmt) {

        while ($row = $storageStmt->fetch(PDO::FETCH_ASSOC)) {

            $file = "../../uploads/students/" . basename((string)$row['photo']);

            if (is_file($file)) {

                $size = filesize($file);

                if ($size !== false) {
                    $totalStorageBytes += (int)$size;
                }
            }
        }
    }

} catch (Throwable $e) {

    $totalHistoryPhotos = 0;
    $totalStudentsWithHistory = 0;
    $totalStorageBytes = 0;
}

/* =========================================================
   STUDENT-WISE STORAGE
========================================================= */

$students = [];

try {

    $stmt = $conn->query("
        SELECT
            s.id AS student_id,
            s.student_name,
            s.admission_no,
            s.class,
            s.section,
            s.photo AS current_photo,
            COUNT(sph.id) AS photo_count
        FROM students s
        LEFT JOIN student_photo_history sph
            ON sph.student_id = s.id
        GROUP BY
            s.id,
            s.student_name,
            s.admission_no,
            s.class,
            s.section,
            s.photo
        ORDER BY
            photo_count DESC,
            s.student_name ASC
    ");

    $students = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

} catch (Throwable $e) {

    $students = [];
}

/*
 * Calculate actual storage for each student.
 * Doing this after the grouped query keeps the SQL compatible
 * with older MySQL configurations.
 */
foreach ($students as &$student) {

    $student['storage_bytes'] = 0;

    try {

        $photoStmt = $conn->prepare("
            SELECT photo
            FROM student_photo_history
            WHERE student_id = ?
        ");

        $photoStmt->execute([(int)$student['student_id']]);

        while ($photo = $photoStmt->fetch(PDO::FETCH_ASSOC)) {

            $file = "../../uploads/students/" . basename((string)$photo['photo']);

            if (is_file($file)) {

                $size = filesize($file);

                if ($size !== false) {
                    $student['storage_bytes'] += (int)$size;
                }
            }
        }

    } catch (Throwable $e) {
        $student['storage_bytes'] = 0;
    }
}

unset($student);

/* =========================================================
   ORPHAN PHOTO SCANNER
   Finds files inside uploads/students that are not referenced
   by the current students table or photo history.
========================================================= */

$orphanFiles = [];
$orphanStorageBytes = 0;

try {

    $studentsPhotoSet = [];
    $historyPhotoSet = [];

    $currentPhotoStmt = $conn->query("
        SELECT photo
        FROM students
        WHERE photo IS NOT NULL AND TRIM(photo) <> ''
    ");

    if ($currentPhotoStmt) {
        while ($row = $currentPhotoStmt->fetch(PDO::FETCH_ASSOC)) {
            $name = basename((string)$row['photo']);
            if ($name !== '') {
                $studentsPhotoSet[$name] = true;
            }
        }
    }

    $historyPhotoStmt = $conn->query("
        SELECT photo
        FROM student_photo_history
        WHERE photo IS NOT NULL AND TRIM(photo) <> ''
    ");

    if ($historyPhotoStmt) {
        while ($row = $historyPhotoStmt->fetch(PDO::FETCH_ASSOC)) {
            $name = basename((string)$row['photo']);
            if ($name !== '') {
                $historyPhotoSet[$name] = true;
            }
        }
    }

    $photoDirectory = realpath(__DIR__ . "/../../uploads/students");

    if ($photoDirectory && is_dir($photoDirectory)) {

        $allowedExtensions = [
            'jpg','jpeg','png','webp','gif'
        ];

        $files = scandir($photoDirectory);

        if ($files !== false) {

            foreach ($files as $fileName) {

                if ($fileName === '.' || $fileName === '..') {
                    continue;
                }

                $fullPath = $photoDirectory . DIRECTORY_SEPARATOR . $fileName;

                if (!is_file($fullPath)) {
                    continue;
                }

                $extension = strtolower(
                    pathinfo($fileName, PATHINFO_EXTENSION)
                );

                if (!in_array($extension, $allowedExtensions, true)) {
                    continue;
                }

                /*
                 * A file is an orphan only if it is referenced
                 * by neither current student photo nor history.
                 */
                if (
                    isset($studentsPhotoSet[$fileName]) ||
                    isset($historyPhotoSet[$fileName])
                ) {
                    continue;
                }

                $size = filesize($fullPath);

                if ($size === false) {
                    $size = 0;
                }

                $orphanFiles[] = [
                    'name' => $fileName,
                    'size' => (int)$size
                ];

                $orphanStorageBytes += (int)$size;
            }
        }
    }

    usort(
        $orphanFiles,
        function($a, $b) {
            return $b['size'] <=> $a['size'];
        }
    );

} catch (Throwable $e) {

    $orphanFiles = [];
    $orphanStorageBytes = 0;
}


?>
<!doctype html>
<html lang="hi">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>Photo Storage Management</title>

<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>

<link
    rel="stylesheet"
    href="../assets/css/admin.css"
>

<style>

body{
    background:#f4f7fb;
}

.storage-card{
    border:0;
    border-radius:18px;
    box-shadow:0 10px 28px rgba(15,23,42,.08);
}

.stat-icon{
    width:44px;
    height:44px;
    display:flex;
    align-items:center;
    justify-content:center;
    border-radius:13px;
    color:#fff;
    font-size:18px;
}

.student-photo{
    width:48px;
    height:48px;
    object-fit:cover;
    border-radius:12px;
    border:2px solid #e5e7eb;
}

.count-badge{
    min-width:34px;
    padding:5px 9px;
    border-radius:999px;
    background:#7c3aed;
    color:#fff;
    font-size:11px;
    font-weight:900;
    text-align:center;
}

.storage-value{
    color:#334155;
    font-size:12px;
    font-weight:800;
}

.student-link{
    color:#0f172a;
    text-decoration:none;
    font-weight:800;
}

.student-link:hover{
    color:#2563eb;
}

.small-muted{
    color:#64748b;
    font-size:11px;
}

.empty-state{
    padding:55px 20px;
    text-align:center;
    color:#64748b;
}

.table > :not(caption) > * > *{
    vertical-align:middle;
}

.orphan-card{
    border:1px solid #fecaca;
    background:linear-gradient(135deg,#fff1f2,#fff);
}

.orphan-icon{
    width:44px;
    height:44px;
    display:flex;
    align-items:center;
    justify-content:center;
    border-radius:13px;
    color:#fff;
    background:#dc2626;
    box-shadow:0 7px 16px rgba(220,38,38,.22);
}

.orphan-title{
    color:#991b1b;
    font-weight:900;
}

.orphan-sub{
    color:#7f1d1d;
    font-size:12px;
}

.orphan-table th{
    white-space:nowrap;
}

.orphan-file{
    max-width:320px;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
    font-family:monospace;
    font-size:12px;
}

@media(max-width:700px){

    .orphan-file{
        max-width:180px;
    }

}

/* =========================================================
   STUDENT SEARCH / FILTER
   ========================================================= */

.student-filter-toolbar{
    display:flex;
    align-items:end;
    gap:12px;
    flex-wrap:wrap;
    padding:14px;
    margin-bottom:16px;
    border:1px solid #e5e7eb;
    border-radius:16px;
    background:#fff;
    box-shadow:0 8px 22px rgba(15,23,42,.05);
}

.student-filter-field{
    min-width:180px;
    flex:1 1 220px;
}

.student-filter-field.search-field{
    flex:2 1 320px;
}

.student-filter-label{
    display:block;
    margin-bottom:6px;
    color:#475569;
    font-size:11px;
    font-weight:900;
}

.student-filter-input,
.student-filter-select{
    width:100%;
    min-height:42px;
    border:1px solid #dbe3ee;
    border-radius:12px;
    padding:9px 12px;
    background:#fff;
    color:#0f172a;
    outline:none;
}

.student-filter-input:focus,
.student-filter-select:focus{
    border-color:#2563eb;
    box-shadow:0 0 0 3px rgba(37,99,235,.10);
}

.student-filter-reset{
    min-height:42px;
    border:0;
    border-radius:12px;
    padding:9px 14px;
    background:#0f172a;
    color:#fff;
    font-weight:900;
}

.student-filter-meta{
    margin-left:auto;
    color:#64748b;
    font-size:12px;
    font-weight:800;
    white-space:nowrap;
}

.student-row-hidden{
    display:none !important;
}

.student-no-results{
    display:none;
    padding:40px 20px;
    text-align:center;
    color:#64748b;
}

.student-no-results.show{
    display:block;
}

@media(max-width:700px){

    .student-filter-toolbar{
        align-items:stretch;
    }

    .student-filter-field,
    .student-filter-field.search-field{
        flex:1 1 100%;
        min-width:0;
    }

    .student-filter-meta{
        margin-left:0;
        width:100%;
    }

}
</style>

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid mt-4">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>
            <h2 class="mb-1">
                <i class="fa-solid fa-hard-drive text-primary"></i>
                Photo Storage
            </h2>

            <div class="small-muted">
                सबसे ज्यादा पुरानी photos वाले students ऊपर हैं।
            </div>
        </div>

        <a
            href="../students/index.php"
            class="btn btn-secondary"
        >
            <i class="fa-solid fa-users"></i>
            Students
        </a>

    </div>

    <div class="row g-3 mb-4">

        <div class="col-md-4">

            <div class="card storage-card h-100">

                <div class="card-body d-flex align-items-center gap-3">

                    <div
                        class="stat-icon"
                        style="background:#2563eb;"
                    >
                        <i class="fa-solid fa-images"></i>
                    </div>

                    <div>

                        <div class="small-muted">
                            पुरानी Photos
                        </div>

                        <div class="fs-4 fw-bold">
                            <?php echo (int)$totalHistoryPhotos; ?>
                        </div>

                    </div>

                </div>

            </div>

        </div>

        <div class="col-md-4">

            <div class="card storage-card h-100">

                <div class="card-body d-flex align-items-center gap-3">

                    <div
                        class="stat-icon"
                        style="background:#7c3aed;"
                    >
                        <i class="fa-solid fa-user-group"></i>
                    </div>

                    <div>

                        <div class="small-muted">
                            Students जिनकी History है
                        </div>

                        <div class="fs-4 fw-bold">
                            <?php echo (int)$totalStudentsWithHistory; ?>
                        </div>

                    </div>

                </div>

            </div>

        </div>

        <div class="col-md-4">

            <div class="card storage-card h-100">

                <div class="card-body d-flex align-items-center gap-3">

                    <div
                        class="stat-icon"
                        style="background:#16a34a;"
                    >
                        <i class="fa-solid fa-database"></i>
                    </div>

                    <div>

                        <div class="small-muted">
                            History Storage
                        </div>

                        <div class="fs-4 fw-bold">
                            <?php echo h(formatBytes($totalStorageBytes)); ?>
                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

    <?php if (!empty($orphanFiles)): ?>

        <div class="card storage-card orphan-card mb-4">

            <div class="card-body">

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

                    <div class="d-flex align-items-center gap-3">

                        <div class="orphan-icon">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        </div>

                        <div>
                            <div class="orphan-title">
                                Orphan Photos मिली हैं
                            </div>

                            <div class="orphan-sub">
                                ये files students/photo history से linked नहीं हैं।
                            </div>
                        </div>

                    </div>

                    <div class="text-end">

                        <div class="fw-bold fs-5">
                            <?php echo count($orphanFiles); ?> Files
                        </div>

                        <div class="small-muted">
                            <?php echo h(formatBytes($orphanStorageBytes)); ?>
                        </div>

                    </div>

                </div>

            </div>

            <div class="table-responsive">

                <table class="table table-sm table-hover mb-0 orphan-table">

                    <thead class="table-light">

                        <tr>
                            <th>#</th>
                            <th>File</th>
                            <th class="text-end">Size</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php foreach ($orphanFiles as $orphanIndex => $orphan): ?>

                        <tr>

                            <td>
                                <?php echo $orphanIndex + 1; ?>
                            </td>

                            <td>
                                <div class="orphan-file">
                                    <?php echo h($orphan['name']); ?>
                                </div>
                            </td>

                            <td class="text-end">
                                <?php
                                echo h(
                                    formatBytes(
                                        $orphan['size']
                                    )
                                );
                                ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <div class="card-body border-top">

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

                    <div class="small-muted">
                        Delete करने से पहले files की सूची और size verify कर लेना।
                    </div>

                    <a
                        href="photo_orphan_cleanup.php"
                        class="btn btn-danger"
                    >
                        <i class="fa-solid fa-broom"></i>
                        Orphan Photos Manage करें
                    </a>

                </div>

            </div>

        </div>

    <?php endif; ?>

    <!-- =========================================================
         STUDENT SEARCH / FILTER
         Client-side only; existing PHP/SQL flow remains unchanged.
         ========================================================= -->
    <div class="student-filter-toolbar">

        <div class="student-filter-field search-field">
            <label
                for="studentSearchInput"
                class="student-filter-label"
            >
                Search Student
            </label>

            <input
                type="search"
                id="studentSearchInput"
                class="student-filter-input"
                placeholder="नाम, Admission No. या Student ID से खोजें..."
                autocomplete="off"
            >
        </div>

        <div class="student-filter-field">
            <label
                for="studentClassFilter"
                class="student-filter-label"
            >
                Class
            </label>

            <select
                id="studentClassFilter"
                class="student-filter-select"
            >
                <option value="">All Classes</option>
            </select>
        </div>

        <div class="student-filter-field">
            <label
                for="studentHistoryFilter"
                class="student-filter-label"
            >
                Photo History
            </label>

            <select
                id="studentHistoryFilter"
                class="student-filter-select"
            >
                <option value="">All Students</option>
                <option value="with-history">History Available</option>
                <option value="no-history">No History</option>
            </select>
        </div>

        <div class="student-filter-field">
            <label
                for="studentStorageSort"
                class="student-filter-label"
            >
                Storage Used
            </label>

            <select
                id="studentStorageSort"
                class="student-filter-select"
            >
                <option value="">Default Order</option>
                <option value="high">Highest Storage First</option>
                <option value="low">Lowest Storage First</option>
            </select>
        </div>

        <button
            type="button"
            id="studentFilterReset"
            class="student-filter-reset"
        >
            Reset
        </button>

        <div
            id="studentFilterMeta"
            class="student-filter-meta"
            aria-live="polite"
        >
            सभी students
        </div>

    </div>

    <div class="card storage-card">

        <div class="card-header bg-dark text-white">

            <div class="d-flex justify-content-between align-items-center">

                <h5 class="mb-0">
                    <i class="fa-solid fa-ranking-star"></i>
                    Student-wise Photo Storage
                </h5>

                <span class="small">
                    <?php echo count($students); ?> Students
                </span>

            </div>

        </div>

        <div class="card-body p-0">

            <?php if (empty($students)): ?>

                <div class="empty-state">

                    <i class="fa-regular fa-images fa-3x mb-3"></i>

                    <h5>
                        अभी कोई Photo History उपलब्ध नहीं है।
                    </h5>

                    <p class="mb-0">
                        Student की photo बदलने पर पुरानी photo यहाँ दिखाई देगी।
                    </p>

                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover mb-0">

                        <thead class="table-light">

                            <tr>

                                <th style="width:70px;">
                                    #
                                </th>

                                <th>
                                    Student
                                </th>

                                <th>
                                    Admission No.
                                </th>

                                <th>
                                    Class
                                </th>

                                <th class="text-center">
                                    Old Photos
                                </th>

                                <th class="text-end">
                                    Storage
                                </th>

                                <th class="text-end">
                                    Action
                                </th>

                            </tr>

                        </thead>

                        <tbody>

                        <?php foreach ($students as $index => $item): ?>

                            <?php
                                $currentPhoto =
                                    "../../uploads/students/default.png";

                                if (!empty($item['current_photo'])) {

                                    $candidate =
                                        "../../uploads/students/" .
                                        basename((string)$item['current_photo']);

                                    if (is_file($candidate)) {
                                        $currentPhoto = $candidate;
                                    }
                                }

                                $classText =
                                    trim((string)($item['class'] ?? ''));

                                if (!empty($item['section'])) {
                                    $classText .=
                                        " - " .
                                        trim((string)$item['section']);
                                }
                            ?>

                            <tr
                                class="student-storage-row"
                                data-student-name="<?php echo h(strtolower((string)($item['student_name'] ?? ''))); ?>"
                                data-admission-no="<?php echo h(strtolower((string)($item['admission_no'] ?? ''))); ?>"
                                data-student-id="<?php echo (int)$item['student_id']; ?>"
                                data-class="<?php echo h(strtolower(trim((string)($item['class'] ?? '')))); ?>"
                                data-history-count="<?php echo (int)$item['photo_count']; ?>"
                                data-storage-bytes="<?php echo (int)($item['storage_bytes'] ?? 0); ?>"
                            >

                                <td class="text-muted">
                                    <?php echo $index + 1; ?>
                                </td>

                                <td>

                                    <div class="d-flex align-items-center gap-3">

                                        <img
                                            src="<?php echo h($currentPhoto); ?>"
                                            class="student-photo"
                                            alt="Student"
                                            loading="lazy"
                                        >

                                        <div>

                                            <a
                                                href="photo_history.php?student_id=<?php echo (int)$item['student_id']; ?>"
                                                class="student-link"
                                            >
                                                <?php echo h($item['student_name']); ?>
                                            </a>

                                            <div class="small-muted">
                                                Student ID:
                                                #<?php echo (int)$item['student_id']; ?>
                                            </div>

                                        </div>

                                    </div>

                                </td>

                                <td>
                                    <?php echo h($item['admission_no']); ?>
                                </td>

                                <td>
                                    <?php echo h($classText); ?>
                                </td>

                                <td class="text-center">

                                    <span class="count-badge">
                                        <?php echo (int)$item['photo_count']; ?>
                                    </span>

                                </td>

                                <td class="text-end">

                                    <span class="storage-value">
                                        <?php
                                        echo h(
                                            formatBytes(
                                                $item['storage_bytes']
                                            )
                                        );
                                        ?>
                                    </span>

                                </td>

                                <td class="text-end">

                                    <a
                                        href="photo_history.php?student_id=<?php echo (int)$item['student_id']; ?>"
                                        class="btn btn-primary btn-sm"
                                    >
                                        <i class="fa-solid fa-images"></i>
                                        Manage
                                    </a>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <div
                    id="studentNoResults"
                    class="student-no-results"
                >
                    <i class="fa-solid fa-magnifying-glass fa-2x mb-3"></i>
                    <div class="fw-bold mb-1">
                        कोई matching student नहीं मिला।
                    </div>
                    <div class="small">
                        Search या filter बदलकर फिर कोशिश करें।
                    </div>
                </div>

            <?php endif; ?>

        </div>

    </div>

</div>

</div>

<script>
(function(){

    const searchInput =
        document.getElementById('studentSearchInput');

    const classFilter =
        document.getElementById('studentClassFilter');

    const historyFilter =
        document.getElementById('studentHistoryFilter');

    const storageSort =
        document.getElementById('studentStorageSort');

    const tableBody =
        document.querySelector(
            '.student-storage-row'
        )?.closest('tbody') || null;

    const resetBtn =
        document.getElementById('studentFilterReset');

    const meta =
        document.getElementById('studentFilterMeta');

    const noResults =
        document.getElementById('studentNoResults');

    const rows =
        Array.from(
            document.querySelectorAll('.student-storage-row')
        );

    const originalRowOrder =
        rows.slice();

    if(
        !searchInput ||
        !classFilter ||
        !historyFilter ||
        !resetBtn ||
        !meta
    ){
        return;
    }

    /* Build unique class options from the already-rendered rows. */
    const classes = Array.from(
        new Set(
            rows
                .map(function(row){
                    return (
                        row.dataset.class ||
                        ''
                    ).trim();
                })
                .filter(Boolean)
        )
    ).sort(function(a,b){
        return a.localeCompare(
            b,
            undefined,
            {numeric:true, sensitivity:'base'}
        );
    });

    classes.forEach(function(className){

        const option =
            document.createElement('option');

        option.value = className;
        option.textContent =
            className.replace(/\b\w/g,function(letter){
                return letter.toUpperCase();
            });

        classFilter.appendChild(option);
    });

    function applyStudentFilters(){

        const search =
            searchInput.value
                .trim()
                .toLowerCase();

        const selectedClass =
            classFilter.value
                .trim()
                .toLowerCase();

        const historyMode =
            historyFilter.value;

        let visible = 0;

        rows.forEach(function(row){

            const studentName =
                (row.dataset.studentName || '')
                    .toLowerCase();

            const admissionNo =
                (row.dataset.admissionNo || '')
                    .toLowerCase();

            const studentId =
                (row.dataset.studentId || '')
                    .toLowerCase();

            const rowClass =
                (row.dataset.class || '')
                    .toLowerCase();

            const historyCount =
                parseInt(
                    row.dataset.historyCount || '0',
                    10
                );

            const matchesSearch =
                search === '' ||
                studentName.includes(search) ||
                admissionNo.includes(search) ||
                studentId.includes(search);

            const matchesClass =
                selectedClass === '' ||
                rowClass === selectedClass;

            const matchesHistory =
                historyMode === '' ||
                (
                    historyMode === 'with-history' &&
                    historyCount > 0
                ) ||
                (
                    historyMode === 'no-history' &&
                    historyCount === 0
                );

            const show =
                matchesSearch &&
                matchesClass &&
                matchesHistory;

            row.classList.toggle(
                'student-row-hidden',
                !show
            );

            if(show){
                visible++;
            }
        });

        /*
         * Storage sorting is applied only when requested.
         * Existing default order remains unchanged.
         */
        if(storageSort && tableBody){

            const mode = storageSort.value;

            if(mode === 'high' || mode === 'low'){

                const sortedRows = rows.slice().sort(
                    function(a,b){

                        const aStorage =
                            parseInt(
                                a.dataset.storageBytes || '0',
                                10
                            );

                        const bStorage =
                            parseInt(
                                b.dataset.storageBytes || '0',
                                10
                            );

                        if(mode === 'high'){
                            return bStorage - aStorage;
                        }

                        return aStorage - bStorage;
                    }
                );

                sortedRows.forEach(function(row){
                    tableBody.appendChild(row);
                });

            }else{

                originalRowOrder.forEach(function(row){
                    tableBody.appendChild(row);
                });
            }
        }

        const total = rows.length;

        meta.textContent =
            visible + ' / ' + total + ' students';

        if(noResults){
            noResults.classList.toggle(
                'show',
                total > 0 && visible === 0
            );
        }
    }

    searchInput.addEventListener(
        'input',
        applyStudentFilters
    );

    classFilter.addEventListener(
        'change',
        applyStudentFilters
    );

    historyFilter.addEventListener(
        'change',
        applyStudentFilters
    );

    if(storageSort){
        storageSort.addEventListener(
            'change',
            applyStudentFilters
        );
    }

    resetBtn.addEventListener(
        'click',
        function(){

            searchInput.value = '';
            classFilter.value = '';
            historyFilter.value = '';

            applyStudentFilters();

            searchInput.focus();
        }
    );

    applyStudentFilters();

})();
</script>

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>

</body>
</html>
