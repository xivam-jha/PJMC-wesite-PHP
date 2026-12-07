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
   DEFAULTS
========================================================= */

$defaults = [

    'admission_enabled' => '1',

    'admission_title' =>
        'Admission Open',

    'admission_text' =>
        'Class 6–10 के लिए Mathematics, Science & English के साथ NMMS एवं Navodaya की विशेष तैयारी।',

    'admission_button_text' =>
        'Proceed to Admission',

    'admission_button_link' =>
        'student/signup.php'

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
   SAVE
========================================================= */

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $settings = [

        'admission_enabled' =>
            isset($_POST['admission_enabled'])
                ? '1'
                : '0',

        'admission_title' =>
            trim(
                $_POST['admission_title']
                ?? ''
            ),

        'admission_text' =>
            trim(
                $_POST['admission_text']
                ?? ''
            ),

        'admission_button_text' =>
            trim(
                $_POST['admission_button_text']
                ?? ''
            ),

        'admission_button_link' =>
            trim(
                $_POST['admission_button_link']
                ?? ''
            )

    ];


    if (
        $settings['admission_title'] === ''
    ) {

        $error =
            'Admission title cannot be empty.';

    } elseif (
        $settings['admission_text'] === ''
    ) {

        $error =
            'Admission message cannot be empty.';

    } elseif (
        $settings['admission_button_text'] === ''
    ) {

        $error =
            'Admission button text cannot be empty.';

    } elseif (
        $settings['admission_button_link'] === ''
    ) {

        $error =
            'Admission button link cannot be empty.';

    }


    if ($error === '') {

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
            'Admission settings successfully updated.';
    }
}


/* =========================================================
   LOAD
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
    Admission Manager | PJMC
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
            1000px,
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
            rgba(250,204,21,.18),
            transparent 28%
        ),

        linear-gradient(
            135deg,
            #7c2d12,
            #ea580c
        );

    box-shadow:
        0 22px 55px
        rgba(234,88,12,.18);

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

    color:#ffedd5;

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
   ALERTS
========================================================= */

.alert{

    margin-top:20px;

    padding:
        12px
        14px;

    border-radius:12px;

    font-size:11px;

    font-weight:700;

}

.alert-success{

    color:#166534;

    background:#f0fdf4;

    border:
        1px solid
        #bbf7d0;

}

.alert-error{

    color:#991b1b;

    background:#fef2f2;

    border:
        1px solid
        #fecaca;

}


/* =========================================================
   CARD
========================================================= */

.form-card{

    margin-top:20px;

    padding:24px;

    border:
        1px solid
        #e4eaf2;

    border-radius:21px;

    background:#fff;

    box-shadow:
        0 10px 30px
        rgba(15,23,42,.06);

}

.section-title{

    margin:
        0
        0
        16px;

    font-size:18px;

    font-weight:800;

}


/* =========================================================
   FORM
========================================================= */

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
        12px
        13px;

    border:
        1px solid
        #dbe3ef;

    border-radius:12px;

    outline:none;

    font:inherit;

    font-size:13px;

    background:#fff;

    color:#172033;

}

input:focus,
textarea:focus{

    border-color:#ea580c;

    box-shadow:
        0 0 0 4px
        rgba(234,88,12,.07);

}

textarea{

    min-height:125px;

    resize:vertical;

    line-height:1.6;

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
        15px;

    border-radius:14px;

    background:#fff7ed;

    border:
        1px solid
        #fed7aa;

}

.switch-content strong{

    display:block;

    font-size:13px;

}

.switch-content small{

    display:block;

    margin-top:4px;

    color:#9a3412;

    font-size:10px;

    line-height:1.5;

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

    border-radius:30px;

    cursor:pointer;

    background:#cbd5e1;

    transition:.2s;

}

