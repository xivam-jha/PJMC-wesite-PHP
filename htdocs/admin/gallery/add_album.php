<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()===PHP_SESSION_NONE){
    session_start();
}

if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>Add Gallery Album</title>

<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet">

<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link
rel="stylesheet"
href="../assets/css/admin.css">

<style>

.upload-card{

border-radius:18px;

box-shadow:0 10px 25px rgba(0,0,0,.08);

}

.section-title{

font-size:18px;

font-weight:600;

margin-bottom:15px;

color:#0d6efd;

}

.required{

color:red;

}


/* ==========================
   Photo Preview Order UI
   ========================== */

.photo-order-card{
    border-radius:12px;
    overflow:hidden;
}

.photo-preview-image{
    width:100%;
    height:130px;
    object-fit:cover;
    display:block;
    background:#f5f5f5;
}

.photo-number-badge{
    position:absolute;
    top:7px;
    left:7px;
    min-width:30px;
    padding:4px 7px;
    border-radius:8px;
    background:#212529;
    color:#fff;
    font-size:11px;
    font-weight:800;
    text-align:center;
    box-shadow:0 4px 10px rgba(0,0,0,.18);
}

.photo-order-input{
    text-align:center;
    font-weight:800;
}

@media(max-width:767.98px){

    .photo-preview-image{
        height:120px;
    }

    .photo-order-card .card-body{
        padding:8px !important;
    }

    .photo-order-input{
        min-height:38px;
        font-size:14px;
    }

}

@media(max-width:420px){

    .photo-preview-image{
        height:105px;
    }

}

</style>

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid mt-4">

<div class="card upload-card">

<div class="card-header bg-primary text-white">

<h4 class="mb-0">

<i class="fa-solid fa-images"></i>

Create New Gallery Album

</h4>

</div>

<div class="card-body">

<form

action="insert_album.php"

method="POST"

enctype="multipart/form-data">

<div class="row">

<!-- Album Title -->

<div class="col-md-6 mb-3">

<label class="form-label">

Album Title

<span class="required">*</span>

</label>

<input

type="text"

name="title"

class="form-control"

placeholder="Example : Annual Function 2026"

required>

</div>

<!-- Event Date -->

<div class="col-md-3 mb-3">

<label class="form-label">

Event Date

</label>

<input

type="date"

name="event_date"

class="form-control">

</div>

<!-- Category -->

<div class="col-md-3 mb-3">

<label class="form-label">

Category

</label>

<select

name="category"

class="form-select">

<option value="School Event">School Event</option>

<option value="Sports">Sports</option>

<option value="Cultural">Cultural</option>

<option value="Birthday">Birthday</option>

<option value="Class Activity">Class Activity</option>

<option value="Tour">Educational Tour</option>

<option value="Other">Other</option>

</select>

</div>

<!-- Description -->

<div class="col-md-12 mb-3">

<label class="form-label">

Album Description

</label>

<textarea

name="description"

rows="4"

class="form-control"

placeholder="Write album description..."></textarea>

</div>
<!-- =====================================
Visibility Settings
===================================== -->

<div class="col-md-12 mt-3">

<h5 class="section-title">

<i class="fa-solid fa-eye"></i>

Visibility Settings

</h5>

</div>

<div class="col-md-12 mb-3">

<div class="border rounded p-3">

<div class="form-check mb-2">

<input

class="form-check-input"

type="radio"

name="visibility"

value="all"

id="allStudents"

checked>

<label class="form-check-label" for="allStudents">

🌍 All Students

</label>

</div>

<div class="form-check mb-2">

<input

class="form-check-input"

type="radio"

name="visibility"

value="class"

id="classWise">

<label class="form-check-label" for="classWise">

🏫 Selected Classes

</label>

</div>

<div class="form-check mb-2">

<input

class="form-check-input"

type="radio"

name="visibility"

value="student"

id="studentWise">

<label class="form-check-label" for="studentWise">

👨‍🎓 Selected Students

</label>

</div>

<div class="form-check">

<input

class="form-check-input"

type="radio"

name="visibility"

value="private"

id="privateAlbum">

<label class="form-check-label text-danger" for="privateAlbum">

🔒 Private Album (Only Admin)

</label>

</div>

</div>

</div>

<!-- =====================================
Class Selection
===================================== -->

