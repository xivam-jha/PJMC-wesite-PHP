<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


/* =========================================================
   ADMIN LOGIN CHECK
========================================================= */

if (!isset($_SESSION['admin_id'])) {

    header("Location: ../login.php");
    exit;

}


require_once __DIR__ . "/../../config.php";


/* =========================================================
   HELPER
========================================================= */

function h($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}


/* =========================================================
   DELETE NOTICE
========================================================= */

if (
    isset($_GET['delete']) &&
    ctype_digit($_GET['delete'])
) {

    $id = (int)$_GET['delete'];

    $stmt = $conn->prepare("
        DELETE FROM website_notices
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);

    header("Location: notices.php?success=deleted");
    exit;
}


/* =========================================================
   TOGGLE NOTICE
========================================================= */

if (
    isset($_GET['toggle']) &&
    ctype_digit($_GET['toggle'])
) {

    $id = (int)$_GET['toggle'];

    $stmt = $conn->prepare("
        UPDATE website_notices

        SET is_active =
            CASE
                WHEN is_active = 1 THEN 0
                ELSE 1
            END

        WHERE id = ?

        LIMIT 1
    ");

    $stmt->execute([$id]);

    header("Location: notices.php?success=toggled");
    exit;
}


/* =========================================================
   EDIT NOTICE
========================================================= */

$editId = 0;
$editNotice = null;

if (
    isset($_GET['edit']) &&
    ctype_digit($_GET['edit'])
) {

    $editId = (int)$_GET['edit'];

    $stmt = $conn->prepare("
        SELECT *
        FROM website_notices
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$editId]);

    $editNotice =
        $stmt->fetch(PDO::FETCH_ASSOC);

}


/* =========================================================
   SAVE NOTICE
========================================================= */

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id = (int)(
        $_POST['id'] ?? 0
    );

    $noticeText =
        trim(
            $_POST['notice_text'] ?? ''
        );

    $sortOrder =
        (int)(
            $_POST['sort_order'] ?? 0
        );

    $isActive =
        isset($_POST['is_active'])
            ? 1
            : 0;


    /* =====================================================
       VALIDATION
    ===================================================== */

    if ($noticeText === '') {

        $error =
            "Notice text is required.";

    } elseif (
        mb_strlen($noticeText) > 2000
    ) {

        $error =
            "Notice text must be 2000 characters or less.";

    }


    /* =====================================================
       INSERT / UPDATE
    ===================================================== */

    if ($error === '') {

        if ($id > 0) {

            $stmt = $conn->prepare("
                UPDATE website_notices

                SET
                    notice_text = ?,
                    sort_order = ?,
                    is_active = ?

                WHERE id = ?

                LIMIT 1
            ");

            $stmt->execute([

                $noticeText,

                $sortOrder,

                $isActive,

                $id

            ]);

            header(
                "Location: notices.php?success=updated"
            );

            exit;

        } else {

            $stmt = $conn->prepare("
                INSERT INTO website_notices
                (
                    notice_text,
                    sort_order,
                    is_active
                )
                VALUES
                (
                    ?,
                    ?,
                    ?
                )
            ");

            $stmt->execute([

                $noticeText,

                $sortOrder,

                $isActive

            ]);

            header(
                "Location: notices.php?success=added"
            );

            exit;
        }
    }
}


/* =========================================================
   LOAD ALL NOTICES
========================================================= */

$stmt = $conn->query("
    SELECT
        id,
        notice_text,
        sort_order,
        is_active,
        created_at,
        updated_at
    FROM website_notices
    ORDER BY
        sort_order ASC,
        id DESC
");

$notices =
    $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );


/* =========================================================
   FORM VALUES
========================================================= */

$form = [

    'id' =>
        $editNotice['id'] ?? 0,

    'notice_text' =>
        $editNotice['notice_text'] ?? '',

    'sort_order' =>
        $editNotice['sort_order'] ?? 0,

    'is_active' =>
        isset($editNotice['is_active'])
            ? (int)$editNotice['is_active']
            : 1

];

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>
    Notice Manager | PJMC
</title>


<link
    rel="preconnect"
    href="https://fonts.googleapis.com"
>

<link
    rel="preconnect"
    href="https://fonts.gstatic.com"
    crossorigin
>


<link
    href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap"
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

    margin:0;

    font-family:
        Poppins,
        Arial,
        sans-serif;

    background:#f5f8fc;

    color:#172033;

}


.page{

    width:
        min(
            1100px,
            100%
        );

    margin:auto;

    padding:
        25px
        15px
        55px;

}


