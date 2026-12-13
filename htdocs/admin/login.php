<?php
session_start();

if (isset($_SESSION['admin_id'])) {
    header("Location: dashboard.php");
    exit;
}
?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">

<title>Admin Login | Pawan Jha Mathematics Classes</title>

<!-- Google Font -->

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

<!-- Bootstrap -->

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<!-- Font Awesome -->

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

/* =========================================================
   ROOT
========================================================= */

:root {

    --bg-color: #080c12;

    --font-family: 'Poppins', sans-serif;

    --theme-color: #22c55e;

    --theme-glow-rgb: 34, 197, 94;

    --shade-color: #56685b;

    --bulb-color: #e6ffe6;

    --light-opacity: 0.16;

    --btn-bg: #22c55e;

    --btn-text-color: #ffffff;
}


/* =========================================================
   RESET
========================================================= */

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}


html,
body {

    width: 100%;

    min-height: 100%;

}


body {

    background:

        radial-gradient(
            circle at 20% 50%,
            rgba(var(--theme-glow-rgb), 0.08),
            transparent 30%
        ),

        radial-gradient(
            circle at 80% 50%,
            rgba(var(--theme-glow-rgb), 0.05),
            transparent 35%
        ),

        var(--bg-color);

    color: #ffffff;

    font-family: var(--font-family);

    min-height: 100vh;

    display: flex;

    justify-content: center;

    align-items: center;

    overflow-x: hidden;

    transition: background 0.6s ease;

}


/* =========================================================
   MAIN DESKTOP
========================================================= */

.container-main {

    width: 100%;

    max-width: 1150px;

    min-height: 650px;

    padding: 30px;

    display: flex;

    align-items: center;

    justify-content: center;

    gap: 50px;

}


/* =========================================================
   LAMP
========================================================= */

.lamp-section {

    flex: 1;

    min-width: 0;

    height: 580px;

    display: flex;

    justify-content: center;

    align-items: center;

    position: relative;

}


.lamp-ambient-glow {

    position: absolute;

    width: 390px;

    height: 390px;

    background:

        radial-gradient(
            circle,
            rgba(var(--theme-glow-rgb), 0.22) 0%,
            rgba(var(--theme-glow-rgb), 0.08) 35%,
            transparent 72%
        );

    top: 50%;

    left: 50%;

    transform: translate(-50%, -50%);

    z-index: 0;

    transition: background 0.6s ease;

    pointer-events: none;

    filter: blur(5px);

}


.lamp-svg {

    width: 100%;

    max-width: 380px;

    height: auto;

    overflow: visible;

    position: relative;

    z-index: 1;

    filter:
        drop-shadow(0 25px 35px rgba(0,0,0,0.55));

    user-select: none;

}


.shade-main {

    fill: var(--shade-color);

    transition: fill 0.6s ease;

}


.shade-inner {

    fill: var(--bulb-color);

    transition: fill 0.6s ease;

}


.light-cone {

    opacity: var(--light-opacity);

    transition: opacity 0.6s ease;

}


.face-sleep {

    transition: opacity 0.3s ease;

}


.face-awake {

    opacity: 0;

    transition: opacity 0.3s ease;

}


.pull-string-group {

    cursor: pointer;

    transform-origin: top;

    transition:
        transform
        0.2s
        cubic-bezier(0.175, 0.885, 0.32, 1.275);

}


.pull-string-group:hover .string-handle {

    stroke: #ffffff;

}


/* =========================================================
   LOGIN SECTION
========================================================= */

.login-section {

    flex: 1;

    min-width: 0;

    display: flex;

    justify-content: center;

    align-items: center;

}


.login-card {

    width: 100%;

    max-width: 430px;

    padding: 42px 38px;

    background:

        linear-gradient(
            145deg,
            rgba(20, 27, 36, 0.82),
            rgba(12, 17, 24, 0.68)
        );

    backdrop-filter: blur(18px);

    -webkit-backdrop-filter: blur(18px);

    border-radius: 26px;

    border: 1px solid
        rgba(var(--theme-glow-rgb), 0.45);

    box-shadow:

        0 30px 70px rgba(0,0,0,0.45),

        0 0 35px
        rgba(var(--theme-glow-rgb), 0.10),

        inset 0 0 25px
        rgba(255,255,255,0.025);

    transition:

        border-color 0.6s ease,

        box-shadow 0.6s ease,

        transform 0.3s ease;

}


