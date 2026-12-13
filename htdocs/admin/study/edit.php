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


/*========================================================
GET ID
========================================================*/

$id = isset($_GET['id'])
    ? (int)$_GET['id']
    : 0;

if($id<=0){
    die("Invalid Material ID");
}


/*========================================================
LOAD MATERIAL
========================================================*/

$stmt=$conn->prepare("
    SELECT *
    FROM study_material
    WHERE id=?
    LIMIT 1
");

$stmt->execute([$id]);

$material=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$material){
    die("Study Material Not Found");
}


/*========================================================
LOAD ALL CLASSES
========================================================*/

$classStmt=$conn->prepare("
    SELECT class
    FROM study_material
    WHERE file_name=?
    ORDER BY CAST(class AS UNSIGNED)
");

$classStmt->execute([
    $material['file_name']
]);

$selectedClasses=[];

while($row=$classStmt->fetch(PDO::FETCH_ASSOC)){

    $selectedClasses[]=(string)$row['class'];

}


/*========================================================
SUBJECT LIST
========================================================*/

$subjects=[
    "Mathematics",
    "Science",
    "English",
    "Hindi",
    "Social Science",
    "Computer",
    "Physics",
    "Chemistry",
    "Biology",
    "History",
    "Geography",
    "Political Science",
    "Economics",
    "Business Studies",
    "Accountancy"
];


/*========================================================
LOAD FOLDERS
========================================================*/

$stmt=$conn->prepare("
    SELECT DISTINCT folder_name
    FROM study_material
    WHERE subject=?
    AND folder_name IS NOT NULL
    AND folder_name<>''
    ORDER BY folder_name ASC
");

$stmt->execute([
    $material['subject']
]);

$folders=$stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
name="viewport"
content="width=device-width, initial-scale=1"
>

<title>Edit Study Material</title>


<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet"
>


<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>


<link
rel="stylesheet"
href="../assets/css/admin.css"
>


<style>

/*========================================================
BODY
========================================================*/

*{
    box-sizing:border-box;
}

body{

    background:
    radial-gradient(
        circle at top left,
        rgba(13,110,253,.10),
        transparent 35%
    ),
    radial-gradient(
        circle at bottom right,
        rgba(124,58,237,.08),
        transparent 35%
    ),
    #eef3fb;

}


/*========================================================
WRAPPER
========================================================*/

.edit-wrapper{

    max-width:1250px;

    margin:0 auto;

}


/*========================================================
HEADER
========================================================*/

.premium-header{

    position:relative;

    overflow:hidden;

    padding:30px;

    border-radius:26px;

    color:#fff;

    background:
    linear-gradient(
        135deg,
        #f59e0b,
        #f97316,
        #dc2626
    );

    box-shadow:
    0 15px 45px
    rgba(249,115,22,.22);

}


.premium-header::before{

    content:"";

    position:absolute;

    width:280px;
    height:280px;

    border-radius:50%;

    right:-100px;
    top:-160px;

    background:
    rgba(255,255,255,.11);

}


.premium-header::after{

    content:"";

    position:absolute;

    width:170px;
    height:170px;

    border-radius:50%;

    left:40%;
    bottom:-120px;

    background:
    rgba(255,255,255,.07);

}


.header-content{

    position:relative;

    z-index:2;

}


.header-icon{

    width:65px;
    height:65px;

    display:flex;

    align-items:center;
    justify-content:center;

    border-radius:20px;

    font-size:28px;

    background:
    rgba(255,255,255,.16);

    border:
    1px solid
    rgba(255,255,255,.25);

}


.header-title{

    margin:0;

    font-size:28px;

    font-weight:850;

}


.header-subtitle{

    margin:5px 0 0;

    font-size:13px;

    opacity:.88;

}


.back-btn{

    display:inline-flex;

    align-items:center;

    gap:8px;

    padding:11px 16px;

    border-radius:14px;

    color:#fff;

    text-decoration:none;

    font-size:13px;

    font-weight:800;

    background:
    rgba(255,255,255,.14);

    border:
    1px solid
    rgba(255,255,255,.25);

    transition:.25s;

}


.back-btn:hover{

    color:#fff;

    background:
    rgba(255,255,255,.25);

    transform:translateY(-2px);

}


/*========================================================
MAIN CARD
========================================================*/

.edit-card{

    margin-top:22px;

    overflow:hidden;

    border:none;

    border-radius:26px;

    background:#fff;

    box-shadow:
    0 12px 40px
    rgba(30,60,100,.10);

}


/*========================================================
SECTION
========================================================*/

.form-section{

    padding:25px;

    border-bottom:
    1px solid #edf1f7;

}


.section-heading{

    display:flex;

    align-items:center;

    gap:12px;

    margin-bottom:20px;

}


.section-icon{

    width:43px;
    height:43px;

    display:flex;

    align-items:center;
    justify-content:center;

    border-radius:14px;

    color:#f97316;

    background:#fff4e8;

}


.section-title{

    margin:0;

    color:#1e293b;

    font-size:17px;

    font-weight:850;

}


.section-subtitle{

    margin:3px 0 0;

    color:#94a3b8;

    font-size:11px;

}


/*========================================================
LABEL
========================================================*/

.form-label-premium{

    display:flex;

    align-items:center;

    gap:7px;

    margin-bottom:9px;

    color:#334155;

    font-size:12px;

    font-weight:800;

}


.form-label-premium i{

    color:#f97316;

}


/*========================================================
INPUT
========================================================*/

.form-control,
.form-select{

    min-height:48px;

    border-radius:13px;

    border:1px solid #dbe3ef;

    color:#334155;

    font-size:13px;

    transition:.25s;

}


.form-control:focus,
.form-select:focus{

    border-color:#f97316;

    box-shadow:
    0 0 0 4px
    rgba(249,115,22,.09);

}


textarea.form-control{

    min-height:120px;

    resize:vertical;

}


/*========================================================
CLASS SELECTOR
========================================================*/

.class-selector{

    padding:14px;

    border-radius:17px;

    border:1px solid #e2e8f0;

    background:#f8fafc;

}


.class-options{

    display:grid;

    grid-template-columns:
    repeat(4,1fr);

    gap:9px;

}


.class-option{

    position:relative;

}


.class-option input{

    position:absolute;

    opacity:0;

    pointer-events:none;

}


.class-option label{

    display:flex;

    align-items:center;

    justify-content:center;

    min-height:43px;

    padding:8px;

    border-radius:11px;

    cursor:pointer;

    color:#475569;

    background:#fff;

    border:1px solid #dbe3ef;

    font-size:11px;

    font-weight:750;

    transition:.22s;

}


.class-option label:hover{

    color:#f97316;

    border-color:#fdba74;

}


.class-option input:checked + label{

    color:#fff;

    border-color:#f97316;

    background:
    linear-gradient(
        135deg,
        #f97316,
        #dc2626
    );

    box-shadow:
    0 5px 14px
    rgba(249,115,22,.22);

}


.selected-classes{

    display:flex;

    flex-wrap:wrap;

    gap:7px;

    margin-top:13px;

}


.selected-chip{

    display:inline-flex;

    align-items:center;

    gap:6px;

    padding:7px 10px;

    border-radius:9px;

    color:#c2410c;

    background:#ffedd5;

    font-size:10px;

    font-weight:800;

}


/*========================================================
FOLDER
========================================================*/

.folder-box{

    height:100%;

    padding:17px;

    border-radius:17px;

    border:1px solid #e5eaf2;

    background:#fbfdff;

}


.folder-help{

    display:block;

    margin-top:7px;

    color:#94a3b8;

    font-size:10px;

}


/*========================================================
CURRENT PDF
========================================================*/

.current-pdf{

    display:flex;

    align-items:center;

    gap:13px;

    padding:15px;

    border-radius:16px;

    border:1px solid #fecaca;

    background:
    linear-gradient(
        135deg,
        #fff5f5,
        #fff
    );

}


.pdf-icon{

    width:48px;
    height:48px;

    flex-shrink:0;

    display:flex;

    align-items:center;
    justify-content:center;

    border-radius:14px;

    color:#dc3545;

    background:#fee2e2;

    font-size:21px;

}


.pdf-name{

    overflow:hidden;

    text-overflow:ellipsis;

    white-space:nowrap;

    color:#334155;

    font-size:12px;

    font-weight:800;

}


.pdf-status{

    margin-top:3px;

    color:#16a34a;

    font-size:10px;

    font-weight:700;

}


/*========================================================
REPLACE PDF
========================================================*/

.replace-upload{

    padding:24px 18px;

    text-align:center;

    border:2px dashed #cbd5e1;

    border-radius:18px;

    background:#f8fafc;

    cursor:pointer;

    transition:.25s;

}


.replace-upload:hover,
.replace-upload.dragover{

    border-color:#f97316;

    background:#fff7ed;

    transform:translateY(-2px);

}


.replace-icon{

    width:58px;
    height:58px;

    margin:0 auto 10px;

    display:flex;

    align-items:center;
    justify-content:center;

    border-radius:18px;

    color:#f97316;

    background:#ffedd5;

    font-size:24px;

}


.replace-title{

    margin:0;

    color:#334155;

    font-size:13px;

    font-weight:850;

}


.replace-subtitle{

    margin:5px 0 0;

    color:#94a3b8;

    font-size:10px;

}


.replace-file{

    display:none;

    align-items:center;

    gap:8px;

    margin-top:10px;

    padding:10px;

    border-radius:10px;

    color:#166534;

    background:#ecfdf5;

    font-size:10px;

    font-weight:750;

}


.replace-file.show{

    display:flex;

}


/*========================================================
YOUTUBE
========================================================*/

.youtube-box{

    padding:17px;

    border-radius:17px;

    border:1px solid #f1d5d8;

    background:
    linear-gradient(
        145deg,
        #fffafa,
        #fff
    );

}


/*========================================================
DANGER AREA
========================================================*/

.danger-area{

    margin:20px 25px;

    padding:17px;

    border-radius:17px;

    border:1px solid #fecaca;

    background:#fff7f7;

}


.danger-title{

    color:#b91c1c;

    font-size:13px;

    font-weight:850;

}


.danger-text{

    margin:4px 0 0;

    color:#94a3b8;

    font-size:10px;

}


/*========================================================
BUTTONS
========================================================*/

.action-area{

    padding:22px 25px;

    background:#f8fafc;

}


.btn-premium{

    min-height:48px;

    padding:11px 20px;

    border:none;

    border-radius:13px;

    font-size:13px;

    font-weight:800;

    transition:.25s;

}


.btn-update{

    color:#fff;

    background:
    linear-gradient(
        135deg,
        #f59e0b,
        #f97316
    );

    box-shadow:
    0 7px 18px
    rgba(249,115,22,.20);

}


.btn-update:hover{

    color:#fff;

    transform:translateY(-2px);

}


.btn-back{

    color:#475569;

    background:#e2e8f0;

}


.btn-delete{

    color:#fff;

    background:
    linear-gradient(
        135deg,
        #dc3545,
        #b91c1c
    );

}


.btn-delete:hover{

    color:#fff;

    transform:translateY(-2px);

}


/*========================================================
DELETE MODAL
========================================================*/

.delete-modal{

    position:fixed;

    inset:0;

    z-index:99999;

    display:none;

    align-items:center;

    justify-content:center;

    padding:20px;

}


.delete-modal.show{

    display:flex;

}


.delete-modal-overlay{

    position:absolute;

    inset:0;

    background:
    rgba(15,23,42,.70);

    backdrop-filter:blur(8px);

}


.delete-modal-box{

    position:relative;

    z-index:2;

    width:100%;

    max-width:460px;

    padding:30px;

    border-radius:26px;

    background:#fff;

    box-shadow:
    0 30px 80px
    rgba(0,0,0,.28);

    animation:
    deleteModalIn .25s ease;

}


@keyframes deleteModalIn{

    from{

        opacity:0;

        transform:
        translateY(20px)
        scale(.95);

    }

    to{

        opacity:1;

        transform:
        translateY(0)
        scale(1);

    }

}


.delete-close{

    position:absolute;

    top:15px;

    right:15px;

    width:38px;

    height:38px;

    border:none;

    border-radius:12px;

    color:#64748b;

    background:#f1f5f9;

    font-size:16px;

    cursor:pointer;

    transition:.2s;

}


.delete-close:hover{

    color:#dc2626;

    background:#fee2e2;

    transform:rotate(90deg);

}


.delete-warning-icon{

    width:75px;

    height:75px;

    margin:0 auto 18px;

    display:flex;

    align-items:center;

    justify-content:center;

    border-radius:24px;

    color:#dc2626;

    background:#fee2e2;

    font-size:30px;

    box-shadow:
    0 10px 25px
    rgba(220,38,38,.12);

}


.delete-modal-title{

    margin:0;

    text-align:center;

    color:#1e293b;

    font-size:23px;

    font-weight:850;

}


.delete-modal-text{

    margin:8px 0 20px;

    text-align:center;

    color:#64748b;

    font-size:13px;

    line-height:1.6;

}


.delete-material-preview{

    display:flex;

    align-items:center;

    gap:12px;

    padding:14px;

    border-radius:16px;

    background:#f8fafc;

    border:1px solid #e2e8f0;

}


.delete-preview-icon{

    width:45px;

    height:45px;

    flex-shrink:0;

    display:flex;

    align-items:center;

    justify-content:center;

    border-radius:13px;

    color:#dc2626;

    background:#fee2e2;

    font-size:19px;

}


.delete-preview-title{

    color:#334155;

    font-size:13px;

    font-weight:800;

    overflow:hidden;

    text-overflow:ellipsis;

    white-space:nowrap;

}


.delete-preview-info{

    margin-top:3px;

    color:#94a3b8;

    font-size:10px;

}


.delete-warning-box{

    display:flex;

    align-items:flex-start;

    gap:9px;

    margin-top:15px;

    padding:12px;

    border-radius:13px;

    color:#92400e;

    background:#fffbeb;

    border:1px solid #fde68a;

    font-size:10px;

    line-height:1.5;

}


.delete-warning-box i{

    margin-top:2px;

    color:#f59e0b;

}


.delete-modal-actions{

    display:flex;

    gap:10px;

    margin-top:22px;

}


.btn-cancel-delete,
.btn-confirm-delete{

    flex:1;

    min-height:48px;

    display:flex;

    align-items:center;

    justify-content:center;

    gap:7px;

    border:none;

    border-radius:13px;

    font-size:12px;

    font-weight:800;

    text-decoration:none;

    cursor:pointer;

    transition:.25s;

}


.btn-cancel-delete{

    color:#475569;

    background:#e2e8f0;

}


.btn-cancel-delete:hover{

    color:#334155;

    background:#cbd5e1;

}


.btn-confirm-delete{

    color:#fff;

    background:
    linear-gradient(
        135deg,
        #ef4444,
        #b91c1c
    );

    box-shadow:
    0 7px 18px
    rgba(220,38,38,.20);

}


.btn-confirm-delete:hover{

    color:#fff;

    transform:translateY(-2px);

}


/*========================================================
MOBILE
========================================================*/

@media(max-width:768px){

    .premium-header{

        padding:21px;

        border-radius:20px;

    }


    .header-icon{

        width:52px;
        height:52px;

        border-radius:16px;

        font-size:22px;

    }


    .header-title{

        font-size:21px;

    }


    .header-subtitle{

        font-size:11px;

    }


    .edit-card{

        margin-top:15px;

        border-radius:20px;

    }


    .form-section{

        padding:18px;

    }


    .class-options{

        grid-template-columns:
        repeat(3,1fr);

    }


    .action-area{

        padding:18px;

    }


    .danger-area{

        margin:18px;

    }


    .btn-premium{

        width:100%;

    }


    .back-btn{

        width:100%;

        justify-content:center;

    }


    .delete-modal-box{

        padding:24px 18px;

        border-radius:22px;

    }


    .delete-modal-actions{

        flex-direction:column;

    }

}


@media(max-width:430px){

    .class-options{

        grid-template-columns:
        repeat(2,1fr);

    }

}

</style>

</head>


<body>


<?php include("../includes/sidebar.php"); ?>


<div class="main-content">


<?php include("../includes/topbar.php"); ?>


<div class="container-fluid mt-4 pb-5">


<div class="edit-wrapper">


<!--======================================================
HEADER
=======================================================-->

<div class="premium-header">

<div class="header-content">

<div
class="
d-flex
justify-content-between
align-items-center
gap-3
flex-wrap
"
>


<div
class="
d-flex
align-items-center
gap-3
"
>

<div class="header-icon">

<i class="fa-solid fa-pen-to-square"></i>

</div>


<div>

<h1 class="header-title">

Edit Study Material

</h1>


<p class="header-subtitle">

Material की details, classes, folder,
PDF और video को update करें।

</p>

</div>

</div>


<a
href="materials.php?subject=<?php
echo urlencode(
    $material['subject']
);
?>&folder=<?php
echo urlencode(
    $material['folder_name']
);
?>"
class="back-btn"
>

<i class="fa-solid fa-arrow-left"></i>

Back

</a>


</div>

</div>

</div>


<!--======================================================
EDIT CARD
=======================================================-->

<div class="edit-card">


<form
action="update.php"
method="POST"
enctype="multipart/form-data"
id="editForm"
>


<input
type="hidden"
name="id"
value="<?php
echo (int)$material['id'];
?>"
>


<!--====================================================
MATERIAL INFORMATION
=====================================================-->

<div class="form-section">


<div class="section-heading">

<div class="section-icon">

<i class="fa-solid fa-layer-group"></i>

</div>


<div>

<h3 class="section-title">

Material Information

</h3>

<p class="section-subtitle">

Classes और subject update करें

</p>

</div>

</div>


<div class="row g-4">


<!-- CLASS -->

<div class="col-lg-6">

<label class="form-label-premium">

<i class="fa-solid fa-graduation-cap"></i>

Select Classes

</label>


<div class="class-selector">


<div class="class-options">

<?php

for($i=1;$i<=12;$i++){

$selected=
in_array(
    (string)$i,
    $selectedClasses,
    true
);

?>

<div class="class-option">

<input
type="checkbox"
name="classes[]"
value="<?php echo $i; ?>"
id="class_<?php echo $i; ?>"
<?php
echo $selected
    ? 'checked'
    : '';
?>
>

<label
for="class_<?php echo $i; ?>"
>

Class <?php echo $i; ?>

</label>

</div>

<?php

}

?>

</div>


<div
id="selectedClasses"
class="selected-classes"
></div>


</div>


<small class="folder-help">

<i class="fa-solid fa-circle-info"></i>

एक या एक से अधिक classes select कर सकते हैं।

</small>

</div>


<!-- SUBJECT -->

<div class="col-lg-6">

<label class="form-label-premium">

<i class="fa-solid fa-book"></i>

Subject

</label>


<select
name="subject"
class="form-select"
required
>

<?php

foreach($subjects as $subject){

?>

<option
value="<?php
echo htmlspecialchars($subject);
?>"
<?php
echo
($material['subject']==$subject)
    ? 'selected'
    : '';
?>
>

<?php
echo htmlspecialchars($subject);
?>

</option>

<?php

}

?>

</select>


<small class="folder-help">

<i class="fa-solid fa-circle-info"></i>

Material का subject बदल सकते हैं।

</small>

</div>


</div>

</div>


<!--====================================================
FOLDER
=====================================================-->

<div class="form-section">


<div class="section-heading">

<div class="section-icon">

<i class="fa-solid fa-folder-tree"></i>

</div>


<div>

<h3 class="section-title">

Organize Material

</h3>

<p class="section-subtitle">

Folder location update करें

</p>

</div>

</div>


<div class="row g-4">


<div class="col-lg-6">

<div class="folder-box">

<label class="form-label-premium">

<i class="fa-solid fa-folder-open"></i>

Existing Folder

</label>


<select
name="folder_name"
id="folder_name"
class="form-select"
>

<option value="">

Select Folder

</option>


<?php

foreach($folders as $folder){

?>

<option
value="<?php
echo htmlspecialchars(
    $folder['folder_name']
);
?>"
<?php
echo
(
    $material['folder_name']
    ==
    $folder['folder_name']
)
    ? 'selected'
    : '';
?>
>

<?php
echo htmlspecialchars(
    $folder['folder_name']
);
?>

</option>

<?php

}

?>

</select>


<small class="folder-help">

Existing folder चुनने पर New Folder disable होगा।

</small>

</div>

</div>


<div class="col-lg-6">

<div class="folder-box">

<label class="form-label-premium">

<i class="fa-solid fa-folder-plus"></i>

New Folder

</label>


<input
type="text"
name="new_folder"
id="new_folder"
class="form-control"
placeholder="Leave blank if not changing folder"
autocomplete="off"
>


<small class="folder-help">

नया folder बनाना हो तो यहाँ नाम लिखें।

</small>

</div>

</div>


</div>

</div>


<!--====================================================
DETAILS
=====================================================-->

<div class="form-section">


<div class="section-heading">

<div class="section-icon">

<i class="fa-solid fa-file-lines"></i>

</div>


<div>

<h3 class="section-title">

Material Details

</h3>

<p class="section-subtitle">

Title और description update करें

</p>

</div>

</div>


<div class="mb-4">

<label class="form-label-premium">

<i class="fa-solid fa-heading"></i>

Material Title

</label>


<input
type="text"
name="title"
class="form-control"
value="<?php
echo htmlspecialchars(
    $material['title']
);
?>"
maxlength="255"
required
>

</div>


<div>

<label class="form-label-premium">

<i class="fa-solid fa-align-left"></i>

Description

</label>


<textarea
name="description"
rows="5"
class="form-control"
placeholder="Write description..."
><?php
echo htmlspecialchars(
    $material['description']
);
?></textarea>

</div>


</div>


<!--====================================================
PDF
=====================================================-->

<div class="form-section">


<div class="section-heading">

<div class="section-icon">

<i class="fa-solid fa-file-pdf"></i>

</div>


<div>

<h3 class="section-title">

PDF Resource

</h3>

<p class="section-subtitle">

Current PDF देखें या नया PDF replace करें

</p>

</div>

</div>


<div class="row g-4">


<!-- CURRENT PDF -->

<div class="col-lg-6">

<label class="form-label-premium">

<i
class="fa-solid fa-file-pdf text-danger"
></i>

Current PDF

</label>


<div class="current-pdf">

<div class="pdf-icon">

<i class="fa-solid fa-file-pdf"></i>

</div>


<div style="min-width:0;">

<div class="pdf-name">

<?php
echo htmlspecialchars(
    $material['file_name']
);
?>

</div>


<div class="pdf-status">

<i class="fa-solid fa-circle-check"></i>

Current file is active

</div>

</div>

</div>

</div>


<!-- REPLACE PDF -->

<div class="col-lg-6">

<label class="form-label-premium">

<i class="fa-solid fa-cloud-arrow-up"></i>

Replace PDF

</label>


<div
class="replace-upload"
id="replaceArea"
onclick="
document.getElementById('pdf').click();
"
>

<div class="replace-icon">

<i class="fa-solid fa-cloud-arrow-up"></i>

</div>


<h4 class="replace-title">

Choose New PDF

</h4>


<p class="replace-subtitle">

Click or drag & drop

</p>


<input
type="file"
name="pdf"
id="pdf"
accept=".pdf,application/pdf"
hidden
>

</div>


<div
id="replaceFile"
class="replace-file"
>

<i
class="fa-solid fa-file-pdf text-danger"
></i>


<span
id="replaceFileName"
style="
overflow:hidden;
text-overflow:ellipsis;
white-space:nowrap;
"
></span>

</div>


<small class="folder-help">

<i class="fa-solid fa-circle-info"></i>

Optional — नया PDF न दें तो current PDF रहेगा।

</small>

</div>


</div>

</div>


<!--====================================================
YOUTUBE
=====================================================-->

<div class="form-section">


<div class="section-heading">

<div class="section-icon">

<i class="fa-brands fa-youtube"></i>

</div>


<div>

<h3 class="section-title">

Video Resource

</h3>

<p class="section-subtitle">

YouTube video link update करें

</p>

</div>

</div>


<div class="youtube-box">

<label class="form-label-premium">

<i
class="fa-brands fa-youtube text-danger"
></i>

YouTube Video Link

</label>


<input
type="url"
name="video_link"
class="form-control"
value="<?php
echo htmlspecialchars(
    $material['video_link']
);
?>"
placeholder="https://youtube.com/watch?v=..."
>


<small class="folder-help">

<i class="fa-solid fa-circle-info"></i>

Video नहीं रखना हो तो field खाली कर सकते हैं।

</small>

</div>

</div>


<!--====================================================
DANGER ZONE
=====================================================-->

<div class="danger-area">

<div
class="
d-flex
justify-content-between
align-items-center
gap-3
flex-wrap
"
>


<div>

<div class="danger-title">

<i class="fa-solid fa-triangle-exclamation"></i>

Danger Zone

</div>


<div class="danger-text">

Material delete करने के बाद इसे वापस लाना संभव नहीं होगा।

</div>

</div>


<button
type="button"
class="
btn
btn-delete
btn-premium
"
onclick="openDeleteModal()"
>

<i class="fa-solid fa-trash"></i>

Delete Material

</button>


</div>

</div>


<!--====================================================
ACTIONS
=====================================================-->

<div class="action-area">

<div
class="
d-flex
gap-2
flex-wrap
"
>


<button
type="submit"
class="
btn
btn-premium
btn-update
"
id="updateBtn"
>

<i class="fa-solid fa-floppy-disk"></i>

&nbsp;

Update Material

</button>


<a
href="materials.php?subject=<?php
echo urlencode(
    $material['subject']
);
?>&folder=<?php
echo urlencode(
    $material['folder_name']
);
?>"
class="
btn
btn-premium
btn-back
"
>

<i class="fa-solid fa-arrow-left"></i>

&nbsp;

Back

</a>


</div>

</div>


</form>

</div>

</div>

</div>


<!--======================================================
DELETE MODAL
=======================================================-->

<div
class="delete-modal"
id="deleteModal"
>


<div
class="delete-modal-overlay"
onclick="closeDeleteModal()"
></div>


<div class="delete-modal-box">


<button
type="button"
class="delete-close"
onclick="closeDeleteModal()"
>

<i class="fa-solid fa-xmark"></i>

</button>


<div class="delete-warning-icon">

<i class="fa-solid fa-trash-can"></i>

</div>


<h3 class="delete-modal-title">

Delete Study Material?

</h3>


<p class="delete-modal-text">

क्या आप इस Study Material को
permanently delete करना चाहते हैं?

</p>


<div class="delete-material-preview">


<div class="delete-preview-icon">

<i class="fa-solid fa-file-pdf"></i>

</div>


<div style="min-width:0;">

<div class="delete-preview-title">

<?php
echo htmlspecialchars(
    $material['title']
);
?>

</div>


<div class="delete-preview-info">

<?php
echo htmlspecialchars(
    $material['subject']
);
?>

&nbsp; • &nbsp;

Class

<?php
echo htmlspecialchars(
    implode(
        ", ",
        $selectedClasses
    )
);
?>

</div>

</div>

</div>


<div class="delete-warning-box">

<i class="fa-solid fa-triangle-exclamation"></i>

<span>

यह action वापस नहीं किया जा सकता।
PDF और database records भी delete हो जाएंगे।

</span>

</div>


<div class="delete-modal-actions">


<button
type="button"
class="btn-cancel-delete"
onclick="closeDeleteModal()"
>

<i class="fa-solid fa-arrow-left"></i>

Cancel

</button>


<a
href="delete.php?id=<?php
echo (int)$material['id'];
?>"
class="btn-confirm-delete"
>

<i class="fa-solid fa-trash-can"></i>

Yes, Delete

</a>


</div>

</div>

</div>


<!--======================================================
BOOTSTRAP
=======================================================-->

<script
src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>


<script>

/*========================================================
CLASS CHIPS
========================================================*/

const classInputs =
document.querySelectorAll(
    'input[name="classes[]"]'
);

const selectedClasses =
document.getElementById(
    "selectedClasses"
);


function updateClasses(){

    selectedClasses.innerHTML="";


    classInputs.forEach(
        function(input){

            if(input.checked){

                const chip =
                    document.createElement(
                        "span"
                    );

                chip.className=
                    "selected-chip";

                chip.innerHTML=
                    '<i class="fa-solid fa-check"></i> '
                    +
                    'Class '
                    +
                    input.value;

                selectedClasses.appendChild(
                    chip
                );

            }

        }
    );

}


classInputs.forEach(
    function(input){

        input.addEventListener(
            "change",
            updateClasses
        );

    }
);


updateClasses();


/*========================================================
FOLDER LOGIC
========================================================*/

const folder =
document.getElementById(
    "folder_name"
);

const newFolder =
document.getElementById(
    "new_folder"
);


function folderState(){

    if(
        folder.value.trim() !== ""
    ){

        newFolder.value="";

        newFolder.disabled=true;

    }
    else{

        newFolder.disabled=false;

    }


    if(
        newFolder.value.trim() !== ""
    ){

        folder.value="";

        folder.disabled=true;

    }
    else{

        folder.disabled=false;

    }

}


folder.addEventListener(
    "change",
    folderState
);


newFolder.addEventListener(
    "input",
    folderState
);


folderState();


/*========================================================
PDF REPLACE
========================================================*/

const pdf =
document.getElementById(
    "pdf"
);

const replaceArea =
document.getElementById(
    "replaceArea"
);

const replaceFile =
document.getElementById(
    "replaceFile"
);

const replaceFileName =
document.getElementById(
    "replaceFileName"
);


pdf.addEventListener(
    "change",
    function(){

        if(
            this.files.length===0
        ){

            replaceFile
                .classList
                .remove("show");

            return;

        }


        const file =
            this.files[0];


        if(
            file.type !==
            "application/pdf"
            &&
            !file.name
            .toLowerCase()
            .endsWith(".pdf")
        ){

            alert(
                "Please select a PDF file."
            );

            this.value="";

            replaceFile
                .classList
                .remove("show");

            return;

        }


        if(
            file.size >
            20*1024*1024
        ){

            alert(
                "Maximum PDF size is 20 MB."
            );

            this.value="";

            replaceFile
                .classList
                .remove("show");

            return;

        }


        replaceFileName.textContent=
            file.name;


        replaceFile
            .classList
            .add("show");

    }
);


/*========================================================
DRAG & DROP
========================================================*/

[
    "dragenter",
    "dragover"
].forEach(
    function(eventName){

        replaceArea.addEventListener(
            eventName,
            function(e){

                e.preventDefault();

                e.stopPropagation();

                replaceArea
                    .classList
                    .add("dragover");

            }
        );

    }
);


[
    "dragleave",
    "drop"
].forEach(
    function(eventName){

        replaceArea.addEventListener(
            eventName,
            function(e){

                e.preventDefault();

                e.stopPropagation();

                replaceArea
                    .classList
                    .remove("dragover");

            }
        );

    }
);


replaceArea.addEventListener(
    "drop",
    function(e){

        const files =
            e.dataTransfer.files;


        if(files.length>0){

            pdf.files=files;

            pdf.dispatchEvent(
                new Event("change")
            );

        }

    }
);


/*========================================================
UPDATE BUTTON
========================================================*/

document
.getElementById("editForm")
.addEventListener(
    "submit",
    function(){

        const btn =
            document.getElementById(
                "updateBtn"
            );


        btn.disabled=true;


        btn.innerHTML=
            '<i class="fa-solid fa-spinner fa-spin"></i>'
            +
            '&nbsp; Updating...';

    }
);


/*========================================================
DELETE MODAL
========================================================*/

function openDeleteModal(){

    document
        .getElementById("deleteModal")
        .classList
        .add("show");

    document.body.style.overflow=
        "hidden";

}


function closeDeleteModal(){

    document
        .getElementById("deleteModal")
        .classList
        .remove("show");

    document.body.style.overflow=
        "";

}


document.addEventListener(
    "keydown",
    function(e){

        if(e.key==="Escape"){

            closeDeleteModal();

        }

    }
);

</script>


</body>

</html>