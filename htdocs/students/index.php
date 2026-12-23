<?php

error_reporting(E_ALL);
ini_set('display_errors', '0'); // Keep technical errors out of the public admin page.

if(session_status()===PHP_SESSION_NONE){
session_start();
}

if(!isset($_SESSION['admin_id'])){
header("Location:../login.php");
exit;
}

require_once("../../config.php");

// CSRF token consumed by admin/students/restrictions_api.php (Step 3).
if (empty($_SESSION['pjmc_restriction_csrf']) || !is_string($_SESSION['pjmc_restriction_csrf'])) {
    $_SESSION['pjmc_restriction_csrf'] = bin2hex(random_bytes(32));
}

// Store/compare restriction dates consistently with student/heartbeat.php.
$conn->exec("SET time_zone = '+05:30'");

// One query for all visible status badges; no per-student restriction queries.
$restrictionFlags = [];
$restrictionStmt = $conn->query("
    SELECT student_id, restriction_type
    FROM student_restrictions
    WHERE is_active = 1
      AND (blocked_until IS NULL OR blocked_until > NOW())
");
while ($restrictionRow = $restrictionStmt->fetch(PDO::FETCH_ASSOC)) {
    $restrictionFlags[(int)$restrictionRow['student_id']][(string)$restrictionRow['restriction_type']] = true;
}

/* ==========================
TOTAL STUDENTS
========================== */

$totalStudents=$conn->query("
    SELECT COUNT(*)
    FROM students
    WHERE approval_status='Approved'
")->fetchColumn();

/* ==========================
STUDENT LIST
========================== */

$sql="

SELECT

id,
admission_no,
username,
student_name,
father_name,
class,
section,
roll_no,
mobile,
aadhaar_number,
photo,
status,
approval_status

FROM students
WHERE approval_status='Approved'
ORDER BY id DESC

";

$stmt=$conn->query($sql);

?>
<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>Student Management</title>

<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet">

<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link
rel="stylesheet"
href="../assets/css/admin.css">

<style>

.table img{
width:50px;
height:50px;
border-radius:50%;
object-fit:cover;
border:2px solid #ddd;
}

.action-btn{
margin:2px;
}

.search-box{
min-width:260px;
}

.student-name{
font-weight:bold;
}

.badge-active{
background:#198754;
}

.badge-inactive{
background:#dc3545;
}

/* PJMC Premium Glass Restriction Manager */
.pjmc-restrict-action { background:linear-gradient(135deg,#152944,#25436c);color:#fff;border:1px solid #7aa9e675; }
.pjmc-restrict-action:hover { background:#294a78;color:#fff; }
.pjmc-restriction-tags { display:flex;gap:5px;flex-wrap:wrap;margin-top:7px; }
.pjmc-restriction-tags .badge { font-size:10px;font-weight:600; }
.pjmc-glass-modal {
  color:#edf4ff;border:1px solid rgba(160,194,251,.23);border-radius:24px;overflow:hidden;
  background:radial-gradient(circle at 10% 0%,rgba(59,130,246,.2),transparent 45%),
             linear-gradient(145deg,rgba(19,31,52,.98),rgba(8,15,29,.98));
  box-shadow:0 30px 95px rgba(0,0,0,.6),inset 0 1px rgba(255,255,255,.08);
  backdrop-filter:blur(25px);-webkit-backdrop-filter:blur(25px);
}
.pjmc-glass-modal .modal-header { border-bottom:1px solid #ffffff1c;padding:23px 25px; }
.pjmc-glass-modal .modal-body { padding:22px 25px 25px; }
.pjmc-glass-modal .modal-footer { border-top:1px solid #ffffff1c;padding:18px 25px; }
.pjmc-glass-modal .btn-close { filter:invert(1);opacity:.8; }
.pjmc-r-title { font-size:19px;font-weight:750;letter-spacing:-.3px;margin-bottom:4px; }
.pjmc-r-muted { color:#a5b7d3;font-size:12px; }
.pjmc-r-label { color:#c6d6ef;font-size:12px;font-weight:650;margin-bottom:7px; }
.pjmc-r-selector-grid { display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:20px; }
.pjmc-r-selector { width:100%;text-align:left;padding:16px;border-radius:16px;cursor:pointer;
  color:#d9e5f6;background:rgba(255,255,255,.045);border:1px solid rgba(255,255,255,.12);
  transition:background .18s,border-color .18s,transform .18s; }
.pjmc-r-selector:hover { background:rgba(255,255,255,.085);transform:translateY(-1px); }
.pjmc-r-selector[aria-pressed="true"] { border-color:#76aeff;box-shadow:inset 0 0 0 1px #76aeff4d,0 0 20px #3b82f620;background:#4675b828; }
.pjmc-r-selector .pjmc-r-selector-name { display:block;font-weight:700;font-size:14px;margin-bottom:9px; }
.pjmc-r-chip { display:inline-flex;align-items:center;gap:6px;border-radius:20px;padding:4px 9px;font-size:11px;font-weight:700; }
.pjmc-r-chip.open { color:#8ce3b7;background:#14583d66; }
.pjmc-r-chip.blocked { color:#ffd3d7;background:#87283677; }
.pjmc-r-surface { border:1px solid rgba(176,204,248,.14);border-radius:16px;
  background:rgba(255,255,255,.04);padding:16px;margin-bottom:17px; }
.pjmc-r-current-title { font-size:13px;font-weight:700;margin-bottom:8px; }
.pjmc-r-current-body {font-size:12px;color:#c3d4eb;white-space:pre-wrap;overflow-wrap:anywhere;}
.pjmc-glass-modal .form-control,.pjmc-glass-modal .form-select {
  background:#0a1830;color:#e9f3ff;border:1px solid #546782;border-radius:12px;
  min-height:44px;box-shadow:none; }
.pjmc-glass-modal .form-control:focus,.pjmc-glass-modal .form-select:focus {border-color:#75adff;box-shadow:0 0 0 3px #488cff2c;}
.pjmc-glass-modal textarea.form-control {min-height:74px;resize:vertical;}
.pjmc-glass-modal input[type="datetime-local"] {color-scheme:dark;}
.pjmc-r-submit { border:0;color:#fff;border-radius:12px;font-weight:700;padding:11px 17px;
  background:linear-gradient(125deg,#e44f66,#a62143); }
.pjmc-r-unblock {border:1px solid #38b98180;color:#d7ffe8;background:#0c643f59;border-radius:12px;font-weight:700;padding:10px 17px;}
.pjmc-r-unblock:hover {background:#10794e;color:#fff;}
.pjmc-r-submit:disabled,.pjmc-r-unblock:disabled {opacity:.5;cursor:not-allowed;}
.pjmc-r-history {max-height:180px;overflow:auto;display:grid;gap:8px;}
.pjmc-r-history-item {border-bottom:1px solid #ffffff15;padding:9px 0;font-size:12px;color:#c9d7eb;}
.pjmc-r-history-item:last-child {border-bottom:0;}
.pjmc-r-history-head {display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;font-weight:650;}
.pjmc-r-history-note {color:#aebed5;margin-top:5px;white-space:pre-wrap;overflow-wrap:anywhere;}
.pjmc-r-feedback {border-radius:12px;padding:10px 13px;margin-bottom:14px;font-size:13px;}
.pjmc-r-feedback.error {border:1px solid #ff8590;background:#83182e66;color:#ffdce0;}
.pjmc-r-feedback.ok {border:1px solid #4ce0a2;background:#0a78516b;color:#ccffeb;}
@media(max-width:575px){
  .pjmc-r-selector-grid {gap:8px;}
  .pjmc-r-selector {padding:12px;}
  .pjmc-glass-modal .modal-header {padding:17px;}
  .pjmc-glass-modal .modal-body {padding:15px;}
  .pjmc-glass-modal .modal-footer {padding:15px;}
  .pjmc-r-title {font-size:16px;}
}

</style>

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid mt-4">

<?php

if(isset($_SESSION['success'])){
?>

<div class="alert alert-success alert-dismissible fade show">

<?php
echo $_SESSION['success'];
unset($_SESSION['success']);
?>

<button class="btn-close" data-bs-dismiss="alert"></button>

</div>

<?php
}
?>

<?php

if(isset($_SESSION['error'])){
?>

<div class="alert alert-danger alert-dismissible fade show">

<?php
echo $_SESSION['error'];
unset($_SESSION['error']);
?>

<button class="btn-close" data-bs-dismiss="alert"></button>

</div>

<?php
}
?>

<div class="d-flex justify-content-between align-items-center flex-wrap mb-3">

<div>

<h3>

<i class="fa-solid fa-users"></i>

Student Management

</h3>

<small class="text-muted">

Total Students :
<b><?php echo $totalStudents; ?></b>

</small>

</div>

<div class="d-flex gap-2 align-items-center flex-wrap">

<select
id="classFilter"
class="form-select"
style="width:180px;">

<option value="">All Classes</option>

<?php

$classList=$conn->query("

SELECT DISTINCT class

FROM students

ORDER BY class+0

");

while($cls=$classList->fetch(PDO::FETCH_ASSOC)){

?>

<option value="<?php echo htmlspecialchars($cls['class']); ?>">

Class <?php echo htmlspecialchars($cls['class']); ?>

</option>

<?php
}
?>

</select>

<input
type="search"
id="studentSearch"
class="form-control search-box"
placeholder="Search Name / Mobile / Aadhaar / Admission"
autocomplete="off">

<a
href="add.php"
class="btn btn-primary">

<i class="fa-solid fa-user-plus"></i>

Add Student

</a>

<button
class="btn btn-success"
onclick="window.print();">

<i class="fa-solid fa-print"></i>

Print

</button>

</div>

</div>

<div class="card shadow">

<div class="card-body table-responsive">

<table
class="table table-bordered table-hover align-middle"
id="studentTable">

<thead class="table-dark text-center">

<tr>

<th>ID</th>

<th>Photo</th>

<th>Admission</th>

<th>Name</th>

<th>Father</th>

<th>Class</th>

<th>Mobile</th>

<th>Aadhaar</th>

<th>Username</th>

<th>Status</th>

<th width="300">

Action

</th>

</tr>

</thead>

<tbody>

<?php

if($stmt->rowCount()>0){

while($row=$stmt->fetch(PDO::FETCH_ASSOC)){

$photo="../../uploads/students/default.png";

if(!empty($row['photo'])){

$file="../../uploads/students/".$row['photo'];

if(file_exists($file)){

$photo=$file;

}

}

$accountBlocked = !empty($restrictionFlags[(int)$row['id']]['account']);
$photoBlocked = !empty($restrictionFlags[(int)$row['id']]['photo']);

?>

<tr data-class="<?php echo htmlspecialchars($row['class'] ?? ''); ?>">

<td class="text-center">

<?php echo (int)$row['id']; ?>

</td>

<td class="text-center">

<img
src="<?php echo htmlspecialchars($photo, ENT_QUOTES, 'UTF-8'); ?>"
alt="Student">

</td>

<td>

<?php echo htmlspecialchars($row['admission_no'] ?? '-'); ?>

</td>

<td>

<div class="student-name">

<?php echo htmlspecialchars($row['student_name'] ?? '-'); ?>

</div>

<small class="text-muted">

Roll :
<?php echo htmlspecialchars($row['roll_no'] ?? '-'); ?>

</small>

<div class="pjmc-restriction-tags" data-pjmc-restriction-tags="<?php echo (int)$row['id']; ?>">
<?php if ($accountBlocked): ?>
<span class="badge bg-danger"><i class="fa-solid fa-lock"></i> Account Block</span>
<?php endif; ?>
<?php if ($photoBlocked): ?>
<span class="badge bg-warning text-dark"><i class="fa-solid fa-camera"></i> Photo Block</span>
<?php endif; ?>
</div>

</td>

<td>

<?php echo htmlspecialchars($row['father_name'] ?? '-'); ?>

</td>

<td class="text-center">

<?php

echo htmlspecialchars($row['class'] ?? '-');

if(!empty($row['section'])){

echo " - ".htmlspecialchars($row['section']);

}

?>

</td>

<td>

<?php echo htmlspecialchars($row['mobile'] ?? '-'); ?>

</td>

<!-- ==========================
AADHAAR
========================== -->

<td>

<?php

$aadhaar = trim((string)($row['aadhaar_number'] ?? ''));

if($aadhaar !== ''){

echo htmlspecialchars($aadhaar);

}else{

echo '<span class="text-muted">-</span>';

}

?>

</td>

<td>

<?php echo htmlspecialchars($row['username'] ?? '-'); ?>

</td>

<td class="text-center">

<?php

if(($row['status'] ?? '')=="Active"){

?>

<span class="badge badge-active">

Active

</span>

<?php

}else{

?>

<span class="badge badge-inactive">

Inactive

</span>

<?php

}

?>

</td>

<td class="text-center">

<!-- ==========================
ACTION BUTTONS
========================== -->

<!-- Profile -->

<a
href="profile.php?id=<?php echo $row['id']; ?>"
class="btn btn-primary btn-sm action-btn"
title="Student Profile">

<i class="fa-solid fa-user"></i>

</a>

<!-- Collect Fee -->

<a
href="../fees/collect.php?student_id=<?php echo $row['id']; ?>"
class="btn btn-success btn-sm action-btn"
title="Collect Fee">

<i class="fa-solid fa-indian-rupee-sign"></i>

</a>

<!-- ID Card -->

<a
href="idcard.php?id=<?php echo $row['id']; ?>"
class="btn btn-info btn-sm action-btn"
target="_blank"
title="Print ID Card">

<i class="fa-solid fa-id-card"></i>

</a>

<!-- Edit -->

<a
href="edit.php?id=<?php echo $row['id']; ?>"
class="btn btn-warning btn-sm action-btn"
title="Edit Student">

<i class="fa-solid fa-pen"></i>

</a>

<!-- Change Password -->

<a
href="change_password.php?id=<?php echo $row['id']; ?>"
class="btn btn-secondary btn-sm action-btn"
title="Change Password">

<i class="fa-solid fa-key"></i>

</a>

<!-- Student Restrictions (Step 4) -->
<button type="button"
class="btn btn-sm action-btn pjmc-restrict-action"
title="Manage Account and Photo Restrictions"
data-student-id="<?php echo (int)$row['id']; ?>"
data-student-name="<?php echo htmlspecialchars((string)($row['student_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
onclick="pjmcOpenRestrictionModal(this)">
<i class="fa-solid fa-user-shield"></i>
</button>

<!-- Delete -->

<a
href="#"
class="btn btn-danger btn-sm action-btn"
title="Delete Student"
onclick="openSecurityModal(<?php echo (int)$row['id']; ?>);return false;">

<i class="fa-solid fa-trash"></i>

</a>

</td>

</tr>

<?php

}

}else{

?>

<tr>

<td colspan="11" class="text-center text-danger">

No Student Found

</td>

</tr>

<?php

}

?>

</tbody>

</table>

</div>

</div>

<!-- ==========================
PJMC RESTRICTION MANAGEMENT MODAL
========================== -->
<div class="modal fade" id="pjmcRestrictionModal" tabindex="-1"
     aria-labelledby="pjmcRestrictionModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content pjmc-glass-modal">
      <div class="modal-header">
        <div>
          <div class="pjmc-r-muted mb-1"><i class="fa-solid fa-shield-halved me-1"></i> PJMC • SUPER ADMIN</div>
          <h5 class="modal-title pjmc-r-title" id="pjmcRestrictionModalTitle">Student Restrictions</h5>
          <div id="pjmcRestrictionStudentName" class="pjmc-r-muted">छात्र की जानकारी लोड हो रही है...</div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <div id="pjmcRestrictionFeedback" class="pjmc-r-feedback d-none" role="alert"></div>

        <div class="pjmc-r-selector-grid" role="group" aria-label="Restriction Type">
          <button type="button" class="pjmc-r-selector" id="pjmcSelectAccount"
                  aria-pressed="true" onclick="pjmcSelectRestrictionType('account')">
            <span class="pjmc-r-selector-name"><i class="fa-solid fa-lock me-2"></i>Account Block</span>
            <span class="pjmc-r-chip open" id="pjmcAccountStatus">Loading...</span>
          </button>
          <button type="button" class="pjmc-r-selector" id="pjmcSelectPhoto"
                  aria-pressed="false" onclick="pjmcSelectRestrictionType('photo')">
            <span class="pjmc-r-selector-name"><i class="fa-solid fa-camera me-2"></i>Photo Block</span>
            <span class="pjmc-r-chip open" id="pjmcPhotoStatus">Loading...</span>
          </button>
        </div>

        <div class="pjmc-r-surface" aria-live="polite">
          <div class="pjmc-r-current-title" id="pjmcRestrictionCurrentTitle">वर्तमान स्थिति</div>
          <div class="pjmc-r-current-body" id="pjmcRestrictionCurrentBody">लोड हो रहा है...</div>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label class="pjmc-r-label" for="pjmcRestrictionDuration">Block Duration</label>
            <select id="pjmcRestrictionDuration" class="form-select" onchange="pjmcToggleCustomUntil()">
              <option value="1_hour">1 घंटा</option>
              <option value="1_day">1 दिन</option>
              <option value="7_days">7 दिन</option>
              <option value="custom">Custom Date &amp; Time</option>
              <option value="until_unblock">जब तक Admin Unblock न करे</option>
            </select>
          </div>
          <div class="col-md-6 d-none" id="pjmcRestrictionCustomWrap">
            <label class="pjmc-r-label" for="pjmcRestrictionCustomUntil">समाप्त होने का समय (भारत)</label>
            <input type="datetime-local" id="pjmcRestrictionCustomUntil" class="form-control">
          </div>
        </div>

        <div class="mb-3">
          <label class="pjmc-r-label" for="pjmcRestrictionReason">कारण (वैकल्पिक)</label>
          <textarea id="pjmcRestrictionReason" class="form-control" maxlength="500"
                    placeholder="उदाहरण: अनुचित प्रोफाइल फोटो या संस्थान के नियमों का उल्लंघन"></textarea>
          <div class="pjmc-r-muted mt-1">छात्र को Account/Photo Warning में यह कारण दिख सकता है।</div>
        </div>

        <div class="pjmc-r-surface mb-0">
          <div class="pjmc-r-current-title"><i class="fa-solid fa-clock-rotate-left me-2"></i>Restriction History</div>
          <div id="pjmcRestrictionHistory" class="pjmc-r-history" aria-live="polite">
            <span class="pjmc-r-muted">अभी कोई History नहीं है।</span>
          </div>
        </div>
      </div>

      <div class="modal-footer d-flex flex-wrap gap-2 justify-content-end">
        <button type="button" class="btn btn-outline-light" data-bs-dismiss="modal">बंद करें</button>
        <button type="button" class="pjmc-r-unblock" id="pjmcRestrictionUnblock"
                onclick="pjmcSaveRestriction('unblock')">
          <i class="fa-solid fa-lock-open me-1"></i> Unblock
        </button>
        <button type="button" class="pjmc-r-submit" id="pjmcRestrictionBlock"
                onclick="pjmcSaveRestriction('block')">
          <i class="fa-solid fa-shield-halved me-1"></i> Block / Update
        </button>
      </div>
    </div>
  </div>
</div>

<!-- ==========================
ADMIN SECURITY MODAL
========================== -->

<div class="modal fade" id="securityModal" tabindex="-1">

<div class="modal-dialog modal-dialog-centered">

<div class="modal-content">

<div class="modal-header bg-danger text-white">

<h5 class="modal-title">

<i class="fa-solid fa-lock"></i>

Admin Verification

</h5>

<button
type="button"
class="btn-close btn-close-white"
data-bs-dismiss="modal">
</button>

</div>

<div class="modal-body">

<label class="form-label">

Enter Admin Password

</label>

<input
type="password"
id="adminPassword"
class="form-control"
placeholder="Admin Password">

<div
id="passwordError"
class="text-danger mt-2">
</div>

</div>

<div class="modal-footer">

<button
class="btn btn-secondary"
data-bs-dismiss="modal">

Cancel

</button>

<button
class="btn btn-danger"
onclick="verifyPassword()">

Verify

</button>

</div>

</div>

</div>

</div>

<script>

let studentID=0;

function openSecurityModal(id){

studentID=id;

document.getElementById("adminPassword").value="";
document.getElementById("passwordError").innerHTML="";

new bootstrap.Modal(
document.getElementById("securityModal")
).show();

}

function verifyPassword(){

let password=document.getElementById("adminPassword").value;

fetch("/admin/security/verify.php",{

method:"POST",

headers:{
"Content-Type":"application/x-www-form-urlencoded"
},

body:"password="+encodeURIComponent(password)

})

.then(res=>res.json())

.then(data=>{

if(data.status==="success"){

window.location="delete.php?id="+studentID;

}else{

document.getElementById("passwordError").innerHTML=data.message;

}

})

.catch(()=>{

document.getElementById("passwordError").innerHTML="Server Error.";

});

}

/* ==========================
SEARCH + FILTER
========================== */

const search=document.getElementById("studentSearch");
const classFilter=document.getElementById("classFilter");

function filterStudents(){

let keyword=search.value.trim().toLowerCase();

let selectedClass=classFilter.value;

document.querySelectorAll("#studentTable tbody tr").forEach(function(row){

let text=row.innerText.toLowerCase();

let rowClass=row.dataset.class;

let show=text.includes(keyword)
&&
(selectedClass==="" || rowClass===selectedClass);

row.style.display=show ? "" : "none";

});

}

search.addEventListener("input",filterStudents);
classFilter.addEventListener("change",filterStudents);

</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
/* =========================================================
   STEP 4 — PJMC ADMIN RESTRICTION UI
   Backend: restrictions_api.php (Step 3)
   ========================================================= */
const PJMC_RESTRICTION_CSRF = <?php echo json_encode(
    $_SESSION['pjmc_restriction_csrf'],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
); ?>;

let pjmcSelectedStudentId = 0;
let pjmcSelectedType = 'account';
let pjmcRestrictionState = {account: {blocked: false}, photo: {blocked: false}};
let pjmcRestrictionBusy = false;
let pjmcRestrictionTick = null;

function pjmcRestrictionElement(id) { return document.getElementById(id); }

function pjmcFeedback(message, isError = false) {
    const el = pjmcRestrictionElement('pjmcRestrictionFeedback');
    el.textContent = message;
    el.className = 'pjmc-r-feedback ' + (isError ? 'error' : 'ok');
}

function pjmcClearFeedback() {
    const el = pjmcRestrictionElement('pjmcRestrictionFeedback');
    el.textContent = '';
    el.className = 'pjmc-r-feedback d-none';
}

function pjmcSetRestrictionBusy(busy) {
    pjmcRestrictionBusy = busy;
    pjmcRestrictionElement('pjmcRestrictionBlock').disabled = busy;
    pjmcRestrictionElement('pjmcRestrictionUnblock').disabled = busy ||
        !Boolean(pjmcRestrictionState[pjmcSelectedType]?.blocked);
}

function pjmcFormatIST(sqlDate) {
    if (!sqlDate) return 'जब तक Admin Unblock न करे';
    const date = new Date(String(sqlDate).replace(' ', 'T') + '+05:30');
    if (Number.isNaN(date.getTime())) return String(sqlDate);
    return new Intl.DateTimeFormat('hi-IN', {
        dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Kolkata'
    }).format(date);
}

function pjmcTimeRemaining(unixSeconds) {
    const seconds = Math.max(0, Math.ceil(Number(unixSeconds) - Date.now() / 1000));
    if (seconds === 0) return 'समय समाप्त — Refresh करने पर Update होगा';
    const days = Math.floor(seconds / 86400);
    const hours = Math.floor((seconds % 86400) / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    const secs = seconds % 60;
    return [days ? days + ' दिन' : '', hours + ' घंटे', minutes + ' मिनट', secs + ' सेकंड']
        .filter(Boolean).join(' ');
}

function pjmcToggleCustomUntil() {
    const custom = pjmcRestrictionElement('pjmcRestrictionDuration').value === 'custom';
    pjmcRestrictionElement('pjmcRestrictionCustomWrap').classList.toggle('d-none', !custom);
    const input = pjmcRestrictionElement('pjmcRestrictionCustomUntil');
    input.required = custom;
    if (custom) {
        const ist = new Date(Date.now() + (330 * 60000));
        input.min = ist.toISOString().slice(0, 16);
    }
}

function pjmcSelectRestrictionType(type) {
    if (type !== 'account' && type !== 'photo') return;
    pjmcSelectedType = type;
    pjmcRestrictionElement('pjmcSelectAccount').setAttribute('aria-pressed', String(type === 'account'));
    pjmcRestrictionElement('pjmcSelectPhoto').setAttribute('aria-pressed', String(type === 'photo'));
    pjmcRestrictionElement('pjmcRestrictionDuration').value = '1_hour';
    pjmcRestrictionElement('pjmcRestrictionCustomUntil').value = '';
    pjmcRestrictionElement('pjmcRestrictionReason').value = pjmcRestrictionState[type]?.reason || '';
    pjmcToggleCustomUntil();
    pjmcRenderRestrictionCurrent();
}

function pjmcRenderRestrictionCurrent() {
    const current = pjmcRestrictionState[pjmcSelectedType] || {blocked:false};
    const label = pjmcSelectedType === 'account' ? 'Account' : 'Photo Update';
    const blockBtn = pjmcRestrictionElement('pjmcRestrictionBlock');
    const unblockBtn = pjmcRestrictionElement('pjmcRestrictionUnblock');
    blockBtn.disabled = pjmcRestrictionBusy;
    unblockBtn.disabled = pjmcRestrictionBusy || !Boolean(current.blocked);
    pjmcRestrictionElement('pjmcRestrictionCurrentTitle').textContent = label + ' — वर्तमान स्थिति';

    let description = '';
    if (!current.blocked) {
        description = '✅ अनुमति चालू है। Student इस सुविधा का इस्तेमाल कर सकता है।';
    } else {
        description = '🔒 Admin द्वारा प्रतिबंधित।\n';
        description += 'कारण: ' + (current.reason || 'कोई कारण दर्ज नहीं') + '\n';
        description += 'अंतिम समय: ' + pjmcFormatIST(current.blocked_until);
        if (current.blocked_until_unix) {
            description += '\nशेष समय: ' + pjmcTimeRemaining(current.blocked_until_unix);
        }
    }
    pjmcRestrictionElement('pjmcRestrictionCurrentBody').textContent = description;

    for (const type of ['account', 'photo']) {
        const status = pjmcRestrictionElement(type === 'account' ? 'pjmcAccountStatus' : 'pjmcPhotoStatus');
        const blocked = Boolean(pjmcRestrictionState[type]?.blocked);
        status.className = 'pjmc-r-chip ' + (blocked ? 'blocked' : 'open');
        status.textContent = blocked ? '● Blocked' : '● Allowed';
    }
}

function pjmcUpdateRestrictionRowTags() {
    const tags = document.querySelector('[data-pjmc-restriction-tags="' + pjmcSelectedStudentId + '"]');
    if (!tags) return;
    tags.replaceChildren();
    for (const type of ['account', 'photo']) {
        if (!pjmcRestrictionState[type]?.blocked) continue;
        const badge = document.createElement('span');
        badge.className = type === 'account' ? 'badge bg-danger' : 'badge bg-warning text-dark';
        badge.textContent = type === 'account' ? '🔒 Account Block' : '📸 Photo Block';
        tags.appendChild(badge);
    }
}

function pjmcRenderRestrictionHistory(rows) {
    const list = pjmcRestrictionElement('pjmcRestrictionHistory');
    list.replaceChildren();
    if (!Array.isArray(rows) || rows.length === 0) {
        const empty = document.createElement('span');
        empty.className = 'pjmc-r-muted';
        empty.textContent = 'अभी कोई Restriction History नहीं है।';
        list.appendChild(empty);
        return;
    }
    for (const row of rows) {
        const item = document.createElement('div');
        item.className = 'pjmc-r-history-item';
        const head = document.createElement('div');
        head.className = 'pjmc-r-history-head';
        const action = document.createElement('span');
        action.textContent = (row.action === 'block' ? '🔒 BLOCK' : '🔓 UNBLOCK') +
            ' • ' + (row.restriction_type === 'account' ? 'Account' : 'Photo');
        const when = document.createElement('span');
        when.textContent = pjmcFormatIST(row.created_at);
        head.append(action, when);
        item.appendChild(head);
        if (row.reason || row.blocked_until) {
            const note = document.createElement('div');
            note.className = 'pjmc-r-history-note';
            note.textContent = (row.reason ? 'कारण: ' + row.reason : '') +
                (row.blocked_until ? '\nसमाप्ति: ' + pjmcFormatIST(row.blocked_until) : '');
            item.appendChild(note);
        }
        const byAdmin = document.createElement('div');
        byAdmin.className = 'pjmc-r-muted mt-1';
        byAdmin.textContent = 'Admin ID: ' + row.performed_by_admin_id;
        item.appendChild(byAdmin);
        list.appendChild(item);
    }
}

async function pjmcRestrictionApi(action, details = {}) {
    const form = new URLSearchParams({
        csrf_token: PJMC_RESTRICTION_CSRF,
        student_id: String(pjmcSelectedStudentId),
        restriction_type: pjmcSelectedType,
        action,
        ...details
    });
    const response = await fetch('restrictions_api.php', {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                  'Accept': 'application/json'},
        body: form.toString()
    });
    const result = await response.json();
    if (!response.ok || !result.success) {
        throw new Error(result.message || 'Unable to update restrictions.');
    }
    return result;
}

function pjmcApplyRestrictionResponse(result) {
    pjmcRestrictionState = result.restrictions || {account:{blocked:false},photo:{blocked:false}};
    pjmcRenderRestrictionCurrent();
    pjmcRenderRestrictionHistory(result.history);
    pjmcUpdateRestrictionRowTags();
}

async function pjmcLoadRestriction() {
    if (pjmcRestrictionBusy) return;
    const expectedStudentId = pjmcSelectedStudentId;
    pjmcSetRestrictionBusy(true);
    pjmcClearFeedback();
    try {
        const result = await pjmcRestrictionApi('get');
        if (expectedStudentId !== pjmcSelectedStudentId) return;
        pjmcApplyRestrictionResponse(result);
        pjmcRestrictionElement('pjmcRestrictionReason').value =
            pjmcRestrictionState[pjmcSelectedType]?.reason || '';
    } catch (error) {
        pjmcFeedback(error.message || 'Network error', true);
    } finally {
        pjmcSetRestrictionBusy(false);
    }
}

function pjmcOpenRestrictionModal(button) {
    const id = Number(button.dataset.studentId);
    if (!Number.isSafeInteger(id) || id < 1) return;
    pjmcSelectedStudentId = id;
    pjmcRestrictionState = {account:{blocked:false},photo:{blocked:false}};
    const name = button.dataset.studentName || 'Student';
    pjmcRestrictionElement('pjmcRestrictionStudentName').textContent =
        name + ' • ID ' + id;
    pjmcSelectRestrictionType('account');
    pjmcClearFeedback();
    pjmcRestrictionElement('pjmcRestrictionHistory').textContent = 'Loading...';
    bootstrap.Modal.getOrCreateInstance(pjmcRestrictionElement('pjmcRestrictionModal')).show();
    pjmcLoadRestriction();
    clearInterval(pjmcRestrictionTick);
    pjmcRestrictionTick = setInterval(() => {
        if (!pjmcRestrictionBusy) pjmcRenderRestrictionCurrent();
    }, 1000);
}

async function pjmcSaveRestriction(action) {
    if (pjmcRestrictionBusy || !pjmcSelectedStudentId) return;
    pjmcClearFeedback();
    const details = {};
    if (action === 'block') {
        details.duration = pjmcRestrictionElement('pjmcRestrictionDuration').value;
        details.custom_until = pjmcRestrictionElement('pjmcRestrictionCustomUntil').value;
        details.reason = pjmcRestrictionElement('pjmcRestrictionReason').value.trim();
        if (details.duration === 'custom' && !details.custom_until) {
            pjmcFeedback('Custom Date & Time चुनें।', true);
            return;
        }
    }
    const expectedStudentId = pjmcSelectedStudentId;
    pjmcSetRestrictionBusy(true);
    try {
        const result = await pjmcRestrictionApi(action, details);
        if (expectedStudentId !== pjmcSelectedStudentId) return;
        pjmcApplyRestrictionResponse(result);
        pjmcFeedback(result.message || 'Saved successfully.');
    } catch (error) {
        pjmcFeedback(error.message || 'Network error', true);
    } finally {
        pjmcSetRestrictionBusy(false);
    }
}

pjmcRestrictionElement('pjmcRestrictionModal').addEventListener('hidden.bs.modal', () => {
    clearInterval(pjmcRestrictionTick);
    pjmcRestrictionTick = null;
});
</script>

</div>

</body>

</html>