.login-card:hover {

    transform: translateY(-3px);

    box-shadow:

        0 35px 80px rgba(0,0,0,0.5),

        0 0 45px
        rgba(var(--theme-glow-rgb), 0.14),

        inset 0 0 25px
        rgba(255,255,255,0.025);

}


/* =========================================================
   LOGIN LOGO
========================================================= */

.login-logo {

    width: 78px;

    height: 78px;

    margin: 0 auto 18px;

    border-radius: 22px;

    display: flex;

    align-items: center;

    justify-content: center;

    background:

        rgba(var(--theme-glow-rgb), 0.10);

    border: 1px solid
        rgba(var(--theme-glow-rgb), 0.35);

    box-shadow:

        0 0 25px
        rgba(var(--theme-glow-rgb), 0.12);

    transition: all 0.6s ease;

}


.login-logo i {

    font-size: 34px;

    color: var(--theme-color);

    transition: color 0.6s ease;

    filter:

        drop-shadow(
            0 0 10px
            rgba(var(--theme-glow-rgb), 0.35)
        );

}


/* =========================================================
   TITLE
========================================================= */

.login-card h2 {

    text-align: center;

    font-size: 28px;

    font-weight: 700;

    margin-bottom: 7px;

    letter-spacing: -0.5px;

}


.subtitle {

    text-align: center;

    color: #8f9aa8;

    font-size: 13px;

    line-height: 1.6;

    margin-bottom: 30px;

}


.institute-name {

    color: #c9d1d9;

    font-weight: 500;

}


/* =========================================================
   ERROR
========================================================= */

.custom-error {

    background:
        rgba(239, 68, 68, 0.10);

    border:
        1px solid rgba(239, 68, 68, 0.35);

    color: #ff9b9b;

    border-radius: 12px;

    padding: 12px 14px;

    font-size: 13px;

    margin-bottom: 20px;

}


.custom-error .btn-close {

    filter: invert(1);

    opacity: 0.65;

}


/* =========================================================
   INPUTS
========================================================= */

.input-group-custom {

    margin-bottom: 20px;

    display: flex;

    flex-direction: column;

}


.input-group-custom label {

    font-size: 13px;

    color: #aeb7c3;

    margin-bottom: 8px;

    font-weight: 500;

}


.input-wrapper {

    position: relative;

}


.input-icon {

    position: absolute;

    left: 16px;

    top: 50%;

    transform: translateY(-50%);

    color: #687382;

    font-size: 15px;

    pointer-events: none;

    transition: color 0.3s ease;

}


.input-group-custom input {

    width: 100%;

    height: 54px;

    background:
        rgba(8, 13, 19, 0.75);

    border:
        1px solid #29313b;

    border-radius: 13px;

    padding:
        0 48px 0 45px;

    color: #ffffff;

    font-family: var(--font-family);

    font-size: 14px;

    outline: none;

    transition:

        border-color 0.3s ease,

        box-shadow 0.3s ease,

        background 0.3s ease;

}


.input-group-custom input::placeholder {

    color: #5f6976;

}


.input-group-custom input:focus {

    border-color: var(--theme-color);

    background:
        rgba(10, 17, 24, 0.9);

    box-shadow:

        0 0 0 3px
        rgba(var(--theme-glow-rgb), 0.08),

        0 0 15px
        rgba(var(--theme-glow-rgb), 0.12);

}


.input-group-custom input:focus + .input-icon {

    color: var(--theme-color);

}


/* =========================================================
   PASSWORD EYE
========================================================= */

.password-toggle {

    position: absolute;

    right: 15px;

    top: 50%;

    transform: translateY(-50%);

    border: none;

    background: transparent;

    color: #697482;

    cursor: pointer;

    padding: 5px;

    transition: color 0.3s ease;

}


.password-toggle:hover {

    color: #ffffff;

}


/* =========================================================
   LOGIN BUTTON
========================================================= */

