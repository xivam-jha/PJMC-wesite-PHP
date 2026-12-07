<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

session_start();

if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

/* ==========================
   All Students Albums Only
   Personal albums are managed
   separately from the card below.
   ========================== */

$albums=$conn->query("
SELECT
*
FROM gallery_albums
WHERE visibility IN ('all','private')
ORDER BY display_order ASC, id ASC
");

try{
    $personalAlbumCountStmt=$conn->query("
        SELECT COUNT(*)
        FROM gallery_albums
        WHERE visibility='student'
    ");
    $personalAlbumCount=(int)$personalAlbumCountStmt->fetchColumn();
}catch(Throwable $e){
    $personalAlbumCount=0;
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>Gallery Management</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link rel="stylesheet" href="../assets/css/admin.css">

<style>
:root{
    --gallery-primary:#2563eb;
    --gallery-primary-dark:#1d4ed8;
    --gallery-bg:#f5f7fb;
    --gallery-card:#ffffff;
    --gallery-text:#172033;
    --gallery-muted:#64748b;
    --gallery-border:#e7ebf3;
}

body{
    background:var(--gallery-bg);
}

.gallery-page{
    padding-bottom:40px;
}

.gallery-hero{
    position:relative;
    overflow:hidden;
    border:none;
    border-radius:24px;
    background:
        radial-gradient(circle at 90% 10%,rgba(255,255,255,.20),transparent 28%),
        linear-gradient(135deg,#1d4ed8 0%,#2563eb 55%,#3b82f6 100%);
    color:#fff;
    box-shadow:0 18px 45px rgba(37,99,235,.18);
}

.gallery-hero:after{
    content:"";
    position:absolute;
    right:-60px;
    bottom:-90px;
    width:220px;
    height:220px;
    border-radius:50%;
    background:rgba(255,255,255,.08);
}

.gallery-hero .hero-icon{
    width:58px;
    height:58px;
    border-radius:17px;
    display:flex;
    align-items:center;
    justify-content:center;
    background:rgba(255,255,255,.16);
    border:1px solid rgba(255,255,255,.20);
    font-size:25px;
    flex:0 0 auto;
}

.gallery-hero h3{
    font-size:clamp(23px,4vw,31px);
    font-weight:800;
    letter-spacing:-.3px;
}

.gallery-hero p{
    color:rgba(255,255,255,.82);
}

.hero-actions{
    display:flex;
    gap:10px;
    flex-wrap:wrap;
    position:relative;
    z-index:2;
}

.hero-actions .btn{
    border-radius:13px;
    min-height:44px;
    font-weight:700;
    padding:10px 15px;
}

.hero-actions .btn-light{
    color:#1d4ed8;
}

.management-card{
    border:1px solid var(--gallery-border);
    border-radius:22px;
    background:var(--gallery-card);
    box-shadow:0 12px 35px rgba(15,23,42,.06);
    overflow:hidden;
}

.management-card .card-body{
    padding:22px;
}

.management-icon{
    width:58px;
    height:58px;
    border-radius:16px;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:24px;
    background:#eef4ff;
    color:var(--gallery-primary);
    flex:0 0 auto;
}

.management-card h4{
    font-weight:800;
    color:var(--gallery-text);
}

.management-card p{
    color:var(--gallery-muted);
}

.management-card .count{
    font-size:28px;
    font-weight:800;
    line-height:1;
}

.management-card .btn{
    min-height:44px;
    border-radius:13px;
    font-weight:700;
}

.album-section-head{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    margin-bottom:16px;
}

.album-section-head h4{
    margin:0;
    font-weight:800;
    color:var(--gallery-text);
}

.album-section-head .badge{
    border-radius:10px;
    padding:7px 10px;
}

.album-card{
    position:relative;
    border:1px solid var(--gallery-border);
    border-radius:20px;
    overflow:hidden;
    background:var(--gallery-card);
    box-shadow:0 10px 28px rgba(15,23,42,.06);
    transition:transform .22s ease,box-shadow .22s ease;
    height:100%;
    min-height:0;
    display:flex;
    flex-direction:column;
}

.album-card:hover{
    transform:translateY(-4px);
    box-shadow:0 18px 38px rgba(15,23,42,.10);
}

.album-cover-wrap{
    position:relative;
    background:#eef2f7;
    overflow:hidden;
}

.album-cover{
    height:230px;
    object-fit:cover;
    width:100%;
    display:block;
    background:#eef2f7;
}

.album-order-badge{
    position:absolute;
    top:12px;
    left:12px;
    z-index:5;
    min-width:40px;
    text-align:center;
    font-weight:800;
    border-radius:11px;
    padding:7px 9px;
    box-shadow:0 6px 15px rgba(0,0,0,.14);
}

.album-card .card-body{
    padding:18px;
}

.album-title{
    font-size:19px;
    font-weight:800;
    color:var(--gallery-text);
    line-height:1.3;
    margin:0;
}

.album-meta{
    display:flex;
    gap:7px;
    flex-wrap:wrap;
}

.album-meta .badge{
    border-radius:9px;
    padding:7px 9px;
}

.album-stats{
    margin-top:14px;
}

.album-stat{
    border:1px solid var(--gallery-border);
    border-radius:13px;
    padding:10px 8px;
    background:#fafbfe;
}

.album-stat i{
    font-size:16px;
}

.album-stat strong{
    display:block;
    font-size:17px;
    margin-top:3px;
    color:var(--gallery-text);
}

.album-stat small{
    color:var(--gallery-muted);
}

.album-actions{
    display:grid;
    gap:9px;
    margin-top:15px;
}

.album-actions .btn{
    min-height:43px;
    border-radius:12px;
    font-weight:700;
}

.album-edit-row{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:9px;
}

.order-input-row{
    margin-top:14px;
}

.order-label{
    display:block;
    margin-bottom:6px;
    font-size:12px;
    font-weight:800;
    color:var(--gallery-muted);
}

.album-order-input{
    width:100%;
    min-height:44px;
    border-radius:12px;
    border:1px solid var(--gallery-border);
    font-weight:800;
    font-size:16px;
    text-align:center;
    color:var(--gallery-text);
    background:#fff;
}

.album-order-input:focus{
    border-color:#93b4ff;
    box-shadow:0 0 0 .2rem rgba(37,99,235,.10);
}


.order-panel{
    margin-top:3px;
    padding:12px 14px;
    border-radius:14px;
    background:#f8fbff;
    border:1px dashed #b9cdf6;
}

.order-panel .btn{
    min-height:44px;
    border-radius:12px;
    font-weight:700;
}

.order-help{
    margin:8px 2px 0;
    color:var(--gallery-muted);
    font-size:12px;
    line-height:1.5;
}

@media (max-width: 991.98px){
    .gallery-page{
        padding-left:2px;
        padding-right:2px;
    }

    .gallery-hero{
        border-radius:20px;
    }

    .album-cover{
        height:220px;
    }
}

@media (max-width: 767.98px){
    .container-fluid.mt-4{
        margin-top:14px !important;
        padding-left:12px;
        padding-right:12px;
    }

    .gallery-hero .card-body{
        padding:18px;
    }

    .gallery-hero h3{
        font-size:24px;
    }

    .gallery-hero .hero-icon{
        width:52px;
        height:52px;
        border-radius:15px;
        font-size:22px;
    }

    .hero-actions{
        width:100%;
        margin-top:4px;
    }

    .hero-actions .btn{
        flex:1 1 calc(50% - 5px);
        min-width:0;
    }

    .management-card .card-body{
        padding:18px;
    }

    .management-card .d-flex.justify-content-between{
        align-items:stretch !important;
    }

    .management-card .d-flex.align-items-center.gap-3{
        align-items:flex-start !important;
    }

    .management-card .d-flex.align-items-center.gap-3:last-child{
        width:100%;
        margin-top:4px;
    }

    .management-card .d-flex.align-items-center.gap-3:last-child .btn{
        width:100%;
    }

    .album-section-head{
        align-items:flex-start;
    }

    .album-section-head h4{
        font-size:20px;
    }

    .album-cover{
        height:205px;
    }

    .album-card .card-body{
        padding:16px;
    }

    .album-title{
        font-size:18px;
    }

    .album-description{
        min-height:auto;
    }

    .album-edit-row{
        grid-template-columns:1fr 1fr;
    }

    #allAlbumsSortable{
        margin-left:-3px;
        margin-right:-3px;
    }
.order-panel{
        padding:10px 12px;
    }
}

@media (max-width: 420px){
    .hero-actions .btn{
        flex-basis:100%;
    }

    .album-edit-row{
        grid-template-columns:1fr;
    }

    .album-cover{
        height:195px;
    }

    .album-order-badge{
        top:10px;
        left:10px;
        min-width:37px;
        padding:6px 8px;
    }
}

/* ==========================
   Clean 2-Column Album Grid
   ========================== */

#allAlbumsSortable.album-grid{
    display:grid !important;
    grid-template-columns:repeat(2,minmax(0,1fr)) !important;
    gap:18px !important;
    width:100% !important;
    margin:0 !important;
    padding:0 !important;
    align-items:stretch !important;
}

#allAlbumsSortable.album-grid > .album-sort-item{
    display:flex !important;
    width:100% !important;
    min-width:0 !important;
    margin:0 !important;
    padding:0 !important;
    align-self:stretch !important;
}

#allAlbumsSortable.album-grid .album-card{
    width:100% !important;
    height:100% !important;
    min-height:0 !important;
}

