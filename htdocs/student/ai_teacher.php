<?php
session_name('PJMC_STUDENT_SESSION');
session_start();

if (!isset($_SESSION['student_id'])) {
    header('Location:login.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="hi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#f6f8fc">
    <title>PJMC AI Teacher | Coming Soon</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Noto+Sans+Devanagari:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

    <style>
        :root {
            --ink: #18243b;
            --muted: #64748b;
            --blue: #315bea;
            --line: #e5eaf3;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            min-height: 100dvh;
            background:
                radial-gradient(ellipse 68% 42% at 50% 1%, rgba(197, 213, 255, .44), transparent 85%),
                linear-gradient(180deg, #f8faff 0%, #f3f6fb 100%);
            color: var(--ink);
            font-family: 'DM Sans', 'Noto Sans Devanagari', sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        .ai-page {
            width: min(100% - 32px, 760px);
            margin: 0 auto;
            padding: clamp(34px, 7vh, 76px) 0 125px;
        }

        .ai-brand {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 11px;
            margin-bottom: 38px;
            font-size: 15px;
            font-weight: 800;
            letter-spacing: .08em;
        }

        .ai-brand-mark {
            display: grid;
            place-items: center;
            width: 38px;
            height: 38px;
            border-radius: 12px;
            background: #243b83;
            color: #fff;
            font-size: 18px;
            box-shadow: 0 8px 18px rgba(36, 59, 131, .17);
        }

        .ai-panel {
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, .9);
            border-radius: 29px;
            padding: 47px 43px 34px;
            background: rgba(255, 255, 255, .76);
            box-shadow: 0 21px 65px rgba(35, 58, 101, .075), 0 2px 8px rgba(35, 58, 101, .035);
            text-align: center;
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
        }

        .ai-status {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            padding: 8px 13px;
            border: 1px solid #dce8ff;
            border-radius: 30px;
            background: #f2f7ff;
            color: #3154aa;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .09em;
        }

        .ai-status-dot {
            width: 7px;
            height: 7px;
            background: #4e7df3;
            border-radius: 50%;
            box-shadow: 0 0 0 4px rgba(78, 125, 243, .11);
        }

        .ai-video-frame {
            width: 100%;
            margin: 27px auto 26px;
            overflow: hidden;
            aspect-ratio: 16 / 9;
            border: 1px solid #dce4f1;
            border-radius: 18px;
            background: #e8edf6;
            box-shadow: 0 13px 28px rgba(22, 40, 74, .1);
        }

        .ai-video-frame video {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .ai-eyebrow {
            margin: 0 0 10px;
            color: #5070b8;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .2em;
        }

        .ai-title {
            margin: 0;
            font-size: clamp(30px, 5vw, 43px);
            line-height: 1.25;
            font-weight: 800;
            letter-spacing: -.045em;
        }

        .ai-title span { color: var(--blue); }

        .ai-subtitle {
            margin: 17px auto 0;
            max-width: 490px;
            font-family: 'Noto Sans Devanagari', 'DM Sans', sans-serif;
            font-size: 15px;
            line-height: 1.95;
            color: var(--muted);
        }

        .ai-features {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin: 32px 0 26px;
            text-align: left;
        }

        .ai-feature {
            min-width: 0;
            padding: 17px 14px;
            border: 1px solid var(--line);
            border-radius: 16px;
            background: rgba(248, 250, 255, .85);
        }

        .ai-feature-icon {
            display: grid;
            place-items: center;
            width: 34px;
            height: 34px;
            margin-bottom: 12px;
            border-radius: 11px;
            background: #eaf0ff;
            color: #3c63d5;
            font-size: 15px;
        }

        .ai-feature h3 {
            margin: 0 0 5px;
            font-size: 12px;
            font-weight: 800;
        }

        .ai-feature p {
            margin: 0;
            color: var(--muted);
            font-size: 11px;
            line-height: 1.7;
        }

        .ai-development {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            padding: 17px 0;
            border-top: 1px solid var(--line);
            border-bottom: 1px solid var(--line);
            text-align: left;
        }

        .ai-development strong {
            display: block;
            margin-bottom: 4px;
            font-size: 12px;
        }

        .ai-development small {
            color: var(--muted);
            font-size: 11px;
        }

        .ai-development-badge {
            flex-shrink: 0;
            padding: 8px 10px;
            border: 1px solid #e1e8f8;
            border-radius: 9px;
            background: #f5f8ff;
            color: #4868bd;
            font-size: 10px;
            font-weight: 800;
            white-space: nowrap;
        }

        .ai-dashboard-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 11px;
            width: min(100%, 285px);
            min-height: 48px;
            margin-top: 26px;
            border: 1px solid #254bd1;
            border-radius: 13px;
            background: #315bea;
            box-shadow: 0 9px 18px rgba(49, 91, 234, .2);
            color: #fff;
            font-family: inherit;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            transition: background .2s ease, transform .2s ease, box-shadow .2s ease;
        }

        .ai-dashboard-link:hover,
        .ai-dashboard-link:focus-visible {
            background: #254ad0;
            color: #fff;
            box-shadow: 0 12px 21px rgba(49, 91, 234, .22);
            transform: translateY(-2px);
        }

        .ai-dashboard-link:focus-visible { outline: 3px solid #a6baff; outline-offset: 3px; }

        .ai-footer {
            margin-top: 24px;
            color: #97a3b6;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: .03em;
            text-align: center;
        }

        @media (max-width: 580px) {
            .ai-page { width: min(100% - 24px, 440px); padding: 25px 0 125px; }
            .ai-brand { margin-bottom: 20px; }
            .ai-panel { padding: 30px 19px 25px; border-radius: 23px; }
            .ai-video-frame { margin: 23px auto 22px; border-radius: 13px; }
            .ai-subtitle { font-size: 13px; line-height: 1.9; }
            .ai-features { gap: 9px; margin: 26px 0 23px; }
            .ai-feature { padding: 12px 9px; border-radius: 13px; }
            .ai-feature h3 { font-size: 10px; }
            .ai-feature p { font-size: 10px; }
            .ai-feature-icon { width: 30px; height: 30px; margin-bottom: 10px; }
            .ai-development { align-items: flex-start; }
        }

        @media (max-width: 340px) {
            .ai-features { grid-template-columns: 1fr; }
            .ai-feature { display: flex; align-items: center; gap: 12px; }
            .ai-feature-icon { flex-shrink: 0; margin-bottom: 0; }
        }

        @media (prefers-reduced-motion: reduce) {
            .ai-dashboard-link { transition: none; }
        }
    </style>
</head>
<body>
    <main class="ai-page">
        <header class="ai-brand" aria-label="PJMC AI Teacher">
            <span class="ai-brand-mark" aria-hidden="true"><i class="fa-solid fa-graduation-cap"></i></span>
            <span>PJMC <span style="color:#315bea">AI</span></span>
        </header>

        <section class="ai-panel" aria-labelledby="ai-title">
            <div class="ai-status"><span class="ai-status-dot"></span> COMING SOON</div>

            <div class="ai-video-frame">
                <video autoplay muted loop playsinline preload="metadata" aria-label="PJMC AI Teacher निर्माण कार्य का वीडियो">
                    <source src="assets/videos/ai-teacher-working.mp4" type="video/mp4">
                    आपका ब्राउज़र वीडियो नहीं चला पा रहा है।
                </video>
            </div>

            <p class="ai-eyebrow">A SMARTER WAY TO LEARN</p>
            <h1 class="ai-title" id="ai-title">Your Personal <span>AI Teacher</span></h1>
            <p class="ai-subtitle">
                सीखने का एक नया अनुभव जल्द आने वाला है।<br>
                हम आपके लिए एक स्मार्ट AI Teacher तैयार कर रहे हैं,
                जो पढ़ाई को और आसान और प्रभावी बनाएगा।
            </p>

            <div class="ai-features" aria-label="आने वाली सुविधाएँ">
                <div class="ai-feature">
                    <div class="ai-feature-icon" aria-hidden="true"><i class="fa-regular fa-comments"></i></div>
                    <h3>AI Doubt Solver</h3>
                    <p>सवालों का आसान समाधान</p>
                </div>
                <div class="ai-feature">
                    <div class="ai-feature-icon" aria-hidden="true"><i class="fa-solid fa-book-open-reader"></i></div>
                    <h3>Smart Learning</h3>
                    <p>बेहतर तरीके से पढ़ाई</p>
                </div>
                <div class="ai-feature">
                    <div class="ai-feature-icon" aria-hidden="true"><i class="fa-solid fa-bullseye"></i></div>
                    <h3>Exam Practice</h3>
                    <p>तैयारी के लिए अभ्यास</p>
                </div>
            </div>

            <div class="ai-development">
                <div>
                    <strong>We're building something special</strong>
                    <small>यह सुविधा अभी विकसित की जा रही है।</small>
                </div>
                <span class="ai-development-badge"><i class="fa-solid fa-code-branch" aria-hidden="true"></i> IN DEVELOPMENT</span>
            </div>

            <a class="ai-dashboard-link" href="dashboard.php">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to Dashboard
            </a>
        </section>

        <footer class="ai-footer">MADE FOR PJMC STUDENTS</footer>
    </main>

    <!-- Existing student bottom navigation remains unchanged. -->
    <?php require_once __DIR__ . '/bottom_nav.php'; ?>
    <script src="/student/global-language.js"></script>
</body>
</html>