/* =========================================================
   HEADER
========================================================= */

.hero{

    padding:28px;

    border-radius:25px;

    color:#fff;

    background:

        radial-gradient(
            circle at 90% 10%,
            rgba(56,189,248,.20),
            transparent 30%
        ),

        linear-gradient(
            135deg,
            #0f2f75,
            #2563eb
        );

    box-shadow:
        0 22px 55px
        rgba(37,99,235,.17);

}


.hero h1{

    margin:0;

    font-size:29px;

    font-weight:800;

}


.hero p{

    margin:
        7px
        0
        0;

    color:#dbeafe;

    font-size:12px;

}


.back-link{

    display:inline-flex;

    align-items:center;

    gap:7px;

    margin-top:16px;

    padding:
        9px
        13px;

    border-radius:11px;

    color:#fff;

    background:
        rgba(255,255,255,.12);

    border:
        1px solid
        rgba(255,255,255,.16);

    text-decoration:none;

    font-size:11px;

    font-weight:800;

}


/* =========================================================
   MESSAGE
========================================================= */

.message{

    margin-top:20px;

    padding:
        12px 14px;

    border-radius:12px;

    color:#166534;

    background:#f0fdf4;

    border:
        1px solid
        #bbf7d0;

    font-size:11px;

    font-weight:700;

}


/* =========================================================
   MAIN GRID
========================================================= */

.main-grid{

    display:grid;

    grid-template-columns:
        360px
        minmax(0,1fr);

    gap:20px;

    margin-top:20px;

}


/* =========================================================
   CARD
========================================================= */

.form-card,
.list-card{

    padding:21px;

    border:
        1px solid
        #e4eaf2;

    border-radius:21px;

    background:#fff;

    box-shadow:
        0 10px 30px
        rgba(15,23,42,.055);

}


.card-title{

    margin:
        0
        0
        17px;

    font-size:17px;

    font-weight:800;

}


/* =========================================================
   FORM
========================================================= */

.field{

    margin-bottom:17px;

}


label{

    display:block;

    margin-bottom:6px;

    font-size:11px;

    font-weight:800;

}


textarea,
input{

    width:100%;

    padding:
        11px
        12px;

    border:
        1px solid
        #dbe3ef;

    border-radius:11px;

    outline:none;

    font:inherit;

    font-size:12px;

    background:#fff;

}


textarea{

    min-height:145px;

    resize:vertical;

    line-height:1.6;

}


input:focus,
textarea:focus{

    border-color:#2563eb;

    box-shadow:
        0 0 0 4px
        rgba(37,99,235,.07);

}


/* =========================================================
   SWITCH
========================================================= */

.switch-row{

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:15px;

    padding:
        12px;

    border-radius:12px;

    background:#f8fafc;

    border:
        1px solid
        #e5eaf2;

}


.switch-row strong{

    display:block;

    font-size:12px;

}


.switch-row small{

    display:block;

    margin-top:3px;

    color:#64748b;

    font-size:9px;

}


.switch{

    position:relative;

    width:48px;

    height:26px;

    flex:0 0 48px;

}


.switch input{

    display:none;

}


.slider{

    position:absolute;

    inset:0;

    border-radius:30px;

    cursor:pointer;

    background:#cbd5e1;

    transition:.2s;

}


.slider:before{

    content:"";

    position:absolute;

    width:20px;

    height:20px;

    left:3px;

    top:3px;

    border-radius:50%;

    background:#fff;

    transition:.2s;

    box-shadow:
        0 2px 7px
        rgba(0,0,0,.15);

}


.switch input:checked + .slider{

    background:#16a34a;

}


.switch input:checked + .slider:before{

    transform:
        translateX(22px);

}


/* =========================================================
   SAVE
========================================================= */

.save-btn{

    width:100%;

    min-height:45px;

    border:0;

    border-radius:12px;

    color:#fff;

    background:
        linear-gradient(
            135deg,
            #2563eb,
            #4338ca
        );

    font-family:inherit;

    font-size:12px;

    font-weight:800;

    cursor:pointer;

    box-shadow:
        0 10px 22px
        rgba(37,99,235,.18);

}


/* =========================================================
   NOTICE LIST
========================================================= */

.notice-list{

    display:grid;

    gap:12px;

}


.notice-item{

    padding:
        15px;

    border:
        1px solid
        #e5eaf2;

    border-radius:15px;

    background:#fff;

}


.notice-top{

    display:flex;

    align-items:flex-start;

    justify-content:space-between;

    gap:12px;

}


