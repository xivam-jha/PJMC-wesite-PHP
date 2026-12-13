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

$uploadDir = __DIR__ . "/../../assets/uploads/slides/";

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}


/* =========================================================
   DELETE SLIDE
========================================================= */

if (
    isset($_GET['delete']) &&
    ctype_digit($_GET['delete'])
) {

    $id = (int)$_GET['delete'];

    $stmt = $conn->prepare("
        SELECT image
        FROM website_slides
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);

    $slide = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($slide) {

        $image = trim(
            (string)($slide['image'] ?? '')
        );

        if (
            $image !== '' &&
            strpos($image, 'http://') !== 0 &&
            strpos($image, 'https://') !== 0
        ) {

            $imageFile =
                __DIR__
                . "/../../"
                . ltrim($image, "/");

            if (is_file($imageFile)) {
                @unlink($imageFile);
            }
        }


        $deleteStmt = $conn->prepare("
            DELETE FROM website_slides
            WHERE id = ?
        ");

        $deleteStmt->execute([$id]);
    }

    header("Location: slides.php?success=deleted");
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
        UPDATE website_slides
        SET is_active =
            CASE
                WHEN is_active = 1 THEN 0
                ELSE 1
            END
        WHERE id = ?
    ");

    $stmt->execute([$id]);

    header("Location: slides.php?success=toggled");
    exit;
}


/* =========================================================
   ADD / EDIT
========================================================= */

$editId = 0;
$editSlide = null;

if (
    isset($_GET['edit']) &&
    ctype_digit($_GET['edit'])
) {

    $editId = (int)$_GET['edit'];

    $stmt = $conn->prepare("
        SELECT *
        FROM website_slides
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$editId]);

    $editSlide =
        $stmt->fetch(PDO::FETCH_ASSOC);

}