.login-btn {

    width: 100%;

    height: 54px;

    border: none;

    border-radius: 13px;

    background: var(--btn-bg);

    color: var(--btn-text-color);

    font-family: var(--font-family);

    font-size: 15px;

    font-weight: 600;

    cursor: pointer;

    margin-top: 5px;

    display: flex;

    justify-content: center;

    align-items: center;

    gap: 10px;

    box-shadow:

        0 8px 22px
        rgba(var(--theme-glow-rgb), 0.18);

    transition:

        transform 0.25s ease,

        filter 0.3s ease,

        box-shadow 0.3s ease;

}


.login-btn:hover {

    filter: brightness(1.08);

    transform: translateY(-2px);

    box-shadow:

        0 12px 28px
        rgba(var(--theme-glow-rgb), 0.25);

}


.login-btn:active {

    transform: translateY(0);

}


/* =========================================================
   FOOTER
========================================================= */

.login-footer {

    text-align: center;

    margin-top: 25px;

    color: #596472;

    font-size: 11px;

    line-height: 1.6;

}


.login-footer i {

    color: var(--theme-color);

    margin-right: 4px;

    transition: color 0.6s ease;

}


/* =========================================================
   TABLET / SMALL LAPTOP
========================================================= */

@media (max-width: 850px) {

    html,
    body {

        width: 100%;

        height: 100%;

        min-height: 100%;

    }


    body {

        min-height: 100dvh;

        overflow: hidden;

        align-items: center;

    }


    .container-main {

        width: 100%;

        height: 100dvh;

        min-height: 0;

        max-width: 600px;

        padding: 10px 14px;

        flex-direction: column;

        justify-content: center;

        align-items: center;

        gap: 4px;

    }


    /* -------------------------
       MOBILE LAMP
    ------------------------- */

    .lamp-section {

        width: 100%;

        height: 30dvh;

        min-height: 150px;

        max-height: 230px;

        flex: none;

        display: flex;

        align-items: center;

        justify-content: center;

    }


    .lamp-svg {

        width: 190px;

        max-width: 48vw;

        height: auto;

    }


    .lamp-ambient-glow {

        width: 230px;

        height: 230px;

        filter: blur(4px);

    }


    /* -------------------------
       LOGIN
    ------------------------- */

    .login-section {

        width: 100%;

        height: auto;

        flex: none;

        display: flex;

        align-items: center;

        justify-content: center;

    }


    .login-card {

        width: 100%;

        max-width: 400px;

        padding: 22px 20px 18px;

        border-radius: 20px;

        transform: none !important;

    }


    .login-card:hover {

        transform: none !important;

    }


    /* -------------------------
       LOGO
    ------------------------- */

    .login-logo {

        width: 52px;

        height: 52px;

        margin: 0 auto 8px;

        border-radius: 15px;

    }


    .login-logo i {

        font-size: 23px;

    }


    /* -------------------------
       TITLE
    ------------------------- */

    .login-card h2 {

        font-size: 21px;

        margin-bottom: 2px;

    }


    .subtitle {

        font-size: 10px;

        line-height: 1.4;

        margin-bottom: 15px;

    }


    /* -------------------------
       ERROR
    ------------------------- */

    .custom-error {

        padding: 8px 10px;

        font-size: 10px;

        border-radius: 9px;

        margin-bottom: 10px;

    }


    /* -------------------------
       INPUTS
    ------------------------- */

    .input-group-custom {

        margin-bottom: 11px;

    }


    .input-group-custom label {

        font-size: 10px;

        margin-bottom: 4px;

    }


    .input-group-custom input {

        height: 43px;

        font-size: 12px;

        border-radius: 10px;

        padding:
            0 42px 0 39px;

    }


    .input-icon {

        left: 13px;

        font-size: 12px;

    }


    .password-toggle {

        right: 11px;

        font-size: 12px;

    }


    /* -------------------------
       LOGIN BUTTON
    ------------------------- */

    .login-btn {

        height: 44px;

        border-radius: 10px;

        font-size: 12px;

        margin-top: 2px;

        gap: 7px;

    }


    /* -------------------------
       FOOTER
    ------------------------- */

    .login-footer {

        margin-top: 11px;

        font-size: 8px;

        line-height: 1.3;

    }

}


/* =========================================================
   SMALL PHONES
   320px - 380px
========================================================= */