.notice-text{

    min-width:0;

    flex:1;

    color:#334155;

    font-size:12px;

    line-height:1.7;

    white-space:pre-wrap;

    word-break:break-word;

}


.notice-order{

    flex:0 0 auto;

    padding:
        5px
        8px;

    border-radius:999px;

    color:#475569;

    background:#f1f5f9;

    font-size:9px;

    font-weight:800;

}


.notice-meta{

    display:flex;

    align-items:center;

    flex-wrap:wrap;

    gap:6px;

    margin-top:11px;

}


.badge{

    display:inline-flex;

    align-items:center;

    gap:5px;

    padding:
        5px
        8px;

    border-radius:999px;

    font-size:9px;

    font-weight:800;

}


.badge-active{

    color:#166534;

    background:#dcfce7;

}


.badge-off{

    color:#991b1b;

    background:#fee2e2;

}


.actions{

    display:flex;

    flex-wrap:wrap;

    gap:6px;

    margin-top:11px;

}


.action{

    display:inline-flex;

    align-items:center;

    justify-content:center;

    gap:6px;

    padding:
        7px
        10px;

    border-radius:9px;

    text-decoration:none;

    font-size:9px;

    font-weight:800;

}


.action-edit{

    color:#1d4ed8;

    background:#eff6ff;

}


.action-toggle{

    color:#92400e;

    background:#fef3c7;

}


.action-delete{

    color:#991b1b;

    background:#fee2e2;

}


.empty{

    padding:
        42px 15px;

    text-align:center;

    color:#94a3b8;

    border:
        1px dashed
        #cbd5e1;

    border-radius:15px;

    font-size:11px;

}


/* =========================================================
   MOBILE
========================================================= */

@media(max-width:900px){

    .main-grid{

        grid-template-columns:1fr;

    }

}


@media(max-width:600px){

    .page{

        padding:
            15px
            10px
            40px;

    }


    .hero{

        padding:22px;

        border-radius:20px;

    }


    .hero h1{

        font-size:23px;

    }


    .form-card,
    .list-card{

        padding:17px;

        border-radius:18px;

    }


    .notice-top{

        flex-direction:column;

        gap:7px;

    }


    .notice-order{

        align-self:flex-start;

    }

}

</style>

</head>


<body>


