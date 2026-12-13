<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()==PHP_SESSION_NONE){
    session_start();
}

if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

/*=========================================
FILTER
=========================================*/

$search=trim($_GET['search'] ?? '');

$class=trim($_GET['class'] ?? '');

/*=========================================
LOAD STUDENTS
=========================================*/

$sql="

SELECT

id,
student_name,
father_name,
admission_no,
class,
mobile,
document_upload_permission

FROM students

WHERE status='Active'
AND approval_status='Approved'

";

$params=[];

if($class!=""){

$sql.=" AND class=? ";

$params[]=$class;

}

if($search!=""){

$sql.="

AND(

student_name LIKE ?

OR father_name LIKE ?

OR admission_no LIKE ?

OR mobile LIKE ?

)

";

$like="%".$search."%";

$params[]=$like;
$params[]=$like;
$params[]=$like;
$params[]=$like;

}

$sql.=" ORDER BY class ASC,student_name ASC";

$stmt=$conn->prepare($sql);

$stmt->execute($params);

?>
<!DOCTYPE html>

<html>

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>

Document Permission

</title>

<link

href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"

rel="stylesheet">

<link

rel="stylesheet"

href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

body{

background:#f4f7fb;

}

.header{

background:linear-gradient(135deg,#0d6efd,#2563eb);

padding:22px;

color:#fff;

border-radius:0 0 20px 20px;

}

.card-box{

background:#fff;

border:none;

border-radius:18px;

padding:22px;

box-shadow:0 5px 18px rgba(0,0,0,.08);

margin-top:25px;

}

</style>

</head>

<body>

<div class="header">

<div class="container">

<h2>

<i class="fa-solid fa-user-lock"></i>

Document Upload Permission

</h2>

<p class="mb-0">

Enable or Disable Student Upload Permission

</p>

</div>

</div>

<div class="container py-4">

<div class="card-box">

<form method="get">

<div class="row">

<div class="col-md-4">

<label class="form-label">

Search Student

</label>

<input

type="text"

name="search"

class="form-control"

placeholder="Name / Father / Admission"

value="<?php echo htmlspecialchars($search); ?>">

</div>

<div class="col-md-3">

<label class="form-label">

Class

</label>

<select

name="class"

class="form-select">

<option value="">

All Classes

</option>

<?php

for($i=1;$i<=10;$i++){

?>

<option

value="<?php echo $i; ?>"

<?php if($class==$i) echo "selected"; ?>>

Class <?php echo $i; ?>

</option>

<?php

}

?>

</select>

</div>

<div class="col-md-2 d-grid">

<label class="form-label">

&nbsp;

</label>

<button

class="btn btn-primary">

<i class="fa-solid fa-magnifying-glass"></i>

Search

</button>

</div>

<div class="col-md-3 d-grid">

<label class="form-label">

&nbsp;

</label>

<a

href="permissions.php"

class="btn btn-secondary">

Reset

</a>

</div>

</div>

</form>

<hr>
<div class="table-responsive">

<table class="table table-hover align-middle">

<thead class="table-dark">

<tr>

<th>#</th>

<th>Student</th>

<th>Admission</th>

<th>Class</th>

<th>Mobile</th>

<th>Status</th>

<th class="text-center">

Action

</th>

</tr>

</thead>

<tbody>

<?php

if($stmt->rowCount()==0){

?>

<tr>

<td colspan="7" class="text-center">

<div class="alert alert-warning mb-0">

No Student Found

</div>

</td>

</tr>

<?php

}else{

$i=1;

while($row=$stmt->fetch(PDO::FETCH_ASSOC)){

?>

<tr>

<td>

<?php echo $i++; ?>

</td>

<td>

<b>

<?php echo htmlspecialchars($row['student_name']); ?>

</b>

<br>

<small class="text-muted">

Father :

<?php echo htmlspecialchars($row['father_name']); ?>

</small>

</td>

<td>

<?php echo htmlspecialchars($row['admission_no']); ?>

</td>

<td>

<span class="badge bg-primary">

Class

<?php echo htmlspecialchars($row['class']); ?>

</span>

</td>

<td>

<?php echo htmlspecialchars($row['mobile']); ?>

</td>

<td>

<?php

if($row['document_upload_permission']==1){

?>

<span class="badge bg-success">

Upload Enabled

</span>

<?php

}else{

?>

<span class="badge bg-danger">

Upload Disabled

</span>

<?php

}

?>

</td>

<td class="text-center">

<button

class="btn btn-sm permissionBtn <?php echo ($row['document_upload_permission']==1)?'btn-danger':'btn-success'; ?>"

data-id="<?php echo $row['id']; ?>"

data-status="<?php echo $row['document_upload_permission']; ?>">

<?php

if($row['document_upload_permission']==1){

echo '<i class="fa-solid fa-lock"></i> Disable';

}else{

echo '<i class="fa-solid fa-lock-open"></i> Enable';

}

?>

</button>

</td>

</tr>

<?php

}

}

?>

</tbody>

</table>

</div>

</div>

<script>

document.querySelectorAll(".permissionBtn").forEach(function(btn){

btn.onclick=function(){

let studentId=this.dataset.id;

let status=this.dataset.status;

fetch(

"update_permission.php",

{

method:"POST",

headers:{

"Content-Type":"application/x-www-form-urlencoded"

},

body:

"id="+studentId+

"&status="+status

}

)

.then(res=>res.text())

.then(data=>{

if(data=="success"){

location.reload();

}else{

alert(data);

}

});

};

});

</script>