@media (max-width: 380px) {

    .container-main {

        padding:
            6px 11px;

    }


    .lamp-section {

        height: 27dvh;

        min-height: 125px;

        max-height: 185px;

    }


    .lamp-svg {

        width: 160px;

        max-width: 45vw;

    }


    .lamp-ambient-glow {

        width: 190px;

        height: 190px;

    }


    .login-card {

        padding:
            18px 16px 14px;

        border-radius: 17px;

    }


    .login-logo {

        width: 46px;

        height: 46px;

        margin-bottom: 6px;

    }


    .login-logo i {

        font-size: 20px;

    }


    .login-card h2 {

        font-size: 19px;

    }


    .subtitle {

        font-size: 9px;

        margin-bottom: 12px;

    }


    .input-group-custom {

        margin-bottom: 9px;

    }


    .input-group-custom label {

        font-size: 9px;

    }


    .input-group-custom input {

        height: 40px;

        font-size: 11px;

    }


    .login-btn {

        height: 41px;

        font-size: 11px;

    }


    .login-footer {

        margin-top: 8px;

        font-size: 7px;

    }

}


/* =========================================================
   VERY SHORT PHONES
   Example: 667px height
========================================================= */

@media (max-width: 850px) and (max-height: 700px) {

    .container-main {

        padding:
            5px 12px;

    }


    .lamp-section {

        height: 25dvh;

        min-height: 115px;

        max-height: 170px;

    }


    .lamp-svg {

        width: 145px;

    }


    .lamp-ambient-glow {

        width: 175px;

        height: 175px;

    }


    .login-card {

        padding:
            16px 17px 13px;

    }


    .login-logo {

        width: 43px;

        height: 43px;

        margin-bottom: 5px;

    }


    .login-logo i {

        font-size: 18px;

    }


    .login-card h2 {

        font-size: 18px;

    }


    .subtitle {

        margin-bottom: 9px;

        font-size: 8px;

    }


    .input-group-custom {

        margin-bottom: 7px;

    }


    .input-group-custom label {

        font-size: 9px;

    }


    .input-group-custom input {

        height: 37px;

        font-size: 10px;

    }


    .login-btn {

        height: 38px;

        font-size: 10px;

    }


    .login-footer {

        margin-top: 6px;

        font-size: 6.5px;

    }

}


/* =========================================================
   EXTRA SHORT PHONES
   Example: 568px height
========================================================= */

@media (max-width: 850px) and (max-height: 600px) {

    .lamp-section {

        height: 22dvh;

        min-height: 95px;

        max-height: 135px;

    }


    .lamp-svg {

        width: 120px;

    }


    .lamp-ambient-glow {

        width: 145px;

        height: 145px;

    }


    .login-card {

        padding:
            12px 15px 10px;

    }


    .login-logo {

        width: 36px;

        height: 36px;

        margin-bottom: 3px;

    }


    .login-logo i {

        font-size: 15px;

    }


    .login-card h2 {

        font-size: 16px;

    }


    .subtitle {

        font-size: 7px;

        margin-bottom: 6px;

    }


    .input-group-custom {

        margin-bottom: 5px;

    }


    .input-group-custom label {

        font-size: 8px;

        margin-bottom: 2px;

    }


    .input-group-custom input {

        height: 34px;

        font-size: 9px;

    }


    .login-btn {

        height: 35px;

        font-size: 9px;

    }


    .login-footer {

        margin-top: 4px;

        font-size: 6px;

    }

}

</style>

</head>

<body>

<!-- =========================================================
     MAIN
========================================================= -->

<div class="container-main">


<!-- =====================================================
     LAMP
====================================================== -->

