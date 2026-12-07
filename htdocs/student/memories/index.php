<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()===PHP_SESSION_NONE){
    session_name('PJMC_STUDENT_SESSION');
session_start();
}

if(!isset($_SESSION['student_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

/* Student Details */

$stmt=$conn->prepare("
SELECT *
FROM students
WHERE id=?
");

$stmt->execute([$_SESSION['student_id']]);

$student=$stmt->fetch(PDO::FETCH_ASSOC);

/* Memories */

$memories=$conn->prepare("
SELECT *
FROM student_memories
WHERE student_id=?
ORDER BY created_at DESC
");

$memories->execute([$_SESSION['student_id']]);

?>
<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width,initial-scale=1">

<title>My Memories</title>

<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet">

<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

body{

background:#f5f7fb;

padding-bottom:90px;

}

.header{

background:linear-gradient(135deg,#4f46e5,#2563eb);

color:#fff;

padding:25px;

border-radius:0 0 25px 25px;

}

.memory-card{

border:none;

border-radius:18px;

overflow:hidden;

box-shadow:0 8px 25px rgba(0,0,0,.08);

margin-bottom:20px;

}

.memory-card img{

width:100%;

height:220px;

object-fit:cover;

}

.category{

background:#2563eb;

color:#fff;

padding:4px 10px;

border-radius:20px;

font-size:12px;

display:inline-block;

}

.fab{

position:fixed;

bottom:80px;

right:20px;

width:60px;

height:60px;

border-radius:50%;

background:#2563eb;

color:#fff;

font-size:24px;

display:flex;

align-items:center;

justify-content:center;

text-decoration:none;

box-shadow:0 8px 25px rgba(0,0,0,.3);

}

</style>

</head>

<body>

<div class="header">

<h3>

<i class="fa-solid fa-images"></i>

My Memories

</h3>

<p class="mb-0">

Welcome

<b>

<?php echo htmlspecialchars($student['student_name']); ?>

</b>

</p>

</div>

<div class="container mt-4">
<?php

if($memories->rowCount()>0){

while($row=$memories->fetch(PDO::FETCH_ASSOC)){

$photo="../../uploads/memories/default.jpg";

if(!empty($row['photo'])){

    $tmp="../../uploads/memories/".$row['photo'];

    if(file_exists($tmp)){

        $photo=$tmp;

    }

}

?>

<div class="card memory-card">

<img src="<?php echo $photo; ?>">

<div class="card-body">

<div class="d-flex justify-content-between">

<span class="category">

<?php echo htmlspecialchars($row['category']); ?>

</span>

<small class="text-muted">

<?php echo date("d M Y",strtotime($row['created_at'])); ?>

</small>

</div>

<h5 class="mt-3">

<?php echo htmlspecialchars($row['title']); ?>

</h5>

<p>

<?php echo nl2br(htmlspecialchars($row['description'])); ?>

</p>

<div class="d-flex justify-content-between align-items-center">

<div>

<?php

if($row['created_by_type']=="admin"){

?>

<span class="badge bg-primary">

<i class="fa-solid fa-user-shield"></i>

Admin

</span>

<?php

}else{

?>

<span class="badge bg-success">

<i class="fa-solid fa-user"></i>

Me

</span>

<?php

}

?>

</div>

<div>

<button class="btn btn-light btn-sm">

❤️

<?php echo $row['likes']; ?>

</button>

<a

href="view.php?id=<?php echo $row['id']; ?>"

class="btn btn-primary btn-sm">

Open

</a>

</div>

</div>

</div>

</div>

<?php

}

}else{

?>

<div class="text-center mt-5">

<img

src="https://cdn-icons-png.flaticon.com/512/4076/4076549.png"

style="width:120px;">

<h4 class="mt-3">

No Memories Yet

</h4>

<p class="text-muted">

Start creating your best moments ❤️

</p>

</div>

<?php

}

?>

<a

href="add.php"

class="fab">

<i class="fa-solid fa-plus"></i>

</a>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>


<!-- Common Fixed Bottom Navigation -->
<?php require_once __DIR__ . '/../bottom_nav.php'; ?>


<script src="/student/global-language.js"></script>
</body>

</html>