<?php

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "../../../config.php";

function h($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../login.php");
    exit;
}

$search = trim($_GET['search'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

/*
|--------------------------------------------------------------------------
| STUDENT LIST
|--------------------------------------------------------------------------
*/

$where = "1=1";
$params = [];

if ($search !== '') {
    $where .= "
        AND (
            student_name LIKE ?
            OR father_name LIKE ?
            OR admission_no LIKE ?
            OR mobile LIKE ?
        )
    ";

    $like = '%' . $search . '%';

    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

/* Count */
$countStmt = $conn->prepare("
    SELECT COUNT(*)
    FROM students
    WHERE $where
");

$countStmt->execute($params);
$totalStudents = (int)$countStmt->fetchColumn();

$totalPages = max(
    1,
    (int)ceil($totalStudents / $perPage)
);

/* List */
$listStmt = $conn->prepare("
    SELECT
        id,
        student_name,
        father_name,
        class,
        section,
        roll_no,
        admission_no,
        mobile,
        photo
    FROM students
    WHERE $where
    ORDER BY student_name ASC
    LIMIT $perPage OFFSET $offset
");

$listStmt->execute($params);
$students = $listStmt->fetchAll(PDO::FETCH_ASSOC);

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
    One-Time Fee Migration
</title>

<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>

<style>

*{
    box-sizing:border-box;
}

body{
    background:#f4f7fb;
    color:#172033;
}

.migration-page{
    max-width:1200px;
    margin:auto;
    padding:15px 10px 90px;
}

.hero{
    background:linear-gradient(135deg,#172554,#2563eb,#4f46e5);
    color:#fff;
    border-radius:26px;
    padding:24px;
    margin-bottom:16px;
    position:relative;
    overflow:hidden;
    box-shadow:0 15px 35px rgba(37,99,235,.20);
}

.hero:after{
    content:"";
    position:absolute;
    width:180px;
    height:180px;
    border-radius:50%;
    right:-50px;
    top:-70px;
    background:rgba(255,255,255,.10);
}

.hero h2{
    margin:0;
    font-size:26px;
    font-weight:900;
    position:relative;
    z-index:1;
}

.hero p{
    margin:7px 0 0;
    opacity:.9;
    font-size:12px;
    position:relative;
    z-index:1;
}

.search-card{
    background:#fff;
    border:1px solid #e2e8f0;
    border-radius:21px;
    padding:14px;
    margin-bottom:15px;
    box-shadow:0 9px 25px rgba(0,0,0,.04);
}

.search-form{
    display:flex;
    gap:10px;
}

.search-input{
    flex:1;
    border:1px solid #dbe2ea;
    border-radius:14px;
    padding:12px 14px;
    outline:none;
}

.search-input:focus{
    border-color:#2563eb;
}

.search-btn{
    border:0;
    border-radius:14px;
    padding:0 18px;
    background:#2563eb;
    color:#fff;
    font-weight:900;
}

.clear-btn{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    padding:0 15px;
    border-radius:14px;
    text-decoration:none;
    color:#334155;
    background:#f8fafc;
    border:1px solid #dbe2ea;
    font-weight:800;
}

.student-grid{
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:12px;
}

.student-card{
    background:#fff;
    border:1px solid #e2e8f0;
    border-radius:21px;
    padding:15px;
    display:flex;
    gap:13px;
    align-items:center;
    box-shadow:0 8px 25px rgba(0,0,0,.04);
}

.avatar{
    width:58px;
    height:58px;
    flex:0 0 58px;
    border-radius:17px;
    object-fit:cover;
    background:#eef2f7;
}

.student-main{
    min-width:0;
    flex:1;
}

.student-name{
    font-size:16px;
    font-weight:900;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
}

.student-meta{
    margin-top:4px;
    color:#64748b;
    font-size:10px;
    line-height:1.7;
}

.upload-btn{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:6px;
    margin-top:8px;
    padding:9px 12px;
    border-radius:11px;
    background:#eff6ff;
    color:#1d4ed8;
    text-decoration:none;
    font-size:11px;
    font-weight:900;
}

.empty{
    background:#fff;
    border:1px solid #e2e8f0;
    border-radius:21px;
    padding:50px 20px;
    text-align:center;
    color:#64748b;
}

.empty i{
    font-size:42px;
    margin-bottom:10px;
    color:#cbd5e1;
}

.pagination-wrap{
    display:flex;
    justify-content:center;
    gap:6px;
    margin-top:18px;
    flex-wrap:wrap;
}

.pg{
    min-width:38px;
    height:38px;
    display:grid;
    place-items:center;
    border-radius:11px;
    text-decoration:none;
    background:#fff;
    color:#334155;
    border:1px solid #dbe2ea;
    font-weight:800;
    font-size:12px;
}

.pg.active{
    background:#2563eb;
    color:#fff;
    border-color:#2563eb;
}

@media(max-width:760px){

    .student-grid{
        grid-template-columns:1fr;
    }

    .hero h2{
        font-size:21px;
    }

    .search-form{
        flex-wrap:wrap;
    }

    .search-input{
        flex-basis:100%;
    }

    .search-btn,
    .clear-btn{
        height:44px;
    }

}

</style>

</head>

<body>

<?php
/*
|--------------------------------------------------------------------------
| Existing Admin Layout
|--------------------------------------------------------------------------
*/
include('../../includes/sidebar.php');
?>

<div class="main-content">

<?php
include('../../includes/topbar.php');
?>

<div class="container-fluid">

<div class="migration-page">

    <div class="hero">

        <h2>
            One-Time Fee Migration
        </h2>

        <p>
            जिस student में PDF upload करनी है उसे चुनें।
            PDF के अंदर student name matching नहीं होगी।
        </p>

    </div>


    <div class="search-card">

        <form
            method="get"
            class="search-form"
        >

            <input
                type="text"
                name="search"
                class="search-input"
                value="<?=h($search)?>"
                placeholder="Student name, father name, admission no. या mobile खोजें..."
                autocomplete="off"
            >

            <button
                type="submit"
                class="search-btn"
            >
                <i class="fa-solid fa-magnifying-glass"></i>
                Search
            </button>

            <?php if($search !== ''): ?>

                <a
                    href="index.php"
                    class="clear-btn"
                >
                    Clear
                </a>

            <?php endif; ?>

        </form>

    </div>


<?php if($students): ?>

    <div class="student-grid">

<?php foreach($students as $student): ?>

<?php
$photo =
    '../../assets/images/default-user.png';

if(!empty($student['photo'])){

    $candidate =
        '../../uploads/students/' .
        $student['photo'];

    if(is_file($candidate)){
        $photo = $candidate;
    }
}
?>

        <div class="student-card">

            <img
                src="<?=h($photo)?>"
                class="avatar"
                alt=""
            >

            <div class="student-main">

                <div class="student-name">
                    <?=h($student['student_name'])?>
                </div>

                <div class="student-meta">

                    <?php if(!empty($student['father_name'])): ?>
                        Father:
                        <?=h($student['father_name'])?>
                    <?php endif; ?>

                    <?php if(!empty($student['class'])): ?>
                        • Class:
                        <?=h($student['class'])?>
                    <?php endif; ?>

                    <?php if(!empty($student['section'])): ?>
                        • <?=h($student['section'])?>
                    <?php endif; ?>

                    <?php if(!empty($student['admission_no'])): ?>
                        <br>
                        Admission:
                        <?=h($student['admission_no'])?>
                    <?php endif; ?>

                </div>

                <a
                    class="upload-btn"
                    href="upload.php?student_id=<?= (int)$student['id']?>"
                >

                    <i class="fa-solid fa-file-arrow-up"></i>

                    Upload Fee PDF

                </a>

            </div>

        </div>

<?php endforeach; ?>

    </div>


<?php else: ?>

    <div class="empty">

        <i class="fa-solid fa-user-slash"></i>

        <h5>
            कोई student नहीं मिला
        </h5>

        <p>
            Search बदलकर फिर try करें।
        </p>

    </div>

<?php endif; ?>


<?php if($totalPages > 1): ?>

    <div class="pagination-wrap">

<?php
$startPage = max(1, $page - 2);
$endPage = min($totalPages, $page + 2);
?>

<?php if($page > 1): ?>

        <a
            class="pg"
            href="?page=<?=($page-1)?>&search=<?=urlencode($search)?>"
        >
            ‹
        </a>

<?php endif; ?>


<?php for($p=$startPage; $p<=$endPage; $p++): ?>

        <a
            class="pg <?=($p===$page?'active':'')?>"
            href="?page=<?=$p?>&search=<?=urlencode($search)?>"
        >
            <?=$p?>
        </a>

<?php endfor; ?>


<?php if($page < $totalPages): ?>

        <a
            class="pg"
            href="?page=<?=($page+1)?>&search=<?=urlencode($search)?>"
        >
            ›
        </a>

<?php endif; ?>

    </div>

<?php endif; ?>


</div>

</div>

</div>

</body>
</html>