<div class="lamp-section">

    <div class="lamp-ambient-glow"></div>


    <svg
        class="lamp-svg"
        viewBox="0 0 300 450"
        xmlns="http://www.w3.org/2000/svg">


        <defs>

            <linearGradient
                id="lightConeGrad"
                x1="0%"
                y1="0%"
                x2="0%"
                y2="100%">

                <stop
                    offset="0%"
                    stop-color="#ffffff"
                    stop-opacity="0.8" />

                <stop
                    offset="100%"
                    stop-color="#ffffff"
                    stop-opacity="0" />

            </linearGradient>


            <clipPath id="mouthClip">

                <path
                    d="M 125 155 Q 150 190 175 155 Z" />

            </clipPath>

        </defs>


        <!-- Light -->

        <polygon
            points="90,180 210,180 320,450 -20,450"
            fill="url(#lightConeGrad)"
            class="light-cone" />


        <!-- Lamp Base -->

        <ellipse
            cx="150"
            cy="400"
            rx="60"
            ry="15"
            fill="#151515" />


        <ellipse
            cx="150"
            cy="395"
            rx="60"
            ry="15"
            fill="#3a3c40" />


        <!-- Stand -->

        <rect
            x="140"
            y="180"
            width="20"
            height="220"
            fill="#2a2c30" />


        <rect
            x="142"
            y="180"
            width="8"
            height="220"
            fill="#4a4c50" />


        <!-- Bulb -->

        <ellipse
            cx="150"
            cy="175"
            rx="90"
            ry="20"
            class="shade-inner" />


        <!-- Pull String -->

        <g
            class="pull-string-group"
            onclick="toggleLamp()">

            <line
                x1="105"
                y1="180"
                x2="105"
                y2="280"
                stroke="#555"
                stroke-width="3" />

            <line
                x1="105"
                y1="280"
                x2="105"
                y2="310"
                stroke="#888"
                stroke-width="6"
                stroke-linecap="round"
                class="string-handle" />

        </g>


        <!-- Shade -->

        <path
            d="M 95 60 Q 150 45 205 60 L 240 175 Q 150 195 60 175 Z"
            class="shade-main" />


        <!-- Sleeping Face -->

        <g class="face-sleep">

            <path
                d="M 115 130 Q 125 140 135 130"
                stroke="#111"
                stroke-width="4"
                fill="none"
                stroke-linecap="round" />

            <path
                d="M 165 130 Q 175 140 185 130"
                stroke="#111"
                stroke-width="4"
                fill="none"
                stroke-linecap="round" />

        </g>


        <!-- Awake Face -->

        <g class="face-awake">

            <path
                d="M 115 130 Q 125 115 135 130"
                stroke="#111"
                stroke-width="4"
                fill="none"
                stroke-linecap="round" />

            <path
                d="M 165 130 Q 175 115 185 130"
                stroke="#111"
                stroke-width="4"
                fill="none"
                stroke-linecap="round" />


            <g>

                <path
                    d="M 125 155 Q 150 190 175 155 Z"
                    fill="#111" />

                <path
                    d="M 140 165 Q 150 190 160 165 Z"
                    fill="#f87171"
                    clip-path="url(#mouthClip)" />

            </g>

        </g>

    </svg>

</div>


<!-- =====================================================
     LOGIN
====================================================== -->

<div class="login-section">

    <div class="login-card">


        <!-- Logo -->

        <div class="login-logo">

            <i class="fa-solid fa-user-shield"></i>

        </div>


        <!-- Heading -->

        <h2>
            Welcome Back
        </h2>


        <p class="subtitle">

            Admin Portal<br>

            <span class="institute-name">
                Pawan Jha Mathematics Classes
            </span>

        </p>


        <!-- =================================================
             ERROR MESSAGE
        ================================================== -->

        <?php

        if(isset($_SESSION['error']))
        {

        ?>

            <div
                class="alert alert-dismissible fade show custom-error"
                role="alert">


                <i
                    class="fa-solid fa-circle-exclamation me-2">
                </i>


                <?php

                echo $_SESSION['error'];

                unset($_SESSION['error']);

                ?>


                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
                </button>


            </div>

        <?php

        }

        ?>


        <!-- =================================================
             ORIGINAL LOGIN FORM
        ================================================== -->

        <form
            action="login_process.php"
            method="POST">


            <!-- USERNAME -->

            <div class="input-group-custom">


                <label for="username">
                    Username
                </label>


                <div class="input-wrapper">


                    <input
                        type="text"
                        id="username"
                        name="username"
                        placeholder="Enter Username"
                        autocomplete="username"
                        required>


                    <i
                        class="fa-solid fa-user input-icon">
                    </i>


                </div>


            </div>


            <!-- PASSWORD -->

            <div class="input-group-custom">


                <label for="password">
                    Password
                </label>


                <div class="input-wrapper">


                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter Password"
                        autocomplete="current-password"
                        required>


                    <i
                        class="fa-solid fa-lock input-icon">
                    </i>


                    <button
                        type="button"
                        class="password-toggle"
                        onclick="togglePassword()"
                        aria-label="Show password">


                        <i
                            id="passwordEye"
                            class="fa-solid fa-eye">
                        </i>


                    </button>


                </div>


            </div>


            <!-- LOGIN BUTTON -->

            <button
                type="submit"
                class="login-btn">


                <i
                    class="fa-solid fa-right-to-bracket">
                </i>


                <span>
                    Login to Admin Panel
                </span>


            </button>


        </form>


        <!-- FOOTER -->

        <div class="login-footer">


            <i
                class="fa-solid fa-shield-halved">
            </i>


            Secure Administrator Access


        </div>


    </div>

