<?php
session_start();
require_once("../../config.php");

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit;
}

$students = $conn->query("SELECT * FROM students ORDER BY id DESC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Student List</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">

<style>
body{
    background:#f4f6f9;
}
.card{
    margin-top:40px;
    border-radius:15px;
    box-shadow:0 5px 15px rgba(0,0,0,.15);
}
</style>

</head>
<body>

<div class="container">

<div class="card">

<div class="card-header bg-primary text-white">
<h3>Student List</h3>
</div>

<div class="card-body">

<table class="table table-bordered table-hover">

<thead class="table-dark">

<tr>
<th>ID</th>
<th>Photo</th>
<th>Name</th>
<th>Class</th>
<th>Mobile</th>
<th>Status</th>
<th>Action</th>
</tr>

</thead>

<tbody>
<?php while($row = $students->fetch(PDO::FETCH_ASSOC)){ ?>

<tr>

<td><?php echo $row['id']; ?></td>

<td>
<?php if($row['photo']!=""){ ?>
<img src="../../assets/uploads/students/<?php echo $row['photo']; ?>"
width="50"
height="50"
style="border-radius:50%;">
<?php } ?>
</td>

<td><?php echo $row['student_name']; ?></td>

<td><?php echo $row['class']; ?></td>

<td><?php echo $row['mobile']; ?></td>

<td>
<?php
if($row['status']=="Active"){
    echo "<span class='badge bg-success'>Active</span>";
}else{
    echo "<span class='badge bg-danger'>Inactive</span>";
}
?>
</td>

<td>

<a href="edit.php?id=<?php echo $row['id']; ?>"
class="btn btn-warning btn-sm">
<i class="fa fa-edit"></i>
</a>

<a href="#"
class="btn btn-danger btn-sm"
onclick="event.preventDefault(); openSecurityModal('delete.php?id=<?php echo (int)$row['id']; ?>');">
<i class="fa fa-trash"></i>
</a>

</td>

</tr>

<?php } ?>
</tbody>

</table>

<div class="mt-3">

<a href="add.php" class="btn btn-primary">
<i class="fa fa-user-plus"></i>
Add New Student
</a>

<a href="../dashboard.php" class="btn btn-secondary">
<i class="fa fa-arrow-left"></i>
Back to Dashboard
</a>

</div>

</div>

</div>

</div>

<?php include("../includes/security_modal.php"); ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>