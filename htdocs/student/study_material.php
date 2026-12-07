<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()==PHP_SESSION_NONE){
    session_name('PJMC_STUDENT_SESSION');
session_start();
}

if(!isset($_SESSION['student_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

/*=========================================
STUDENT DETAILS
=========================================*/

$stmt=$conn->prepare("
SELECT class,student_name
FROM students
WHERE id=?
LIMIT 1
");

$stmt->execute([$_SESSION['student_id']]);

$student=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$student){
    session_destroy();
    header("Location:../login.php");
    exit;
}

$class=$student['class'];

/*=========================================
SUBJECT LIST
=========================================*/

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

?>
<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>

Study Materials

</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link rel="stylesheet" href="../assets/css/student.css">

<style>

body{

background:#eef3fb;

}

.subject-card{

border:none;

border-radius:18px;

box-shadow:0 5px 15px rgba(0,0,0,.08);

transition:.3s;

cursor:pointer;

}

.subject-card:hover{

transform:translateY(-5px);

}

</style>

</head>

<body>


<div class="main-content">


<div class="container-fluid mt-4">

<div class="d-flex justify-content-between align-items-center mb-4">

<div>

<h2>

<i class="fa-solid fa-book-open text-primary"></i>

Study Materials

</h2>

<p class="text-muted">

Welcome,

<b><?php echo htmlspecialchars($student['student_name']); ?></b>

| Class <?php echo htmlspecialchars($class); ?>

</p>

</div>

</div>

<div class="row">
<?php

$colors=[
"primary",
"success",
"warning",
"danger",
"info",
"secondary"
];

$countStmt=$conn->prepare("
SELECT COUNT(*)
FROM study_material
WHERE FIND_IN_SET(?, class)
AND subject=?
");

$i=0;

foreach($subjects as $subject){

$countStmt->execute([
$class,
$subject
]);

$total=$countStmt->fetchColumn();

$color=$colors[$i % count($colors)];

?>

<div class="col-xl-3 col-lg-4 col-md-6 col-sm-6 mb-4">

<a
href="folders.php?subject=<?php echo urlencode($subject); ?>"
style="text-decoration:none;">

<div class="card subject-card">

<div class="card-body text-center">

<i class="fa-solid fa-folder-open fa-3x text-<?php echo $color; ?> mb-3"></i>

<h5 class="text-dark">

<?php echo htmlspecialchars($subject); ?>

</h5>

<p class="text-muted mb-0">

<?php echo $total; ?>

Materials

</p>

<?php if($total>0){ ?>

<span class="badge bg-success mt-2">

Available

</span>

<?php }else{ ?>

<span class="badge bg-secondary mt-2">

No Material

</span>

<?php } ?>

</div>

</div>

</a>

</div>

<?php

$i++;

}

?>

</div>

<hr class="my-4">

<div class="card shadow-sm">

<div class="card-body">

<h5>

<i class="fa-solid fa-circle-info text-primary"></i>

Information

</h5>

<p class="mb-0">

Only study materials available for your class are shown here.
Click any subject to view its folders and files.

</p>

</div>

</div>
</div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>

/*=========================
CARD HOVER EFFECT
=========================*/

document.querySelectorAll(".subject-card").forEach(function(card){

card.addEventListener("mouseenter",function(){

this.style.boxShadow="0 10px 25px rgba(13,110,253,.20)";

});

card.addEventListener("mouseleave",function(){

this.style.boxShadow="0 5px 15px rgba(0,0,0,.08)";

});

});

</script>


<!-- Common Fixed Bottom Navigation -->
<?php require_once __DIR__ . '/bottom_nav.php'; ?>


<script src="/student/global-language.js"></script>
</body>

</html>