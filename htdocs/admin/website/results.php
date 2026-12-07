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
   UPLOAD DIRECTORY
========================================================= */

$uploadDir = __DIR__ . "/../../assets/uploads/results/";

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}


/* =========================================================
   DELETE RESULT
========================================================= */

if (
    isset($_GET['delete']) &&
    ctype_digit($_GET['delete'])
) {

    $id = (int)$_GET['delete'];

    $stmt = $conn->prepare("
        SELECT photo
        FROM website_results
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);

    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($result) {

        $photo = trim(
            (string)($result['photo'] ?? '')
        );

        if (
            $photo !== '' &&
            strpos($photo, 'http://') !== 0 &&
            strpos($photo, 'https://') !== 0
        ) {

            $photoFile =
                __DIR__
                . "/../../"
                . ltrim($photo, "/");

            if (is_file($photoFile)) {
                @unlink($photoFile);
            }
        }


        $deleteStmt = $conn->prepare("
            DELETE FROM website_results
            WHERE id = ?
            LIMIT 1
        ");

        $deleteStmt->execute([$id]);
    }

    header("Location: results.php?success=deleted");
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
        UPDATE website_results

        SET is_active =
            CASE
                WHEN is_active = 1 THEN 0
                ELSE 1
            END

        WHERE id = ?

        LIMIT 1
    ");

    $stmt->execute([$id]);

    header("Location: results.php?success=toggled");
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
        UPDATE website_results

        SET is_featured =
            CASE
                WHEN is_featured = 1 THEN 0
                ELSE 1
            END

        WHERE id = ?

        LIMIT 1
    ");

    $stmt->execute([$id]);

    header("Location: results.php?success=featured");
    exit;
}


/* =========================================================
   EDIT RESULT
========================================================= */

$editId = 0;
$editResult = null;

if (
    isset($_GET['edit']) &&
    ctype_digit($_GET['edit'])
) {

    $editId = (int)$_GET['edit'];

    $stmt = $conn->prepare("
        SELECT *
        FROM website_results
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$editId]);

    $editResult =
        $stmt->fetch(PDO::FETCH_ASSOC);
}


