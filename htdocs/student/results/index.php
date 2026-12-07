<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()===PHP_SESSION_NONE){
    session_name('PJMC_STUDENT_SESSION');
    session_start();
}


/* ==========================
   STUDENT LOGIN CHECK
========================== */

if(!isset($_SESSION['student_id'])){

    header("Location:login.php");
    exit;

}


require_once("../config.php");


/* ==========================
   STUDENT
========================== */

$studentId=(int)$_SESSION['student_id'];

$stmt=$conn->prepare("
    SELECT
        id,
        student_name,
        admission_no,
        class,
        photo
    FROM students
    WHERE id=?
    LIMIT 1
");

$stmt->execute([
    $studentId
]);

$student=$stmt->fetch(PDO::FETCH_ASSOC);


if(!$student){

    session_destroy();

    header("Location:login.php");
    exit;

}


/* ==========================
   RESULTS
========================== */

$resultStmt=$conn->prepare("

    SELECT
        id,
        exam_name,
        marks,
        total_marks,
        percentage,
        result_status,
        rank_position,
        remarks,
        answer_copy

    FROM results

    WHERE student_id=?

    ORDER BY id DESC

");


$resultStmt->execute([
    $studentId
]);


$results=$resultStmt->fetchAll(PDO::FETCH_ASSOC);


/* ==========================
   HELPERS
========================== */

function h($value){

    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );

}


function resultStatusClass($status){

    $status=strtolower(
        trim(
            (string)$status
        )
    );


    if(
        $status==='pass' ||
        $status==='passed' ||
        $status==='उत्तीर्ण'
    ){

        return 'status-pass';

    }


    if(
        $status==='fail' ||
        $status==='failed' ||
        $status==='अनुत्तीर्ण'
    ){

        return 'status-fail';

    }


    return 'status-other';

}

?>

<!doctype html>

<html lang="hi">

<head>

<meta charset="UTF-8">


<meta
    name="viewport"
    content="width=device-width,initial-scale=1"
>


<title>
    मेरा परिणाम • PJMC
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


/* =========================================
   ROOT
========================================= */

:root{

    --neo:#e8ecf1;

    --dark:#2f3746;

    --title:#3b4453;

    --muted:#8a93a3;

    --blue:#5b7fe0;

    --green:#27a55b;

    --red:#df625e;

    --shadow-dark:#c3c9d1;

}


/* =========================================
   HTML
========================================= */

html{

    scroll-behavior:smooth;

}


/* =========================================
   BODY
========================================= */

body{

    margin:0;

    min-height:100vh;

    padding:
        18px
        12px
        90px;

    background:var(--neo);

    color:var(--dark);

    font-family:
        'Segoe UI',
        Roboto,
        Arial,
        sans-serif;

}


/* =========================================
   PAGE
========================================= */

.page{

    width:100%;

    max-width:760px;

    margin:auto;

}


/* =========================================
   HEADER
========================================= */

.header{

    padding:20px;

    border-radius:25px;

    background:var(--neo);

    box-shadow:
        9px 9px 20px var(--shadow-dark),
        -9px -9px 20px #fff;

    margin-bottom:18px;

}


.header-top{

    display:flex;

    align-items:center;

    gap:14px;

}


.header-icon{

    width:52px;

    height:52px;

    flex:0 0 52px;

    display:flex;

    align-items:center;

    justify-content:center;

    border-radius:16px;

    color:var(--blue);

    background:var(--neo);

    box-shadow:
        5px 5px 10px var(--shadow-dark),
        -5px -5px 10px #fff;

    font-size:22px;

}


.header-title{

    margin:0;

    font-size:22px;

    font-weight:800;

    color:var(--title);

}


.header-subtitle{

    margin-top:4px;

    color:var(--muted);

    font-size:12px;

}


/* =========================================
   STUDENT CARD
========================================= */

.student-card{

    display:flex;

    align-items:center;

    gap:14px;

    padding:15px 17px;

    margin-bottom:18px;

    border-radius:20px;

    background:var(--neo);

    box-shadow:
        6px 6px 14px var(--shadow-dark),
        -6px -6px 14px #fff;

}


.student-photo{

    width:58px;

    height:58px;

    flex:0 0 58px;

    border-radius:17px;

    object-fit:cover;

    background:var(--neo);

    box-shadow:
        4px 4px 9px var(--shadow-dark),
        -4px -4px 9px #fff;

}


.student-name{

    font-size:16px;

    font-weight:800;

    color:var(--title);

}


.student-meta{

    margin-top:4px;

    color:var(--muted);

    font-size:11px;

}


/* =========================================
   RESULT CARD
========================================= */

.result-card{

    margin-bottom:18px;

    padding:18px;

    border-radius:23px;

    background:var(--neo);

    box-shadow:
        8px 8px 18px var(--shadow-dark),
        -8px -8px 18px #fff;

}


.result-head{

    display:flex;

    align-items:flex-start;

    justify-content:space-between;

    gap:12px;

    margin-bottom:16px;

}


.exam-name{

    margin:0;

    color:var(--title);

    font-size:17px;

    font-weight:800;

}


.exam-label{

    margin-top:4px;

    color:var(--muted);

    font-size:11px;

}


.status{

    flex:none;

    padding:6px 10px;

    border-radius:20px;

    font-size:10px;

    font-weight:800;

}


.status-pass{

    color:var(--green);

    background:#dff6e8;

}


.status-fail{

    color:var(--red);

    background:#fae0df;

}


.status-other{

    color:#6b7280;

    background:#e0e4e9;

}


/* =========================================
   MARKS GRID
========================================= */

.marks-grid{

    display:grid;

    grid-template-columns:
        repeat(3,1fr);

    gap:11px;

    margin-bottom:14px;

}


.mark-box{

    padding:13px 8px;

    text-align:center;

    border-radius:16px;

    background:var(--neo);

    box-shadow:
        inset 4px 4px 8px var(--shadow-dark),
        inset -4px -4px 8px #fff;

}


.mark-value{

    font-size:18px;

    font-weight:900;

    color:var(--title);

}


.mark-label{

    margin-top:3px;

    color:var(--muted);

    font-size:10px;

}


/* =========================================
   DETAILS
========================================= */

.details{

    display:grid;

    gap:8px;

    margin-top:12px;

}


.detail-row{

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:12px;

    padding:9px 11px;

    border-radius:12px;

    background:rgba(255,255,255,.22);

}


.detail-label{

    color:var(--muted);

    font-size:11px;

}


.detail-value{

    color:var(--title);

    font-size:12px;

    font-weight:700;

    text-align:right;

}


.remarks{

    margin-top:12px;

    padding:12px;

    border-radius:14px;

    background:var(--neo);

    box-shadow:
        inset 3px 3px 7px var(--shadow-dark),
        inset -3px -3px 7px #fff;

}


.remarks-title{

    color:var(--muted);

    font-size:10px;

    font-weight:700;

    margin-bottom:5px;

}


.remarks-text{

    color:var(--title);

    font-size:12px;

    line-height:1.5;

}


/* =========================================
   ANSWER COPY BUTTON
========================================= */

.answer-btn{

    display:inline-flex;

    align-items:center;

    gap:7px;

    margin-top:13px;

    padding:9px 13px;

    border-radius:13px;

    text-decoration:none;

    color:var(--blue);

    background:var(--neo);

    box-shadow:
        4px 4px 9px var(--shadow-dark),
        -4px -4px 9px #fff;

    font-size:11px;

    font-weight:700;

}


.answer-btn:active{

    box-shadow:
        inset 3px 3px 7px var(--shadow-dark),
        inset -3px -3px 7px #fff;

}


/* =========================================
   ANSWER COPY UNAVAILABLE
========================================= */

.answer-unavailable-card{

    position:relative;

    margin-top:13px;

    padding:12px 10px 10px;

    border-radius:18px;

    text-align:center;

    overflow:hidden;

    background:
        linear-gradient(145deg,#f8fbff,#e9eef6);

    box-shadow:
        5px 5px 12px var(--shadow-dark),
        -5px -5px 12px #fff;

}

.answer-unavailable-card::before{

    content:"";

    position:absolute;

    top:-40%;

    left:-25%;

    width:55%;

    height:180%;

    background:
        linear-gradient(90deg,
            transparent,
            rgba(255,255,255,.8),
            transparent);

    transform:rotate(18deg);

    animation:
        unavailableShine
        2.8s
        ease-in-out
        infinite;

    pointer-events:none;

}

.answer-unavailable-image-wrap{

    position:relative;

    width:100%;

    max-width:285px;

    margin:0 auto 4px;

}

.answer-unavailable-image{

    position:relative;

    display:block;

    width:100%;

    height:auto;

    border-radius:15px;

    animation:
        unavailableFloat
        2.4s
        ease-in-out
        infinite;

    filter:
        drop-shadow(0 10px 18px rgba(91,127,224,.18));

}

.answer-unavailable-title{

    position:relative;

    margin-top:2px;

    color:var(--title);

    font-size:13px;

    font-weight:800;

}

.answer-unavailable-text{

    position:relative;

    margin-top:4px;

    color:var(--muted);

    font-size:10px;

    line-height:1.45;

}

@keyframes unavailableFloat{

    0%,100%{

        transform:
            translateY(0)
            scale(1);

    }

    50%{

        transform:
            translateY(-5px)
            scale(1.012);

    }

}

@keyframes unavailableShine{

    0%{

        left:-45%;

        opacity:0;

    }

    18%{

        opacity:1;

    }

    55%,100%{

        left:125%;

        opacity:0;

    }

}


/* =========================================
   ANSWER PDF VIEWER
========================================= */

#answerPdfViewer{

    position:fixed;

    inset:0;

    width:100%;

    height:100%;

    display:none;

    background:#fff;

    z-index:90000;

}


#answerPdfFrame{

    width:100%;

    height:100%;

    border:0;

    display:block;

}


