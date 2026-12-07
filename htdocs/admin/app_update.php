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
    header("Location:login.php");
    exit;
}


/* =========================================================
   DATABASE
   ========================================================= */

require_once("../config.php");


/* =========================================================
   UPLOAD DIRECTORY
   ========================================================= */

$uploadDir = "../uploads/app_updates/";

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}


/* =========================================================
   MESSAGE
   ========================================================= */

$message = "";
$messageType = "";


/* =========================================================
   UPLOAD UPDATE
   ========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $version = trim($_POST['version_name'] ?? '');
    $title = trim($_POST['update_title'] ?? '');
    $updateMessage = trim($_POST['update_message'] ?? '');

    $mandatory = isset($_POST['mandatory'])
        ? (int)$_POST['mandatory']
        : 0;


    /* =====================================================
       VALIDATION
       ===================================================== */

    if ($version === '') {

        $message = "Version number डालना जरूरी है।";
        $messageType = "error";

    } elseif (
        !isset($_FILES['apk_file'])
    ) {

        $message = "APK file select करें।";
        $messageType = "error";

    } elseif (
        $_FILES['apk_file']['error'] !== UPLOAD_ERR_OK
    ) {

        $uploadError =
            (int)$_FILES['apk_file']['error'];

        switch ($uploadError) {

            case UPLOAD_ERR_INI_SIZE:
                $message =
                    "APK file server की upload limit से बड़ी है।";
                break;

            case UPLOAD_ERR_FORM_SIZE:
                $message =
                    "APK file allowed size से बड़ी है।";
                break;

            case UPLOAD_ERR_PARTIAL:
                $message =
                    "APK upload अधूरा हुआ। दोबारा try करें।";
                break;

            case UPLOAD_ERR_NO_FILE:
                $message =
                    "APK file select करें।";
                break;

            case UPLOAD_ERR_NO_TMP_DIR:
                $message =
                    "Server temporary folder की समस्या है।";
                break;

            case UPLOAD_ERR_CANT_WRITE:
                $message =
                    "Server APK file save नहीं कर पा रहा है।";
                break;

            case UPLOAD_ERR_EXTENSION:
                $message =
                    "Server extension ने APK upload रोक दिया।";
                break;

            default:
                $message =
                    "APK upload failed. Error Code: " .
                    $uploadError;
                break;
        }

        $messageType = "error";

    } else {

        $apk = $_FILES['apk_file'];

        $originalName = $apk['name'];
        $tmpName = $apk['tmp_name'];
        $fileSize = (int)$apk['size'];

        $maxAdminSizeMb = 100;
        $maxAdminSizeBytes =
            $maxAdminSizeMb * 1024 * 1024;

        $extension = strtolower(
            pathinfo(
                $originalName,
                PATHINFO_EXTENSION
            )
        );


        /* =================================================
           APK VALIDATION
           ================================================= */

        if ($extension !== 'apk') {

            $message = "सिर्फ APK file upload कर सकते हैं।";
            $messageType = "error";

        } elseif ($fileSize <= 0) {

            $message = "APK file सही नहीं है।";
            $messageType = "error";

        } elseif ($fileSize > $maxAdminSizeBytes) {

            $message =
                "APK file बहुत बड़ी है। अधिकतम " .
                $maxAdminSizeMb .
                " MB रखें।";

            $messageType = "error";

        } else {


            /* =============================================
               SAFE FILE NAME
               ============================================= */

            $safeVersion = preg_replace(
                '/[^a-zA-Z0-9._-]/',
                '_',
                $version
            );


            $fileName =
                'pjmc-student-' .
                $safeVersion .
                '-' .
                time() .
                '.apk';


            $destination =
                $uploadDir .
                $fileName;


            /* =============================================
               MOVE APK
               ============================================= */

            if (
                move_uploaded_file(
                    $tmpName,
                    $destination
                )
            ) {


                /* =========================================
                   APK URL
                   ========================================= */

                $protocol =
                    (
                        isset($_SERVER['HTTPS']) &&
                        $_SERVER['HTTPS'] !== 'off'
                    )
                    ? 'https'
                    : 'http';


                $host =
                    $_SERVER['HTTP_HOST'];


                $apkUrl =
                    $protocol .
                    '://' .
                    $host .
                    '/uploads/app_updates/' .
                    rawurlencode($fileName);


                /* =========================================
                   OLD UPDATE DEACTIVATE
                   ========================================= */

                $deactivate = $conn->prepare(
                    "UPDATE app_updates
                     SET is_active = 0
                     WHERE is_active = 1"
                );

                $deactivate->execute();


                /* =========================================
                   NEW UPDATE
                   ========================================= */

                $insert = $conn->prepare(
                    "INSERT INTO app_updates
                    (
                        version_name,
                        apk_file,
                        update_title,
                        update_message,
                        mandatory,
                        is_active
                    )
                    VALUES
                    (
                        :version_name,
                        :apk_file,
                        :update_title,
                        :update_message,
                        :mandatory,
                        1
                    )"
                );


                $insert->execute([

                    ':version_name' =>
                        $version,

                    ':apk_file' =>
                        $apkUrl,

                    ':update_title' =>
                        $title,

                    ':update_message' =>
                        $updateMessage,

                    ':mandatory' =>
                        $mandatory

                ]);


                $uploadedMb =
                    number_format(
                        $fileSize / 1048576,
                        2
                    );

                $message =
                    "App Update successfully upload हो गया। " .
                    "APK size: " .
                    $uploadedMb .
                    " MB";

                $messageType =
                    "success";

            } else {

                $message =
                    "APK upload नहीं हो पाया।";

                $messageType =
                    "error";
            }
        }
    }
}


