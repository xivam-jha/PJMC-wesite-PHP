<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");


/*========================================================
FILTER
========================================================*/

$subject = isset($_GET['subject'])
    ? trim($_GET['subject'])
    : '';

$folder = isset($_GET['folder'])
    ? trim($_GET['folder'])
    : '';


/*========================================================
LOAD MATERIALS
========================================================
एक ही PDF अगर multiple classes में है,
तो एक ही material card दिखेगा।
========================================================*/

$sql = "
    SELECT
        MIN(id) AS id,
        file_name,
        title,
        subject,
        folder_name,
        description,
        video_link,
        MAX(created_at) AS created_at,

        GROUP_CONCAT(
            DISTINCT class
            ORDER BY CAST(class AS UNSIGNED)
            SEPARATOR ','
        ) AS classes

    FROM study_material

    WHERE 1=1
";

$params = [];


/*========================================================
SUBJECT FILTER
========================================================*/

if ($subject !== '') {

    $sql .= "
        AND subject = ?
    ";

    $params[] = $subject;
}


/*========================================================
FOLDER FILTER
========================================================*/

if ($folder !== '') {

    $sql .= "
        AND folder_name = ?
    ";

    $params[] = $folder;
}


/*========================================================
GROUP + LATEST FIRST
========================================================*/

$sql .= "

    GROUP BY
        file_name,
        title,
        subject,
        folder_name,
        description,
        video_link

    ORDER BY
        MAX(created_at) DESC

";


$stmt = $conn->prepare($sql);

$stmt->execute($params);

$materials = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*========================================================
TOTAL
========================================================*/

$totalMaterials = count($materials);


/*========================================================
PAGE TITLE
========================================================*/

$pageTitle = $subject !== ''
    ? $subject
    : 'All Study Materials';

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1"
>

<meta
    name="theme-color"
    content="#2563eb"
>

<title>
<?php echo htmlspecialchars($pageTitle); ?> - Study Material
</title>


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
GLOBAL
========================================================*/

*{
    box-sizing:border-box;
}

body{

    background:
    radial-gradient(
        circle at top left,
        rgba(13,110,253,.08),
        transparent 35%
    ),
    radial-gradient(
        circle at bottom right,
        rgba(99,102,241,.07),
        transparent 35%
    ),
    #eef3fb;

}


/*========================================================
WRAPPER
========================================================*/

.material-wrapper{

    max-width:1450px;

    margin:0 auto;

}


/*========================================================
HEADER
========================================================*/

.page-header{

    position:relative;

    overflow:hidden;

    padding:28px;

    border-radius:25px;

    color:#fff;

    background:
    linear-gradient(
        135deg,
        #0d6efd,
        #2563eb,
        #4f46e5
    );

    box-shadow:
    0 15px 40px
    rgba(37,99,235,.20);

}


.page-header::before{

    content:"";

    position:absolute;

    width:270px;
    height:270px;

    right:-100px;
    top:-160px;

    border-radius:50%;

    background:
    rgba(255,255,255,.10);

}


.page-header::after{

    content:"";

    position:absolute;

    width:160px;
    height:160px;

    left:45%;
    bottom:-110px;

    border-radius:50%;

    background:
    rgba(255,255,255,.06);

}


.page-header-content{

    position:relative;

    z-index:2;

}


.header-icon{

    width:62px;
    height:62px;

    display:flex;

    align-items:center;
    justify-content:center;

    flex-shrink:0;

    border-radius:19px;

    background:
    rgba(255,255,255,.15);

    border:
    1px solid
    rgba(255,255,255,.20);

    font-size:27px;

}


.page-title{

    margin:0;

    font-size:27px;

    font-weight:900;

}


.page-subtitle{

    margin:5px 0 0;

    font-size:12px;

    opacity:.85;

}


.back-btn{

    display:inline-flex;

    align-items:center;

    justify-content:center;

    gap:8px;

    min-height:43px;

    padding:10px 16px;

    border-radius:13px;

    color:#fff;

    background:
    rgba(255,255,255,.15);

    border:
    1px solid
    rgba(255,255,255,.25);

    text-decoration:none;

    font-size:12px;

    font-weight:800;

    transition:.25s;

}


.back-btn:hover{

    color:#fff;

    background:
    rgba(255,255,255,.25);

    transform:translateY(-2px);

}


/*========================================================
FILTER CARD
========================================================*/

.filter-card{

    margin-top:18px;

    padding:18px 20px;

    border:none;

    border-radius:18px;

    background:#fff;

    box-shadow:
    0 8px 28px
    rgba(30,60,100,.08);

}


.filter-label{

    margin-bottom:5px;

    color:#94a3b8;

    font-size:9px;

    font-weight:850;

    letter-spacing:.6px;

}


.filter-value{

    color:#1e293b;

    font-size:13px;

    font-weight:800;

}


.total-badge{

    display:inline-flex;

    align-items:center;

    gap:7px;

    padding:9px 13px;

    border-radius:11px;

    color:#1d4ed8;

    background:#eff6ff;

    font-size:11px;

    font-weight:850;

}


