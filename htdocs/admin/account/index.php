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

$stmt=$conn->prepare("SELECT * FROM admins WHERE id=?");
$stmt->execute([$_SESSION['admin_id']]);

if($stmt->rowCount()==0){
    die("Admin Not Found");
}

$admin=$stmt->fetch(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>Admin Account</title>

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

<div class="card-header bg-primary text-white">

<h4 class="mb-0">

<i class="fa-solid fa-user-shield"></i>

Admin Account

</h4>

</div>

<div class="card-body">

<?php

if(isset($_SESSION['success'])){

?>

<div class="alert alert-success">

<?php

echo $_SESSION['success'];

unset($_SESSION['success']);

?>

</div>

<?php

}

?>

<?php

if(isset($_SESSION['error'])){

?>

<div class="alert alert-danger">

<?php

echo $_SESSION['error'];

unset($_SESSION['error']);

?>

</div>

<?php

}

?>

<form action="update.php" method="POST">

<input
type="hidden"
name="id"
value="<?php echo $admin['id']; ?>">
<div class="row">

<div class="col-md-6 mb-3">

<label class="form-label">

Admin Name

</label>

<input
type="text"
name="name"
class="form-control"
required
value="<?php echo htmlspecialchars($admin['name']); ?>">

</div>

<div class="col-md-6 mb-3">

<label class="form-label">

Username

</label>

<input
type="text"
name="username"
class="form-control"
required
value="<?php echo htmlspecialchars($admin['username']); ?>">

</div>

<div class="col-md-6 mb-3">

<label class="form-label">

Email Address

</label>

<input
type="email"
name="email"
class="form-control"
value="<?php echo htmlspecialchars($admin['email']); ?>">

</div>

<div class="col-md-6 mb-3">

<label class="form-label">

Mobile Number

</label>

<input
type="text"
name="phone"
class="form-control"
value="<?php echo htmlspecialchars($admin['phone']); ?>">

</div>

</div>

<hr>

<h5 class="text-primary mb-3">

<i class="fa-solid fa-lock"></i>

Change Password

</h5>

<div class="row">

<div class="col-md-4 mb-3">

<label class="form-label">

Current Password

</label>

<div class="input-group">

<input
type="password"
name="current_password"
id="current_password"
class="form-control">

<button
class="btn btn-outline-secondary"
type="button"
onclick="togglePassword('current_password')">

<i class="fa-solid fa-eye"></i>

</button>

</div>

</div>

<div class="col-md-4 mb-3">

<label class="form-label">

New Password

</label>

<div class="input-group">

<input
type="password"
name="new_password"
id="new_password"
class="form-control">

<button
class="btn btn-outline-secondary"
type="button"
onclick="togglePassword('new_password')">

<i class="fa-solid fa-eye"></i>

</button>

</div>

</div>

<div class="col-md-4 mb-3">

<label class="form-label">

Confirm Password

</label>

<div class="input-group">

<input
type="password"
name="confirm_password"
id="confirm_password"
class="form-control">

<button
class="btn btn-outline-secondary"
type="button"
onclick="togglePassword('confirm_password')">

<i class="fa-solid fa-eye"></i>

</button>

</div>

</div>

</div>
<div class="text-center mt-4">

<button
type="submit"
class="btn btn-success btn-lg">

<i class="fa-solid fa-floppy-disk"></i>

Save Changes

</button>

<a
href="../dashboard.php"
class="btn btn-secondary btn-lg">

<i class="fa-solid fa-arrow-left"></i>

Back

</a>

</div>

</form>

</div>

</div>

</div>

</div>

<script>

function togglePassword(id){

let input=document.getElementById(id);

if(input.type==="password"){

input.type="text";

}else{

input.type="password";

}

}

document.querySelector("form").addEventListener("submit",function(e){

let newPass=document.getElementById("new_password").value;

let confirmPass=document.getElementById("confirm_password").value;

if(newPass!="" && newPass!=confirmPass){

alert("New Password and Confirm Password do not match.");

e.preventDefault();

}

});

</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>
