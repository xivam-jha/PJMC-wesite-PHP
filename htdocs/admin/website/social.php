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

    'social_whatsapp' =>
        '9117921793',

    'social_facebook' =>
        '',

    'social_instagram' =>
        '',

    'social_youtube' =>
        '',

    'social_telegram' =>
        ''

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

    $whatsapp =
        trim(
            $_POST['social_whatsapp'] ?? ''
        );

    $facebook =
        trim(
            $_POST['social_facebook'] ?? ''
        );

    $instagram =
        trim(
            $_POST['social_instagram'] ?? ''
        );

    $youtube =
        trim(
            $_POST['social_youtube'] ?? ''
        );

    $telegram =
        trim(
            $_POST['social_telegram'] ?? ''
        );


    /* =====================================================
       VALIDATION
    ===================================================== */

    if ($whatsapp === '') {

        $error =
            "WhatsApp number is required.";

    }


    if (
        $error === '' &&
        $facebook !== '' &&
        !filter_var(
            $facebook,
            FILTER_VALIDATE_URL
        )
    ) {

        $error =
            "Facebook link is not valid.";

    }


    if (
        $error === '' &&
        $instagram !== '' &&
        !filter_var(
            $instagram,
            FILTER_VALIDATE_URL
        )
    ) {

        $error =
            "Instagram link is not valid.";

    }


    if (
        $error === '' &&
        $youtube !== '' &&
        !filter_var(
            $youtube,
            FILTER_VALIDATE_URL
        )
    ) {

        $error =
            "YouTube link is not valid.";

    }


    if (
        $error === '' &&
        $telegram !== '' &&
        !filter_var(
            $telegram,
            FILTER_VALIDATE_URL
        )
    ) {

        $error =
            "Telegram link is not valid.";

    }


    /* =====================================================
       SAVE SETTINGS
    ===================================================== */

    if ($error === '') {

        $settings = [

            'social_whatsapp' =>
                $whatsapp,

            'social_facebook' =>
                $facebook,

            'social_instagram' =>
                $instagram,

            'social_youtube' =>
                $youtube,

            'social_telegram' =>
                $telegram

        ];


        foreach (
            $settings
            as $key => $value
        ) {

            $stmt = $conn->prepare("
                UPDATE website_settings

                SET setting_value = ?

                WHERE setting_key = ?
            ");

            $stmt->execute([
                $value,
                $key
            ]);
        }


        $success =
            "Social media settings successfully updated.";
    }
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

while (
    $row =
    $stmt->fetch(PDO::FETCH_ASSOC)
) {

    $settings[
        $row['setting_key']
    ] =
        $row['setting_value'];
}


/* =========================================================
   WHATSAPP LINK
========================================================= */

$whatsappDigits =
    preg_replace(
        '/\D+/',
        '',
        $settings['social_whatsapp']
    );

$whatsappLink =
    $whatsappDigits !== ''
        ? 'https://wa.me/' . $whatsappDigits
        : '#';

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
    Social Media Manager | PJMC
</title>


<link
    rel="preconnect"
    href="https://fonts.googleapis.com"
>

<link
    rel="preconnect"
    href="https://fonts.googleapis.com"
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
            rgba(34,197,94,.18),
            transparent 30%
        ),

        linear-gradient(
            135deg,
            #14532d,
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
   FORM CARD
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
        rgba(15,23,42,.055);

}


.section-title{

    margin:
        0
        0
        18px;

    font-size:18px;

    font-weight:800;

}


/* =========================================================
   SOCIAL FIELD
========================================================= */

.social-field{

    display:grid;

    grid-template-columns:
        50px
        minmax(0,1fr);

    align-items:center;

    gap:12px;

    margin-bottom:15px;

}


.social-icon{

    width:50px;

    height:50px;

    display:flex;

    align-items:center;

    justify-content:center;

    border-radius:15px;

    color:#fff;

    font-size:20px;

}


.social-icon.whatsapp{
    background:#16a34a;
}

.social-icon.facebook{
    background:#1877f2;
}

.social-icon.instagram{
    background:
        linear-gradient(
            135deg,
            #833ab4,
            #fd1d1d,
            #fcb045
        );
}

.social-icon.youtube{
    background:#dc2626;
}