/* =========================================
   PREMIUM POPUP OVER PDF
========================================= */

#answerCopyOverlay{

    position:fixed;

    inset:0;

    display:none;

    align-items:center;

    justify-content:center;

    padding:18px;

    background:
        rgba(7,16,35,.55);

    backdrop-filter:blur(7px);

    -webkit-backdrop-filter:blur(7px);

    z-index:100000;

}


/* =========================================
   POPUP CARD
========================================= */

.answer-copy-popup{

    width:100%;

    max-width:410px;

    position:relative;

    padding:
        28px
        22px
        22px;

    text-align:center;

    border-radius:29px;

    background:#fff;

    border:
        1px solid rgba(255,255,255,.9);

    box-shadow:
        0 30px 80px rgba(0,0,0,.35),
        0 10px 30px rgba(13,110,253,.12);

    animation:
        answerPopupShow
        .35s
        cubic-bezier(.18,.89,.32,1.28);

}


/* =========================================
   TOP LINE
========================================= */

.answer-popup-top{

    width:58px;

    height:5px;

    margin:
        0 auto 18px;

    border-radius:20px;

    background:
        linear-gradient(
            90deg,
            #0d6efd,
            #6610f2
        );

}


/* =========================================
   CLOSE BUTTON
========================================= */

.answer-popup-close{

    position:absolute;

    top:12px;

    right:12px;

    width:38px;

    height:38px;

    border:0;

    border-radius:50%;

    display:flex;

    align-items:center;

    justify-content:center;

    background:#f1f3f7;

    color:#667085;

    font-size:16px;

    cursor:pointer;

    transition:.25s;

}


