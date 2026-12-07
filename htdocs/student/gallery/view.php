<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

/*
=========================================================
PJMC STUDENT ERP
Student Gallery - Album View

File:
student/gallery/view.php
=========================================================
*/

/*
=========================================================
STUDENT SESSION
=========================================================
*/

if (session_status() === PHP_SESSION_NONE) {

    session_name('PJMC_STUDENT_SESSION');

    session_start();
}

/*
=========================================================
LOGIN CHECK
=========================================================
*/

if (!isset($_SESSION['student_id'])) {

    header("Location: ../login.php");
    exit;
}

/*
=========================================================
DATABASE
=========================================================
*/

require_once("../../config.php");

$student_id = (int)$_SESSION['student_id'];

/*
=========================================================
STUDENT DETAILS
=========================================================
*/

$studentStmt = $conn->prepare("
    SELECT id, student_name, class, photo
    FROM students
    WHERE id = ?
    LIMIT 1
");

$studentStmt->execute([$student_id]);

$student = $studentStmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    $_SESSION = [];
    session_destroy();
    header("Location: ../login.php");
    exit;
}


/*
=========================================================
GET ALBUM ID
=========================================================
*/

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {

    header("Location: index.php");
    exit;
}

$album_id = (int)$_GET['id'];

/* =========================================================
   GALLERY VIEW TRACKING
   हर बार student कोई album खोले, एक नया record बनेगा।
========================================================= */

try {

    $conn->exec("
        CREATE TABLE IF NOT EXISTS gallery_view_history (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id INT NOT NULL,
            album_id INT NOT NULL,
            opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_student_id (student_id),
            KEY idx_album_id (album_id),
            KEY idx_opened_at (opened_at)
        ) ENGINE=InnoDB
        DEFAULT CHARSET=utf8mb4
        COLLATE=utf8mb4_unicode_ci
    ");

} catch (Throwable $e) {

    /* Tracking setup fail होने पर Gallery बंद नहीं होगी। */

}


/*
=========================================================
ALBUM DETAILS
=========================================================
*/

$stmt = $conn->prepare("
    SELECT ga.*
    FROM gallery_albums ga
    WHERE ga.id = ?
      AND (
            ga.visibility = 'all'
            OR (
                ga.visibility = 'class'
                AND EXISTS (
                    SELECT 1
                    FROM gallery_classes gc
                    WHERE gc.album_id = ga.id
                      AND gc.class = ?
                )
            )
            OR (
                ga.visibility = 'student'
                AND EXISTS (
                    SELECT 1
                    FROM gallery_permissions gp
                    WHERE gp.album_id = ga.id
                      AND gp.student_id = ?
                )
            )
        )
    LIMIT 1
");

$stmt->execute([
    $album_id,
    $student['class'],
    $student_id
]);

$album = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$album) {

    header("Location: index.php");
    exit;
}

/* =========================================================
   SAVE GALLERY OPEN RECORD
========================================================= */

try {

    $viewLog = $conn->prepare("
        INSERT INTO gallery_view_history
            (student_id, album_id, opened_at)
        VALUES
            (?, ?, NOW())
    ");

    $viewLog->execute([
        $student_id,
        $album_id
    ]);

} catch (Throwable $e) {

    /* Tracking fail होने पर album फिर भी खुलेगा। */

}


/*
=========================================================
GALLERY FILES
=========================================================
*/

$files = $conn->prepare("
    SELECT *
    FROM gallery_files
    WHERE album_id = ?
    ORDER BY display_order ASC, id ASC
");

$files->execute([$album_id]);

?>
<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width, initial-scale=1">

<title>
<?php echo htmlspecialchars($album['title']); ?>
</title>

<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet">

<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

body{

    background:#eef3fb;

    font-family:Arial,sans-serif;

}

/* =========================
HEADER
========================= */

.header{

    background:linear-gradient(135deg,#0d6efd,#2563eb);

    padding:25px;

    color:#fff;

    border-radius:0 0 25px 25px;

    box-shadow:0 8px 20px rgba(0,0,0,.15);

}

/* =========================
GALLERY GRID
========================= */

.gallery-grid{

    display:grid;

    grid-template-columns:
    repeat(auto-fill,minmax(220px,1fr));

    gap:18px;

}

/* =========================
PHOTO CARD
========================= */

.photo-card{

    position:relative;

    overflow:hidden;

    border-radius:18px;

    background:#fff;

    box-shadow:0 8px 20px rgba(0,0,0,.08);

    transition:.35s;

    cursor:pointer;

}

.photo-card:hover{

    transform:translateY(-5px);

    box-shadow:
    0 12px 28px rgba(0,0,0,.18);

}

/* =========================
IMAGE
========================= */

.gallery-img{

    width:100%;

    height:230px;

    object-fit:cover;

    display:block;

    transition:.35s;

}

.photo-card:hover .gallery-img{

    transform:scale(1.08);

}

/* =========================
PHOTO INFO
========================= */

.photo-info{

    padding:12px;

}

.photo-title{

    font-weight:bold;

    font-size:15px;

    margin-bottom:6px;

}

.photo-meta{

    font-size:13px;

    color:#777;

}

/* =========================
VIDEO
========================= */

.video-box{

    width:100%;

    border-radius:15px;

    display:block;

}

/* =========================
OVERLAY
========================= */

.photo-overlay{

    position:absolute;

    left:0;

    right:0;

    bottom:0;

    background:
    linear-gradient(
        transparent,
        rgba(0,0,0,.85)
    );

    padding:18px;

    display:flex;

    justify-content:center;

    gap:15px;

    opacity:0;

    transition:.35s;

}

.photo-card:hover .photo-overlay{

    opacity:1;

}

/* =========================
OVERLAY BUTTON
========================= */

.overlay-btn{

    width:48px;

    height:48px;

    border-radius:50%;

    background:#ffffff;

    display:flex;

    align-items:center;

    justify-content:center;

    text-decoration:none;

    color:#0d6efd;

    font-size:20px;

    transition:.3s;

    border:none;

    cursor:pointer;

}

.overlay-btn:hover{

    background:#0d6efd;

    color:#fff;

    transform:scale(1.15);

}

/* =========================
LIGHTBOX
========================= */

#lightbox{

    display:none;

    position:fixed;

    top:0;

    left:0;

    width:100%;

    height:100%;

    background:rgba(0,0,0,.95);

    z-index:99999;

    justify-content:center;

    align-items:center;

    flex-direction:column;

}

#lightbox img{

    max-width:90%;

    max-height:85%;

    border-radius:12px;

    transition:.3s;

}

/* =========================
CLOSE BUTTON
========================= */

.close-btn{

    position:absolute;

    top:20px;

    right:30px;

    font-size:45px;

    color:#fff;

    cursor:pointer;

    z-index:100000;

}

/* =========================
NAVIGATION BUTTONS
========================= */

.nav-btn{

    position:absolute;

    top:50%;

    transform:translateY(-50%);

    font-size:60px;

    color:#fff;

    cursor:pointer;

    user-select:none;

    padding:15px;

    z-index:100000;

}

#prevBtn{

    left:20px;

}

#nextBtn{

    right:20px;

}

