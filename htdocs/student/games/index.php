<?php
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
?>
<!doctype html>
<html lang="hi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PJMC Games</title>

    <style>
        :root {
            color-scheme: light dark;
            --bg: #e8ecf2;
            --card: #eff3f8;
            --ink: #303b4a;
            --muted: #536073;
            --blue: #365bb4;
            --chip: #e0e9fc;
            --edge: #ffffff;
            --shadow: #c8cfd9;
            --track: #d5dff1;
        }

        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #151d2a;
                --card: #202c3d;
                --ink: #edf2fa;
                --muted: #c1cbdb;
                --blue: #b4caff;
                --chip: #293b59;
                --edge: #36455a;
                --shadow: #0f1722;
                --track: #374861;
            }
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 24px 16px;
            min-height: 100vh;
            min-height: 100dvh;
            display: grid;
            place-items: center;
            background: var(--bg);
            color: var(--ink);
            font: 16px/1.6 system-ui, sans-serif;
        }

        main {
            width: min(100%, 420px);
            padding: 32px 24px 24px;
            text-align: center;
            border: 1px solid var(--edge);
            border-radius: 28px;
            background: var(--card);
            box-shadow:
                8px 10px 24px var(--shadow),
                -4px -4px 14px var(--edge);
        }

        .icon {
            display: inline-grid;
            place-items: center;
            width: 66px;
            height: 66px;
            border-radius: 21px;
            color: var(--blue);
            box-shadow:
                4px 5px 9px var(--shadow),
                -3px -3px 8px var(--edge);
        }

        .badge {
            display: table;
            margin: 20px auto 8px;
            padding: 5px 13px;
            border-radius: 20px;
            background: var(--chip);
            color: var(--blue);
            font-size: 0.86rem;
            font-weight: 650;
        }

        .badge::before {
            content: '';
            display: inline-block;
            vertical-align: middle;
            width: 8px;
            height: 8px;
            margin-right: 7px;
            border-radius: 50%;
            background: currentColor;
            animation: pulse 2s ease-in-out infinite;
        }

        h1 {
            margin: 12px 0 6px;
            font-size: clamp(1.45rem, 6vw, 2rem);
            line-height: 1.35;
        }

        p {
            margin: 0;
            color: var(--muted);
        }

        .track {
            width: 70px;
            height: 3px;
            margin: 20px auto 24px;
            overflow: hidden;
            border-radius: 3px;
            background: var(--track);
        }

        .track::after {
            content: '';
            display: block;
            width: 26px;
            height: 100%;
            border-radius: inherit;
            background: var(--blue);
            animation: glide 2s ease-in-out infinite alternate;
        }

        a {
            display: block;
            padding: 12px;
            border-radius: 15px;
            background: #4165bd;
            color: #ffffff;
            text-decoration: none;
            font-weight: 650;
        }

        a:focus-visible {
            outline: 3px solid var(--blue);
            outline-offset: 4px;
        }

        @keyframes pulse {
            50% {
                opacity: 0.45;
            }
        }

        @keyframes glide {
            to {
                transform: translateX(44px);
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .badge::before,
            .track::after {
                animation: none;
            }
        }
    </style>
</head>

<body>
    <main>
        <div class="icon" aria-hidden="true">
            <svg
                width="38"
                height="38"
                viewBox="0 0 32 32"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
            >
                <path d="M10 9h12c3 0 5 3 6 8l1 5c.6 4-3 5-5 3l-5-5h-6l-5 5c-2 2-6 1-5-3l1-5c1-5 3-8 6-8Z"/>
                <path d="M8 15h6m-3-3v6m10-4h.1m3 3h.1"/>
            </svg>
        </div>

        <div class="badge" id="status">गेम्स में सुधार जारी है</div>

        <h1 id="heading">गेम्स फिलहाल बंद हैं</h1>

        <p id="message">
            हम बिहार बोर्ड, नवोदय और सैनिक स्कूल की तैयारी वाले गेम्स को
            बेहतर बना रहे हैं। काम पूरा होते ही आप फिर से यहीं खेल सकेंगे।
        </p>

        <div class="track" aria-hidden="true"></div>

        <a href="../dashboard.php">
            ← <span id="back">डैशबोर्ड पर लौटें</span>
        </a>
    </main>

    <script>
        (() => {
            const translations = {
                en: {
                    status: 'Game improvements in progress',
                    heading: 'Games are temporarily unavailable',
                    message: 'We’re improving the games for Bihar Board, Navodaya and Sainik School exam preparation. You can play here again when the update is ready.',
                    back: 'Back to dashboard'
                },

                mai: {
                    status: 'खेलसभ केँ आरो नीक बनाओल जा रहल अछि',
                    heading: 'खेलसभ एखन बंद अछि',
                    message: 'बिहार बोर्ड, नवोदय आ सैनिक स्कूलक तैयारी लेल बनाओल गेल खेलसभ पर काज चलि रहल अछि। काज पूरा भेला पर अहाँ फेर एतय खेलि सकब।',
                    back: 'डैशबोर्ड पर घुरू'
                }
            };

            let language;

            try {
                language = localStorage.getItem('pjmc_language');
            } catch {
                return;
            }

            if (language !== 'en' && language !== 'mai') {
                return;
            }

            document.documentElement.lang = language;

            for (const [id, value] of Object.entries(translations[language])) {
                document.getElementById(id).textContent = value;
            }
        })();
    </script>
</body>
</html>