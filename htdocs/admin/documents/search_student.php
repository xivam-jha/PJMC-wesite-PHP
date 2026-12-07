<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

session_start();

if(!isset($_SESSION['admin_id'])){
    exit;
}

require_once("../../config.php");

$search = trim($_GET['search'] ?? "");

$sql = "

SELECT

id,
student_name,
father_name,
admission_no,
class

FROM students

WHERE status='Active'
AND approval_status='Approved'

";

$params = [];

if($search!=""){

    $sql .= "

    AND (

        student_name LIKE ?

        OR father_name LIKE ?

        OR admission_no LIKE ?

    )

    ";

    $like="%".$search."%";

    $params=[$like,$like,$like];

}

$sql.=" ORDER BY student_name ASC LIMIT 30";

$stmt=$conn->prepare($sql);
$stmt->execute($params);

if($stmt->rowCount()==0){

echo '

<div class="alert alert-danger">

No Student Found

</div>

';

exit;

}

while($row=$stmt->fetch(PDO::FETCH_ASSOC)){

?>

<div

class="student-item card mb-2 p-3"

data-id="<?php echo $row['id']; ?>"

data-name="<?php echo htmlspecialchars($row['student_name']); ?>"

data-admission="<?php echo htmlspecialchars($row['admission_no']); ?>"

data-class="<?php echo htmlspecialchars($row['class']); ?>">

<div class="d-flex justify-content-between align-items-center">

<div>

<h6 class="mb-1">

<?php echo htmlspecialchars($row['student_name']); ?>

</h6>

<small>

Father :

<?php echo htmlspecialchars($row['father_name']); ?>

</small>

<br>

<small>

Admission :

<?php echo htmlspecialchars($row['admission_no']); ?>

</small>

</div>

<div>

<span class="badge bg-primary">

Class

<?php echo htmlspecialchars($row['class']); ?>

</span>

</div>

</div>

</div>

<?php

}

?>