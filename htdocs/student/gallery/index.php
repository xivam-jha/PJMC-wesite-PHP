<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
    session_start();
}

if (!isset($_SESSION['student_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once("../../config.php");

$student_id = (int)$_SESSION['student_id'];

$stmt = $conn->prepare("
    SELECT *
    FROM students
    WHERE id = ?
    LIMIT 1
");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }

    session_destroy();
    header("Location: ../login.php");
    exit;
}

$photo = "../../uploads/students/default.png";

if (!empty($student['photo'])) {
    $file = "../../uploads/students/" . $student['photo'];

    if (file_exists($file)) {
        $photo = $file;
    }
}

/*
=========================================================
ALBUMS

Student can see:
- All Students albums
- Class-specific albums assigned to student's class
- Student-specific albums assigned to this student

Private/unassigned albums remain hidden.

All accessible albums follow the admin-defined
display_order.
=========================================================
*/

$albums = $conn->prepare("
    SELECT ga.*
    FROM gallery_albums ga
    WHERE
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
    ORDER BY ga.display_order ASC, ga.id ASC
");

$albums->execute([
    $student['class'],
    $student_id
]);

$albumRows = $albums->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">

<title>Student Gallery</title>

<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet">

<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

body{
    background:#eef3fb;
    padding-bottom:90px;
    font-family:Arial,sans-serif;
}

.header{
    background:linear-gradient(135deg,#0d6efd,#2563eb);
    padding:25px;
    border-radius:0 0 30px 30px;
    color:#fff;
    box-shadow:0 10px 25px rgba(0,0,0,.15);
}

.profile{
    display:flex;
    align-items:center;
    gap:15px;
}

.profile img{
    width:70px;
    height:70px;
    border-radius:50%;
    border:3px solid #fff;
    object-fit:cover;
}

.name{
    font-size:22px;
    font-weight:bold;
}

.small{
    font-size:14px;
    opacity:.9;
}

.container-box{
    padding:20px;
}

.section-title{
    font-size:24px;
    font-weight:bold;
    margin-bottom:20px;
}

.album-card{
    border:none;
    border-radius:18px;
    overflow:hidden;
    box-shadow:0 8px 20px rgba(0,0,0,.08);
    transition:.3s;
}

.album-card:hover{
    transform:translateY(-5px);
}

.album-cover{
    width:100%;
    height:220px;
    object-fit:cover;
}

.bottom-nav{
    position:fixed;
    bottom:0;
    left:0;
    right:0;
    height:65px;
    background:#fff;
    display:flex;
    justify-content:space-around;
    align-items:center;
    box-shadow:0 -3px 15px rgba(0,0,0,.15);
    z-index:9999;
}

.bottom-nav a{
    text-decoration:none;
    font-size:12px;
    font-weight:600;
    color:#444;
    text-align:center;
}

.bottom-nav a.active{
    color:#0d6efd;
}

.bottom-nav i{
    font-size:22px;
    margin-bottom:4px;
}

.btn-primary{
    border-radius:12px;
}

.badge{
    font-size:13px;
}

.card{
    border-radius:18px;
}

</style>
</head>

<body>

<div class="header">

    <div class="profile">

        <img
        src="<?php echo htmlspecialchars($photo); ?>"
        alt="Student Photo">

        <div>

            <div class="name">
                <?php
                echo htmlspecialchars(
                    $student['student_name']
                );
                ?>
            </div>

            <div class="small">
                Class :
                <?php
                echo htmlspecialchars(
                    $student['class']
                );
                ?>
            </div>

        </div>

    </div>

</div>

<div class="container-box">

    <h3 class="section-title">
        <i class="fa-solid fa-images text-primary"></i>
        Album
    </h3>

    <div class="row">

        <?php

        if (!empty($albumRows)) {

            foreach ($albumRows as $album) {

                $cover = "../../uploads/gallery/default.jpg";

                if (!empty($album['cover_image'])) {

                    $file =
                        "../../uploads/gallery/" .
                        $album['cover_image'];

                    if (file_exists($file)) {
                        $cover = $file;
                    }
                }

                $count = $conn->prepare("
                    SELECT COUNT(*) AS total
                    FROM gallery_files
                    WHERE album_id = ?
                ");

                $count->execute([
                    $album['id']
                ]);

                $totalFiles =
                    $count->fetch(PDO::FETCH_ASSOC)['total'];

        ?>

        <div class="col-lg-4 col-md-6 mb-4">

            <div class="card album-card">

                <img
                    src="<?php echo htmlspecialchars($cover); ?>"
                    class="album-cover"
                    alt="Gallery Cover">

                <div class="card-body">

                    <h5>
                        <?php
                        echo htmlspecialchars(
                            $album['title']
                        );
                        ?>
                    </h5>

                    <p class="text-muted">
                        <?php
                        echo htmlspecialchars(
                            substr(
                                $album['description'] ?? '',
                                0,
                                70
                            )
                        );
                        ?>
                    </p>

                    <div class="d-flex justify-content-between mb-3">

                        <span class="badge bg-primary">

                            <i class="fa-solid fa-images"></i>

                            <?php
                            echo (int)$totalFiles;
                            ?>
                            Files

                        </span>

                        <span class="badge bg-success">

                            <?php
                            echo ucfirst(
                                htmlspecialchars(
                                    $album['visibility']
                                )
                            );
                            ?>

                        </span>

                    </div>

                    <a
                        href="view.php?id=<?php echo (int)$album['id']; ?>"
                        class="btn btn-primary w-100">

                        <i class="fa-solid fa-eye"></i>
                        Open Album

                    </a>

                </div>

            </div>

        </div>

        <?php

            }

        } else {

        ?>

        <div class="col-12">

            <div class="alert alert-info text-center">

                <i class="fa-solid fa-images fa-3x mb-3"></i>

                <h4>No Gallery Available</h4>

                <p>
                    अभी कोई Gallery Album उपलब्ध नहीं है।
                </p>

            </div>

        </div>

        <?php
        }
        ?>

    </div>

</div>

<div class="bottom-nav">

    <a href="../dashboard.php">
        <i class="fa-solid fa-house"></i>
        <br>
        Home
    </a>

    <a href="../study/index.php">
        <i class="fa-solid fa-book-open"></i>
        <br>
        Study
    </a>

    <a
        href="index.php"
        class="active">

        <i class="fa-solid fa-images"></i>
        <br>
        Gallery

    </a>

    <a href="../profile.php">
        <i class="fa-solid fa-user"></i>
        <br>
        Profile
    </a>

</div>

<script
src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>

<?php
require_once __DIR__ . '/../bottom_nav.php';
?>

</body>
</html>
