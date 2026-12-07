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

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Fees</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

body{

background:#f4f7fb;

display:flex;

justify-content:center;

align-items:center;

height:100vh;

font-family:Arial,sans-serif;

}

.card{

max-width:550px;

width:100%;

border:none;

border-radius:20px;

box-shadow:0 10px 30px rgba(0,0,0,.15);

padding:40px;

text-align:center;

}

.icon{

font-size:80px;

color:#0d6efd;

margin-bottom:20px;

}

h2{

font-weight:bold;

margin-bottom:20px;

}

p{

font-size:18px;

color:#555;

line-height:30px;

}

.btn{

margin-top:25px;

padding:10px 30px;

font-size:18px;

}

</style>

</head>

<body>

<div class="card">

<div class="icon">

<i class="fa-solid fa-screwdriver-wrench"></i>

</div>

<h2>🚧 Feature Under Development</h2>

<p>

<strong>AI Module</strong>

chat पर अभी कार्य चल रहा है 
कृपया कुछ समय प्रतीक्षा करें 

<br><br>

यह सुविधा बहुत जल्द उपलब्ध होगी।

<br>

आपको हुई असुविधा के लिए हमें खेद है

</p>

<a href="dashboard.php" class="btn btn-primary">

<i class="fa-solid fa-arrow-left"></i>

Back to Dashboard

</a>

</div>


<!-- Common Fixed Bottom Navigation -->
<?php require_once __DIR__ . '/bottom_nav.php'; ?>


<script src="/student/global-language.js"></script>
</body>
</html>