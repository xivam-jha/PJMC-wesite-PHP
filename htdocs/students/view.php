```php
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once("../../config.php");

if (!isset($_GET['id'])) {
    $_SESSION['error'] = "Invalid Student ID.";
    header("Location: index.php");
    exit;
}

$id = (int)$_GET['id'];

$stmt = $conn->prepare("SELECT * FROM students WHERE id = ?");
$stmt->execute([$id]);

if ($stmt->rowCount() == 0) {
    $_SESSION['error'] = "Student Not Found.";
    header("Location: index.php");
    exit;
}

$row = $stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Student Profile</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link rel="stylesheet" href="../assets/css/admin.css">

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid mt-4">

<div class="card shadow">

<div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">

<h4 class="mb-0">
<i class="fa-solid fa-user"></i>
Student Profile
</h4>

<a href="index.php" class="btn btn-light btn-sm">
<i class="fa-solid fa-arrow-left"></i>
Back
</a>

</div>

<div class="card-body">

<div class="row">

<div class="col-md-4 text-center border-end">

<?php

$photo = "../../assets/images/default-user.png";

if(!empty($row['photo']) && file_exists("../../uploads/students/".$row['photo']))
{
    $photo = "../../uploads/students/".$row['photo'];
}

?>

<img src="<?php echo $photo; ?>"
     alt="Student Photo"
     class="img-fluid rounded-circle border border-3 p-2 mb-3"
     width="180"
     height="180">

<h3><?php echo htmlspecialchars($row['student_name']); ?></h3>

<p class="text-muted">
Admission No :
<strong><?php echo htmlspecialchars($row['admission_no']); ?></strong>
</p>

<p>

<span class="badge bg-success">
Class <?php echo htmlspecialchars($row['class']); ?>
</span>

<span class="badge bg-info">
Section <?php echo htmlspecialchars($row['section']); ?>
</span>

</p>

</div>

<div class="col-md-8">

<table class="table table-bordered table-striped">

<tr>
<th width="220">Admission No</th>
<td>
<?php echo htmlspecialchars($row['admission_no']); ?>
</td>
</tr>

<tr>
<th>Student Name</th>
<td>
<?php echo htmlspecialchars($row['student_name']); ?>
</td>
</tr>

<tr>
<th>Father Name</th>
<td>
<?php echo htmlspecialchars($row['father_name']); ?>
</td>
</tr>

<tr>
<th>Mother Name</th>
<td>
<?php echo htmlspecialchars($row['mother_name']); ?>
</td>
</tr>

<tr>
<th>Class</th>
<td>
<?php echo htmlspecialchars($row['class']); ?>
</td>
</tr>

<tr>
<th>Section</th>
<td>
<?php echo htmlspecialchars($row['section']); ?>
</td>
</tr>

<tr>
<th>Roll Number</th>
<td>
<?php echo htmlspecialchars($row['roll_no']); ?>
</td>
</tr>

<tr>
<th>Mobile Number</th>
<td>
<?php echo htmlspecialchars($row['mobile']); ?>
</td>
</tr>

<!-- =========================
     AADHAAR NUMBER
========================= -->

<tr>
<th>
<i class="fa-solid fa-id-card"></i>
Aadhaar Number
</th>

<td>
<?php

$aadhaar = trim((string)($row['aadhaar_number'] ?? ''));

if($aadhaar !== ''){

    echo htmlspecialchars($aadhaar);

}else{

    echo '<span class="text-muted">Not Available</span>';

}

?>
</td>
</tr>

<tr>
<th>Date of Birth</th>
<td>
<?php echo htmlspecialchars($row['dob']); ?>
</td>
</tr>

<tr>
<th>Gender</th>
<td>
<?php echo htmlspecialchars($row['gender']); ?>
</td>
</tr>

<tr>
<th>Address</th>
<td>
<?php echo nl2br(htmlspecialchars($row['address'])); ?>
</td>
</tr>

<tr>
<th>Password</th>
<td>
<?php echo htmlspecialchars($row['password']); ?>
</td>
</tr>

</table>

<div class="mt-4">

<a href="edit.php?id=<?php echo $row['id']; ?>" class="btn btn-warning">

<i class="fa-solid fa-pen"></i>

Edit

</a>

<a href="#"
class="btn btn-danger"
onclick="event.preventDefault(); openSecurityModal('delete.php?id=<?php echo (int)$row['id']; ?>');">

<i class="fa-solid fa-trash"></i>

Delete

</a>

<a href="idcard.php?id=<?php echo $row['id']; ?>" class="btn btn-success">

<i class="fa-solid fa-id-card"></i>

ID Card

</a>

<button class="btn btn-primary" onclick="window.print()">

<i class="fa-solid fa-print"></i>

Print

</button>

</div>

</div>

</div>

</div>

</div>

</div>

</div>

<?php include("../includes/security_modal.php"); ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>
```
