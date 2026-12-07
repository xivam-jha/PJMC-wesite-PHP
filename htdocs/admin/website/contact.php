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

    'contact_phone' =>
        '9117921793',

    'contact_whatsapp' =>
        '9117921793',

    'contact_email' =>
        'info@pawanjhamaths.in',

    'contact_address' =>
        'Sukhpur, Supaul, Bihar',

    'contact_timing' =>
        'Monday - Sunday • 06:00 AM - 08:00 PM',

    'contact_map_link' =>
        'https://share.google/zDvbQomdxGMLQTFko'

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

    $phone =
        trim(
            $_POST['contact_phone'] ?? ''
        );

    $whatsapp =
        trim(
            $_POST['contact_whatsapp'] ?? ''
        );

    $email =
        trim(
            $_POST['contact_email'] ?? ''
        );

    $address =
        trim(
            $_POST['contact_address'] ?? ''
        );

    $timing =
        trim(
            $_POST['contact_timing'] ?? ''
        );

    $mapLink =
        trim(
            $_POST['contact_map_link'] ?? ''
        );


    /* =====================================================
       VALIDATION
    ===================================================== */

    if ($phone === '') {

        $error =
            "Phone number is required.";

    } elseif ($whatsapp === '') {

        $error =
            "WhatsApp number is required.";

    } elseif (
        $email !== '' &&
        !filter_var(
            $email,
            FILTER_VALIDATE_EMAIL
        )
    ) {

        $error =
            "Please enter a valid email address.";

    } elseif ($address === '') {

        $error =
            "Address is required.";

    } elseif ($timing === '') {

        $error =
            "Class timing is required.";

    } elseif ($mapLink === '') {

        $error =
            "Google Maps link is required.";

    }


    /* =====================================================
       SAVE SETTINGS
    ===================================================== */

    if ($error === '') {

        $settings = [

            'contact_phone' =>
                $phone,

            'contact_whatsapp' =>
                $whatsapp,

            'contact_email' =>
                $email,

            'contact_address' =>
                $address,

            'contact_timing' =>
                $timing,

            'contact_map_link' =>
                $mapLink

        ];


        foreach ($settings as $key => $value) {

            $stmt = $conn->prepare("
                UPDATE website_settings

                SET
                    setting_value = ?

                WHERE setting_key = ?
            ");

            $stmt->execute([
                $value,
                $key
            ]);
        }


        $success =
            "Contact settings successfully updated.";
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
    Contact Manager | PJMC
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
   HEADER
========================================================= */

.hero{

    padding:28px;

    border-radius:25px;

    color:#fff;

    background:

        radial-gradient(
            circle at 90% 10%,
            rgba(34,211,238,.18),
            transparent 30%
        ),

        linear-gradient(
            135deg,
            #164e63,
            #0891b2
        );

    box-shadow:
        0 22px 55px
        rgba(8,145,178,.18);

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

    color:#cffafe;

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
   ALERT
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
   FORM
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
        17px;

    font-size:18px;

    font-weight:800;

}

.field{

    margin-bottom:17px;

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

    color:#172033;

    background:#fff;

}

input:focus,
textarea:focus{

    border-color:#0891b2;

    box-shadow:
        0 0 0 4px
        rgba(8,145,178,.08);

}

textarea{

    min-height:110px;

    resize:vertical;

    line-height:1.6;

}


/* =========================================================
   QUICK LINKS
========================================================= */

.quick-grid{

    display:grid;

    grid-template-columns:
        repeat(
            2,
            minmax(0,1fr)
        );

    gap:12px;

    margin-bottom:20px;

}

.quick-card{

    display:flex;

    align-items:center;

    gap:11px;

    padding:
        13px;

    border:
        1px solid
        #e5eaf2;

    border-radius:14px;

    background:#f8fafc;

}

.quick-icon{

    width:39px;

    height:39px;

    display:flex;

    align-items:center;

    justify-content:center;

    flex:0 0 39px;

    border-radius:11px;

    color:#0891b2;

    background:#ecfeff;

}

.quick-card strong{

    display:block;

    font-size:11px;

}

.quick-card small{

    display:block;

    margin-top:2px;

    color:#64748b;

    font-size:9px;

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
            #0891b2,
            #0e7490
        );

    font-family:inherit;

    font-size:12px;

    font-weight:800;

    cursor:pointer;

    box-shadow:
        0 10px 24px
        rgba(8,145,178,.18);

}

.save-btn:hover{

    transform:
        translateY(-1px);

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

    .quick-grid{

        grid-template-columns:1fr;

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
                class="fa-solid fa-address-card"
            ></i>

            Contact Manager

        </h1>


        <p>

            Phone, WhatsApp, email, address, timing और
            Google Maps को यहाँ से manage करें।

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

            Contact Information

        </h2>


        <!-- PHONE -->

        <div class="field">

            <label>
                Phone Number
            </label>

            <input
                type="tel"
                name="contact_phone"
                maxlength="30"
                value="<?php
                echo h(
                    $settings[
                        'contact_phone'
                    ]
                );
                ?>"
                placeholder="9117921793"
                required
            >

        </div>


        <!-- WHATSAPP -->

        <div class="field">

            <label>
                WhatsApp Number
            </label>

            <input
                type="tel"
                name="contact_whatsapp"
                maxlength="30"
                value="<?php
                echo h(
                    $settings[
                        'contact_whatsapp'
                    ]
                );
                ?>"
                placeholder="9117921793"
                required
            >

        </div>


        <!-- EMAIL -->

        <div class="field">

            <label>
                Email Address
            </label>

            <input
                type="email"
                name="contact_email"
                maxlength="200"
                value="<?php
                echo h(
                    $settings[
                        'contact_email'
                    ]
                );
                ?>"
                placeholder="info@example.com"
            >

        </div>


        <!-- ADDRESS -->

        <div class="field">

            <label>
                Address
            </label>

            <textarea
                name="contact_address"
                maxlength="500"
                required
            ><?php
            echo h(
                $settings[
                    'contact_address'
                ]
            );
            ?></textarea>

        </div>


        <!-- TIMING -->

        <div class="field">

            <label>
                Class Timing
            </label>

            <input
                type="text"
                name="contact_timing"
                maxlength="200"
                value="<?php
                echo h(
                    $settings[
                        'contact_timing'
                    ]
                );
                ?>"
                placeholder="Monday - Sunday • 06:00 AM - 08:00 PM"
                required
            >

        </div>


        <!-- MAP -->

        <div class="field">

            <label>
                Google Maps Location Link
            </label>

            <input
                type="url"
                name="contact_map_link"
                maxlength="1000"
                value="<?php
                echo h(
                    $settings[
                        'contact_map_link'
                    ]
                );
                ?>"
                placeholder="https://share.google/..."
                required
            >

        </div>


        <!-- QUICK PREVIEW -->

        <h2
            class="section-title"
            style="margin-top:25px;"
        >

            Quick Links

        </h2>


        <div class="quick-grid">


            <a
                href="tel:+91<?php
                echo rawurlencode(
                    preg_replace(
                        '/\D+/',
                        '',
                        $settings['contact_phone']
                    )
                );
                ?>"
                class="quick-card"
            >

                <span class="quick-icon">

                    <i
                        class="fa-solid fa-phone"
                    ></i>

                </span>

                <span>

                    <strong>
                        Call
                    </strong>

                    <small>
                        Current phone number
                    </small>

                </span>

            </a>


            <a
                href="https://wa.me/<?php
                echo preg_replace(
                    '/\D+/',
                    '',
                    $settings['contact_whatsapp']
                );
                ?>"
                target="_blank"
                rel="noopener"
                class="quick-card"
            >

                <span class="quick-icon">

                    <i
                        class="fab fa-whatsapp"
                    ></i>

                </span>

                <span>

                    <strong>
                        WhatsApp
                    </strong>

                    <small>
                        Current WhatsApp
                    </small>

                </span>

            </a>


            <a
                href="<?php
                echo h(
                    $settings[
                        'contact_map_link'
                    ]
                );
                ?>"
                target="_blank"
                rel="noopener"
                class="quick-card"
            >

                <span class="quick-icon">

                    <i
                        class="fa-solid fa-location-dot"
                    ></i>

                </span>

                <span>

                    <strong>
                        Google Maps
                    </strong>

                    <small>
                        Open location
                    </small>

                </span>

            </a>


            <a
                href="mailto:<?php
                echo h(
                    $settings[
                        'contact_email'
                    ]
                );
                ?>"
                class="quick-card"
            >

                <span class="quick-icon">

                    <i
                        class="fa-solid fa-envelope"
                    ></i>

                </span>

                <span>

                    <strong>
                        Email
                    </strong>

                    <small>
                        Send email
                    </small>

                </span>

            </a>


        </div>


        <!-- SAVE -->

        <button
            type="submit"
            class="save-btn"
        >

            <i
                class="fa-solid fa-floppy-disk"
            ></i>

            Save Contact Settings

        </button>


    </form>


</div>


</body>

</html>