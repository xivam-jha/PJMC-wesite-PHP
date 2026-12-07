<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

session_start();

if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

if(!isset($_GET['id'])){
    header("Location:index.php");
    exit;
}

$album_id=(int)$_GET['id'];

/* ==========================
Fetch Album
========================== */

$stmt=$conn->prepare("
SELECT *
FROM gallery_albums
WHERE id=?
");

$stmt->execute([$album_id]);

$album=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$album){

$_SESSION['error']="Album Not Found.";

header("Location:index.php");

exit;

}

/* ==========================
Fetch Files
========================== */

$files=$conn->prepare("
SELECT *
FROM gallery_files
WHERE album_id=?
ORDER BY id ASC
");

$files->execute([$album_id]);

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>View Album</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link rel="stylesheet" href="../assets/css/admin.css">

<style>

.gallery-card{

border:none;

border-radius:18px;

box-shadow:0 10px 25px rgba(0,0,0,.08);

}

.gallery-image{

width:100%;

height:220px;

object-fit:cover;

border-radius:12px;

cursor:pointer;

transition:.3s;

}

.gallery-image:hover{

transform:scale(1.03);

}

.gallery-video{

width:100%;

height:220px;

border-radius:12px;

}

</style>

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid mt-4">

<div class="d-flex justify-content-between align-items-center mb-4">

<div>

<h3>

<i class="fa-solid fa-images text-primary"></i>

<?php echo htmlspecialchars($album['title']); ?>

</h3>

<p class="text-muted">

<?php echo htmlspecialchars($album['description']); ?>

</p>

</div>

<a href="index.php" class="btn btn-secondary">

<i class="fa-solid fa-arrow-left"></i>

Back

</a>

</div>

<div class="row">
<?php while($file=$files->fetch(PDO::FETCH_ASSOC)){ ?>

<div class="col-lg-3 col-md-4 col-sm-6 mb-4">

<div class="card gallery-card">

<div class="card-body">

<?php

$filePath="../../uploads/gallery/".$file['file_name'];

if($file['file_type']=="photo"){

?>

<img

src="<?php echo $filePath; ?>"

class="gallery-image"

onclick="window.open('<?php echo $filePath; ?>','_blank')">

<?php

}else{

?>

<video

class="gallery-video"

controls>

<source

src="<?php echo $filePath; ?>"

type="video/mp4">

</video>

<?php

}

?>

<div class="mt-3 d-grid gap-2">

<a

href="<?php echo $filePath; ?>"

target="_blank"

class="btn btn-primary btn-sm">

<i class="fa-solid fa-eye"></i>

View

</a>

<a

href="<?php echo $filePath; ?>"

download

class="btn btn-success btn-sm">

<i class="fa-solid fa-download"></i>

Download

</a>

<a

href="delete_file.php?id=<?php echo $file['id']; ?>&album=<?php echo $album_id; ?>"

class="btn btn-danger btn-sm"

onclick="return confirm('Delete this file?')">

<i class="fa-solid fa-trash"></i>

Delete

</a>

</div>

</div>

</div>

</div>

<?php } ?>
</div>

</div>

</div>

</body>

</html>