<div class="page">


    <!-- =====================================================
         HEADER
    ===================================================== -->

    <div class="hero">

        <h1>

            <i
                class="fa-solid fa-bullhorn"
            ></i>

            Notice Manager

        </h1>


        <p>

            Homepage पर दिखने वाले announcements
            और notices को manage करें।

        </p>


        <a
            href="index.php"
            class="back-link"
        >

            <i
                class="fa-solid fa-arrow-left"
            ></i>

            Website Manager

        </a>

    </div>


    <?php if (
        isset($_GET['success'])
    ): ?>

        <div class="message">

            <i
                class="fa-solid fa-circle-check"
            ></i>

            <?php

            $success =
                $_GET['success'];

            echo
                $success === 'added'
                    ? 'Notice successfully added.'
                    : (
                        $success === 'updated'
                            ? 'Notice successfully updated.'
                            : (
                                $success === 'deleted'
                                    ? 'Notice successfully deleted.'
                                    : 'Notice status updated.'
                            )
                    );

            ?>

        </div>

    <?php endif; ?>


    <?php if (
        $error !== ''
    ): ?>

        <div
            class="message"
            style="
                color:#991b1b;
                background:#fef2f2;
                border-color:#fecaca;
            "
        >

            <i
                class="fa-solid fa-circle-exclamation"
            ></i>

            <?php
            echo h($error);
            ?>

        </div>

    <?php endif; ?>


    <div class="main-grid">


        <!-- =================================================
             ADD / EDIT
        ================================================= -->

        <div class="form-card">

            <h2 class="card-title">

                <?php

                echo $editId > 0
                    ? 'Edit Notice'
                    : 'Add New Notice';

                ?>

            </h2>


            <form
                method="post"
            >


                <input
                    type="hidden"
                    name="id"
                    value="<?php
                    echo (int)$form['id'];
                    ?>"
                >


                <!-- NOTICE TEXT -->

                <div class="field">

                    <label>
                        Notice / Announcement
                    </label>


                    <textarea
                        name="notice_text"
                        maxlength="2000"
                        required
                        placeholder="Example: 📢 New batch admission started..."
                    ><?php

                    echo h(
                        $form['notice_text']
                    );

                    ?></textarea>

                </div>


                <!-- ORDER -->

                <div class="field">

                    <label>
                        Display Order
                    </label>


                    <input
                        type="number"
                        name="sort_order"
                        min="0"
                        max="9999"
                        value="<?php
                        echo (int)$form['sort_order'];
                        ?>"
                    >

                </div>


                <!-- ACTIVE -->

                <div class="field">

                    <div class="switch-row">

                        <div>

                            <strong>
                                Show Notice
                            </strong>


                            <small>
                                OFF करने पर homepage पर
                                यह notice नहीं दिखेगा।
                            </small>

                        </div>


                        <label class="switch">

                            <input
                                type="checkbox"
                                name="is_active"
                                value="1"

                                <?php
                                echo (int)$form['is_active'] === 1
                                    ? 'checked'
                                    : '';
                                ?>
                            >

                            <span class="slider"></span>

                        </label>

                    </div>

                </div>


                <!-- SAVE -->

                <button
                    type="submit"
                    class="save-btn"
                >

                    <i
                        class="fa-solid fa-floppy-disk"
                    ></i>


                    <?php

                    echo $editId > 0
                        ? 'Update Notice'
                        : 'Add Notice';

                    ?>

                </button>


            </form>

        </div>


        <!-- =================================================
             NOTICE LIST
        ================================================= -->

        <div class="list-card">

            <h2 class="card-title">

                Existing Notices

            </h2>


            <div class="notice-list">


                <?php if (
                    !$notices
                ): ?>


                    <div class="empty">

                        <i
                            class="
                                fa-solid
                                fa-bullhorn
                            "
                        ></i>

                        <br><br>

                        अभी कोई notice नहीं है।

                    </div>


                <?php endif; ?>


                <?php foreach (
                    $notices
                    as $notice
                ): ?>


                    <div class="notice-item">


                        <div class="notice-top">


                            <div class="notice-text">

                                <?php

                                echo h(
                                    $notice['notice_text']
                                );

                                ?>

                            </div>


                            <span
                                class="notice-order"
                            >

                                Order:
                                <?php
                                echo (int)$notice['sort_order'];
                                ?>

                            </span>


                        </div>


                        <div class="notice-meta">


                            <span
                                class="
                                    badge
                                    <?php
                                    echo (int)$notice['is_active'] === 1
                                        ? 'badge-active'
                                        : 'badge-off';
                                    ?>
                                "
                            >

                                <i
                                    class="
                                    fa-solid
                                    <?php
                                    echo (int)$notice['is_active'] === 1
                                        ? 'fa-circle-check'
                                        : 'fa-circle-xmark';
                                    ?>
                                    "
                                ></i>


                                <?php

                                echo (int)$notice['is_active'] === 1
                                    ? 'Active'
                                    : 'Hidden';

                                ?>

                            </span>


                            <span
                                class="badge"
                                style="
                                    color:#475569;
                                    background:#f1f5f9;
                                "
                            >

                                ID:
                                <?php
                                echo (int)$notice['id'];
                                ?>

                            </span>


                        </div>


                        <!-- ACTIONS -->

                        <div class="actions">


                            <!-- EDIT -->

                            <a
                                href="?edit=<?php
                                echo (int)$notice['id'];
                                ?>"
                                class="
                                    action
                                    action-edit
                                "
                            >

                                <i
                                    class="fa-solid fa-pen"
                                ></i>

                                Edit

                            </a>


                            <!-- TOGGLE -->

                            <a
                                href="?toggle=<?php
                                echo (int)$notice['id'];
                                ?>"
                                class="
                                    action
                                    action-toggle
                                "
                                onclick="
                                    return confirm(
                                        'Notice visibility change करें?'
                                    );
                                "
                            >

                                <i
                                    class="fa-solid fa-eye"
                                ></i>

                                <?php

                                echo (int)$notice['is_active'] === 1
                                    ? 'Hide'
                                    : 'Show';

                                ?>

                            </a>


                            <!-- DELETE -->

                            <a
                                href="?delete=<?php
                                echo (int)$notice['id'];
                                ?>"
                                class="
                                    action
                                    action-delete
                                "
                                onclick="
                                    return confirm(
                                        'यह notice permanently delete हो जाएगा। Continue?'
                                    );
                                "
                            >

                                <i
                                    class="fa-solid fa-trash"
                                ></i>

                                Delete

                            </a>


                        </div>


                    </div>


                <?php endforeach; ?>


            </div>

        </div>


    </div>


</div>


</body>

</html>