.answer-popup-close:hover{

    background:#ffe6e6;

    color:#dc3545;

    transform:rotate(90deg);

}


/* =========================================
   ICON
========================================= */

.answer-popup-icon{

    width:76px;

    height:76px;

    margin:
        0 auto 14px;

    border-radius:50%;

    display:flex;

    align-items:center;

    justify-content:center;

    background:
        linear-gradient(
            135deg,
            #e8f1ff,
            #f0e9ff
        );

    box-shadow:
        0 10px 28px
        rgba(13,110,253,.12);

}


.answer-popup-icon i{

    font-size:34px;

    color:#dc3545;

}


/* =========================================
   TITLE
========================================= */

.answer-popup-title{

    font-size:21px;

    font-weight:800;

    color:#172033;

    margin-bottom:7px;

}


/* =========================================
   MESSAGE
========================================= */

.answer-popup-message{

    font-size:14px;

    line-height:1.65;

    color:#667085;

    margin-bottom:12px;

}


/* =========================================
   CIRCULAR LOADING
========================================= */

.answer-loader{

    width:112px;

    height:112px;

    margin:
        5px auto 16px;

    position:relative;

}


.answer-loader::before{

    content:"";

    position:absolute;

    inset:0;

    border-radius:50%;

    border:
        9px solid #edf1f7;

}