/* Equal card structure */
#allAlbumsSortable.album-grid .album-card{
    display:flex;
    flex-direction:column;
}

#allAlbumsSortable.album-grid .album-card .card-body{
    display:flex;
    flex-direction:column;
    flex:1 1 auto;
}

#allAlbumsSortable.album-grid .album-actions{
    margin-top:auto;
}

/* The image has one fixed height so source image dimensions do not change
   the shape of the cards. */
#allAlbumsSortable.album-grid .album-cover{
    width:100%;
    height:220px !important;
    object-fit:cover;
    display:block;
}

@media (max-width:767.98px){

    #allAlbumsSortable.album-grid{
        grid-template-columns:repeat(2,minmax(0,1fr)) !important;
        gap:10px !important;
    }

    #allAlbumsSortable.album-grid .album-cover{
        height:150px !important;
    }

    #allAlbumsSortable.album-grid .album-card .card-body{
        padding:10px !important;
    }

    #allAlbumsSortable.album-grid .album-title{
        font-size:14px !important;
        line-height:1.25 !important;
    }

    #allAlbumsSortable.album-grid .album-meta{
        gap:5px;
        margin-bottom:7px !important;
    }

    #allAlbumsSortable.album-grid .album-meta .badge{
        font-size:9px;
        padding:4px 5px;
    }

    #allAlbumsSortable.album-grid .album-stats{
        margin-top:8px !important;
    }

    #allAlbumsSortable.album-grid .album-stat{
        padding:6px 3px !important;
        border-radius:9px;
    }

    #allAlbumsSortable.album-grid .album-stat b{
        font-size:13px;
    }

    #allAlbumsSortable.album-grid .album-stat small{
        font-size:8px;
    }

    #allAlbumsSortable.album-grid .album-actions{
        gap:6px;
        margin-top:10px;
    }

    #allAlbumsSortable.album-grid .album-actions .btn{
        width:100%;
        min-height:37px;
        padding:7px 4px;
        font-size:10px;
        border-radius:9px;
    }

    #allAlbumsSortable.album-grid .album-order-badge{
        top:6px;
        left:6px;
        min-width:30px;
        padding:4px 6px;
        font-size:10px;
        border-radius:8px;
    }
}