.social-icon.telegram{
    background:#229ed9;
}


.field-label{

    display:block;

    margin-bottom:6px;

    font-size:11px;

    font-weight:800;

}


input{

    width:100%;

    min-height:44px;

    padding:
        10px
        12px;

    border:
        1px solid
        #dbe3ef;

    border-radius:11px;

    outline:none;

    font:inherit;

    font-size:12px;

    color:#172033;

}


input:focus{

    border-color:#16a34a;

    box-shadow:
        0 0 0 4px
        rgba(22,163,74,.07);

}


/* =========================================================
   SAVE
========================================================= */

.save-btn{

    width:100%;

    min-height:46px;

    border:0;

    border-radius:13px;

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
        0 10px 24px
        rgba(22,163,74,.18);

}


/* =========================================================
   PREVIEW
========================================================= */

.preview{

    margin-top:25px;

    padding:20px;

    border:
        1px solid
        #e5eaf2;

    border-radius:18px;

    background:#f8fafc;

}


.preview-title{

    margin:
        0 0
        13px;

    font-size:15px;

    font-weight:800;

}


.preview-icons{

    display:flex;

    flex-wrap:wrap;

    gap:10px;

}


.preview-link{

    width:45px;

    height:45px;

    display:flex;

    align-items:center;

    justify-content:center;

    border-radius:13px;

    color:#fff;

    text-decoration:none;

    font-size:18px;

}


.preview-link.whatsapp{
    background:#16a34a;
}

.preview-link.facebook{
    background:#1877f2;
}

.preview-link.instagram{
    background:
        linear-gradient(
            135deg,
            #833ab4,
            #fd1d1d,
            #fcb045
        );
}

.preview-link.youtube{
    background:#dc2626;
}

.preview-link.telegram{
    background:#229ed9;
}


