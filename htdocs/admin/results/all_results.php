<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header('Location:../login.php');
    exit;
}

require_once('../../config.php');


/* =========================================================
   FILTERS
========================================================= */

$class      = trim($_GET['class'] ?? '');
$search     = trim($_GET['search'] ?? '');
$resultName = trim($_GET['result_name'] ?? '');
$status     = trim($_GET['status'] ?? '');


/* =========================================================
   QUERY
========================================================= */

$sql = "
    SELECT
        r.*,
        s.student_name,
        s.father_name,
        s.admission_no,
        s.class
    FROM results r
    INNER JOIN students s
        ON s.id = r.student_id
    WHERE 1=1
";

$params = [];


/* =========================================================
   CLASS FILTER
========================================================= */

if ($class !== '') {

    $sql .= " AND s.class = ?";

    $params[] = $class;
}


/* =========================================================
   RESULT NAME FILTER
========================================================= */

if ($resultName !== '') {

    $sql .= " AND r.result_name = ?";

    $params[] = $resultName;
}


/* =========================================================
   LIVE / PENDING FILTER
========================================================= */

if ($status === 'live') {

    $sql .= "
        AND COALESCE(r.is_live,0) = 1
    ";

} elseif ($status === 'pending') {

    $sql .= "
        AND COALESCE(r.is_live,0) = 0
    ";
}


/* =========================================================
   SEARCH
========================================================= */

if ($search !== '') {

    $sql .= "
        AND (
            s.student_name LIKE ?
            OR s.father_name LIKE ?
            OR s.admission_no LIKE ?
            OR r.exam_name LIKE ?
            OR r.result_name LIKE ?
        )
    ";

    $like = '%' . $search . '%';

    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}


/* =========================================================
   ORDER
========================================================= */

$sql .= "
    ORDER BY r.id DESC
";


$stmt = $conn->prepare($sql);

$stmt->execute($params);


/* =========================================================
   HELPER
========================================================= */

function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

?>
<!doctype html>

<html lang="en">

<head>

<meta charset="utf-8">

<meta
    name="viewport"
    content="width=device-width,initial-scale=1"
>

<title>
    All Results
</title>


<link
    rel="stylesheet"
    href="
        https://cdn.jsdelivr.net/npm/
        bootstrap@5.3.3/dist/css/bootstrap.min.css
    "
>

<link
    rel="stylesheet"
    href="
        https://cdnjs.cloudflare.com/ajax/libs/
        font-awesome/6.7.2/css/all.min.css
    "
>

<link
    rel="stylesheet"
    href="premium.css"
>


<style>

/* =========================================================
   PAGE
========================================================= */

.page-heading{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:15px;
    flex-wrap:wrap;
}

.page-title{
    font-size:27px;
    font-weight:800;
    margin:0;
}


/* =========================================================
   FILTER CARD
========================================================= */

.filter-card{
    border-radius:20px;
}

.filter-card .form-select,
.filter-card .form-control{
    min-height:46px;
    border-radius:12px;
}


/* =========================================================
   RESULT TABLE
========================================================= */

.table-wrap{
    overflow-x:auto;
    -webkit-overflow-scrolling:touch;
}

.results-table{
    min-width:1050px;
}

.results-table th{
    white-space:nowrap;
    font-size:12px;
    font-weight:800;
}

.results-table td{
    font-size:13px;
    vertical-align:middle;
}

.student-name{
    font-weight:800;
}

.student-meta{
    font-size:11px;
    color:#64748b;
}

.result-name{
    max-width:220px;
    font-weight:800;
    word-break:break-word;
}

.exam-name{
    max-width:200px;
    word-break:break-word;
}


/* =========================================================
   STATUS
========================================================= */

.badge-live{
    color:#166534;
    background:#dcfce7;
}

.badge-pending{
    color:#92400e;
    background:#fef3c7;
}

.badge-pass{
    color:#166534;
    background:#dcfce7;
}

.badge-fail{
    color:#991b1b;
    background:#fee2e2;
}