</style>

</head>

<body>

<!-- =========================
HEADER
========================= -->

<div class="header">

    <a
        href="index.php"
        class="btn btn-light">

        <i class="fa-solid fa-arrow-left"></i>

        Back

    </a>

    <h2 class="mt-3">

        <?php
        echo htmlspecialchars($album['title']);
        ?>

    </h2>

    <p>

        <?php
        echo htmlspecialchars(
            $album['description'] ?? ''
        );
        ?>

    </p>

</div>


<!-- =========================
GALLERY
========================= -->

<div class="container mt-4">

    <div class="gallery-grid">

        <?php

        if ($files->rowCount() > 0) {

            while (
                $file =
                $files->fetch(PDO::FETCH_ASSOC)
            ) {

                $filePath =
                    "../../uploads/gallery/" .
                    $file['file_name'];

        ?>

        <div class="photo-card">

            <?php

            if ($file['file_type'] == "photo") {

            ?>

                <img

                    src="<?php
                    echo htmlspecialchars($filePath);
                    ?>"

                    class="gallery-img gallery-photo"

                    data-src="<?php
                    echo htmlspecialchars($filePath);
                    ?>"

                    alt="Gallery Photo">

                <div class="photo-info">

                    <div class="photo-title">

                        <?php

                        $title =
                            pathinfo(
                                $file['file_name'],
                                PATHINFO_FILENAME
                            );

                        echo htmlspecialchars($title);

                        ?>

                    </div>

                    <div class="photo-meta">

                        📅

                        <?php

                        echo date(
                            "d M Y",
                            strtotime(
                                $file['uploaded_at']
                            )
                        );

                        ?>

                    </div>

                </div>

            <?php

            } else {

            ?>

                <video
                    class="video-box"
                    controls>

                    <source

                        src="<?php
                        echo htmlspecialchars($filePath);
                        ?>"

                        type="video/mp4">

                    Your browser does not support
                    video playback.

                </video>

            <?php

            }

            ?>

            <!-- =====================
            OVERLAY
            ===================== -->

            <div class="photo-overlay">

                <?php if ($file['file_type'] == "photo") { ?>

                    <button

                        type="button"

                        class="overlay-btn open-photo"

                        data-src="<?php
                        echo htmlspecialchars($filePath);
                        ?>">

                        <i class="fa-solid fa-eye"></i>

                    </button>

                <?php } ?>


            </div>

        </div>

        <?php

            }

        } else {

        ?>

            <div
                style="grid-column:1/-1;">

                <div
                    class="alert alert-warning text-center">

                    <i
                        class="fa-solid fa-folder-open fa-3x mb-3">
                    </i>

                    <h4>
                        No Files Found
                    </h4>

                    <p>
                        This album has no photos or videos.
                    </p>

                </div>

            </div>

        <?php

        }

        ?>

    </div>

