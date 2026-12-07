<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()==PHP_SESSION_NONE){
    session_name('PJMC_STUDENT_SESSION');
session_start();
}

if(!isset($_SESSION['student_id'])){
    header("Location:login.php");
    exit;
}

require_once("../config.php");

/* ==========================
Student Details
========================== */

$student_id=$_SESSION['student_id'];

$stmt=$conn->prepare("SELECT * FROM students WHERE id=?");
$stmt->execute([$student_id]);

$student=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$student){
    session_destroy();
    header("Location:login.php");
    exit;
}

/* ==========================
Profile Photo
========================== */

$photo="../uploads/students/default.png";

if(!empty($student['photo'])){

    $file="../uploads/students/".$student['photo'];

    if(file_exists($file)){
        $photo=$file;
    }

}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width,initial-scale=1">

<title>My Profile</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

*{margin:0;padding:0;box-sizing:border-box;font-family:'Segoe UI',Roboto,Arial,sans-serif}

:root{
  --neo:#e8ecf1;
  --dark:#2f3746;
  --title:#3b4453;
  --muted:#8a93a3;
  --shadow:#c3c9d1;
  --white:#ffffff;
  --red:#e0645f;
  --blue:#5b7fe0;
  --green:#5d9b76;
}

html{scroll-behavior:smooth}

body{
  min-height:100vh;
  padding:18px 12px 45px;
  color:var(--dark);
  background:var(--neo);
}

.profile-header,
.container{
  width:100%;
  max-width:720px;
  margin-left:auto;
  margin-right:auto;
}

.profile-header{
  padding:24px;
  border-radius:28px;
  background:var(--neo);
  text-align:center;
  color:var(--dark);
  box-shadow:10px 10px 24px var(--shadow),-10px -10px 24px var(--white);
  margin-bottom:24px;
}

.profile-photo-glow{
  position:relative;
  width:118px;
  height:118px;
  margin:0 auto 12px;
  display:flex;
  align-items:center;
  justify-content:center;
  isolation:isolate;
}

.profile-photo-glow::before{
  content:"";
  position:absolute;
  inset:0;
  border-radius:50%;
  background:conic-gradient(
    #5b7fe0,
    #8b5cf6,
    #22c55e,
    #06b6d4,
    #5b7fe0
  );
  animation:profileGlowRotate 5s linear infinite;
  box-shadow:
    0 0 22px rgba(91,127,224,.55),
    0 0 55px rgba(139,92,246,.25);
  z-index:-2;
}

.profile-photo-glow::after{
  content:"";
  position:absolute;
  inset:-14px;
  border-radius:50%;
  background:rgba(91,127,224,.22);
  filter:blur(18px);
  animation:profileGlowPulse 2s ease-in-out infinite;
  z-index:-3;
}

.profile-photo-glow img{
  width:108px;
  height:108px;
  padding:6px;
  border-radius:50%;
  object-fit:cover;
  border:4px solid var(--neo);
  background:var(--neo);
  box-shadow:
    0 0 0 2px rgba(255,255,255,.7),
    0 12px 35px rgba(0,0,0,.25);
  margin:0;
  position:relative;
  z-index:2;
}

@keyframes profileGlowRotate{
  to{transform:rotate(360deg)}
}

@keyframes profileGlowPulse{
  0%,100%{transform:scale(.92);opacity:.55}
  50%{transform:scale(1.08);opacity:1}
}

.profile-header h3{
  margin:0 0 5px;
  font-size:21px;
  font-weight:700;
  color:var(--title);
}

.profile-header p{
  margin:0 0 16px;
  font-size:13px;
  line-height:1.7;
  color:var(--muted);
}

.form-control,
.form-select,
textarea.form-control{
  min-height:46px;
  border:0!important;
  border-radius:14px!important;
  background:var(--neo)!important;
  color:var(--dark)!important;
  box-shadow:inset 5px 5px 10px var(--shadow),inset -5px -5px 10px var(--white)!important;
}

textarea.form-control{min-height:90px}

.form-control:focus,
.form-select:focus{
  outline:none;
  border:0!important;
  box-shadow:inset 5px 5px 10px var(--shadow),inset -5px -5px 10px var(--white)!important;
}

.form-control::placeholder{color:var(--muted)}

.form-label{
  margin-bottom:7px;
  color:var(--muted);
  font-size:13px;
  font-weight:700;
}

.readonly{color:var(--muted)!important}

