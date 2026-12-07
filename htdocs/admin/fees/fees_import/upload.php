<?php

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "../../../config.php";

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../login.php");
    exit;
}

function h($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

/*
|--------------------------------------------------------------------------
| STUDENT ID
|--------------------------------------------------------------------------
*/
$studentId = (int)($_GET['student_id'] ?? $_POST['student_id'] ?? 0);

if ($studentId <= 0) {
    header("Location: index.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| STUDENT
|--------------------------------------------------------------------------
*/
$stmt = $conn->prepare("
    SELECT
        id,
        student_name,
        father_name,
        class,
        section,
        roll_no,
        admission_no,
        mobile,
        photo
    FROM students
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$studentId]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("Student not found.");
}

/*
|--------------------------------------------------------------------------
| TEMP UPLOAD DIRECTORY
|--------------------------------------------------------------------------
*/
$uploadDir = __DIR__ . '/uploads';

if (!is_dir($uploadDir)) {
    if (!@mkdir($uploadDir, 0755, true)) {
        die("Upload directory create नहीं हो सकी.");
    }
}

$error = '';

/*
|--------------------------------------------------------------------------
| HANDLE PDF UPLOAD
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        empty($_FILES['pdf_file']) ||
        !isset($_FILES['pdf_file']['error'])
    ) {
        $error = "Please select a PDF.";
    }

    elseif (
        $_FILES['pdf_file']['error'] !== UPLOAD_ERR_OK
    ) {
        $error = "PDF upload failed. Error code: " .
                 (int)$_FILES['pdf_file']['error'];
    }

    else {

        $file = $_FILES['pdf_file'];

        $maxSize = 20 * 1024 * 1024;

        if ((int)$file['size'] <= 0) {
            $error = "PDF file empty है.";
        }

        elseif ((int)$file['size'] > $maxSize) {
            $error = "PDF maximum 20 MB तक हो सकती है.";
        }

        else {

            $extension =
                strtolower(
                    pathinfo(
                        $file['name'],
                        PATHINFO_EXTENSION
                    )
                );

            /*
            |--------------------------------------------------------------------------
            | MIME
            |--------------------------------------------------------------------------
            */
            $mime = '';

            if (class_exists('finfo')) {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = (string)$finfo->file(
                    $file['tmp_name']
                );
            }

            $validMime =
                (
                    $mime === '' ||
                    $mime === 'application/pdf'
                );

            /*
            |--------------------------------------------------------------------------
            | PDF signature
            |--------------------------------------------------------------------------
            */
            $signature = @file_get_contents(
                $file['tmp_name'],
                false,
                null,
                0,
                5
            );

            $validSignature =
                (
                    $signature === '%PDF-'
                );

            if (
                $extension !== 'pdf' ||
                !$validSignature ||
                !$validMime
            ) {
                $error = "Valid PDF file ही upload करें.";
            }

            else {

                /*
                |--------------------------------------------------------------------------
                | Secure random temporary filename
                |--------------------------------------------------------------------------
                */
                $safeName =
                    'fee_import_' .
                    $studentId .
                    '_' .
                    bin2hex(
                        random_bytes(8)
                    ) .
                    '.pdf';

                $destination =
                    $uploadDir .
                    DIRECTORY_SEPARATOR .
                    $safeName;

                if (
                    !move_uploaded_file(
                        $file['tmp_name'],
                        $destination
                    )
                ) {
                    $error = "PDF server पर save नहीं हो सकी.";
                }

                else {

                    /*
                    |--------------------------------------------------------------------------
                    | Delete previous temporary PDF
                    |--------------------------------------------------------------------------
                    */
                    if (
                        !empty(
                            $_SESSION['fee_import']['file_path']
                        ) &&
                        is_file(
                            $_SESSION['fee_import']['file_path']
                        )
                    ) {
                        @unlink(
                            $_SESSION['fee_import']['file_path']
                        );
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Store selected student + PDF
                    |--------------------------------------------------------------------------
                    */
                    $_SESSION['fee_import'] = [

                        'student_id' =>
                            $studentId,

                        'student_name' =>
                            $student['student_name'],

                        'original_name' =>
                            basename(
                                $file['name']
                            ),

                        'file_name' =>
                            $safeName,

                        'file_path' =>
                            $destination,

                        'uploaded_at' =>
                            date(
                                'Y-m-d H:i:s'
                            )

                    ];

                    /*
                    |--------------------------------------------------------------------------
                    | PREVIEW
                    |--------------------------------------------------------------------------
                    */
                    header("Location: preview.php");
                    exit;
                }
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| PHOTO
|--------------------------------------------------------------------------
*/
$photo =
    '../../assets/images/default-user.png';

if (!empty($student['photo'])) {

    $candidate =
        '../../uploads/students/' .
        $student['photo'];

    if (is_file($candidate)) {
        $photo = $candidate;
    }
}

?>
<!doctype html>
<html lang="en">
<head>

<meta charset="utf-8">

<meta
    name="viewport"
    content="width=device-width,initial-scale=1"
>

<title>
    Upload Fee PDF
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

*{
    box-sizing:border-box;
}

body{
    background:#f4f7fb;
    color:#172033;
}

.page{
    max-width:900px;
    margin:auto;
    padding:15px 10px 100px;
}

.head{
    display:flex;
    align-items:center;
    gap:12px;
    margin-bottom:16px;
}

.back{
    width:44px;
    height:44px;
    border-radius:14px;
    display:grid;
    place-items:center;
    background:#fff;
    color:#334155;
    text-decoration:none;
    border:1px solid #e2e8f0;
}

.title{
    flex:1;
}

.title h2{
    margin:0;
    font-size:23px;
    font-weight:900;
}

.title p{
    margin:4px 0 0;
    color:#64748b;
    font-size:11px;
}

.student{
    background:#fff;
    border:1px solid #e2e8f0;
    border-radius:21px;
    padding:16px;
    display:flex;
    gap:13px;
    align-items:center;
    margin-bottom:14px;
    box-shadow:0 9px 25px rgba(0,0,0,.04);
}

.avatar{
    width:62px;
    height:62px;
    border-radius:18px;
    object-fit:cover;
    background:#eef2f7;
}

.student-name{
    font-weight:900;
    font-size:17px;
}

.meta{
    color:#64748b;
    font-size:11px;
    margin-top:4px;
    line-height:1.7;
}

.notice{
    padding:14px 15px;
    border-radius:16px;
    background:#eff6ff;
    border:1px solid #bfdbfe;
    color:#1e40af;
    font-size:12px;
    line-height:1.7;
    margin-bottom:14px;
}

.error{
    padding:14px 15px;
    border-radius:16px;
    background:#fef2f2;
    border:1px solid #fecaca;
    color:#b91c1c;
    font-size:12px;
    font-weight:700;
    margin-bottom:14px;
}

.upload-card{
    background:#fff;
    border:1px solid #e2e8f0;
    border-radius:24px;
    padding:20px;
    box-shadow:0 10px 30px rgba(0,0,0,.05);
}

.drop{
    display:block;
    padding:50px 20px;
    text-align:center;
    border:2px dashed #bfdbfe;
    border-radius:21px;
    background:#f8fbff;
    cursor:pointer;
}

.drop:hover{
    border-color:#2563eb;
}

.icon{
    width:74px;
    height:74px;
    margin:auto;
    border-radius:23px;
    display:grid;
    place-items:center;
    background:linear-gradient(145deg,#2563eb,#4f46e5);
    color:#fff;
    font-size:30px;
}

.drop h4{
    margin:16px 0 5px;
    font-size:18px;
    font-weight:900;
}

.drop p{
    margin:0;
    color:#64748b;
    font-size:11px;
}

.file-box{
    display:none;
    margin-top:13px;
    padding:12px;
    border-radius:13px;
    background:#f1f5f9;
    color:#334155;
    font-size:11px;
    font-weight:800;
    word-break:break-word;
}

.submit{
    width:100%;
    border:0;
    margin-top:14px;
    padding:14px;
    border-radius:15px;
    background:linear-gradient(145deg,#2563eb,#4f46e5);
    color:#fff;
    font-size:13px;
    font-weight:900;
}

.submit:disabled{
    opacity:.45;
    cursor:not-allowed;
}

@media(max-width:600px){

    .page{
        padding:8px 8px 80px;
    }

    .upload-card{
        padding:13px;
    }

    .drop{
        padding:38px 15px;
    }

    .student{
        padding:13px;
    }

    .avatar{
        width:52px;
        height:52px;
        border-radius:15px;
    }

    .student-name{
        font-size:15px;
    }

}

</style>

</head>

<body>

<?php
include('../../includes/sidebar.php');
?>

<div class="main-content">

<?php
include('../../includes/topbar.php');
?>

<div class="container-fluid">

<div class="page">

    <div class="head">

        <a
            href="index.php"
            class="back"
        >
            <i class="fa-solid fa-arrow-left"></i>
        </a>

        <div class="title">

            <h2>
                Upload Fee PDF
            </h2>

            <p>
                Selected student के लिए one-time fee migration
            </p>

        </div>

    </div>


    <div class="student">

        <img
            src="<?=h($photo)?>"
            class="avatar"
            alt=""
        >

        <div>

            <div class="student-name">
                <?=h($student['student_name'])?>
            </div>

            <div class="meta">

                <?=h($student['father_name'] ?? '')?>

                <?php if(!empty($student['class'])): ?>

                    • Class <?=h($student['class'])?>

                <?php endif; ?>

                <?php if(!empty($student['section'])): ?>

                    • <?=h($student['section'])?>

                <?php endif; ?>

                <?php if(!empty($student['admission_no'])): ?>

                    <br>
                    Admission:
                    <?=h($student['admission_no'])?>

                <?php endif; ?>

            </div>

        </div>

    </div>


    <div class="notice">

        <strong>
            Important:
        </strong>

        PDF के अंदर student name से matching नहीं होगी।

        <br>

        तुम जिस student को यहाँ select करके PDF upload करोगे,
        पूरी PDF उसी student के account के लिए preview होगी।

        <br>

        <strong>
            अभी database में कोई fee/payment save नहीं होगा।
        </strong>

    </div>


<?php if($error !== ''): ?>

    <div class="error">

        <i class="fa-solid fa-circle-exclamation"></i>

        <?=h($error)?>

    </div>

<?php endif; ?>


    <div class="upload-card">

        <form
            method="post"
            enctype="multipart/form-data"
            id="uploadForm"
        >

            <input
                type="hidden"
                name="student_id"
                value="<?= (int)$studentId ?>"
            >

            <label
                for="pdf_file"
                class="drop"
            >

                <div class="icon">
                    <i class="fa-solid fa-file-pdf"></i>
                </div>

                <h4>
                    OkCredit PDF चुनें
                </h4>

                <p>
                    PDF only • Maximum 20 MB
                </p>

                <div
                    id="fileBox"
                    class="file-box"
                ></div>

            </label>


            <input
                type="file"
                id="pdf_file"
                name="pdf_file"
                accept=".pdf,application/pdf"
                hidden
                required
            >


            <button
                id="submitBtn"
                type="submit"
                class="submit"
                disabled
            >

                <i class="fa-solid fa-arrow-right"></i>

                Upload & Preview

            </button>

        </form>

    </div>

</div>

</div>

</div>


<script>

const input =
    document.getElementById('pdf_file');

const box =
    document.getElementById('fileBox');

const btn =
    document.getElementById('submitBtn');

input.addEventListener(
    'change',
    function(){

        if (
            this.files &&
            this.files.length
        ){

            const file =
                this.files[0];

            box.style.display =
                'block';

            box.innerHTML =
                '<i class="fa-solid fa-file-pdf"></i> ' +
                file.name;

            btn.disabled =
                false;

        } else {

            box.style.display =
                'none';

            btn.disabled =
                true;
        }
    }
);

document
    .getElementById('uploadForm')
    .addEventListener(
        'submit',
        function(){

            btn.disabled =
                true;

            btn.innerHTML =
                '<i class="fa-solid fa-spinner fa-spin"></i> Uploading...';

        }
    );

</script>

</body>
</html>
