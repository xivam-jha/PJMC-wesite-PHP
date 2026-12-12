<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=UTF-8');

$lang = $_GET['lang'] ?? 'hi';

$translations = [
    'hi' => [
        'title' => 'कार्य प्रगति पर है',
        'message' => 'इस सुविधा को बेहतर बनाने का कार्य चल रहा है।',
        'soon' => 'शीघ्र उपलब्ध होगा',
        'thanks' => 'आपके धैर्य के लिए धन्यवाद।'
    ],
    'en' => [
        'title' => 'Work in Progress',
        'message' => 'We are working to improve this feature.',
        'soon' => 'Available Soon',
        'thanks' => 'Thank you for your patience.'
    ],
    'mai' => [
        'title' => 'काज चलि रहल अछि',
        'message' => 'एहि सुविधाकेँ आरो नीक बनेबाक काज चलि रहल अछि।',
        'soon' => 'शीघ्र उपलब्ध होयत',
        'thanks' => 'अहाँक धैर्य लेल धन्यवाद।'
    ]
];

if (!is_string($lang) || !isset($translations[$lang])) {
    $lang = 'hi';
}

$t = $translations[$lang];

function e(string $text): string {
    return htmlspecialchars(
        $text,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}
?>

<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1, viewport-fit=cover">

<meta name="color-scheme" content="light dark">

<title><?= e($t['title']) ?> | PJMC</title>

<style>

:root {
    color-scheme: light;

    --background: #e8edf5;
    --surface: #edf2f9;
    --text: #24334a;
    --secondary: #65758b;
    --accent: #3478f6;
    --highlight: #ffffff;
    --shadow: #c6cfdd;
    --border: rgba(255,255,255,.8);
}

@media (prefers-color-scheme: dark) {
    :root {
        color-scheme: dark;

        --background: #161e2b;
        --surface: #202a3a;
        --text: #edf3ff;
        --secondary: #a0afc5;
        --accent: #80aeff;
        --highlight: #2e3a4d;
        --shadow: #101620;
        --border: rgba(255,255,255,.07);
    }
}

* {
    box-sizing: border-box;
    -webkit-tap-highlight-color: transparent;
}

html, body {
    margin: 0;
    min-height: 100%;
}

body {
    min-height: 100vh;
    min-height: 100dvh;

    display: flex;
    align-items: center;
    justify-content: center;

    padding: 24px;

    background: var(--background);
    color: var(--text);

    font-family: system-ui, -apple-system,
                 "Noto Sans Devanagari",
                 sans-serif;
}

.glass-card {
    position: relative;
    isolation: isolate;

    width: 100%;
    max-width: 420px;

    padding: 38px 24px 28px;

    text-align: center;

    background: var(--surface);

    border: 1px solid var(--border);
    border-radius: 32px;

    box-shadow:
        12px 12px 30px var(--shadow),
        -10px -10px 28px var(--highlight);

    overflow: hidden;

    animation: appear .65s ease both;
}

.glass-card::before {
    content: "";

    position: absolute;
    z-index: -1;

    width: 220px;
    height: 220px;

    top: -130px;
    left: calc(50% - 110px);

    background: var(--accent);
    opacity: .14;

    border-radius: 50%;
    filter: blur(55px);
}

.brand {
    font-size: 12px;
    font-weight: 750;
    letter-spacing: 5px;

    color: var(--secondary);

    margin-bottom: 32px;
}

.icon-shell {
    width: 124px;
    height: 124px;

    margin: 0 auto 30px;

    border-radius: 50%;

    display: grid;
    place-items: center;

    background: var(--surface);

    box-shadow:
        inset 7px 7px 16px var(--shadow),
        inset -7px -7px 16px var(--highlight);
}

.icon-inner {
    width: 96px;
    height: 96px;

    display: grid;
    place-items: center;

    border-radius: 50%;

    background: linear-gradient(
        145deg,
        #75a7ff,
        #245be0
    );

    border: 1px solid rgba(255,255,255,.45);

    box-shadow:
        0 8px 24px rgba(52,120,246,.28),
        inset 0 2px 5px rgba(255,255,255,.4);
}

.gear {
    width: 54px;
    height: 54px;

    color: #ffffff;

    animation: rotate 16s linear infinite;

    filter: drop-shadow(
        0 3px 4px rgba(0,0,0,.15)
    );
}

h1 {
    margin: 0 0 14px;

    font-size: clamp(21px, 5.5vw, 28px);
    font-weight: 750;
    line-height: 1.45;
}

.description {
    margin: 0 auto;

    max-width: 290px;

    font-size: 14px;
    line-height: 1.9;

    color: var(--secondary);
}

.status {
    display: inline-flex;
    align-items: center;
    justify-content: center;

    gap: 10px;

    margin-top: 28px;
    padding: 13px 21px;

    border-radius: 18px;

    font-size: 13px;
    font-weight: 650;

    color: var(--accent);

    box-shadow:
        inset 4px 4px 9px var(--shadow),
        inset -4px -4px 9px var(--highlight);
}

.status-dot {
    width: 8px;
    height: 8px;

    background: var(--accent);
    border-radius: 50%;

    animation: pulse 2s infinite;
}

.separator {
    height: 1px;
    margin: 28px 12px 22px;

    background: var(--secondary);
    opacity: .15;
}

.footer {
    font-size: 12px;
    line-height: 1.8;

    color: var(--secondary);
}

@keyframes rotate {
    to {
        transform: rotate(360deg);
    }
}

@keyframes pulse {
    0%, 100% {
        box-shadow: 0 0 0 0 rgba(52,120,246,.35);
    }

    60% {
        box-shadow: 0 0 0 7px rgba(52,120,246,0);
    }
}

@keyframes appear {
    from {
        opacity: 0;
        transform: translateY(10px) scale(.97);
    }

    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation: none !important;
    }
}