.card{
  border:0!important;
  border-radius:22px!important;
  background:var(--neo)!important;
  margin-bottom:20px;
  box-shadow:7px 7px 16px var(--shadow),-7px -7px 16px var(--white)!important;
  overflow:hidden;
}

.card-header{
  border:0!important;
  padding:17px 18px!important;
  background:var(--neo)!important;
  color:var(--title)!important;
  box-shadow:inset 0 -1px 0 rgba(195,201,209,.25);
}

.card-header h5{
  margin:0;
  font-size:16px;
  font-weight:700;
}

.card-header i{margin-right:7px;color:var(--blue)}

.card-body{padding:20px}

.btn{
  border:0!important;
  border-radius:14px!important;
  min-height:45px;
  font-weight:700!important;
}

.btn-light,
.btn-success,
.btn-danger,
.btn-primary,
.btn-outline-secondary{
  background:var(--neo)!important;
  color:var(--blue)!important;
  box-shadow:5px 5px 10px var(--shadow),-5px -5px 10px var(--white)!important;
}

.btn-success{color:var(--green)!important}
.btn-danger{color:var(--red)!important}
.btn-outline-secondary{color:#6b7280!important}

.btn:active{
  transform:scale(.97);
  box-shadow:inset 4px 4px 8px var(--shadow),inset -4px -4px 8px var(--white)!important;
}

.alert{
  border:0!important;
  border-radius:15px!important;
  background:var(--neo)!important;
  color:#6b7280!important;
  box-shadow:inset 4px 4px 8px var(--shadow),inset -4px -4px 8px var(--white)!important;
}

.input-group{
  border-radius:14px;
  overflow:visible;
}

.input-group .form-control{
  border-radius:14px 0 0 14px!important;
}

.password-toggle{
  min-width:54px;
  min-height:46px;
  padding:0 10px;
  border:0!important;
  border-radius:0 14px 14px 0!important;
  background:var(--neo)!important;
  color:var(--dark)!important;
  font-size:22px;
  line-height:1;
  display:flex;
  align-items:center;
  justify-content:center;
  box-shadow:inset -5px 5px 10px var(--shadow),inset -5px -5px 10px var(--white)!important;
}

.password-toggle:active{
  transform:scale(.95);
}

.password-toggle span{
  display:block;
  line-height:1;
}

.logout-modal{
  display:none;
  position:fixed;
  inset:0;
  z-index:9999;
  background:rgba(232,236,241,.78);
  backdrop-filter:blur(7px);
  -webkit-backdrop-filter:blur(7px);
  align-items:center;
  justify-content:center;
  padding:18px;
}

.logout-modal.show{
  display:flex;
  animation:modalFade .2s ease;
}

.logout-modal-box{
  width:100%;
  max-width:420px;
  background:var(--neo);
  border-radius:24px;
  padding:28px 22px 22px;
  text-align:center;
  box-shadow:12px 12px 28px var(--shadow),-12px -12px 28px var(--white);
  animation:modalScale .25s ease;
}

.logout-icon{
  width:68px;
  height:68px;
  margin:0 auto 17px;
  border-radius:50%;
  display:flex;
  align-items:center;
  justify-content:center;
  background:var(--neo);
  color:var(--red);
  font-size:26px;
  box-shadow:inset 5px 5px 10px var(--shadow),inset -5px -5px 10px var(--white);
}

.logout-modal-box h3{
  margin:0 0 9px;
  font-size:21px;
  font-weight:700;
  color:var(--title);
}

.logout-modal-box p{
  margin:0 auto 22px;
  color:#6b7280;
  font-size:14px;
  line-height:1.6;
}

.logout-actions{display:flex;gap:12px}
.logout-actions button,.logout-actions a{
  flex:1;
  min-height:47px;
  border-radius:14px;
  display:flex;
  align-items:center;
  justify-content:center;
  gap:8px;
  font-size:14px;
  font-weight:700;
  text-decoration:none;
  cursor:pointer;
}

.cancel-btn{
  border:0;
  background:var(--neo);
  color:#6b7280;
  box-shadow:5px 5px 10px var(--shadow),-5px -5px 10px var(--white);
}

.confirm-logout-btn{
  background:var(--neo);
  color:var(--red);
  border:0;
  box-shadow:5px 5px 10px var(--shadow),-5px -5px 10px var(--white);
}

@keyframes modalFade{
  from{opacity:0}to{opacity:1}
}

@keyframes modalScale{
  from{opacity:0;transform:scale(.94) translateY(8px)}
  to{opacity:1;transform:scale(1) translateY(0)}
}

@media(max-width:600px){
  body{padding:12px 10px 30px}
  .profile-header{padding:20px;border-radius:26px;margin-bottom:18px}
  .profile-photo-glow{width:102px;height:102px}
  .profile-photo-glow img{width:92px;height:92px}
  .profile-header h3{font-size:19px}
  .profile-header p{font-size:12px}
  .card{border-radius:20px!important;margin-bottom:16px}
  .card-header{padding:15px 16px!important}
  .card-header h5{font-size:15px}
  .card-body{padding:16px}
  .row{--bs-gutter-x:12px}
  .col-md-6,.col-md-4{margin-bottom:14px!important}
  .logout-actions{flex-direction:column-reverse}
  .logout-actions button,.logout-actions a{width:100%}
}

@media(min-width:900px){
  .profile-header,.container{max-width:760px}
}

</style>

<style id="pjmc-dashboard-water-wave-style">
/* Paani ~90% tak bharta hai. Upar ~10% khali rehta hai jisme tez lehar
   chalti rehti hai aur lehar ki chotti (crest) 100% ko chhuti hai. */
.pjmc-wave-target{
    position:relative;
    isolation:isolate;
    overflow:hidden;
    touch-action:manipulation;
    -webkit-tap-highlight-color:transparent;
}
.pjmc-wave-target::before,
.pjmc-wave-target::after{
    content:"";
    position:absolute;
    left:0;
    top:100%;
    width:200%;
    height:200%;
    pointer-events:none;
    background-repeat:repeat-x,no-repeat;
    background-size:25% 6%,100% 95%;
    background-position:0 0,0 100%;
    transition:top .45s cubic-bezier(.22,.75,.28,1);
    will-change:top,transform;
}
/* peeche wali lehar (halki, ulti disha) */
.pjmc-wave-target::before{
    z-index:-2;
    opacity:.6;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 14' preserveAspectRatio='none'%3E%3Cpath d='M0 7 C12.5 14 37.5 14 50 7 S87.5 0 100 7 V14 H0 Z' fill='%2366e6ff'/%3E%3C/svg%3E"),linear-gradient(180deg,#66e6ff 0%,#2fa8ff 100%);
}
/* aage wali lehar (gehri) */
.pjmc-wave-target::after{
    z-index:-1;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 14' preserveAspectRatio='none'%3E%3Cpath d='M0 7 C12.5 0 37.5 0 50 7 S87.5 14 100 7 V14 H0 Z' fill='%2300d7ff'/%3E%3C/svg%3E"),linear-gradient(180deg,#00d7ff 0%,#168cff 45%,#006cff 100%);
}
.pjmc-wave-target.pjmc-wave-active::before{
    top:1%;
    animation:pjmcWaveBack .75s linear infinite;
}
.pjmc-wave-target.pjmc-wave-active::after{
    top:-1%;
    animation:pjmcWaveFront .95s linear infinite;
}
.pjmc-wave-target.pjmc-wave-active,
.pjmc-wave-target.pjmc-wave-active>span,
.pjmc-wave-target.pjmc-wave-active>i,
.pjmc-wave-target.pjmc-wave-active .language-arrow,
.pjmc-wave-target.pjmc-wave-active .card-title,
.pjmc-wave-target.pjmc-wave-active small{
    color:#fff!important;
}
/* translateX(-50%) = ek poora cycle, isliye loop bina jhatke chalta hai.
   Y me halka uchhal lehar ko upar-neeche karta hai. */
@keyframes pjmcWaveFront{
    0%{transform:translate(0,0)}
    50%{transform:translate(-25%,-1.5%)}
    100%{transform:translate(-50%,0)}
}
@keyframes pjmcWaveBack{
    0%{transform:translate(-50%,0)}
    50%{transform:translate(-25%,1.5%)}
    100%{transform:translate(0,0)}
}
@media(prefers-reduced-motion:reduce){
    .pjmc-wave-target::before,
    .pjmc-wave-target::after{
        transition:none;
        animation:none!important;
    }
}
</style>

</head>

<body>

<div class="profile-header">

<div class="profile-photo-glow">

<img src="<?php echo htmlspecialchars($photo); ?>" alt="Student Photo">

</div>

<h3>

<?php echo htmlspecialchars($student['student_name']); ?>

</h3>

<p>

Admission No :
<?php echo htmlspecialchars($student['admission_no']); ?>

<br>

Class :
<?php echo htmlspecialchars($student['class']); ?>

|

Roll :
<?php echo htmlspecialchars($student['roll_no'] ?? '-'); ?>

</p>

</div>

<div class="container mt-4">

<form

action="profile_update.php"

method="POST">
<!-- ==========================
Editable Details
========================== -->

<div class="card">

<div class="card-header bg-primary text-white">

<h5 class="mb-0">

<i class="fa-solid fa-user-pen"></i>

Editable Information

</h5>

</div>

<div class="card-body">

<div class="row">

<div class="col-md-6 mb-3">

<label class="form-label">

Mobile Number

</label>

<input

type="text"

name="mobile"

class="form-control"

value="<?php echo htmlspecialchars($student['mobile']); ?>"

maxlength="10"

required>

</div>

<div class="col-md-6 mb-3">

<label class="form-label">

Email

</label>

<input

type="email"

name="email"

class="form-control"

value="<?php echo htmlspecialchars($student['email'] ?? ''); ?>">

</div>

<div class="col-md-6 mb-3">

<label class="form-label">

Blood Group

</label>

<select

name="blood_group"

class="form-select">

<?php

$groups=[
"A+","A-","B+","B-","AB+","AB-","O+","O-"
];

foreach($groups as $g){

?>

<option

value="<?php echo $g; ?>"

<?php

if(($student['blood_group'] ?? '')==$g){

echo "selected";

}

?>>

<?php echo $g; ?>

</option>

<?php } ?>

</select>

</div>

<div class="col-md-6 mb-3">

<label class="form-label">

Address

</label>

<textarea

name="address"

rows="3"

class="form-control"><?php echo htmlspecialchars($student['address'] ?? ''); ?></textarea>

</div>

</div>

<div class="text-center mt-3">

<button

type="submit"

class="btn btn-success btn-lg">

<i class="fa-solid fa-floppy-disk"></i>

Save Changes

</button>

</div>

</div>

</div>
<!-- ==========================
Academic Details (Read Only)
========================== -->

<div class="card">

<div class="card-header bg-dark text-white">

<h5 class="mb-0">

<i class="fa-solid fa-graduation-cap"></i>

Academic Details

</h5>

</div>

<div class="card-body">

<div class="row">

<div class="col-md-6 mb-3">

<label class="form-label">

Student Name

</label>

<input

type="text"

class="form-control readonly"

value="<?php echo htmlspecialchars($student['student_name']); ?>"

readonly>

</div>

<div class="col-md-6 mb-3">

<label class="form-label">

Father Name

</label>

<input

type="text"

class="form-control readonly"

value="<?php echo htmlspecialchars($student['father_name']); ?>"

readonly>

</div>

<div class="col-md-6 mb-3">

<label class="form-label">

Admission Number

</label>

<input

type="text"

class="form-control readonly"

value="<?php echo htmlspecialchars($student['admission_no']); ?>"

readonly>

</div>

<div class="col-md-6 mb-3">

<label class="form-label">

Class

</label>

<input

type="text"

class="form-control readonly"

value="<?php echo htmlspecialchars($student['class']); ?>"

readonly>

</div>

<div class="col-md-6 mb-3">

<label class="form-label">

Roll Number

</label>

<input

type="text"

class="form-control readonly"

value="<?php echo htmlspecialchars($student['roll_no']); ?>"

readonly>

</div>

<div class="col-md-6 mb-3">

<label class="form-label">

Status

</label>

<input

type="text"

class="form-control readonly"

value="<?php echo htmlspecialchars($student['status']); ?>"

readonly>

</div>

</div>

<div class="alert alert-info mt-3">

<i class="fa-solid fa-circle-info"></i>

Academic Details केवल Admin द्वारा बदले जा सकते हैं।

</div>

</div>

</div>
<!-- ==========================
Security
========================== -->

<div class="card">

<div class="card-header bg-danger text-white">

<h5 class="mb-0">

<i class="fa-solid fa-lock"></i>

Security

</h5>

</div>

<div class="card-body">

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
type="button"
class="password-toggle"
onclick="togglePassword('current_password', this)"
aria-label="Password visibility">
<span>🙈</span>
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
type="button"
class="password-toggle"
onclick="togglePassword('new_password', this)"
aria-label="Password visibility">
<span>🙈</span>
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
type="button"
class="password-toggle"
onclick="togglePassword('confirm_password', this)"
aria-label="Password visibility">
<span>🙈</span>
</button>

</div>

</div>

</div>

<div class="d-grid gap-2 mt-3">

<button
type="submit"
class="btn btn-success btn-lg">

<i class="fa-solid fa-floppy-disk"></i>

Save Profile

</button>

<a
href="#"
class="btn btn-danger btn-lg"
onclick="openLogoutModal(); return false;">

<i class="fa-solid fa-right-from-bracket"></i>

Logout

</a>
<!-- Logout Confirmation Modal -->
<div id="logoutModal" class="logout-modal">

    <div class="logout-modal-box">

        <div class="logout-icon">
            <i class="fa-solid fa-right-from-bracket"></i>
        </div>

        <h3>Logout?</h3>

        <p>
            क्या आप बाहर निकालना चाहते हैं?
        </p>

        <div class="logout-actions">

            <button type="button"
                    class="cancel-btn"
                    onclick="closeLogoutModal()">
                Cancel
            </button>

            <a href="logout_all.php"
               class="confirm-logout-btn">
                <i class="fa-solid fa-right-from-bracket"></i>
                Logout
            </a>

        </div>

    </div>

</div>
</div>

</div>

</div>

</form>

</div>

<script>

function togglePassword(id,button){

    const input=document.getElementById(id);
    const icon=button.querySelector("span");

    if(!input || !icon) return;

    if(input.type==="password"){
        input.type="text";
        icon.textContent="🐵";
    }else{
        input.type="password";
        icon.textContent="🙈";
    }

}

function openLogoutModal(){
    document.getElementById("logoutModal").classList.add("show");
}

function closeLogoutModal(){
    document.getElementById("logoutModal").classList.remove("show");
}

// Validate the profile update form only (not unrelated forms).
document.querySelector('form[action="profile_update.php"]').addEventListener("submit",function(e){

let newPass=document.getElementById("new_password").value;

let confirmPass=document.getElementById("confirm_password").value;

if(newPass!="" && newPass!=confirmPass){

alert("New Password and Confirm Password do not match.");

e.preventDefault();

}

});


document.getElementById("logoutModal").addEventListener("click",function(e){
    if(e.target === this){
        closeLogoutModal();
    }
});

document.addEventListener("keydown",function(e){
    if(e.key === "Escape"){
        closeLogoutModal();
    }
});

</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>


<!-- Common Fixed Bottom Navigation -->
<?php require_once __DIR__ . '/bottom_nav.php'; ?>


<script src="/student/global-language.js"></script>
<script id="pjmc-dashboard-water-wave-script">
(function(){
    'use strict';

    if (window.__PJMC_DASHBOARD_WATER_WAVE__) return;
    window.__PJMC_DASHBOARD_WATER_WAVE__ = true;

    const selector = [
        'button',
        'a.btn',
        'a[class*="btn"]',
        'a.card-box',
        'a.policy-link',
        'a.contact-number',
        '.toggle-eye'
    ].join(',');

    const controls = Array.from(document.querySelectorAll(selector))
        .filter(function(el){
            return !el.classList.contains('profile-photo-button');
        });
    const pressedControls = new Set();

    function press(control){
        if (!control || control.disabled) return;
        control.classList.add('pjmc-wave-target','pjmc-wave-active');
        pressedControls.add(control);
    }

    function release(control){
        if (!control) return;
        control.classList.remove('pjmc-wave-active');
        pressedControls.delete(control);
    }

    function releaseAll(){
        pressedControls.forEach(function(control){
            control.classList.remove('pjmc-wave-active');
        });
        pressedControls.clear();
    }

    controls.forEach(function(control){
        control.classList.add('pjmc-wave-target');

        control.addEventListener('pointerdown',function(event){
            if (event.isPrimary === false) return;
            if (event.pointerType === 'mouse' && event.button !== 0) return;
            press(control);
        },{passive:true});

        control.addEventListener('pointerleave',function(event){
            if (event.pointerType === 'mouse') release(control);
        });

        control.addEventListener('keydown',function(event){
            if ((event.key === ' ' || event.key === 'Enter') && !event.repeat){
                press(control);
            }
        });

        control.addEventListener('keyup',function(event){
            if (event.key === ' ' || event.key === 'Enter') release(control);
        });

        control.addEventListener('blur',function(){
            release(control);
        });
    });

    /* Release safely even when the pointer is lifted outside the control. */
    document.addEventListener('pointerup',releaseAll,true);
    document.addEventListener('pointercancel',releaseAll,true);
    window.addEventListener('blur',releaseAll);
})();
</script>

</body>

</html>