/* =========================================================
   CURRENT ACTIVE UPDATE
   ========================================================= */

$currentUpdate = null;

try {

    $stmt = $conn->query(
        "SELECT *
         FROM app_updates
         WHERE is_active = 1
         ORDER BY id DESC
         LIMIT 1"
    );

    $currentUpdate = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $currentUpdate = null;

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

<meta
    name="theme-color"
    content="#111827"
>

<title>
    App Update - <?= htmlspecialchars(SITE_NAME) ?>
</title>


<!-- Bootstrap -->

<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>


<!-- Font Awesome -->

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>


<style>

body {

    background:#0f1020;

    color:#ffffff;

}


.main-content {

    min-height:100vh;

    padding:25px;

}


.update-wrapper {

    max-width:1000px;

    margin:auto;

}


.update-header {

    background:#1b1c2d;

    border:1px solid #303149;

    border-radius:20px;

    padding:22px;

    margin-bottom:20px;

}


.update-header h2 {

    margin:0;

    font-size:24px;

    font-weight:800;

}


.update-header p {

    margin:6px 0 0;

    color:#9ea1b2;

    font-size:13px;

}


.update-card {

    background:#1b1c2d;

    border:1px solid #303149;

    border-radius:20px;

    padding:25px;

    margin-bottom:20px;

}


.update-card h3 {

    font-size:19px;

    font-weight:800;

    margin-bottom:20px;

}


.form-label {

    color:#ffffff;

    font-weight:700;

    font-size:13px;

}


.form-control {

    background:#111222 !important;

    border:1px solid #3b3d55 !important;

    color:#ffffff !important;

    border-radius:11px;

    padding:13px;

}


.form-control:focus {

    box-shadow:none !important;

    border-color:#6877ff !important;

}


.form-control::file-selector-button {

    background:#5d6cff;

    color:#ffffff;

    border:0;

    padding:8px 12px;

    border-radius:8px;

}


textarea.form-control {

    min-height:130px;

}


.type-box {

    display:grid;

    grid-template-columns:
        repeat(2,1fr);

    gap:15px;

}


.type-option {

    background:#141526;

    border:1px solid #35374f;

    border-radius:14px;

    padding:18px;

}


.type-option input {

    margin-right:8px;

}


.type-option strong {

    font-size:14px;

}


.type-option small {

    display:block;

    color:#9699aa;

    margin-top:8px;

    line-height:1.5;

}


.upload-btn {

    width:100%;

    background:#5d6cff;

    border:0;

    color:#ffffff;

    padding:15px;

    border-radius:12px;

    font-weight:800;

    font-size:14px;

}


.upload-btn:hover {

    background:#7180ff;

}


.alert {

    border-radius:12px;

    border:0;

}


.current-box {

    background:#141526;

    border:1px solid #303149;

    border-radius:14px;

    padding:20px;

}


.info-row {

    margin-bottom:10px;

    color:#b4b6c4;

}


.info-row strong {

    color:#ffffff;

}


.badge-normal {

    background:#173d65;

    color:#82c4ff;

    padding:6px 12px;

    border-radius:20px;

}


.badge-mandatory {

    background:#542020;

    color:#ff9c9c;

    padding:6px 12px;

    border-radius:20px;

}


.apk-link {

    color:#8fa1ff;

    word-break:break-all;

}


@media(max-width:768px) {

    .main-content {

        padding:15px;

        padding-top:75px;

    }


    .type-box {

        grid-template-columns:1fr;

    }

}

</style>

</head>


<body>


<?php include("includes/sidebar.php"); ?>


<div class="main-content">


<?php include("includes/topbar.php"); ?>


<div class="update-wrapper">


<!-- =====================================================
     HEADER
     ===================================================== -->

<div class="update-header">

    <h2>

        <i class="fa-solid fa-mobile-screen-button"></i>

        App Update

    </h2>

    <p>

        PJMC Student App का नया version manage करें।

    </p>

</div>


<!-- =====================================================
     MESSAGE
     ===================================================== -->

<?php if ($message !== ""): ?>

<div class="alert
    <?= $messageType === 'success'
        ? 'alert-success'
        : 'alert-danger'
    ?>">

    <?= htmlspecialchars($message) ?>

</div>

<?php endif; ?>


<!-- =====================================================
     UPLOAD
     ===================================================== -->

<div class="update-card">


<h3>

    <i class="fa-solid fa-cloud-arrow-up"></i>

    Upload New App Update

</h3>


<form
    method="POST"
    enctype="multipart/form-data"
>


<!-- VERSION -->

<div class="mb-3">

<label class="form-label">

    Version Number

</label>

<input
    type="text"
    name="version_name"
    class="form-control"
    placeholder="Example: 1.0.6"
    required
>

</div>


<!-- APK -->

<div class="mb-3">

<label class="form-label">

    APK File

</label>

<input
    type="file"
    name="apk_file"
    class="form-control"
    accept=".apk"
    required
>

</div>


<!-- TITLE -->

<div class="mb-3">

<label class="form-label">

    Update Title

</label>

<input
    type="text"
    name="update_title"
    class="form-control"
    placeholder="New Version Available"
>

</div>


<!-- MESSAGE -->

<div class="mb-3">

<label class="form-label">

    What's New

</label>

<textarea
    name="update_message"
    class="form-control"
    placeholder="• New features&#10;• Bug fixes&#10;• Performance improvements"
></textarea>

</div>


<!-- TYPE -->

<div class="mb-4">

<label class="form-label">

    Update Type

</label>


<div class="type-box">


<label class="type-option">

<input
    type="radio"
    name="mandatory"
    value="0"
    checked
>

<strong>

    Normal Update

</strong>

<small>

    Student Later दबा सकता है।
    लेकिन update किए बिना popup फिर आता रहेगा।

</small>

</label>


<label class="type-option">

<input
    type="radio"
    name="mandatory"
    value="1"
>

<strong>

    Mandatory Update

</strong>

<small>

    Student को नया version install करना जरूरी होगा।
    Later option नहीं मिलेगा।

</small>

</label>


</div>

</div>


<!-- BUTTON -->

<button
    type="submit"
    class="upload-btn"
>

<i class="fa-solid fa-upload"></i>

&nbsp;

UPLOAD UPDATE

</button>


</form>

</div>


<!-- =====================================================
     CURRENT UPDATE
     ===================================================== -->

<div class="update-card">


<h3>

    <i class="fa-solid fa-circle-check"></i>

    Current Active Update

</h3>


<?php if ($currentUpdate): ?>


<div class="current-box">


<div class="info-row">

<strong>
Version:
</strong>

<?= htmlspecialchars(
    $currentUpdate['version_name'] ?? '-'
) ?>

</div>


<div class="info-row">

<strong>
Title:
</strong>

<?= htmlspecialchars(
    $currentUpdate['update_title'] ?? '-'
) ?>

</div>


<div class="info-row">

<strong>
Type:
</strong>

<?php if (
    (int)($currentUpdate['mandatory'] ?? 0) === 1
): ?>

<span class="badge-mandatory">

MANDATORY

</span>

<?php else: ?>

<span class="badge-normal">

NORMAL

</span>

<?php endif; ?>

</div>


<div class="info-row">

<strong>
APK:
</strong>

<br>

<a
    href="<?= htmlspecialchars(
        $currentUpdate['apk_file'] ?? '#'
    ) ?>"
    target="_blank"
    class="apk-link"
>

<?= htmlspecialchars(
    $currentUpdate['apk_file'] ?? '-'
) ?>

</a>

</div>


</div>


<?php else: ?>


<div class="current-box">

    <span style="color:#999;">

        अभी कोई active update उपलब्ध नहीं है।

    </span>

</div>


<?php endif; ?>


</div>


</div>

</div>


<script
src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>


</body>

</html>