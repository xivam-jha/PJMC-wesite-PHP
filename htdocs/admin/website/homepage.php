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

function h($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}


/* =========================================================
   DEFAULT SETTINGS
========================================================= */

$defaults = [

    'homepage_title' => 'Pawan Jha Mathematics Classes',

    'homepage_subtitle' =>
        'Concept • Confidence • Success',

    'homepage_description' =>
        'Class 6 to 10 Mathematics, Science & English के साथ NMMS एवं Navodaya की विशेष तैयारी।',

    'notice_text' =>
        '📢 हमारे यहाँ मेधा छात्रवृत्ति परीक्षा एवं नवोदय विद्यालय प्रवेश परीक्षा की सर्वश्रेष्ठ तैयारी कराई जाती है। नए बैच में नामांकन प्रारम्भ।',

    'admission_enabled' => '1',

    'admission_title' =>
        'Admission Open',

    'admission_text' =>
        'Class 6–10 के लिए Mathematics, Science & English के साथ NMMS एवं Navodaya की विशेष तैयारी।'

];


/* =========================================================
   CREATE MISSING SETTINGS
========================================================= */

foreach ($defaults as $key => $value) {

    $check = $conn->prepare("
        SELECT id
        FROM website_settings
        WHERE setting_key = ?
        LIMIT 1
    ");

    $check->execute([$key]);

    if (!$check->fetchColumn()) {

        $insert = $conn->prepare("
            INSERT INTO website_settings
            (
                setting_key,
                setting_value
            )
            VALUES
            (
                ?,
                ?
            )
        ");

        $insert->execute([
            $key,
            $value
        ]);
    }
}


/* =========================================================
   SAVE SETTINGS
========================================================= */

$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $settings = [

        'homepage_title' =>
            trim($_POST['homepage_title'] ?? ''),

        'homepage_subtitle' =>
            trim($_POST['homepage_subtitle'] ?? ''),

        'homepage_description' =>
            trim($_POST['homepage_description'] ?? ''),

        'notice_text' =>
            trim($_POST['notice_text'] ?? ''),

        'admission_enabled' =>
            isset($_POST['admission_enabled'])
                ? '1'
                : '0',

        'admission_title' =>
            trim($_POST['admission_title'] ?? ''),

        'admission_text' =>
            trim($_POST['admission_text'] ?? '')

    ];


    foreach ($settings as $key => $value) {

        $update = $conn->prepare("
            UPDATE website_settings

            SET setting_value = ?

            WHERE setting_key = ?
        ");

        $update->execute([
            $value,
            $key
        ]);
    }


    $success =
        "Homepage settings successfully updated.";
}


/* =========================================================
   LOAD SETTINGS
========================================================= */

$settings = $defaults;

$stmt = $conn->query("
    SELECT
        setting_key,
        setting_value
    FROM website_settings
");

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

    $settings[
        $row['setting_key']
    ] = $row['setting_value'];
}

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
    Homepage Settings | PJMC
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
        1000px,
        100%
    );

    margin:auto;

    padding:
        25px
        15px
        50px;

}

.hero{

    padding:28px;

    color:#fff;

    border-radius:25px;

    background:
        linear-gradient(
            135deg,
            #0f2f75,
            #2563eb
        );

    box-shadow:
        0 20px 55px
        rgba(37,99,235,.18);

}