@media (max-width:420px){

    #allAlbumsSortable.album-grid{
        gap:8px !important;
    }

    #allAlbumsSortable.album-grid .album-cover{
        height:135px !important;
    }

    #allAlbumsSortable.album-grid .album-card .card-body{
        padding:9px !important;
    }

    #allAlbumsSortable.album-grid .album-title{
        font-size:13px !important;
    }
}

/* Prevent the gallery section from creating an artificial full-screen height. */
.main-content.gallery-main-content{
    min-height:0 !important;
    height:auto !important;
    padding-bottom:0 !important;
}

.gallery-page{
    min-height:0 !important;
    height:auto !important;
    padding-bottom:10px !important;
}

/* ==========================
   Action Modal
   ========================== */

/* Action modal: always centered in the viewport. */
#albumActionModal{
    position:fixed !important;
    top:0 !important;
    left:0 !important;
    right:0 !important;
    bottom:0 !important;
    width:100vw !important;
    height:100vh !important;
    margin:0 !important;
    padding:0 !important;
    z-index:99999 !important;
    overflow:hidden !important;
}

#albumActionModal.show{
    display:block !important;
}

#albumActionModal .modal-dialog{
    position:relative !important;
    width:100% !important;
    max-width:380px !important;
    height:100% !important;
    min-height:100% !important;
    margin:0 auto !important;
    padding:14px !important;
    display:flex !important;
    align-items:center !important;
    justify-content:center !important;
    transform:none !important;
}

