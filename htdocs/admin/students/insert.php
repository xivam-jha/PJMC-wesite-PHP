```php
<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

session_start();

if(!isset($_SESSION['admin_id'])){
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

if($_SERVER['REQUEST_METHOD']!="POST"){
    header("Location:add.php");
    exit;
}

/* ==========================
GET FORM DATA
========================== */

$admission_no=trim($_POST['admission_no']);
$student_name=trim($_POST['student_name']);
$father_name=trim($_POST['father_name']);
$mother_name=trim($_POST['mother_name']);

$class=trim($_POST['class']);
$section=trim($_POST['section']);
$roll_no=trim($_POST['roll_no']);

$mobile=trim($_POST['mobile']);

/* ==========================
MOBILE MAX 10 DIGITS
========================== */

$mobile=preg_replace('/[^0-9]/','',$mobile);
$mobile=substr($mobile,0,10);

/* ==========================
AADHAAR NUMBER
========================== */

$aadhaar_number=trim($_POST['aadhaar_number'] ?? '');

$aadhaar_number=preg_replace('/[^0-9]/','',$aadhaar_number);
$aadhaar_number=substr($aadhaar_number,0,12);

$dob=$_POST['dob'];
$gender=$_POST['gender'];

$address=trim($_POST['address']);

$plainPassword=trim($_POST['password']);

$email="";
$blood_group="";

$username=$admission_no;

/* ==========================
PLAIN PASSWORD (PROJECT DESIGN)
========================== */

$plainPassword = trim($_POST['password'] ?? '');

/* ==========================
PHOTO
========================== */

$photo="";

if(isset($_FILES['photo']) && $_FILES['photo']['error']==0){

    $ext=strtolower(pathinfo($_FILES['photo']['name'],PATHINFO_EXTENSION));

    $allow=["jpg","jpeg","png","webp"];

    if(in_array($ext,$allow)){

        if(!is_dir("../../uploads/students")){
            mkdir("../../uploads/students",0777,true);
        }

        $photo=time().rand(1000,9999).".".$ext;

        move_uploaded_file(
            $_FILES['photo']['tmp_name'],
            "../../uploads/students/".$photo
        );

    }

}

try{

$insert=$conn->prepare("

INSERT INTO students(

admission_no,
username,
student_name,
father_name,
mother_name,
class,
section,
roll_no,
mobile,
aadhaar_number,
password,
student_password,
dob,
gender,
address,
photo,
email,
blood_group,
status,
fee_status,
approval_status

)

VALUES(

?,?,?,?,?,
?,?,?,?,?,
?,?,?,?,?,
?,?,?,?,?,
?,
?

)

");

$insert->execute([

$admission_no,
$username,
$student_name,
$father_name,
$mother_name,
$class,
$section,
$roll_no,
$mobile,

$aadhaar_number,

$plainPassword,       // Login Password

$plainPassword,       // Admin View Password

$dob,
$gender,
$address,
$photo,
$email,
$blood_group,

"Active",
"Pending",
"Approved"

]);

$_SESSION['success']="Student Added Successfully.";

header("Location:index.php");
exit;

}catch(PDOException $e){

$_SESSION['error']="Database Error : ".$e->getMessage();

header("Location:add.php");
exit;

}

?>
```