.answer-loader::after{

    content:"";

    position:absolute;

    inset:0;

    border-radius:50%;

    border:
        9px solid transparent;

    border-top-color:#0d6efd;

    border-right-color:#6610f2;

    animation:
        answerRotate
        1s linear infinite;

}


/* =========================================
   LOADER CENTER
========================================= */

.answer-loader-center{

    position:absolute;

    inset:0;

    z-index:2;

    display:flex;

    flex-direction:column;

    align-items:center;

    justify-content:center;

}


.answer-loader-center i{

    color:#dc3545;

    font-size:20px;

    margin-bottom:4px;

}


.answer-loader-center span{

    color:#667085;

    font-size:11px;

    font-weight:700;

}


/* =========================================
   WARNING
========================================= */

.answer-popup-warning{

    background:#fff8e6;

    border:
        1px solid #ffe1a1;

    color:#8a6500;

    border-radius:13px;

    padding:
        10px 11px;

    font-size:12px;

    line-height:1.55;

    margin-bottom:14px;

}


.answer-popup-warning div + div{

    margin-top:6px;

}


/* =========================================
   OK
========================================= */

.answer-popup-ok{

    width:100%;

    border:0;

    border-radius:14px;

    padding:
        13px 18px;

    background:
        linear-gradient(
            135deg,
            #0d6efd,
            #6610f2
        );

    color:#fff;

    font-size:14px;

    font-weight:700;

    cursor:pointer;

    box-shadow:
        0 8px 22px
        rgba(13,110,253,.25);

    transition:.25s;

}


.answer-popup-ok:hover{

    transform:translateY(-2px);

}


.answer-popup-ok:active{

    transform:scale(.98);

}


/* =========================================
   ANIMATION
========================================= */

@keyframes answerRotate{

    from{

        transform:rotate(0deg);

    }

    to{

        transform:rotate(360deg);

    }

}


@keyframes answerPopupShow{

    from{

        opacity:0;

        transform:
            scale(.88)
            translateY(18px);

    }

    to{

        opacity:1;

        transform:
            scale(1)
            translateY(0);

    }

}


/* =========================================
   EMPTY
========================================= */

.empty{

    padding:45px 20px;

    text-align:center;

    border-radius:23px;

    background:var(--neo);

    box-shadow:
        8px 8px 18px var(--shadow-dark),
        -8px -8px 18px #fff;

}


.empty-icon{

    font-size:38px;

    color:var(--blue);

    margin-bottom:10px;

}


.empty-title{

    color:var(--title);

    font-size:17px;

    font-weight:800;

}


.empty-text{

    margin-top:5px;

    color:var(--muted);

    font-size:12px;

}


/* =========================================
   BACK BUTTON
========================================= */

.back-btn{

    display:flex;

    align-items:center;

    justify-content:center;

    gap:8px;

    width:max-content;

    margin:22px auto 0;

    padding:10px 17px;

    border-radius:14px;

    text-decoration:none;

    color:var(--title);

    background:var(--neo);

    box-shadow:
        4px 4px 9px var(--shadow-dark),
        -4px -4px 9px #fff;

    font-size:12px;

    font-weight:700;

}


/* =========================================
   MOBILE
========================================= */

@media(max-width:500px){

    body{

        padding:
            12px
            9px
            85px;

    }


    .header{

        padding:16px;

        border-radius:21px;

    }


    .header-icon{

        width:45px;

        height:45px;

        flex-basis:45px;

        font-size:19px;

        border-radius:14px;

    }


    .header-title{

        font-size:19px;

    }


    .student-card{

        padding:13px;

        border-radius:18px;

    }


    .student-photo{

        width:50px;

        height:50px;

        flex-basis:50px;

        border-radius:15px;

    }


    .result-card{

        padding:14px;

        border-radius:20px;

    }


    .marks-grid{

        gap:8px;

    }


    .mark-box{

        padding:11px 5px;

    }


    .mark-value{

        font-size:16px;

    }


    .mark-label{

        font-size:9px;

    }


    .exam-name{

        font-size:15px;

    }


    .answer-copy-popup{

        max-width:360px;

        padding:
            25px
            18px
            20px;

        border-radius:25px;

    }


    .answer-popup-title{

        font-size:20px;

    }


    .answer-loader{

        width:104px;

        height:104px;

    }

}