/* =========================================================
   SAVE FORM
========================================================= */

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id = (int)(
        $_POST['id'] ?? 0
    );

    $title =
        trim(
            $_POST['title'] ?? ''
        );

    $subtitle =
        trim(
            $_POST['subtitle'] ?? ''
        );

    $description =
        trim(
            $_POST['description'] ?? ''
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

    $isActive =
        isset($_POST['is_active'])
            ? 1
            : 0;


    /* =====================================================
       CURRENT IMAGE
    ===================================================== */

    $currentImage = '';

    if ($id > 0) {

        $stmt = $conn->prepare("
            SELECT image
            FROM website_slides
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$id]);

        $currentImage =
            (string)(
                $stmt->fetchColumn()
                ?: ''
            );
    }


    /* =====================================================
       IMAGE UPLOAD
    ===================================================== */

    $imagePath = $currentImage;

    if (
        isset($_FILES['image']) &&
        $_FILES['image']['error']
        !== UPLOAD_ERR_NO_FILE
    ) {

        if (
            $_FILES['image']['error']
            !== UPLOAD_ERR_OK
        ) {

            $error =
                "Slide image upload failed.";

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
                    $_FILES['image']['tmp_name']
                );


            if (
                !isset($allowed[$mime])
            ) {

                $error =
                    "Only JPG, PNG or WEBP images are allowed.";

            } elseif (
                $_FILES['image']['size']
                > 5 * 1024 * 1024
            ) {

                $error =
                    "Slide image must be 5 MB or smaller.";

            } else {

                $filename =
                    "slide_"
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
                        $_FILES['image']['tmp_name'],
                        $target
                    )
                ) {

                    $error =
                        "Could not save slide image.";

                } else {

                    $imagePath =
                        "assets/uploads/slides/"
                        . $filename;


                    /* Delete old local image */

                    if (
                        $currentImage !== '' &&
                        strpos(
                            $currentImage,
                            'http://'
                        ) !== 0 &&
                        strpos(
                            $currentImage,
                            'https://'
                        ) !== 0
                    ) {

                        $oldFile =
                            __DIR__
                            . "/../../"
                            . ltrim(
                                $currentImage,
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

        if (
            $imagePath === ''
        ) {

            $error =
                "Please upload a slide image.";

        } else {

            if ($id > 0) {

                $stmt = $conn->prepare("
                    UPDATE website_slides

                    SET
                        title = ?,
                        subtitle = ?,
                        description = ?,
                        image = ?,
                        button_text = ?,
                        button_link = ?,
                        sort_order = ?,
                        is_active = ?

                    WHERE id = ?
                ");

                $stmt->execute([

                    $title,

                    $subtitle,

                    $description,

                    $imagePath,

                    $buttonText,

                    $buttonLink,

                    $sortOrder,

                    $isActive,

                    $id

                ]);

                header(
                    "Location: slides.php?success=updated"
                );

                exit;

            } else {

                $stmt = $conn->prepare("
                    INSERT INTO website_slides
                    (
                        title,
                        subtitle,
                        description,
                        image,
                        button_text,
                        button_link,
                        sort_order,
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

                    $title,

                    $subtitle,

                    $description,

                    $imagePath,

                    $buttonText,

                    $buttonLink,

                    $sortOrder,

                    $isActive

                ]);

                header(
                    "Location: slides.php?success=added"
                );

                exit;
            }
        }
    }
}


/* =========================================================
   ALL SLIDES
========================================================= */

$stmt = $conn->query("
    SELECT *
    FROM website_slides
    ORDER BY
        sort_order ASC,
        id ASC
");

$slides =
    $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );


/* =========================================================
   FORM VALUES
========================================================= */

$form = [

    'id' => $editSlide['id'] ?? 0,

    'title' =>
        $editSlide['title'] ?? '',

    'subtitle' =>
        $editSlide['subtitle'] ?? '',

    'description' =>
        $editSlide['description'] ?? '',

    'image' =>
        $editSlide['image'] ?? '',

    'button_text' =>
        $editSlide['button_text'] ?? '',

    'button_link' =>
        $editSlide['button_link'] ?? '',

    'sort_order' =>
        $editSlide['sort_order'] ?? 0,

    'is_active' =>
        isset($editSlide['is_active'])
            ? (int)$editSlide['is_active']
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
    Hero Slides Manager | PJMC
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

    width:min(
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

.top-card{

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

.top-card h1{

    margin:0;

    font-size:28px;

}

.top-card p{

    margin:
        7px
        0 0;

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
   LAYOUT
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
   FORM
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
        0 0 17px;

    font-size:17px;

    font-weight:800;

}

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

    font-family:inherit;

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
   PREVIEW
========================================================= */

.image-preview{

    overflow:hidden;

    margin-bottom:14px;

    border-radius:15px;

    background:#eef4ff;

    aspect-ratio:
        16 / 7;

}

.image-preview img{

    width:100%;

    height:100%;

    object-fit:cover;

    display:block;

}

.no-preview{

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

    left:3px;

    top:3px;

    border-radius:50%;

    background:#fff;

    transition:.2s;

}

.switch input:checked + .slider{

    background:#16a34a;

}

.switch input:checked + .slider:before{

    transform:
        translateX(22px);

}


/* =========================================================
   BUTTON
========================================================= */

.save-btn{

    width:100%;

    min-height:44px;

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
   SLIDE LIST
========================================================= */

.slide-list{

    display:grid;

    gap:12px;

}

.slide-item{

    display:flex;

    gap:13px;

    padding:13px;

    border-radius:15px;

    border:
        1px solid
        #e5eaf2;

    background:#fff;

}

.slide-thumb{

    width:140px;

    height:78px;

    flex:0 0 140px;

    overflow:hidden;

    border-radius:11px;

    background:#eef4ff;

}

.slide-thumb img{

    width:100%;

    height:100%;

    object-fit:cover;

    display:block;

}

.slide-details{

    min-width:0;

    flex:1;

}

.slide-title{

    font-size:13px;

    font-weight:800;

}

.slide-subtitle{

    margin-top:3px;

    color:#64748b;

    font-size:10px;

}

.slide-meta{

    display:flex;

    align-items:center;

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

.action-delete{

    color:#991b1b;

    background:#fee2e2;

}

.empty{

    padding:40px 15px;

    text-align:center;

    color:#94a3b8;

    font-size:11px;

    border:
        1px dashed
        #cbd5e1;

    border-radius:15px;

}


/* =========================================================
   MESSAGE
========================================================= */

.message{

    margin:
        20px 0 0;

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

    .top-card{

        padding:22px;

        border-radius:20px;

    }

    .top-card h1{

        font-size:23px;

    }

    .form-card,
    .list-card{

        padding:17px;

        border-radius:18px;

    }

    .slide-item{

        flex-direction:column;

    }

    .slide-thumb{

        width:100%;

        height:auto;

        aspect-ratio:
            16 / 7;

    }

}

</style>

</head>


<body>

<div class="page">


    <!-- =====================================================
         HEADER
    ===================================================== -->

    <div class="top-card">

        <h1>

            <i
                class="fa-solid fa-images"
            ></i>

            Hero / Slides Manager

        </h1>

        <p>

            Homepage के Hero slider की images,
            text, buttons और order यहाँ से manage करें।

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


    <?php if (isset($_GET['success'])): ?>

        <div class="message">

            <i
                class="fa-solid fa-circle-check"
            ></i>

            <?php

            $successType =
                $_GET['success'];

            echo
                $successType === 'added'
                    ? 'Slide successfully added.'
                    : (
                        $successType === 'updated'
                            ? 'Slide successfully updated.'
                            : (
                                $successType === 'deleted'
                                    ? 'Slide successfully deleted.'
                                    : 'Slide status updated.'
                            )
                    );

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
                    ? 'Edit Slide'
                    : 'Add New Slide';
                ?>

            </h2>


            <?php if ($form['image'] !== ''): ?>

                <div class="image-preview">

                    <img
                        src="../../<?php
                        echo h(
                            ltrim(
                                $form['image'],
                                '/'
                            )
                        );
                        ?>"
                        alt="Slide Preview"
                    >

                </div>

            <?php else: ?>

                <div class="image-preview">

                    <div class="no-preview">

                        No slide image selected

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


                <!-- IMAGE -->

                <div class="field">

                    <label>

                        Slide Image
                        <?php
                        echo $editId > 0
                            ? '(optional)'
                            : '*';
                        ?>

                    </label>

                    <input
                        type="file"
                        name="image"
                        accept="
                            image/jpeg,
                            image/png,
                            image/webp
                        "
                        <?php
                        echo $editId > 0
                            ? ''
                            : 'required';
                        ?>
                    >

                </div>


                <!-- TITLE -->

                <div class="field">

                    <label>
                        Heading
                    </label>

                    <input
                        type="text"
                        name="title"
                        maxlength="200"
                        value="<?php
                        echo h(
                            $form['title']
                        );
                        ?>"
                        placeholder="Example: Welcome to PJMC"
                    >

                </div>


                <!-- SUBTITLE -->

                <div class="field">

                    <label>
                        Subtitle
                    </label>

                    <input
                        type="text"
                        name="subtitle"
                        maxlength="300"
                        value="<?php
                        echo h(
                            $form['subtitle']
                        );
                        ?>"
                        placeholder="Concept • Confidence • Success"
                    >

                </div>


                <!-- DESCRIPTION -->

                <div class="field">

                    <label>
                        Description
                    </label>

                    <textarea
                        name="description"
                        maxlength="1000"
                        placeholder="Short slide description"
                    ><?php
                    echo h(
                        $form['description']
                    );
                    ?></textarea>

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
                        placeholder="Example: Admission Form"
                    >

                </div>


                <!-- BUTTON LINK -->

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


                <!-- ACTIVE -->

                <div class="field">

                    <div class="switch-row">

                        <div>

                            <strong>
                                Show Slide
                            </strong>

                            <small>
                                OFF करने पर slide homepage पर नहीं दिखेगी।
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
                        ? 'Update Slide'
                        : 'Add Slide';
                    ?>

                </button>


            </form>

        </div>


        <!-- =================================================
             LIST
        ================================================= -->

        <div class="list-card">

            <h2 class="card-title">

                Existing Slides

            </h2>


            <div class="slide-list">


                <?php if (!$slides): ?>

                    <div class="empty">

                        <i
                            class="fa-solid fa-images"
                        ></i>

                        <br><br>

                        अभी कोई slide नहीं है।

                    </div>

                <?php endif; ?>


                <?php foreach (
                    $slides
                    as $slide
                ): ?>


                    <?php

                    $slideImage =
                        trim(
                            (string)(
                                $slide['image']
                                ?? ''
                            )
                        );

                    ?>


                    <div class="slide-item">


                        <div class="slide-thumb">

                            <?php if (
                                $slideImage !== ''
                            ): ?>

                                <img
                                    src="../../<?php
                                    echo h(
                                        ltrim(
                                            $slideImage,
                                            '/'
                                        )
                                    );
                                    ?>"
                                    alt="Hero Slide"
                                    loading="lazy"
                                >

                            <?php endif; ?>

                        </div>


                        <div class="slide-details">

                            <div class="slide-title">

                                <?php
                                echo h(
                                    $slide['title']
                                    ?: 'Untitled Slide'
                                );
                                ?>

                            </div>


                            <div class="slide-subtitle">

                                <?php
                                echo h(
                                    $slide['subtitle']
                                    ?: 'No subtitle'
                                );
                                ?>

                            </div>


                            <div class="slide-meta">


                                <span
                                    class="
                                        badge
                                        <?php
                                        echo (int)$slide['is_active'] === 1
                                            ? 'badge-active'
                                            : 'badge-off';
                                        ?>
                                    "
                                >

                                    <i
                                        class="
                                        fa-solid
                                        <?php
                                        echo (int)$slide['is_active'] === 1
                                            ? 'fa-circle-check'
                                            : 'fa-circle-xmark';
                                        ?>
                                        "
                                    ></i>

                                    <?php
                                    echo (int)$slide['is_active'] === 1
                                        ? 'Active'
                                        : 'Hidden';
                                    ?>

                                </span>


                                <span class="badge"
                                      style="
                                      background:#f1f5f9;
                                      color:#475569;
                                      ">

                                    Order:
                                    <?php
                                    echo (int)$slide['sort_order'];
                                    ?>

                                </span>


                            </div>


                            <div class="actions">


                                <a
                                    href="?edit=<?php
                                    echo (int)$slide['id'];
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
                                    echo (int)$slide['id'];
                                    ?>"
                                    class="
                                        action
                                        action-toggle
                                    "
                                    onclick="
                                        return confirm(
                                            'Change slide visibility?'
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
                                    echo (int)$slide['is_active'] === 1
                                        ? 'Hide'
                                        : 'Show';
                                    ?>

                                </a>


                                <a
                                    href="?delete=<?php
                                    echo (int)$slide['id'];
                                    ?>"
                                    class="
                                        action
                                        action-delete
                                    "
                                    onclick="
                                        return confirm(
                                            'यह slide permanently delete हो जाएगी। Continue?'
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