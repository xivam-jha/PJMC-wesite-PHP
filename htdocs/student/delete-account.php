<?php
declare(strict_types=1);
?>
<!DOCTYPE html>
<html lang="hi">
<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1, viewport-fit=cover"
    >

    <meta name="theme-color" content="#070B14">

    <meta
        name="description"
        content="PJMC Student खाते और उससे जुड़े व्यक्तिगत डेटा को हटाने का अनुरोध करने वाला पृष्ठ।"
    >

    <title>खाता हटाएँ | PJMC Student</title>

    <style>
        :root {
            --bg: #070B14;
            --bg-2: #0B1220;

            --white: #FFFFFF;
            --text: #E9EEF8;
            --muted: #98A5BA;

            --blue: #4F8CFF;
            --blue-dark: #326EEA;

            --green: #22C55E;
            --green-dark: #16A34A;

            --gold: #F5C451;

            --card: rgba(255,255,255,.055);
            --card-strong: rgba(255,255,255,.075);
            --border: rgba(255,255,255,.105);

            --radius-xl: 28px;
            --radius-lg: 21px;
            --radius-md: 17px;

            --shadow: 0 24px 70px rgba(0,0,0,.38);
        }

        * {
            box-sizing: border-box;
            -webkit-tap-highlight-color: transparent;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            margin: 0;
            min-height: 100vh;

            color: var(--text);

            font-family:
                Inter,
                ui-sans-serif,
                system-ui,
                -apple-system,
                BlinkMacSystemFont,
                "Segoe UI",
                Roboto,
                Arial,
                sans-serif;

            line-height: 1.65;

            background:
                radial-gradient(
                    circle at 10% 5%,
                    rgba(79,140,255,.20),
                    transparent 27%
                ),
                radial-gradient(
                    circle at 92% 12%,
                    rgba(34,197,94,.11),
                    transparent 25%
                ),
                radial-gradient(
                    circle at 50% 100%,
                    rgba(79,140,255,.08),
                    transparent 35%
                ),
                linear-gradient(
                    160deg,
                    #040811 0%,
                    #09111E 50%,
                    #070B14 100%
                );
        }

        body.modal-open {
            overflow: hidden;
        }

        button,
        a {
            font: inherit;
        }

        button {
            border: 0;
        }

        a {
            color: inherit;
        }

        /* =========================
           PAGE
        ========================= */

        .page {
            width: 100%;
            max-width: 760px;

            margin: 0 auto;

            padding:
                max(14px, env(safe-area-inset-top))
                14px
                max(25px, env(safe-area-inset-bottom));
        }

        /* =========================
           BRAND
        ========================= */

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;

            padding: 7px 4px 17px;
        }

        .brand-logo {
            width: 43px;
            height: 43px;

            display: grid;
            place-items: center;

            flex: 0 0 43px;

            border-radius: 14px;

            color: #fff;

            font-size: 20px;
            font-weight: 900;

            background:
                linear-gradient(
                    135deg,
                    #62A0FF,
                    #356FEA
                );

            box-shadow:
                0 10px 30px rgba(79,140,255,.28);
        }

        .brand-title {
            margin: 0;

            color: #fff;

            font-size: 15px;
            line-height: 1.25;
            font-weight: 850;
        }

        .brand-subtitle {
            margin: 2px 0 0;

            color: #7E8BA0;

            font-size: 11px;
            line-height: 1.35;
        }

        /* =========================
           HERO
        ========================= */

        .hero {
            position: relative;
            overflow: hidden;

            padding: 30px 22px 27px;

            border: 1px solid var(--border);
            border-radius: var(--radius-xl);

            background:
                linear-gradient(
                    145deg,
                    rgba(255,255,255,.09),
                    rgba(255,255,255,.03)
                );

            box-shadow: var(--shadow);

            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
        }

        .hero::before {
            content: "";

            position: absolute;

            width: 200px;
            height: 200px;

            top: -95px;
            right: -75px;

            border-radius: 50%;

            background:
                radial-gradient(
                    circle,
                    rgba(79,140,255,.30),
                    transparent 70%
                );

            pointer-events: none;
        }

        .hero::after {
            content: "";

            position: absolute;

            width: 140px;
            height: 140px;

            bottom: -90px;
            left: -65px;

            border-radius: 50%;

            background:
                radial-gradient(
                    circle,
                    rgba(34,197,94,.10),
                    transparent 72%
                );

            pointer-events: none;
        }

        .hero-icon {
            position: relative;
            z-index: 1;

            width: 62px;
            height: 62px;

            display: grid;
            place-items: center;

            margin-bottom: 18px;

            border-radius: 19px;

            background:
                linear-gradient(
                    145deg,
                    rgba(255,255,255,.16),
                    rgba(255,255,255,.045)
                );

            border: 1px solid rgba(255,255,255,.11);

            font-size: 27px;

            box-shadow:
                0 15px 35px rgba(0,0,0,.24);
        }

        .eyebrow {
            position: relative;
            z-index: 1;

            display: inline-flex;
            align-items: center;
            gap: 7px;

            margin-bottom: 10px;
            padding: 6px 10px;

            border-radius: 999px;

            background: rgba(79,140,255,.11);
            border: 1px solid rgba(79,140,255,.21);

            color: #AFCBFF;

            font-size: 9px;
            font-weight: 850;

            letter-spacing: .8px;
            text-transform: uppercase;
        }

        .eyebrow-dot {
            width: 7px;
            height: 7px;

            border-radius: 50%;

            background: #71A5FF;

            box-shadow:
                0 0 12px rgba(113,165,255,.9);
        }

        .hero h1 {
            position: relative;
            z-index: 1;

            margin: 0;

            color: #FFFFFF;

            font-size: clamp(30px, 7vw, 44px);

            line-height: 1.06;
            letter-spacing: -1.25px;
        }

        .hero-description {
            position: relative;
            z-index: 1;

            max-width: 640px;

            margin: 14px 0 0;

            color: var(--muted);

            font-size: 13.5px;
            line-height: 1.8;
        }

        /* =========================
           SECTION CARD
        ========================= */

        .section {
            margin-top: 15px;

            padding: 20px;

            border: 1px solid var(--border);
            border-radius: var(--radius-lg);

            background:
                linear-gradient(
                    145deg,
                    rgba(255,255,255,.060),
                    rgba(255,255,255,.032)
                );

            box-shadow:
                0 15px 45px rgba(0,0,0,.18);

            backdrop-filter: blur(15px);
            -webkit-backdrop-filter: blur(15px);
        }

        .section-title-row {
            display: flex;
            align-items: center;
            gap: 11px;

            margin-bottom: 15px;
        }

        .section-icon {
            width: 40px;
            height: 40px;

            display: grid;
            place-items: center;

            flex: 0 0 40px;

            border-radius: 13px;

            background: rgba(79,140,255,.11);

            border: 1px solid rgba(79,140,255,.19);

            font-size: 18px;
        }

        .section-title {
            margin: 0;

            color: #FFFFFF;

            font-size: 17px;
            line-height: 1.25;
        }

        .section-text {
            margin: 0;

            color: var(--muted);

            font-size: 13px;
            line-height: 1.8;
        }

        /* =========================
           STEPS
        ========================= */

        .steps {
            display: grid;
            gap: 10px;
        }

        .step {
            display: flex;
            gap: 12px;

            padding: 12px;

            border-radius: 15px;

            background: rgba(255,255,255,.032);

            border: 1px solid rgba(255,255,255,.065);
        }

        .step-number {
            width: 31px;
            height: 31px;

            display: grid;
            place-items: center;

            flex: 0 0 31px;

            border-radius: 10px;

            color: #B4CCFF;

            background:
                linear-gradient(
                    145deg,
                    rgba(79,140,255,.22),
                    rgba(79,140,255,.07)
                );

            border: 1px solid rgba(79,140,255,.13);

            font-size: 10px;
            font-weight: 900;
        }

        .step-content {
            min-width: 0;
        }

        .step-content strong {
            display: block;

            margin-bottom: 2px;

            color: #F8FAFF;

            font-size: 13px;
            line-height: 1.35;
        }

        .step-content span {
            display: block;

            color: #8996A9;

            font-size: 11.5px;

            line-height: 1.6;
        }

        /* =========================
           ACTIONS
        ========================= */

        .action-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
        }

        .action-card {
            width: 100%;
            min-height: 69px;

            display: flex;
            align-items: center;
            gap: 13px;

            padding: 12px 14px;

            border-radius: 17px;

            text-decoration: none;

            cursor: pointer;

            transition:
                transform .18s ease,
                border-color .18s ease,
                box-shadow .18s ease;
        }

        .action-card:active {
            transform: scale(.985);
        }

        .action-card:hover {
            transform: translateY(-2px);
        }

        .action-email {
            background:
                linear-gradient(
                    145deg,
                    rgba(79,140,255,.17),
                    rgba(79,140,255,.055)
                );

            border: 1px solid rgba(79,140,255,.29);
        }

        .action-whatsapp {
            background:
                linear-gradient(
                    145deg,
                    rgba(34,197,94,.16),
                    rgba(34,197,94,.045)
                );

            border: 1px solid rgba(34,197,94,.27);
        }

        .action-call {
            background:
                linear-gradient(
                    145deg,
                    rgba(245,196,81,.13),
                    rgba(245,196,81,.04)
                );

            border: 1px solid rgba(245,196,81,.22);
        }

        .action-icon {
            width: 43px;
            height: 43px;

            display: grid;
            place-items: center;

            flex: 0 0 43px;

            border-radius: 13px;

            background: rgba(255,255,255,.085);

            font-size: 20px;
        }

        .action-content {
            min-width: 0;
            flex: 1;
        }

        .action-title {
            margin: 0 0 2px;

            color: #FFFFFF;

            font-size: 13.5px;
            line-height: 1.35;

            font-weight: 850;
        }

        .action-detail {
            margin: 0;

            color: #8D9AAE;

            font-size: 10.5px;

            line-height: 1.4;

            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .action-arrow {
            color: #ABB7C9;
            font-size: 20px;
            line-height: 1;

            opacity: .78;
        }

        /* =========================
           DATA SECTION
        ========================= */

        .data-list {
            display: grid;
            gap: 9px;
        }

        .data-item {
            display: flex;
            align-items: flex-start;
            gap: 9px;

            color: #98A5B8;

            font-size: 12px;
            line-height: 1.7;
        }

        .data-check {
            width: 22px;
            height: 22px;

            display: grid;
            place-items: center;

            flex: 0 0 22px;

            border-radius: 8px;

            color: #80E0A0;

            background: rgba(34,197,94,.09);

            border: 1px solid rgba(34,197,94,.17);

            font-size: 11px;
            font-weight: 900;
        }

        /* =========================
           NOTICE
        ========================= */

        .notice {
            margin-top: 14px;

            padding: 14px;

            border-radius: 15px;

            background:
                linear-gradient(
                    145deg,
                    rgba(245,196,81,.10),
                    rgba(245,196,81,.035)
                );

            border: 1px solid rgba(245,196,81,.17);
        }

        .notice-title {
            margin: 0 0 4px;

            color: #F6D576;

            font-size: 12px;
            font-weight: 850;
        }

        .notice-text {
            margin: 0;

            color: #9CA0A9;

            font-size: 11px;
            line-height: 1.7;
        }

        /* =========================
           FOOTER
        ========================= */

        footer {
            padding: 24px 5px 8px;

            color: #738095;

            text-align: center;

            font-size: 10.5px;
            line-height: 1.75;
        }

        footer strong {
            color: #AAB5C7;
        }

        /* =========================
           EMAIL MODAL
        ========================= */

        .email-modal {
            position: fixed;
            inset: 0;

            z-index: 99999;

            display: none;

            align-items: center;
            justify-content: center;

            padding:
                max(18px, env(safe-area-inset-top))
                17px
                max(18px, env(safe-area-inset-bottom));
        }

        .email-modal.show {
            display: flex;
        }

        .email-overlay {
            position: absolute;
            inset: 0;

            background: rgba(2,6,13,.80);

            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);

            cursor: pointer;
        }

        .email-dialog {
            position: relative;
            z-index: 2;

            width: min(100%, 430px);

            padding: 25px 20px 20px;

            border-radius: 25px;

            background:
                linear-gradient(
                    145deg,
                    rgba(27,40,65,.98),
                    rgba(9,15,27,.99)
                );

            border: 1px solid rgba(255,255,255,.12);

            box-shadow:
                0 35px 100px rgba(0,0,0,.58);

            animation:
                modalIn .22s ease-out;
        }

        @keyframes modalIn {
            from {
                opacity: 0;
                transform: translateY(15px) scale(.97);
            }

            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .email-close {
            position: absolute;

            top: 10px;
            right: 10px;

            width: 37px;
            height: 37px;

            display: grid;
            place-items: center;

            border-radius: 50%;

            background: rgba(255,255,255,.065);

            color: #FFFFFF;

            font-size: 23px;
            line-height: 1;

            cursor: pointer;
        }

        .email-close:active {
            transform: scale(.94);
        }

        .email-modal-icon {
            width: 57px;
            height: 57px;

            display: grid;
            place-items: center;

            margin-bottom: 14px;

            border-radius: 18px;

            background:
                linear-gradient(
                    145deg,
                    rgba(79,140,255,.23),
                    rgba(79,140,255,.06)
                );

            border: 1px solid rgba(79,140,255,.22);

            font-size: 25px;

            box-shadow:
                0 12px 30px rgba(79,140,255,.10);
        }

        .email-modal-badge {
            display: inline-block;

            margin-bottom: 8px;
            padding: 6px 9px;

            border-radius: 999px;

            background: rgba(79,140,255,.10);

            border: 1px solid rgba(79,140,255,.17);

            color: #AFCBFF;

            font-size: 8.5px;
            font-weight: 850;

            letter-spacing: .8px;
        }

        .email-dialog h3 {
            margin: 0 0 8px;

            color: #FFFFFF;

            font-size: 23px;
            line-height: 1.15;

            letter-spacing: -.3px;
        }

        .email-dialog-description {
            margin: 0;

            color: #A8B3C5;

            font-size: 12.5px;
            line-height: 1.75;
        }

        .email-address-box {
            margin: 17px 0 13px;

            padding: 15px 13px;

            border-radius: 16px;

            text-align: center;

            background: rgba(255,255,255,.045);

            border: 1px solid rgba(255,255,255,.09);
        }

        .email-address-label {
            display: block;

            margin-bottom: 5px;

            color: #7F8CA1;

            font-size: 9px;
            font-weight: 800;

            letter-spacing: .65px;
            text-transform: uppercase;
        }

        .email-address {
            display: block;

            color: #FFFFFF;

            font-size: 14px;
            font-weight: 800;

            word-break: break-word;
        }

        .email-help {
            margin: 0;

            color: #8C99AC;

            font-size: 10.8px;
            line-height: 1.7;

            text-align: left;
        }

        .email-ok {
            width: 100%;
            min-height: 49px;

            margin-top: 16px;

            border-radius: 15px;

            background:
                linear-gradient(
                    135deg,
                    var(--blue),
                    var(--blue-dark)
                );

            color: #FFFFFF;

            font-size: 13px;
            font-weight: 850;

            box-shadow:
                0 10px 30px rgba(79,140,255,.20);

            cursor: pointer;
        }

        .email-ok:active {
            transform: scale(.985);
        }

        /* =========================
           DESKTOP
        ========================= */

        @media (min-width: 620px) {

            .page {
                padding-left: 24px;
                padding-right: 24px;
            }

            .hero {
                padding:
                    36px 30px
                    31px;
            }

            .section {
                padding: 24px;
            }

            .action-grid {
                grid-template-columns: 1fr 1fr;
            }

            .action-call {
                grid-column: 1 / -1;
            }
        }

        /* =========================
           SMALL PHONES
        ========================= */

        @media (max-width: 370px) {

            .page {
                padding-left: 10px;
                padding-right: 10px;
            }

            .hero {
                padding:
                    27px 18px
                    24px;
            }

            .section {
                padding: 18px;
            }

            .hero h1 {
                font-size: 29px;
            }

            .action-card {
                padding-left: 11px;
                padding-right: 11px;
            }

            .action-icon {
                width: 41px;
                height: 41px;
                flex-basis: 41px;
            }
        }

        /* =========================
           REDUCED MOTION
        ========================= */

        @media (prefers-reduced-motion: reduce) {

            html {
                scroll-behavior: auto;
            }

            .action-card,
            .email-dialog {
                transition: none;
                animation: none;
            }
        }
    

        /* =====================================================
           PREMIUM GLASSMORPHISM LAYER — VISUAL ONLY
           Existing Hindi content and JavaScript are unchanged.
        ===================================================== */
        body {
            position: relative;
            isolation: isolate;
            overflow-x: hidden;
            background:
                radial-gradient(ellipse at 12% 10%, rgba(67, 117, 255, .25), transparent 30%),
                radial-gradient(ellipse at 88% 22%, rgba(28, 205, 163, .15), transparent 28%),
                radial-gradient(ellipse at 55% 82%, rgba(131, 92, 255, .13), transparent 34%),
                linear-gradient(145deg, #050914 0%, #0A1425 48%, #070B14 100%);
            background-attachment: fixed;
        }

        body::before,
        body::after {
            content: "";
            position: fixed;
            z-index: -1;
            width: 250px;
            height: 250px;
            border-radius: 50%;
            pointer-events: none;
            filter: blur(45px);
            opacity: .48;
            will-change: transform;
        }

        body::before {
            top: 8%;
            left: -115px;
            background: rgba(60, 126, 255, .25);
            animation: pjmcGlassFloatA 13s ease-in-out infinite;
        }

        body::after {
            right: -125px;
            bottom: 5%;
            background: rgba(36, 204, 157, .17);
            animation: pjmcGlassFloatB 16s ease-in-out infinite;
        }

        .page {
            position: relative;
            z-index: 1;
        }

        .brand {
            position: relative;
            padding: 12px 15px;
            margin-bottom: 14px;
            border: 1px solid rgba(255,255,255,.11);
            border-radius: 21px;
            background: linear-gradient(135deg, rgba(255,255,255,.085), rgba(255,255,255,.025));
            box-shadow: 0 16px 38px rgba(0,0,0,.16), inset 0 1px 0 rgba(255,255,255,.10);
            backdrop-filter: blur(24px) saturate(145%);
            -webkit-backdrop-filter: blur(24px) saturate(145%);
        }

        .brand-logo {
            border: 1px solid rgba(255,255,255,.30);
            box-shadow: 0 10px 30px rgba(79,140,255,.30), inset 0 1px 0 rgba(255,255,255,.30);
        }

        .brand-subtitle {
            color: #A5B3C9;
        }

        .hero {
            border: 1px solid rgba(255,255,255,.17);
            background:
                linear-gradient(135deg, rgba(255,255,255,.115), rgba(255,255,255,.035) 54%, rgba(79,140,255,.055)),
                rgba(12,22,39,.48);
            box-shadow:
                0 30px 85px rgba(0,0,0,.42),
                inset 0 1px 0 rgba(255,255,255,.17),
                inset 0 -1px 0 rgba(255,255,255,.035);
            backdrop-filter: blur(28px) saturate(155%);
            -webkit-backdrop-filter: blur(28px) saturate(155%);
        }

        .hero::before {
            opacity: .9;
            animation: pjmcGlassOrb 10s ease-in-out infinite;
        }

        .hero::after {
            opacity: .8;
            animation: pjmcGlassOrb 12s ease-in-out infinite reverse;
        }

        .hero-icon {
            background: linear-gradient(145deg, rgba(255,255,255,.19), rgba(255,255,255,.045));
            border-color: rgba(255,255,255,.17);
            box-shadow: 0 15px 35px rgba(0,0,0,.25), inset 0 1px 0 rgba(255,255,255,.16);
        }

        .eyebrow {
            background: linear-gradient(135deg, rgba(79,140,255,.18), rgba(79,140,255,.07));
            border-color: rgba(130,174,255,.30);
            box-shadow: inset 0 1px 0 rgba(255,255,255,.07);
        }

        .section {
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255,255,255,.13);
            background:
                linear-gradient(145deg, rgba(255,255,255,.085), rgba(255,255,255,.027) 58%, rgba(80,120,200,.035)),
                rgba(10,18,32,.48);
            box-shadow:
                0 20px 55px rgba(0,0,0,.24),
                inset 0 1px 0 rgba(255,255,255,.12),
                inset 0 -1px 0 rgba(255,255,255,.025);
            backdrop-filter: blur(25px) saturate(145%);
            -webkit-backdrop-filter: blur(25px) saturate(145%);
            transition: border-color .25s ease, transform .25s ease, box-shadow .25s ease;
        }

        .section::before {
            content: "";
            position: absolute;
            top: 0;
            left: 8%;
            right: 8%;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,.23), transparent);
            pointer-events: none;
        }

        .section-title-row,
        .section > p,
        .section > .steps,
        .section > .action-grid,
        .section > .data-list,
        .section > .notice {
            position: relative;
            z-index: 1;
        }

        .section-icon {
            background: linear-gradient(145deg, rgba(79,140,255,.19), rgba(79,140,255,.055));
            border-color: rgba(130,174,255,.24);
            box-shadow: inset 0 1px 0 rgba(255,255,255,.07);
        }

        .step {
            border-color: rgba(255,255,255,.085);
            background: linear-gradient(130deg, rgba(255,255,255,.055), rgba(255,255,255,.018));
            box-shadow: inset 0 1px 0 rgba(255,255,255,.045);
            transition: transform .2s ease, border-color .2s ease, background .2s ease;
        }

        .step:hover {
            transform: translateX(3px);
            border-color: rgba(120,164,255,.22);
            background: linear-gradient(130deg, rgba(79,140,255,.085), rgba(255,255,255,.025));
        }

        .step-number {
            box-shadow: inset 0 1px 0 rgba(255,255,255,.10), 0 5px 16px rgba(0,0,0,.12);
        }

        .action-card {
            position: relative;
            overflow: hidden;
            isolation: isolate;
            box-shadow: inset 0 1px 0 rgba(255,255,255,.085), 0 9px 25px rgba(0,0,0,.12);
            backdrop-filter: blur(16px) saturate(140%);
            -webkit-backdrop-filter: blur(16px) saturate(140%);
        }

        .action-card::before {
            content: "";
            position: absolute;
            z-index: -1;
            top: 0;
            left: -130%;
            width: 70%;
            height: 100%;
            transform: skewX(-22deg);
            background: linear-gradient(90deg, transparent, rgba(255,255,255,.10), transparent);
            transition: left .65s ease;
            pointer-events: none;
        }

        .action-card:hover::before {
            left: 150%;
        }

        .action-email {
            background: linear-gradient(135deg, rgba(79,140,255,.19), rgba(79,140,255,.045));
            border-color: rgba(105,157,255,.33);
        }

        .action-whatsapp {
            background: linear-gradient(135deg, rgba(34,197,94,.17), rgba(34,197,94,.035));
            border-color: rgba(75,222,128,.29);
        }

        .action-call {
            background: linear-gradient(135deg, rgba(245,196,81,.14), rgba(245,196,81,.025));
            border-color: rgba(245,196,81,.25);
        }

        .action-card:hover {
            box-shadow: inset 0 1px 0 rgba(255,255,255,.12), 0 15px 32px rgba(0,0,0,.20);
        }

        .action-icon {
            border: 1px solid rgba(255,255,255,.085);
            background: linear-gradient(145deg, rgba(255,255,255,.13), rgba(255,255,255,.035));
            box-shadow: inset 0 1px 0 rgba(255,255,255,.07);
        }

        .data-check {
            box-shadow: inset 0 1px 0 rgba(255,255,255,.07);
        }

        .notice {
            background: linear-gradient(135deg, rgba(245,196,81,.13), rgba(245,196,81,.035));
            border-color: rgba(245,196,81,.22);
            box-shadow: inset 0 1px 0 rgba(255,255,255,.055);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
        }

        footer {
            padding: 23px 15px 12px;
            margin-top: 15px;
            border: 1px solid rgba(255,255,255,.075);
            border-radius: 19px;
            background: linear-gradient(145deg, rgba(255,255,255,.045), rgba(255,255,255,.012));
            box-shadow: inset 0 1px 0 rgba(255,255,255,.055);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
        }

        .email-overlay {
            background: rgba(2,6,13,.68);
            backdrop-filter: blur(18px) saturate(130%);
            -webkit-backdrop-filter: blur(18px) saturate(130%);
        }

        .email-dialog {
            overflow: hidden;
            background:
                linear-gradient(145deg, rgba(255,255,255,.12), rgba(255,255,255,.035)),
                linear-gradient(150deg, rgba(20,36,64,.96), rgba(7,13,25,.97));
            border-color: rgba(255,255,255,.17);
            box-shadow:
                0 38px 110px rgba(0,0,0,.62),
                inset 0 1px 0 rgba(255,255,255,.14);
            backdrop-filter: blur(30px) saturate(150%);
            -webkit-backdrop-filter: blur(30px) saturate(150%);
        }

        .email-close {
            border: 1px solid rgba(255,255,255,.085);
            background: rgba(255,255,255,.075);
            box-shadow: inset 0 1px 0 rgba(255,255,255,.08);
        }

        .email-address-box {
            background: rgba(255,255,255,.055);
            border-color: rgba(255,255,255,.12);
            box-shadow: inset 0 1px 0 rgba(255,255,255,.06);
        }

        .email-ok {
            border: 1px solid rgba(255,255,255,.18);
            background: linear-gradient(135deg, #5A98FF, #326EEA);
            box-shadow: 0 12px 30px rgba(79,140,255,.28), inset 0 1px 0 rgba(255,255,255,.20);
        }

        @keyframes pjmcGlassFloatA {
            0%, 100% { transform: translate3d(0, 0, 0) scale(1); }
            50% { transform: translate3d(48px, 35px, 0) scale(1.12); }
        }

        @keyframes pjmcGlassFloatB {
            0%, 100% { transform: translate3d(0, 0, 0) scale(1); }
            50% { transform: translate3d(-36px, -28px, 0) scale(1.10); }
        }

        @keyframes pjmcGlassOrb {
            0%, 100% { transform: translate3d(0, 0, 0); }
            50% { transform: translate3d(-12px, 10px, 0); }
        }

        @media (prefers-reduced-motion: reduce) {
            body::before,
            body::after,
            .hero::before,
            .hero::after {
                animation: none !important;
            }

            .step,
            .action-card,
            .action-card::before,
            .section {
                transition: none !important;
            }
        }

    </style>
</head>

<body>

<div class="page">

    <!-- =========================
         BRAND
    ========================= -->

    <div class="brand">

        <div class="brand-logo">
            P
        </div>

        <div>
            <p class="brand-title">
                PJMC Student
            </p>

            <p class="brand-subtitle">
                Pawan Jha Mathematics Classes
            </p>
        </div>

    </div>


    <!-- =========================
         HERO
    ========================= -->

    <section class="hero">

        <div class="hero-icon">
            🗑️
        </div>

        <div class="eyebrow">
            <span class="eyebrow-dot"></span>
            खाता प्रबंधन
        </div>

        <h1>
            अपना खाता हटाने का अनुरोध करें
        </h1>

        <p class="hero-description">
            नीचे दिए गए संपर्क माध्यमों में से किसी एक का उपयोग करके आप अपने PJMC Student खाते और उससे जुड़े व्यक्तिगत डेटा को हटाने का अनुरोध कर सकते हैं।
        </p>

    </section>


    <!-- =========================
         HOW IT WORKS
    ========================= -->

    <section class="section">

        <div class="section-title-row">

            <div class="section-icon">
                📋
            </div>

            <h2 class="section-title">
                अनुरोध कैसे भेजें
            </h2>

        </div>

        <div class="steps">

            <div class="step">

                <div class="step-number">
                    01
                </div>

                <div class="step-content">

                    <strong>
                        संपर्क का माध्यम चुनें
                    </strong>

                    <span>
                        खाता हटाने का अनुरोध शुरू करने के लिए ईमेल या WhatsApp से संपर्क करें।
                    </span>

                </div>

            </div>


            <div class="step">

                <div class="step-number">
                    02
                </div>

                <div class="step-content">

                    <strong>
                        अपने खाते की जानकारी दें
                    </strong>

                    <span>
                        अपना पूरा नाम और पंजीकृत मोबाइल नंबर दें, ताकि आपके खाते की पहचान की जा सके।
                    </span>

                </div>

            </div>


            <div class="step">

                <div class="step-number">
                    03
                </div>

                <div class="step-content">

                    <strong>
                        खाता हटाने का स्पष्ट अनुरोध करें
                    </strong>

                    <span>
                        स्पष्ट रूप से बताएँ कि आप अपना PJMC Student खाता और उससे जुड़ा व्यक्तिगत डेटा हटवाना चाहते हैं।
                    </span>

                </div>

            </div>


            <div class="step">

                <div class="step-number">
                    04
                </div>

                <div class="step-content">

                    <strong>
                        जाँच और अनुरोध पर कार्रवाई
                    </strong>

                    <span>
                        खाता हटाने की प्रक्रिया पूरी करने से पहले आपके अनुरोध की पुष्टि की जा सकती है।
                    </span>

                </div>

            </div>

        </div>

    </section>


    <!-- =========================
         CONTACT OPTIONS
    ========================= -->

    <section class="section">

        <div class="section-title-row">

            <div class="section-icon">
                🔐
            </div>

            <h2 class="section-title">
                खाता हटाने में सहायता
            </h2>

        </div>

        <p
            class="section-text"
            style="margin-bottom:17px;"
        >
            खाता हटाने के संबंध में PJMC Student सहायता टीम से संपर्क करने के लिए नीचे दिए गए विकल्पों में से कोई एक चुनें।
        </p>


        <div class="action-grid">


            <!-- EMAIL -->
            <button
                type="button"
                class="action-card action-email"
                onclick="showEmailInfo()"
                aria-label="ईमेल से खाता हटाने की सहायता लें"
            >

                <div class="action-icon">
                    ✉️
                </div>

                <div class="action-content">

                    <p class="action-title">
                        ईमेल से अनुरोध करें
                    </p>

                    <p class="action-detail">
                        हमारी सहायता टीम से संपर्क करें
                    </p>

                </div>

                <div class="action-arrow">
                    ›
                </div>

            </button>


            <!-- WHATSAPP -->
            <a
                class="action-card action-whatsapp"
                href="https://wa.me/919117921793?text=%E0%A4%A8%E0%A4%AE%E0%A4%B8%E0%A5%8D%E0%A4%A4%E0%A5%87%2C%20%E0%A4%AE%E0%A5%88%E0%A4%82%20%E0%A4%85%E0%A4%AA%E0%A4%A8%E0%A5%87%20PJMC%20Student%20%E0%A4%96%E0%A4%BE%E0%A4%A4%E0%A5%87%20%E0%A4%94%E0%A4%B0%20%E0%A4%89%E0%A4%B8%E0%A4%B8%E0%A5%87%20%E0%A4%9C%E0%A5%81%E0%A4%A1%E0%A4%BC%E0%A5%87%20%E0%A4%B5%E0%A5%8D%E0%A4%AF%E0%A4%95%E0%A5%8D%E0%A4%A4%E0%A4%BF%E0%A4%97%E0%A4%A4%20%E0%A4%A1%E0%A5%87%E0%A4%9F%E0%A4%BE%20%E0%A4%95%E0%A5%8B%20%E0%A4%B9%E0%A4%9F%E0%A4%BE%E0%A4%A8%E0%A5%87%20%E0%A4%95%E0%A4%BE%20%E0%A4%85%E0%A4%A8%E0%A5%81%E0%A4%B0%E0%A5%8B%E0%A4%A7%20%E0%A4%95%E0%A%B0%E0%A4%A4%E0%A4%BE%2F%E0%A4%95%E0%A4%B0%E0%A4%A4%E0%A5%80%20%E0%A4%B9%E0%A5%82%E0%A4%81%E0%A5%A4%0A%0A%E0%A4%AA%E0%A5%82%E0%A4%B0%E0%A4%BE%20%E0%A4%A8%E0%A4%BE%E0%A4%AE%3A%20%0A%E0%A4%AA%E0%A4%82%E0%A4%9C%E0%A5%80%E0%A4%95%E0%A5%83%E0%A4%A4%20%E0%A4%AE%E0%A5%8B%E0%A4%AC%E0%A4%BE%E0%A4%87%E0%A4%B2%20%E0%A4%A8%E0%A4%82%E0%A4%AC%E0%A4%B0%3A%20"
                target="_blank"
                rel="noopener noreferrer"
                aria-label="WhatsApp से खाता हटाने का अनुरोध करें"
            >

                <div class="action-icon">
                    💬
                </div>

                <div class="action-content">

                    <p class="action-title">
                        WhatsApp से अनुरोध करें
                    </p>

                    <p class="action-detail">
                        +91 91179 21793
                    </p>

                </div>

                <div class="action-arrow">
                    ›
                </div>

            </a>


            <!-- CALL -->
            <a
                class="action-card action-call"
                href="tel:+919117921793"
                aria-label="खाता हटाने की सहायता के लिए कॉल करें"
            >

                <div class="action-icon">
                    📞
                </div>

                <div class="action-content">

                    <p class="action-title">
                        सहायता के लिए कॉल करें
                    </p>

                    <p class="action-detail">
                        +91 91179 21793
                    </p>

                </div>

                <div class="action-arrow">
                    ›
                </div>

            </a>


        </div>

    </section>


    <!-- =========================
         WHAT WILL BE DELETED
    ========================= -->

    <section class="section">

        <div class="section-title-row">

            <div class="section-icon">
                🛡️
            </div>

            <h2 class="section-title">
                आपका अनुरोध मिलने के बाद क्या होगा?
            </h2>

        </div>


        <div class="data-list">


            <div class="data-item">

                <div class="data-check">
                    ✓
                </div>

                <div>
                    आपके खाते को हटाने के अनुरोध की समीक्षा की जाएगी और आवश्यकता होने पर उसकी पुष्टि की जाएगी।
                </div>

            </div>


            <div class="data-item">

                <div class="data-check">
                    ✓
                </div>

                <div>
                    जहाँ लागू होगा, खाते से जुड़ा व्यक्तिगत डेटा हटा दिया जाएगा।
                </div>

            </div>


            <div class="data-item">

                <div class="data-check">
                    ✓
                </div>

                <div>
                    कानूनी आवश्यकता, सुरक्षा, धोखाधड़ी की रोकथाम या सेवा संचालन जैसे वैध कारणों से कुछ जानकारी सुरक्षित रखी जा सकती है।
                </div>

            </div>


        </div>


        <div class="notice">

            <p class="notice-title">
                महत्वपूर्ण सूचना
            </p>

            <p class="notice-text">
                कृपया अपने खाते की पहचान के लिए केवल आवश्यक जानकारी दें। अपना पासवर्ड, OTP, PIN या लॉगिन से जुड़ी अन्य गोपनीय जानकारी कभी साझा न करें।
            </p>

        </div>

    </section>


    <!-- =========================
         SUPPORT INFORMATION
    ========================= -->

    <section class="section">

        <div class="section-title-row">

            <div class="section-icon">
                ℹ️
            </div>

            <h2 class="section-title">
                खाता हटाने में सहायता
            </h2>

        </div>

        <p class="section-text">
            यह वेबपेज PJMC Student खाते को हटाने के अनुरोधों के लिए है। सहायता के लिए ऊपर दिए गए ईमेल, WhatsApp या कॉल विकल्पों का उपयोग करें।
        </p>

    </section>


    <!-- =========================
         FOOTER
    ========================= -->

    <footer>

        <strong>
            PJMC Student
        </strong>
        <br>

        Pawan Jha Mathematics Classes
        <br>

        वार्ड नं. 01, सुखपुर, सुपौल, बिहार - 852130
        <br><br>

        अंतिम अपडेट: 24 सितंबर 2026

    </footer>

</div>


<!-- =========================
     EMAIL MODAL
========================= -->

<div
    id="emailModal"
    class="email-modal"
    aria-hidden="true"
>

    <!-- BACKDROP -->
    <div
        class="email-overlay"
        onclick="closeEmailInfo()"
    ></div>


    <!-- DIALOG -->
    <div
        class="email-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="emailModalTitle"
    >

        <button
            type="button"
            class="email-close"
            onclick="closeEmailInfo()"
            aria-label="बंद करें"
        >
            ×
        </button>


        <div class="email-modal-icon">
            ✉️
        </div>


        <div class="email-modal-badge">
            खाता हटाने में सहायता
        </div>


        <h3 id="emailModalTitle">
            ईमेल से संपर्क करें
        </h3>


        <p class="email-dialog-description">
            अपने PJMC Student खाते और उससे जुड़े व्यक्तिगत डेटा को हटाने का अनुरोध करने के लिए नीचे दिए गए ईमेल पते पर हमारी सहायता टीम से संपर्क करें।
        </p>


        <div class="email-address-box">

            <span class="email-address-label">
                सहायता ईमेल
            </span>

            <strong class="email-address">
                apkaapnashivam@gmail.com
            </strong>

        </div>


        <p class="email-help">
            ईमेल में अपना पूरा नाम और पंजीकृत मोबाइल नंबर लिखें, ताकि हम आपके खाते की पहचान करके हटाने के अनुरोध पर कार्रवाई कर सकें।
        </p>


        <button
            type="button"
            class="email-ok"
            onclick="closeEmailInfo()"
        >
            समझ गया
        </button>

    </div>

</div>


<script>

    /* =========================
       EMAIL POPUP
    ========================= */

    function showEmailInfo() {

        const modal = document.getElementById("emailModal");

        modal.classList.add("show");

        modal.setAttribute("aria-hidden", "false");

        document.body.classList.add("modal-open");
    }


    function closeEmailInfo() {

        const modal = document.getElementById("emailModal");

        modal.classList.remove("show");

        modal.setAttribute("aria-hidden", "true");

        document.body.classList.remove("modal-open");
    }


    /* =========================
       ESC KEY
    ========================= */

    document.addEventListener("keydown", function(event) {

        if (event.key === "Escape") {

            closeEmailInfo();

        }

    });


    /* =========================
       PREVENT BACKGROUND SCROLL
    ========================= */

    document
        .getElementById("emailModal")
        .addEventListener("touchmove", function(event) {

            if (event.target === this) {

                event.preventDefault();

            }

        }, { passive: false });

</script>

</body>
</html>