@media(max-width:350px){

    .marks-grid{

        grid-template-columns:1fr;

    }

}

</style>

</head>


<body>


<div class="page">


    <!-- HEADER -->

    <div class="header">


        <div class="header-top">


            <div class="header-icon">

                <i class="fa-solid fa-chart-line"></i>

            </div>


            <div>


                <h1 class="header-title">

                    मेरा परिणाम

                </h1>


                <div class="header-subtitle">

                    आपके सभी परीक्षा परिणाम यहाँ उपलब्ध हैं।

                </div>


            </div>


        </div>


    </div>


    <!-- STUDENT -->

    <?php


    $photo="../uploads/students/default.png";


    if(!empty($student['photo'])){


        $photoFile=
            "../uploads/students/"
            .$student['photo'];


        if(file_exists($photoFile)){

            $photo=$photoFile;

        }


    }


    ?>


    <div class="student-card">


        <img

            src="<?php echo h($photo); ?>"

            class="student-photo"

            alt="Student"

        >


        <div>


            <div class="student-name">

                <?php

                echo h(
                    $student['student_name']
                );

                ?>

            </div>


            <div class="student-meta">


                कक्षा:

                <?php

                echo h(
                    $student['class']
                );

                ?>


                <?php

                if(
                    !empty(
                        $student['admission_no']
                    )
                ){

                ?>


                    &nbsp; • &nbsp;


                    Admission No:


                    <?php

                    echo h(
                        $student['admission_no']
                    );

                    ?>


                <?php } ?>


            </div>


        </div>


    </div>


    <!-- RESULTS -->

    <?php if(count($results)>0){ ?>


        <?php foreach($results as $row){ ?>


            <?php


            $marks=
                (float)(
                    $row['marks'] ?? 0
                );


            $totalMarks=
                (float)(
                    $row['total_marks'] ?? 0
                );


            $percentage=
                (float)(
                    $row['percentage'] ?? 0
                );


            if(

                $percentage<=0

                &&

                $totalMarks>0

            ){

                $percentage=
                    ($marks/$totalMarks)*100;

            }


            $status=
                trim(
                    (string)(
                        $row['result_status']
                        ?? ''
                    )
                );


            ?>


            <div class="result-card">


                <div class="result-head">


                    <div>


                        <h2 class="exam-name">


                            <?php

                            echo h(
                                $row['exam_name']
                            );

                            ?>


                        </h2>


                        <div class="exam-label">

                            परीक्षा परिणाम

                        </div>


                    </div>


                    <?php if($status!=""){ ?>


                        <div

                            class="status
                            <?php

                            echo resultStatusClass(
                                $status
                            );

                            ?>"

                        >

                            <?php

                            echo h(
                                $status
                            );

                            ?>


                        </div>


                    <?php } ?>


                </div>


                <div class="marks-grid">


                    <div class="mark-box">


                        <div class="mark-value">


                            <?php

                            echo number_format(
                                $marks,
                                2
                            );

                            ?>


                        </div>


                        <div class="mark-label">

                            प्राप्त अंक

                        </div>


                    </div>


                    <div class="mark-box">


                        <div class="mark-value">


                            <?php

                            echo number_format(
                                $totalMarks,
                                2
                            );

                            ?>


                        </div>


                        <div class="mark-label">

                            कुल अंक

                        </div>


                    </div>


                    <div class="mark-box">


                        <div class="mark-value">


                            <?php

                            echo number_format(
                                $percentage,
                                2
                            );

                            ?>%


                        </div>


                        <div class="mark-label">

                            प्रतिशत

                        </div>


                    </div>


                </div>


                <div class="details">


                    <?php if(

                        isset(
                            $row['rank_position']
                        )

                        &&

                        $row['rank_position']!==""

                    ){ ?>


                        <div class="detail-row">


                            <div class="detail-label">

                                🏆 रैंक

                            </div>


                            <div class="detail-value">


                                <?php

                                echo h(
                                    $row['rank_position']
                                );

                                ?>


                            </div>


                        </div>


                    <?php } ?>


                    <?php if(

                        !empty(
                            $row['result_status']
                        )

                    ){ ?>


                        <div class="detail-row">


                            <div class="detail-label">

                                परिणाम

                            </div>


                            <div class="detail-value">


                                <?php

                                echo h(
                                    $row['result_status']
                                );

                                ?>


                            </div>


                        </div>


                    <?php } ?>


                </div>


                <?php if(

                    !empty(
                        $row['remarks']
                    )

                ){ ?>


                    <div class="remarks">


                        <div class="remarks-title">

                            शिक्षक की टिप्पणी

                        </div>


                        <div class="remarks-text">


                            <?php

                            echo nl2br(
                                h(
                                    $row['remarks']
                                )
                            );

                            ?>


                        </div>


                    </div>


                <?php } ?>


                <!--=================================
                    ANSWER COPY
                =================================-->

                <?php

                /*
                 * answer_copy normally contains:
                 * ResultFolder/Filename.pdf
                 *
                 * When no PDF was uploaded it must be empty.
                 * Older/wrong data such as "Monthly_Exam/" is also
                 * treated as unavailable because it is not a file.
                 */

                $answerCopyName = trim(
                    (string)($row['answer_copy'] ?? '')
                );

                $answerCopyName = str_replace('\\', '/', $answerCopyName);
                $answerCopyName = preg_replace('#/+#', '/', $answerCopyName);
                $answerCopyName = trim($answerCopyName, '/');

                $answerCopyParts = $answerCopyName === ''
                    ? []
                    : explode('/', $answerCopyName);

                $hasUnsafePart = in_array('..', $answerCopyParts, true);

                $answerCopyFile =
                    __DIR__
                    . '/../uploads/results/'
                    . $answerCopyName;

                $answerCopyAvailable =
                    $answerCopyName !== ''
                    && !$hasUnsafePart
                    && !str_ends_with($answerCopyName, '/')
                    && is_file($answerCopyFile);

                $answerCopyUrl = '';

                if($answerCopyAvailable){

                    $encodedParts = [];

                    foreach($answerCopyParts as $part){
                        if($part !== ''){
                            $encodedParts[] = rawurlencode($part);
                        }
                    }

                    $answerCopyUrl =
                        '/uploads/results/'
                        . implode('/', $encodedParts);
                }

                ?>

                <?php if($answerCopyAvailable){ ?>

                    <a
                        href="<?php echo h($answerCopyUrl); ?>"
                        class="answer-btn answer-copy-btn"
                    >
                        <i class="fa-solid fa-file-pdf"></i>
                        Answer Copy देखें
                    </a>

                <?php }else{ ?>


                    <div class="answer-unavailable-card">

                        <div class="answer-unavailable-image-wrap">

                            <img
                                src="/uploads/results/answer_copy_unavailable.png"
                                alt="उत्तर पुस्तिका उपलब्ध नहीं है"
                                class="answer-unavailable-image"
                                loading="lazy"
                            >

                        </div>

                        <div class="answer-unavailable-title">

                            उत्तर पुस्तिका उपलब्ध नहीं है

                        </div>

                        <div class="answer-unavailable-text">

                            आपकी उत्तर पुस्तिका अभी अपलोड नहीं की गई है।

                        </div>

                    </div>


                <?php } ?>


            </div>


        <?php } ?>


    <?php }else{ ?>


        <div class="empty">


            <div class="empty-icon">

                <i class="fa-solid fa-chart-line"></i>

            </div>


            <div class="empty-title">

                अभी कोई परिणाम उपलब्ध नहीं है

            </div>


            <div class="empty-text">

                जब आपका परिणाम जारी होगा,
                वह यहाँ दिखाई देगा।

            </div>


        </div>


    <?php } ?>


    <a

        href="dashboard.php"

        class="back-btn"

    >

        <i class="fa-solid fa-arrow-left"></i>

        Dashboard पर वापस जाएँ

    </a>


