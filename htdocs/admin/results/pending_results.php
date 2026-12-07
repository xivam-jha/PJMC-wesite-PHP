
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header('Location:../login.php');
    exit;
}

require_once('../../config.php');

/* =========================================================
   RESULT GROUPS
========================================================= */
$stmt = $conn->query("
    SELECT
        result_name,
        COUNT(*) AS student_count,
        SUM(
            CASE
                WHEN COALESCE(is_live,0)=1 THEN 1
                ELSE 0
            END
        ) AS live_count,
        SUM(
            CASE
                WHEN COALESCE(is_live,0)=0 THEN 1
                ELSE 0
            END
        ) AS pending_count,
        MAX(exam_name) AS exam_name,
        MAX(total_marks) AS total_marks,
        MIN(created_at) AS created_at,
        MIN(id) AS first_id,
        MAX(id) AS last_id
    FROM results
    GROUP BY result_name
    ORDER BY MAX(id) DESC
");

$groups = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalGroups = count($groups);

$pending = 0;
$live = 0;
$partial = 0;

foreach ($groups as $g) {

    $studentCount = (int)$g['student_count'];
    $liveCount = (int)$g['live_count'];
    $pendingCount = (int)$g['pending_count'];

    if ($liveCount > 0 && $pendingCount > 0) {
        $partial++;
    } elseif ($pendingCount > 0) {
        $pending++;
    } else {
        $live++;
    }
}

/* =========================================================
   EXISTING STUDENTS PER RESULT GROUP
   Duplicate student add karne se rokne ke liye
========================================================= */
$existingStudents = [];

$existingStmt = $conn->query("
    SELECT result_name, student_id
    FROM results
    WHERE result_name IS NOT NULL
      AND TRIM(result_name) <> ''
");

while ($row = $existingStmt->fetch(PDO::FETCH_ASSOC)) {

    $resultName = (string)$row['result_name'];
    $studentId = (int)$row['student_id'];

    if (!isset($existingStudents[$resultName])) {
        $existingStudents[$resultName] = [];
    }

    $existingStudents[$resultName][] = $studentId;
}

/* =========================================================
   ESCAPE HELPER
========================================================= */
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">

<title>Result Approval</title>

<link
    rel="stylesheet"
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
>

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>

<link rel="stylesheet" href="premium.css">

<style>

/* =========================================================
   EXTRA PREMIUM CONTROLS
========================================================= */

.group-actions{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:10px;
}

.group-actions .btn{
    min-height:44px;
    border-radius:12px;
    font-weight:700;
}

.add-student-btn{
    color:#0369a1;
    background:#eff6ff;
    border:1px solid #bfdbfe;
}

.add-student-btn:hover{
    color:#075985;
    background:#dbeafe;
}

.edit-result-btn{
    color:#4338ca;
    background:#eef2ff;
    border:1px solid #c7d2fe;
}

.edit-result-btn:hover{
    color:#3730a3;
    background:#e0e7ff;
}

.publish-btn{
    min-height:46px;
    border-radius:12px;
    font-weight:800;
}

.modal-content{
    border:0;
    border-radius:22px;
    overflow:hidden;
    box-shadow:0 25px 80px rgba(15,23,42,.25);
}

.modal-header{
    border:0;
    color:#fff;
    padding:20px 22px;
    background:linear-gradient(135deg,#4f46e5,#7c3aed);
}

.modal-header .btn-close{
    filter:brightness(0) invert(1);
}

.modal-body{
    padding:22px;
}

.modal-footer{
    border:0;
    padding:15px 22px 22px;
}

.group-info-box{
    background:#f8fafc;
    border:1px solid #e5e7eb;
    border-radius:15px;
    padding:14px 15px;
    margin-bottom:15px;
}

.group-info-title{
    font-size:16px;
    font-weight:800;
    color:#111827;
}

.group-info-meta{
    font-size:13px;
    color:#64748b;
    margin-top:3px;
}

/* =========================================================
   CLASS FILTER
========================================================= */

.class-filter-wrap{
    margin-bottom:12px;
}

.class-filter-wrap label{
    display:block;
    font-size:12px;
    font-weight:700;
    color:#374151;
    margin-bottom:6px;
}

.class-filter-wrap select{
    width:100%;
    height:48px;
    border-radius:13px;
    border:1px solid #dbe2ea;
    padding:0 14px;
    background:#fff;
    outline:none;
}

.search-wrap{
    position:relative;
}

.search-wrap i{
    position:absolute;
    left:14px;
    top:50%;
    transform:translateY(-50%);
    color:#94a3b8;
}

.search-wrap input{
    height:48px;
    padding-left:42px;
    border-radius:13px;
}

.student-results-box{
    margin-top:12px;
    max-height:280px;
    overflow-y:auto;
    border:1px solid #e5e7eb;
    border-radius:14px;
}

.student-item{
    padding:13px 14px;
    background:#fff;
    border-bottom:1px solid #eef2f7;
    cursor:pointer;
    transition:.15s;
}

.student-item:last-child{
    border-bottom:0;
}

.student-item:hover{
    background:#f8fafc;
}

.student-item strong{
    color:#111827;
}

.student-item small{
    color:#64748b;
}

.selected-heading{
    font-weight:800;
    margin-top:18px;
    margin-bottom:10px;
}

.selected-empty{
    background:#f8fafc;
    border:1px dashed #cbd5e1;
    color:#64748b;
    padding:13px;
    border-radius:13px;
    text-align:center;
}

.selected-card{
    background:#fff;
    border:1px solid #e5e7eb;
    border-radius:15px;
    padding:13px;
    margin-bottom:10px;
}

.selected-top{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
}

.remove-student{
    width:32px;
    height:32px;
    border:0;
    border-radius:9px;
    background:#fee2e2;
    color:#b91c1c;
}

.student-details{
    font-size:13px;
    color:#64748b;
    margin-top:2px;
}

.form-control{
    border-radius:11px;
}

.form-label{
    font-size:12px;
    font-weight:700;
}

@media (max-width:767px){

    .group-actions{
        grid-template-columns:1fr;
    }

    .modal-body{
        padding:17px;
    }

}

</style>

</head>

<body>

<main class="container-page">

<!-- =======================================================
     HERO
======================================================= -->

<div class="hero">

    <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">

        <div>

            <h1>
                <i class="fa-solid fa-bullhorn me-2"></i>
                Result Approval
            </h1>

            <p>
                Review result groups, edit students and publish results to students.
            </p>

        </div>

        <a href="upload_result.php" class="btn btn-light">

            <i class="fa fa-plus me-1"></i>
            New Result

        </a>

    </div>

</div>


<!-- =======================================================
     STATISTICS
======================================================= -->

<div class="row g-3 mb-4">

    <div class="col-6 col-lg-3">

        <div class="card-premium stat-card">

            <div class="stat-icon">
                <i class="fa fa-layer-group"></i>
            </div>

            <div>
                <div class="stat-number">
                    <?php echo $totalGroups; ?>
                </div>

                <div class="stat-label">
                    Result Groups
                </div>
            </div>

        </div>

    </div>


    <div class="col-6 col-lg-3">

        <div class="card-premium stat-card">

            <div
                class="stat-icon"
                style="color:#d97706;background:#fffbeb"
            >

                <i class="fa fa-clock"></i>

            </div>

            <div>

                <div class="stat-number">
                    <?php echo $pending; ?>
                </div>

                <div class="stat-label">
                    Pending
                </div>

            </div>

        </div>

    </div>


    <div class="col-6 col-lg-3">

        <div class="card-premium stat-card">

            <div
                class="stat-icon"
                style="color:#059669;background:#ecfdf5"
            >

                <i class="fa fa-circle-check"></i>

            </div>

            <div>

                <div class="stat-number">
                    <?php echo $live; ?>
                </div>

                <div class="stat-label">
                    Live
                </div>

            </div>

        </div>

    </div>


    <div class="col-6 col-lg-3">

        <div class="card-premium stat-card">

            <div
                class="stat-icon"
                style="color:#7c3aed;background:#f5f3ff"
            >

                <i class="fa fa-shield-heart"></i>

            </div>

            <div>

                <div class="stat-number">
                    <?php echo $partial; ?>
                </div>

                <div class="stat-label">
                    Partially Published
                </div>

            </div>

        </div>

    </div>

</div>


<!-- =======================================================
     ALERTS
======================================================= -->

<?php if (isset($_GET['saved'])): ?>

<div class="alert alert-success">

    <i class="fa fa-circle-check me-2"></i>

    Results saved as pending.
    Students cannot see them yet.

</div>

<?php endif; ?>


<?php if (isset($_GET['published'])): ?>

<div class="alert alert-success">

    <i class="fa fa-bullhorn me-2"></i>

    The pending students of the result group are now live.

</div>

<?php endif; ?>


<?php if (isset($_GET['unpublished'])): ?>

<div class="alert alert-warning">

    <i class="fa fa-eye-slash me-2"></i>

    The result group has been unpublished and is hidden from students.

</div>

<?php endif; ?>


<?php if (isset($_GET['error'])): ?>

<div class="alert alert-danger">

    <i class="fa fa-triangle-exclamation me-2"></i>

    <?php echo e($_GET['error']); ?>

</div>

<?php endif; ?>


<!-- =======================================================
     EMPTY
======================================================= -->

<?php if (!$groups): ?>

<div class="card-premium empty">

    <i class="fa fa-folder-open fa-2x mb-3"></i>

    <h5>
        No result groups yet
    </h5>

    <p>
        Create a result group and add students to begin.
    </p>

    <a href="upload_result.php" class="btn btn-primary">
        Create Result
    </a>

</div>


<?php else: ?>


<!-- =======================================================
     RESULT GROUPS
======================================================= -->

<div class="row g-4">

<?php foreach ($groups as $g): ?>

<?php

$resultName = trim((string)$g['result_name']);

if ($resultName === '') {
    $resultName = 'Unnamed Result';
}

$count = (int)$g['student_count'];

$liveCount = (int)$g['live_count'];

$pendingCount = (int)$g['pending_count'];

$isLive = $liveCount > 0;

$isFullyLive = $count > 0 && $liveCount === $count;

$isPartial = $liveCount > 0 && $pendingCount > 0;

$percent = $count
    ? round(($liveCount / $count) * 100)
    : 0;

$existingIds = $existingStudents[$resultName] ?? [];

?>

<div class="col-lg-6">

<div class="card-premium group-card">


<!-- =====================================================
     GROUP HEADER
===================================================== -->

<div class="d-flex justify-content-between gap-3">

    <div>

        <div class="group-title">
            <?php echo e($resultName); ?>
        </div>

        <div class="mini-meta mt-1">

            <i class="fa fa-users me-1"></i>

            <?php echo $count; ?>
            students

            <?php if (!empty($g['exam_name'])): ?>

                <span class="mx-1">•</span>

                <i class="fa fa-book-open me-1"></i>

                <?php echo e($g['exam_name']); ?>

            <?php endif; ?>

        </div>

    </div>


    <!-- STATUS -->

    <?php if ($isFullyLive): ?>

        <span class="badge-soft badge-live">

            <i class="fa fa-circle-check"></i>
            LIVE

        </span>

    <?php elseif ($isPartial): ?>

        <span
            class="badge-soft"
            style="color:#1d4ed8;background:#eff6ff"
        >

            <i class="fa fa-clock"></i>
            PARTIAL

        </span>

    <?php else: ?>

        <span class="badge-soft badge-pending">

            <i class="fa fa-clock"></i>
            PENDING

        </span>

    <?php endif; ?>

</div>


<!-- =====================================================
     PUBLISH PROGRESS
===================================================== -->

<div class="mt-4 d-flex justify-content-between mini-meta">

    <span>
        Published students
    </span>

    <strong>
        <?php echo $liveCount; ?>
        /
        <?php echo $count; ?>
    </strong>

</div>


<div class="progress mt-2">

    <div
        class="progress-bar"
        style="width:<?php echo $percent; ?>%"
    ></div>

</div>


<!-- =====================================================
     EDIT / ADD BUTTONS
===================================================== -->

<div class="group-actions mt-4">

    <!-- EDIT EXISTING RESULT -->

    <a
        class="btn edit-result-btn"
        href="all_results.php?result_name=<?php echo urlencode($resultName); ?>"
    >

        <i class="fa fa-pen-to-square me-1"></i>

        Edit Result

    </a>


    <!-- ADD STUDENTS -->

    <button
        type="button"
        class="btn add-student-btn"
        data-bs-toggle="modal"
        data-bs-target="#addStudentModal"

        data-result-name="<?php echo e($resultName); ?>"

        data-exam-name="<?php echo e($g['exam_name'] ?? ''); ?>"

        data-total-marks="<?php echo e($g['total_marks'] ?? ''); ?>"
    >

        <i class="fa fa-user-plus me-1"></i>

        Add Students

    </button>

</div>


<!-- =====================================================
     VIEW / PUBLISH
===================================================== -->

<div class="actions mt-3">

    <a
        class="btn btn-outline-primary"
        href="all_results.php?result_name=<?php echo urlencode($resultName); ?>"
    >

        <i class="fa fa-eye me-1"></i>

        View Students

    </a>


    <?php if ($pendingCount > 0): ?>

    <!-- PUBLISH ONLY PENDING -->
    <form
        method="post"
        action="live_result.php"
        class="d-inline flex-grow-1"
        onsubmit="return confirm(
            'Publish pending students of this result group?'
        );"
    >

        <input
            type="hidden"
            name="result_name"
            value="<?php echo e($resultName); ?>"
        >

        <input
            type="hidden"
            name="action"
            value="publish"
        >

        <button
            type="submit"
            class="btn btn-success publish-btn w-100"
        >

            <i class="fa fa-bullhorn me-1"></i>

            LIVE
            <?php echo $pendingCount; ?>
            Pending

        </button>

    </form>

    <?php else: ?>


    <?php if ($isFullyLive): ?>

    <!-- UNPUBLISH -->

    <form
        method="post"
        action="live_result.php"
        class="d-inline flex-grow-1"
        onsubmit="return confirm(
            'Unpublish this result group? Students will no longer see it.'
        );"
    >

        <input
            type="hidden"
            name="result_name"
            value="<?php echo e($resultName); ?>"
        >

        <input
            type="hidden"
            name="action"
            value="unpublish"
        >

        <button
            type="submit"
            class="btn btn-outline-warning publish-btn w-100"
        >

            <i class="fa fa-eye-slash me-1"></i>

            UNPUBLISH

        </button>

    </form>

    <?php endif; ?>


    <?php endif; ?>

</div>

</div>

</div>


<?php endforeach; ?>

</div>

<?php endif; ?>


<!-- BACK -->

<div class="mt-4">

<a
    class="back-link"
    href="index.php"
>

    <i class="fa fa-arrow-left me-1"></i>

    Back to Result Management

</a>

</div>

</main>



<!-- =========================================================
     ADD STUDENTS MODAL
========================================================= -->

<div
    class="modal fade"
    id="addStudentModal"
    tabindex="-1"
    aria-hidden="true"
>

<div class="modal-dialog modal-lg modal-dialog-centered">

<div class="modal-content">


<!-- HEADER -->

<div class="modal-header">

<div>

<h5 class="modal-title fw-bold mb-1">

<i class="fa fa-user-plus me-1"></i>

Add Students

</h5>

<div style="font-size:13px;opacity:.88">

Add students to the existing Result Name.
They will remain Pending until published.

</div>

</div>


<button
    type="button"
    class="btn-close"
    data-bs-dismiss="modal"
></button>

</div>


<!-- FORM -->

<form
    method="post"
    action="save_result.php"
    enctype="multipart/form-data"
    id="addStudentForm"
>

<div class="modal-body">


<!-- RESULT INFO -->

<div class="group-info-box">

<div class="group-info-title" id="modalResultTitle">
-
</div>

<div class="group-info-meta" id="modalResultMeta">
-
</div>

</div>


<!-- HIDDEN VALUES -->

<input
    type="hidden"
    name="result_name"
    id="modal_result_name"
>

<input
    type="hidden"
    name="exam_name"
    id="modal_exam_name"
>

<input
    type="hidden"
    name="total_marks"
    id="modal_total_marks"
>


<!-- CLASS FILTER -->

<div class="class-filter-wrap">

<label for="studentClassFilter">
    <i class="fa fa-graduation-cap me-1"></i>
    Select Class
</label>

<select id="studentClassFilter">

    <option value="">All Classes</option>

    <?php
    try {

        $classStmt = $conn->query("
            SELECT DISTINCT class
            FROM students
            WHERE status='Active'
              AND approval_status='Approved'
              AND class IS NOT NULL
              AND TRIM(class) <> ''
            ORDER BY class ASC
        ");

        while ($classRow = $classStmt->fetch(PDO::FETCH_ASSOC)) {

            $className = trim((string)$classRow['class']);

            if ($className === '') {
                continue;
            }

            echo '<option value="' . e($className) . '">' .
                 e($className) .
                 '</option>';
        }

    } catch (Throwable $classError) {
        // Keep page working if class query fails.
    }
    ?>

</select>

</div>


<!-- SEARCH -->

<div class="search-wrap">

<i class="fa fa-search"></i>

<input
    type="text"
    id="studentSearch"
    class="form-control"
    placeholder="Search student name, father name or admission number..."
    autocomplete="off"
>

</div>


<!-- SEARCH RESULT -->

<div
    id="studentResults"
    class="student-results-box"
></div>


<!-- SELECTED -->

<div class="selected-heading">

<i class="fa fa-user-check me-1"></i>

Selected Students

</div>


<div id="selectedStudents">

<div class="selected-empty">

Search karke student select karein.

</div>

</div>


</div>


<!-- FOOTER -->

<div class="modal-footer">

<button
    type="button"
    class="btn btn-light rounded-3 px-4"
    data-bs-dismiss="modal"
>

Cancel

</button>


<button
    type="submit"
    class="btn btn-primary rounded-3 px-4"
    id="saveStudentsBtn"
>

<i class="fa fa-floppy-disk me-1"></i>

Add Students as Pending

</button>

</div>

</form>

</div>

</div>

</div>



<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>


<script>

/* =========================================================
   EXISTING STUDENT MAP FROM PHP
========================================================= */

const existingStudentMap =
<?php echo json_encode($existingStudents, JSON_UNESCAPED_UNICODE); ?>;


/* =========================================================
   DOM
========================================================= */

const addStudentModal =
    document.getElementById('addStudentModal');

const studentSearch =
    document.getElementById('studentSearch');

const studentClassFilter =
    document.getElementById('studentClassFilter');

const studentResults =
    document.getElementById('studentResults');

const selectedStudentsBox =
    document.getElementById('selectedStudents');

const modalResultName =
    document.getElementById('modal_result_name');

const modalExamName =
    document.getElementById('modal_exam_name');

const modalTotalMarks =
    document.getElementById('modal_total_marks');

const modalResultTitle =
    document.getElementById('modalResultTitle');

const modalResultMeta =
    document.getElementById('modalResultMeta');

const saveStudentsBtn =
    document.getElementById('saveStudentsBtn');


/* =========================================================
   CURRENT DATA
========================================================= */

let selectedStudents = {};

let currentExistingIds = [];

let searchTimer = null;


/* =========================================================
   OPEN MODAL
========================================================= */

document
    .querySelectorAll('[data-bs-target="#addStudentModal"]')
    .forEach(button => {

        button.addEventListener('click', function(){

            const resultName =
                this.getAttribute('data-result-name') || '';

            const examName =
                this.getAttribute('data-exam-name') || '';

            const totalMarks =
                this.getAttribute('data-total-marks') || '';


            modalResultName.value = resultName;
            modalExamName.value = examName;
            modalTotalMarks.value = totalMarks;


            modalResultTitle.textContent =
                resultName;


            modalResultMeta.textContent =
                examName
                +
                (
                    totalMarks
                    ? ' • Total Marks: ' + totalMarks
                    : ''
                );


            currentExistingIds =
                Array.isArray(existingStudentMap[resultName])
                ? existingStudentMap[resultName].map(Number)
                : [];


            selectedStudents = {};

            studentSearch.value = '';

            studentClassFilter.value = '';

            studentResults.innerHTML = '';

            renderSelectedStudents();

        });

    });


/* =========================================================
   SEARCH STUDENTS
========================================================= */

function searchStudents(){

    clearTimeout(searchTimer);

    const keyword =
        studentSearch.value.trim();

    const selectedClass =
        studentClassFilter.value.trim();

    if (keyword.length < 2 && selectedClass === '') {

        studentResults.innerHTML = '';

        return;
    }

    studentResults.innerHTML = `
        <div class="p-3 text-muted text-center">
            <i class="fa fa-spinner fa-spin me-1"></i>
            Searching...
        </div>
    `;

    searchTimer = setTimeout(function(){

        const url =
            'search_student.php?search='
            + encodeURIComponent(keyword)
            + '&class='
            + encodeURIComponent(selectedClass);

        fetch(url)

        .then(response => response.text())

        .then(html => {

            const wrapper =
                document.createElement('div');

            wrapper.innerHTML = html;

            const students =
                wrapper.querySelectorAll('.student-item');

            studentResults.innerHTML = '';

            let visible = 0;

            students.forEach(student => {

                const id =
                    parseInt(
                        student.getAttribute('data-id') || '0'
                    );

                if (!id) {
                    return;
                }

                if (currentExistingIds.includes(id)) {
                    return;
                }

                if (selectedStudents[id]) {
                    return;
                }

                const clone =
                    student.cloneNode(true);

                clone.addEventListener(
                    'click',
                    function(){

                        selectStudent(clone);

                    }
                );

                studentResults.appendChild(clone);

                visible++;

            });

            if (visible === 0) {

                studentResults.innerHTML = `
                    <div class="p-3 text-muted text-center">
                        <i class="fa fa-user-slash me-1"></i>
                        Is class/search ke hisaab se koi new student nahi mila.
                    </div>
                `;
            }

        })

        .catch(function(){

            studentResults.innerHTML = `
                <div class="p-3 text-danger text-center">
                    <i class="fa fa-triangle-exclamation me-1"></i>
                    Student search failed.
                </div>
            `;

        });

    }, 250);
}


studentSearch.addEventListener(
    'input',
    searchStudents
);


studentClassFilter.addEventListener(
    'change',
    searchStudents
);


/* =========================================================
   SELECT STUDENT
========================================================= */

function selectStudent(element)
{

    const id =
        parseInt(
            element.getAttribute('data-id') || '0'
        );


    if (!id) {
        return;
    }


    selectedStudents[id] = {

        id: id,

        name:
            element.getAttribute('data-name') || '',

        father:
            element.getAttribute('data-father') || '',

        admission:
            element.getAttribute('data-admission') || ''

    };


    renderSelectedStudents();


    studentSearch.value = '';

    studentResults.innerHTML = '';

}


/* =========================================================
   REMOVE STUDENT
========================================================= */

function removeStudent(id)
{

    delete selectedStudents[id];

    renderSelectedStudents();

}


/* =========================================================
   RENDER SELECTED
========================================================= */

function renderSelectedStudents()
{

    const ids =
        Object.keys(selectedStudents);


    if (!ids.length) {

        selectedStudentsBox.innerHTML = `
            <div class="selected-empty">
                Search karke student select karein.
            </div>
        `;

        saveStudentsBtn.disabled = true;

        return;
    }


    saveStudentsBtn.disabled = false;


    let html = '';


    ids.forEach(function(id, index){

        const student =
            selectedStudents[id];


        html += `

        <div class="selected-card">

            <div class="selected-top">

                <div>

                    <div class="fw-bold">
                        ${escapeHtml(student.name)}
                    </div>

                    <div class="student-details">
                        Father:
                        ${escapeHtml(student.father)}
                        &nbsp; • &nbsp;
                        Admission:
                        ${escapeHtml(student.admission)}
                    </div>

                </div>


                <button
                    type="button"
                    class="remove-student"
                    onclick="removeStudent(${id})"
                    title="Remove"
                >

                    <i class="fa fa-xmark"></i>

                </button>

            </div>


            <div class="row g-2 mt-1">

                <input
                    type="hidden"
                    name="students[${index}][id]"
                    value="${id}"
                >


                <div class="col-md-4">

                    <label class="form-label">
                        Marks
                    </label>

                    <input
                        type="number"
                        step="0.01"
                        min="0"
                        class="form-control"
                        name="students[${index}][marks]"
                        placeholder="Marks"
                        required
                    >

                </div>


                <div class="col-md-4">

                    <label class="form-label">
                        Rank
                    </label>

                    <input
                        type="number"
                        min="1"
                        class="form-control"
                        name="students[${index}][rank_position]"
                        placeholder="Rank"
                    >

                </div>


                <div class="col-md-4">

                    <label class="form-label">
                        Remarks
                    </label>

                    <input
                        type="text"
                        class="form-control"
                        name="students[${index}][remarks]"
                        placeholder="Remarks"
                    >

                </div>


                <div class="col-12">

                    <label class="form-label">
                        Answer Copy PDF
                    </label>

                    <input
                        type="file"
                        class="form-control"
                        name="answer_copy[${id}]"
                        accept=".pdf,application/pdf"
                    >

                </div>

            </div>

        </div>

        `;

    });


    selectedStudentsBox.innerHTML = html;

}


/* =========================================================
   ESCAPE HTML
========================================================= */

function escapeHtml(value)
{

    return String(value)

        .replace(/&/g, '&amp;')

        .replace(/</g, '&lt;')

        .replace(/>/g, '&gt;')

        .replace(/"/g, '&quot;')

        .replace(/'/g, '&#039;');

}


/* =========================================================
   FORM SUBMIT
========================================================= */

document
    .getElementById('addStudentForm')
    .addEventListener('submit', function(e){

        if (
            Object.keys(selectedStudents).length === 0
        ) {

            e.preventDefault();

            alert(
                'Kam se kam ek student select karein.'
            );

            return false;
        }


        saveStudentsBtn.disabled = true;

        saveStudentsBtn.innerHTML = `
            <i class="fa fa-spinner fa-spin me-1"></i>
            Saving...
        `;

    });


/* =========================================================
   MODAL CLOSE RESET
========================================================= */

addStudentModal.addEventListener(
    'hidden.bs.modal',
    function(){

        selectedStudents = {};

        studentSearch.value = '';

        studentClassFilter.value = '';

        studentResults.innerHTML = '';

        renderSelectedStudents();

    }
);

</script>

</body>
</html>