/*========================================================
MATERIAL GRID
========================================================*/

.material-grid{

    display:grid;

    grid-template-columns:
    repeat(3, 1fr);

    gap:18px;

    margin-top:18px;

}


/*========================================================
MATERIAL CARD
========================================================*/

.material-card{

    overflow:hidden;

    border:
    1px solid #e7edf5;

    border-radius:21px;

    background:#fff;

    box-shadow:
    0 8px 26px
    rgba(30,60,100,.07);

    transition:.28s;

}


.material-card:hover{

    transform:translateY(-5px);

    box-shadow:
    0 18px 42px
    rgba(30,60,100,.13);

}


/*========================================================
CARD TOP
========================================================*/

.material-top{

    padding:19px;

    border-bottom:
    1px solid #edf1f7;

}


.pdf-box{

    width:50px;
    height:50px;

    display:flex;

    align-items:center;
    justify-content:center;

    flex-shrink:0;

    border-radius:15px;

    color:#dc2626;

    background:#fee2e2;

    font-size:22px;

}


.material-title{

    margin:0;

    color:#172033;

    font-size:15px;

    font-weight:850;

    line-height:1.4;

    word-break:break-word;

}


.material-folder{

    margin-top:5px;

    color:#94a3b8;

    font-size:10px;

}


/*========================================================
CARD BODY
========================================================*/

.material-body{

    padding:17px 19px 19px;

}


.info-row{

    display:flex;

    flex-wrap:wrap;

    gap:6px;

    margin-bottom:14px;

}


.info-badge{

    display:inline-flex;

    align-items:center;

    gap:5px;

    padding:6px 9px;

    border-radius:8px;

    font-size:9px;

    font-weight:800;

}


.subject-badge{

    color:#1d4ed8;

    background:#eff6ff;

}


.class-badge{

    color:#047857;

    background:#ecfdf5;

}


.video-badge{

    color:#b91c1c;

    background:#fef2f2;

}


/*========================================================
DESCRIPTION
========================================================*/

.description{

    min-height:40px;

    margin-bottom:16px;

    color:#64748b;

    font-size:10px;

    line-height:1.65;

}


/*========================================================
ACTIONS
========================================================*/

.material-actions{

    display:grid;

    grid-template-columns:
    repeat(3, 1fr);

    gap:7px;

}


.action-btn{

    min-height:40px;

    display:flex;

    align-items:center;

    justify-content:center;

    gap:5px;

    border-radius:10px;

    text-decoration:none;

    font-size:10px;

    font-weight:850;

    transition:.22s;

}


.action-btn:hover{

    transform:translateY(-2px);

}


.view-btn{

    color:#047857;

    background:#ecfdf5;

}

.edit-btn{

    color:#1d4ed8;

    background:#eff6ff;

}


.edit-btn:hover{

    color:#1d4ed8;

    background:#dbeafe;

}


.delete-btn{

    color:#b91c1c;

    background:#fef2f2;

}


.delete-btn:hover{

    color:#b91c1c;

    background:#fee2e2;

}


/*========================================================
EMPTY STATE
========================================================*/

.empty-box{

    margin-top:20px;

    padding:60px 20px;

    text-align:center;

    border-radius:23px;

    background:#fff;

    box-shadow:
    0 8px 28px
    rgba(30,60,100,.07);

}


.empty-icon{

    width:75px;
    height:75px;

    margin:0 auto 15px;

    display:flex;

    align-items:center;
    justify-content:center;

    border-radius:23px;

    color:#64748b;

    background:#f1f5f9;

    font-size:30px;

}


.empty-title{

    color:#334155;

    font-size:18px;

    font-weight:850;

}


.empty-text{

    margin-top:5px;

    color:#94a3b8;

    font-size:11px;

}


/*========================================================
TABLET
========================================================*/

@media(max-width:1100px){

    .material-grid{

        grid-template-columns:
        repeat(2, 1fr);

    }

}


/*========================================================
MOBILE
========================================================*/

@media(max-width:700px){

    .page-header{

        padding:20px;

        border-radius:20px;

    }


    .header-icon{

        width:51px;
        height:51px;

        border-radius:16px;

        font-size:22px;

    }


    .page-title{

        font-size:21px;

    }


    .page-subtitle{

        font-size:10px;

    }


    .material-grid{

        grid-template-columns:1fr;

        gap:14px;

    }


    .filter-card{

        padding:15px;

        border-radius:16px;

    }


    .material-card{

        border-radius:18px;

    }

}


@media(max-width:430px){

    .material-actions{

        gap:5px;

    }


    .action-btn{

        font-size:9px;

    }

}

</style>

</head>


<body>


<?php include("../includes/sidebar.php"); ?>


<div class="main-content">


<?php include("../includes/topbar.php"); ?>


<div class="container-fluid mt-4 pb-5">


<div class="material-wrapper">


<!--====================================================
HEADER
=====================================================-->

