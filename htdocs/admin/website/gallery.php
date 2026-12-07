<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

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
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$uploadDir = __DIR__ . "/../../uploads/website-gallery/";
$uploadUrl = "/uploads/website-gallery/";

if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

/* =========================================================
   ENSURE TABLE EXISTS
   ========================================================= */

try {
    $conn->exec("
        CREATE TABLE IF NOT EXISTS website_gallery (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            image_name VARCHAR(255) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL DEFAULT NULL
                ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_active_order (is_active, sort_order, id)
        ) ENGINE=InnoDB
          DEFAULT CHARSET=utf8mb4
          COLLATE=utf8mb4_unicode_ci
    ");
} catch (Throwable $e) {
    die("Website Gallery database table could not be prepared.");
}

$success = "";
$error = "";

/* =========================================================
   FLASH MESSAGE
   ========================================================= */

$flashMessages = [
    'added'   => 'Photo successfully added.',
    'updated' => 'Photo successfully updated.',
    'deleted' => 'Photo deleted successfully.',
    'toggled' => 'Photo visibility updated.',
    'ordered' => 'Gallery order saved.'
];

$flash = $_GET['msg'] ?? '';

if (isset($flashMessages[$flash])) {
    $success = $flashMessages[$flash];
}

/* =========================================================
   IMAGE HELPERS
   ========================================================= */

function detectImageMime($tmp)
{
    if (!is_file($tmp)) {
        return '';
    }

    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);

        if ($finfo) {
            $mime = finfo_file($finfo, $tmp);

            finfo_close($finfo);

            return (string)$mime;
        }
    }

    return '';
}

function getImageExtension($mime)
{
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif'
    ];

    return $allowed[$mime] ?? '';
}

function safeImageName($prefix, $extension)
{
    return
        $prefix . '_' .
        date('Ymd_His') . '_' .
        bin2hex(random_bytes(6)) .
        '.' . $extension;
}

/* =========================================================
   DELETE
========================================================= */

