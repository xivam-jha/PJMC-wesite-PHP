<?php
session_name('PJMC_STUDENT_SESSION');
session_start();

if(!isset($_SESSION['student_id'])){
    header("Location:login.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="hi">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1">

<title>होमवर्क</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

body{
background:#f5f7fb;
}

.card{
margin-top:80px;
border:none;
border-radius:15px;
box-shadow:0 10px 25px rgba(0,0,0,.12);
}

.icon{
font-size:70px;
color:#ffc107;
}

</style>

</head>

<body>

<div class="container">

<div class="row justify-content-center">

<div class="col-md-7">

<div class="card text-center">

<div class="card-body p-5">

<div class="icon">

<i class="fa-solid fa-book"></i>

</div>

<h3 class="mt-3">

होमवर्क ऑनलाइन उपलब्ध नहीं है।

</h3>

<p class="text-muted mt-3">

कृपया अपने शिक्षक से संपर्क करें या ऑफलाइन होमवर्क प्राप्त करें।

</p>

<a href="dashboard.php" class="btn btn-primary mt-3">

<i class="fa-solid fa-arrow-left"></i>

डैशबोर्ड पर वापस जाएँ

</a>

</div>

</div>

</div>

</div>

</div>


<!-- Common Fixed Bottom Navigation -->
<?php require_once __DIR__ . '/bottom_nav.php'; ?>


<script src="/student/global-language.js"></script>
</body>

</html>