<div class="page-header">

<div class="page-header-content">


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

<i class="fa-solid fa-folder-open"></i>

</div>


<div>

<h1 class="page-title">

<?php

echo htmlspecialchars(
    $pageTitle
);

?>

</h1>


<p class="page-subtitle">

Study Material Management

</p>

</div>


</div>


<a
href="index.php"
class="back-btn"
>

<i class="fa-solid fa-arrow-left"></i>

Back

</a>


</div>


</div>

</div>


<!--====================================================
FILTER
=====================================================-->

<div class="filter-card">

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

<div class="filter-label">

CURRENT LOCATION

</div>


<div class="filter-value">

<i class="fa-solid fa-book text-primary"></i>

<?php

if($subject !== ''){

    echo htmlspecialchars(
        $subject
    );

}else{

    echo "All Subjects";

}


if($folder !== ''){

    echo
    " &nbsp; / &nbsp; ";


    echo
    '<i class="fa-solid fa-folder text-warning"></i> '
    .
    htmlspecialchars(
        $folder
    );

}

?>

</div>

</div>


<div class="total-badge">

<i class="fa-solid fa-layer-group"></i>

<?php echo $totalMaterials; ?>

Materials

</div>


</div>

</div>


<!--====================================================
MATERIALS
=====================================================-->

<?php

if($totalMaterials > 0){

?>


<div class="material-grid">


<?php

foreach($materials as $row){


    $classes = [];


    if(
        !empty(
            $row['classes']
        )
    ){

        $classes =
            array_filter(
                array_map(
                    'trim',
                    explode(
                        ',',
                        $row['classes']
                    )
                )
            );

    }


    $description =
        trim(
            $row['description']
            ??
            ''
        );


    if(
        strlen($description) > 120
    ){

        $description =
            substr(
                $description,
                0,
                120
            )
            . "...";

    }

?>


<div class="material-card">


<!--==================================================
CARD TOP
===================================================-->

<div class="material-top">


<div
class="
d-flex
align-items-center
gap-3
"
>


<div class="pdf-box">

<i class="fa-solid fa-file-pdf"></i>

</div>


<div style="min-width:0;">


<h3 class="material-title">

<?php

echo htmlspecialchars(
    $row['title']
);

?>

</h3>


<div class="material-folder">

<i class="fa-solid fa-folder"></i>

<?php

if(
    !empty(
        $row['folder_name']
    )
){

    echo htmlspecialchars(
        $row['folder_name']
    );

}else{

    echo "No Folder";

}

?>

</div>


</div>

</div>

</div>


<!--==================================================
CARD BODY
===================================================-->

<div class="material-body">


<div class="info-row">


<span class="info-badge subject-badge">

<i class="fa-solid fa-book"></i>

<?php

echo htmlspecialchars(
    $row['subject']
);

?>

</span>


<?php

foreach($classes as $class){

?>

<span class="info-badge class-badge">

<i class="fa-solid fa-graduation-cap"></i>

Class

<?php

echo htmlspecialchars(
    $class
);

?>

</span>

<?php

}


if(
    !empty(
        trim(
            $row['video_link']
            ??
            ''
        )
    )
){

?>

<span class="info-badge video-badge">

<i class="fa-brands fa-youtube"></i>

Video

</span>

<?php

}

?>

</div>


<!--==================================================
DESCRIPTION
===================================================-->

<div class="description">

<?php

if($description !== ''){

    echo nl2br(
        htmlspecialchars(
            $description
        )
    );

}else{

?>

<span class="text-muted">

No description available.

</span>

<?php

}

?>

</div>


<!--==================================================
ACTIONS
===================================================-->

<div class="material-actions">


<!-- VIEW
     IMPORTANT:
     materials.php और view.php
     दोनों admin/study में हैं।
-->


<!-- EDIT -->

<a
href="edit.php?id=<?php
echo (int)$row['id'];
?>"
class="action-btn edit-btn"
>

<i class="fa-solid fa-pen"></i>

Edit

</a>


<!-- DELETE -->

<a
href="delete.php?id=<?php
echo (int)$row['id'];
?>"
class="action-btn delete-btn"
>

<i class="fa-solid fa-trash"></i>

Delete

</a>


</div>


</div>

</div>


<?php

}

?>


</div>


<?php

}else{

?>


<!--====================================================
EMPTY
=====================================================-->

<div class="empty-box">


<div class="empty-icon">

<i class="fa-solid fa-folder-open"></i>

</div>


<div class="empty-title">

No Study Material Found

</div>


<div class="empty-text">

इस Subject / Folder में अभी कोई material उपलब्ध नहीं है।

</div>


<a
href="upload.php<?php

if($subject !== ''){

    echo
    "?subject="
    .
    urlencode($subject);

}

?>"
class="btn btn-primary mt-3"
>

<i class="fa-solid fa-cloud-arrow-up"></i>

Upload Material

</a>


</div>


<?php

}

?>


</div>

</div>

</div>


<script
src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>


</body>

</html>