</div>


<!-- =================================================
     ANSWER COPY PDF
================================================= -->

<div id="answerPdfViewer">


    <iframe

        id="answerPdfFrame"

        title="Answer Copy"

    ></iframe>


</div>


<!-- =================================================
     PREMIUM ANSWER COPY POPUP
================================================= -->

<div id="answerCopyOverlay">


    <div class="answer-copy-popup">


        <!-- CLOSE -->

        <button

            type="button"

            class="answer-popup-close"

            id="answerPopupClose"

            aria-label="Close"

        >

            <i class="fa-solid fa-xmark"></i>

        </button>


        <!-- TOP LINE -->

        <div class="answer-popup-top"></div>


        <!-- ICON -->

        <div class="answer-popup-icon">


            <i class="fa-solid fa-file-pdf"></i>


        </div>


        <!-- TITLE -->

        <div class="answer-popup-title">

            Answer Copy खुल रही है

        </div>


        <!-- MESSAGE -->

        <div class="answer-popup-message">

            कृपया Answer Copy खुलने तक प्रतीक्षा करें।

        </div>


        <!-- CIRCULAR LOADER -->

        <div class="answer-loader">


            <div class="answer-loader-center">


                <i class="fa-solid fa-file-pdf"></i>


                <span>

                    Loading...

                </span>


            </div>


        </div>


        <!-- WARNING -->

        <div class="answer-popup-warning">


            <div>

                <i class="fa-solid fa-triangle-exclamation"></i>

                कृपया बार-बार Answer Copy पर क्लिक न करें।

            </div>


            <div>

                <i class="fa-solid fa-rotate"></i>

                कृपया पेज को Reload या App से Exit न करें।

            </div>


        </div>


        <!-- OK -->

        <button

            type="button"

            class="answer-popup-ok"

            id="answerPopupOk"

        >

            <i class="fa-solid fa-check me-2"></i>

            OK, Answer Copy खोलें

        </button>


    </div>

