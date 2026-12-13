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
Check Student ID
========================== */

if(!isset($_GET['id'])){
    die("Invalid Student");
}

$id=(int)$_GET['id'];

/* ==========================
Get Student
========================== */

$stmt=$conn->prepare("
SELECT
id,
student_name,
admission_no,
username,
password
FROM students
WHERE id=?
");

$stmt->execute([$id]);

if($stmt->rowCount()==0){
    die("Student Not Found");
}

$student=$stmt->fetch(PDO::FETCH_ASSOC);

/* ==========================
Update Password
========================== */

if($_SERVER['REQUEST_METHOD']=="POST"){

    $password=trim($_POST['password']);

    if($password==""){

        $error="Password cannot be empty.";

    }else{

        $update=$conn->prepare("
        UPDATE students
        SET password=?,
            student_password=?
        WHERE id=?
        ");

        if($update->execute([$password,$password,$id])){

            $_SESSION['success']="Student Password Changed Successfully.";

            header("Location:profile.php?id=".$id);
            exit;

        }else{

            $error="Unable to change password.";

        }

    }

}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>Change Student Password</title>

<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet">

<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link
rel="stylesheet"
href="../assets/css/admin.css">

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid mt-4">

<div class="row justify-content-center">

<div class="col-lg-6">

<div class="card shadow">

<div class="card-header bg-primary text-white">

<h4 class="mb-0">

<i class="fa-solid fa-key"></i>

Change Student Password

</h4>

</div>

<div class="card-body">

<?php if(isset($error)){ ?>

<div class="alert alert-danger">

<?php echo $error; ?>

</div>

<?php } ?>

<form method="POST">

<div class="mb-3">

<label class="form-label">

Student Name

</label>

<input
type="text"
class="form-control"
value="<?php echo htmlspecialchars($student['student_name']); ?>"
readonly>

</div>

<div class="mb-3">

<label class="form-label">

Admission No

</label>

<input
type="text"
class="form-control"
value="<?php echo htmlspecialchars($student['admission_no']); ?>"
readonly>

</div>

<div class="mb-3">

<label class="form-label">

Username

</label>

<input
type="text"
class="form-control"
value="<?php echo htmlspecialchars($student['username'] ?? ''); ?>"
readonly>

</div>

<div class="mb-3">

<label class="form-label">

New Password

</label>

<div class="input-group">

<input
type="password"
name="password"
id="password"
class="form-control"
value="<?php echo htmlspecialchars($student['password']); ?>"
required>

<button
class="btn btn-outline-secondary"
type="button"
onclick="togglePassword()">

<i class="fa-solid fa-eye"></i>

</button>

</div>

</div>

<div class="text-center">

<button
type="submit"
class="btn btn-success">

<i class="fa-solid fa-floppy-disk"></i>

Update Password

</button>

<a
href="profile.php?id=<?php echo $student['id']; ?>"
class="btn btn-secondary">

<i class="fa-solid fa-arrow-left"></i>

Back

</a>

</div>

</form>

</div>

</div>

</div>

</div>

</div>

</div>

<script>

function togglePassword(){

let p=document.getElementById("password");

if(p.type==="password"){

p.type="text";

}else{

p.type="password";

}

}

</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>