#albumActionModal .modal-content{
    width:100% !important;
    max-height:calc(100vh - 28px) !important;
    overflow-y:auto !important;
    margin:0 !important;
}

.premium-action-modal .modal-dialog{
    max-width:380px;
}

/* Final Bootstrap isolation for album grid */


/* ==========================
   Final: 2 Albums Per Row
   ========================== */

#allAlbumsSortable,
#allAlbumsSortable.row{
    display:grid !important;
    grid-template-columns:repeat(2,minmax(0,1fr)) !important;
    grid-auto-flow:row !important;
    gap:18px !important;
    width:100% !important;
    margin:0 !important;
    padding:0 !important;
    align-items:start !important;
}

#allAlbumsSortable > .album-sort-item{
    display:block !important;
    width:100% !important;
    max-width:none !important;
    min-width:0 !important;
    margin:0 !important;
    padding:0 !important;
    float:none !important;
    flex:none !important;
    flex-basis:auto !important;
    align-self:start !important;
}

#allAlbumsSortable > .album-sort-item .album-card{
    width:100% !important;
    height:auto !important;
    min-height:0 !important;
}

#allAlbumsSortable > .album-sort-item .modal{
    /* Modals stay hidden until opened and do not participate in grid sizing. */
    position:fixed;
}

@media (max-width:767.98px){
    #allAlbumsSortable,
    #allAlbumsSortable.row{
        grid-template-columns:repeat(2,minmax(0,1fr)) !important;
        gap:10px !important;
    }

    #allAlbumsSortable .album-cover{
        height:150px !important;
    }

    #allAlbumsSortable .album-card .card-body{
        padding:10px !important;
    }

    #allAlbumsSortable .album-title{
        font-size:14px !important;
        line-height:1.25 !important;
    }

    #allAlbumsSortable .album-actions .btn{
        width:100% !important;
    }
}

@media (max-width:420px){
    #allAlbumsSortable{
        gap:8px !important;
    }

    #allAlbumsSortable .album-cover{
        height:135px !important;
    }

    #allAlbumsSortable .album-card .card-body{
        padding:9px !important;
    }

    #allAlbumsSortable .album-title{
        font-size:13px !important;
    }
}


/* ==========================
   Equal Album Card Heights
   ========================== */

.album-item{
    display:flex !important;
    align-items:stretch !important;
}

.album-item > .album-card{
    width:100%;
}

.album-card .card-body{
    display:flex;
    flex-direction:column;
    flex:1 1 auto;
}

.album-card .album-actions{
    margin-top:auto;
}

@media (max-width:767.98px){
    .album-cover{
        height:150px !important;
        flex:0 0 150px;
    }

    .album-card .card-body{
        min-height:245px;
    }
}

@media (max-width:420px){
    .album-cover{
        height:135px !important;
        flex-basis:135px;
    }

    .album-card .card-body{
        min-height:225px;
    }
}

</style>

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content gallery-main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid mt-4 gallery-page">