</div

</div>

<!-- Bootstrap JS -->

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>

<script>

/* =========================================================
   LAMP STATES
========================================================= */

const lampStates = [

    {
        lamp: "OFF",

        themeColor: "#2a2c30",

        themeGlowRGB: "42, 44, 48",

        shadeColor: "#2c2c2c",

        bulbColor: "#1a1a1a",

        lightOpacity: "0",

        btnBg: "#2a2c30",

        btnText: "#888",

        faceAwakeOpacity: "0",

        faceSleepOpacity: "1"
    },


    {
        lamp: "ON",

        themeColor: "#22c55e",

        themeGlowRGB: "34, 197, 94",

        shadeColor: "#6c8c73",

        bulbColor: "#e6ffe6",

        lightOpacity: "0.15",

        btnBg: "#22c55e",

        btnText: "#fff",

        faceAwakeOpacity: "1",

        faceSleepOpacity: "0"
    },


    {
        lamp: "OFF",

        themeColor: "#2a2c30",

        themeGlowRGB: "42, 44, 48",

        shadeColor: "#2c2c2c",

        bulbColor: "#1a1a1a",

        lightOpacity: "0",

        btnBg: "#2a2c30",

        btnText: "#888",

        faceAwakeOpacity: "0",

        faceSleepOpacity: "1"
    },


    {
        lamp: "ON",

        themeColor: "#f97316",

        themeGlowRGB: "249, 115, 22",

        shadeColor: "#947463",

        bulbColor: "#fff0e6",

        lightOpacity: "0.15",

        btnBg: "#f97316",

        btnText: "#fff",

        faceAwakeOpacity: "1",

        faceSleepOpacity: "0"
    }

];


/* =========================================================
   LAMP ELEMENTS
========================================================= */

let currentStateIndex = 0;


const pullString =
    document.querySelector('.pull-string-group');


const rootStyles =
    document.documentElement.style;


const faceAwake =
    document.querySelector('.face-awake');


const faceSleep =
    document.querySelector('.face-sleep');


/* =========================================================
   LAMP TOGGLE
========================================================= */

function toggleLamp() {


    pullString.style.transform =
        'translateY(15px)';


    setTimeout(() => {

        pullString.style.transform =
            'translateY(0)';

    }, 150);


    currentStateIndex =
        (currentStateIndex + 1)
        % lampStates.length;


    const config =
        lampStates[currentStateIndex];


    rootStyles.setProperty(
        '--theme-color',
        config.themeColor
    );


    rootStyles.setProperty(
        '--theme-glow-rgb',
        config.themeGlowRGB
    );


    rootStyles.setProperty(
        '--shade-color',
        config.shadeColor
    );


    rootStyles.setProperty(
        '--bulb-color',
        config.bulbColor
    );


    rootStyles.setProperty(
        '--light-opacity',
        config.lightOpacity
    );


    rootStyles.setProperty(
        '--btn-bg',
        config.btnBg
    );


    rootStyles.setProperty(
        '--btn-text-color',
        config.btnText
    );


    faceAwake.style.opacity =
        config.faceAwakeOpacity;


    faceSleep.style.opacity =
        config.faceSleepOpacity;

}


/* =========================================================
   PASSWORD SHOW / HIDE
========================================================= */

function togglePassword() {


    const password =
        document.getElementById('password');


    const eye =
        document.getElementById('passwordEye');


    if(password.type === 'password') {


        password.type = 'text';


        eye.classList.remove(
            'fa-eye'
        );


        eye.classList.add(
            'fa-eye-slash'
        );


    }

    else {


        password.type = 'password';


        eye.classList.remove(
            'fa-eye-slash'
        );


        eye.classList.add(
            'fa-eye'
        );

    }

}

</script>

</body>

</html>
