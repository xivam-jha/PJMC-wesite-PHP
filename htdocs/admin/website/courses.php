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
   DELETE COURSE
========================================================= */

if (
    isset($_GET['delete']) &&
    ctype_digit($_GET['delete'])
) {

    $id = (int)$_GET['delete'];

    $stmt = $conn->prepare("
        DELETE FROM website_courses
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);

    header("Location: courses.php?success=deleted");
    exit;
}


/* =========================================================
   TOGGLE ACTIVE
========================================================= */

if (
    isset($_GET['toggle']) &&
    ctype_digit($_GET['toggle'])
) {

    $id = (int)$_GET['toggle'];

    $stmt = $conn->prepare("
        UPDATE website_courses

        SET is_active =
            CASE
                WHEN is_active = 1 THEN 0
                ELSE 1
            END

        WHERE id = ?

        LIMIT 1
    ");

    $stmt->execute([$id]);

    header("Location: courses.php?success=toggled");
    exit;
}


/* =========================================================
   TOGGLE FEATURED
========================================================= */

if (
    isset($_GET['featured']) &&
    ctype_digit($_GET['featured'])
) {

    $id = (int)$_GET['featured'];

    $stmt = $conn->prepare("
        UPDATE website_courses

        SET is_featured =
            CASE
                WHEN is_featured = 1 THEN 0
                ELSE 1
            END

        WHERE id = ?

        LIMIT 1
    ");

    $stmt->execute([$id]);

    header("Location: courses.php?success=featured");
    exit;
}


/* =========================================================
   EDIT COURSE
========================================================= */

$editId = 0;
$editCourse = null;

if (
    isset($_GET['edit']) &&
    ctype_digit($_GET['edit'])
) {

    $editId = (int)$_GET['edit'];

    $stmt = $conn->prepare("
        SELECT *
        FROM website_courses
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$editId]);

    $editCourse =
        $stmt->fetch(PDO::FETCH_ASSOC);
}


/* =========================================================
   SAVE COURSE
========================================================= */

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id = (int)(
        $_POST['id'] ?? 0
    );

    $courseTag =
        trim(
            $_POST['course_tag'] ?? ''
        );

    $title =
        trim(
            $_POST['title'] ?? ''
        );

    $description =
        trim(
            $_POST['description'] ?? ''
        );

    $icon =
        trim(
            $_POST['icon'] ?? ''
        );

    $buttonText =
        trim(
            $_POST['button_text'] ?? ''
        );

    $buttonLink =
        trim(
            $_POST['button_link'] ?? ''
        );

    $sortOrder =
        (int)(
            $_POST['sort_order'] ?? 0
        );

    $isFeatured =
        isset($_POST['is_featured'])
            ? 1
            : 0;

    $isActive =
        isset($_POST['is_active'])
            ? 1
            : 0;


    /* =====================================================
       VALIDATION
    ===================================================== */

    if ($title === '') {

        $error =
            "Course title is required.";

    } elseif (
        mb_strlen($title) > 250
    ) {

        $error =
            "Course title must be 250 characters or less.";

    }


    if (
        $error === '' &&
        mb_strlen($courseTag) > 100
    ) {

        $error =
            "Course tag is too long.";

    }


    if (
        $error === '' &&
        mb_strlen($buttonText) > 100
    ) {

        $error =
            "Button text is too long.";

    }


    if (
        $error === '' &&
        mb_strlen($buttonLink) > 500
    ) {

        $error =
            "Button link is too long.";

    }


    /* =====================================================
       INSERT / UPDATE
    ===================================================== */

    if ($error === '') {

        if ($id > 0) {

            $stmt = $conn->prepare("
                UPDATE website_courses

                SET
                    course_tag = ?,
                    title = ?,
                    description = ?,
                    icon = ?,
                    button_text = ?,
                    button_link = ?,
                    sort_order = ?,
                    is_featured = ?,
                    is_active = ?

                WHERE id = ?

                LIMIT 1
            ");

            $stmt->execute([

                $courseTag,

                $title,

                $description,

                $icon,

                $buttonText,

                $buttonLink,

                $sortOrder,

                $isFeatured,

                $isActive,

                $id

            ]);

            header(
                "Location: courses.php?success=updated"
            );

            exit;

        } else {

            $stmt = $conn->prepare("
                INSERT INTO website_courses
                (
                    course_tag,
                    title,
                    description,
                    icon,
                    button_text,
                    button_link,
                    sort_order,
                    is_featured,
                    is_active
                )
                VALUES
                (
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?
                )
            ");

            $stmt->execute([

                $courseTag,

                $title,

                $description,

                $icon,

                $buttonText,

                $buttonLink,

                $sortOrder,

                $isFeatured,

                $isActive

            ]);

            header(
                "Location: courses.php?success=added"
            );

            exit;
        }
    }
}


/* =========================================================
   LOAD COURSES
========================================================= */

$stmt = $conn->query("
    SELECT *
    FROM website_courses
    ORDER BY
        sort_order ASC,
        id ASC
");

$courses =
    $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );


/* =========================================================
   FORM VALUES
========================================================= */

$form = [

    'id' =>
        $editCourse['id'] ?? 0,

    'course_tag' =>
        $editCourse['course_tag'] ?? '',

    'title' =>
        $editCourse['title'] ?? '',

    'description' =>
        $editCourse['description'] ?? '',

    'icon' =>
        $editCourse['icon'] ?? 'fa-solid fa-book-open',

    'button_text' =>
        $editCourse['button_text'] ?? 'Learn More',

    'button_link' =>
        $editCourse['button_link'] ?? 'student/signup.php',

    'sort_order' =>
        $editCourse['sort_order'] ?? 0,

    'is_featured' =>
        isset($editCourse['is_featured'])
            ? (int)$editCourse['is_featured']
            : 0,

    'is_active' =>
        isset($editCourse['is_active'])
            ? (int)$editCourse['is_active']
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
    Courses Manager | PJMC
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
            1200px,
            100%
        );

    margin:auto;

    padding:
        25px
        15px
        55px;

}


/* =========================================================
   HERO
========================================================= */

.hero{

    padding:28px;

    border-radius:25px;

    color:#fff;

    background:

        radial-gradient(
            circle at 90% 10%,
            rgba(74,222,128,.18),
            transparent 30%
        ),

        linear-gradient(
            135deg,
            #065f46,
            #16a34a
        );

    box-shadow:
        0 22px 55px
        rgba(22,163,74,.18);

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

    color:#dcfce7;

    font-size:12px;

}


.back-link{

    display:inline-flex;

    align-items:center;

    gap:7px;

    margin-top:16px;

    padding:
        9px 13px;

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
        12px
        14px;

    border-radius:12px;

    color:#166534;

    background:#f0fdf4;

    border:
        1px solid
        #bbf7d0;

    font-size:11px;

    font-weight:700;

}


.error{

    margin-top:20px;

    padding:
        12px
        14px;

    border-radius:12px;

    color:#991b1b;

    background:#fef2f2;

    border:
        1px solid
        #fecaca;

    font-size:11px;

    font-weight:700;

}


/* =========================================================
   MAIN GRID
========================================================= */

.main-grid{

    display:grid;

    grid-template-columns:
        390px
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

    margin-bottom:15px;

}


label{

    display:block;

    margin-bottom:6px;

    font-size:11px;

    font-weight:800;

}


input,
textarea{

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


input:focus,
textarea:focus{

    border-color:#16a34a;

    box-shadow:
        0 0 0 4px
        rgba(22,163,74,.07);

}


textarea{

    min-height:90px;

    resize:vertical;

    line-height:1.55;

}


/* =========================================================
   ICON PREVIEW
========================================================= */

.icon-row{

    display:flex;

    align-items:center;

    gap:10px;

}


.icon-preview{

    width:47px;

    height:47px;

    flex:0 0 47px;

    display:flex;

    align-items:center;

    justify-content:center;

    border-radius:13px;

    color:#16a34a;

    background:#f0fdf4;

    border:
        1px solid
        #bbf7d0;

    font-size:20px;

}


/* =========================================================
   SWITCHES
========================================================= */

.switch-row{

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:15px;

    padding:12px;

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

    background:#cbd5e1;

    cursor:pointer;

    transition:.2s;

}


.slider:before{

    content:"";

    position:absolute;

    width:20px;

    height:20px;

    top:3px;

    left:3px;

    border-radius:50%;

    background:#fff;

    transition:.2s;

}


.switch input:checked + .slider{

    background:#16a34a;

}


.switch.featured input:checked + .slider{

    background:#ca8a04;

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
            #16a34a,
            #15803d
        );

    font-family:inherit;

    font-size:12px;

    font-weight:800;

    cursor:pointer;

    box-shadow:
        0 10px 22px
        rgba(22,163,74,.18);

}


/* =========================================================
   COURSE LIST
========================================================= */

.course-list{

    display:grid;

    gap:12px;

}


.course-item{

    display:flex;

    gap:13px;

    padding:14px;

    border:
        1px solid
        #e5eaf2;

    border-radius:15px;

    background:#fff;

}


.course-icon{

    width:55px;

    height:55px;

    flex:0 0 55px;

    display:flex;

    align-items:center;

    justify-content:center;

    border-radius:14px;

    color:#16a34a;

    background:#f0fdf4;

    font-size:21px;

}


.course-details{

    min-width:0;

    flex:1;

}


.course-tag{

    color:#16a34a;

    font-size:9px;

    font-weight:800;

    letter-spacing:.5px;

}


.course-title{

    margin-top:3px;

    font-size:14px;

    font-weight:800;

}


.course-description{

    margin-top:4px;

    color:#64748b;

    font-size:10px;

    line-height:1.55;

}


.badges{

    display:flex;

    flex-wrap:wrap;

    gap:6px;

    margin-top:8px;

}


.badge{

    display:inline-flex;

    align-items:center;

    gap:5px;

    padding:
        5px
        8px;

    border-radius:999px;

    font-size:8px;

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


.badge-featured{

    color:#92400e;

    background:#fef3c7;

}


.badge-order{

    color:#475569;

    background:#f1f5f9;

}


/* =========================================================
   ACTIONS
========================================================= */

.actions{

    display:flex;

    flex-wrap:wrap;

    gap:6px;

    margin-top:9px;

}


.action{

    display:inline-flex;

    align-items:center;

    gap:5px;

    padding:
        6px
        9px;

    border-radius:8px;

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


.action-featured{

    color:#92400e;

    background:#fefce8;

}


.action-delete{

    color:#991b1b;

    background:#fee2e2;

}


/* =========================================================
   EMPTY
========================================================= */

.empty{

    padding:
        42px
        15px;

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

@media(max-width:950px){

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


    .course-item{

        padding:12px;

    }


    .course-icon{

        width:48px;

        height:48px;

        flex-basis:48px;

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
                class="fa-solid fa-book-open"
            ></i>

            Courses Manager

        </h1>


        <p>

            Homepage के Courses section को
            add, edit और manage करें।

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


    <!-- =====================================================
         MESSAGES
    ===================================================== -->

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
                    ? 'Course successfully added.'
                    : (
                        $success === 'updated'
                            ? 'Course successfully updated.'
                            : (
                                $success === 'deleted'
                                    ? 'Course successfully deleted.'
                                    : 'Course setting updated.'
                            )
                    );

            ?>

        </div>

    <?php endif; ?>


    <?php if (
        $error !== ''
    ): ?>

        <div class="error">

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
             FORM
        ================================================= -->

        <div class="form-card">

            <h2 class="card-title">

                <?php

                echo $editId > 0
                    ? 'Edit Course'
                    : 'Add New Course';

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


                <!-- TAG -->

                <div class="field">

                    <label>
                        Course Tag
                    </label>

                    <input
                        type="text"
                        name="course_tag"
                        maxlength="100"
                        value="<?php
                        echo h(
                            $form['course_tag']
                        );
                        ?>"
                        placeholder="Example: CLASS 10"
                    >

                </div>


                <!-- TITLE -->

                <div class="field">

                    <label>
                        Course Title *
                    </label>

                    <input
                        type="text"
                        name="title"
                        maxlength="250"
                        required
                        value="<?php
                        echo h(
                            $form['title']
                        );
                        ?>"
                        placeholder="Example: Class 10 Mathematics"
                    >

                </div>


                <!-- DESCRIPTION -->

                <div class="field">

                    <label>
                        Description
                    </label>

                    <textarea
                        name="description"
                        maxlength="1500"
                        placeholder="Course description"
                    ><?php
                    echo h(
                        $form['description']
                    );
                    ?></textarea>

                </div>


                <!-- ICON -->

                <div class="field">

                    <label>
                        Font Awesome Icon
                    </label>


                    <div class="icon-row">


                        <div class="icon-preview">

                            <i
                                id="iconPreview"
                                class="<?php
                                echo h(
                                    $form['icon']
                                );
                                ?>"
                            ></i>

                        </div>


                        <input
                            type="text"
                            name="icon"
                            id="iconInput"
                            maxlength="100"
                            value="<?php
                            echo h(
                                $form['icon']
                            );
                            ?>"
                            placeholder="fa-solid fa-calculator"
                        >

                    </div>

                </div>


                <!-- BUTTON -->

                <div class="field">

                    <label>
                        Button Text
                    </label>

                    <input
                        type="text"
                        name="button_text"
                        maxlength="100"
                        value="<?php
                        echo h(
                            $form['button_text']
                        );
                        ?>"
                        placeholder="Learn More"
                    >

                </div>


                <!-- LINK -->

                <div class="field">

                    <label>
                        Button Link
                    </label>

                    <input
                        type="text"
                        name="button_link"
                        maxlength="500"
                        value="<?php
                        echo h(
                            $form['button_link']
                        );
                        ?>"
                        placeholder="student/signup.php"
                    >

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


                <!-- FEATURED -->

                <div class="field">

                    <div class="switch-row">

                        <div>

                            <strong>
                                Featured Course
                            </strong>

                            <small>
                                Featured course को homepage पर
                                special highlight दिया जा सकेगा।
                            </small>

                        </div>


                        <label class="switch featured">

                            <input
                                type="checkbox"
                                name="is_featured"
                                value="1"

                                <?php
                                echo (int)$form['is_featured'] === 1
                                    ? 'checked'
                                    : '';
                                ?>
                            >

                            <span class="slider"></span>

                        </label>

                    </div>

                </div>


                <!-- ACTIVE -->

                <div class="field">

                    <div class="switch-row">

                        <div>

                            <strong>
                                Show Course
                            </strong>

                            <small>
                                OFF करने पर course homepage पर
                                दिखाई नहीं देगा।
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
                        ? 'Update Course'
                        : 'Add Course';

                    ?>

                </button>


            </form>

        </div>


        <!-- =================================================
             LIST
        ================================================= -->

        <div class="list-card">

            <h2 class="card-title">

                Existing Courses

            </h2>


            <div class="course-list">


                <?php if (
                    !$courses
                ): ?>

                    <div class="empty">

                        <i
                            class="
                            fa-solid
                            fa-book-open
                            "
                        ></i>

                        <br><br>

                        अभी कोई course नहीं है।

                    </div>

                <?php endif; ?>


                <?php foreach (
                    $courses
                    as $course
                ): ?>


                    <?php

                    $icon =
                        trim(
                            (string)(
                                $course['icon']
                                ?? ''
                            )
                        );

                    if (
                        $icon === ''
                    ) {

                        $icon =
                            'fa-solid fa-book-open';

                    }

                    ?>


                    <div class="course-item">


                        <div class="course-icon">

                            <i
                                class="<?php
                                echo h($icon);
                                ?>"
                            ></i>

                        </div>


                        <div class="course-details">


                            <?php if (
                                trim(
                                    (string)$course['course_tag']
                                ) !== ''
                            ): ?>

                                <div
                                    class="course-tag"
                                >

                                    <?php
                                    echo h(
                                        $course['course_tag']
                                    );
                                    ?>

                                </div>

                            <?php endif; ?>


                            <div class="course-title">

                                <?php
                                echo h(
                                    $course['title']
                                );
                                ?>

                            </div>


                            <?php if (
                                trim(
                                    (string)$course['description']
                                ) !== ''
                            ): ?>

                                <div
                                    class="
                                    course-description
                                    "
                                >

                                    <?php
                                    echo h(
                                        $course['description']
                                    );
                                    ?>

                                </div>

                            <?php endif; ?>


                            <div class="badges">


                                <span
                                    class="
                                        badge
                                        <?php
                                        echo (int)$course['is_active'] === 1
                                            ? 'badge-active'
                                            : 'badge-off';
                                        ?>
                                    "
                                >

                                    <i
                                        class="
                                        fa-solid
                                        <?php
                                        echo (int)$course['is_active'] === 1
                                            ? 'fa-circle-check'
                                            : 'fa-circle-xmark';
                                        ?>
                                        "
                                    ></i>

                                    <?php
                                    echo (int)$course['is_active'] === 1
                                        ? 'Active'
                                        : 'Hidden';
                                    ?>

                                </span>


                                <?php if (
                                    (int)$course['is_featured'] === 1
                                ): ?>

                                    <span
                                        class="
                                        badge
                                        badge-featured
                                        "
                                    >

                                        <i
                                            class="
                                            fa-solid
                                            fa-star
                                            "
                                        ></i>

                                        Featured

                                    </span>

                                <?php endif; ?>


                                <span
                                    class="
                                    badge
                                    badge-order
                                    "
                                >

                                    Order:
                                    <?php
                                    echo (int)$course['sort_order'];
                                    ?>

                                </span>


                            </div>


                            <div class="actions">


                                <!-- EDIT -->

                                <a
                                    href="?edit=<?php
                                    echo (int)$course['id'];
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


                                <!-- ACTIVE -->

                                <a
                                    href="?toggle=<?php
                                    echo (int)$course['id'];
                                    ?>"
                                    class="
                                    action
                                    action-toggle
                                    "
                                    onclick="
                                        return confirm(
                                            'Course visibility change करें?'
                                        );
                                    "
                                >

                                    <i
                                        class="
                                        fa-solid
                                        fa-eye
                                        "
                                    ></i>

                                    <?php

                                    echo (int)$course['is_active'] === 1
                                        ? 'Hide'
                                        : 'Show';

                                    ?>

                                </a>


                                <!-- FEATURED -->

                                <a
                                    href="?featured=<?php
                                    echo (int)$course['id'];
                                    ?>"
                                    class="
                                    action
                                    action-featured
                                    "
                                    onclick="
                                        return confirm(
                                            'Featured status change करें?'
                                        );
                                    "
                                >

                                    <i
                                        class="
                                        fa-solid
                                        fa-star
                                        "
                                    ></i>

                                    <?php

                                    echo (int)$course['is_featured'] === 1
                                        ? 'Unfeature'
                                        : 'Feature';

                                    ?>

                                </a>


                                <!-- DELETE -->

                                <a
                                    href="?delete=<?php
                                    echo (int)$course['id'];
                                    ?>"
                                    class="
                                    action
                                    action-delete
                                    "
                                    onclick="
                                        return confirm(
                                            'यह course permanently delete हो जाएगा। Continue?'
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

                    </div>


                <?php endforeach; ?>


            </div>

        </div>


    </div>

</div>


<script>

document.addEventListener(
    "DOMContentLoaded",
    function(){

        const input =
            document.getElementById(
                "iconInput"
            );

        const preview =
            document.getElementById(
                "iconPreview"
            );


        if(
            input &&
            preview
        ){

            input.addEventListener(
                "input",
                function(){

                    preview.className =
                        this.value.trim()
                        || "fa-solid fa-book-open";

                }
            );

        }

    }
);

</script>


</body>

</html>