<div

class="col-md-12 mb-3"

id="classSection"

style="display:none;">

<label class="form-label fw-bold">

Select Classes

</label>

<div class="border rounded p-3">

<div class="row">

<?php

for($i=1;$i<=12;$i++){

?>

<div class="col-md-2 col-4 mb-2">

<div class="form-check">

<input

class="form-check-input"

type="checkbox"

name="classes[]"

value="<?php echo $i; ?>"

id="class<?php echo $i; ?>">

<label

class="form-check-label"

for="class<?php echo $i; ?>">

Class <?php echo $i; ?>

</label>

</div>

</div>

<?php

}

?>

</div>

</div>

</div>

<!-- =====================================
Student Selection
===================================== -->

<div

class="col-md-12 mb-3"

id="studentSection"

style="display:none;">

<label class="form-label fw-bold">

Select Students

</label>

<input

type="text"

id="studentSearch"

class="form-control mb-3"

placeholder="Search Student...">

<div

class="border rounded p-3"

style="height:250px;overflow-y:auto;">

<?php

$list=$conn->query("

SELECT

id,

student_name,

class

FROM students

ORDER BY student_name ASC

");

while($stu=$list->fetch(PDO::FETCH_ASSOC)){

?>

<div class="form-check student-item">

<input

class="form-check-input"

type="checkbox"

name="students[]"

value="<?php echo $stu['id']; ?>"

id="stu<?php echo $stu['id']; ?>">

<label

class="form-check-label"

for="stu<?php echo $stu['id']; ?>">

<?php

echo htmlspecialchars($stu['student_name']);

?>

<small class="text-muted">

(Class <?php echo $stu['class']; ?>)

</small>

</label>

</div>

<?php

}

?>

</div>

</div>
<!-- =====================================
Upload Photos & Videos
===================================== -->

<div class="col-md-12 mt-3">

<h5 class="section-title">

<i class="fa-solid fa-cloud-arrow-up"></i>

Upload Photos & Videos

</h5>

</div>

<!-- Cover Image -->

<div class="col-md-6 mb-3">

<label class="form-label">

Album Cover Image

</label>

<input

type="file"

name="cover_image"

id="coverImage"

class="form-control"

accept="image/*">

<small class="text-muted">

First image can also be used as cover.

</small>

</div>

<!-- Multiple Photos -->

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

You can select multiple photos.

</small>

</div>

<!-- Multiple Videos -->

<div class="col-md-12 mb-3">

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

Upload multiple videos.

</small>

</div>

<!-- Drag & Drop Area -->

<div class="col-md-12 mb-4">

<div

id="dropArea"

style="

border:3px dashed #0d6efd;

border-radius:15px;

padding:40px;

text-align:center;

background:#f8fbff;

cursor:pointer;

transition:.3s;">

<i class="fa-solid fa-images fa-3x text-primary mb-3"></i>

<h5>

Drag & Drop Photos Here

</h5>

<p class="text-muted mb-0">

or click above to select multiple files.

</p>

</div>

</div>

<!-- Preview -->

<div class="col-md-12">

<h5 class="section-title">

<i class="fa-solid fa-image"></i>

Preview

</h5>

<div

id="preview"

class="row g-3">

</div>

</div>

<!-- Submit -->

<div class="col-md-12 mt-4">

<button

type="submit"

class="btn btn-success btn-lg">

<i class="fa-solid fa-floppy-disk"></i>

Create Album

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

</div>

</div>
<script>

const visibility=document.querySelectorAll("input[name='visibility']");
const classSection=document.getElementById("classSection");
const studentSection=document.getElementById("studentSection");

visibility.forEach(function(radio){

radio.addEventListener("change",function(){

classSection.style.display="none";
studentSection.style.display="none";

if(this.value=="class"){
classSection.style.display="block";
}

if(this.value=="student"){
studentSection.style.display="block";
}

});

});

/* ==========================
Student Search
========================== */

const search=document.getElementById("studentSearch");

if(search){

search.addEventListener("keyup",function(){

let value=this.value.toLowerCase();

document.querySelectorAll(".student-item").forEach(function(item){

item.style.display=item.innerText.toLowerCase().includes(value)?"":"none";

});

});

}

/* ==========================
Image Preview + Photo Order
========================== */

const photoUpload=document.getElementById("photoUpload");
const preview=document.getElementById("preview");
const albumForm=photoUpload ? photoUpload.closest("form") : null;

let selectedPhotoFiles=[];

function renderPhotoPreview(files){

    selectedPhotoFiles=Array.from(files).filter(function(file){
        return file.type.startsWith("image/");
    });

    preview.innerHTML="";

    selectedPhotoFiles.forEach(function(file,index){

        let reader=new FileReader();

        reader.onload=function(e){

            const wrapper=document.createElement("div");

            wrapper.className="col-md-2 col-6 photo-preview-item";

            wrapper.innerHTML=`
                <div class="card shadow-sm h-100 photo-order-card">

                    <div class="position-relative">

                        <img
                            src="${e.target.result}"
                            class="photo-preview-image"
                            alt="Selected Photo">

                        <span class="photo-number-badge">
                            #${index+1}
                        </span>

                    </div>

                    <div class="card-body p-2">

                        <label class="small fw-bold d-block mb-1">
                            Order Number
                        </label>

                        <input
                            type="number"
                            min="1"
                            step="1"
                            value="${index+1}"
                            class="form-control form-control-sm photo-order-input"
                            data-photo-index="${index}"
                            inputmode="numeric"
                            autocomplete="off">

                        <div
                            class="small text-danger photo-order-error mt-1"
                            style="display:none;">
                        </div>

                    </div>

                </div>
            `;

            preview.appendChild(wrapper);

        };

        reader.readAsDataURL(file);

    });

}

if(photoUpload){

    photoUpload.addEventListener("change",function(){

        renderPhotoPreview(this.files);

    });

}

/* ==========================
Validate + Apply Photo Order
========================== */

function applyPhotoOrder(){

    if(!photoUpload || !selectedPhotoFiles.length){
        return true;
    }

    const inputs=[
        ...document.querySelectorAll(".photo-order-input")
    ];

    const ordered=[];
    const used={};
    let invalid=false;

    inputs.forEach(function(input){

        const index=parseInt(
            input.dataset.photoIndex,
            10
        );

        const value=parseInt(
            input.value,
            10
        );

        const card=input.closest(".photo-order-card");

        const error=card
            ? card.querySelector(".photo-order-error")
            : null;

        if(
            !Number.isInteger(index) ||
            !Number.isInteger(value) ||
            value<1 ||
            used[value]
        ){

            invalid=true;

            input.classList.add("is-invalid");

            if(error){
                error.textContent="Unique order number दें।";
                error.style.display="block";
            }

            return;

        }

        input.classList.remove("is-invalid");

        if(error){
            error.textContent="";
            error.style.display="none";
        }

        used[value]=true;

        ordered.push({
            index:index,
            order:value
        });

    });

    for(
        let serial=1;
        serial<=selectedPhotoFiles.length;
        serial++
    ){

        if(!used[serial]){
            invalid=true;
            break;
        }

    }

    if(invalid){

        alert(
            "Photos का Order Number 1 से शुरू करके लगातार और अलग-अलग रखें।"
        );

        return false;

    }

    ordered.sort(function(a,b){
        return a.order-b.order;
    });

    try{

        const dataTransfer=new DataTransfer();

        ordered.forEach(function(item){

            dataTransfer.items.add(
                selectedPhotoFiles[item.index]
            );

        });

        photoUpload.files=dataTransfer.files;

    }catch(error){

        console.warn(
            "Photo order could not be applied:",
            error
        );

    }

    return true;

}

if(albumForm){

    albumForm.addEventListener("submit",function(event){

        if(!applyPhotoOrder()){

            event.preventDefault();
            return false;

        }

        return true;

    });

}

/* ==========================
Drag & Drop
========================== */

const dropArea=document.getElementById("dropArea");

if(dropArea && photoUpload){

    dropArea.addEventListener("dragover",function(e){

        e.preventDefault();

        dropArea.style.background="#dbeafe";

    });

    dropArea.addEventListener("dragleave",function(){

        dropArea.style.background="#f8fbff";

    });

    dropArea.addEventListener("drop",function(e){

        e.preventDefault();

        dropArea.style.background="#f8fbff";

        photoUpload.files=e.dataTransfer.files;

        photoUpload.dispatchEvent(
            new Event("change")
        );

    });

}

</script>

</body>

</html>