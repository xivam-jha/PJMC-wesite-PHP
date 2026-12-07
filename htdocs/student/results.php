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

$stmt->execute([$studentId]);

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
      AND COALESCE(is_live,0)=1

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

    $status=strtolower(trim((string)$status));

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

html{
    scroll-behavior:smooth;
}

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
   ANSWER COPY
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

        $photoFile="../uploads/students/".$student['photo'];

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
                <?php echo h($student['student_name']); ?>
            </div>

            <div class="student-meta">

                कक्षा:
                <?php echo h($student['class']); ?>

                <?php if(!empty($student['admission_no'])){ ?>

                    &nbsp; • &nbsp;

                    Admission No:
                    <?php echo h($student['admission_no']); ?>

                <?php } ?>

            </div>

        </div>

    </div>


    <!-- RESULTS -->

    <?php if(count($results)>0){ ?>

        <?php foreach($results as $row){ ?>

            <?php

            $marks=(float)($row['marks'] ?? 0);

            $totalMarks=(float)($row['total_marks'] ?? 0);

            $percentage=(float)($row['percentage'] ?? 0);

            if(
                $percentage<=0 &&
                $totalMarks>0
            ){

                $percentage=
                    ($marks/$totalMarks)*100;

            }

            $status=
                trim((string)($row['result_status'] ?? ''));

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

                        <div class="status <?php
                            echo resultStatusClass($status);
                        ?>">

                            <?php echo h($status); ?>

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
                        isset($row['rank_position']) &&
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
                        !empty($row['result_status'])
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
                    !empty($row['remarks'])
                ){ ?>

                    <div class="remarks">

                        <div class="remarks-title">
                            शिक्षक की टिप्पणी
                        </div>

                        <div class="remarks-text">

                            <?php
                            echo nl2br(
                                h($row['remarks'])
                            );
                            ?>

                        </div>

                    </div>

                <?php } ?>


                <?php if(
                    !empty($row['answer_copy'])
                ){ ?>

                    <a
                        href="../uploads/results/<?php
                            echo rawurlencode(
                                $row['answer_copy']
                            );
                        ?>"
                        target="_blank"
                        class="answer-btn"
                    >

                        <i class="fa-solid fa-file-pdf"></i>

                        Answer Copy देखें

                    </a>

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



<!-- Common Fixed Bottom Navigation -->
<?php require_once __DIR__ . '/bottom_nav.php'; ?>


<script src="/student/global-language.js"></script>
</body>

</html>
