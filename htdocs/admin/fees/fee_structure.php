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

/* ==========================
Monthly Fee Structure
========================== */

$stmt=$conn->query("
SELECT *
FROM monthly_fee_structure
ORDER BY
CASE
WHEN class_name='Others' THEN 999
ELSE class_name+0
END
");

?>
<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>Monthly Fee Structure</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link rel="stylesheet" href="../assets/css/admin.css">

<style>

body{
background:#f4f6fb;
}

.card{
border:none;
border-radius:18px;
box-shadow:0 8px 20px rgba(0,0,0,.08);
}

.table th{
background:#0d6efd;
color:#fff;
text-align:center;
}

.table td{
vertical-align:middle;
text-align:center;
}

input[type=number]{
text-align:center;
}

</style>

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid mt-4">

<div class="d-flex justify-content-between align-items-center mb-4">

<h3>

<i class="fa-solid fa-money-bill-wave"></i>

Monthly Fee Structure

</h3>

<a href="index.php" class="btn btn-secondary">

<i class="fa-solid fa-arrow-left"></i>

Back

</a>

</div>
<div class="card shadow">

<div class="card-header bg-primary text-white">

<div class="row align-items-center">

<div class="col-md-6">

<h5 class="mb-0">

<i class="fa-solid fa-list"></i>

Class Wise Monthly Fee

</h5>

</div>

<div class="col-md-6 text-end">

<input

type="text"

id="searchClass"

class="form-control"

placeholder="Search Class..."

style="max-width:250px;display:inline-block;">

</div>

</div>

</div>

<div class="card-body p-0">

<div class="table-responsive">

<table

class="table table-bordered table-hover mb-0"

id="feeTable">

<thead>

<tr>

<th width="80">ID</th>

<th>Class</th>

<th width="220">Monthly Fee (₹)</th>

<th width="150">Action</th>

</tr>

</thead>

<tbody>

<?php

while($row=$stmt->fetch(PDO::FETCH_ASSOC)){

?>

<tr>

<td>

<?php echo $row['id']; ?>

</td>

<td>

<b>

Class

<?php echo htmlspecialchars($row['class_name']); ?>

</b>

</td>

<td>

<input

type="number"

class="form-control"

id="fee_<?php echo $row['id']; ?>"

value="<?php echo $row['monthly_fee']; ?>"

min="0">

</td>

<td>

<button

class="btn btn-success saveFee"

data-id="<?php echo $row['id']; ?>">

<i class="fa-solid fa-floppy-disk"></i>

Save

</button>

</td>

</tr>

<?php

}

?>

</tbody>

</table>

</div>

</div>

</div>
<script>

/* ==========================
Live Search
========================== */

document.getElementById("searchClass").addEventListener("keyup",function(){

let keyword=this.value.toLowerCase();

document.querySelectorAll("#feeTable tbody tr").forEach(function(row){

let text=row.innerText.toLowerCase();

row.style.display=text.includes(keyword) ? "" : "none";

});

});

/* ==========================
Save Monthly Fee
========================== */

document.querySelectorAll(".saveFee").forEach(function(btn){

btn.addEventListener("click",function(){

let id=this.dataset.id;

let monthly_fee=document.getElementById("fee_"+id).value;

fetch("save_fee_structure.php",{

method:"POST",

headers:{
"Content-Type":"application/x-www-form-urlencoded"
},

body:
"id="+encodeURIComponent(id)+
"&monthly_fee="+encodeURIComponent(monthly_fee)

})

.then(res=>res.json())

.then(res=>res.text())
.then(data=>{

console.log(data);

alert(data);

})

.catch(function(){

alert("Server Error.");

});

});

});

</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</div>

</body>

</html>