</div>


<!-- Common Fixed Bottom Navigation -->

<?php

require_once __DIR__ . '/../bottom_nav.php';

?>


<script src="/student/global-language.js"></script>


<script>

/* =================================================
   ANSWER COPY SYSTEM
================================================= */

(function(){


    const overlay =
        document.getElementById(
            "answerCopyOverlay"
        );


    const pdfViewer =
        document.getElementById(
            "answerPdfViewer"
        );


    const pdfFrame =
        document.getElementById(
            "answerPdfFrame"
        );


    const closeButton =
        document.getElementById(
            "answerPopupClose"
        );


    const okButton =
        document.getElementById(
            "answerPopupOk"
        );


    const answerButtons =
        document.querySelectorAll(
            ".answer-copy-btn"
        );


    let popupOpen=false;

    let currentUrl="";


    /* =============================================
       ANSWER COPY CLICK
    ============================================= */

    answerButtons.forEach(function(button){


        button.addEventListener(
            "click",
            function(event){


                /*
                 * Original link को अभी
                 * open नहीं होने देना है।
                 */

                event.preventDefault();


                /*
                 * अगर popup already खुला है
                 * तो नया click ignore।
                 */

                if(popupOpen){

                    return;

                }


                popupOpen=true;


                currentUrl=
                    this.getAttribute("href");


                /*
                 * पहले popup दिखाई देगा।
                 */

                overlay.style.display="flex";


                /*
                 * फिर Answer Copy PDF
                 * उसी page के पीछे iframe में
                 * load होगी।
                 */

                setTimeout(function(){

                    pdfFrame.src=currentUrl;

                    pdfViewer.style.display="block";

                },150);


            }

        );


    });


    /* =============================================
       OK BUTTON
    ============================================= */

    okButton.addEventListener(
        "click",
        function(){

            closePopup();

        }
    );


    /* =============================================
       CLOSE BUTTON
    ============================================= */

    closeButton.addEventListener(
        "click",
        function(){

            closePopup();

        }
    );


    /* =============================================
       BACKGROUND CLICK
    ============================================= */

    overlay.addEventListener(
        "click",
        function(event){

            if(event.target===overlay){

                closePopup();

            }

        }
    );


    /* =============================================
       ESC
    ============================================= */

    document.addEventListener(
        "keydown",
        function(event){

            if(

                event.key==="Escape"

                &&

                popupOpen

            ){

                closePopup();

            }

        }
    );


    /* =============================================
       CLOSE POPUP
    ============================================= */

    function closePopup(){

        overlay.style.display="none";

        popupOpen=false;

        /*
         * PDF viewer को hide नहीं कर रहे।
         *
         * Popup बंद होने के बाद Answer Copy
         * सामने दिखाई देगी।
         */

    }


})();

</script>


</body>

</html>