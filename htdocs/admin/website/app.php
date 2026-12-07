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
   ENSURE SETTING EXISTS
========================================================= */

$check = $conn->prepare("
    SELECT id
    FROM website_settings
    WHERE setting_key = ?
    LIMIT 1
");

$check->execute([
    'app_download_link'
]);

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
        'app_download_link',
        ''
    ]);
}


/* =========================================================
   SAVE LINK
========================================================= */

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $downloadLink =
        trim(
            $_POST['app_download_link'] ?? ''
        );


    if ($downloadLink === '') {

        $error =
            'GitHub APK Download Link डालें।';

    } elseif (
        !filter_var(
            $downloadLink,
            FILTER_VALIDATE_URL
        )
    ) {

        $error =
            'Please enter a valid GitHub download URL.';

    } else {

        $stmt = $conn->prepare("
            UPDATE website_settings

            SET setting_value = ?

            WHERE setting_key = ?
        ");

        $stmt->execute([
            $downloadLink,
            'app_download_link'
        ]);

        $success =
            'App download link successfully saved.';
    }
}


/* =========================================================
   LOAD CURRENT LINK
========================================================= */

$stmt = $conn->prepare("
    SELECT setting_value
    FROM website_settings
    WHERE setting_key = ?
    LIMIT 1
");

$stmt->execute([
    'app_download_link'
]);

$appDownloadLink =
    (string)($stmt->fetchColumn() ?? '');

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
    App Download | PJMC
</title>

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
        780px,
        100%
    );

    margin:auto;

    padding:
        25px
        15px
        55px;
}

.hero{

    padding:28px;

    border-radius:25px;

    color:#fff;

    background:
        radial-gradient(
            circle at 90% 10%,
            rgba(168,85,247,.25),
            transparent 30%
        ),

        linear-gradient(
            135deg,
            #312e81,
            #7c3aed
        );

    box-shadow:
        0 22px 55px
        rgba(124,58,237,.18);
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

    color:#ede9fe;

    font-size:12px;
}

.back{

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

.card{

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

.label{

    display:block;

    margin-bottom:7px;

    font-size:12px;

    font-weight:800;
}

input{

    width:100%;

    min-height:46px;

    padding:
        12px 13px;

    border:
        1px solid
        #dbe3ef;

    border-radius:12px;

    outline:none;

    font:inherit;

    font-size:12px;
}

input:focus{

    border-color:#7c3aed;

    box-shadow:
        0 0 0 4px
        rgba(124,58,237,.07);
}

.help{

    margin-top:7px;

    color:#64748b;

    font-size:10px;

    line-height:1.6;
}

.save{

    width:100%;

    min-height:46px;

    margin-top:18px;

    border:0;

    border-radius:13px;

    color:#fff;

    background:
        linear-gradient(
            135deg,
            #7c3aed,
            #4f46e5
        );

    font-family:inherit;

    font-size:12px;

    font-weight:800;

    cursor:pointer;

    box-shadow:
        0 10px 24px
        rgba(124,58,237,.18);
}

.alert{

    margin-top:20px;

    padding:
        12px 14px;

    border-radius:12px;

    font-size:11px;

    font-weight:700;
}

.success{

    color:#166534;

    background:#f0fdf4;

    border:
        1px solid
        #bbf7d0;
}

.error{

    color:#991b1b;

    background:#fef2f2;

    border:
        1px solid
        #fecaca;
}

.preview{

    margin-top:22px;

    padding:18px;

    border-radius:17px;

    background:
        linear-gradient(
            135deg,
            #f5f3ff,
            #fff
        );

    border:
        1px solid
        #ddd6fe;
}

.preview-title{

    margin:0 0 11px;

    font-size:15px;

    font-weight:800;
}

.preview-button{

    display:inline-flex;

    align-items:center;

    justify-content:center;

    gap:8px;

    padding:
        11px 16px;

    border-radius:12px;

    color:#fff;

    background:
        linear-gradient(
            135deg,
            #7c3aed,
            #4f46e5
        );

    text-decoration:none;

    font-size:11px;

    font-weight:800;
}

.current-link{

    margin-top:12px;

    padding:10px;

    border-radius:10px;

    background:#fff;

    color:#64748b;

    font-size:10px;

    word-break:break-all;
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

    .card{
        padding:18px;
        border-radius:18px;
    }

}

</style>

</head>

<body>

<div class="page">


    <div class="hero">

        <h1>

            <i class="fa-brands fa-android"></i>

            Download PJMC Student App

        </h1>

        <p>

            Homepage के App Download button के लिए
            सिर्फ GitHub APK download link यहाँ से manage करें।

        </p>

        <a
            href="index.php"
            class="back"
        >

            <i class="fa-solid fa-arrow-left"></i>

            Website Manager

        </a>

    </div>


    <?php if ($success !== ''): ?>

        <div class="alert success">

            <i class="fa-solid fa-circle-check"></i>

            <?php
            echo h($success);
            ?>

        </div>

    <?php endif; ?>


    <?php if ($error !== ''): ?>

        <div class="alert error">

            <i class="fa-solid fa-circle-exclamation"></i>

            <?php
            echo h($error);
            ?>

        </div>

    <?php endif; ?>


    <div class="card">

        <form method="post">

            <label
                for="app_download_link"
                class="label"
            >

                GitHub APK Download Link

            </label>


            <input
                type="url"
                id="app_download_link"
                name="app_download_link"
                value="<?php
                echo h(
                    $appDownloadLink
                );
                ?>"
                placeholder="https://github.com/username/repo/releases/download/.../app-release.apk"
                required
            >


            <div class="help">

                यहाँ GitHub का ऐसा link डालें जो सीधे APK file
                download कराए। Repository homepage का सामान्य link
                नहीं, बेहतर है GitHub Release का APK asset link दें।

            </div>


            <button
                type="submit"
                class="save"
            >

                <i
                    class="fa-solid fa-floppy-disk"
                ></i>

                Save Download Link

            </button>

        </form>


        <?php if ($appDownloadLink !== ''): ?>

            <div class="preview">

                <h3 class="preview-title">

                    Current Download Link

                </h3>


                <a
                    href="<?php
                    echo h($appDownloadLink);
                    ?>"
                    target="_blank"
                    rel="noopener"
                    class="preview-button"
                >

                    <i class="fa-solid fa-download"></i>

                    Test Download Link

                </a>


                <div class="current-link">

                    <?php
                    echo h($appDownloadLink);
                    ?>

                </div>

            </div>

        <?php endif; ?>


    </div>

</div>

</body>

</html>