</div>


<!-- =========================
LIGHTBOX
========================= -->

<div id="lightbox">

    <span
        class="close-btn"
        aria-label="Close">

        &times;

    </span>

    <span
        id="prevBtn"
        class="nav-btn">

        &#10094;

    </span>

    <img
        id="lightbox-img"
        alt="Gallery Preview">

    <span
        id="nextBtn"
        class="nav-btn">

        &#10095;

    </span>


</div>


<!-- Bootstrap JS -->

<script
src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>


<script>

/*
=========================================================
PHOTO LIST
=========================================================
*/

const photos =
    document.querySelectorAll(".gallery-photo");

const lightbox =
    document.getElementById("lightbox");

const lightImg =
    document.getElementById("lightbox-img");

let current = 0;



/*
=========================================================
OPEN PHOTO
=========================================================
*/

photos.forEach((img, index) => {

    img.addEventListener("click", function() {

        current = index;

        showImage();

        lightbox.style.display = "flex";

    });

});


/*
=========================================================
OPEN PHOTO BUTTON
=========================================================
*/

document
.querySelectorAll(".open-photo")
.forEach(btn => {

    btn.addEventListener("click", function(e) {

        e.preventDefault();

        e.stopPropagation();

        const src =
            this.dataset.src;

        photos.forEach((img, index) => {

            if (
                img.dataset.src === src
            ) {

                current = index;

            }

        });

        showImage();

        lightbox.style.display = "flex";

    });

});


/*
=========================================================
SHOW IMAGE
=========================================================
*/

function showImage() {

    if (photos.length === 0) {

        return;

    }

    lightImg.src =
        photos[current].dataset.src;

}


/*
=========================================================
NEXT
=========================================================
*/

document
.getElementById("nextBtn")
.addEventListener("click", function(e) {

    e.stopPropagation();

    current++;

    if (
        current >= photos.length
    ) {

        current = 0;

    }

    showImage();

});


/*
=========================================================
PREVIOUS
=========================================================
*/

document
.getElementById("prevBtn")
.addEventListener("click", function(e) {

    e.stopPropagation();

    current--;

    if (current < 0) {

        current =
            photos.length - 1;

    }

    showImage();

});


/*
=========================================================
CLOSE
=========================================================
*/

document
.querySelector(".close-btn")
.addEventListener("click", function() {

    lightbox.style.display = "none";

});


/*
=========================================================
BACKGROUND CLOSE
=========================================================
*/

lightbox.addEventListener("click", function(e) {

    if (e.target === lightbox) {

        lightbox.style.display = "none";

    }

});


/*
=========================================================
KEYBOARD
=========================================================
*/

document.addEventListener("keydown", function(e) {

    if (
        lightbox.style.display !== "flex"
    ) {

        return;

    }

    if (e.key === "Escape") {

        lightbox.style.display = "none";

    }

    if (e.key === "ArrowRight") {

        document
        .getElementById("nextBtn")
        .click();

    }

    if (e.key === "ArrowLeft") {

        document
        .getElementById("prevBtn")
        .click();

    }

});

</script>


<!-- =========================
COMMON FIXED BOTTOM NAVIGATION
========================= -->

<?php

require_once __DIR__ . '/../bottom_nav.php';

?>

</body>

</html>