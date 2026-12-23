<?php
/*
|--------------------------------------------------------------------------
| PJMC STUDENT LOGIN — PREMIUM APP INSTALL WARNING
|--------------------------------------------------------------------------
| Standalone PHP page.
| Change $playStoreUrl to your real Google Play Store app URL.
|--------------------------------------------------------------------------
*/

$playStoreUrl = "https://play.google.com/store/apps/";
$appName = "PJMC Student App";
?>
<!DOCTYPE html>
<html lang="hi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Student Login — <?= htmlspecialchars($appName) ?></title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Devanagari:wght@400;500;600;700;800&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>
*{
    box-sizing:border-box;
    margin:0;
    padding:0;
}

:root{
    --blue:#1278e8;
    --blue2:#238cf1;
    --navy:#173b6d;
    --red:#ed1223;
    --red2:#ff2636;
    --soft-red:#ffe4e7;
    --soft-blue:#e7f2ff;
    --gold:#f7ad18;
    --dark:#101828;
    --muted:#526273;
    --white:#fff;
}

html,body{
    min-height:100%;
}

body{
    font-family:Poppins,"Noto Sans Devanagari",sans-serif;
    background:
        radial-gradient(circle at 7% 13%,rgba(32,139,247,.24),transparent 22%),
        radial-gradient(circle at 93% 84%,rgba(32,139,247,.13),transparent 20%),
        linear-gradient(135deg,#eaf5ff 0%,#ffffff 44%,#f7fbff 100%);
    color:var(--dark);
    padding:24px;
    overflow-x:hidden;
}

.page{
    width:min(1200px,100%);
    margin:0 auto;
    position:relative;
    overflow:hidden;
    border-radius:34px;
    background:
        radial-gradient(circle at 50% 0%,rgba(255,255,255,.95),rgba(255,255,255,.7) 38%,transparent 64%),
        #fbfdff;
    box-shadow:0 28px 80px rgba(23,59,109,.16);
    min-height:1200px;
}

/* Decorative blue corner */
.page::before{
    content:"";
    position:absolute;
    left:-80px;
    top:-75px;
    width:440px;
    height:300px;
    background:linear-gradient(135deg,#188cf1,#5db4ff);
    border-bottom-right-radius:56% 66%;
    transform:rotate(-8deg);
    opacity:.98;
}

.page::after{
    content:"";
    position:absolute;
    right:-100px;
    bottom:-80px;
    width:400px;
    height:260px;
    background:linear-gradient(135deg,#ecf7ff,#1d8df0);
    border-top-left-radius:55% 70%;
    transform:rotate(-2deg);
    opacity:.82;
}

/* Top handwritten-style slogans */
.slogan{
    position:absolute;
    z-index:2;
    color:#163a6d;
    font-family:"Noto Sans Devanagari",cursive;
    font-size:27px;
    line-height:1.18;
    font-weight:600;
    font-style:italic;
}
.slogan.left{
    left:38px;
    top:56px;
    width:180px;
}
.slogan.right{
    right:35px;
    top:23px;
    width:180px;
    text-align:center;
}

.slogan::after{
    content:"";
    display:block;
    width:110px;
    height:5px;
    margin:9px 0 0 2px;
    border-radius:999px;
    background:#1686ee;
    transform:rotate(-8deg);
}
.slogan.right::after{
    margin-left:auto;
    margin-right:7px;
    transform:rotate(-8deg);
}

/* Hero warning icon */
.alert-wrap{
    position:relative;
    z-index:5;
    padding-top:34px;
    text-align:center;
}
.alert{
    width:150px;
    height:150px;
    margin:0 auto;
    border-radius:50%;
    display:flex;
    justify-content:center;
    align-items:center;
    color:#fff;
    font-size:76px;
    font-weight:800;
    background:
        radial-gradient(circle at 36% 28%,#ff6670 0%,#ed1223 34%,#bf0011 68%,#93000d 100%);
    border:8px solid #ff3d48;
    box-shadow:
        0 8px 0 #aa0713,
        0 18px 34px rgba(190,0,16,.24),
        inset 0 8px 18px rgba(255,255,255,.26);
    text-shadow:0 2px 2px rgba(0,0,0,.18);
}

.alert i{
    transform:translateY(-4px);
}

.alert-rays{
    position:absolute;
    inset:0;
    pointer-events:none;
}
.ray{
    position:absolute;
    width:55px;
    height:9px;
    border-radius:99px;
    background:#ef1524;
}
.ray.r1{left:calc(50% - 190px);top:82px;transform:rotate(42deg)}
.ray.r2{left:calc(50% - 198px);top:140px;transform:rotate(4deg)}
.ray.r3{right:calc(50% - 190px);top:82px;transform:rotate(-42deg)}
.ray.r4{right:calc(50% - 198px);top:140px;transform:rotate(-4deg)}

.hero-title{
    position:relative;
    z-index:6;
    width:calc(100% - 160px);
    margin:-6px auto 0;
    background:linear-gradient(180deg,#ff2838,#ed1223);
    color:#fff;
    border-radius:26px;
    padding:21px 28px 24px;
    font-size:50px;
    line-height:1.12;
    font-weight:800;
    text-align:center;
    box-shadow:0 15px 27px rgba(237,18,35,.23);
}
.hero-title::after{
    content:"";
    position:absolute;
    left:50%;
    bottom:-18px;
    transform:translateX(-50%);
    border-left:22px solid transparent;
    border-right:22px solid transparent;
    border-top:20px solid #ed1223;
}

/* Main two-column content */
.content{
    position:relative;
    z-index:4;
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:16px;
    padding:42px 52px 0;
}

.panel{
    min-height:450px;
    border-radius:27px;
    padding:34px 34px 30px;
    border:1px solid rgba(255,255,255,.8);
    box-shadow:0 14px 32px rgba(32,69,118,.12);
}
.panel.hindi{
    background:linear-gradient(180deg,#fff2f3,#ffe5e8);
}
.panel.english{
    background:linear-gradient(180deg,#eff7ff,#deedff);
}

.panel-top{
    display:flex;
    align-items:flex-start;
    gap:18px;
    min-height:105px;
}

.megaphone{
    width:72px;
    min-width:72px;
    height:72px;
    border-radius:22px;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:34px;
    background:#fff;
    box-shadow:0 8px 18px rgba(0,0,0,.08);
}
.hindi .megaphone{
    color:#ef1b2b;
}
.english .megaphone{
    color:#0877df;
}

.panel-title{
    font-size:31px;
    line-height:1.38;
    font-weight:800;
}
.panel-title .red{
    color:#ec1627;
}
.panel-title .blue{
    color:#0675d9;
}

.info-box{
    border-radius:19px;
    padding:19px 20px;
    font-size:22px;
    line-height:1.45;
    font-weight:800;
    margin:18px 0 21px;
    text-align:center;
}
.hindi .info-box{
    background:#ffcbd0;
    color:#1a1a1a;
}
.english .info-box{
    background:#c8e1ff;
    color:#173b6d;
}

.panel-body{
    font-family:"Noto Sans Devanagari",Poppins,sans-serif;
    font-size:20px;
    line-height:1.65;
    font-weight:600;
}
.panel-body .app-name{
    color:#126ed4;
    font-weight:900;
}

/* Play store row */
.play-row{
    position:relative;
    z-index:4;
    display:flex;
    align-items:center;
    justify-content:center;
    gap:26px;
    padding:16px 46px 4px;
}

.side-feature{
    width:210px;
    display:flex;
    align-items:center;
    justify-content:center;
    gap:12px;
    color:#153c70;
    font-size:20px;
    line-height:1.2;
    font-weight:600;
}
.side-feature i{
    font-size:54px;
}
.side-feature.safe i{color:#20a53e}
.side-feature.future i{color:#1391ea}

.play-badge{
    width:520px;
    max-width:55%;
    height:126px;
    border-radius:24px;
    background:#060606;
    border:4px solid #353535;
    box-shadow:0 8px 18px rgba(0,0,0,.19);
    display:flex;
    align-items:center;
    justify-content:center;
    gap:18px;
    color:#fff;
    text-decoration:none;
}
.play-icon{
    width:60px;
    height:60px;
    position:relative;
    clip-path:polygon(0 0,100% 50%,0 100%);
    background:linear-gradient(145deg,#12d875,#2c82fa 54%,#ffc629);
}
.play-copy small{
    display:block;
    font-size:15px;
    letter-spacing:1px;
    line-height:1;
}
.play-copy strong{
    display:block;
    font-size:40px;
    line-height:1.05;
    font-weight:500;
    margin-top:5px;
}

/* Phone mockup */
.phone{
    position:absolute;
    z-index:3;
    right:-72px;
    bottom:23px;
    width:170px;
    height:360px;
    padding:9px;
    border-radius:30px;
    background:#0d0d10;
    box-shadow:0 20px 45px rgba(18,48,83,.25);
    transform:rotate(9deg);
}
.phone-screen{
    height:100%;
    border-radius:24px;
    background:
        radial-gradient(circle at 50% 35%,#e5f3ff,transparent 36%),
        linear-gradient(180deg,#fff,#edf7ff);
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    text-align:center;
    padding:20px;
    color:#173b6d;
}
.phone-notch{
    position:absolute;
    top:7px;
    left:50%;
    transform:translateX(-50%);
    width:58px;
    height:15px;
    border-radius:0 0 12px 12px;
    background:#0d0d10;
}
.phone-logo{
    font-size:23px;
    font-weight:900;
    color:#1f5ba2;
}
.phone-sub{
    margin-top:16px;
    font-size:10px;
    line-height:1.45;
    color:#4c6b92;
}

/* Security notice */
.security{
    position:relative;
    z-index:4;
    width:calc(100% - 270px);
    margin:15px auto 0;
    padding:22px 26px;
    border-radius:22px;
    background:linear-gradient(180deg,#fff7d9,#ffefb9);
    box-shadow:0 9px 22px rgba(150,116,24,.10);
    display:flex;
    align-items:center;
    justify-content:center;
    gap:18px;
    text-align:center;
}
.security i{
    font-size:41px;
    color:#f3aa13;
}
.security-main{
    font-family:"Noto Sans Devanagari",Poppins,sans-serif;
    font-size:22px;
    line-height:1.45;
    font-weight:800;
}
.security-sub{
    display:block;
    margin-top:2px;
    font-size:18px;
    font-weight:600;
}

/* Bottom footer */
.footer{
    position:relative;
    z-index:4;
    display:flex;
    align-items:center;
    justify-content:center;
    gap:18px;
    margin:32px auto 0;
    padding-bottom:27px;
    color:#244e82;
    font-size:17px;
    font-weight:600;
    letter-spacing:2px;
}
.footer .line{
    width:85px;
    height:2px;
    background:#5a83b3;
}

/* Lower decorative books */
.books{
    position:absolute;
    z-index:2;
    left:-18px;
    bottom:50px;
    width:155px;
}
.book{
    height:43px;
    margin:3px 0;
    padding:8px 13px;
    display:flex;
    align-items:center;
    border-radius:2px 11px 9px 2px;
    color:#234a7a;
    background:#f8fbff;
    box-shadow:0 5px 9px rgba(53,86,122,.13);
    font-size:17px;
    font-weight:800;
    letter-spacing:.7px;
}
.book:nth-child(1){transform:rotate(3deg)}
.book:nth-child(2){transform:rotate(-4deg)}
.book:nth-child(3){transform:rotate(2deg)}
.book:nth-child(4){transform:rotate(-3deg)}

/* Responsive */
@media (max-width: 980px){
    body{
        padding:10px;
    }

    .page{
        min-height:auto;
        border-radius:24px;
        padding-bottom:8px;
    }

    .slogan{
        display:none;
    }

    .content{
        grid-template-columns:1fr;
        padding:34px 18px 0;
        gap:14px;
    }

    .hero-title{
        width:calc(100% - 28px);
        font-size:34px;
        padding:17px 18px 20px;
        border-radius:20px;
    }

    .play-row{
        flex-wrap:wrap;
        padding:20px 18px 0;
        gap:14px;
    }

    .side-feature{
        width:calc(50% - 7px);
        min-width:0;
        font-size:15px;
    }

    .play-badge{
        order:3;
        width:100%;
        max-width:none;
        height:100px;
    }

    .security{
        width:calc(100% - 36px);
    }

    .phone,
    .books{
        display:none;
    }
}

@media (max-width: 600px){
    body{
        padding:0;
        background:#fff;
    }

    .page{
        width:100%;
        min-height:100vh;
        border-radius:0;
        box-shadow:none;
        overflow:hidden;
    }

    .alert-wrap{
        padding-top:22px;
    }

    .alert{
        width:92px;
        height:92px;
        font-size:47px;
        border-width:5px;
        box-shadow:
            0 5px 0 #aa0713,
            0 12px 24px rgba(190,0,16,.22),
            inset 0 6px 12px rgba(255,255,255,.26);
    }

    .ray{
        width:31px;
        height:6px;
    }

    .ray.r1{
        left:calc(50% - 117px);
        top:48px;
    }

    .ray.r2{
        left:calc(50% - 125px);
        top:83px;
    }

    .ray.r3{
        right:calc(50% - 117px);
        top:48px;
    }

    .ray.r4{
        right:calc(50% - 125px);
        top:83px;
    }

    .hero-title{
        width:calc(100% - 20px);
        margin-top:1px;
        padding:14px 10px 17px;
        font-size:21px;
        line-height:1.25;
        border-radius:16px;
    }

    .hero-title::after{
        bottom:-13px;
        border-left-width:16px;
        border-right-width:16px;
        border-top-width:14px;
    }

    .content{
        display:flex;
        flex-direction:column;
        padding:28px 10px 0;
        gap:11px;
    }

    .panel{
        min-height:0;
        padding:17px 14px 17px;
        border-radius:18px;
    }

    .panel-top{
        min-height:auto;
        align-items:flex-start;
        gap:10px;
    }

    .megaphone{
        width:47px;
        min-width:47px;
        height:47px;
        border-radius:13px;
        font-size:21px;
    }

    .panel-title{
        font-size:18px;
        line-height:1.38;
    }

    .info-box{
        margin:13px 0 13px;
        padding:12px 10px;
        border-radius:13px;
        font-size:14px;
        line-height:1.45;
    }

    .panel-body{
        font-size:13px;
        line-height:1.65;
    }

    .play-row{
        padding:13px 10px 0;
        gap:9px;
    }

    .side-feature{
        width:calc(50% - 5px);
        font-size:11px;
        line-height:1.3;
        gap:8px;
        justify-content:center;
    }

    .side-feature i{
        font-size:27px;
    }

    .play-badge{
        width:100%;
        height:74px;
        border-radius:14px;
        border-width:3px;
        gap:10px;
    }

    .play-icon{
        width:35px;
        height:35px;
    }

    .play-copy small{
        font-size:8px;
        letter-spacing:.7px;
    }

    .play-copy strong{
        font-size:22px;
    }

    .security{
        width:calc(100% - 20px);
        margin:11px auto 0;
        padding:12px 10px;
        border-radius:15px;
        gap:9px;
    }

    .security i{
        font-size:25px;
    }

    .security-main{
        font-size:12px;
        line-height:1.45;
    }

    .security-sub{
        font-size:9px;
        line-height:1.4;
    }

    .footer{
        margin:20px auto 0;
        padding:0 8px 17px;
        font-size:7px;
        gap:5px;
        letter-spacing:1px;
        white-space:nowrap;
    }

    .footer .line{
        width:20px;
        min-width:20px;
    }
}

@media (max-width: 370px){
    .hero-title{
        font-size:19px;
    }

    .panel-title{
        font-size:16px;
    }

    .info-box{
        font-size:13px;
    }

    .panel-body{
        font-size:12px;
    }

    .side-feature{
        font-size:10px;
    }

    .play-copy strong{
        font-size:20px;
    }

    .security-main{
        font-size:11px;
    }

    .security-sub{
        font-size:8.5px;
    }

    .footer{
        font-size:6.5px;
    }
}

</style>
</head>

<body>
<div class="page">

    <div class="slogan left">
        Your Future<br>
        Our Priority
    </div>

    <div class="slogan right">
        Learn<br>
        Grow<br>
        Achieve<br>
        Together
    </div>

    <div class="alert-wrap">
        <div class="alert-rays">
            <span class="ray r1"></span>
            <span class="ray r2"></span>
            <span class="ray r3"></span>
            <span class="ray r4"></span>
        </div>

        <div class="alert">
            <i class="fa-solid fa-exclamation"></i>
        </div>
    </div>

    <div class="hero-title">
        Student Login / छात्र लॉगिन
    </div>

    <div class="content">

        <section class="panel hindi">
            <div class="panel-top">
                <div class="megaphone">
                    <i class="fa-solid fa-bullhorn"></i>
                </div>

                <div class="panel-title">
                    छात्र लॉगिन के लिए<br>
                    कृपया हमारा <span class="red">Official App</span><br>
                    इंस्टॉल करें।
                </div>
            </div>

            <div class="info-box">
                वेबसाइट से Student Login<br>
                की सुविधा उपलब्ध नहीं है।
            </div>

            <div class="panel-body">
                सुरक्षित और पूर्ण Student सुविधाओं
                के लिए Google Play Store से
                <span class="app-name"><?= htmlspecialchars($appName) ?></span>
                इंस्टॉल करें।
            </div>
        </section>

        <section class="panel english">
            <div class="panel-top">
                <div class="megaphone">
                    <i class="fa-solid fa-bullhorn"></i>
                </div>

                <div class="panel-title">
                    For Student Login,<br>
                    please install our<br>
                    <span class="red">Official App.</span>
                </div>
            </div>

            <div class="info-box">
                Student Login is not available<br>
                through the website.
            </div>

            <div class="panel-body">
                For secure and complete student access,
                install the
                <span class="app-name"><?= htmlspecialchars($appName) ?></span>
                from Google Play Store.
            </div>
        </section>

    </div>

    <div class="play-row">
        <div class="side-feature safe">
            <i class="fa-solid fa-shield-halved"></i>
            <span>Safe<br>Secure<br>Reliable</span>
        </div>

        <a class="play-badge" href="<?= htmlspecialchars($playStoreUrl) ?>" target="_blank" rel="noopener noreferrer">
            <span class="play-icon"></span>
            <span class="play-copy">
                <small>GET IT ON</small>
                <strong>Google Play</strong>
            </span>
        </a>

        <div class="side-feature future">
            <i class="fa-solid fa-user-group"></i>
            <span>For a<br>Better<br>Tomorrow</span>
        </div>
    </div>

    <div class="security">
        <i class="fa-solid fa-lock"></i>

        <div class="security-main">
            अपनी Login ID या Password किसी के साथ साझा न करें।
            <span class="security-sub">
                Do not share your Login ID or Password with anyone.
            </span>
        </div>
    </div>

    <div class="footer">
        <span class="line"></span>
        <span>OFFICIAL APP</span>
        <span>|</span>
        <span>SAFE ACCESS</span>
        <span>|</span>
        <span>BRIGHTER FUTURE</span>
        <span class="line"></span>
    </div>

    <div class="books">
        <div class="book">STUDY</div>
        <div class="book">PRACTICE</div>
        <div class="book">PROGRESS</div>
        <div class="book">SUCCESS</div>
    </div>

    <div class="phone">
        <div class="phone-notch"></div>
        <div class="phone-screen">
            <div class="phone-logo">🎓<br>PJMC<br>Student App</div>
            <div class="phone-sub">
                Learn Today<br>
                A Brighter<br>
                Tomorrow
            </div>
        </div>
    </div>

</div>
</body>
</html>
