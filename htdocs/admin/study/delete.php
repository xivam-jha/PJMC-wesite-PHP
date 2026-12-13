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

if($id <= 0){
    die("Invalid Material ID");
}


/*========================================================
LOAD MATERIAL
========================================================*/

$stmt = $conn->prepare("
    SELECT *
    FROM study_material
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$id]);

$data = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$data){
    die("Study Material Not Found");
}


/*========================================================
MATERIAL DATA
========================================================*/

$title = $data['title'] ?? 'Study Material';

$subject = $data['subject'] ?? '';

$folder = $data['folder_name'] ?? '';

$fileName = $data['file_name'] ?? '';


/*========================================================
LOAD ALL CLASSES OF THIS FILE
========================================================*/

$classStmt = $conn->prepare("
    SELECT DISTINCT class
    FROM study_material
    WHERE file_name = ?
    ORDER BY CAST(class AS UNSIGNED)
");

$classStmt->execute([
    $fileName
]);

$classes = [];

while($row = $classStmt->fetch(PDO::FETCH_ASSOC)){

    $classes[] = $row['class'];

}


/*========================================================
ACTUAL DELETE
========================================================
केवल confirm=1 होने पर चलेगा।
========================================================*/

if(
    isset($_GET['confirm'])
    &&
    $_GET['confirm'] === '1'
){

    try{

        /*
        ====================================================
        DELETE PDF
        ====================================================
        */

        if($fileName !== ''){

            $filePath =
                "../../uploads/study/"
                . $fileName;

            if(
                file_exists($filePath)
            ){

                unlink($filePath);

            }

        }


        /*
        ====================================================
        DELETE ALL CLASS RECORDS
        ====================================================
        */

        $delete = $conn->prepare("
            DELETE FROM study_material
            WHERE file_name = ?
        ");

        $delete->execute([
            $fileName
        ]);


        /*
        ====================================================
        REDIRECT
        ====================================================
        */

        header(
            "Location:materials.php?subject="
            . urlencode($subject)
            . "&folder="
            . urlencode($folder)
        );

        exit;


    }catch(Throwable $e){

        die(
            "Unable to delete material: "
            .
            htmlspecialchars(
                $e->getMessage()
            )
        );

    }

}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
name="viewport"
content="width=device-width,initial-scale=1"
>

<title>
Delete Study Material
</title>


<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet"
>


<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>


<style>

/*========================================================
BODY
========================================================*/

*{
    box-sizing:border-box;
}

body{

    min-height:100vh;

    margin:0;

    display:flex;

    align-items:center;

    justify-content:center;

    padding:20px;

    background:
    radial-gradient(
        circle at top left,
        rgba(220,38,38,.12),
        transparent 35%
    ),
    radial-gradient(
        circle at bottom right,
        rgba(249,115,22,.10),
        transparent 35%
    ),
    #eef3fb;

}


/*========================================================
OVERLAY
========================================================*/

.delete-page{

    position:fixed;

    inset:0;

    display:flex;

    align-items:center;

    justify-content:center;

    padding:20px;

    background:
    rgba(15,23,42,.30);

    backdrop-filter:blur(7px);

}


/*========================================================
MODAL
========================================================*/

.delete-modal{

    position:relative;

    width:100%;

    max-width:480px;

    padding:30px;

    border-radius:28px;

    background:#fff;

    box-shadow:
    0 35px 90px
    rgba(15,23,42,.25);

    animation:
    modalIn .30s ease;

}


@keyframes modalIn{

    from{

        opacity:0;

        transform:
        translateY(25px)
        scale(.94);

    }

    to{

        opacity:1;

        transform:
        translateY(0)
        scale(1);

    }

}


/*========================================================
CLOSE
========================================================*/

.close-btn{

    position:absolute;

    top:15px;

    right:15px;

    width:40px;

    height:40px;

    display:flex;

    align-items:center;

    justify-content:center;

    border:none;

    border-radius:12px;

    color:#64748b;

    background:#f1f5f9;

    text-decoration:none;

    transition:.25s;

}


.close-btn:hover{

    color:#dc2626;

    background:#fee2e2;

    transform:rotate(90deg);

}


/*========================================================
WARNING ICON
========================================================*/

.warning-icon{

    width:82px;

    height:82px;

    margin:5px auto 20px;

    display:flex;

    align-items:center;

    justify-content:center;

    border-radius:27px;

    color:#dc2626;

    background:
    linear-gradient(
        145deg,
        #fee2e2,
        #fff1f2
    );

    font-size:34px;

    box-shadow:
    0 12px 28px
    rgba(220,38,38,.14);

}


/*========================================================
TITLE
========================================================*/

.delete-title{

    margin:0;

    text-align:center;

    color:#172033;

    font-size:24px;

    font-weight:900;

}


.delete-subtitle{

    margin:9px 0 22px;

    text-align:center;

    color:#64748b;

    font-size:13px;

    line-height:1.65;

}


/*========================================================
MATERIAL PREVIEW
========================================================*/

.material-preview{

    display:flex;

    align-items:center;

    gap:13px;

    padding:15px;

    border-radius:17px;

    border:1px solid #e2e8f0;

    background:#f8fafc;

}


.material-icon{

    width:50px;

    height:50px;

    flex-shrink:0;

    display:flex;

    align-items:center;

    justify-content:center;

    border-radius:15px;

    color:#dc2626;

    background:#fee2e2;

    font-size:21px;

}


.material-details{

    min-width:0;

}


.material-title{

    overflow:hidden;

    text-overflow:ellipsis;

    white-space:nowrap;

    color:#1e293b;

    font-size:13px;

    font-weight:850;

}


.material-info{

    margin-top:5px;

    color:#94a3b8;

    font-size:10px;

}


.class-list{

    display:flex;

    flex-wrap:wrap;

    gap:5px;

    margin-top:9px;

}


.class-chip{

    padding:5px 8px;

    border-radius:7px;

    color:#047857;

    background:#ecfdf5;

    font-size:9px;

    font-weight:800;

}


/*========================================================
WARNING
========================================================*/

.warning-box{

    display:flex;

    align-items:flex-start;

    gap:10px;

    margin-top:16px;

    padding:13px;

    border-radius:14px;

    color:#92400e;

    background:#fffbeb;

    border:1px solid #fde68a;

    font-size:10px;

    line-height:1.55;

}


.warning-box i{

    margin-top:2px;

    color:#f59e0b;

}


/*========================================================
ACTIONS
========================================================*/

.actions{

    display:flex;

    gap:10px;

    margin-top:23px;

}


.action-btn{

    flex:1;

    min-height:50px;

    display:flex;

    align-items:center;

    justify-content:center;

    gap:8px;

    border:none;

    border-radius:14px;

    text-decoration:none;

    font-size:12px;

    font-weight:850;

    cursor:pointer;

    transition:.25s;

}


.cancel-btn{

    color:#475569;

    background:#e2e8f0;

}


.cancel-btn:hover{

    color:#334155;

    background:#cbd5e1;

    transform:translateY(-2px);

}


.confirm-btn{

    color:#fff;

    background:
    linear-gradient(
        135deg,
        #ef4444,
        #b91c1c
    );

    box-shadow:
    0 8px 20px
    rgba(220,38,38,.22);

}


.confirm-btn:hover{

    color:#fff;

    transform:translateY(-2px);

    box-shadow:
    0 12px 28px
    rgba(220,38,38,.30);

}


/*========================================================
MOBILE
========================================================*/

@media(max-width:500px){

    body{

        padding:12px;

    }


    .delete-modal{

        padding:24px 17px;

        border-radius:23px;

    }


    .warning-icon{

        width:68px;

        height:68px;

        border-radius:21px;

        font-size:28px;

    }


    .delete-title{

        font-size:20px;

    }


    .delete-subtitle{

        font-size:12px;

    }


    .actions{

        flex-direction:column;

    }


    .action-btn{

        width:100%;

    }

}

</style>

</head>


<body>


<div class="delete-page">


<div class="delete-modal">


<!--====================================================
CLOSE
=====================================================-->

<a
href="javascript:history.back()"
class="close-btn"
title="Cancel"
>

<i class="fa-solid fa-xmark"></i>

</a>


<!--====================================================
WARNING
=====================================================-->

<div class="warning-icon">

<i class="fa-solid fa-trash-can"></i>

</div>


<h1 class="delete-title">

Delete Study Material?

</h1>


<p class="delete-subtitle">

क्या आप इस Study Material को
permanently delete करना चाहते हैं?

</p>


<!--====================================================
MATERIAL
=====================================================-->

<div class="material-preview">


<div class="material-icon">

<i class="fa-solid fa-file-pdf"></i>

</div>


<div class="material-details">


<div class="material-title">

<?php

echo htmlspecialchars(
    $title
);

?>

</div>


<div class="material-info">

<i class="fa-solid fa-book"></i>

<?php

echo htmlspecialchars(
    $subject
);

?>


&nbsp; • &nbsp;


<i class="fa-solid fa-folder"></i>

<?php

echo $folder !== ''
    ? htmlspecialchars($folder)
    : 'No Folder';

?>

</div>


<div class="class-list">

<?php

if(!empty($classes)){

    foreach($classes as $class){

?>

<span class="class-chip">

<i class="fa-solid fa-graduation-cap"></i>

Class <?php
echo htmlspecialchars($class);
?>

</span>

<?php

    }

}else{

?>

<span class="class-chip">

Class information unavailable

</span>

<?php

}

?>

</div>


</div>

</div>


<!--====================================================
WARNING
=====================================================-->

<div class="warning-box">

<i class="fa-solid fa-triangle-exclamation"></i>

<span>

<strong>Warning:</strong>

यह action वापस नहीं किया जा सकता।
PDF और इस material से जुड़े सभी
class records permanently delete हो जाएंगे।

</span>

</div>


<!--====================================================
BUTTONS
=====================================================-->

<div class="actions">


<a
href="javascript:history.back()"
class="action-btn cancel-btn"
>

<i class="fa-solid fa-arrow-left"></i>

Cancel

</a>


<a
href="delete.php?id=<?php
echo (int)$id;
?>&confirm=1"
class="action-btn confirm-btn"
id="confirmDelete"
>

<i class="fa-solid fa-trash-can"></i>

Yes, Delete

</a>


</div>


</div>

</div>


<script>

/*========================================================
DELETE LOADING
========================================================*/

const confirmDelete =
document.getElementById(
    "confirmDelete"
);

confirmDelete.addEventListener(
    "click",
    function(){

        this.innerHTML =
            '<i class="fa-solid fa-spinner fa-spin"></i>'
            +
            ' Deleting...';

        this.style.pointerEvents =
            "none";

    }
);


/*========================================================
ESCAPE
========================================================*/

document.addEventListener(
    "keydown",
    function(e){

        if(e.key === "Escape"){

            history.back();

        }

    }
);

</script>


</body>

</html>