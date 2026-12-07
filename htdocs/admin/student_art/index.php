<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../../config.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

if (empty($_SESSION['student_art_csrf'])) {
    $_SESSION['student_art_csrf'] = bin2hex(random_bytes(32));
}


function h($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

$editId = (int)($_GET['edit'] ?? 0);
$edit = null;

/*
|--------------------------------------------------------------------------
| EDIT DATA
|--------------------------------------------------------------------------
*/
if ($editId > 0) {

    $stmt = $conn->prepare("
        SELECT *
        FROM website_student_art
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$editId]);

    $edit = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$edit) {
        $editId = 0;
    }
}

/*
|--------------------------------------------------------------------------
| STUDENTS
|--------------------------------------------------------------------------
*/
$students = [];

try {

    $stmt = $conn->query("
        SELECT
            id,
            student_name,
            father_name,
            class,
            section,
            photo
        FROM students
        ORDER BY student_name ASC
    ");

    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    $students = [];

}

/*
|--------------------------------------------------------------------------
| STUDENT ART
|--------------------------------------------------------------------------
*/
$arts = [];

try {

    $stmt = $conn->query("
        SELECT
            a.*,
            s.student_name,
            s.father_name,
            s.class,
            s.section,
            s.photo,
            (SELECT COUNT(*) FROM student_art_reactions r WHERE r.art_id = a.id AND r.reaction = 'love') AS reaction_love_count,
            (SELECT COUNT(*) FROM student_art_reactions r WHERE r.art_id = a.id AND r.reaction = 'wow') AS reaction_wow_count,
            (SELECT COUNT(*) FROM student_art_reactions r WHERE r.art_id = a.id AND r.reaction = 'creative') AS reaction_creative_count,
            (SELECT COUNT(*) FROM student_art_reactions r WHERE r.art_id = a.id AND r.reaction = 'inspiring') AS reaction_inspiring_count,
            (SELECT COUNT(*) FROM student_art_reactions r WHERE r.art_id = a.id AND r.reaction = 'clap') AS reaction_clap_count
        FROM website_student_art a
        INNER JOIN students s
            ON s.id = a.student_id
        ORDER BY
            a.sort_order ASC,
            a.id DESC
    ");

    $arts = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    $arts = [];

}

/* =========================================================
   STUDENTS WHO ACTUALLY LIKED EACH ARTWORK
   Admin adjustment is intentionally NOT included here.
   ========================================================= */
$likersByArt = [];

try {
    $likeStmt = $conn->query("
        SELECT
            l.art_id,
            l.student_id,
            l.created_at,
            s.student_name,
            s.class,
            s.section,
            s.photo
        FROM student_art_likes l
        INNER JOIN students s
            ON s.id = l.student_id
        ORDER BY l.created_at DESC, l.id DESC
    ");

    while ($likeRow = $likeStmt->fetch(PDO::FETCH_ASSOC)) {
        $aid = (int)$likeRow['art_id'];
        if (!isset($likersByArt[$aid])) {
            $likersByArt[$aid] = [];
        }
        $likersByArt[$aid][] = $likeRow;
    }
} catch (Throwable $e) {
    $likersByArt = [];
}

?>
<!doctype html>
<html lang="hi">

<head>

<meta charset="utf-8">

<meta
    name="viewport"
    content="width=device-width,initial-scale=1"
>

<title>
    Student Art Control
</title>

<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>

<link
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
    rel="stylesheet"
>

<style>

*{
    box-sizing:border-box;
}

body{
    margin:0;
    background:#f4f7fb;
    color:#172033;
    font-family:Arial,sans-serif;
}

.page{
    max-width:1400px;
    margin:auto;
    padding:18px 12px 90px;
}

/* =========================================================
   HEADER
   ========================================================= */

.hero{
    position:relative;
    overflow:hidden;
    margin-bottom:18px;
    padding:25px;
    border-radius:25px;
    color:#fff;
    background:
        radial-gradient(
            circle at 90% 10%,
            rgba(255,255,255,.18),
            transparent 28%
        ),
        linear-gradient(
            135deg,
            #78350f,
            #b45309 45%,
            #d97706
        );
    box-shadow:
        0 20px 55px rgba(180,83,9,.20);
}

.hero:before{
    content:"";
    position:absolute;
    top:-90px;
    right:-90px;
    width:230px;
    height:230px;
    border-radius:50%;
    background:rgba(255,255,255,.08);
}

.hero-content{
    position:relative;
    z-index:2;
}

.hero-badge{
    display:inline-flex;
    align-items:center;
    gap:7px;
    padding:6px 10px;
    border-radius:999px;
    color:#fff7ed;
    background:rgba(255,255,255,.12);
    border:1px solid rgba(255,255,255,.20);
    font-size:10px;
    font-weight:900;
    letter-spacing:.7px;
}

.hero-badge i{
    color:#fde047;
}

.hero h1{
    margin:11px 0 6px;
    font-size:30px;
    font-weight:900;
}

.hero p{
    margin:0;
    max-width:800px;
    color:#ffedd5;
    font-size:12px;
    line-height:1.65;
}

/* =========================================================
   TOP STATS
   ========================================================= */

.stats{
    display:grid;
    grid-template-columns:repeat(5,1fr);
    gap:12px;
    margin-bottom:18px;
}

.stat{
    padding:18px;
    background:#fff;
    border:1px solid #e2e8f0;
    border-radius:19px;
    box-shadow:0 8px 25px rgba(15,23,42,.05);
}

.stat-label{
    color:#64748b;
    font-size:10px;
    font-weight:900;
    text-transform:uppercase;
    letter-spacing:.6px;
}

.stat-value{
    margin-top:5px;
    color:#0f172a;
    font-size:24px;
    font-weight:900;
}

.stat-icon{
    float:right;
    width:39px;
    height:39px;
    display:grid;
    place-items:center;
    border-radius:12px;
    color:#fff;
    background:linear-gradient(
        135deg,
        #f59e0b,
        #b45309
    );
}

/* =========================================================
   MAIN GRID
   ========================================================= */

.main-grid{
    display:grid;
    grid-template-columns:minmax(340px,420px) minmax(0,1fr);
    gap:18px;
}

/* =========================================================
   CARD
   ========================================================= */

.card-box{
    background:#fff;
    border:1px solid #e2e8f0;
    border-radius:22px;
    padding:20px;
    box-shadow:0 10px 30px rgba(15,23,42,.05);
}

.card-title{
    display:flex;
    align-items:center;
    gap:10px;
    margin-bottom:16px;
}

.card-title-icon{
    width:42px;
    height:42px;
    display:grid;
    place-items:center;
    border-radius:12px;
    color:#fff;
    background:linear-gradient(
        135deg,
        #2563eb,
        #4338ca
    );
}

.card-title h3{
    margin:0;
    font-size:18px;
    font-weight:900;
}

.card-title p{
    margin:2px 0 0;
    color:#64748b;
    font-size:10px;
}

/* =========================================================
   FORM
   ========================================================= */

.form-label{
    color:#334155;
    font-size:11px;
    font-weight:900;
}

.form-control,
.form-select{
    min-height:44px;
    border-radius:12px;
    border:1px solid #dbe3ec;
    font-size:12px;
    box-shadow:none !important;
}

.form-control:focus,
.form-select:focus{
    border-color:#2563eb;
}

textarea.form-control{
    min-height:105px;
    resize:vertical;
    line-height:1.6;
}

.upload-box{
    position:relative;
    padding:16px;
    border:1px dashed #cbd5e1;
    border-radius:15px;
    background:#f8fafc;
}

.current-image{
    width:100%;
    max-height:180px;
    object-fit:contain;
    border-radius:13px;
    background:#0f172a;
    margin-bottom:10px;
}

/* =========================================================
   BUTTONS
   ========================================================= */

.btn-main{
    min-height:44px;
    border:0;
    border-radius:12px;
    padding:10px 16px;
    color:#fff;
    background:linear-gradient(
        135deg,
        #2563eb,
        #4338ca
    );
    font-size:12px;
    font-weight:900;
    box-shadow:
        0 10px 25px rgba(37,99,235,.18);
}

.btn-main:hover{
    color:#fff;
    transform:translateY(-1px);
}

.btn-cancel{
    min-height:44px;
    border:1px solid #dbe3ec;
    border-radius:12px;
    padding:10px 16px;
    color:#334155;
    background:#fff;
    text-decoration:none;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    font-size:12px;
    font-weight:900;
}

/* =========================================================
   ART LIST
   ========================================================= */

.art-list{
    display:grid;
    gap:12px;
}

.art-item{
    position:relative;
    overflow:hidden;
    display:grid;
    grid-template-columns:115px minmax(0,1fr) auto;
    align-items:center;
    gap:14px;
    padding:12px;
    border:1px solid #e2e8f0;
    border-radius:18px;
    background:#fff;
    transition:.22s ease;
}

.art-item:hover{
    transform:translateY(-2px);
    border-color:#bfdbfe;
    box-shadow:0 12px 28px rgba(37,99,235,.09);
}

.art-image{
    width:115px;
    height:82px;
    object-fit:cover;
    border-radius:13px;
    background:#eef2f7;
}

.student-wrap{
    min-width:0;
}

.student-row{
    display:flex;
    align-items:center;
    gap:9px;
}

.student-image{
    width:38px;
    height:38px;
    flex:0 0 38px;
    object-fit:cover;
    border-radius:50%;
    border:2px solid #fff;
    box-shadow:0 4px 12px rgba(15,23,42,.12);
    background:#eef2f7;
}

.student-name{
    min-width:0;
    color:#0f172a;
    font-size:13px;
    font-weight:900;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
}

.student-meta{
    margin-top:2px;
    color:#64748b;
    font-size:9px;
}

.art-title{
    margin-top:8px;
    color:#1d4ed8;
    font-size:12px;
    font-weight:900;
}

.art-desc{
    margin-top:4px;
    color:#64748b;
    font-size:9px;
    line-height:1.5;
}

.status-pill{
    display:inline-flex;
    align-items:center;
    gap:5px;
    padding:5px 8px;
    border-radius:999px;
    font-size:8px;
    font-weight:900;
}

.status-active{
    color:#166534;
    background:#dcfce7;
    border:1px solid #bbf7d0;
}

.status-inactive{
    color:#991b1b;
    background:#fee2e2;
    border:1px solid #fecaca;
}

.status-approved{
    color:#1d4ed8;
    background:#dbeafe;
    border:1px solid #bfdbfe;
}


.actions{
    display:flex;
    flex-direction:column;
    align-items:stretch;
    gap:7px;
    min-width:78px;
}

.action-btn{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-height:34px;
    padding:7px 10px;
    border-radius:10px;
    text-decoration:none;
    font-size:9px;
    font-weight:900;
    white-space:nowrap;
}

.edit-btn{
    color:#1d4ed8;
    border:1px solid #bfdbfe;
    background:#eff6ff;
}

.delete-btn{
    color:#b91c1c;
    border:1px solid #fecaca;
    background:#fef2f2;
}

.approve-btn{
    color:#166534;
    border:1px solid #bbf7d0;
    background:#f0fdf4;
}

.reject-btn{
    color:#92400e;
    border:1px solid #fde68a;
    background:#fffbeb;
}

.empty{
    padding:55px 20px;
    text-align:center;
    color:#64748b;
}

.empty-icon{
    width:60px;
    height:60px;
    margin:0 auto 12px;
    display:grid;
    place-items:center;
    border-radius:18px;
    color:#2563eb;
    background:#eff6ff;
    font-size:25px;
}

.empty strong{
    display:block;
    color:#0f172a;
    margin-bottom:4px;
    font-size:15px;
}

/* =========================================================
   SEARCH
   ========================================================= */

.toolbar{
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:10px;
    margin-bottom:14px;
}

.toolbar-left strong{
    color:#0f172a;
    font-size:15px;
}

.toolbar-left span{
    display:block;
    margin-top:3px;
    color:#64748b;
    font-size:10px;
}

/* =========================================================
   WHO LIKED MODAL
   ========================================================= */
.likers-modal-backdrop{position:fixed;inset:0;z-index:99999;display:none;align-items:center;justify-content:center;padding:18px;background:rgba(15,23,42,.62);backdrop-filter:blur(7px)}
.likers-modal-backdrop.show{display:flex}
.likers-modal{width:min(560px,100%);max-height:90vh;overflow:hidden;background:#fff;border:1px solid #e2e8f0;border-radius:22px;box-shadow:0 30px 90px rgba(15,23,42,.28)}
.likers-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:17px 19px;border-bottom:1px solid #e2e8f0}
.likers-head h4{margin:0;font-size:17px;font-weight:900;color:#0f172a}
.likers-close{width:36px;height:36px;border:0;border-radius:10px;background:#f1f5f9;color:#334155;cursor:pointer}
.likers-body{padding:12px;overflow:auto;max-height:calc(90vh - 75px)}
.liker-row{display:flex;align-items:center;gap:11px;padding:11px;border:1px solid #e2e8f0;border-radius:14px;margin-bottom:8px;background:#fff}
.liker-photo{width:42px;height:42px;border-radius:50%;object-fit:cover;background:#eef2f7}
.liker-info{min-width:0;flex:1}
.liker-name{font-size:12px;font-weight:900;color:#0f172a}
.liker-class{font-size:9px;color:#64748b;margin-top:2px}
.liker-time{font-size:8px;color:#94a3b8;margin-top:4px}
.likers-empty{text-align:center;padding:34px 10px;color:#64748b;font-size:12px}

/* =========================================================
   RESPONSIVE
   ========================================================= */

@media(max-width:1050px){

    .main-grid{
        grid-template-columns:1fr;
    }

}

@media(max-width:800px){

    .stats{
        grid-template-columns:1fr;
    }

    .hero{
        padding:20px;
    }

    .hero h1{
        font-size:24px;
    }

    .art-item{
        grid-template-columns:92px minmax(0,1fr);
    }

    .art-image{
        width:92px;
        height:82px;
    }

    .actions{
        grid-column:1/-1;
        flex-direction:row;
    }

}

@media(max-width:550px){

    .page{
        padding:10px 8px 70px;
    }

    .card-box{
        padding:14px;
        border-radius:18px;
    }

    .art-item{
        grid-template-columns:1fr;
    }

    .art-image{
        width:100%;
        height:190px;
    }

    .actions{
        display:grid;
        grid-template-columns:1fr 1fr;
    }

    .hero-badge{
        font-size:8px;
    }

}


@media(max-width:1050px){
    .stats{
        grid-template-columns:repeat(3,1fr);
    }
}

@media(max-width:650px){
    .stats{
        grid-template-columns:repeat(2,1fr);
    }
}
.reaction-admin-item{
    display:flex;
    align-items:center;
    flex-wrap:wrap;
    gap:5px;
    padding:6px 8px;
    border:1px solid #e5e7eb;
    border-radius:10px;
    background:#f8fafc;
}
.reaction-admin-name{font-size:11px;font-weight:700;color:#334155;}
.reaction-admin-item .btn{padding:2px 7px;font-size:10px;}
</style>

</head>

<body>

<?php
include('../includes/sidebar.php');
?>

<div class="main-content">

<?php
include('../includes/topbar.php');
?>

<div class="container-fluid">

<div class="page">

    <!-- =====================================================
         HERO
         ===================================================== -->

    <div class="hero">

        <div class="hero-content">

            <div class="hero-badge">
                <i class="fa-solid fa-palette"></i>
                STUDENT CREATIVITY
            </div>

            <h1>
                Student Art
            </h1>

            <p>
                Students द्वारा बनाए गए artwork को यहाँ manage करें।
                Student चुनें, artwork upload करें, details लिखें और
                Active करके homepage पर publish करें।
            </p>

        </div>

    </div>


    <!-- =====================================================
         STATS
         ===================================================== -->

    <div class="stats">

        <div class="stat">

            <span class="stat-icon">
                <i class="fa-solid fa-images"></i>
            </span>

            <div class="stat-label">
                Total Artwork
            </div>

            <div class="stat-value">
                <?= number_format(count($arts)) ?>
            </div>

        </div>


        <div class="stat">

            <span class="stat-icon">
                <i class="fa-solid fa-eye"></i>
            </span>

            <div class="stat-label">
                Active Artwork
            </div>

            <div class="stat-value">
                <?php
                $activeCount = 0;

                foreach ($arts as $art) {
                    if ((int)$art['is_active'] === 1) {
                        $activeCount++;
                    }
                }

                echo number_format($activeCount);
                ?>
            </div>

        </div>


        <div class="stat">

            <span class="stat-icon">
                <i class="fa-solid fa-user-graduate"></i>
            </span>

            <div class="stat-label">
                Students
            </div>

            <div class="stat-value">
                <?= number_format(count($students)) ?>
            </div>

        </div>


        <?php
        $pendingCount = 0;
        $rejectedCount = 0;

        foreach ($arts as $art) {
            $approvalStatus = strtolower(trim((string)($art['approval_status'] ?? 'approved')));

            if ($approvalStatus === 'pending') {
                $pendingCount++;
            } elseif ($approvalStatus === 'rejected') {
                $rejectedCount++;
            }
        }
        ?>

        <div class="stat">

            <span class="stat-icon">
                <i class="fa-solid fa-clock"></i>
            </span>

            <div class="stat-label">
                Pending Approval
            </div>

            <div class="stat-value">
                <?= number_format($pendingCount) ?>
            </div>

        </div>


        <div class="stat">

            <span class="stat-icon">
                <i class="fa-solid fa-ban"></i>
            </span>

            <div class="stat-label">
                Rejected
            </div>

            <div class="stat-value">
                <?= number_format($rejectedCount) ?>
            </div>

        </div>

    </div>


    <!-- =====================================================
         MAIN
         ===================================================== -->

    <div class="main-grid">


        <!-- =================================================
             FORM
             ================================================= -->

        <div class="card-box">

            <div class="card-title">

                <div class="card-title-icon">
                    <i class="fa-solid fa-pen-to-square"></i>
                </div>

                <div>

                    <h3>
                        <?= $edit ? 'Edit Artwork' : 'Add New Artwork' ?>
                    </h3>

                    <p>
                        Student की कला website पर manage करें
                    </p>

                </div>

            </div>


            <form
                method="post"
                action="save.php"
                enctype="multipart/form-data"
            >

                <input
                    type="hidden"
                    name="id"
                    value="<?= (int)($edit['id'] ?? 0) ?>"
                >


                <!-- STUDENT -->

                <div class="mb-3">

                    <label class="form-label">
                        Student
                    </label>

                    <select
                        name="student_id"
                        class="form-select"
                        required
                    >

                        <option value="">
                            Student select करें
                        </option>

                        <?php foreach ($students as $student): ?>

                            <option
                                value="<?= (int)$student['id'] ?>"
                                <?= (
                                    (int)($edit['student_id'] ?? 0)
                                    ===
                                    (int)$student['id']
                                ) ? 'selected' : '' ?>
                            >

                                <?= h($student['student_name']) ?>

                                <?php if (!empty($student['class'])): ?>

                                    • Class
                                    <?= h($student['class']) ?>

                                <?php endif; ?>

                                <?php if (!empty($student['section'])): ?>

                                    •
                                    <?= h($student['section']) ?>

                                <?php endif; ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- IMAGE -->

                <div class="mb-3">

                    <label class="form-label">
                        Artwork Image
                    </label>

                    <div class="upload-box">

                        <?php if ($edit && !empty($edit['image_name'])): ?>

                            <img
                                src="../../uploads/student-art/<?= h(
                                    basename($edit['image_name'])
                                ) ?>"
                                class="current-image"
                                alt="Current artwork"
                            >

                            <div class="small text-secondary mb-2">
                                नई image upload नहीं करने पर पुरानी image रहेगी।
                            </div>

                        <?php endif; ?>

                        <input
                            type="file"
                            name="image"
                            class="form-control"
                            accept="image/jpeg,image/png,image/webp,image/gif"
                            <?= $edit ? '' : 'required' ?>
                        >

                        <div class="small text-secondary mt-2">
                            JPG, PNG, WEBP या GIF
                        </div>

                    </div>

                </div>


                <!-- TITLE -->

                <div class="mb-3">

                    <label class="form-label">
                        Artwork Title
                    </label>

                    <input
                        type="text"
                        name="title"
                        class="form-control"
                        maxlength="255"
                        required
                        value="<?= h(
                            $edit['title'] ?? ''
                        ) ?>"
                        placeholder="जैसे — मेरा गाँव"
                    >

                </div>


                <!-- ABOUT ART -->

                <div class="mb-3">

                    <label class="form-label">
                        मेरी कला के बारे में
                    </label>

                    <textarea
                        name="about_art"
                        class="form-control"
                        placeholder="Student ने यह artwork क्यों बनाया?"
                    ><?= h(
                        $edit['about_art'] ?? ''
                    ) ?></textarea>

                </div>


                <!-- INSPIRATION -->

                <div class="mb-3">

                    <label class="form-label">
                        मेरी प्रेरणा
                    </label>

                    <textarea
                        name="inspiration"
                        class="form-control"
                        placeholder="इस artwork की प्रेरणा कहाँ से मिली?"
                    ><?= h(
                        $edit['inspiration'] ?? ''
                    ) ?></textarea>

                </div>


                <!-- DREAM -->

                <div class="mb-3">

                    <label class="form-label">
                        मेरा सपना
                    </label>

                    <textarea
                        name="dream"
                        class="form-control"
                        placeholder="Student का सपना"
                    ><?= h(
                        $edit['dream'] ?? ''
                    ) ?></textarea>

                </div>


                <!-- NOTE -->

                <div class="mb-3">

                    <label class="form-label">
                        मेरी छोटी-सी बात
                    </label>

                    <textarea
                        name="student_note"
                        class="form-control"
                        placeholder="Student जो कुछ खास लिखना चाहे"
                    ><?= h(
                        $edit['student_note'] ?? ''
                    ) ?></textarea>

                </div>


                <!-- SORT + STATUS -->

                <div class="row g-2">

                    <div class="col-6">

                        <label class="form-label">
                            Sort Order
                        </label>

                        <input
                            type="number"
                            name="sort_order"
                            class="form-control"
                            value="<?= (int)(
                                $edit['sort_order'] ?? 0
                            ) ?>"
                        >

                    </div>


                    <div class="col-6">

                        <label class="form-label">
                            Status
                        </label>

                        <select
                            name="is_active"
                            class="form-select"
                        >

                            <option
                                value="1"
                                <?= (
                                    (int)($edit['is_active'] ?? 1)
                                    === 1
                                ) ? 'selected' : '' ?>
                            >
                                Active
                            </option>

                            <option
                                value="0"
                                <?= (
                                    (int)($edit['is_active'] ?? 1)
                                    === 0
                                ) ? 'selected' : '' ?>
                            >
                                Inactive
                            </option>

                        </select>

                    </div>

                </div>


                <!-- BUTTONS -->

                <div class="d-flex gap-2 mt-4">

                    <button
                        type="submit"
                        class="btn-main"
                    >
                        <i class="fa-solid fa-floppy-disk"></i>
                        <?= $edit ? 'Update Artwork' : 'Save Artwork' ?>
                    </button>

                    <?php if ($edit): ?>

                        <a
                            href="index.php"
                            class="btn-cancel"
                        >
                            Cancel
                        </a>

                    <?php endif; ?>

                </div>

            </form>

        </div>


        <!-- =================================================
             LIST
             ================================================= -->

        <div class="card-box">

            <div class="toolbar">

                <div class="toolbar-left">

                    <strong>
                        Managed Artwork
                    </strong>

                    <span>
                        Active artwork homepage पर दिखाई देगा।
                    </span>

                </div>

            </div>


            <?php if (!empty($arts)): ?>

                <div class="art-list">

                    <?php foreach ($arts as $art): ?>

                        <?php

                        $artImage = '';

                        if (!empty($art['image_name'])) {

                            $artImage =
                                '../../uploads/student-art/' .
                                basename($art['image_name']);

                        }

                        $studentImage =
                            '../../assets/images/default-user.png';

                        if (!empty($art['photo'])) {

                            $studentPhoto =
                                '../../uploads/students/' .
                                basename($art['photo']);

                            if (is_file(__DIR__ . '/' . $studentPhoto)) {
                                $studentImage = $studentPhoto;
                            }

                        }

                        ?>

                        <div class="art-item">

                            <!-- ART -->

                            <?php if ($artImage !== ''): ?>

                                <img
                                    src="<?= h($artImage) ?>"
                                    class="art-image"
                                    alt="<?= h($art['title']) ?>"
                                    loading="lazy"
                                >

                            <?php else: ?>

                                <div
                                    class="art-image d-grid place-items-center"
                                >
                                    <i class="fa-solid fa-image text-secondary"></i>
                                </div>

                            <?php endif; ?>


                            <!-- DETAILS -->

                            <div class="student-wrap">

                                <div class="student-row">

                                    <img
                                        src="<?= h($studentImage) ?>"
                                        class="student-image"
                                        alt=""
                                    >

                                    <div>

                                        <div class="student-name">
                                            <?= h(
                                                $art['student_name']
                                            ) ?>
                                        </div>

                                        <div class="student-meta">

                                            <?php if (!empty($art['class'])): ?>

                                                Class
                                                <?= h($art['class']) ?>

                                            <?php endif; ?>

                                            <?php if (!empty($art['section'])): ?>

                                                •
                                                <?= h($art['section']) ?>

                                            <?php endif; ?>

                                        </div>

                                    </div>

                                </div>


                                <div class="art-title">

                                    <?= h(
                                        $art['title']
                                    ) ?>

                                </div>


                                <?php if (!empty($art['about_art'])): ?>

                                    <div class="art-desc">

                                        <?= h(
                                            mb_strimwidth(
                                                (string)$art['about_art'],
                                                0,
                                                130,
                                                '...'
                                            )
                                        ) ?>

                                    </div>

                                <?php endif; ?>


                                <div class="mt-2 d-flex flex-wrap gap-1">

                                    <?php
                                    $approvalStatus = strtolower(trim((string)($art['approval_status'] ?? 'approved')));
                                    ?>

                                    <?php if ($approvalStatus === 'pending'): ?>

                                        <span
                                            class="status-pill"
                                            style="color:#92400e;background:#fef3c7;border:1px solid #fde68a;"
                                        >
                                            <i class="fa-solid fa-clock"></i>
                                            Pending Approval
                                        </span>

                                    <?php elseif ($approvalStatus === 'rejected'): ?>

                                        <span
                                            class="status-pill"
                                            style="color:#991b1b;background:#fee2e2;border:1px solid #fecaca;"
                                        >
                                            <i class="fa-solid fa-ban"></i>
                                            Rejected
                                        </span>

                                    <?php else: ?>

                                        <span
                                            class="status-pill status-approved"
                                        >
                                            <i class="fa-solid fa-circle-check"></i>
                                            Approved
                                        </span>

                                    <?php endif; ?>

                                    <?php if ((int)$art['is_active'] === 1): ?>

                                        <span
                                            class="status-pill status-active"
                                        >
                                            <i class="fa-solid fa-eye"></i>
                                            Active
                                        </span>

                                    <?php else: ?>

                                        <span
                                            class="status-pill status-inactive"
                                        >
                                            <i class="fa-solid fa-eye-slash"></i>
                                            Inactive
                                        </span>

                                    <?php endif; ?>

                                </div>

                            </div>


                            <!-- LIKE CONTROL -->

                            <div class="mt-2 p-2 rounded-3 border bg-light">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <span class="fw-bold small">
                                        <i class="fa-solid fa-heart text-danger"></i> Likes:
                                        <strong id="finalLike<?= (int)$art['id'] ?>">
                                            <?= number_format((int)($art['final_like_count'] ?? 0)) ?>
                                        </strong>
                                    </span>
                                    <button type="button" class="btn btn-sm btn-outline-success like-adjust-btn" data-id="<?= (int)$art['id'] ?>" data-delta="1">
                                        <i class="fa-solid fa-plus"></i> +1
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger like-adjust-btn" data-id="<?= (int)$art['id'] ?>" data-delta="-1">
                                        <i class="fa-solid fa-minus"></i> -1
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-primary view-likers-btn" data-art-id="<?= (int)$art['id'] ?>">
                                        <i class="fa-solid fa-users"></i> Who Liked
                                    </button>
                                </div>
                            </div>

                            <!-- REACTION CONTROL -->
                            <div class="mt-2 p-2 rounded-3 border bg-white">
                                <div class="fw-bold small mb-2">
                                    <i class="fa-solid fa-face-smile text-primary"></i> Reactions
                                </div>
                                <div class="d-flex flex-wrap gap-2">
                                    <?php
                                    $reactionDefs = [
                                        'love' => ['label' => 'Love', 'emoji' => '❤️'],
                                        'wow' => ['label' => 'Wow', 'emoji' => '😮'],
                                        'creative' => ['label' => 'Creative', 'emoji' => '🎨'],
                                        'inspiring' => ['label' => 'Inspiring', 'emoji' => '✨'],
                                        'clap' => ['label' => 'Clap', 'emoji' => '👏']
                                    ];
                                    foreach ($reactionDefs as $type => $def):
                                        $actual = (int)($art['reaction_' . $type . '_count'] ?? 0);
                                        $adjust = (int)($art['admin_reaction_' . $type . '_adjustment'] ?? 0);
                                        $final = max(0, $actual + $adjust);
                                    ?>
                                        <div class="reaction-admin-item">
                                            <span class="reaction-admin-name"><?= $def['emoji'] ?> <?= h($def['label']) ?>: <strong id="finalReaction<?= (int)$art['id'] ?>_<?= h($type) ?>"><?= number_format($final) ?></strong></span>
                                            <button type="button" class="btn btn-sm btn-outline-success reaction-adjust-btn" data-id="<?= (int)$art['id'] ?>" data-reaction="<?= h($type) ?>" data-delta="1">+1</button>
                                            <button type="button" class="btn btn-sm btn-outline-danger reaction-adjust-btn" data-id="<?= (int)$art['id'] ?>" data-reaction="<?= h($type) ?>" data-delta="-1">-1</button>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- ACTIONS -->

                            <div class="actions">

                                <?php if ($approvalStatus === 'pending' && (int)($art['submitted_by_student'] ?? 0) === 1): ?>

                                    <form
                                        method="post"
                                        action="moderate.php"
                                        style="margin:0"
                                    >
                                        <input
                                            type="hidden"
                                            name="csrf"
                                            value="<?= h($_SESSION['student_art_csrf']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int)$art['id'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="approve"
                                        >

                                        <button
                                            type="submit"
                                            class="action-btn approve-btn"
                                            onclick="return confirm('क्या आप इस artwork को Approve करके public gallery में दिखाना चाहते हैं?');"
                                        >
                                            <i class="fa-solid fa-check"></i>
                                            Approve
                                        </button>
                                    </form>

                                    <form
                                        method="post"
                                        action="moderate.php"
                                        style="margin:0"
                                        onsubmit="return rejectArtwork(this);"
                                    >
                                        <input
                                            type="hidden"
                                            name="csrf"
                                            value="<?= h($_SESSION['student_art_csrf']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int)$art['id'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="reject"
                                        >

                                        <input
                                            type="hidden"
                                            name="rejected_reason"
                                            value=""
                                        >

                                        <button
                                            type="submit"
                                            class="action-btn reject-btn"
                                        >
                                            <i class="fa-solid fa-ban"></i>
                                            Reject
                                        </button>
                                    </form>

                                <?php endif; ?>

                                <a
                                    href="?edit=<?= (int)$art['id'] ?>"
                                    class="action-btn edit-btn"
                                >
                                    <i class="fa-solid fa-pen"></i>
                                    Edit
                                </a>

                                <a
                                    href="delete.php?id=<?= (int)$art['id'] ?>"
                                    class="action-btn delete-btn"
                                    onclick="return confirm('क्या आप इस artwork को delete करना चाहते हैं?');"
                                >
                                    <i class="fa-solid fa-trash"></i>
                                    Delete
                                </a>

                            </div>

                        </div>

                        <?php $artLikers = $likersByArt[(int)$art['id']] ?? []; ?>
                        <div class="d-none" id="likersData<?= (int)$art['id'] ?>">
                            <?php foreach ($artLikers as $liker): ?>
                                <div
                                    class="liker-row-template"
                                    data-name="<?= h($liker['student_name']) ?>"
                                    data-class="<?= h(trim(($liker['class'] ?? '') . (!empty($liker['section']) ? ' • ' . $liker['section'] : ''))) ?>"
                                    data-photo="<?= h(!empty($liker['photo']) ? '../../uploads/students/' . basename($liker['photo']) : '../../assets/images/default-user.png') ?>"
                                    data-time="<?= h($liker['created_at']) ?>"
                                ></div>
                            <?php endforeach; ?>
                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="empty">

                    <div class="empty-icon">
                        <i class="fa-solid fa-palette"></i>
                    </div>

                    <strong>
                        अभी कोई artwork नहीं है
                    </strong>

                    <span>
                        बाईं तरफ से पहला Student Art upload करें।
                    </span>

                </div>

            <?php endif; ?>

        </div>

    </div>

</div>

</div>

</div>

<script>
function rejectArtwork(form){
    var reason = prompt('Reject करने का कारण लिखें:');
    if (reason === null) return false;

    reason = reason.trim();

    if (reason === '') {
        alert('Reject करने का कारण जरूरी है।');
        return false;
    }

    var field = form.querySelector('[name="rejected_reason"]');

    if (!field) {
        alert('Reject reason field नहीं मिला।');
        return false;
    }

    field.value = reason;
    return true;
}
</script>


<script>
document.querySelectorAll('.like-adjust-btn').forEach(function(btn){
    btn.addEventListener('click', async function(){
        if (btn.dataset.busy === '1') return;
        btn.dataset.busy = '1';
        const id = parseInt(btn.dataset.id, 10);
        const delta = parseInt(btn.dataset.delta, 10);
        const csrf = <?= json_encode($_SESSION['student_art_csrf']) ?>;
        try {
            const body = new URLSearchParams();
            body.set('id', String(id));
            body.set('delta', String(delta));
            body.set('csrf', csrf);
            const res = await fetch('adjust_like.php', {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'}, body:body.toString()});
            const data = await res.json();
            if (!data.success) throw new Error(data.message || 'Update failed');
            const el = document.getElementById('finalLike' + id);
            if (el) el.textContent = Number(data.like_count).toLocaleString('en-IN');
        } catch (e) {
            alert(e.message || 'Like update नहीं हो सका.');
        } finally {
            btn.dataset.busy = '0';
        }
    });
});
</script>

<script>
document.querySelectorAll('.reaction-adjust-btn').forEach(function(btn){
    btn.addEventListener('click', async function(){
        if (btn.dataset.busy === '1') return;
        btn.dataset.busy = '1';
        const id = parseInt(btn.dataset.id, 10);
        const reaction = btn.dataset.reaction || '';
        const delta = parseInt(btn.dataset.delta, 10);
        const csrf = <?= json_encode($_SESSION['student_art_csrf']) ?>;
        try {
            const body = new URLSearchParams();
            body.set('id', String(id));
            body.set('reaction', reaction);
            body.set('delta', String(delta));
            body.set('csrf', csrf);
            const res = await fetch('adjust_reaction.php', {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'}, body:body.toString()});
            const data = await res.json();
            if (!data.success) throw new Error(data.message || 'Update failed');
            const el = document.getElementById('finalReaction' + id + '_' + reaction);
            if (el) el.textContent = Number(data.reaction_count).toLocaleString('en-IN');
        } catch (e) {
            alert(e.message || 'Reaction update नहीं हो सका.');
        } finally {
            btn.dataset.busy = '0';
        }
    });
});
</script>

<!-- WHO LIKED MODAL -->
<div class="likers-modal-backdrop" id="likersModal" aria-hidden="true">
    <div class="likers-modal" role="dialog" aria-modal="true" aria-labelledby="likersTitle">
        <div class="likers-head">
            <div>
                <h4 id="likersTitle">Students Who Liked</h4>
                <div id="likersSub" style="font-size:9px;color:#64748b;margin-top:3px;"></div>
            </div>
            <button type="button" class="likers-close" id="likersClose" aria-label="Close">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <div class="likers-body" id="likersBody"></div>
    </div>
</div>

<script>
(function(){
    const modal=document.getElementById('likersModal');
    const body=document.getElementById('likersBody');
    const sub=document.getElementById('likersSub');
    const close=document.getElementById('likersClose');
    if(!modal||!body||!sub||!close) return;

    function closeModal(){
        modal.classList.remove('show');
        modal.setAttribute('aria-hidden','true');
    }

    document.querySelectorAll('.view-likers-btn').forEach(function(btn){
        btn.addEventListener('click',function(){
            const id=btn.dataset.artId;
            const source=document.getElementById('likersData'+id);
            const rows=source ? Array.from(source.querySelectorAll('.liker-row-template')) : [];
            body.innerHTML='';
            sub.textContent=rows.length+' student'+(rows.length===1?'':'s')+' liked this artwork';

            if(!rows.length){
                body.innerHTML='<div class="likers-empty"><i class="fa-solid fa-heart" style="font-size:28px;margin-bottom:8px"></i><br>No student has liked this artwork yet.</div>';
            }else{
                rows.forEach(function(row){
                    const item=document.createElement('div');
                    item.className='liker-row';
                    const img=document.createElement('img');
                    img.className='liker-photo';
                    img.src=row.dataset.photo || '../../assets/images/default-user.png';
                    img.alt='';
                    img.onerror=function(){this.src='../../assets/images/default-user.png';};

                    const info=document.createElement('div');
                    info.className='liker-info';

                    const name=document.createElement('div');
                    name.className='liker-name';
                    name.textContent=row.dataset.name || 'Student';

                    const cls=document.createElement('div');
                    cls.className='liker-class';
                    cls.textContent=row.dataset.class || 'Student';

                    const time=document.createElement('div');
                    time.className='liker-time';
                    time.textContent='Liked: '+(row.dataset.time || '');

                    info.append(name,cls,time);
                    item.append(img,info);
                    body.appendChild(item);
                });
            }

            modal.classList.add('show');
            modal.setAttribute('aria-hidden','false');
        });
    });

    close.addEventListener('click',closeModal);
    modal.addEventListener('click',function(e){ if(e.target===modal) closeModal(); });
    document.addEventListener('keydown',function(e){ if(e.key==='Escape') closeModal(); });
})();
</script>

</body>

</html>