<div class="gallery-hero card mb-4">
    <div class="card-body p-4">
        <div class="d-flex align-items-center gap-3 position-relative" style="z-index:2;">
            <div class="hero-icon">
                <i class="fa-solid fa-photo-film"></i>
            </div>

            <div class="flex-grow-1">
                <h3 class="mb-1">Gallery Management</h3>
                <p class="mb-0">Albums, photos और videos को आसानी से manage करें।</p>
            </div>
        </div>

        <div class="hero-actions mt-3">
            <a href="gallery_views.php" class="btn btn-light">
                <i class="fa-solid fa-chart-line me-1"></i>
                Gallery Views
            </a>

            <a href="add_album.php" class="btn btn-light">
                <i class="fa-solid fa-plus me-1"></i>
                Create Album
            </a>
        </div>
    </div>
</div>

<!-- ==========================================
     Personal Albums Management Card
     ========================================== -->

<div class="card management-card mb-4">

<div class="card-body p-4">

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

<div class="d-flex align-items-center gap-3">

<div class="management-icon">

<i class="fa-solid fa-user-lock"></i>

</div>

<div>

<h4 class="mb-1">Personal Albums</h4>

<p class="text-muted mb-0">

Students के हिसाब से personal albums को manage करें।

</p>

</div>

</div>

<div class="d-flex align-items-center gap-3">

<div class="text-end d-none d-sm-block">

<div class="count text-primary"><?php echo $personalAlbumCount; ?></div>

<small class="text-muted">Personal Albums</small>

</div>

<a
href="personal_students.php"
class="btn btn-primary">

<i class="fa-solid fa-users"></i>

Open Students

</a>

</div>

</div>

</div>

</div>

<!-- ==========================================
     All Students Albums
     ========================================== -->

<div class="d-flex justify-content-between align-items-center mb-3">

<h4 class="mb-0">

<i class="fa-solid fa-globe text-success"></i>

All Students Albums

</h4>

<span class="badge bg-success">Public</span>

</div>

<div id="allAlbumsSortable" class="album-grid">

