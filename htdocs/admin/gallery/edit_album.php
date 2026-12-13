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

$id=(int)$_GET['id'];

/* ==========================
Fetch Album
========================== */

$stmt=$conn->prepare("
SELECT *
FROM gallery_albums
WHERE id=?
");

$stmt->execute([$id]);

$album=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$album){

$_SESSION['error']="Album Not Found.";

header("Location:index.php");

exit;

}

/* ==========================
Fetch Existing Media
========================== */

$mediaStmt=$conn->prepare("
SELECT *
FROM gallery_files
WHERE album_id=?
ORDER BY id DESC
");

$mediaStmt->execute([$id]);

$media=$mediaStmt->fetchAll(PDO::FETCH_ASSOC);

$totalPhotos=0;
$totalVideos=0;

foreach($media as $m){

    if(($m['file_type'] ?? '')==='photo'){
        $totalPhotos++;
    }

    if(($m['file_type'] ?? '')==='video'){
        $totalVideos++;
    }

}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>Edit Album</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link rel="stylesheet" href="../assets/css/admin.css">

<style>

.card-box{
    border:none;
    border-radius:18px;
    box-shadow:0 10px 25px rgba(0,0,0,.08);
}

.media-card{
    border:1px solid #e5e7eb;
    border-radius:14px;
    overflow:hidden;
    background:#fff;
    height:100%;
}

.media-thumb{
    width:100%;
    height:180px;
    object-fit:cover;
    background:#f8fafc;
}

.video-thumb{
    width:100%;
    height:180px;
    background:#0f172a;
    display:flex;
    align-items:center;
    justify-content:center;
    color:#fff;
    font-size:52px;
}

.upload-box{
    border:2px dashed #0d6efd;
    border-radius:15px;
    padding:24px;
    background:#f8fbff;
}

.media-actions{
    padding:10px 12px 14px;
}

@media(max-width:768px){
    .media-thumb,
    .video-thumb{
        height:145px;
    }
}

</style>

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid mt-4">

<!-- ==========================
Album Details
========================== -->

<div class="card card-box mb-4">

<div class="card-header bg-warning">

<h4 class="mb-0">

<i class="fa-solid fa-pen"></i>

Edit Gallery Album

</h4>

</div>

<div class="card-body">

<form
action="update_album.php"
method="POST"
enctype="multipart/form-data">

<input
type="hidden"
name="id"
value="<?php echo (int)$album['id']; ?>">

<div class="row">

<div class="col-md-6 mb-3">

<label class="form-label">
Album Title
<span class="text-danger">*</span>
</label>

<input
type="text"
name="title"
class="form-control"
value="<?php echo htmlspecialchars($album['title']); ?>"
required>

</div>

<div class="col-md-3 mb-3">

<label class="form-label">
Event Date
</label>

<input
type="date"
name="event_date"
class="form-control"
value="<?php echo htmlspecialchars($album['event_date'] ?? ''); ?>">

</div>

<div class="col-md-3 mb-3">

<label class="form-label">
Category
</label>

<select
name="category"
class="form-select">

<?php

$cats=[
"School Event",
"Sports",
"Cultural",
"Birthday",
"Class Activity",
"Educational Tour",
"Other"
];

foreach($cats as $cat){

?>

<option
value="<?php echo htmlspecialchars($cat); ?>"
<?php if(($album['category'] ?? '')==$cat) echo "selected"; ?>
>
<?php echo htmlspecialchars($cat); ?>
</option>

<?php

}

?>

</select>

</div>

<div class="col-md-12 mb-3">

<label class="form-label">
Description
</label>

<textarea
name="description"
rows="4"
class="form-control"><?php echo htmlspecialchars($album['description'] ?? ''); ?></textarea>

</div>

<!-- Current Cover -->

<div class="col-md-4 mb-3">

<label class="form-label">
Current Cover
</label>

<br>

<?php

if(!empty($album['cover_image'])){

?>

<img
src="../../uploads/gallery/<?php echo htmlspecialchars($album['cover_image']); ?>"
style="width:220px;height:150px;object-fit:cover;border-radius:12px;"
alt="Current Cover">

<?php

}else{

echo "<div class='alert alert-secondary'>No Cover</div>";

}

?>

</div>

<!-- Change Cover -->

<div class="col-md-8 mb-3">

<label class="form-label">
Change Cover Image
</label>

<input
type="file"
name="cover_image"
class="form-control"
accept=".jpg,.jpeg,.png,.webp">

<small class="text-muted">
Leave blank to keep existing cover.
</small>

</div>

<!-- =====================================
Visibility
===================================== -->

<div class="col-md-12 mt-3">

<h5 class="mb-3">

<i class="fa-solid fa-eye"></i>

Visibility

</h5>

</div>

<div class="col-md-12 mb-3">

<div class="border rounded p-3">

<div class="form-check">

<input
class="form-check-input"
type="radio"
name="visibility"
value="all"
<?php if(($album['visibility'] ?? '')=="all") echo "checked"; ?>>

<label class="form-check-label">
🌍 All Students
</label>

</div>

<div class="form-check">

<input
class="form-check-input"
type="radio"
name="visibility"
value="class"
<?php if(($album['visibility'] ?? '')=="class") echo "checked"; ?>>

<label class="form-check-label">
🏫 Selected Classes
</label>

</div>

<div class="form-check">

<input
class="form-check-input"
type="radio"
name="visibility"
value="student"
<?php if(($album['visibility'] ?? '')=="student") echo "checked"; ?>>

<label class="form-check-label">
👨‍🎓 Selected Students
</label>

</div>

<div class="form-check">

<input
class="form-check-input"
type="radio"
name="visibility"
value="private"
<?php if(($album['visibility'] ?? '')=="private") echo "checked"; ?>>

<label class="form-check-label">
🔒 Private (Admin Only)
</label>

</div>

</div>

</div>

<!-- Add new media -->

<div class="col-md-12 mt-4">

<h5 class="mb-3">

<i class="fa-solid fa-cloud-arrow-up"></i>

Add Photos / Videos

</h5>

</div>

<div class="col-md-6 mb-3">

<div class="upload-box">

<label class="form-label fw-bold">
नई Photos जोड़ें
</label>

<input
type="file"
name="photos[]"
id="newPhotos"
class="form-control"
accept="image/*"
multiple>

<small class="text-muted">
एक साथ कई photos select कर सकते हैं।
</small>

<div id="photoPreview"
class="row g-2 mt-3">
</div>

</div>

</div>

<div class="col-md-6 mb-3">

<div class="upload-box">

<label class="form-label fw-bold">
नई Videos जोड़ें
</label>

<input
type="file"
name="videos[]"
id="newVideos"
class="form-control"
accept="video/*"
multiple>

<small class="text-muted">
MP4, MOV, AVI, MKV, WEBM जैसी videos जोड़ सकते हैं।
</small>

<div id="videoPreview"
class="mt-3 text-muted small">
</div>

</div>

</div>

<div class="col-md-12 mt-4">

<button
type="submit"
class="btn btn-success btn-lg">

<i class="fa-solid fa-floppy-disk"></i>

Update Album

</button>

<a
href="index.php"
class="btn btn-secondary btn-lg">

<i class="fa-solid fa-arrow-left"></i>

Back

</a>

</div>

</div>

</form>

</div>

</div>


<!-- ==========================
Existing Media
========================== -->

<div class="card card-box">

<div class="card-header bg-dark text-white">

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

<h5 class="mb-0">

<i class="fa-solid fa-photo-film"></i>

Existing Photos / Videos

</h5>

<div>

<span class="badge bg-primary">
Photos: <?php echo $totalPhotos; ?>
</span>

<span class="badge bg-danger">
Videos: <?php echo $totalVideos; ?>
</span>

</div>

</div>

</div>

<div class="card-body">

<?php if(empty($media)){ ?>

<div class="alert alert-info text-center mb-0">

<i class="fa-solid fa-circle-info"></i>

इस album में अभी कोई photo/video नहीं है।

</div>

<?php }else{ ?>

<div class="row g-3">

<?php foreach($media as $item){ ?>

<?php
$fileName=basename((string)$item['file_name']);
$filePath="../../uploads/gallery/".$fileName;
$type=$item['file_type'] ?? '';
?>

<div class="col-lg-3 col-md-4 col-sm-6">

<div class="media-card">

<?php if($type==="photo"){ ?>

<img
src="<?php echo htmlspecialchars($filePath); ?>"
class="media-thumb"
alt="Gallery Photo">

<?php }else{ ?>

<div class="video-thumb">
<i class="fa-solid fa-video"></i>
</div>

<?php } ?>

<div class="media-actions">

<div class="small text-muted mb-2">

<strong>
<?php echo $type==="photo" ? "Photo" : "Video"; ?>
</strong>

<br>

<?php echo htmlspecialchars($fileName); ?>

</div>

<form
method="POST"
action="delete_gallery_media.php"
onsubmit="return confirm('क्या आप इस media को delete करना चाहते हैं?');">

<input
type="hidden"
name="id"
value="<?php echo (int)$item['id']; ?>">

<input
type="hidden"
name="album_id"
value="<?php echo (int)$album['id']; ?>">

<button
type="submit"
class="btn btn-danger btn-sm w-100">

<i class="fa-solid fa-trash"></i>

Delete

</button>

</form>

</div>

</div>

</div>

<?php } ?>

</div>

<?php } ?>

</div>

</div>

</div>

</div>

<script>

const newPhotos=document.getElementById("newPhotos");
const photoPreview=document.getElementById("photoPreview");

if(newPhotos){

newPhotos.addEventListener("change",function(){

photoPreview.innerHTML="";

Array.from(this.files).forEach(function(file){

if(!file.type.startsWith("image/")) return;

const reader=new FileReader();

reader.onload=function(e){

photoPreview.innerHTML += `
<div class="col-4">
    <img
        src="${e.target.result}"
        style="width:100%;height:85px;object-fit:cover;border-radius:10px;">
</div>
`;

};

reader.readAsDataURL(file);

});

});

}

const newVideos=document.getElementById("newVideos");
const videoPreview=document.getElementById("videoPreview");

if(newVideos){

newVideos.addEventListener("change",function(){

videoPreview.innerHTML="";

Array.from(this.files).forEach(function(file){

videoPreview.innerHTML += `
<div class="border rounded p-2 mb-2">
    <i class="fa-solid fa-video text-danger"></i>
    ${file.name}
</div>
`;

});

});

}

</script>

</body>

</html>