.hero h1{

    margin:0;

    font-size:28px;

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

.back{

    display:inline-flex;

    align-items:center;

    gap:7px;

    margin-top:16px;

    padding:
        9px 13px;

    color:#fff;

    background:
        rgba(255,255,255,.12);

    border:
        1px solid
        rgba(255,255,255,.16);

    border-radius:11px;

    text-decoration:none;

    font-size:11px;

    font-weight:700;

}

.form-card{

    margin-top:20px;

    padding:24px;

    background:#fff;

    border:
        1px solid
        #e5eaf2;

    border-radius:22px;

    box-shadow:
        0 10px 30px
        rgba(15,23,42,.06);

}

.field{

    margin-bottom:18px;

}

label{

    display:block;

    margin-bottom:7px;

    font-size:12px;

    font-weight:800;

}

input,
textarea{

    width:100%;

    padding:
        12px 13px;

    border:
        1px solid
        #dbe3ef;

    border-radius:12px;

    outline:none;

    font:inherit;

    font-size:13px;

    color:#172033;

    background:#fff;

}

input:focus,
textarea:focus{

    border-color:#2563eb;

    box-shadow:
        0 0 0 4px
        rgba(37,99,235,.08);

}

textarea{

    min-height:120px;

    resize:vertical;

    line-height:1.6;

}

.switch-row{

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:15px;

    padding:15px;

    border-radius:14px;

    background:#f8fafc;

    border:
        1px solid
        #e5eaf2;

}

.switch-row strong{

    display:block;

    font-size:13px;

}

.switch-row small{

    display:block;

    margin-top:3px;

    color:#64748b;

    font-size:10px;

}

.switch{

    position:relative;

    width:52px;

    height:28px;

    flex:0 0 52px;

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

    width:22px;

    height:22px;

    left:3px;

    top:3px;

    border-radius:50%;

    background:#fff;

    transition:.2s;

    box-shadow:
        0 2px 7px
        rgba(0,0,0,.18);

}

.switch input:checked + .slider{

    background:#16a34a;

}

.switch input:checked + .slider:before{

    transform:
        translateX(24px);

}

.save-row{

    display:flex;

    justify-content:flex-end;

    margin-top:22px;

}

.save-btn{

    display:inline-flex;

    align-items:center;

    gap:8px;

    padding:
        13px 20px;

    border:0;

    border-radius:13px;

    color:#fff;

    background:
        linear-gradient(
            135deg,
            #2563eb,
            #4338ca
        );

    font:inherit;

    font-size:12px;

    font-weight:800;

    cursor:pointer;

    box-shadow:
        0 10px 24px
        rgba(37,99,235,.20);

}

.success{

    margin-bottom:18px;

    padding:
        12px 14px;

    border-radius:12px;

    color:#166534;

    background:#f0fdf4;

    border:
        1px solid
        #bbf7d0;

    font-size:12px;

    font-weight:700;

}

.section-title{

    margin:
        0 0 14px;

    font-size:17px;

    font-weight:800;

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

    .form-card{

        padding:18px;

        border-radius:18px;

    }

    .save-row{

        display:block;

    }

    .save-btn{

        width:100%;

        justify-content:center;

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

            <i class="fa-solid fa-house"></i>

            Homepage Settings

        </h1>

        <p>

            Homepage का text, notice और admission settings
            यहीं से manage करें।

        </p>

        <a
            href="index.php"
            class="back"
        >

            <i class="fa-solid fa-arrow-left"></i>

            Website Manager

        </a>

    </div>


    <!-- =====================================================
         FORM
    ===================================================== -->

    <form
        method="post"
        class="form-card"
    >


        <?php if ($success): ?>

            <div class="success">

                <i class="fa-solid fa-circle-check"></i>

                <?php
                echo h($success);
                ?>

            </div>

        <?php endif; ?>


        <h2 class="section-title">
            Basic Homepage
        </h2>


        <!-- TITLE -->

        <div class="field">

            <label>
                Homepage Title
            </label>

            <input
                type="text"
                name="homepage_title"
                maxlength="200"
                value="<?php
                echo h(
                    $settings['homepage_title']
                );
                ?>"
            >

        </div>


        <!-- SUBTITLE -->

        <div class="field">

            <label>
                Homepage Subtitle
            </label>

            <input
                type="text"
                name="homepage_subtitle"
                maxlength="300"
                value="<?php
                echo h(
                    $settings['homepage_subtitle']
                );
                ?>"
            >

        </div>


        <!-- DESCRIPTION -->

        <div class="field">

            <label>
                Homepage Description
            </label>

            <textarea
                name="homepage_description"
                maxlength="1000"
            ><?php
            echo h(
                $settings['homepage_description']
            );
            ?></textarea>

        </div>


        <!-- NOTICE -->

        <h2 class="section-title">

            Notice / Announcement

        </h2>


        <div class="field">

            <label>
                Homepage Notice
            </label>

            <textarea
                name="notice_text"
                maxlength="2000"
            ><?php
            echo h(
                $settings['notice_text']
            );
            ?></textarea>

        </div>


        <!-- ADMISSION -->

        <h2 class="section-title">

            Admission Settings

        </h2>


        <div class="field">

            <div class="switch-row">

                <div>

                    <strong>
                        Admission Open
                    </strong>

                    <small>
                        Admission strip और popup को
                        ON/OFF करें।
                    </small>

                </div>


                <label class="switch">

                    <input
                        type="checkbox"
                        name="admission_enabled"
                        value="1"

                        <?php
                        echo (
                            $settings[
                                'admission_enabled'
                            ] === '1'
                        )
                            ? 'checked'
                            : '';
                        ?>
                    >

                    <span class="slider"></span>

                </label>

            </div>

        </div>


        <!-- ADMISSION TITLE -->

        <div class="field">

            <label>
                Admission Popup Title
            </label>

            <input
                type="text"
                name="admission_title"
                maxlength="200"
                value="<?php
                echo h(
                    $settings['admission_title']
                );
                ?>"
            >

        </div>


        <!-- ADMISSION TEXT -->

        <div class="field">

            <label>
                Admission Popup Message
            </label>

            <textarea
                name="admission_text"
                maxlength="1000"
            ><?php
            echo h(
                $settings['admission_text']
            );
            ?></textarea>

        </div>


        <!-- SAVE -->

        <div class="save-row">

            <button
                type="submit"
                class="save-btn"
            >

                <i
                    class="fa-solid fa-floppy-disk"
                ></i>

                Save Homepage Settings

            </button>

        </div>


    </form>

</div>

</body>

</html>