.preview-note{

    margin-top:10px;

    color:#64748b;

    font-size:10px;

    line-height:1.6;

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


    .social-field{

        grid-template-columns:
            43px
            minmax(0,1fr);

        gap:9px;

    }


    .social-icon{

        width:43px;

        height:43px;

        border-radius:12px;

        font-size:17px;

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
                class="fa-solid fa-share-nodes"
            ></i>

            Social Media Manager

        </h1>


        <p>

            WhatsApp और सभी social media links
            यहाँ से manage करें।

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

            Social Links

        </h2>


        <!-- WHATSAPP -->

        <div class="social-field">

            <span
                class="
                    social-icon
                    whatsapp
                "
            >

                <i
                    class="fab fa-whatsapp"
                ></i>

            </span>


            <div>

                <label
                    class="field-label"
                    for="social_whatsapp"
                >

                    WhatsApp Number

                </label>


                <input
                    type="tel"
                    id="social_whatsapp"
                    name="social_whatsapp"
                    maxlength="30"
                    value="<?php
                    echo h(
                        $settings[
                            'social_whatsapp'
                        ]
                    );
                    ?>"
                    placeholder="9117921793"
                    required
                >

            </div>

        </div>


        <!-- FACEBOOK -->

        <div class="social-field">

            <span
                class="
                    social-icon
                    facebook
                "
            >

                <i
                    class="fab fa-facebook-f"
                ></i>

            </span>


            <div>

                <label
                    class="field-label"
                    for="social_facebook"
                >

                    Facebook URL

                </label>


                <input
                    type="url"
                    id="social_facebook"
                    name="social_facebook"
                    maxlength="500"
                    value="<?php
                    echo h(
                        $settings[
                            'social_facebook'
                        ]
                    );
                    ?>"
                    placeholder="https://facebook.com/..."
                >

            </div>

        </div>


        <!-- INSTAGRAM -->

        <div class="social-field">

            <span
                class="
                    social-icon
                    instagram
                "
            >

                <i
                    class="fab fa-instagram"
                ></i>

            </span>


            <div>

                <label
                    class="field-label"
                    for="social_instagram"
                >

                    Instagram URL

                </label>


                <input
                    type="url"
                    id="social_instagram"
                    name="social_instagram"
                    maxlength="500"
                    value="<?php
                    echo h(
                        $settings[
                            'social_instagram'
                        ]
                    );
                    ?>"
                    placeholder="https://instagram.com/..."
                >

            </div>

        </div>


        <!-- YOUTUBE -->

        <div class="social-field">

            <span
                class="
                    social-icon
                    youtube
                "
            >

                <i
                    class="fab fa-youtube"
                ></i>

            </span>


            <div>

                <label
                    class="field-label"
                    for="social_youtube"
                >

                    YouTube URL

                </label>


                <input
                    type="url"
                    id="social_youtube"
                    name="social_youtube"
                    maxlength="500"
                    value="<?php
                    echo h(
                        $settings[
                            'social_youtube'
                        ]
                    );
                    ?>"
                    placeholder="https://youtube.com/..."
                >

            </div>

        </div>


        <!-- TELEGRAM -->

        <div class="social-field">

            <span
                class="
                    social-icon
                    telegram
                "
            >

                <i
                    class="fab fa-telegram"
                ></i>

            </span>


            <div>

                <label
                    class="field-label"
                    for="social_telegram"
                >

                    Telegram URL

                </label>


                <input
                    type="url"
                    id="social_telegram"
                    name="social_telegram"
                    maxlength="500"
                    value="<?php
                    echo h(
                        $settings[
                            'social_telegram'
                        ]
                    );
                    ?>"
                    placeholder="https://t.me/..."
                >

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

            Save Social Settings

        </button>


        <!-- =================================================
             PREVIEW
        ================================================= -->

        <div class="preview">

            <h3 class="preview-title">

                Social Preview

            </h3>


            <div class="preview-icons">


                <?php if (
                    $whatsappDigits !== ''
                ): ?>

                    <a
                        href="<?php
                        echo h(
                            $whatsappLink
                        );
                        ?>"
                        class="
                            preview-link
                            whatsapp
                        "
                        target="_blank"
                        rel="noopener"
                        aria-label="WhatsApp"
                    >

                        <i
                            class="fab fa-whatsapp"
                        ></i>

                    </a>

                <?php endif; ?>


                <?php if (
                    trim(
                        $settings[
                            'social_facebook'
                        ]
                    ) !== ''
                ): ?>

                    <a
                        href="<?php
                        echo h(
                            $settings[
                                'social_facebook'
                            ]
                        );
                        ?>"
                        class="
                            preview-link
                            facebook
                        "
                        target="_blank"
                        rel="noopener"
                        aria-label="Facebook"
                    >

                        <i
                            class="fab fa-facebook-f"
                        ></i>

                    </a>

                <?php endif; ?>


                <?php if (
                    trim(
                        $settings[
                            'social_instagram'
                        ]
                    ) !== ''
                ): ?>

                    <a
                        href="<?php
                        echo h(
                            $settings[
                                'social_instagram'
                            ]
                        );
                        ?>"
                        class="
                            preview-link
                            instagram
                        "
                        target="_blank"
                        rel="noopener"
                        aria-label="Instagram"
                    >

                        <i
                            class="fab fa-instagram"
                        ></i>

                    </a>

                <?php endif; ?>


                <?php if (
                    trim(
                        $settings[
                            'social_youtube'
                        ]
                    ) !== ''
                ): ?>

                    <a
                        href="<?php
                        echo h(
                            $settings[
                                'social_youtube'
                            ]
                        );
                        ?>"
                        class="
                            preview-link
                            youtube
                        "
                        target="_blank"
                        rel="noopener"
                        aria-label="YouTube"
                    >

                        <i
                            class="fab fa-youtube"
                        ></i>

                    </a>

                <?php endif; ?>


                <?php if (
                    trim(
                        $settings[
                            'social_telegram'
                        ]
                    ) !== ''
                ): ?>

                    <a
                        href="<?php
                        echo h(
                            $settings[
                                'social_telegram'
                            ]
                        );
                        ?>"
                        class="
                            preview-link
                            telegram
                        "
                        target="_blank"
                        rel="noopener"
                        aria-label="Telegram"
                    >

                        <i
                            class="fab fa-telegram"
                        ></i>

                    </a>

                <?php endif; ?>


            </div>


            <div class="preview-note">

                जिन social links को खाली छोड़ोगे,
                उनका icon preview में नहीं दिखेगा।

            </div>

        </div>


    </form>


</div>


</body>

</html>