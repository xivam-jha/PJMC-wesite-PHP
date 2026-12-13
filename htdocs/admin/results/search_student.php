<?php
require_once('../../config.php');
$class=$_GET['class']??'';$search=trim($_GET['search']??'');
$sql="SELECT id,student_name,father_name,admission_no,class FROM students WHERE status='Active' AND approval_status='Approved'";$params=[];
if($class!==''){$sql.=' AND class=?';$params[]=$class;} if($search!==''){$sql.=' AND (student_name LIKE ? OR father_name LIKE ? OR admission_no LIKE ?)';$like="%$search%";$params=[$like,$like,$like,...$params];}
// Rebuild parameter order correctly when both filters exist
if($class!=='' && $search!==''){$params=[$class,$like,$like,$like];}
elseif($class!==''){$params=[$class];}
elseif($search!==''){$params=[$like,$like,$like];}
$sql.=' ORDER BY student_name ASC LIMIT 200';$stmt=$conn->prepare($sql);$stmt->execute($params);
while($row=$stmt->fetch(PDO::FETCH_ASSOC)){?><div class="student-item" data-id="<?php echo (int)$row['id'];?>" data-name="<?php echo htmlspecialchars($row['student_name'],ENT_QUOTES);?>" data-father="<?php echo htmlspecialchars($row['father_name'],ENT_QUOTES);?>" data-admission="<?php echo htmlspecialchars($row['admission_no'],ENT_QUOTES);?>"><strong><?php echo htmlspecialchars($row['student_name']);?></strong><br><small>Father: <?php echo htmlspecialchars($row['father_name']);?> | Admission: <?php echo htmlspecialchars($row['admission_no']);?></small></div><?php }