/* =========================================================
   SAVE RESULT
========================================================= */

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id = (int)(
        $_POST['id'] ?? 0
    );

    $studentName =
        trim(
            $_POST['student_name'] ?? ''
        );

    $className =
        trim(
            $_POST['class_name'] ?? ''
        );

    $percentage =
        trim(
            $_POST['percentage'] ?? ''
        );

    $resultText =
        trim(
            $_POST['result_text'] ?? ''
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

    if ($studentName === '') {

        $error =
            "Student name is required.";

    } elseif (
        mb_strlen($studentName) > 150
    ) {

        $error =
            "Student name must be 150 characters or less.";

    }


    if (
        $error === '' &&
        $percentage !== ''
    ) {

        if (
            !is_numeric($percentage) ||
            (float)$percentage < 0 ||
            (float)$percentage > 100
        ) {

            $error =
                "Percentage must be between 0 and 100.";

        }

    }


    /* =====================================================
       CURRENT PHOTO
    ===================================================== */

    $currentPhoto = '';

    if ($id > 0) {

        $stmt = $conn->prepare("
            SELECT photo
            FROM website_results
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$id]);

        $currentPhoto =
            (string)(
                $stmt->fetchColumn()
                ?: ''
            );
    }


    /* =====================================================
       PHOTO UPLOAD
    ===================================================== */

    $photoPath =
        $currentPhoto;


    if (
        $error === '' &&
        isset($_FILES['photo']) &&
        $_FILES['photo']['error']
        !== UPLOAD_ERR_NO_FILE
    ) {

        if (
            $_FILES['photo']['error']
            !== UPLOAD_ERR_OK
        ) {

            $error =
                "Result photo upload failed.";

        } else {

            $allowed = [

                'image/jpeg' => 'jpg',

                'image/png' => 'png',

                'image/webp' => 'webp'

            ];


            $finfo =
                new finfo(
                    FILEINFO_MIME_TYPE
                );


            $mime =
                $finfo->file(
                    $_FILES['photo']['tmp_name']
                );


            if (
                !isset($allowed[$mime])
            ) {

                $error =
                    "Only JPG, PNG or WEBP photos are allowed.";

            } elseif (
                $_FILES['photo']['size']
                > 3 * 1024 * 1024
            ) {

                $error =
                    "Result photo must be 3 MB or smaller.";

            } else {

                $filename =
                    "result_"
                    . bin2hex(
                        random_bytes(12)
                    )
                    . "."
                    . $allowed[$mime];


                $target =
                    $uploadDir
                    . $filename;


                if (
                    !move_uploaded_file(
                        $_FILES['photo']['tmp_name'],
                        $target
                    )
                ) {

                    $error =
                        "Could not save result photo.";

                } else {

                    $photoPath =
                        "assets/uploads/results/"
                        . $filename;


                    /* Delete old local photo */

                    if (
                        $currentPhoto !== '' &&
                        strpos(
                            $currentPhoto,
                            'http://'
                        ) !== 0 &&
                        strpos(
                            $currentPhoto,
                            'https://'
                        ) !== 0
                    ) {

                        $oldFile =
                            __DIR__
                            . "/../../"
                            . ltrim(
                                $currentPhoto,
                                "/"
                            );


                        if (
                            is_file($oldFile) &&
                            $oldFile !== $target
                        ) {

                            @unlink(
                                $oldFile
                            );

                        }
                    }

                }

            }

        }

    }


    /* =====================================================
       SAVE DATABASE
    ===================================================== */

    if ($error === '') {

        $percentageValue =
            $percentage === ''
                ? null
                : (float)$percentage;


        if ($id > 0) {

            $stmt = $conn->prepare("
                UPDATE website_results

                SET
                    student_name = ?,
                    class_name = ?,
                    percentage = ?,
                    photo = ?,
                    result_text = ?,
                    sort_order = ?,
                    is_featured = ?,
                    is_active = ?

                WHERE id = ?

                LIMIT 1
            ");

            $stmt->execute([

                $studentName,

                $className !== ''
                    ? $className
                    : null,

                $percentageValue,

                $photoPath !== ''
                    ? $photoPath
                    : null,

                $resultText !== ''
                    ? $resultText
                    : null,

                $sortOrder,

                $isFeatured,

                $isActive,

                $id

            ]);

            header(
                "Location: results.php?success=updated"
            );

            exit;

        } else {

            $stmt = $conn->prepare("
                INSERT INTO website_results
                (
                    student_name,
                    class_name,
                    percentage,
                    photo,
                    result_text,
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
                    ?
                )
            ");

            $stmt->execute([

                $studentName,

                $className !== ''
                    ? $className
                    : null,

                $percentageValue,

                $photoPath !== ''
                    ? $photoPath
                    : null,

                $resultText !== ''
                    ? $resultText
                    : null,

                $sortOrder,

                $isFeatured,

                $isActive

            ]);

            header(
                "Location: results.php?success=added"
            );

            exit;
        }
    }
}


/* =========================================================
   LOAD RESULTS
========================================================= */

$stmt = $conn->query("
    SELECT *
    FROM website_results
    ORDER BY
        sort_order ASC,
        id ASC
");

$results =
    $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );


/* =========================================================
   FORM VALUES
========================================================= */

$form = [

    'id' =>
        $editResult['id'] ?? 0,

    'student_name' =>
        $editResult['student_name'] ?? '',

    'class_name' =>
        $editResult['class_name'] ?? '',

    'percentage' =>
        $editResult['percentage'] ?? '',

    'photo' =>
        $editResult['photo'] ?? '',

    'result_text' =>
        $editResult['result_text'] ?? '',

    'sort_order' =>
        $editResult['sort_order'] ?? 0,

    'is_featured' =>
        isset($editResult['is_featured'])
            ? (int)$editResult['is_featured']
            : 0,

    'is_active' =>
        isset($editResult['is_active'])
            ? (int)$editResult['is_active']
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
    Results Manager | PJMC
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
            rgba(56,189,248,.18),
            transparent 30%
        ),

        linear-gradient(
            135deg,
            #1e3a8a,
            #2563eb
        );

    box-shadow:
        0 22px 55px
        rgba(37,99,235,.18);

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
   GRID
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
   CARDS
========================================================= */

.form-card,
.list-card{

    padding:21px;

    background:#fff;

    border:
        1px solid
        #e4eaf2;

    border-radius:21px;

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

    margin-bottom:16px;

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

    border-color:#2563eb;

    box-shadow:
        0 0 0 4px
        rgba(37,99,235,.07);

}


textarea{

    min-height:90px;

    resize:vertical;

    line-height:1.55;

}


/* =========================================================
   PHOTO
========================================================= */

.photo-preview{

    overflow:hidden;

    margin-bottom:13px;

    border-radius:15px;

    aspect-ratio:
        4 / 3;

    background:#eef4ff;

}


.photo-preview img{

    width:100%;

    height:100%;

    display:block;

    object-fit:cover;

}


.photo-empty{

    height:100%;

    display:flex;

    align-items:center;

    justify-content:center;

    color:#94a3b8;

    font-size:11px;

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

    cursor:pointer;

    border-radius:30px;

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

}


.switch input:checked + .slider{

    background:#2563eb;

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
   RESULT LIST
========================================================= */

.result-list{

    display:grid;

    gap:12px;

}


.result-item{

    display:flex;

    gap:13px;

    padding:14px;

    border:
        1px solid
        #e5eaf2;

    border-radius:16px;

    background:#fff;

}


.result-thumb{

    width:74px;

    height:88px;

    flex:0 0 74px;

    overflow:hidden;

    border-radius:13px;

    background:#eef4ff;

}


.result-thumb img{

    width:100%;

    height:100%;

    object-fit:cover;

    display:block;

}


.result-thumb-empty{

    width:100%;

    height:100%;

    display:flex;

    align-items:center;

    justify-content:center;

    color:#94a3b8;

    font-size:20px;

}


.result-details{

    min-width:0;

    flex:1;

}


.student-name{

    font-size:14px;

    font-weight:800;

}


.class-name{

    margin-top:3px;

    color:#64748b;

    font-size:10px;

}


.percentage{

    margin-top:5px;

    color:#2563eb;

    font-size:15px;

    font-weight:800;

}


.result-meta{

    display:flex;

    flex-wrap:wrap;

    gap:6px;

    margin-top:7px;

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


    .result-item{

        padding:12px;

    }


    .result-thumb{

        width:62px;

        height:76px;

        flex-basis:62px;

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
                class="fa-solid fa-trophy"
            ></i>

            Results Manager

        </h1>


        <p>

            Homepage के Top Results में दिखने वाले
            students, percentage और photos को manage करें।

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
                    ? 'Result successfully added.'
                    : (
                        $success === 'updated'
                            ? 'Result successfully updated.'
                            : (
                                $success === 'deleted'
                                    ? 'Result successfully deleted.'
                                    : 'Result setting updated.'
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
                    ? 'Edit Result'
                    : 'Add New Result';

                ?>

            </h2>


            <!-- CURRENT PHOTO -->

            <?php if (
                trim(
                    (string)$form['photo']
                ) !== ''
            ): ?>

                <div class="photo-preview">

                    <img
                        src="../../<?php
                        echo h(
                            ltrim(
                                $form['photo'],
                                '/'
                            )
                        );
                        ?>"
                        alt="Result Photo"
                    >

                </div>

            <?php else: ?>

                <div class="photo-preview">

                    <div class="photo-empty">

                        <i
                            class="fa-solid fa-user"
                        ></i>

                    </div>

                </div>

            <?php endif; ?>


            <form
                method="post"
                enctype="multipart/form-data"
            >


                <input
                    type="hidden"
                    name="id"
                    value="<?php
                    echo (int)$form['id'];
                    ?>"
                >


                <!-- STUDENT NAME -->

                <div class="field">

                    <label>
                        Student Name *
                    </label>

                    <input
                        type="text"
                        name="student_name"
                        maxlength="150"
                        required
                        value="<?php
                        echo h(
                            $form['student_name']
                        );
                        ?>"
                        placeholder="Example: Rajan Kumar"
                    >

                </div>


                <!-- CLASS -->

                <div class="field">

                    <label>
                        Class
                    </label>

                    <input
                        type="text"
                        name="class_name"
                        maxlength="100"
                        value="<?php
                        echo h(
                            $form['class_name']
                        );
                        ?>"
                        placeholder="Example: Class 10"
                    >

                </div>


                <!-- PERCENTAGE -->

                <div class="field">

                    <label>
                        Percentage
                    </label>

                    <input
                        type="number"
                        name="percentage"
                        min="0"
                        max="100"
                        step="0.01"
                        value="<?php
                        echo h(
                            $form['percentage']
                        );
                        ?>"
                        placeholder="93"
                    >

                </div>


                <!-- PHOTO -->

                <div class="field">

                    <label>
                        Student Photo
                    </label>

                    <input
                        type="file"
                        name="photo"
                        accept="
                            image/jpeg,
                            image/png,
                            image/webp
                        "
                    >

                    <div
                        style="
                            margin-top:5px;
                            color:#64748b;
                            font-size:9px;
                        "
                    >

                        JPG / PNG / WEBP • Maximum 3 MB

                    </div>

                </div>


                <!-- RESULT TEXT -->

                <div class="field">

                    <label>
                        Result Text
                    </label>

                    <input
                        type="text"
                        name="result_text"
                        maxlength="255"
                        value="<?php
                        echo h(
                            $form['result_text']
                        );
                        ?>"
                        placeholder="Example: Brilliant Performance"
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
                                Featured Result
                            </strong>

                            <small>
                                Featured student को special
                                highlight दिया जा सकेगा।
                            </small>

                        </div>


                        <label
                            class="switch featured"
                        >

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
                                Show Result
                            </strong>

                            <small>
                                OFF करने पर result homepage
                                पर दिखाई नहीं देगा।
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
                        ? 'Update Result'
                        : 'Add Result';

                    ?>

                </button>


            </form>

        </div>


        <!-- =================================================
             RESULT LIST
        ================================================= -->

        <div class="list-card">

            <h2 class="card-title">

                Existing Results

            </h2>


            <div class="result-list">


                <?php if (
                    !$results
                ): ?>

                    <div class="empty">

                        <i
                            class="fa-solid fa-trophy"
                        ></i>

                        <br><br>

                        अभी कोई result नहीं है।

                    </div>

                <?php endif; ?>


                <?php foreach (
                    $results
                    as $result
                ): ?>


                    <?php

                    $photo =
                        trim(
                            (string)(
                                $result['photo']
                                ?? ''
                            )
                        );

                    ?>


                    <div class="result-item">


                        <!-- PHOTO -->

                        <div class="result-thumb">

                            <?php if (
                                $photo !== ''
                            ): ?>

                                <img
                                    src="../../<?php
                                    echo h(
                                        ltrim(
                                            $photo,
                                            '/'
                                        )
                                    );
                                    ?>"
                                    alt="<?php
                                    echo h(
                                        $result['student_name']
                                    );
                                    ?>"
                                    loading="lazy"
                                >

                            <?php else: ?>

                                <div
                                    class="result-thumb-empty"
                                >

                                    <i
                                        class="
                                        fa-solid
                                        fa-user
                                        "
                                    ></i>

                                </div>

                            <?php endif; ?>

                        </div>


                        <!-- DETAILS -->

                        <div class="result-details">


                            <div class="student-name">

                                <?php
                                echo h(
                                    $result['student_name']
                                );
                                ?>

                            </div>


                            <?php if (
                                trim(
                                    (string)(
                                        $result['class_name']
                                        ?? ''
                                    )
                                ) !== ''
                            ): ?>

                                <div class="class-name">

                                    <?php
                                    echo h(
                                        $result['class_name']
                                    );
                                    ?>

                                </div>

                            <?php endif; ?>


                            <?php if (
                                $result['percentage']
                                !== null &&
                                $result['percentage']
                                !== ''
                            ): ?>

                                <div class="percentage">

                                    <?php
                                    echo rtrim(
                                        rtrim(
                                            number_format(
                                                (float)$result['percentage'],
                                                2,
                                                '.',
                                                ''
                                            ),
                                            '0'
                                        ),
                                        '.'
                                    );
                                    ?>%

                                </div>

                            <?php endif; ?>


                            <?php if (
                                trim(
                                    (string)(
                                        $result['result_text']
                                        ?? ''
                                    )
                                ) !== ''
                            ): ?>

                                <div
                                    class="class-name"
                                    style="margin-top:3px;"
                                >

                                    <?php
                                    echo h(
                                        $result['result_text']
                                    );
                                    ?>

                                </div>

                            <?php endif; ?>


                            <!-- BADGES -->

                            <div class="result-meta">


                                <span
                                    class="
                                    badge
                                    <?php
                                    echo (int)$result['is_active'] === 1
                                        ? 'badge-active'
                                        : 'badge-off';
                                    ?>
                                    "
                                >

                                    <i
                                        class="
                                        fa-solid
                                        <?php
                                        echo (int)$result['is_active'] === 1
                                            ? 'fa-circle-check'
                                            : 'fa-circle-xmark';
                                        ?>
                                        "
                                    ></i>

                                    <?php
                                    echo (int)$result['is_active'] === 1
                                        ? 'Active'
                                        : 'Hidden';
                                    ?>

                                </span>


                                <?php if (
                                    (int)$result['is_featured'] === 1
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
                                    echo (int)$result['sort_order'];
                                    ?>

                                </span>


                            </div>


                            <!-- ACTIONS -->

                            <div class="actions">


                                <a
                                    href="?edit=<?php
                                    echo (int)$result['id'];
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


                                <a
                                    href="?toggle=<?php
                                    echo (int)$result['id'];
                                    ?>"
                                    class="
                                    action
                                    action-toggle
                                    "
                                    onclick="
                                        return confirm(
                                            'Result visibility change करें?'
                                        );
                                    "
                                >

                                    <i
                                        class="fa-solid fa-eye"
                                    ></i>

                                    <?php

                                    echo (int)$result['is_active'] === 1
                                        ? 'Hide'
                                        : 'Show';

                                    ?>

                                </a>


                                <a
                                    href="?featured=<?php
                                    echo (int)$result['id'];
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

                                    echo (int)$result['is_featured'] === 1
                                        ? 'Unfeature'
                                        : 'Feature';

                                    ?>

                                </a>


                                <a
                                    href="?delete=<?php
                                    echo (int)$result['id'];
                                    ?>"
                                    class="
                                    action
                                    action-delete
                                    "
                                    onclick="
                                        return confirm(
                                            'यह result permanently delete हो जाएगा। Continue?'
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


</body>

</html>