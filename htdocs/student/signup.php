
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once("../config.php");

$success = "";
$error = "";

$registered_name = "";
$registered_class = "";

if(isset($_POST['register'])){

    $student_name = trim($_POST['student_name']);
    $father_name  = trim($_POST['father_name']);
    $mobile       = trim($_POST['mobile']);
    $class        = trim($_POST['class']);
    $refer_by     = trim($_POST['refer_by'] ?? '');
    $password     = $_POST['password'];
    $confirm      = $_POST['confirm_password'];

    if($password != $confirm){

        $error = "Passwords do not match.";

    }else{

        // Check Mobile
        $check = $conn->prepare(
            "SELECT id FROM students WHERE mobile=?"
        );

        $check->execute([$mobile]);

        if($check->rowCount()>0){

            $error = "Mobile Number Already Registered.";

        }else{

            // Plain Password
            $plainPassword = $password;

            // Temporary Admission No
            $tempAdmission = "TMP".time();

            // Insert Student
            $stmt = $conn->prepare("
                INSERT INTO students
                (
                    admission_no,
                    student_name,
                    father_name,
                    class,
                    mobile,
                    password,
                    status,
                    approval_status,
                    refer_by
                )
                VALUES
                (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?
                )
            ");

            if($stmt->execute([
                $tempAdmission,
                $student_name,
                $father_name,
                $class,
                $mobile,
                $plainPassword,
                'Inactive',
                'Pending',
                $refer_by
            ])){

                $success = "आपकी जानकारी सफलता पूर्वक आपके शिक्षक को भेज दी गई है, सत्यापित होने के उपरांत आप लॉगिन कर पाएंगे.";

                $registered_name = $student_name;
                $registered_class = $class;

            }else{

                $error = "Registration Failed.";

            }

        }

    }

}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width, initial-scale=1.0">

<title>Student Registration</title>

<!-- Google Font -->

<link rel="preconnect"
href="https://fonts.googleapis.com">

<link rel="preconnect"
href="https://fonts.gstatic.com"
crossorigin>

<link
href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap"
rel="stylesheet">

<!-- Font Awesome -->

<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

/* ==========================================
   BASIC
========================================== */

*{
    box-sizing:border-box;
    margin:0;
    padding:0;
}

body{
    font-family:'Poppins',sans-serif;
    min-height:100vh;

    background:linear-gradient(
        135deg,
        #eff6ff 0%,
        #f8fafc 50%,
        #eef2ff 100%
    );

    display:flex;
    align-items:center;
    justify-content:center;

    padding:20px 15px;

    color:#1e293b;
}


/* ==========================================
   MAIN CARD
========================================== */

.register-card{
    width:100%;
    max-width:460px;

    background:#ffffff;

    border-radius:24px;

    padding:28px 22px 25px;

    box-shadow:
        0 15px 45px rgba(15,23,42,.12);
}


/* ==========================================
   HEADER
========================================== */

.header{
    text-align:center;
    margin-bottom:25px;
}

.logo{
    width:72px;
    height:72px;

    margin:0 auto 14px;

    border-radius:20px;

    background:linear-gradient(
        135deg,
        #2563eb,
        #4f46e5
    );

    color:#ffffff;

    display:flex;

    align-items:center;
    justify-content:center;

    font-size:30px;

    box-shadow:
        0 10px 25px rgba(37,99,235,.25);
}

.header h1{
    font-size:23px;
    font-weight:700;
    color:#0f172a;
    margin-bottom:5px;
}

.header p{
    font-size:13px;
    color:#64748b;
}


/* ==========================================
   ALERT
========================================== */

.alert{
    padding:13px 14px;

    border-radius:12px;
    margin-bottom:18px;

    font-size:13px;
    line-height:1.5;

    display:flex;
    align-items:flex-start;

    gap:10px;
}

.alert-success{
    background:#ecfdf5;
    color:#047857;

    border:1px solid #a7f3d0;
}

.alert-error{
    background:#fef2f2;
    color:#b91c1c;

    border:1px solid #fecaca;
}


/* ==========================================
   FORM GROUP
========================================== */

.form-group{
    margin-bottom:17px;
}

.form-group label{
    display:block;

    font-size:13px;
    font-weight:600;

    color:#334155;

    margin-bottom:7px;
}

.input-box{
    position:relative;
}

.input-box > i{
    position:absolute;

    left:14px;
    top:50%;

    transform:translateY(-50%);

    color:#64748b;

    font-size:15px;

    pointer-events:none;
}

input,
select{
    width:100%;
    height:50px;

    border:1px solid #dbe2ea;
    border-radius:12px;

    background:#f8fafc;

    padding:0 14px 0 42px;

    font-family:'Poppins',sans-serif;
    font-size:14px;

    color:#1e293b;

    outline:none;

    transition:.2s;
}

select{
    appearance:none;
    -webkit-appearance:none;

    cursor:pointer;
}

.input-box.select-box:after{
    content:"\f078";

    font-family:"Font Awesome 6 Free";
    font-weight:900;

    position:absolute;

    right:15px;
    top:50%;

    transform:translateY(-50%);

    color:#64748b;

    pointer-events:none;
}

input:focus,
select:focus{
    border-color:#2563eb;

    background:#ffffff;

    box-shadow:
        0 0 0 3px rgba(37,99,235,.10);
}


/* ==========================================
   PASSWORD
========================================== */

.password-box{
    position:relative;
}

.password-box input{
    padding-right:48px;
}

.password-toggle{
    position:absolute;

    right:0;
    top:0;

    width:48px;
    height:50px;

    border:none;

    background:transparent;

    color:#64748b;

    cursor:pointer;

    font-size:15px;
}


/* ==========================================
   REGISTER BUTTON
========================================== */

.register-btn{
    width:100%;
    height:52px;

    margin-top:5px;

    border:none;
    border-radius:13px;

    background:linear-gradient(
        135deg,
        #2563eb,
        #4f46e5
    );

    color:#ffffff;

    font-family:'Poppins',sans-serif;

    font-size:15px;
    font-weight:600;

    cursor:pointer;

    display:flex;
    align-items:center;
    justify-content:center;

    gap:9px;

    box-shadow:
        0 8px 20px rgba(37,99,235,.22);

    transition:.2s;
}

.register-btn:hover{
    transform:translateY(-1px);

    box-shadow:
        0 10px 25px rgba(37,99,235,.28);
}

.register-btn:active{
    transform:scale(.98);
}


/* ==========================================
   LOGIN
========================================== */

.login-section{
    text-align:center;

    margin-top:22px;
    padding-top:20px;

    border-top:1px solid #e5e7eb;
}

.login-section p{
    font-size:13px;
    color:#64748b;

    margin-bottom:10px;
}

.login-btn{
    display:inline-flex;

    align-items:center;
    justify-content:center;

    gap:7px;

    min-width:150px;
    height:43px;

    padding:0 18px;

    border-radius:11px;

    border:1px solid #2563eb;

    color:#2563eb;
    background:#ffffff;

    text-decoration:none;

    font-size:13px;
    font-weight:600;

    transition:.2s;
}

.login-btn:hover{
    background:#eff6ff;
}


/* ==========================================
   FOOTER
========================================== */

.footer{
    text-align:center;

    margin-top:18px;

    font-size:11px;

    color:#94a3b8;
}


/* ==========================================
   SUCCESS POPUP
========================================== */

.success-modal{
    position:fixed;
    inset:0;

    z-index:99999;

    background:rgba(15,23,42,.68);

    backdrop-filter:blur(7px);
    -webkit-backdrop-filter:blur(7px);

    display:flex;

    align-items:center;
    justify-content:center;

    padding:16px;

    animation:fadeIn .25s ease;
}

.success-modal-box{
    width:100%;
    max-width:420px;

    background:#ffffff;

    border-radius:24px;

    padding:28px 20px 20px;

    text-align:center;

    box-shadow:
        0 25px 70px rgba(0,0,0,.30);

    animation:popupIn .3s ease;
}


/* ==========================================
   SUCCESS ICON
========================================== */

.success-icon{
    width:76px;
    height:76px;

    margin:0 auto 16px;

    border-radius:50%;

    background:#dcfce7;

    color:#16a34a;

    display:flex;

    align-items:center;
    justify-content:center;

    font-size:34px;
}


/* ==========================================
   SUCCESS HEADING
========================================== */

.success-modal-box h2{
    font-size:20px;
    line-height:1.4;

    font-weight:700;

    color:#0f172a;

    margin-bottom:10px;
}


/* ==========================================
   DESCRIPTION
========================================== */

.success-description{
    font-size:13.5px;

    line-height:1.7;

    color:#64748b;

    margin-bottom:15px;
}


/* ==========================================
   STUDENT DETAILS
========================================== */

.student-info{
    background:#f8fafc;

    border:1px solid #e2e8f0;

    border-radius:14px;

    padding:12px 14px;

    margin-bottom:15px;

    text-align:left;
}

.student-info-row{
    display:flex;

    align-items:center;
    justify-content:space-between;

    gap:10px;

    padding:5px 0;

    font-size:13px;
}

.student-info-row span:first-child{
    color:#64748b;
}

.student-info-row span:last-child{
    color:#0f172a;

    font-weight:600;

    text-align:right;
}


/* ==========================================
   WAIT MESSAGE
========================================== */

.wait-message{
    background:#fff7ed;

    border:1px solid #fed7aa;

    color:#c2410c;

    border-radius:12px;

    padding:12px;

    margin-bottom:15px;

    font-size:12.5px;

    line-height:1.65;
}

.wait-message i{
    margin-right:5px;
}


/* ==========================================
   WHATSAPP BUTTON
========================================== */

.whatsapp-btn{
    width:100%;
    min-height:51px;

    border-radius:13px;

    background:#25D366;

    color:#ffffff;

    text-decoration:none;

    display:flex;

    align-items:center;
    justify-content:center;

    gap:9px;

    font-size:14px;
    font-weight:600;

    margin-bottom:10px;

    box-shadow:
        0 8px 20px rgba(37,211,102,.22);

    transition:.2s;
}

.whatsapp-btn:hover{
    background:#1ebe5d;

    color:#ffffff;

    transform:translateY(-1px);
}


/* ==========================================
   OK BUTTON
========================================== */

.popup-ok{
    width:100%;
    min-height:48px;

    border:1px solid #cbd5e1;
    border-radius:13px;

    background:#ffffff;

    color:#475569;

    font-family:'Poppins',sans-serif;

    font-size:14px;
    font-weight:600;

    cursor:pointer;

    transition:.2s;
}

.popup-ok:hover{
    background:#f8fafc;
}


/* ==========================================
   POPUP ANIMATION
========================================== */

@keyframes fadeIn{

    from{
        opacity:0;
    }

    to{
        opacity:1;
    }

}

@keyframes popupIn{

    from{
        opacity:0;

        transform:
            scale(.90)
            translateY(15px);
    }

    to{
        opacity:1;

        transform:
            scale(1)
            translateY(0);
    }

}


/* ==========================================
   MOBILE
========================================== */

@media(max-width:480px){

    body{
        padding:12px;

        align-items:flex-start;

        padding-top:18px;
    }

    .register-card{
        border-radius:20px;

        padding:24px 17px 21px;

        box-shadow:
            0 10px 30px rgba(15,23,42,.10);
    }

    .logo{
        width:65px;
        height:65px;

        border-radius:18px;

        font-size:27px;
    }

    .header{
        margin-bottom:22px;
    }

    .header h1{
        font-size:21px;
    }

    .form-group{
        margin-bottom:15px;
    }

    input,
    select{
        height:49px;
    }

    .password-toggle{
        height:49px;
    }

    .register-btn{
        height:51px;
    }

    .success-modal{
        padding:12px;
    }

    .success-modal-box{
        padding:25px 16px 18px;

        border-radius:21px;
    }

    .success-icon{
        width:68px;
        height:68px;

        font-size:30px;
    }

    .success-modal-box h2{
        font-size:18px;
    }

}


/* ==========================================
   SMALL PHONES
========================================== */

@media(max-width:360px){

    .register-card{
        padding:21px 14px;
    }

    .header h1{
        font-size:19px;
    }

    input,
    select{
        font-size:13px;
    }

}


/* =================================================
   PJMC PREMIUM NEUMORPHIC REGISTRATION THEME
   Electric Rotation Animation Removed
================================================= */

body{
    position:relative;

    isolation:isolate;

    overflow-x:hidden;

    background:#e7ebf0;

    color:#303943;
}


/* ==========================================
   FLOATING BACKGROUND
========================================== */

body::before,
body::after{
    content:"";

    position:fixed;

    display:block;

    border-radius:50%;

    pointer-events:none;

    z-index:-1;

    background:#e7ebf0;

    box-shadow:
        15px 15px 30px rgba(163,177,198,.45),
        -15px -15px 30px rgba(255,255,255,.8);

    animation:pjmcRegFloat 7s ease-in-out infinite;
}

body::before{
    width:185px;
    height:185px;

    left:-70px;

    top:8%;
}

body::after{
    width:135px;
    height:135px;

    right:-45px;

    bottom:7%;

    animation-delay:1.8s;
}

@keyframes pjmcRegFloat{

    0%,100%{
        transform:translateY(0);
    }

    50%{
        transform:translateY(-15px);
    }

}


/* ==========================================
   PREMIUM MAIN CARD
========================================== */

.register-card{
    position:relative;

    z-index:1;

    background:#e7ebf0;

    border:1px solid rgba(255,255,255,.6);

    border-radius:32px;

    box-shadow:
        20px 20px 40px rgba(163,177,198,.55),
        -20px -20px 40px rgba(255,255,255,.88);

    padding:30px 24px 26px;
}


/* ==========================================
   PREMIUM HEADER
========================================== */

.register-card .header{
    margin-bottom:27px;
}

.register-card .logo{
    width:82px;
    height:82px;

    border-radius:50%;

    background:#e7ebf0;

    color:#087cff;

    font-size:30px;

    border:1px solid rgba(255,255,255,.65);

    box-shadow:
        9px 9px 18px rgba(163,177,198,.55),
        -9px -9px 18px rgba(255,255,255,.9);

    transition:
        transform .35s ease,
        box-shadow .35s ease;
}

.register-card .logo:hover{
    transform:translateY(-4px) rotate(6deg);

    box-shadow:
        6px 6px 13px rgba(163,177,198,.5),
        -6px -6px 13px rgba(255,255,255,.9);
}

.register-card .header h1{
    color:#303943;

    font-size:25px;

    letter-spacing:-.4px;
}

.register-card .header p{
    color:#7c858e;

    line-height:1.55;
}


/* ==========================================
   PREMIUM FORM LABEL
========================================== */

.register-card .form-group label{
    color:#46515d;

    font-size:12px;

    font-weight:700;

    letter-spacing:.025em;
}


/* ==========================================
   PREMIUM INPUT BOX

   Electric Rotation Removed Completely
========================================== */

.register-card .input-box{
    position:relative;

    isolation:isolate;

    border-radius:17px;
}

.register-card input,
.register-card select{
    position:relative;

    z-index:1;

    height:52px;

    border:1px solid rgba(255,255,255,.42);

    border-radius:15px;

    background:#e7ebf0;

    color:#303943;

    box-shadow:
        inset 6px 6px 12px rgba(163,177,198,.52),
        inset -6px -6px 12px rgba(255,255,255,.92);

    transition:
        box-shadow .25s ease,
        background .25s ease;
}


/* ==========================================
   INPUT FOCUS
========================================== */

.register-card input:focus,
.register-card select:focus{
    border-color:transparent;

    background:#e7ebf0;

    box-shadow:
        inset 3px 3px 7px rgba(163,177,198,.5),
        inset -3px -3px 7px rgba(255,255,255,.92);
}

.register-card input::placeholder{
    color:#89929c;

    opacity:1;
}


/* ==========================================
   INPUT ICON
========================================== */

.register-card .input-box > i{
    z-index:3;

    color:#718092;
}

.register-card .input-box:focus-within > i{
    color:#006cff;
}

.register-card .input-box.select-box::after{
    z-index:3;

    color:#006cff;
}


/* ==========================================
   PASSWORD TOGGLE
========================================== */

.register-card .password-toggle{
    z-index:4;

    top:1px;
    right:2px;

    width:45px;
    height:50px;

    border-radius:50%;

    color:#718092;

    background:transparent;

    transition:
        color .2s ease,
        transform .2s ease;
}

.register-card .password-toggle:hover{
    color:#006cff;

    transform:scale(1.08);
}


/* ==========================================
   PREMIUM REGISTER BUTTON
========================================== */

.register-card .register-btn{
    position:relative;

    isolation:isolate;

    overflow:hidden;

    height:55px;

    border-radius:17px;

    border:1px solid rgba(255,255,255,.55);

    background:#e7ebf0;

    color:#006cff;

    box-shadow:
        8px 8px 16px rgba(163,177,198,.6),
        -8px -8px 16px rgba(255,255,255,.9);

    transition:
        color .3s ease,
        transform .3s ease,
        box-shadow .3s ease;
}

.register-card .register-btn::before{
    content:"";

    position:absolute;

    inset:0;

    z-index:-1;

    background:linear-gradient(
        110deg,
        #006cff,
        #00cfff,
        #006cff
    );

    background-size:200% 100%;

    transform:translateY(101%);

    transition:transform .35s ease;
}

.register-card .register-btn:hover::before{
    transform:translateY(0);

    animation:pjmcRegButtonMove 1.5s linear infinite;
}

@keyframes pjmcRegButtonMove{

    from{
        background-position:0 50%;
    }

    to{
        background-position:200% 50%;
    }

}

.register-card .register-btn:hover{
    color:#fff;

    transform:translateY(-2px);

    box-shadow:
        0 10px 25px rgba(0,114,255,.28);
}

.register-card .register-btn:active{
    transform:scale(.98);
}


/* ==========================================
   PREMIUM LOGIN SECTION
========================================== */

.register-card .login-section{
    border-top:1px solid rgba(137,146,156,.2);
}

.register-card .login-btn{
    min-width:160px;
    height:46px;

    border:1px solid rgba(0,108,255,.35);

    border-radius:50px;

    background:#e7ebf0;

    color:#006cff;

    box-shadow:
        7px 7px 14px rgba(163,177,198,.5),
        -7px -7px 14px rgba(255,255,255,.88);
}

.register-card .login-btn:hover{
    background:#087cff;

    color:#fff;

    transform:translateY(-2px);

    box-shadow:
        0 8px 22px rgba(0,114,255,.25);
}


/* ==========================================
   PREMIUM FOOTER
========================================== */

.register-card .footer{
    color:#7c858e;

    line-height:1.7;
}


/* ==========================================
   PREMIUM ALERTS
========================================== */

.register-card .alert-success,
.register-card .alert-error{
    border-radius:15px;

    box-shadow:
        0 4px 12px rgba(40,55,75,.04);
}


/* ==========================================
   PREMIUM SUCCESS POPUP
========================================== */

.success-modal-box{
    border:1px solid rgba(255,255,255,.75);

    box-shadow:
        0 25px 70px rgba(0,0,0,.30),
        inset 0 1px 0 rgba(255,255,255,.8);
}


/* ==========================================
   PREMIUM MOBILE RESPONSIVE
========================================== */

@media(max-width:480px){

    .register-card{
        border-radius:27px;

        padding:25px 18px 22px;

        box-shadow:
            14px 14px 28px rgba(163,177,198,.5),
            -14px -14px 28px rgba(255,255,255,.86);
    }

    .register-card .logo{
        width:72px;
        height:72px;

        font-size:27px;
    }

    .register-card .header h1{
        font-size:22px;
    }

}

@media(max-width:360px){

    .register-card{
        padding:21px 14px;
    }

    .register-card .header h1{
        font-size:20px;
    }

}


/* ==========================================
   REDUCED MOTION
========================================== */

@media(prefers-reduced-motion:reduce){

    body::before,
    body::after,
    .register-card .logo,
    .register-card .register-btn,
    .register-card .register-btn::before{

        animation-duration:.01ms !important;

        animation-iteration-count:1 !important;

        transition-duration:.01ms !important;

    }

}

</style>

</head>

<body>


<div class="register-card">


    <!-- HEADER -->

    <div class="header">

        <div class="logo">

            <i class="fa-solid fa-user-graduate"></i>

        </div>

        <h1>Student Registration</h1>

        <p>नीचे अपनी जानकारी भरें🖊️</p>

    </div>


    <!-- SUCCESS MESSAGE -->

    <?php
    if($success!=""){
    ?>

        <div class="alert alert-success">

            <i class="fa-solid fa-circle-check"></i>

            <div>

                <?php
                echo htmlspecialchars($success);
                ?>

            </div>

        </div>

    <?php
    }
    ?>


    <!-- ERROR MESSAGE -->

    <?php
    if($error!=""){
    ?>

        <div class="alert alert-error">

            <i class="fa-solid fa-circle-exclamation"></i>

            <div>

                <?php
                echo htmlspecialchars($error);
                ?>

            </div>

        </div>

    <?php
    }
    ?>


    <!-- REGISTRATION FORM -->

    <form method="POST">


        <!-- STUDENT NAME -->

        <div class="form-group">

            <label>अपना नाम लिखें😍</label>

            <div class="input-box">

                <i class="fa-solid fa-user"></i>

                <input
                    type="text"
                    name="student_name"
                    placeholder="Enter student name"
                    autocomplete="name"
                    required
                >

            </div>

        </div>


        <!-- FATHER NAME -->

        <div class="form-group">

            <label>पिता का नाम लिखें❤️</label>

            <div class="input-box">

                <i class="fa-solid fa-user-tie"></i>

                <input
                    type="text"
                    name="father_name"
                    placeholder="Enter father's name"
                    required
                >

            </div>

        </div>


        <!-- MOBILE -->

        <div class="form-group">

            <label>मोबाइल नंबर दर्ज करें📱</label>

            <div class="input-box">

                <i class="fa-solid fa-phone"></i>

                <input
                    type="tel"
                    name="mobile"
                    placeholder="अपना 10 अंक का मोबाईल नंबर डालें"
                    maxlength="10"
                    pattern="[0-9]{10}"
                    inputmode="numeric"
                    autocomplete="tel"
                    required
                >

            </div>

        </div>


        <!-- CLASS -->

        <div class="form-group">

            <label>आप किस क्लास मे पढ़ते हैं?🧑‍🎓</label>

            <div class="input-box select-box">

                <i class="fa-solid fa-graduation-cap"></i>

                <select name="class" required>

                    <option value="">
                        अपनी कक्षा चुनें
                    </option>

                    <option value="1">
                        Class 1
                    </option>

                    <option value="2">
                        Class 2
                    </option>

                    <option value="3">
                        Class 3
                    </option>

                    <option value="4">
                        Class 4
                    </option>

                    <option value="7">
                        Class 7
                    </option>

                    <option value="8">
                        Class 8
                    </option>

                    <option value="9">
                        Class 9
                    </option>

                    <option value="10">
                        Class 10
                    </option>

                    <option value="11">
                        Class 11
                    </option>

                    <option value="12">
                        Class 12
                    </option>

                    <option value="10">
                        सामान्य अध्ययन छात्र 🧑‍🎓
                    </option>

                </select>

            </div>

        </div>


        <!-- REFER BY -->

        <div class="form-group">

            <label>Refer By</label>

            <div class="input-box">

                <i class="fa-solid fa-user-plus"></i>

                <input
                    type="text"
                    name="refer_by"
                    placeholder="जिस विद्यार्थी ने आपको बताया उसका नाम"
                >

            </div>

        </div>


        <!-- PASSWORD -->

        <div class="form-group">

            <label>Password</label>

            <div class="input-box password-box">

                <i class="fa-solid fa-lock"></i>

                <input
                    type="password"
                    name="password"
                    id="password"
                    placeholder="कोई पासवर्ड चुने"
                    autocomplete="new-password"
                    required
                >

                <button
                    type="button"
                    class="password-toggle"
                    onclick="togglePassword('password','passwordIcon')"
                >

                    <i
                        id="passwordIcon"
                        class="fa-solid fa-eye"
                    ></i>

                </button>

            </div>

        </div>


        <!-- CONFIRM PASSWORD -->

        <div class="form-group">

            <label>Confirm Password</label>

            <div class="input-box password-box">

                <i class="fa-solid fa-lock"></i>

                <input
                    type="password"
                    name="confirm_password"
                    id="confirm_password"
                    placeholder="अपना पासवर्ड पुनः लिखें"
                    autocomplete="new-password"
                    required
                >

                <button
                    type="button"
                    class="password-toggle"
                    onclick="togglePassword('confirm_password','confirmIcon')"
                >

                    <i
                        id="confirmIcon"
                        class="fa-solid fa-eye"
                    ></i>

                </button>

            </div>

        </div>


        <!-- REGISTER BUTTON -->

        <button
            type="submit"
            name="register"
            class="register-btn"
        >

            <i class="fa-solid fa-user-plus"></i>

            जानकारी सबमिट करें😍😍😍

        </button>


    </form>


    <!-- LOGIN -->

    <div class="login-section">

        <p>
            Already have an account?
        </p>

        <a
            href="login.php"
            class="login-btn"
        >

            <i class="fa-solid fa-right-to-bracket"></i>

            Login

        </a>

    </div>


    <!-- FOOTER -->

    <div class="footer">

        <div>
            © 2026 Pawan Jha Mathematics Classes | All Rights Reserved.
        </div>

        <div>
            सभी सामग्री कॉपीराइट द्वारा सुरक्षित है। बिना अनुमति उपयोग प्रतिबंधित है।
        </div>

    </div>


</div>


<!-- ==========================================
     SUCCESS POPUP
========================================== -->

<?php
if($success!=""){
?>

<div
    class="success-modal"
    id="successModal"
>

    <div class="success-modal-box">


        <!-- SUCCESS ICON -->

        <div class="success-icon">

            <i class="fa-solid fa-circle-check"></i>

        </div>


        <!-- TITLE -->

        <h2>
            जानकारी सफलतापूर्वक भेज दी गई! 🎉
        </h2>


        <!-- DESCRIPTION -->

        <div class="success-description">

            आपकी जानकारी आपके शिक्षक को प्राप्त हो गई है।

            <br>

            आपका account अभी

            <strong>
                Admin Approval के लिए Pending
            </strong>

            है।

        </div>


        <!-- STUDENT DETAILS -->

        <div class="student-info">

            <div class="student-info-row">

                <span>👤 विद्यार्थी</span>

                <span>

                    <?php
                    echo htmlspecialchars($registered_name);
                    ?>

                </span>

            </div>


            <div class="student-info-row">

                <span>📚 कक्षा</span>

                <span>

                    Class

                    <?php
                    echo htmlspecialchars($registered_class);
                    ?>

                </span>

            </div>

        </div>


        <!-- WAIT MESSAGE -->

        <div class="wait-message">

            <i class="fa-solid fa-clock"></i>

            कृपया अब

            <strong>थोड़ा इंतज़ार करें।</strong>

            आपका account Admin द्वारा verify करके activate किया जाएगा।

            अगर आप account जल्दी activate करवाना चाहते हैं,

            तो नीचे WhatsApp पर message कर सकते हैं।

        </div>


        <?php

        /* ==========================================
           WHATSAPP MESSAGE
        ========================================== */

        $whatsapp_number = "919117921793";

        $whatsapp_message =
            "नमस्ते सर, मेरा नाम " .
            $registered_name .
            " है। मैं Class " .
            $registered_class .
            " में पढ़ता/पढ़ती हूँ। मैंने अभी registration किया है। कृपया मेरा account activate कर दीजिए।";

        $whatsapp_link =
            "https://wa.me/" .
            $whatsapp_number .
            "?text=" .
            urlencode($whatsapp_message);

        ?>


        <!-- WHATSAPP BUTTON -->

        <a
            href="<?php echo htmlspecialchars($whatsapp_link); ?>"
            target="_blank"
            rel="noopener"
            class="whatsapp-btn"
        >

            <i class="fa-brands fa-whatsapp"></i>

            WhatsApp पर Chat करें

        </a>


        <!-- OK BUTTON -->

        <button
            type="button"
            class="popup-ok"
            onclick="window.location.href='login.php';"
        >

            OK

        </button>


    </div>

</div>

<?php
}
?>


<script>

/* ==========================================
   PASSWORD SHOW / HIDE
========================================== */

function togglePassword(inputId, iconId){

    const input =
        document.getElementById(inputId);

    const icon =
        document.getElementById(iconId);

    if(input.type === "password"){

        input.type = "text";

        icon.classList.remove("fa-eye");

        icon.classList.add("fa-eye-slash");

    }else{

        input.type = "password";

        icon.classList.remove("fa-eye-slash");

        icon.classList.add("fa-eye");

    }

}


/* ==========================================
   MOBILE NUMBER
========================================== */

const mobileInput =
    document.querySelector('input[name="mobile"]');

if(mobileInput){

    mobileInput.addEventListener(
        "input",
        function(){

            this.value =
                this.value.replace(/[^0-9]/g,'');

        }
    );

}


/* ==========================================
   PASSWORD MATCH
========================================== */

const form =
    document.querySelector("form");

if(form){

    form.addEventListener(
        "submit",
        function(e){

            const password =
                document.getElementById("password").value;

            const confirmPassword =
                document.getElementById("confirm_password").value;

            if(password !== confirmPassword){

                e.preventDefault();

                alert("Passwords do not match.");

                return false;

            }

        }
    );

}


/* ==========================================
   CLOSE SUCCESS POPUP
========================================== */

function closeSuccessPopup(){

    const modal =
        document.getElementById("successModal");

    if(modal){

        modal.style.display = "none";

    }

}


/* ==========================================
   POPUP BACKGROUND CLICK
========================================== */

const successModal =
    document.getElementById("successModal");

if(successModal){

    successModal.addEventListener(
        "click",
        function(e){

            if(e.target === successModal){

                closeSuccessPopup();

            }

        }
    );

}

</script>


<script src="/student/global-language.js"></script>

</body>

</html>
