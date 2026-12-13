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
ORDER BY display_order ASC, id ASC
");

$files->execute([$album_id]);

?>

<!DOCTYPE html>

<html>

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>Manage Gallery Files</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link rel="stylesheet" href="../assets/css/admin.css">

<style>

.file-card{

border:none;

border-radius:18px;

box-shadow:0 10px 25px rgba(0,0,0,.08);

overflow:hidden;

transition:.3s;

}

.file-card:hover{

transform:translateY(-4px);

}

.file-image{

width:100%;

height:220px;

object-fit:cover;

}

.file-video{

width:100%;

height:220px;

background:#000;

}



/* Direct media order number system */
.media-order-box{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    padding:10px 12px;
    margin-top:12px;
    border:1px solid #e5ebf3;
    border-radius:13px;
    background:#f8fafc;
}
.media-order-label{
    font-size:12px;
    font-weight:800;
    color:#64748b;
    text-transform:uppercase;
    letter-spacing:.35px;
}
.media-order-input{
    width:72px;
    min-height:42px;
    border:2px solid #dbe4f0;
    border-radius:11px;
    text-align:center;
    font-size:17px;
    font-weight:800;
    color:#1e3a8a;
    background:#fff;
    outline:none;
}
.media-order-input:focus{
    border-color:#2563eb;
    box-shadow:0 0 0 4px rgba(37,99,235,.10);
}
.media-order-input.order-invalid{
    border-color:#dc3545;
    background:#fff5f5;
}
.media-order-note{
    border:1px solid #e4eaf2;
    border-radius:16px;
    padding:13px 15px;
    background:linear-gradient(135deg,#fff,#f8fbff);
    color:#64748b;
    font-size:13px;
    line-height:1.55;
}
.media-order-note strong{color:#1e293b;}
@media(max-width:767.98px){
    .media-order-note{font-size:12px;padding:11px 12px;}
    .media-order-input{width:66px;min-height:40px;}
    #saveOrderBtn{width:100%;min-height:46px;border-radius:13px;font-weight:800;}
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

Manage Files

</h3>

<p class="text-muted mb-0">

<?php echo htmlspecialchars($album['title']); ?>

</p>

</div>

<div>

<a

href="view_album.php?id=<?php echo $album_id; ?>"

class="btn btn-primary">

<i class="fa-solid fa-eye"></i>

View Album

</a>

<a

href="index.php"

class="btn btn-secondary">

<i class="fa-solid fa-arrow-left"></i>

Back

</a>

</div>

</div>

<div class="card shadow">

<div class="card-header bg-success text-white">

<h5 class="mb-0">

<i class="fa-solid fa-cloud-arrow-up"></i>

Upload New Photos / Videos

</h5>

</div>

<div class="card-body">

<form

action="upload_files.php"

method="POST"

enctype="multipart/form-data">

<input

type="hidden"

name="album_id"

value="<?php echo $album_id; ?>">

<div class="row">
<!-- Upload Photos -->

<div class="col-md-6 mb-3">

<label class="form-label">

Upload Photos

</label>

<input

type="file"

name="photos[]"

id="photoUpload"

class="form-control"

accept="image/*"

multiple>

<small class="text-muted">

Select multiple photos

</small>

</div>

<!-- Upload Videos -->

<div class="col-md-6 mb-3">

<label class="form-label">

Upload Videos

</label>

<input

type="file"

name="videos[]"

id="videoUpload"

class="form-control"

accept="video/*"

multiple>

<small class="text-muted">

Select multiple videos

</small>

</div>

<!-- Drag Area -->

<div class="col-md-12 mb-4">

<div

id="dropArea"

style="

border:3px dashed #0d6efd;

border-radius:15px;

padding:45px;

text-align:center;

background:#f8fbff;

cursor:pointer;

">

<i class="fa-solid fa-cloud-arrow-up fa-3x text-primary mb-3"></i>

<h5>

Drag & Drop Files Here

</h5>

<p class="text-muted">

or use the file picker above

</p>

</div>

</div>

<!-- Preview -->

<div class="col-md-12">

<h5 class="mb-3">

<i class="fa-solid fa-image"></i>

Preview

</h5>

<div

id="preview"

class="row g-3">

</div>

</div>

<div class="col-md-12 mt-4">

<button

type="submit"

class="btn btn-success btn-lg">

<i class="fa-solid fa-upload"></i>

Upload Files

</button>

</div>

</div>

</form>

</div>

</div>

<hr class="my-5">

<h4 class="mb-4">

<i class="fa-solid fa-folder-open"></i>

Existing Files

</h4>

<form action="update_media_order.php" method="POST" id="mediaOrderForm" onsubmit="return saveMediaOrder(event);">

<input type="hidden" name="album_id" value="<?php echo $album_id; ?>">

<div class="media-order-note mb-3">
    <i class="fa-solid fa-arrow-down-1-9 text-primary me-1"></i>
    <strong>Photo / Video Order:</strong>
    हर item के सामने Order Number डालें। 1 सबसे पहले रहेगा, फिर 2, 3, 4... और Save Photo / Video Order दबाएँ।
</div>

<div class="row" id="mediaOrderList">
<?php $serial=1; ?>
<?php while($file=$files->fetch(PDO::FETCH_ASSOC)){ ?>

<div class="col-lg-3 col-md-4 col-sm-6 mb-4 media-order-item" data-file-id="<?php echo (int)$file['id']; ?>">



<div class="card file-card h-100">

<div class="card-body">

<div class="d-flex justify-content-between align-items-center mb-2">
    <span class="badge bg-primary media-serial">#<?php echo $serial; ?></span>
    <span class="badge bg-light text-secondary">Media</span>
</div>

<?php
$filePath="../../uploads/gallery/".$file['file_name'];
if($file['file_type']=="photo"){
?>
<img src="<?php echo $filePath; ?>" class="file-image" draggable="false">
<?php }else{ ?>
<video class="file-video" controls preload="metadata">
    <source src="<?php echo $filePath; ?>" type="video/mp4">
</video>
<?php } ?>

<div class="media-order-box">
    <span class="media-order-label">Order Number</span>
    <input
        type="number"
        class="media-order-input media-order-visible"
        min="1"
        step="1"
        inputmode="numeric"
        value="<?php echo $serial; ?>"
        data-file-id="<?php echo (int)$file['id']; ?>"
        aria-label="Media order number"
    >
</div>

<div class="d-grid gap-2 mt-3">

<a href="<?php echo $filePath; ?>" target="_blank" class="btn btn-primary btn-sm">
<i class="fa-solid fa-eye"></i> View
</a>

<a href="<?php echo $filePath; ?>" download class="btn btn-success btn-sm">
<i class="fa-solid fa-download"></i> Download
</a>

<a href="set_cover.php?album=<?php echo $album_id; ?>&file=<?php echo $file['id']; ?>" class="btn btn-warning btn-sm">
<i class="fa-solid fa-star"></i> Set Cover
</a>

<a href="delete_file.php?id=<?php echo $file['id']; ?>&album=<?php echo $album['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('Delete this file?')">
<i class="fa-solid fa-trash"></i> Delete
</a>

</div>

</div>

</div>

</div>

<?php $serial++; } ?>

</div>

<div class="d-flex justify-content-end mt-2 mb-4">
    <button type="submit" class="btn btn-dark btn-lg" id="saveOrderBtn">
        <i class="fa-solid fa-floppy-disk"></i> Save Photo / Video Order
    </button>
</div>

</form>

</div>

</div>

<script>
function saveMediaOrder(event){

    event.preventDefault();

    const fields=Array.from(
        document.querySelectorAll("#mediaOrderList .media-order-visible")
    );

    const total=fields.length;
    const used={};
    const order=[];
    let invalid=false;

    fields.forEach(function(field){

        field.classList.remove("order-invalid");

        const value=Number(field.value);

        if(!Number.isInteger(value) || value<1 || value>total){
            field.classList.add("order-invalid");
            invalid=true;
            return;
        }

        if(used[value]){
            field.classList.add("order-invalid");
            invalid=true;
            return;
        }

        used[value]=true;

        order.push({
            id:parseInt(field.dataset.fileId,10),
            display_order:value
        });
    });

    if(invalid || Object.keys(used).length!==total){

        fields.forEach(function(field){

            const value=Number(field.value);

            const duplicates=fields.filter(function(other){
                return Number(other.value)===value;
            }).length>1;

            if(
                !Number.isInteger(value) ||
                value<1 ||
                value>total ||
                duplicates
            ){
                field.classList.add("order-invalid");
            }
        });

        alert(
            "Order Number 1 se "+total+
            " tak unique aur continuous hona chahiye."
        );

        return false;
    }

    const btn=document.getElementById("saveOrderBtn");

    if(btn){
        btn.disabled=true;
        btn.innerHTML=
            '<i class="fa-solid fa-spinner fa-spin"></i> Saving...';
    }

    fetch("update_media_order.php",{
        method:"POST",
        headers:{
            "Content-Type":
                "application/x-www-form-urlencoded; charset=UTF-8",
            "X-Requested-With":"XMLHttpRequest"
        },
        body:new URLSearchParams({
            album_id:<?php echo $album_id; ?>,
            order:JSON.stringify(order)
        })
    })
    .then(function(response){ return response.json(); })
    .then(function(data){

        if(data && data.success){
            alert(
                data.message ||
                "Photo / Video order saved successfully."
            );
        }else{
            alert(
                data && data.message
                    ? data.message
                    : "Order save failed."
            );
        }
    })
    .catch(function(){
        alert("Order save failed. Please try again.");
    })
    .finally(function(){

        if(btn){
            btn.disabled=false;
            btn.innerHTML=
                '<i class="fa-solid fa-floppy-disk"></i> Save Photo / Video Order';
        }
    });

    return false;
}

document.querySelectorAll(".media-order-visible").forEach(function(field){
    field.addEventListener("input",function(){
        this.classList.remove("order-invalid");
    });
});
</script>

<script>

const mediaSortable=document.getElementById("mediaSortable");

if(mediaSortable){
    new Sortable(mediaSortable,{
        animation:180,
        delay:550,
        delayOnTouchOnly:true,
        touchStartThreshold:8,
        forceFallback:false,
        ghostClass:"sorting",
        handle:null,
        onEnd:function(){
            Array.from(mediaSortable.querySelectorAll(".media-sort-item")).forEach(function(item,index){
                const serial=index+1;
                const input=item.querySelector(".order-input");
                const badge=item.querySelector(".media-serial");
                if(input){input.value=serial;}
                if(badge){badge.textContent="#"+serial;}
            });
        }
    });
}

const photoUpload=document.getElementById("photoUpload");
const preview=document.getElementById("preview");

photoUpload.addEventListener("change",function(){

preview.innerHTML="";

Array.from(this.files).forEach(function(file){

if(file.type.startsWith("image/")){

let reader=new FileReader();

reader.onload=function(e){

preview.innerHTML+=`

<div class="col-md-2">

<img

src="${e.target.result}"

style="width:100%;height:120px;object-fit:cover;border-radius:10px;">

</div>

`;

};

reader.readAsDataURL(file);

}

});

});

</script>

</body>

</html>