.slider:before{

    content:"";

    position:absolute;

    width:22px;

    height:22px;

    top:3px;

    left:3px;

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


/* =========================================================
   SAVE
========================================================= */

.save-btn{

    display:inline-flex;

    align-items:center;

    justify-content:center;

    gap:8px;

    width:100%;

    min-height:46px;

    padding:
        12px 18px;

    border:0;

    border-radius:13px;

    color:#fff;

    background:

        linear-gradient(
            135deg,
            #ea580c,
            #c2410c
        );

    font-family:inherit;

    font-size:12px;

    font-weight:800;

    cursor:pointer;

    box-shadow:
        0 10px 24px
        rgba(234,88,12,.20);

}

.save-btn:hover{

    transform:
        translateY(-1px);

}


/* =========================================================
   PREVIEW
========================================================= */

.preview{

    margin-top:20px;

    padding:20px;

    border:
        1px solid
        #e5e7eb;

    border-radius:18px;

    background:
        linear-gradient(
            135deg,
            #fff7ed,
            #ffffff
        );

}

.preview-label{

    margin-bottom:11px;

    color:#9a3412;

    font-size:10px;

    font-weight:800;

    letter-spacing:.7px;

}

.preview-box{

    padding:
        18px;

    border-radius:15px;

    background:#fff;

    border:
        1px solid
        #fed7aa;

    box-shadow:
        0 8px 20px
        rgba(15,23,42,.05);

}

.preview-badge{

    display:inline-flex;

    align-items:center;

    gap:6px;

    margin-bottom:9px;

    padding:
        6px 10px;

    border-radius:999px;

    color:#c2410c;

    background:#ffedd5;

    font-size:9px;

    font-weight:800;

}

.preview-box h3{

    margin:
        0 0 6px;

    font-size:18px;

    font-weight:800;

}

.preview-box p{

    margin:
        0 0 14px;

    color:#64748b;

    font-size:11px;

    line-height:1.65;

}

.preview-button{

    display:inline-flex;

    align-items:center;

    gap:7px;

    padding:
        9px 13px;

    border-radius:10px;

    color:#fff;

    background:#ea580c;

    text-decoration:none;

    font-size:10px;

    font-weight:800;

}


/* =========================================================
   MOBILE
========================================================= */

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

    .switch-row{

        padding:12px;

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
                class="fa-solid fa-user-plus"
            ></i>

            Admission Manager

        </h1>


        <p>

            Homepage के Admission Open strip और popup
            को एक ही जगह से manage करें।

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
         ALERTS
    ===================================================== -->

    <?php if ($success !== ''): ?>

        <div class="alert alert-success">

            <i
                class="fa-solid fa-circle-check"
            ></i>

            <?php
            echo h($success);
            ?>

        </div>

    <?php endif; ?>


    <?php if ($error !== ''): ?>

        <div class="alert alert-error">

            <i
                class="fa-solid fa-circle-exclamation"
            ></i>

            <?php
            echo h($error);
            ?>

        </div>

    <?php endif; ?>


    <!-- =====================================================
         FORM
    ===================================================== -->

    <form
        method="post"
        class="form-card"
    >


        <h2 class="section-title">

            Admission Settings

        </h2>


        <!-- ENABLE -->

        <div class="field">

            <div class="switch-row">

                <div class="switch-content">

                    <strong>
                        Admission Open
                    </strong>

                    <small>

                        OFF करने पर Homepage का
                        Admission Open strip और popup
                        दोनों hide हो जाएँगे।

                    </small>

                </div>


                <label class="switch">

                    <input
                        type="checkbox"
                        name="admission_enabled"
                        value="1"

                        <?php
                        echo $settings[
                            'admission_enabled'
                        ] === '1'
                            ? 'checked'
                            : '';
                        ?>
                    >

                    <span class="slider"></span>

                </label>

            </div>

        </div>


        <!-- TITLE -->

        <div class="field">

            <label>
                Popup Title
            </label>

            <input
                type="text"
                name="admission_title"
                maxlength="200"
                value="<?php
                echo h(
                    $settings[
                        'admission_title'
                    ]
                );
                ?>"
                placeholder="Admission Open"
                required
            >

        </div>


        <!-- MESSAGE -->

        <div class="field">

            <label>
                Popup Message
            </label>

            <textarea
                name="admission_text"
                maxlength="1000"
                required
            ><?php
            echo h(
                $settings[
                    'admission_text'
                ]
            );
            ?></textarea>

        </div>


        <!-- BUTTON TEXT -->

        <div class="field">

            <label>
                Button Text
            </label>

            <input
                type="text"
                name="admission_button_text"
                maxlength="100"
                value="<?php
                echo h(
                    $settings[
                        'admission_button_text'
                    ]
                );
                ?>"
                placeholder="Proceed to Admission"
                required
            >

        </div>


        <!-- BUTTON LINK -->

        <div class="field">

            <label>
                Button Link
            </label>

            <input
                type="text"
                name="admission_button_link"
                maxlength="500"
                value="<?php
                echo h(
                    $settings[
                        'admission_button_link'
                    ]
                );
                ?>"
                placeholder="student/signup.php"
                required
            >

        </div>


        <!-- SAVE -->

        <button
            type="submit"
            class="save-btn"
        >

            <i
                class="fa-solid fa-floppy-disk"
            ></i>

            Save Admission Settings

        </button>


        <!-- =================================================
             PREVIEW
        ================================================= -->

        <div class="preview">

            <div class="preview-label">

                LIVE STYLE PREVIEW

            </div>


            <div class="preview-box">


                <span class="preview-badge">

                    <i
                        class="fa-solid fa-fire"
                    ></i>

                    ADMISSION

                </span>


                <h3>

                    <?php
                    echo h(
                        $settings[
                            'admission_title'
                        ]
                    );
                    ?>

                </h3>


                <p>

                    <?php
                    echo nl2br(
                        h(
                            $settings[
                                'admission_text'
                            ]
                        )
                    );
                    ?>

                </p>


                <a
                    href="<?php
                    echo h(
                        $settings[
                            'admission_button_link'
                        ]
                    );
                    ?>"
                    class="preview-button"
                >

                    <i
                        class="fa-solid fa-arrow-right"
                    ></i>

                    <?php
                    echo h(
                        $settings[
                            'admission_button_text'
                        ]
                    );
                    ?>

                </a>


            </div>

        </div>


    </form>


</div>


</body>

</html>