<?php $albumOrderNumber=0; ?>
<?php while($album=$albums->fetch(PDO::FETCH_ASSOC)){ $albumOrderNumber++; ?>

<div class="album-sort-item" data-album-id="<?php echo (int)$album['id']; ?>">

<div class="card album-card position-relative">

<span class="badge bg-dark album-order-badge">#<?php echo $albumOrderNumber; ?></span>

<?php

$cover="https://placehold.co/600x400?text=No+Image";

if(!empty($album['cover_image'])){

$cover="../../uploads/gallery/".$album['cover_image'];

}

?>

<div class="album-cover-wrap">
    <img
        src="<?php echo htmlspecialchars($cover); ?>"
        class="album-cover"
        alt="Album Cover"
    >
</div>

<div class="card-body">

<div class="d-flex justify-content-between">

<h5 class="album-title">

<?php echo htmlspecialchars($album['title']); ?>

</h5>

<?php if(($album['visibility'] ?? '') === 'private'){ ?>

<span class="badge bg-warning text-dark">

Private

</span>

<?php }else{ ?>

<span class="badge bg-success">

All Students

</span>

<?php } ?>

</div>

<div class="album-meta mb-2">

<span class="badge bg-secondary">

<?php echo htmlspecialchars($album['category']); ?>

</span>

<?php if(!empty($album['event_date'])){ ?>

<span class="badge bg-success">

<?php echo date("d M Y",strtotime($album['event_date'])); ?>

</span>

<?php } ?>

</div>

<?php

/* ==========================
   Photo Count
   ========================== */

$photoCount=$conn->prepare("
SELECT COUNT(*)
FROM gallery_files
WHERE album_id=?
AND file_type='photo'
");

$photoCount->execute([$album['id']]);

$totalPhotos=$photoCount->fetchColumn();

/* ==========================
   Video Count
   ========================== */

$videoCount=$conn->prepare("
SELECT COUNT(*)
FROM gallery_files
WHERE album_id=?
AND file_type='video'
");

$videoCount->execute([$album['id']]);

$totalVideos=$videoCount->fetchColumn();

?>

<div class="row text-center g-2 album-stats">

<div class="col-6">

<div class="album-stat">

<i class="fa-solid fa-image text-primary"></i>

<br>

<b><?php echo $totalPhotos; ?></b>

<br>

<small>Photos</small>

</div>

</div>

<div class="col-6">

<div class="album-stat">

<i class="fa-solid fa-video text-danger"></i>

<br>

<b><?php echo $totalVideos; ?></b>

<br>

<small>Videos</small>

</div>

</div>

</div>

<div class="album-actions">

<a
    href="view_album.php?id=<?php echo (int)$album['id']; ?>"
    class="btn btn-primary">
    <i class="fa-solid fa-eye"></i>
    View Album
</a>

<button
type="button"
class="btn btn-dark action-trigger"
data-album-id="<?php echo (int)$album['id']; ?>"
data-album-title="<?php echo htmlspecialchars($album['title'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
data-album-order="<?php echo (int)$albumOrderNumber; ?>"
data-edit-url="edit_album.php?id=<?php echo (int)$album['id']; ?>"
data-delete-url="delete_album.php?id=<?php echo (int)$album['id']; ?>">

<i class="fa-solid fa-sliders"></i>

Action

</button>

</div>



</div>

<?php } ?>

</div>




</div>

</div>


<!-- ==========================
     Shared Album Action Modal
     ========================== -->
<div class="modal fade" id="albumActionModal" tabindex="-1" aria-hidden="true">

<div class="modal-dialog modal-dialog-centered modal-sm">

<div class="modal-content premium-action-modal">

<div class="modal-header">

<div>
<h5 class="modal-title">Album Action</h5>
<div class="small text-muted" id="actionAlbumTitle"></div>
</div>

<button
type="button"
class="btn-close"
data-bs-dismiss="modal"
aria-label="Close">
</button>

</div>

<div class="modal-body">

<a
href="#"
id="actionEditBtn"
class="btn btn-warning modal-action-btn">

<i class="fa-solid fa-pen"></i>

Edit Album

</a>

<div class="modal-order-box">

<label for="actionOrderInput">
Order Number
</label>

<input
type="number"
min="1"
step="1"
id="actionOrderInput"
class="form-control album-order-input"
inputmode="numeric"
autocomplete="off">

<div class="small text-muted mt-2">
इस album की display position का number डालें।
</div>

<button
type="button"
id="actionSaveOrderBtn"
class="btn btn-primary w-100 mt-3">

<i class="fa-solid fa-floppy-disk"></i>

Save Order Number

</button>

<div
id="actionOrderMessage"
class="small mt-2 text-center">
</div>

</div>

<button
type="button"
class="btn btn-danger modal-action-btn"
id="actionDeleteBtn">

<i class="fa-solid fa-trash"></i>

Delete Album

</button>

</div>

</div>

</div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
(function(){

const container=document.getElementById('allAlbumsSortable');
const actionTitle=document.getElementById('actionAlbumTitle');
const actionOrderInput=document.getElementById('actionOrderInput');
const actionEditBtn=document.getElementById('actionEditBtn');
const actionDeleteBtn=document.getElementById('actionDeleteBtn');
const actionSaveOrderBtn=document.getElementById('actionSaveOrderBtn');
const actionOrderMessage=document.getElementById('actionOrderMessage');

let activeActionButton=null;
let activeAlbumId=0;

if(!container){
    return;
}

const actionModalElement=document.getElementById('albumActionModal');

/* Move modal directly under <body> so transformed/scrolling gallery parents
   cannot change its fixed positioning. */
if(actionModalElement && actionModalElement.parentElement !== document.body){
    document.body.appendChild(actionModalElement);
}

const actionModal =
    (typeof bootstrap !== 'undefined' && actionModalElement)
    ? bootstrap.Modal.getOrCreateInstance(actionModalElement)
    : null;

function albumItems(){
    return [...container.querySelectorAll('.album-sort-item')];
}

function getOrderValues(){

    const values={};

    albumItems().forEach(function(item){

        const button=item.querySelector('.action-trigger');
        const id=parseInt(item.dataset.albumId,10);

        if(button && Number.isInteger(id)){

            const value=parseInt(button.dataset.albumOrder,10);

            values[id]=
                Number.isInteger(value) && value>0
                ? value
                : 0;
        }

    });

    return values;
}

function buildOrder(values){

    const used={};
    const order=[];
    let invalid=false;

    albumItems().forEach(function(item){

        const id=parseInt(item.dataset.albumId,10);
        const value=parseInt(values[id],10);

        if(
            !Number.isInteger(id) ||
            !Number.isInteger(value) ||
            value<1 ||
            used[value]
        ){
            invalid=true;
            return;
        }

        used[value]=true;

        order.push({
            id:id,
            display_order:value
        });

    });

    return {
        invalid:invalid,
        order:order
    };
}

function saveOrder(order, button, message){

    if(button){
        button.disabled=true;
    }

    if(message){
        message.textContent='Saving...';
        message.className='small mt-2 text-muted text-center';
    }

    fetch('update_album_order.php',{
        method:'POST',
        headers:{
            'Content-Type':
            'application/x-www-form-urlencoded;charset=UTF-8'
        },
        body:'order='+encodeURIComponent(JSON.stringify(order))
    })
    .then(function(response){
        return response.json();
    })
    .then(function(data){

        if(message){

            message.textContent=
                data.message ||
                (data.success
                    ? 'Saved successfully.'
                    : 'Save failed.'
                );

            message.className=
                'small mt-2 text-center '+
                (data.success
                    ? 'text-success'
                    : 'text-danger'
                );
        }

        if(data.success){

            setTimeout(function(){
                window.location.reload();
            },700);

        }

    })
    .catch(function(){

        if(message){
            message.textContent='Album order save failed.';
            message.className='small mt-2 text-danger text-center';
        }

    })
    .finally(function(){

        if(button){
            button.disabled=false;
        }

    });

}

/* ==========================
   Action Modal: Open
   ========================== */

document.addEventListener('click',function(event){

    const button=event.target.closest('.action-trigger');

    if(!button){
        return;
    }

    event.preventDefault();
    event.stopPropagation();

    activeActionButton=button;
    activeAlbumId=parseInt(button.dataset.albumId,10) || 0;

    actionTitle.textContent=
        button.dataset.albumTitle || 'Album';

    actionOrderInput.value=
        parseInt(button.dataset.albumOrder,10) || 1;

    actionOrderInput.classList.remove('is-invalid');

    actionOrderMessage.textContent='';
    actionOrderMessage.className='small mt-2 text-center';

    actionEditBtn.href=
        button.dataset.editUrl || '#';

    actionDeleteBtn.dataset.deleteUrl=
        button.dataset.deleteUrl || '';

    if(actionModal){
        actionModal.show();
    }

});

/* ==========================
   Action Modal: Save Order
   ========================== */

actionSaveOrderBtn.addEventListener('click',function(){

    if(!activeActionButton || !activeAlbumId){
        return;
    }

    const newOrder=parseInt(actionOrderInput.value,10);

    if(!Number.isInteger(newOrder) || newOrder<1){

        actionOrderInput.classList.add('is-invalid');

        actionOrderMessage.textContent=
            'सही Order Number डालें।';

        actionOrderMessage.className=
            'small mt-2 text-danger text-center';

        return;
    }

    const values=getOrderValues();

    values[activeAlbumId]=newOrder;

    const result=buildOrder(values);

    if(
        result.invalid ||
        result.order.length!==albumItems().length
    ){

        actionOrderInput.classList.add('is-invalid');

        actionOrderMessage.textContent=
            'हर album का अलग और सही Order Number होना चाहिए।';

        actionOrderMessage.className=
            'small mt-2 text-danger text-center';

        return;
    }

    actionOrderInput.classList.remove('is-invalid');

    /* Update the selected album state before sending. */
    activeActionButton.dataset.albumOrder=
        String(newOrder);

    saveOrder(
        result.order,
        actionSaveOrderBtn,
        actionOrderMessage
    );

});

/* ==========================
   Action Modal: Delete
   ========================== */

actionDeleteBtn.addEventListener('click',function(){

    const deleteUrl=this.dataset.deleteUrl;

    if(!deleteUrl){
        return;
    }

    if(!confirm('Delete this album?')){
        return;
    }

    window.location.href=deleteUrl;

});


})();
</script>

</body>

</html>