if (isset($_GET['delete'])) {

    $id = (int)$_GET['delete'];

    if ($id > 0) {

        $stmt = $conn->prepare("
            SELECT image_name
            FROM website_gallery
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$id]);

        $imageName = $stmt->fetchColumn();

        if ($imageName !== false) {

            $delete = $conn->prepare("
                DELETE FROM website_gallery
                WHERE id = ?
            ");

            $delete->execute([$id]);

            $file = $uploadDir . basename((string)$imageName);

            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    header("Location: gallery.php?msg=deleted");
    exit;
}

/* =========================================================
   SHOW / HIDE
========================================================= */

if (isset($_GET['toggle'])) {

    $id = (int)$_GET['toggle'];

    if ($id > 0) {

        $stmt = $conn->prepare("
            UPDATE website_gallery
            SET is_active =
                CASE
                    WHEN is_active = 1 THEN 0
                    ELSE 1
                END
            WHERE id = ?
        ");

        $stmt->execute([$id]);
    }

    header("Location: gallery.php?msg=toggled");
    exit;
}

/* =========================================================
   ADD PHOTO
========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'add'
) {

    if (
        !isset($_FILES['image']) ||
        !is_array($_FILES['image']) ||
        ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE)
            !== UPLOAD_ERR_OK
    ) {

        $error = "Please select a photo.";

    } else {

        $tmp = $_FILES['image']['tmp_name'];

        $size = (int)($_FILES['image']['size'] ?? 0);

        $mime = detectImageMime($tmp);

        $extension = getImageExtension($mime);

        if ($size <= 0) {

            $error = "Invalid photo.";

        } elseif ($size > 8 * 1024 * 1024) {

            $error = "Photo size must be 8 MB or less.";

        } elseif ($extension === '') {

            $error =
                "Only JPG, PNG, WEBP and GIF photos are allowed.";

        } else {

            $fileName =
                safeImageName("website", $extension);

            $destination =
                $uploadDir . $fileName;

            if (
                !move_uploaded_file(
                    $tmp,
                    $destination
                )
            ) {

                $error = "Photo upload failed.";

            } else {

                $sortOrder =
                    (int)($_POST['sort_order'] ?? 0);

                $stmt = $conn->prepare("
                    INSERT INTO website_gallery
                    (
                        image_name,
                        sort_order,
                        is_active
                    )
                    VALUES
                    (
                        ?,
                        ?,
                        1
                    )
                ");

                try {

                    $stmt->execute([
                        $fileName,
                        $sortOrder
                    ]);

                    header(
                        "Location: gallery.php?msg=added"
                    );

                    exit;

                } catch (Throwable $e) {

                    @unlink($destination);

                    $error =
                        "Photo could not be saved.";
                }
            }
        }
    }
}

/* =========================================================
   EDIT PHOTO
   ========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'edit'
) {

    $id =
        (int)($_POST['id'] ?? 0);

    $sortOrder =
        (int)($_POST['sort_order'] ?? 0);

    if ($id <= 0) {

        $error = "Invalid photo.";

    } else {

        $stmt = $conn->prepare("
            SELECT image_name
            FROM website_gallery
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$id]);

        $oldImage =
            $stmt->fetchColumn();

        if ($oldImage === false) {

            $error = "Photo not found.";

        } else {

            $newImageName = null;
            $newDestination = null;

            $hasNewImage =
                isset($_FILES['image']) &&
                is_array($_FILES['image']) &&
                (
                    $_FILES['image']['error']
                    ?? UPLOAD_ERR_NO_FILE
                ) === UPLOAD_ERR_OK;

            if ($hasNewImage) {

                $tmp =
                    $_FILES['image']['tmp_name'];

                $size =
                    (int)($_FILES['image']['size'] ?? 0);

                $mime =
                    detectImageMime($tmp);

                $extension =
                    getImageExtension($mime);

                if ($size > 8 * 1024 * 1024) {

                    $error =
                        "New photo must be 8 MB or less.";

                } elseif ($extension === '') {

                    $error =
                        "Only JPG, PNG, WEBP and GIF photos are allowed.";

                } else {

                    $newImageName =
                        safeImageName(
                            "website",
                            $extension
                        );

                    $newDestination =
                        $uploadDir . $newImageName;

                    if (
                        !move_uploaded_file(
                            $tmp,
                            $newDestination
                        )
                    ) {

                        $error =
                            "New photo upload failed.";

                        $newImageName = null;
                        $newDestination = null;
                    }
                }
            }

            if ($error === '') {

                if ($newImageName !== null) {

                    $update = $conn->prepare("
                        UPDATE website_gallery
                        SET
                            image_name = ?,
                            sort_order = ?
                        WHERE id = ?
                    ");

                    try {

                        $update->execute([
                            $newImageName,
                            $sortOrder,
                            $id
                        ]);

                        $oldFile =
                            $uploadDir .
                            basename((string)$oldImage);

                        if (
                            is_file($oldFile) &&
                            basename($oldFile) !==
                                basename($newImageName)
                        ) {
                            @unlink($oldFile);
                        }

                        header(
                            "Location: gallery.php?msg=updated"
                        );

                        exit;

                    } catch (Throwable $e) {

                        if (
                            $newDestination &&
                            is_file($newDestination)
                        ) {
                            @unlink($newDestination);
                        }

                        $error =
                            "Photo could not be updated.";
                    }

                } else {

                    $update = $conn->prepare("
                        UPDATE website_gallery
                        SET sort_order = ?
                        WHERE id = ?
                    ");

                    $update->execute([
                        $sortOrder,
                        $id
                    ]);

                    header(
                        "Location: gallery.php?msg=updated"
                    );

                    exit;
                }
            }
        }
    }
}

/* =========================================================
   SAVE ALL ORDER
========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'save_order'
) {

    $orders = $_POST['sort_order'] ?? [];

    if (is_array($orders)) {

        $stmt = $conn->prepare("
            UPDATE website_gallery
            SET sort_order = ?
            WHERE id = ?
        ");

        foreach ($orders as $id => $order) {

            $id = (int)$id;
            $order = (int)$order;

            if ($id > 0) {
                $stmt->execute([
                    $order,
                    $id
                ]);
            }
        }
    }

    header("Location: gallery.php?msg=ordered");
    exit;
}

/* =========================================================
   FETCH PHOTOS
========================================================= */

$photos = [];

$stmt = $conn->query("
    SELECT
        id,
        image_name,
        sort_order,
        is_active,
        created_at
    FROM website_gallery
    ORDER BY sort_order ASC, id ASC
");

$photos =
    $stmt->fetchAll(PDO::FETCH_ASSOC);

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
    Website Gallery | PJMC Admin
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
    font-family:Poppins,Arial,sans-serif;
    background:#f5f8fc;
    color:#172033;
}

.page{
    width:min(1180px,100%);
    margin:auto;
    padding:24px 15px 55px;
}

.hero{
    position:relative;
    overflow:hidden;
    padding:28px;
    border-radius:25px;
    color:#fff;
    background:
        radial-gradient(
            circle at 88% 12%,
            rgba(56,189,248,.20),
            transparent 28%
        ),
        linear-gradient(
            135deg,
            #0f2f75,
            #2563eb,
            #4338ca
        );
    box-shadow:
        0 25px 65px
        rgba(37,99,235,.20);
}

.hero:after{
    content:"";
    position:absolute;
    width:240px;
    height:240px;
    right:-90px;
    bottom:-130px;
    border-radius:50%;
    background:
        rgba(255,255,255,.07);
}

.hero-inner{
    position:relative;
    z-index:1;
}

.badge{
    display:inline-flex;
    align-items:center;
    gap:7px;
    padding:7px 11px;
    border-radius:999px;
    color:#dbeafe;
    background:rgba(255,255,255,.10);
    border:1px solid rgba(255,255,255,.15);
    font-size:10px;
    font-weight:800;
}

.hero h1{
    margin:12px 0 6px;
    font-size:clamp(27px,5vw,40px);
    font-weight:800;
}

.hero p{
    max-width:780px;
    margin:0;
    color:#dbeafe;
    font-size:11px;
    line-height:1.7;
}

.hero-actions{
    display:flex;
    flex-wrap:wrap;
    gap:9px;
    margin-top:17px;
}

.hero-actions a{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:7px;
    min-height:42px;
    padding:9px 13px;
    border-radius:11px;
    color:#fff;
    background:rgba(255,255,255,.11);
    border:1px solid rgba(255,255,255,.16);
    text-decoration:none;
    font-size:10px;
    font-weight:800;
}

.hero-actions a:hover{
    background:rgba(255,255,255,.17);
}

.alert{
    margin-top:17px;
    padding:11px 13px;
    border-radius:11px;
    font-size:11px;
    font-weight:700;
}

.alert-success{
    color:#166534;
    background:#f0fdf4;
    border:1px solid #bbf7d0;
}

.alert-error{
    color:#991b1b;
    background:#fef2f2;
    border:1px solid #fecaca;
}

.card{
    margin-top:18px;
    padding:20px;
    border:1px solid #e4eaf2;
    border-radius:20px;
    background:#fff;
    box-shadow:
        0 10px 30px
        rgba(15,23,42,.05);
}

.card h2{
    margin:0 0 15px;
    font-size:17px;
    font-weight:800;
}

.add-grid{
    display:grid;
    grid-template-columns:
        minmax(0,1fr)
        110px
        auto;
    gap:11px;
    align-items:end;
}

label{
    display:block;
    margin-bottom:6px;
    font-size:10px;
    font-weight:800;
}

input[type="file"],
input[type="number"]{
    width:100%;
    min-height:44px;
    padding:9px 11px;
    border:1px solid #dbe3ef;
    border-radius:11px;
    background:#fff;
    outline:none;
    font:inherit;
    font-size:11px;
}

input:focus{
    border-color:#2563eb;
    box-shadow:
        0 0 0 3px
        rgba(37,99,235,.08);
}

.btn{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:7px;
    min-height:42px;
    padding:9px 13px;
    border:0;
    border-radius:11px;
    color:#fff;
    text-decoration:none;
    font:inherit;
    font-size:10px;
    font-weight:800;
    cursor:pointer;
}

.btn-blue{background:#2563eb;}
.btn-green{background:#16a34a;}
.btn-orange{background:#ea580c;}
.btn-red{background:#dc2626;}
.btn-gray{background:#475569;}

.btn:hover{
    transform:translateY(-1px);
}

.gallery-grid{
    display:grid;
    grid-template-columns:
        repeat(3,minmax(0,1fr));
    gap:15px;
}

.photo-card{
    overflow:hidden;
    border:1px solid #e4eaf2;
    border-radius:17px;
    background:#fff;
    transition:.2s;
}

.photo-card:hover{
    transform:translateY(-3px);
    box-shadow:
        0 14px 32px
        rgba(15,23,42,.08);
}

.photo-image{
    position:relative;
    height:215px;
    background:#f8fafc;
}

.photo-image img{
    width:100%;
    height:100%;
    object-fit:cover;
    display:block;
}

.photo-status{
    position:absolute;
    top:10px;
    right:10px;
    padding:6px 9px;
    border-radius:999px;
    color:#fff;
    background:rgba(15,23,42,.74);
    backdrop-filter:blur(7px);
    font-size:8px;
    font-weight:800;
}

.photo-status.show{
    background:
        rgba(22,163,74,.90);
}

.photo-status.hide{
    background:
        rgba(220,38,38,.90);
}

.photo-body{
    padding:13px;
}

.photo-meta{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:8px;
}

.photo-id{
    color:#64748b;
    font-size:9px;
    font-weight:700;
}

.order-row{
    display:grid;
    grid-template-columns:80px 1fr;
    align-items:center;
    gap:9px;
    margin-top:11px;
}

.order-row span{
    color:#64748b;
    font-size:9px;
    font-weight:700;
}

.actions{
    display:grid;
    grid-template-columns:
        repeat(3,1fr);
    gap:7px;
    margin-top:11px;
}

.actions .btn{
    width:100%;
    min-height:36px;
    padding:6px 6px;
    font-size:9px;
}

.edit-form{
    display:none;
    margin-top:12px;
    padding-top:12px;
    border-top:1px solid #edf1f6;
}

.edit-form.open{
    display:block;
}

.edit-form .edit-grid{
    display:grid;
    grid-template-columns:1fr 95px;
    gap:9px;
    align-items:end;
}

.empty{
    padding:42px 20px;
    border:1px dashed #cbd5e1;
    border-radius:17px;
    color:#64748b;
    text-align:center;
    font-size:11px;
}

.bottom-actions{
    margin-top:16px;
    display:flex;
    justify-content:flex-start;
}

@media(max-width:950px){
    .gallery-grid{
        grid-template-columns:
            repeat(2,minmax(0,1fr));
    }
}

@media(max-width:650px){

    .page{
        padding:14px 10px 40px;
    }

    .hero{
        padding:22px;
        border-radius:21px;
    }

    .hero h1{
        font-size:24px;
    }

    .hero-actions{
        flex-direction:column;
    }

    .hero-actions a{
        width:100%;
    }

    .add-grid{
        grid-template-columns:1fr;
    }

    .gallery-grid{
        grid-template-columns:1fr;
    }

    .photo-image{
        height:225px;
    }

    .actions{
        grid-template-columns:
            repeat(3,1fr);
    }

}

</style>

</head>

<body>

<div class="page">

    <section class="hero">

        <div class="hero-inner">

            <span class="badge">
                <i class="fa-solid fa-photo-film"></i>
                PUBLIC WEBSITE CONTROL
            </span>

            <h1>
                Website Gallery
            </h1>

            <p>
                Homepage की gallery photos को यहाँ से
                Add, Edit, Show / Hide, Delete और Order करें।
                यह control Student Gallery से अलग है।
            </p>

            <div class="hero-actions">

                <a href="index.php">
                    <i class="fa-solid fa-arrow-left"></i>
                    Website Manager
                </a>

                <a
                    href="../../index.php#gallery"
                    target="_blank"
                    rel="noopener"
                >
                    <i class="fa-solid fa-eye"></i>
                    View Live Gallery
                </a>

            </div>

        </div>

    </section>


    <?php if ($success !== ""): ?>

        <div class="alert alert-success">

            <i class="fa-solid fa-circle-check"></i>

            <?php echo h($success); ?>

        </div>

    <?php endif; ?>


    <?php if ($error !== ""): ?>

        <div class="alert alert-error">

            <i class="fa-solid fa-circle-exclamation"></i>

            <?php echo h($error); ?>

        </div>

    <?php endif; ?>


    <!-- ADD PHOTO -->

    <section class="card">

        <h2>
            <i class="fa-solid fa-plus"></i>
            Add Photo
        </h2>

        <form
            method="post"
            enctype="multipart/form-data"
        >

            <input
                type="hidden"
                name="action"
                value="add"
            >

            <div class="add-grid">

                <div>

                    <label>
                        Select Photo
                    </label>

                    <input
                        type="file"
                        name="image"
                        accept="
                            image/jpeg,
                            image/png,
                            image/webp,
                            image/gif
                        "
                        required
                    >

                </div>


                <div>

                    <label>
                        Order
                    </label>

                    <input
                        type="number"
                        name="sort_order"
                        value="0"
                        min="0"
                    >

                </div>


                <button
                    type="submit"
                    class="btn btn-green"
                >

                    <i class="fa-solid fa-cloud-arrow-up"></i>

                    Add Photo

                </button>

            </div>

        </form>

    </section>


    <!-- GALLERY -->

    <form
        method="post"
        class="card"
    >

        <input
            type="hidden"
            name="action"
            value="save_order"
        >

        <h2>
            <i class="fa-solid fa-images"></i>
            Website Gallery Photos
        </h2>


        <?php if (!empty($photos)): ?>

            <div class="gallery-grid">

                <?php foreach ($photos as $photo): ?>

                    <?php

                    $photoId =
                        (int)$photo['id'];

                    $imageName =
                        basename(
                            (string)$photo['image_name']
                        );

                    $imageUrl =
                        $uploadUrl . $imageName;

                    $active =
                        (int)$photo['is_active'] === 1;

                    ?>

                    <div class="photo-card">

                        <div class="photo-image">

                            <img
                                src="<?php
                                echo h($imageUrl);
                                ?>"
                                alt="Website Gallery Photo"
                                loading="lazy"
                            >

                            <span
                                class="photo-status <?php
                                echo $active
                                    ? 'show'
                                    : 'hide';
                                ?>"
                            >

                                <?php
                                echo $active
                                    ? 'SHOWING'
                                    : 'HIDDEN';
                                ?>

                            </span>

                        </div>


                        <div class="photo-body">

                            <div class="photo-meta">

                                <span class="photo-id">

                                    Photo #<?php
                                    echo $photoId;
                                    ?>

                                </span>

                                <span class="photo-id">

                                    <?php
                                    echo h(
                                        date(
                                            "d M Y",
                                            strtotime(
                                                (string)$photo[
                                                    'created_at'
                                                ]
                                            )
                                        )
                                    );
                                    ?>

                                </span>

                            </div>


                            <div class="order-row">

                                <input
                                    type="number"
                                    name="sort_order[<?php
                                        echo $photoId;
                                    ?>]"
                                    value="<?php
                                        echo (int)$photo[
                                            'sort_order'
                                        ];
                                    ?>"
                                    min="0"
                                >

                                <span>
                                    Display Order
                                </span>

                            </div>


                            <div class="actions">

                                <a
                                    href="?toggle=<?php
                                        echo $photoId;
                                    ?>"
                                    class="btn <?php
                                    echo $active
                                        ? 'btn-orange'
                                        : 'btn-green';
                                    ?>"
                                >

                                    <i class="fa-solid fa-eye"></i>

                                    <?php
                                    echo $active
                                        ? 'Hide'
                                        : 'Show';
                                    ?>

                                </a>


                                <button
                                    type="button"
                                    class="btn btn-blue"
                                    onclick="toggleEdit(
                                        <?php echo $photoId; ?>
                                    )"
                                >

                                    <i class="fa-solid fa-pen"></i>

                                    Edit

                                </button>


                                <a
                                    href="?delete=<?php
                                        echo $photoId;
                                    ?>"
                                    class="btn btn-red"
                                    onclick="return confirm(
                                        'Delete this Website Gallery photo?'
                                    );"
                                >

                                    <i class="fa-solid fa-trash"></i>

                                    Delete

                                </a>

                            </div>


                            <div
                                class="edit-form"
                                id="edit-<?php
                                    echo $photoId;
                                ?>"
                            >

                                <form
                                    method="post"
                                    enctype="multipart/form-data"
                                >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="edit"
                                    >

                                    <input
                                        type="hidden"
                                        name="id"
                                        value="<?php
                                            echo $photoId;
                                        ?>"
                                    >

                                    <div class="edit-grid">

                                        <div>

                                            <label>
                                                Replace Photo
                                            </label>

                                            <input
                                                type="file"
                                                name="image"
                                                accept="
                                                    image/jpeg,
                                                    image/png,
                                                    image/webp,
                                                    image/gif
                                                "
                                            >

                                        </div>


                                        <div>

                                            <label>
                                                Order
                                            </label>

                                            <input
                                                type="number"
                                                name="sort_order"
                                                value="<?php
                                                    echo (int)$photo[
                                                        'sort_order'
                                                    ];
                                                ?>"
                                                min="0"
                                            >

                                        </div>

                                    </div>


                                    <div class="bottom-actions">

                                        <button
                                            type="submit"
                                            class="btn btn-blue"
                                        >

                                            <i
                                                class="fa-solid fa-floppy-disk"
                                            ></i>

                                            Save Edit

                                        </button>

                                    </div>

                                </form>

                            </div>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>


            <div class="bottom-actions">

                <button
                    type="submit"
                    class="btn btn-blue"
                >

                    <i class="fa-solid fa-arrow-down-short-wide"></i>

                    Save Order

                </button>

            </div>

        <?php else: ?>

            <div class="empty">

                <i
                    class="fa-regular fa-images"
                    style="
                        font-size:30px;
                        margin-bottom:10px;
                    "
                ></i>

                <br>

                अभी Website Gallery में कोई photo नहीं है।

            </div>

        <?php endif; ?>

    </form>

</div>


<script>

function toggleEdit(id)
{
    const box =
        document.getElementById(
            "edit-" + id
        );

    if (!box) {
        return;
    }

    box.classList.toggle("open");
}

</script>

</body>
</html>