</style>
</head>

<body>

<main class="glass-card">

    <div class="brand">PJMC</div>

    <div class="icon-shell" aria-hidden="true">

        <div class="icon-inner">

            <svg class="gear"
                 viewBox="0 0 24 24"
                 fill="none"
                 stroke="currentColor"
                 stroke-width="1.7"
                 stroke-linecap="round"
                 stroke-linejoin="round">

                <path d="M12 8a4 4 0 1 0 0 8
                         a4 4 0 0 0 0-8Z"/>

                <path d="M19.4 15
                         a1.65 1.65 0 0 0 .33 1.82
                         l.06.06
                         a2 2 0 0 1-2.83 2.83l-.06-.06
                         a1.65 1.65 0 0 0-1.82-.33
                         1.65 1.65 0 0 0-1 1.51V21
                         a2 2 0 0 1-4 0v-.09
                         A1.65 1.65 0 0 0 9 19.4
                         a1.65 1.65 0 0 0-1.82.33l-.06.06
                         a2 2 0 0 1-2.83-2.83l.06-.06
                         A1.65 1.65 0 0 0 4.68 15
                         a1.65 1.65 0 0 0-1.51-1H3
                         a2 2 0 0 1 0-4h.09
                         A1.65 1.65 0 0 0 4.6 9
                         a1.65 1.65 0 0 0-.33-1.82l-.06-.06
                         a2 2 0 0 1 2.83-2.83l.06.06
                         A1.65 1.65 0 0 0 9 4.68
                         a1.65 1.65 0 0 0 1-1.51V3
                         a2 2 0 0 1 4 0v.09
                         A1.65 1.65 0 0 0 15 4.6
                         a1.65 1.65 0 0 0 1.82-.33l.06-.06
                         a2 2 0 0 1 2.83 2.83l-.06.06
                         A1.65 1.65 0 0 0 19.4 9
                         a1.65 1.65 0 0 0 1.51 1H21
                         a2 2 0 0 1 0 4h-.09
                         A1.65 1.65 0 0 0 19.4 15Z"/>

            </svg>

        </div>

    </div>

    <h1><?= e($t['title']) ?></h1>

    <p class="description">
        <?= e($t['message']) ?>
    </p>

    <div class="status">
        <span class="status-dot" aria-hidden="true"></span>
        <?= e($t['soon']) ?>
    </div>

    <div class="separator"></div>

    <div class="footer">
        <?= e($t['thanks']) ?>
    </div>

</main>

</body>
</html>