/* =========================================================
   ACTION BUTTONS
========================================================= */

.action-buttons{
    display:flex;
    align-items:center;
    gap:8px;
    flex-wrap:nowrap;
    white-space:nowrap;
}

.action-btn{
    min-width:82px;
    height:38px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:6px;
    border-radius:11px;
    font-size:12px;
    font-weight:800;
    text-decoration:none !important;
    border:1px solid transparent;
    transition:all .18s ease;
    box-shadow:0 4px 12px rgba(15,23,42,.06);
}

.action-edit{
    color:#9a6700 !important;
    background:#fff7db !important;
    border-color:#f4d47b !important;
}

.action-edit:hover{
    background:#ffefb4 !important;
    transform:translateY(-1px);
}

.action-delete{
    color:#b42318 !important;
    background:#fff0ee !important;
    border-color:#f3b7b1 !important;
}

.action-delete:hover{
    background:#ffe0dc !important;
    transform:translateY(-1px);
}

.delete-all-card{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:14px;
    padding:12px 14px;
    margin-bottom:18px;
    border:1px solid #fecaca;
    border-radius:18px;
    background:linear-gradient(135deg,#fff7f6 0%,#fff 100%);
    box-shadow:0 10px 24px rgba(127,29,29,.07);
}

.delete-all-info{
    display:flex;
    align-items:center;
    gap:12px;
}

.delete-all-icon{
    width:42px;
    height:42px;
    border-radius:13px;
    display:flex;
    align-items:center;
    justify-content:center;
    background:#fee2e2;
    color:#b91c1c;
    flex:0 0 42px;
}

.delete-all-title{
    font-weight:900;
    color:#7f1d1d;
    margin-bottom:2px;
}

.delete-all-subtitle{
    font-size:12px;
    color:#991b1b;
}

.delete-all-btn{
    min-height:42px;
    border:0 !important;
    border-radius:12px !important;
    padding:0 16px !important;
    font-weight:900 !important;
    background:linear-gradient(135deg,#dc2626,#b91c1c) !important;
    box-shadow:0 8px 18px rgba(185,28,28,.22) !important;
}

.delete-all-btn:hover{
    transform:translateY(-1px);
    box-shadow:0 10px 22px rgba(185,28,28,.28) !important;
}

@media(max-width:767px){
    .delete-all-card{
        align-items:stretch;
        flex-direction:column;
    }

    .delete-all-btn{
        width:100%;
    }

    .action-buttons{
        gap:6px;
    }

    .action-btn{
        min-width:76px;
        padding:0 8px;
    }
}


/* =========================================================
   EMPTY
========================================================= */

.empty-box{
    padding:50px 20px;
    text-align:center;
    color:#64748b;
}

.empty-box i{
    font-size:42px;
    margin-bottom:12px;
}


/* =========================================================
   MOBILE
========================================================= */

@media(max-width:767px){

    .page-title{
        font-size:22px;
    }

    .page-heading .btn{
        width:100%;
    }

}

</style>

</head>


<body>


<main class="container-page">


<!-- =======================================================
     HEADER
======================================================= -->

<div class="topbar">


<div>

<a
    class="back-link"
    href="index.php"
>

<i class="fa fa-arrow-left me-1"></i>

Result Management

</a>


<h2 class="page-title mt-2 mb-1">

<i class="fa-solid fa-list-check me-1"></i>

All Student Results

</h2>


<div class="mini-meta">

Search, edit and manage every uploaded result.

</div>

</div>


<div class="d-flex gap-2 flex-wrap align-items-center">

<a
    href="upload_result.php"
    class="btn btn-primary"
>
    <i class="fa fa-plus me-1"></i>
    Add Result
</a>

</div>


</div>


<div class="delete-all-card">

    <div class="delete-all-info">
        <div class="delete-all-icon">
            <i class="fa-solid fa-triangle-exclamation"></i>
        </div>

        <div>
            <div class="delete-all-title">Delete All Results</div>
            <div class="delete-all-subtitle">
                Permanently remove every uploaded result and its answer-copy PDFs.
            </div>
        </div>
    </div>

    <form
        method="post"
        action="delete_all_results.php"
        class="m-0"
        onsubmit="return confirm('⚠️ WARNING\n\nक्या आप सभी Results को permanently delete करना चाहते हैं?\n\nसभी result records और answer-copy PDFs हट जाएंगे। यह action वापस नहीं होगा।');"
    >
        <button
            type="submit"
            class="btn btn-danger delete-all-btn"
            title="Delete All Results"
        >
            <i class="fa-solid fa-trash-can me-1"></i>
            Delete All Results
        </button>
    </form>

</div>


<!-- =======================================================
     FILTERS
======================================================= -->

<div
    class="
        card-premium
        filter-card
        mb-4
    "
>

<div class="card-body">


<form
    method="get"
    class="row g-2"
>


<!-- CLASS -->

<div class="col-6 col-md-2">

<select
    name="class"
    class="form-select"
>

<option value="">
All Classes
</option>


<?php

try {

    $classStmt = $conn->query("
        SELECT DISTINCT class
        FROM students
        WHERE class IS NOT NULL
          AND TRIM(class) <> ''
        ORDER BY class ASC
    ");

    while (
        $classRow =
        $classStmt->fetch(PDO::FETCH_ASSOC)
    ) {

        $classValue =
            trim(
                (string)$classRow['class']
            );

        if ($classValue === '') {
            continue;
        }

        ?>

        <option
            value="<?php echo e($classValue); ?>"
            <?php
            if ($class === $classValue) {
                echo 'selected';
            }
            ?>
        >

            <?php echo e($classValue); ?>

        </option>

        <?php
    }

} catch (Throwable $classError) {

    /*
     * Fallback for Class 1–10
     */
    for ($i = 1; $i <= 10; $i++) {

        ?>

        <option
            value="<?php echo $i; ?>"
            <?php
            if ($class == (string)$i) {
                echo 'selected';
            }
            ?>
        >
            Class <?php echo $i; ?>
        </option>

        <?php
    }
}

?>

</select>

</div>


<!-- STATUS -->

<div class="col-6 col-md-2">

<select
    name="status"
    class="form-select"
>

<option value="">
All Status
</option>

<option
    value="pending"
    <?php
    if ($status === 'pending') {
        echo 'selected';
    }
    ?>
>
    Pending
</option>

<option
    value="live"
    <?php
    if ($status === 'live') {
        echo 'selected';
    }
    ?>
>
    Live
</option>

</select>

</div>


<!-- SEARCH -->

<div class="col-12 col-md-6">

<input
    type="text"
    name="search"
    value="<?php echo e($search); ?>"
    class="form-control"
    placeholder="
        Student / Father / Admission /
        Result Name / Exam
    "
>

</div>


<!-- SEARCH BUTTON -->

<div class="col-12 col-md-2 d-grid">

<button
    type="submit"
    class="btn btn-primary"
>

<i class="fa fa-search me-1"></i>

Search

</button>

</div>


<?php if ($resultName !== ''): ?>

<input
    type="hidden"
    name="result_name"
    value="<?php echo e($resultName); ?>"
>

<?php endif; ?>


</form>


</div>

</div>



<!-- =======================================================
     RESULTS TABLE
======================================================= -->

<div class="card-premium">


<div class="card-body">


<div class="table-wrap">


<table
    class="
        table
        align-middle
        results-table
        mb-0
    "
>


<thead>

<tr>

<th>
#
</th>

<th>
Result
</th>

<th>
Student
</th>

<th>
Exam
</th>

<th>
Marks
</th>

<th>
Percentage
</th>

<th>
Status
</th>

<th>
PDF
</th>

<th>
Actions
</th>

</tr>

</thead>


<tbody>


<?php

$sn = 1;

$found = false;


while (
    $row =
    $stmt->fetch(PDO::FETCH_ASSOC)
) {

    $found = true;

    $isLive =
        (int)($row['is_live'] ?? 0) === 1;

    $resultStatus =
        strtoupper(
            trim(
                (string)(
                    $row['result_status']
                    ?? ''
                )
            )
        );

?>


<tr>


<!-- NUMBER -->

<td>

<?php echo $sn++; ?>

</td>


<!-- RESULT -->

<td>

<div class="result-name">

<?php
echo e(
    $row['result_name']
    ?? 'Unnamed Result'
);
?>

</div>


<div class="mt-1">

<?php if ($isLive): ?>

<span
    class="badge-soft badge-live"
>
    <i class="fa fa-circle-check me-1"></i>
    LIVE
</span>

<?php else: ?>

<span
    class="badge-soft badge-pending"
>
    <i class="fa fa-clock me-1"></i>
    PENDING
</span>

<?php endif; ?>

</div>

</td>


<!-- STUDENT -->

<td>

<div class="student-name">

<?php
echo e(
    $row['student_name']
);
?>

</div>


<div class="student-meta">

<?php
echo e(
    $row['father_name']
);
?>

&nbsp; • &nbsp;

<?php
echo e(
    $row['admission_no']
);
?>

<br>

Class:

<?php
echo e(
    $row['class']
);
?>

</div>

</td>


<!-- EXAM -->

<td>

<div class="exam-name">

<?php
echo e(
    $row['exam_name']
);
?>

</div>

</td>


<!-- MARKS -->

<td>

<strong>

<?php
echo e(
    $row['marks']
);
?>

</strong>

<span class="text-muted">

/

<?php
echo e(
    $row['total_marks']
);
?>

</span>

</td>


<!-- PERCENTAGE -->

<td>

<strong>

<?php
echo e(
    $row['percentage']
);
?>%

</strong>

</td>


<!-- STATUS -->

<td>

<?php if ($resultStatus === 'PASS'): ?>

<span class="badge-soft badge-pass">

<i class="fa fa-check me-1"></i>

PASS

</span>


<?php else: ?>

<span class="badge-soft badge-fail">

<i class="fa fa-xmark me-1"></i>

<?php
echo e(
    $resultStatus !== ''
        ? $resultStatus
        : 'FAIL'
);
?>

</span>

<?php endif; ?>

</td>


<!-- PDF -->

<td>

<?php

$pdf =
    trim(
        (string)(
            $row['answer_copy']
            ?? ''
        )
    );

?>

<?php if ($pdf !== ''): ?>


<a
    class="
        btn
        btn-sm
        btn-outline-info
    "

    target="_blank"

    href="
        ../../uploads/results/<?php
        echo e($pdf);
        ?>
    "
>

<i class="fa fa-file-pdf"></i>

View

</a>


<?php else: ?>

<span class="mini-meta">
—
</span>

<?php endif; ?>


</td>


<!-- ACTIONS -->

<td>

<div class="action-buttons">

    <a
        href="edit_result.php?id=<?php echo (int)$row['id']; ?>"
        class="action-btn action-edit"
        title="Edit Result"
    >
        <i class="fa-solid fa-pen-to-square"></i>
        <span>Edit</span>
    </a>

    <a
        href="delete_result.php?id=<?php echo (int)$row['id']; ?>"
        class="action-btn action-delete"
        title="Delete Result"
        onclick="return confirm('क्या आप इस result को delete करना चाहते हैं?');"
    >
        <i class="fa-solid fa-trash-can"></i>
        <span>Delete</span>
    </a>

</div>

</td>


</tr>


<?php

}

?>


<?php if (!$found): ?>


<tr>

<td
    colspan="9"
>

<div class="empty-box">

<i
    class="
        fa
        fa-folder-open
    "
></i>


<div class="fw-bold fs-5">

No results found

</div>


<div class="mt-1">

No results match your current filters.

</div>


</div>

</td>

</tr>


<?php endif; ?>


</tbody>

</table>


</div>


</div>

</div>


<!-- =======================================================
     BACK
======================================================= -->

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


</body>

</html>