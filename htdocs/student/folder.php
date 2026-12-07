<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

/*
=========================================================
PJMC STUDENT ERP
Student Documents Folder
=========================================================
*/

if(session_status() === PHP_SESSION_NONE){

    session_name('PJMC_STUDENT_SESSION');

    session_start();
}

if(!isset($_SESSION['student_id'])){

    header("Location:login.php");

    exit;
}

require_once("../config.php");

$studentId = (int)$_SESSION['student_id'];

$categoryId = (int)($_GET['category'] ?? 0);

if($categoryId <= 0){

    die("Invalid Category");
}


/*=====================================
LOAD CATEGORY
=====================================*/

$stmt = $conn->prepare("

    SELECT *

    FROM document_categories

    WHERE id=?

    LIMIT 1

");

$stmt->execute([$categoryId]);


/*=====================================
LOAD STUDENT
=====================================*/

$studentStmt = $conn->prepare("

    SELECT

        student_name,
        document_upload_permission

    FROM students

    WHERE id=?

    LIMIT 1

");

$studentStmt->execute([$studentId]);

$student = $studentStmt->fetch(PDO::FETCH_ASSOC);


/*=====================================
CHECK CATEGORY
=====================================*/

if($stmt->rowCount() == 0){

    die("Category Not Found");
}

$category = $stmt->fetch(PDO::FETCH_ASSOC);


/*=====================================
LOAD DOCUMENTS
=====================================*/

$stmt = $conn->prepare("

    SELECT *

    FROM documents

    WHERE student_id=?

    AND category_id=?

    ORDER BY uploaded_at DESC

");

$stmt->execute([

    $studentId,

    $categoryId

]);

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

<?php

echo htmlspecialchars(
    $category['category_name']
);

?>

</title>


<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>

<link
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
    rel="stylesheet"
>


<style>

/*=====================================
BODY
=====================================*/

body{

    background:#f5f7fb;

    font-family:
    Arial,
    sans-serif;

}


/*=====================================
HEADER
=====================================*/

.header{

    background:
    linear-gradient(
        135deg,
        #0d6efd,
        #2563eb
    );

    color:#fff;

    padding:22px;

    border-radius:
    0 0 20px 20px;

}


/*=====================================
CARD
=====================================*/

.card-box{

    background:#fff;

    border:none;

    border-radius:18px;

    box-shadow:
    0 5px 18px
    rgba(0,0,0,.08);

    margin-top:20px;

}


/*=====================================
DOCUMENT CARD
=====================================*/

.doc-card{

    padding:18px;

    border-bottom:
    1px solid #eee;

    transition:.25s;

}

.doc-card:last-child{

    border-bottom:none;

}

.doc-card:hover{

    background:#f8faff;

}


/*=====================================
DOCUMENT ICON
=====================================*/

.doc-icon{

    font-size:40px;

}


/*=====================================
DELETE MODAL
=====================================*/

.delete-modal{

    position:fixed;

    inset:0;

    background:
    rgba(10,20,40,.65);

    backdrop-filter:
    blur(5px);

    display:none;

    align-items:center;

    justify-content:center;

    z-index:99999;

    padding:20px;

}


/*=====================================
DELETE BOX
=====================================*/

.delete-modal-box{

    width:100%;

    max-width:420px;

    background:#fff;

    border-radius:24px;

    padding:30px;

    text-align:center;

    box-shadow:
    0 25px 70px
    rgba(0,0,0,.30);

    transform:
    scale(.85)
    translateY(20px);

    opacity:0;

    transition:
    .25s ease;

}


/*=====================================
ACTIVE MODAL
=====================================*/

.delete-modal.show
.delete-modal-box{

    transform:
    scale(1)
    translateY(0);

    opacity:1;

}


/*=====================================
DELETE ICON CIRCLE
=====================================*/

.delete-icon{

    width:78px;

    height:78px;

    margin:
    0 auto 20px;

    border-radius:50%;

    background:
    #fff0f0;

    color:#dc3545;

    display:flex;

    align-items:center;

    justify-content:center;

    font-size:34px;

    animation:
    deletePulse 1.5s infinite;

}


/*=====================================
ICON ANIMATION
=====================================*/

@keyframes deletePulse{

    0%{

        box-shadow:
        0 0 0 0
        rgba(220,53,69,.25);

    }

    70%{

        box-shadow:
        0 0 0 12px
        rgba(220,53,69,0);

    }

    100%{

        box-shadow:
        0 0 0 0
        rgba(220,53,69,0);

    }

}


/*=====================================
MODAL TITLE
=====================================*/

.delete-modal-title{

    font-size:23px;

    font-weight:700;

    color:#1f2937;

    margin-bottom:10px;

}


/*=====================================
MODAL TEXT
=====================================*/

.delete-modal-text{

    color:#6b7280;

    font-size:15px;

    line-height:1.6;

    margin-bottom:25px;

}


/*=====================================
MODAL BUTTONS
=====================================*/

.delete-modal-buttons{

    display:flex;

    gap:12px;

}


/*=====================================
CANCEL BUTTON
=====================================*/

.delete-cancel{

    flex:1;

    border:none;

    background:#eef1f5;

    color:#374151;

    padding:12px 18px;

    border-radius:12px;

    font-weight:600;

    cursor:pointer;

    transition:.2s;

}

.delete-cancel:hover{

    background:#dfe3e8;

}


/*=====================================
DELETE BUTTON
=====================================*/

.delete-confirm{

    flex:1;

    border:none;

    background:
    linear-gradient(
        135deg,
        #dc3545,
        #b91c1c
    );

    color:#fff;

    padding:12px 18px;

    border-radius:12px;

    font-weight:600;

    cursor:pointer;

    transition:.2s;

    box-shadow:
    0 6px 15px
    rgba(220,53,69,.25);

}

.delete-confirm:hover{

    transform:
    translateY(-2px);

    box-shadow:
    0 9px 20px
    rgba(220,53,69,.35);

}


/*=====================================
MOBILE
=====================================*/

@media(max-width:576px){

    .delete-modal-box{

        padding:25px 20px;

        border-radius:20px;

    }

    .delete-modal-buttons{

        flex-direction:column;

    }

    .delete-confirm,
    .delete-cancel{

        width:100%;

    }

}

</style>

</head>


<body>


<!--=====================================
HEADER
=====================================-->

<div class="header">

    <div class="container">

        <h2>

            <i
                class="fa-solid fa-folder-open"
            ></i>

            <?php

            echo htmlspecialchars(
                $category['category_name']
            );

            ?>

        </h2>

        <p class="mb-0">

            My Documents

        </p>

    </div>

</div>


<div class="container py-4">


<?php

if(isset($_GET['delete'])){

?>

<div
    class="alert
    alert-success
    alert-dismissible
    fade show"
>

    <i
        class="fa-solid
        fa-circle-check"
    ></i>

    Document Deleted Successfully.

    <button
        type="button"
        class="btn-close"
        data-bs-dismiss="alert"
    ></button>

</div>

<?php

}

?>


<!--=====================================
DOCUMENT CARD
=====================================-->

<div class="card card-box">

    <div class="card-body">

        <h4 class="mb-4">

            Documents

        </h4>


<?php

if($stmt->rowCount() == 0){

?>


<div class="text-center py-5">

    <div
        style="
        font-size:80px;
        color:#c8c8c8;
        "
    >

        <i
            class="fa-solid
            fa-folder-open"
        ></i>

    </div>


    <h3 class="mt-3">

        इस फ़ोल्डर में कोई दस्तावेज़
        उपलब्ध नहीं है

    </h3>


    <p class="text-muted">

        जब भी इस श्रेणी का कोई दस्तावेज़
        उपलब्ध होगा,

        <br>

        वह यहाँ दिखाई देगा।

    </p>


    <a
        href="documents.php"
        class="btn btn-primary"
    >

        <i
            class="fa-solid
            fa-arrow-left"
        ></i>

        Back to Documents

    </a>

</div>


<?php

}else{

    while(
        $row =
        $stmt->fetch(PDO::FETCH_ASSOC)
    ){

        $ext =
        strtolower(
            pathinfo(
                $row['file_name'],
                PATHINFO_EXTENSION
            )
        );


        $icon = "fa-file";

        $color = "text-secondary";


        if($ext == "pdf"){

            $icon =
            "fa-file-pdf";

            $color =
            "text-danger";

        }
        elseif(
            $ext == "jpg" ||
            $ext == "jpeg" ||
            $ext == "png"
        ){

            $icon =
            "fa-file-image";

            $color =
            "text-success";

        }

?>


<div class="doc-card">

    <div class="row align-items-center">


        <!--=================================
        ICON
        =================================-->

        <div class="col-md-1 text-center">

            <i
                class="
                fa-solid
                <?php
                echo $icon;
                ?>
                <?php
                echo $color;
                ?>
                doc-icon
                "
            ></i>

        </div>


        <!--=================================
        DOCUMENT NAME
        =================================-->

        <div class="col-md-5">

            <h5 class="mb-1">

                <?php

                echo htmlspecialchars(
                    $row['document_name']
                );

                ?>

            </h5>


            <small class="text-muted">

                <?php

                echo strtoupper($ext);

                ?>

            </small>

        </div>


        <!--=================================
        FILE SIZE
        =================================-->

        <div class="col-md-2">

            <?php

            if(!empty($row['file_size'])){

                echo round(
                    $row['file_size']/1024,
                    2
                )
                .
                " KB";

            }else{

                echo "-";

            }

            ?>

        </div>


        <!--=================================
        UPLOAD DATE
        =================================-->

        <div class="col-md-2">

            <?php

            echo date(
                "d M Y",
                strtotime(
                    $row['uploaded_at']
                )
            );

            ?>

        </div>


        <!--=================================
        ACTIONS
        =================================-->

        <div class="col-md-2 text-end">


            <!-- VIEW -->

            <a

                href="../uploads/documents/<?php
                echo urlencode(
                    $row['file_name']
                );
                ?>"

                target="_blank"

                class="btn btn-success btn-sm"

                title="View"

            >

                <i
                    class="fa-solid
                    fa-eye"
                ></i>

            </a>


            <!-- DELETE -->

            <button

                type="button"

                class="btn btn-danger btn-sm"

                title="Delete"

                onclick="openDeleteModal(
                    <?php
                    echo (int)$row['id'];
                    ?>,
                    '<?php
                    echo htmlspecialchars(
                        $row['document_name'],
                        ENT_QUOTES
                    );
                    ?>'
                )"

            >

                <i
                    class="fa-solid
                    fa-trash"
                ></i>

            </button>


            <!-- DOWNLOAD -->

            <a

                href="../uploads/documents/<?php
                echo urlencode(
                    $row['file_name']
                );
                ?>"

                download

                class="btn btn-primary btn-sm"

                title="Download"

            >

                <i
                    class="fa-solid
                    fa-download"
                ></i>

            </a>


        </div>

    </div>

</div>


<?php

    }

}

?>


    </div>

</div>


<hr>


<?php

/*=====================================
TOTAL DOCUMENTS
=====================================*/

$countStmt = $conn->prepare("

    SELECT COUNT(*)

    FROM documents

    WHERE student_id=?

    AND category_id=?

");

$countStmt->execute([

    $studentId,

    $categoryId

]);

$totalDocuments =
$countStmt->fetchColumn();


/*=====================================
TOTAL STORAGE
=====================================*/

$storageStmt = $conn->prepare("

    SELECT IFNULL(SUM(file_size),0)

    FROM documents

    WHERE student_id=?

    AND category_id=?

");

$storageStmt->execute([

    $studentId,

    $categoryId

]);

$totalStorage =
$storageStmt->fetchColumn();


function formatSize($bytes){

    if($bytes >= 1073741824){

        return round(
            $bytes/1073741824,
            2
        )
        . " GB";

    }

    if($bytes >= 1048576){

        return round(
            $bytes/1048576,
            2
        )
        . " MB";

    }

    if($bytes >= 1024){

        return round(
            $bytes/1024,
            2
        )
        . " KB";

    }

    return $bytes . " B";

}

?>


<!--=====================================
STATISTICS
=====================================-->

<div class="row mt-4">


    <div class="col-md-4">

        <div
            class="alert
            alert-primary
            text-center"
        >

            <h5>

                Total Documents

            </h5>

            <h2>

                <?php

                echo $totalDocuments;

                ?>

            </h2>

        </div>

    </div>


    <div class="col-md-4">

        <div
            class="alert
            alert-success
            text-center"
        >

            <h5>

                Storage Used

            </h5>

            <h2>

                <?php

                echo formatSize(
                    $totalStorage
                );

                ?>

            </h2>

        </div>

    </div>


    <div class="col-md-4">

        <div
            class="alert
            alert-info
            text-center"
        >

            <h5>

                Category

            </h5>

            <h2>

                <?php

                echo htmlspecialchars(
                    $category['category_name']
                );

                ?>

            </h2>

        </div>

    </div>

</div>


<!--=====================================
BOTTOM BUTTONS
=====================================-->

<div
    class="d-flex
    justify-content-between
    mt-4"
>


    <a

        href="documents.php"

        class="btn btn-secondary"

    >

        <i
            class="fa-solid
            fa-arrow-left"
        ></i>

        Back

    </a>


<?php

if(
    $student['document_upload_permission'] == 1
){

?>

    <a

        href="upload_document.php?category=<?php
        echo $categoryId;
        ?>"

        class="btn btn-primary"

    >

        <i
            class="fa-solid
            fa-cloud-arrow-up"
        ></i>

        Upload Document

    </a>

<?php

}

?>


</div>


</div>


<!--=====================================
DELETE CONFIRMATION MODAL
=====================================-->

<div
    id="deleteModal"
    class="delete-modal"
>


    <div class="delete-modal-box">


        <div class="delete-icon">

            <i
                class="fa-solid
                fa-trash-can"
            ></i>

        </div>


        <div
            class="delete-modal-title"
        >

            Document Delete करें?

        </div>


        <div
            class="delete-modal-text"
        >

            क्या आप

            <strong
                id="deleteDocumentName"
            >
            </strong>

            को Delete करना चाहते हैं?

            <br>

            <span class="text-danger">

                ⚠️यह फिर वापस नही मिलेगा!⚠️

            </span>

        </div>


        <div
            class="delete-modal-buttons"
        >


            <button

                type="button"

                class="delete-cancel"

                onclick="closeDeleteModal()"

            >

                <i
                    class="fa-solid
                    fa-xmark"
                ></i>

                Cancel

            </button>


            <button

                type="button"

                class="delete-confirm"

                id="confirmDeleteBtn"

            >

                <i
                    class="fa-solid
                    fa-trash"
                ></i>

                Delete

            </button>


        </div>


    </div>

</div>


<!--=====================================
COMMON FIXED BOTTOM NAVIGATION
=====================================-->

<?php

require_once __DIR__ .
'/bottom_nav.php';

?>


<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>


<script>

/*
=========================================================
DELETE MODAL
=========================================================
*/

const deleteModal =
    document.getElementById(
        "deleteModal"
    );

const deleteDocumentName =
    document.getElementById(
        "deleteDocumentName"
    );

const confirmDeleteBtn =
    document.getElementById(
        "confirmDeleteBtn"
    );


let deleteDocumentId = 0;


/*
=========================================================
OPEN DELETE MODAL
=========================================================
*/

function openDeleteModal(
    id,
    name
){

    deleteDocumentId =
        parseInt(id);


    deleteDocumentName.textContent =
        name;


    deleteModal.style.display =
        "flex";


    /*
    थोड़ी देर बाद show class लगाएँगे
    ताकि smooth animation दिखे।
    */

    setTimeout(function(){

        deleteModal.classList.add(
            "show"
        );

    },10);

}


/*
=========================================================
CLOSE DELETE MODAL
=========================================================
*/

function closeDeleteModal(){

    deleteModal.classList.remove(
        "show"
    );


    setTimeout(function(){

        deleteModal.style.display =
            "none";

    },250);

}


/*
=========================================================
CONFIRM DELETE
=========================================================
*/

confirmDeleteBtn.addEventListener(
    "click",
    function(){

        if(
            deleteDocumentId <= 0
        ){

            return;

        }


        /*
        Delete होने के बाद इसी folder पर
        वापस आएँगे।
        */

        window.location.href =
            "delete_document.php?id="
            +
            deleteDocumentId
            +
            "&category="
            +
            <?php
            echo $categoryId;
            ?>;

    }
);


/*
=========================================================
CLICK OUTSIDE MODAL
=========================================================
*/

deleteModal.addEventListener(
    "click",
    function(event){

        if(
            event.target ===
            deleteModal
        ){

            closeDeleteModal();

        }

    }
);


/*
=========================================================
ESC KEY
=========================================================
*/

document.addEventListener(
    "keydown",
    function(event){

        if(
            event.key === "Escape" &&
            deleteModal.style.display === "flex"
        ){

            closeDeleteModal();

        }

    }
);

</script>


<script
    src="/student/global-language.js">
</script>


</body>

</html>