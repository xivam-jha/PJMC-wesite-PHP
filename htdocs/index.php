<?php
/* =========================================================
   PAWAN JHA MATHEMATICS CLASSES
   Premium Responsive Homepage — Advanced Edition
   ========================================================= */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$year = date("Y");

/* =========================================================
   DATABASE CONNECTION
   ========================================================= */
require_once __DIR__ . "/config.php";

/* =========================================================
   CONTACT + SOCIAL SETTINGS
   ========================================================= */

$contactPhone = '9117921793';
$contactWhatsapp = '9117921793';
$contactEmail = 'info@pawanjhamaths.in';
$contactAddress = 'Sukhpur, Supaul, Bihar';
$contactTiming = 'Monday - Sunday • 06:00 AM - 08:00 PM';
$contactMapLink = 'https://share.google/zDvbQomdxGMLQTFko';

$socialFacebook = '';
$socialInstagram = '';
$socialYoutube = '';
$socialTelegram = '';
$appDownloadLink = '';

try {
    $stmt = $conn->query("
        SELECT setting_key, setting_value
        FROM website_settings
        WHERE setting_key IN (
            'contact_phone','contact_whatsapp','contact_email',
            'contact_address','contact_timing','contact_map_link',
            'social_whatsapp','social_facebook','social_instagram',
            'social_youtube','social_telegram','app_download_link'
        )
    ");

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $key = $row['setting_key'];
        $value = trim((string)($row['setting_value'] ?? ''));

        switch ($key) {
            case 'contact_phone':
                if ($value !== '') $contactPhone = $value;
                break;
            case 'contact_whatsapp':
            case 'social_whatsapp':
                if ($value !== '') $contactWhatsapp = $value;
                break;
            case 'contact_email':
                if ($value !== '') $contactEmail = $value;
                break;
            case 'contact_address':
                if ($value !== '') $contactAddress = $value;
                break;
            case 'contact_timing':
                if ($value !== '') $contactTiming = $value;
                break;
            case 'contact_map_link':
                if ($value !== '') $contactMapLink = $value;
                break;
            case 'social_facebook':
                $socialFacebook = $value;
                break;
            case 'social_instagram':
                $socialInstagram = $value;
                break;
            case 'social_youtube':
                $socialYoutube = $value;
                break;
            case 'social_telegram':
                $socialTelegram = $value;
                break;
            case 'app_download_link':
                $appDownloadLink = $value;
                break;
        }
    }
} catch (Throwable $e) {}

$phoneDigits = preg_replace('/\D+/', '', $contactPhone);
$whatsappDigits = preg_replace('/\D+/', '', $contactWhatsapp);

$phoneLink = $phoneDigits !== '' ? 'tel:+' . $phoneDigits : 'tel:+919117921793';
$whatsappLink = $whatsappDigits !== '' ? 'https://wa.me/' . $whatsappDigits : 'https://wa.me/919117921793';
$displayPhone = $phoneDigits !== '' ? '+' . $phoneDigits : '+91 9117921793';

/* =========================================================
   BASIC WEBSITE SETTINGS
   ========================================================= */

$homepageTitle = 'Pawan Jha Mathematics Classes';
$homepageSubtitle = 'Concept • Confidence • Success';
$homepageDescription = 'Class 6 to 10 Mathematics, Science & English के साथ NMMS एवं Navodaya की विशेष तैयारी।';
$noticeText = '📢 हमारे यहाँ मेधा छात्रवृत्ति परीक्षा एवं नवोदय विद्यालय प्रवेश परीक्षा की सर्वश्रेष्ठ तैयारी कराई जाती है। नए बैच में नामांकन प्रारम्भ।';

try {
    $stmt = $conn->query("
        SELECT setting_key, setting_value FROM website_settings
        WHERE setting_key IN ('homepage_title','homepage_subtitle','homepage_description','notice_text')
    ");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $value = trim((string)($row['setting_value'] ?? ''));
        if ($value === '') continue;
        switch ($row['setting_key']) {
            case 'homepage_title': $homepageTitle = $value; break;
            case 'homepage_subtitle': $homepageSubtitle = $value; break;
            case 'homepage_description': $homepageDescription = $value; break;
            case 'notice_text': $noticeText = $value; break;
        }
    }
} catch (Throwable $e) {}

/* =========================================================
   ADMISSION SETTINGS
   ========================================================= */

$admissionTitle = 'Admission Open';
$admissionText = 'Class 6–10 के लिए Mathematics, Science & English के साथ NMMS एवं Navodaya की विशेष तैयारी।';
$admissionButtonText = 'Proceed to Admission';
$admissionButtonLink = 'student/signup.php';

try {
    $stmt = $conn->query("
        SELECT setting_key, setting_value FROM website_settings
        WHERE setting_key IN ('admission_title','admission_text','admission_button_text','admission_button_link')
    ");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $value = trim((string)($row['setting_value'] ?? ''));
        if ($value === '') continue;
        switch ($row['setting_key']) {
            case 'admission_title': $admissionTitle = $value; break;
            case 'admission_text': $admissionText = $value; break;
            case 'admission_button_text': $admissionButtonText = $value; break;
            case 'admission_button_link': $admissionButtonLink = $value; break;
        }
    }
} catch (Throwable $e) {}

/* =========================================================
   HERO SLIDES
   ========================================================= */

$heroSlides = [];
try {
    $stmt = $conn->query("
        SELECT id, title, subtitle, description, image, button_text, button_link, sort_order
        FROM website_slides WHERE is_active = 1
        ORDER BY sort_order ASC, id ASC
    ");
    $heroSlides = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

/* =========================================================
   LIVE NOTICES
   ========================================================= */

$homepageNotices = [];
try {
    $stmt = $conn->query("
        SELECT id, notice_text, sort_order FROM website_notices
        WHERE is_active = 1 ORDER BY sort_order ASC, id DESC
    ");
    $homepageNotices = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

/* =========================================================
   LIVE COURSES
   ========================================================= */

$homepageCourses = [];
try {
    $stmt = $conn->query("
        SELECT id, course_tag, title, description, icon, button_text, button_link,
               sort_order, is_featured
        FROM website_courses WHERE is_active = 1
        ORDER BY sort_order ASC, id ASC
    ");
    $homepageCourses = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

/* =========================================================
   LIVE RESULTS
   ========================================================= */

$homepageResults = [];
try {
    $stmt = $conn->query("
        SELECT id, student_name, class_name, percentage, photo, result_text,
               sort_order, is_featured
        FROM website_results WHERE is_active = 1
        ORDER BY sort_order ASC, id ASC LIMIT 12
    ");
    $homepageResults = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

/* =========================================================
   LIVE WEBSITE GALLERY
   ========================================================= */

$homepageGallery = [];
try {
    $stmt = $conn->query("
        SELECT id, image_name, sort_order FROM website_gallery
        WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 12
    ");
    $homepageGallery = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $homepageGallery = [];
}

/* =========================================================
   LIVE STUDENT ART
   ========================================================= */

$homepageStudentArt = [];
try {
    $stmt = $conn->query("
        SELECT a.id, a.student_id, a.image_name, a.title, a.about_art,
               a.inspiration, a.dream, a.student_note, a.sort_order, a.is_active,
               s.student_name, s.class, s.section, s.photo
        FROM website_student_art a
        INNER JOIN students s ON s.id = a.student_id
        WHERE a.is_active = 1
        ORDER BY a.sort_order ASC, a.id DESC LIMIT 20
    ");
    $homepageStudentArt = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $homepageStudentArt = [];
}

/* =========================================================
   APPROVED REVIEWS
   ========================================================= */

$reviews = [];
try {
    $stmt = $conn->prepare("
        SELECT id, name, class_name, review_text, rating, photo
        FROM reviews WHERE status = 'approved'
        ORDER BY created_at DESC, id DESC
    ");
    $stmt->execute();
    $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

?>
<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#4f46e5">
<meta name="description" content="<?php echo htmlspecialchars($homepageDescription, ENT_QUOTES, 'UTF-8'); ?>">
<meta name="keywords" content="Pawan Jha Mathematics Classes, Mathematics Coaching, Class 6, Class 7, Class 8, Class 9, Class 10, NMMS, Navodaya, Sukhpur, Supaul">

<title><?php echo htmlspecialchars($homepageTitle, ENT_QUOTES, 'UTF-8'); ?> | Sukhpur, Supaul</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800;900&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Fraunces:opsz,wght@9..144,600;9..144,700;9..144,800;9..144,900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<link rel="stylesheet" href="assets/css/style.css">

<style>
/* =========================================================
   PJMC PREMIUM DESIGN SYSTEM — v2.0
   Advanced, modern, glass + gradient aesthetic
   ========================================================= */

/* -------- Design Tokens -------- */
:root{
    --pjmc-indigo-50:#eef2ff;
    --pjmc-indigo-100:#e0e7ff;
    --pjmc-indigo-200:#c7d2fe;
    --pjmc-indigo-300:#a5b4fc;
    --pjmc-indigo-400:#818cf8;
    --pjmc-indigo-500:#6366f1;
    --pjmc-indigo-600:#4f46e5;
    --pjmc-indigo-700:#4338ca;
    --pjmc-indigo-800:#3730a3;
    --pjmc-indigo-900:#312e81;

    --pjmc-violet-500:#8b5cf6;
    --pjmc-violet-600:#7c3aed;
    --pjmc-violet-700:#6d28d9;

    --pjmc-amber-400:#fbbf24;
    --pjmc-amber-500:#f59e0b;
    --pjmc-amber-600:#d97706;

    --pjmc-rose-500:#f43f5e;
    --pjmc-pink-500:#ec4899;
    --pjmc-pink-600:#db2777;

    --pjmc-emerald-500:#10b981;
    --pjmc-emerald-600:#059669;
    --pjmc-emerald-700:#047857;

    --pjmc-cyan-500:#06b6d4;
    --pjmc-cyan-600:#0891b2;

    --pjmc-slate-50:#f8fafc;
    --pjmc-slate-100:#f1f5f9;
    --pjmc-slate-200:#e2e8f0;
    --pjmc-slate-300:#cbd5e1;
    --pjmc-slate-400:#94a3b8;
    --pjmc-slate-500:#64748b;
    --pjmc-slate-600:#475569;
    --pjmc-slate-700:#334155;
    --pjmc-slate-800:#1e293b;
    --pjmc-slate-900:#0f172a;
    --pjmc-slate-950:#020617;

    --pjmc-bg:#fbfaf9;
    --pjmc-bg-alt:#f6f4ff;
    --pjmc-surface:#ffffff;
    --pjmc-surface-2:#fafbfc;

    --pjmc-ink:#0a0f1e;
    --pjmc-ink-soft:#334155;
    --pjmc-ink-muted:#64748b;
    --pjmc-ink-light:#94a3b8;

    --pjmc-line:rgba(15,23,42,.06);
    --pjmc-line-2:rgba(15,23,42,.10);
    --pjmc-line-3:rgba(15,23,42,.14);

    --pjmc-radius-xs:10px;
    --pjmc-radius-sm:14px;
    --pjmc-radius-md:20px;
    --pjmc-radius-lg:26px;
    --pjmc-radius-xl:34px;
    --pjmc-radius-2xl:44px;
    --pjmc-radius-pill:999px;

    --pjmc-shadow-xs:0 1px 2px rgba(15,23,42,.05);
    --pjmc-shadow-sm:0 2px 6px rgba(15,23,42,.05), 0 1px 2px rgba(15,23,42,.06);
    --pjmc-shadow-md:0 10px 24px -8px rgba(15,23,42,.10), 0 4px 10px -2px rgba(15,23,42,.05);
    --pjmc-shadow-lg:0 24px 50px -12px rgba(15,23,42,.14), 0 8px 20px -6px rgba(15,23,42,.08);
    --pjmc-shadow-xl:0 40px 90px -20px rgba(15,23,42,.20), 0 12px 28px -10px rgba(15,23,42,.10);
    --pjmc-shadow-glow-indigo:0 24px 60px -20px rgba(79,70,229,.45);
    --pjmc-shadow-glow-amber:0 24px 60px -20px rgba(245,158,11,.45);
    --pjmc-shadow-glow-emerald:0 24px 60px -20px rgba(16,185,129,.40);

    --pjmc-grad-indigo:linear-gradient(135deg,#4f46e5 0%,#7c3aed 55%,#c026d3 100%);
    --pjmc-grad-warm:linear-gradient(135deg,#f59e0b 0%,#ef4444 60%,#ec4899 100%);
    --pjmc-grad-emerald:linear-gradient(135deg,#10b981 0%,#0891b2 100%);
    --pjmc-grad-royal:linear-gradient(135deg,#0f172a 0%,#1e1b4b 45%,#4c1d95 100%);
    --pjmc-grad-mesh-1:
        radial-gradient(at 15% 10%, rgba(99,102,241,.16) 0px, transparent 45%),
        radial-gradient(at 85% 5%, rgba(236,72,153,.12) 0px, transparent 45%),
        radial-gradient(at 90% 90%, rgba(245,158,11,.14) 0px, transparent 45%),
        radial-gradient(at 10% 95%, rgba(6,182,212,.14) 0px, transparent 45%);
    --pjmc-grad-mesh-2:
        radial-gradient(at 80% 0%, rgba(139,92,246,.15) 0px, transparent 50%),
        radial-gradient(at 0% 100%, rgba(79,70,229,.14) 0px, transparent 50%);

    --pjmc-ease:cubic-bezier(.22,.61,.36,1);
    --pjmc-ease-spring:cubic-bezier(.34,1.56,.64,1);
    --pjmc-font-display:'Fraunces', 'Poppins', serif;
}

/* -------- Reset & Base -------- */
*,*::before,*::after{box-sizing:border-box}

html{
    -webkit-text-size-adjust:100%;
    scroll-behavior:smooth;
    scroll-padding-top:88px;
}

body{
    margin:0;
    font-family:'Plus Jakarta Sans','Poppins',system-ui,-apple-system,"Segoe UI",sans-serif;
    font-size:15px;
    line-height:1.65;
    color:var(--pjmc-ink);
    background:var(--pjmc-bg);
    overflow-x:hidden;
    -webkit-font-smoothing:antialiased;
    -moz-osx-font-smoothing:grayscale;
    font-feature-settings:"ss01","cv11";
}

img{max-width:100%;height:auto;display:block}
a{color:inherit;text-decoration:none;transition:color .2s var(--pjmc-ease)}
button{font-family:inherit}

h1,h2,h3,h4,h5{
    font-family:'Plus Jakarta Sans','Poppins',sans-serif;
    color:var(--pjmc-ink);
    letter-spacing:-.02em;
    line-height:1.18;
    font-weight:800;
    margin:0 0 .5em;
}

.container{
    width:min(1240px,92%);
    margin:0 auto;
    position:relative;
}

/* Section rhythm */
section{padding:80px 0;position:relative}
.section-title{text-align:center;margin-bottom:48px}
.section-title h2{
    font-size:clamp(28px,4vw,44px);
    font-weight:900;
    margin:14px 0 12px;
    letter-spacing:-.03em;
}
.section-title p{
    max-width:680px;
    margin:0 auto;
    color:var(--pjmc-ink-muted);
    font-size:15px;
    line-height:1.7;
}
.section-kicker{
    display:inline-flex;
    align-items:center;
    gap:8px;
    padding:8px 16px;
    border-radius:var(--pjmc-radius-pill);
    background:var(--pjmc-indigo-50);
    color:var(--pjmc-indigo-700);
    font-size:11px;
    font-weight:800;
    letter-spacing:.14em;
    text-transform:uppercase;
    border:1px solid rgba(79,70,229,.10);
}
.section-kicker.light{
    background:rgba(255,255,255,.14);
    color:#fff;
    border-color:rgba(255,255,255,.20);
}

/* =========================================================
   TOP BAR
   ========================================================= */
.top-bar{
    background:linear-gradient(90deg,#0a0f1e 0%,#1e1b4b 50%,#4c1d95 100%);
    color:#e0e7ff;
    font-size:12.5px;
    padding:9px 0;
    position:relative;
    z-index:20;
    border-bottom:1px solid rgba(255,255,255,.04);
}
.top-bar .container{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:20px;
    flex-wrap:wrap;
}
.top-left,.top-right{display:flex;align-items:center;gap:22px;flex-wrap:wrap}
.top-bar a,.top-bar span{
    display:inline-flex;
    align-items:center;
    gap:8px;
    color:#cbd5e1;
    font-weight:600;
    transition:color .2s var(--pjmc-ease);
}
.top-bar a:hover{color:#fff}
.top-bar i{color:var(--pjmc-amber-400);font-size:12px}

/* =========================================================
   HEADER
   ========================================================= */
.header{
    position:sticky;
    top:0;
    z-index:100;
    background:rgba(255,255,255,.78);
    backdrop-filter:saturate(180%) blur(18px);
    -webkit-backdrop-filter:saturate(180%) blur(18px);
    border-bottom:1px solid var(--pjmc-line);
    transition:box-shadow .3s var(--pjmc-ease), background .3s var(--pjmc-ease);
}
.header:hover{box-shadow:0 8px 30px -12px rgba(15,23,42,.08)}

.header .container{
    display:flex;
    align-items:center;
    gap:18px;
    min-height:76px;
    padding-top:8px;
    padding-bottom:8px;
}

/* Logo */
.logo{
    display:flex;
    align-items:center;
    gap:12px;
    flex-shrink:0;
    min-width:0;
}
.logo img{
    width:52px;height:52px;
    border-radius:var(--pjmc-radius-sm);
    object-fit:cover;
    background:#fff;
    box-shadow:0 6px 18px -6px rgba(79,70,229,.28);
    border:1.5px solid #fff;
}
.logo h2{
    font-size:16px;
    font-weight:800;
    margin:0;
    color:var(--pjmc-ink);
    line-height:1.15;
    letter-spacing:-.02em;
}
.logo p{
    margin:3px 0 0;
    font-size:11px;
    font-weight:600;
    color:var(--pjmc-indigo-600);
    letter-spacing:.04em;
    text-transform:uppercase;
}

/* Nav */
.navbar{margin-left:auto}
.navbar ul{
    list-style:none;
    margin:0;padding:0;
    display:flex;
    align-items:center;
    gap:4px;
}
.navbar ul a{
    display:inline-flex;
    align-items:center;
    padding:10px 16px;
    border-radius:var(--pjmc-radius-pill);
    font-size:13.5px;
    font-weight:700;
    color:var(--pjmc-slate-700);
    transition:all .22s var(--pjmc-ease);
    position:relative;
}
.navbar ul a:hover{
    color:var(--pjmc-indigo-700);
    background:var(--pjmc-indigo-50);
}

/* Header Auth */
.pj-header-auth{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:9px;
    min-height:44px;
    padding:0 18px;
    border-radius:var(--pjmc-radius-sm);
    border:1px solid transparent;
    color:#fff;
    background:var(--pjmc-grad-indigo);
    box-shadow:0 10px 24px -8px rgba(79,70,229,.55), inset 0 1px 0 rgba(255,255,255,.18);
    font-weight:800;
    font-size:13px;
    cursor:pointer;
    transition:transform .25s var(--pjmc-ease), box-shadow .25s var(--pjmc-ease), filter .25s var(--pjmc-ease);
    white-space:nowrap;
    position:relative;
    overflow:hidden;
}
.pj-header-auth::before{
    content:"";position:absolute;inset:0;
    background:linear-gradient(120deg,transparent 30%,rgba(255,255,255,.35) 50%,transparent 70%);
    transform:translateX(-120%);
    transition:transform .6s var(--pjmc-ease);
}
.pj-header-auth:hover::before{transform:translateX(120%)}
.pj-header-auth:hover{
    transform:translateY(-2px);
    box-shadow:0 16px 34px -10px rgba(79,70,229,.65), inset 0 1px 0 rgba(255,255,255,.22);
}

/* Header language */
.pj-header-language{position:static !important}
.pj-language-trigger{
    display:inline-flex;
    align-items:center;
    gap:7px;
    min-height:44px;
    padding:0 14px;
    border:1px solid var(--pjmc-line-2);
    border-radius:var(--pjmc-radius-sm);
    color:var(--pjmc-slate-700);
    background:#fff;
    box-shadow:var(--pjmc-shadow-xs);
    font-weight:700;
    font-size:12.5px;
    cursor:pointer;
    transition:all .22s var(--pjmc-ease);
}
.pj-language-trigger:hover{
    color:var(--pjmc-indigo-700);
    border-color:var(--pjmc-indigo-200);
    background:var(--pjmc-indigo-50);
}

/* Menu button */
.menu-btn{
    display:none;
    width:44px;height:44px;
    align-items:center;
    justify-content:center;
    background:#fff;
    border:1px solid var(--pjmc-line-2);
    border-radius:var(--pjmc-radius-sm);
    color:var(--pjmc-slate-800);
    font-size:17px;
    cursor:pointer;
    box-shadow:var(--pjmc-shadow-xs);
    transition:all .22s var(--pjmc-ease);
}
.menu-btn:hover{
    background:var(--pjmc-slate-900);
    color:#fff;
    border-color:var(--pjmc-slate-900);
}

/* =========================================================
   ADMISSION STRIP
   ========================================================= */
.admission-strip{
    padding:16px 0;
    background:
        linear-gradient(90deg, rgba(245,158,11,.08), rgba(236,72,153,.06)),
        var(--pjmc-surface);
    border-bottom:1px solid var(--pjmc-line);
    text-align:center;
}
.admission-btn{
    display:inline-flex;
    align-items:center;
    gap:10px;
    padding:12px 26px;
    border:0;
    border-radius:var(--pjmc-radius-pill);
    color:#fff;
    background:var(--pjmc-grad-warm);
    font-weight:800;
    font-size:13px;
    letter-spacing:.06em;
    cursor:pointer;
    box-shadow:0 12px 28px -10px rgba(239,68,68,.55), inset 0 1px 0 rgba(255,255,255,.22);
    transition:transform .25s var(--pjmc-ease), box-shadow .25s var(--pjmc-ease);
    animation:pjmcPulse 2.6s ease-in-out infinite;
}
.admission-btn i{font-size:14px;animation:pjmcFlame 1.2s ease-in-out infinite alternate}
@keyframes pjmcPulse{
    0%,100%{box-shadow:0 12px 28px -10px rgba(239,68,68,.55), 0 0 0 0 rgba(245,158,11,.35), inset 0 1px 0 rgba(255,255,255,.22)}
    50%{box-shadow:0 12px 28px -10px rgba(239,68,68,.55), 0 0 0 12px rgba(245,158,11,0), inset 0 1px 0 rgba(255,255,255,.22)}
}
@keyframes pjmcFlame{from{transform:scale(1)}to{transform:scale(1.18) rotate(-6deg)}}
.admission-btn:hover{
    transform:translateY(-2px);
    box-shadow:0 18px 38px -12px rgba(239,68,68,.65), inset 0 1px 0 rgba(255,255,255,.22);
}

/* =========================================================
   NOTICE BAR
   ========================================================= */
.notice-bar{
    background:linear-gradient(90deg,#fef3c7,#fce7f3 50%,#ede9fe);
    border-bottom:1px solid rgba(245,158,11,.16);
    padding:11px 0;
    overflow:hidden;
    position:relative;
}
.notice-bar::before{
    content:"";
    position:absolute;inset:0;
    background:linear-gradient(90deg,rgba(255,255,255,0) 0%,rgba(255,255,255,.35) 50%,rgba(255,255,255,0) 100%);
    animation:pjmcShimmer 6s linear infinite;
    pointer-events:none;
}
@keyframes pjmcShimmer{from{transform:translateX(-100%)}to{transform:translateX(100%)}}
.notice-bar marquee{
    font-size:13.5px;
    font-weight:700;
    color:#78350f;
}
.homepage-notice-item{display:inline}
.homepage-notice-separator{opacity:.55}

/* =========================================================
   HERO SLIDER — fixed + premium
   ========================================================= */
.pj-clean-hero{
    position:relative;
    width:100%;
    overflow:hidden;
    background:#0a0f1e;
    min-height:0 !important;
    height:auto !important;
}
.pj-clean-hero > .hero-content,
.pj-clean-hero > .hero-overlay,
.pj-clean-hero .hero-content,
.pj-clean-hero .hero-overlay{display:none !important}

.pj-clean-hero .hero-slider{
    position:relative !important;
    width:100% !important;
    height:min(40vw, 640px) !important;
    min-height:380px;
    max-height:640px;
    overflow:hidden !important;
    isolation:isolate;
    background:#0a0f1e;
}
/* NOTE: no !important on transform — JS controls it */
.pj-clean-hero .hero-slider .slide{
    position:absolute !important;
    inset:0 !important;
    width:100% !important;
    height:100% !important;
    background-repeat:no-repeat !important;
    background-size:cover !important;
    background-position:center center !important;
    transform:translate3d(100%,0,0);
    opacity:1;
    visibility:visible;
    transition:none;
    z-index:1;
    will-change:transform;
    backface-visibility:hidden;
    -webkit-backface-visibility:hidden;
}
.pj-clean-hero .hero-slider .slide.active{
    transform:translate3d(0,0,0);
    z-index:2;
}
.pj-clean-hero .hero-slider .slide.pj-old,
.pj-clean-hero .hero-slider .slide.pj-new{
    transition:transform .55s cubic-bezier(.65,0,.35,1);
}
.pj-clean-hero .hero-slider.pj-anim-next .slide.pj-old{
    transform:translate3d(-100%,0,0);z-index:3;
}
.pj-clean-hero .hero-slider.pj-anim-next .slide.pj-new{
    transform:translate3d(0,0,0);z-index:4;
}
.pj-clean-hero .hero-slider.pj-anim-prev .slide.pj-old{
    transform:translate3d(100%,0,0);z-index:3;
}
.pj-clean-hero .hero-slider.pj-anim-prev .slide.pj-new{
    transform:translate3d(0,0,0);z-index:4;
}

/* Hero nav arrows */
.pj-hero-nav{
    position:absolute !important;
    top:50% !important;
    transform:translateY(-50%) !important;
    z-index:20 !important;
    width:52px !important;
    height:52px !important;
    padding:0 !important;
    display:grid !important;
    place-items:center !important;
    border:1px solid rgba(255,255,255,.24) !important;
    border-radius:50% !important;
    color:#fff !important;
    background:rgba(10,15,30,.42) !important;
    backdrop-filter:blur(10px) !important;
    -webkit-backdrop-filter:blur(10px) !important;
    box-shadow:0 12px 32px rgba(0,0,0,.28), inset 0 1px 0 rgba(255,255,255,.14) !important;
    cursor:pointer !important;
    font-size:15px !important;
    transition:all .25s var(--pjmc-ease) !important;
}
.pj-hero-prev{left:22px !important}
.pj-hero-next{right:22px !important}
.pj-hero-nav:hover{
    background:linear-gradient(135deg,#4f46e5,#7c3aed) !important;
    border-color:transparent !important;
    transform:translateY(-50%) scale(1.08) !important;
    box-shadow:0 16px 40px -10px rgba(79,70,229,.65) !important;
}
.pj-hero-nav:active{transform:translateY(-50%) scale(.94) !important}
.pj-hero-nav:focus-visible{outline:3px solid rgba(255,255,255,.82) !important;outline-offset:3px}

/* Hero dots */
.pj-clean-hero .pj-hero-dots{
    position:absolute;
    left:50%;
    bottom:20px;
    transform:translateX(-50%);
    z-index:10;
    display:flex;
    align-items:center;
    gap:9px;
    padding:9px 15px;
    border:1px solid rgba(255,255,255,.22);
    border-radius:var(--pjmc-radius-pill);
    background:rgba(10,15,30,.42);
    backdrop-filter:blur(14px);
    -webkit-backdrop-filter:blur(14px);
    box-shadow:0 8px 24px rgba(0,0,0,.24);
}
.pj-hero-dot{
    width:8px;height:8px;
    padding:0;border:0;
    border-radius:50%;
    background:rgba(255,255,255,.55);
    cursor:pointer;
    transition:all .28s var(--pjmc-ease);
}
.pj-hero-dot.active{
    width:28px;
    border-radius:var(--pjmc-radius-pill);
    background:linear-gradient(90deg,#fff,#e0e7ff);
    box-shadow:0 0 12px rgba(255,255,255,.7);
}

/* =========================================================
   PREMIUM STUDENT APP DOWNLOAD
   ========================================================= */
.pj-app-download{
    padding:80px 0;
    background:var(--pjmc-grad-mesh-2), var(--pjmc-bg-alt);
    position:relative;
    overflow:hidden;
}
.pj-app-card{
    position:relative;
    overflow:hidden;
    display:grid;
    grid-template-columns:minmax(0,1.25fr) minmax(260px,.75fr);
    gap:32px;
    align-items:center;
    padding:46px;
    border-radius:var(--pjmc-radius-2xl);
    background:var(--pjmc-grad-royal);
    box-shadow:var(--pjmc-shadow-xl), 0 0 0 1px rgba(255,255,255,.06) inset;
    color:#fff;
}
.pj-app-card::before{
    content:"";position:absolute;
    width:400px;height:400px;
    right:-160px;top:-180px;
    border-radius:50%;
    background:radial-gradient(circle, rgba(124,58,237,.55), transparent 65%);
    filter:blur(2px);
    pointer-events:none;
}
.pj-app-card::after{
    content:"";position:absolute;
    width:340px;height:340px;
    left:-140px;bottom:-170px;
    border-radius:50%;
    background:radial-gradient(circle, rgba(6,182,212,.42), transparent 65%);
    pointer-events:none;
}
.pj-app-copy{position:relative;z-index:2}
.pj-app-badge{
    display:inline-flex;
    align-items:center;
    gap:8px;
    padding:8px 14px;
    border-radius:var(--pjmc-radius-pill);
    color:#fde68a;
    background:rgba(255,255,255,.10);
    border:1px solid rgba(255,255,255,.18);
    font-size:10.5px;
    font-weight:800;
    letter-spacing:.14em;
    backdrop-filter:blur(10px);
}
.pj-app-copy h2{
    margin:16px 0 12px;
    font-size:clamp(26px,3.6vw,44px);
    line-height:1.06;
    font-weight:900;
    color:#fff;
    letter-spacing:-.03em;
}
.pj-app-copy p{
    margin:0;
    max-width:600px;
    color:#cbd5e1;
    font-size:14px;
    line-height:1.75;
}
.pj-app-points{
    display:flex;flex-wrap:wrap;gap:10px;
    margin-top:20px;
}
.pj-app-point{
    display:inline-flex;
    align-items:center;
    gap:8px;
    padding:9px 13px;
    border-radius:var(--pjmc-radius-pill);
    background:rgba(255,255,255,.08);
    border:1px solid rgba(255,255,255,.14);
    color:#e0e7ff;
    font-size:11px;
    font-weight:700;
    backdrop-filter:blur(8px);
    transition:all .25s var(--pjmc-ease);
}
.pj-app-point:hover{
    background:rgba(255,255,255,.14);
    transform:translateY(-2px);
}
.pj-app-point i{color:#fbbf24;font-size:12px}

.pj-app-download-btn{
    position:relative;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:10px;
    min-height:52px;
    margin-top:22px;
    padding:14px 26px;
    border-radius:var(--pjmc-radius-md);
    color:#0a0f1e;
    background:#fff;
    font-weight:800;
    font-size:13px;
    letter-spacing:.04em;
    box-shadow:0 20px 42px -14px rgba(0,0,0,.35), inset 0 1px 0 #fff;
    transition:all .28s var(--pjmc-ease);
    border:0;
}
.pj-app-download-btn:hover{
    color:#4f46e5;
    transform:translateY(-3px);
    box-shadow:0 26px 52px -14px rgba(0,0,0,.42), inset 0 1px 0 #fff;
}
.pj-app-download-btn i{font-size:15px}

.pj-app-visual{
    position:relative;z-index:2;
    display:flex;justify-content:center;align-items:center;
    min-height:260px;
}
.pj-app-phone{
    position:relative;
    width:172px;height:290px;
    padding:11px;
    border-radius:32px;
    background:linear-gradient(145deg,#0a0f1e,#1e1b4b);
    border:2px solid rgba(255,255,255,.14);
    box-shadow:
        0 40px 80px -20px rgba(0,0,0,.55),
        0 0 60px rgba(124,58,237,.32),
        inset 0 1px 0 rgba(255,255,255,.14);
    transform:rotate(5deg);
    animation:pjmcFloat 4.5s ease-in-out infinite alternate;
}
@keyframes pjmcFloat{
    from{transform:rotate(5deg) translateY(0)}
    to{transform:rotate(5deg) translateY(-14px)}
}
.pj-app-screen{
    width:100%;height:100%;
    display:flex;flex-direction:column;
    align-items:center;justify-content:center;
    gap:12px;
    border-radius:22px;
    background:radial-gradient(circle at 50% 12%, rgba(255,255,255,.16), transparent 42%),
               linear-gradient(180deg,#1e1b4b,#4f46e5);
    color:#fff;
}
.pj-app-logo{
    width:68px;height:68px;
    display:grid;place-items:center;
    border-radius:22px;
    background:linear-gradient(145deg,rgba(255,255,255,.22),rgba(255,255,255,.08));
    border:1px solid rgba(255,255,255,.24);
    font-size:30px;
    box-shadow:0 12px 28px rgba(0,0,0,.28), inset 0 1px 0 rgba(255,255,255,.3);
}
.pj-app-screen strong{font-size:14px;font-weight:800}
.pj-app-screen small{color:#c7d2fe;font-size:10px;font-weight:600}

/* =========================================================
   COURSES — premium card
   ========================================================= */
#courses{padding-top:34px !important;padding-bottom:34px !important;background:var(--pjmc-bg)}
#courses .section-title{margin-bottom:18px !important}

.pj-course-master{
    position:relative;
    width:100%;
    max-width:1040px;
    min-height:158px;
    margin:0 auto;
    padding:4px;
    display:grid;
    grid-template-columns:88px 1fr auto;
    align-items:center;
    gap:26px;
    text-align:left;
    border:0;
    border-radius:var(--pjmc-radius-2xl);
    overflow:hidden;
    cursor:pointer;
    color:#fff;
    background:linear-gradient(120deg,#4f46e5,#7c3aed,#c026d3,#4f46e5);
    background-size:320% 320%;
    animation:pjmcGradientFlow 6s ease infinite;
    box-shadow:var(--pjmc-shadow-glow-indigo), 0 0 0 1px rgba(255,255,255,.06) inset;
    font-family:inherit;
    transition:transform .35s var(--pjmc-ease), box-shadow .35s var(--pjmc-ease);
}
@keyframes pjmcGradientFlow{0%,100%{background-position:0% 50%}50%{background-position:100% 50%}}
.pj-course-master:hover{
    transform:translateY(-6px);
    box-shadow:0 34px 80px -20px rgba(79,70,229,.55), 0 0 0 1px rgba(255,255,255,.08) inset;
}
.pj-course-master:focus-visible{outline:3px solid #a5b4fc;outline-offset:4px}
.pj-course-master::before{
    content:"";position:absolute;inset:4px;
    border-radius:calc(var(--pjmc-radius-2xl) - 4px);
    background:linear-gradient(135deg,#1e1b4b 0%,#4f46e5 48%,#7c3aed 100%);
    z-index:0;
}
.pj-course-shine{
    position:absolute;z-index:3;
    top:-100%;left:-120%;
    width:55%;height:300%;
    transform:rotate(25deg);
    background:linear-gradient(90deg,transparent,rgba(255,255,255,.05),rgba(255,255,255,.55),rgba(255,255,255,.05),transparent);
    pointer-events:none;
    animation:pjmcShine 3.6s linear infinite;
}
@keyframes pjmcShine{0%{left:-120%}100%{left:170%}}

.pj-course-master-icon{
    position:relative;z-index:4;
    width:88px;height:88px;
    display:grid;place-items:center;
    border-radius:26px;
    font-size:36px;
    color:#fff;
    background:linear-gradient(145deg,rgba(255,255,255,.22),rgba(255,255,255,.06));
    border:1px solid rgba(255,255,255,.20);
    box-shadow:0 14px 32px rgba(0,0,0,.22), inset 0 1px 0 rgba(255,255,255,.30);
}
.pj-course-master-copy{position:relative;z-index:4;min-width:0}
.pj-course-master-badge{
    display:inline-flex;align-items:center;gap:7px;
    padding:7px 13px;margin-bottom:10px;
    border-radius:var(--pjmc-radius-pill);
    background:rgba(255,255,255,.10);
    border:1px solid rgba(255,255,255,.18);
    font-size:10px;font-weight:800;letter-spacing:.14em;
    color:#fde68a;
}
.pj-course-master-badge i{color:#fbbf24}
.pj-course-master-copy strong{
    display:block;
    font-size:clamp(24px,2.6vw,32px);
    line-height:1.12;
    font-weight:900;
    color:#fff;
    letter-spacing:-.025em;
}
.pj-course-master-copy small{
    display:block;
    margin-top:8px;
    color:#c7d2fe;
    font-size:12.5px;
    font-weight:600;
}
.pj-course-master-action{
    position:relative;z-index:4;
    display:inline-flex;align-items:center;gap:10px;
    white-space:nowrap;
    min-width:190px;
    min-height:54px;
    padding:14px 22px;
    border-radius:var(--pjmc-radius-md);
    color:#1e1b4b;
    background:#fff;
    font-size:13px;
    font-weight:800;
    box-shadow:0 14px 30px rgba(0,0,0,.24), inset 0 1px 0 #fff;
    transition:all .3s var(--pjmc-ease);
}
.pj-course-master:hover .pj-course-master-action{
    transform:translateX(6px);
    color:#4f46e5;
}

/* Courses modal */
.pj-courses-modal{
    position:fixed;inset:0;z-index:99999;
    display:flex;align-items:center;justify-content:center;
    padding:20px;
    opacity:0;visibility:hidden;pointer-events:none;
    transition:opacity .3s var(--pjmc-ease), visibility .3s var(--pjmc-ease);
}
.pj-courses-modal.pj-open{opacity:1;visibility:visible;pointer-events:auto}
.pj-courses-backdrop{
    position:absolute;inset:0;
    background:rgba(10,15,30,.72);
    backdrop-filter:blur(14px);
    -webkit-backdrop-filter:blur(14px);
}
.pj-courses-dialog{
    position:relative;z-index:2;
    width:min(100%,1060px);
    max-height:90vh;
    overflow:auto;
    padding:34px;
    border-radius:var(--pjmc-radius-xl);
    background:#fff;
    box-shadow:var(--pjmc-shadow-xl);
    transform:translateY(24px) scale(.97);
    transition:transform .35s var(--pjmc-ease-spring);
}
.pj-courses-modal.pj-open .pj-courses-dialog{transform:none}
.pj-courses-dialog::-webkit-scrollbar{width:6px}
.pj-courses-dialog::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:99px}
.pj-courses-close{
    position:absolute;top:20px;right:20px;
    width:44px;height:44px;
    border:1px solid var(--pjmc-line-2);
    border-radius:var(--pjmc-radius-sm);
    background:#fff;
    color:var(--pjmc-slate-700);
    cursor:pointer;font-size:16px;z-index:5;
    transition:all .22s var(--pjmc-ease);
}
.pj-courses-close:hover{
    background:var(--pjmc-rose-500);color:#fff;border-color:var(--pjmc-rose-500);transform:rotate(90deg)
}
.pj-courses-head{
    display:flex;align-items:center;gap:16px;
    padding-right:60px;margin-bottom:26px;
}
.pj-courses-head-icon{
    width:64px;height:64px;
    flex:0 0 64px;
    display:grid;place-items:center;
    border-radius:20px;
    color:#fff;
    background:var(--pjmc-grad-indigo);
    font-size:26px;
    box-shadow:var(--pjmc-shadow-glow-indigo);
}
.pj-courses-head span{font-size:10px;font-weight:800;letter-spacing:.16em;color:var(--pjmc-indigo-600)}
.pj-courses-head h3{margin:4px 0;font-size:clamp(22px,2.6vw,30px);font-weight:900;color:var(--pjmc-ink);letter-spacing:-.025em}
.pj-courses-head p{margin:0;color:var(--pjmc-ink-muted);font-size:13px}

.pj-course-list{
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:16px;
}
.pj-course-item{
    position:relative;
    overflow:hidden;
    padding:22px;
    border:1px solid var(--pjmc-line-2);
    border-radius:var(--pjmc-radius-md);
    background:#fff;
    box-shadow:var(--pjmc-shadow-sm);
    transition:all .28s var(--pjmc-ease);
}
.pj-course-item:hover{
    transform:translateY(-5px);
    border-color:var(--pjmc-indigo-200);
    box-shadow:var(--pjmc-shadow-lg);
}
.pj-course-item-top{display:flex;align-items:center;gap:12px;margin-bottom:14px}
.pj-course-item-icon{
    width:52px;height:52px;
    display:grid;place-items:center;
    border-radius:15px;
    background:var(--pjmc-indigo-50);
    color:var(--pjmc-indigo-600);
    font-size:21px;
}
.pj-course-tag{
    padding:5px 11px;
    border-radius:var(--pjmc-radius-pill);
    background:var(--pjmc-indigo-50);
    color:var(--pjmc-indigo-700);
    font-size:9.5px;
    font-weight:800;
    letter-spacing:.08em;
}
.pj-course-item h4{
    margin:0 0 8px;
    font-size:16px;
    font-weight:800;
    color:var(--pjmc-ink);
    line-height:1.35;
    letter-spacing:-.01em;
}
.pj-course-item p{
    margin:0 0 16px;
    color:var(--pjmc-ink-muted);
    font-size:12.5px;
    line-height:1.7;
    white-space:normal;overflow:visible;
}
.pj-course-btn{
    display:flex;align-items:center;justify-content:space-between;
    min-height:44px;
    padding:10px 14px;
    border:1px solid var(--pjmc-line-2);
    border-radius:var(--pjmc-radius-xs);
    color:var(--pjmc-indigo-700);
    background:var(--pjmc-slate-50);
    font-size:11.5px;
    font-weight:800;
    transition:all .25s var(--pjmc-ease);
}
.pj-course-btn:hover{
    color:#fff;
    background:var(--pjmc-grad-indigo);
    border-color:transparent;
    box-shadow:var(--pjmc-shadow-glow-indigo);
}
.pj-course-featured{
    border:2px solid var(--pjmc-amber-500);
    background:linear-gradient(145deg,#fff,#fffbeb);
    box-shadow:0 0 0 4px rgba(245,158,11,.08), var(--pjmc-shadow-lg);
    animation:pjmcFeaturedPulse 2.4s ease-in-out infinite;
}
@keyframes pjmcFeaturedPulse{
    0%,100%{box-shadow:0 0 0 4px rgba(245,158,11,.08), 0 20px 44px -12px rgba(245,158,11,.22)}
    50%{box-shadow:0 0 0 8px rgba(245,158,11,.12), 0 24px 52px -12px rgba(245,158,11,.32)}
}
.pj-course-featured::before{
    content:"";
    position:absolute;top:-80%;left:-120%;
    width:55%;height:260%;
    transform:rotate(25deg);
    background:linear-gradient(90deg,transparent,rgba(255,255,255,.85),transparent);
    animation:pjmcFeaturedShine 2.8s linear infinite;
    pointer-events:none;
}
@keyframes pjmcFeaturedShine{0%{left:-120%}100%{left:170%}}
.pj-featured-badge{
    position:absolute;top:14px;right:14px;z-index:2;
    display:inline-flex;align-items:center;gap:6px;
    padding:6px 11px;
    border-radius:var(--pjmc-radius-pill);
    color:#78350f;
    background:linear-gradient(135deg,#fef3c7,#fde047,#f59e0b);
    font-size:9px;font-weight:800;letter-spacing:.08em;
    box-shadow:0 8px 20px -6px rgba(245,158,11,.55);
}
.pj-featured-badge i{animation:pjmcStar .8s ease-in-out infinite alternate}
@keyframes pjmcStar{from{transform:scale(1)}to{transform:scale(1.25) rotate(8deg)}}
.pj-course-featured .pj-course-item-icon{
    color:#fff;
    background:linear-gradient(135deg,#f59e0b,#f97316);
    box-shadow:0 12px 28px -8px rgba(245,158,11,.55);
}
.pj-course-empty{
    grid-column:1/-1;
    display:flex;flex-direction:column;align-items:center;gap:10px;
    padding:60px 30px;color:var(--pjmc-ink-muted);
}
.pj-course-empty i{font-size:44px;color:var(--pjmc-indigo-500)}
.pj-course-empty strong{color:var(--pjmc-ink);font-size:16px}
.pj-course-empty span{font-size:13px}

/* =========================================================
   RESULTS — premium card
   ========================================================= */
#results{padding-top:34px !important;padding-bottom:34px !important;background:var(--pjmc-bg-alt)}
#results .section-title{margin-bottom:18px !important}

.pj-results-master-card{
    position:relative;
    overflow:hidden;
    max-width:1040px;
    margin:0 auto;
    padding:4px;
    border-radius:var(--pjmc-radius-2xl);
    background:linear-gradient(120deg,#f59e0b,#fbbf24,#ec4899,#f97316,#f59e0b);
    background-size:320% 320%;
    animation:pjmcGradientFlow 6s ease infinite, pjmcAmberGlow 2.6s ease-in-out infinite alternate;
}
@keyframes pjmcAmberGlow{
    from{box-shadow:0 24px 60px -22px rgba(245,158,11,.5)}
    to{box-shadow:0 32px 80px -22px rgba(245,158,11,.85)}
}
.pj-results-master-inner{
    position:relative;z-index:2;
    display:grid;
    grid-template-columns:88px 1fr auto;
    align-items:center;
    gap:26px;
    padding:38px 42px;
    min-height:190px;
    border-radius:calc(var(--pjmc-radius-2xl) - 4px);
    overflow:hidden;
    color:#fff;
    background:linear-gradient(135deg,#78350f 0%,#b45309 42%,#d97706 100%);
}
.pj-results-shine{
    position:absolute;z-index:3;top:-100%;left:-120%;
    width:55%;height:300%;
    transform:rotate(25deg);
    background:linear-gradient(90deg,transparent,rgba(255,255,255,.08),rgba(255,255,255,.7),rgba(255,255,255,.08),transparent);
    pointer-events:none;
    animation:pjmcShine 3.4s linear infinite;
}
.pj-results-glow{
    position:absolute;border-radius:50%;
    filter:blur(2px);pointer-events:none;
}
.pj-results-glow-one{
    width:260px;height:260px;right:-90px;top:-140px;
    background:radial-gradient(circle,rgba(253,224,71,.35),transparent 65%);
}
.pj-results-glow-two{
    width:220px;height:220px;left:40%;bottom:-160px;
    background:radial-gradient(circle,rgba(251,191,36,.28),transparent 65%);
}
.pj-results-trophy{
    width:88px;height:88px;
    display:grid;place-items:center;
    border-radius:26px;
    font-size:38px;
    color:#78350f;
    background:linear-gradient(145deg,#fff,#fef3c7,#fde047);
    border:1px solid rgba(255,255,255,.85);
    box-shadow:0 0 24px rgba(255,255,255,.5), 0 20px 42px -12px rgba(0,0,0,.30), inset 0 1px 0 #fff;
    animation:pjmcTrophy 1.8s ease-in-out infinite alternate;
}
@keyframes pjmcTrophy{
    from{transform:scale(1) rotate(0deg);box-shadow:0 0 24px rgba(255,255,255,.4), 0 20px 42px -12px rgba(0,0,0,.30), inset 0 1px 0 #fff}
    to{transform:scale(1.06) rotate(-3deg);box-shadow:0 0 42px rgba(255,255,255,.75), 0 26px 50px -12px rgba(0,0,0,.35), inset 0 1px 0 #fff}
}
.pj-results-badge{
    display:inline-flex;align-items:center;gap:8px;
    padding:7px 13px;margin-bottom:12px;
    border-radius:var(--pjmc-radius-pill);
    color:#fef3c7;
    background:rgba(255,255,255,.12);
    border:1px solid rgba(255,255,255,.22);
    font-size:10px;font-weight:800;letter-spacing:.14em;
}
.pj-results-badge i{color:#fde047;animation:pjmcStar .8s ease-in-out infinite alternate}
.pj-results-master-copy h3{
    margin:0;
    color:#fff;
    font-size:clamp(24px,3vw,34px);
    font-weight:900;
    letter-spacing:-.03em;
    line-height:1.12;
}
.pj-results-master-copy p{
    max-width:640px;
    margin:10px 0 16px;
    color:#fed7aa;
    font-size:13.5px;
    line-height:1.7;
}
.pj-results-points{display:flex;flex-wrap:wrap;gap:10px 22px}
.pj-results-points span{
    display:inline-flex;align-items:center;gap:8px;
    color:#fff7ed;font-size:11.5px;font-weight:700;
}
.pj-results-points i{color:#fde047}
.pj-results-view-btn{
    position:relative;z-index:5;
    display:inline-flex;align-items:center;justify-content:center;
    gap:10px;
    min-width:190px;min-height:54px;
    padding:14px 22px;
    border:0;
    border-radius:var(--pjmc-radius-md);
    color:#78350f;
    background:#fff;
    font-family:inherit;
    font-size:13px;
    font-weight:800;
    cursor:pointer;
    box-shadow:0 16px 34px -10px rgba(0,0,0,.30), inset 0 1px 0 #fff;
    transition:all .28s var(--pjmc-ease);
}
.pj-results-view-btn i{transition:transform .28s var(--pjmc-ease)}
.pj-results-view-btn:hover{
    transform:translateY(-3px);
    box-shadow:0 24px 46px -12px rgba(0,0,0,.35), inset 0 1px 0 #fff;
}
.pj-results-view-btn:hover i{transform:translateX(5px)}

/* Results modal */
.pj-results-modal{
    position:fixed;inset:0;z-index:99998;
    display:flex;align-items:center;justify-content:center;
    padding:20px;
    opacity:0;visibility:hidden;pointer-events:none;
    transition:.3s var(--pjmc-ease);
}
.pj-results-modal.active{opacity:1;visibility:visible;pointer-events:auto}
.pj-results-modal-overlay{
    position:absolute;inset:0;
    background:rgba(10,15,30,.78);
    backdrop-filter:blur(14px);
    -webkit-backdrop-filter:blur(14px);
}
.pj-results-modal-box{
    position:relative;z-index:2;
    width:min(100%,1080px);
    max-height:90vh;
    overflow:auto;
    padding:34px;
    border-radius:var(--pjmc-radius-xl);
    background:linear-gradient(180deg,#fff,#fffbeb);
    box-shadow:var(--pjmc-shadow-xl);
    transform:translateY(26px) scale(.97);
    transition:transform .35s var(--pjmc-ease-spring);
}
.pj-results-modal.active .pj-results-modal-box{transform:none}
.pj-results-modal-box::-webkit-scrollbar{width:6px}
.pj-results-modal-box::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:99px}
.pj-results-modal-close{
    position:absolute;right:20px;top:20px;z-index:6;
    width:44px;height:44px;
    display:grid;place-items:center;
    border:1px solid var(--pjmc-line-2);
    border-radius:var(--pjmc-radius-sm);
    color:var(--pjmc-slate-700);
    background:#fff;
    cursor:pointer;font-size:16px;
    transition:all .22s var(--pjmc-ease);
}
.pj-results-modal-close:hover{
    color:#fff;background:var(--pjmc-rose-500);
    border-color:var(--pjmc-rose-500);transform:rotate(90deg);
}
.pj-results-modal-header{
    display:flex;align-items:center;gap:16px;
    padding-right:60px;margin-bottom:26px;
}
.pj-results-modal-icon{
    width:66px;height:66px;
    display:grid;place-items:center;
    flex:0 0 66px;
    border-radius:20px;
    color:#78350f;
    background:linear-gradient(135deg,#fef3c7,#fde047,#f59e0b);
    box-shadow:0 16px 34px -10px rgba(245,158,11,.5);
    font-size:26px;
}
.pj-results-modal-header span{
    display:block;margin-bottom:4px;
    color:#b45309;font-size:10px;font-weight:800;letter-spacing:.14em;
}
.pj-results-modal-header h3{
    margin:0;color:var(--pjmc-ink);
    font-size:clamp(22px,2.6vw,30px);font-weight:900;letter-spacing:-.02em;
}
.pj-results-modal-header p{margin:6px 0 0;color:var(--pjmc-ink-muted);font-size:13px}
.pj-results-modal-grid{
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:18px;
}
.pj-result-modal-card{
    position:relative;
    overflow:hidden;
    border:1px solid var(--pjmc-line-2);
    border-radius:var(--pjmc-radius-md);
    background:#fff;
    box-shadow:var(--pjmc-shadow-sm);
    transition:all .28s var(--pjmc-ease);
}
.pj-result-modal-card:hover{
    transform:translateY(-5px);
    box-shadow:var(--pjmc-shadow-lg);
    border-color:rgba(245,158,11,.28);
}
.pj-result-modal-card.is-featured{
    border:2px solid var(--pjmc-amber-500);
    background:linear-gradient(145deg,#fff,#fffbeb);
    box-shadow:0 0 0 4px rgba(245,158,11,.10), var(--pjmc-shadow-md);
}
.pj-result-featured-badge{
    position:absolute;z-index:3;
    right:11px;top:11px;
    display:inline-flex;align-items:center;gap:5px;
    padding:6px 10px;
    border-radius:var(--pjmc-radius-pill);
    color:#78350f;
    background:linear-gradient(135deg,#fef3c7,#fde047,#f59e0b);
    font-size:9px;font-weight:800;letter-spacing:.06em;
    box-shadow:0 8px 20px -6px rgba(245,158,11,.55);
}
.pj-result-featured-badge i{animation:pjmcStar .8s ease-in-out infinite alternate}
.pj-result-modal-image{
    position:relative;
    aspect-ratio:4/3;
    background:var(--pjmc-slate-100);
    overflow:hidden;
}
.pj-result-modal-image img{
    width:100%;height:100%;
    object-fit:cover;
    transition:transform .45s var(--pjmc-ease);
}
.pj-result-modal-card:hover .pj-result-modal-image img{transform:scale(1.06)}
.pj-result-percent{
    position:absolute;right:11px;bottom:11px;
    padding:7px 12px;
    border-radius:var(--pjmc-radius-pill);
    color:#fff;
    background:linear-gradient(135deg,#f59e0b,#b45309);
    font-size:12px;font-weight:800;
    box-shadow:0 10px 22px -6px rgba(120,53,15,.55);
}
.pj-result-modal-info{
    display:flex;align-items:center;gap:11px;
    padding:15px;
}
.pj-result-medal{
    width:42px;height:42px;
    display:grid;place-items:center;
    flex:0 0 42px;
    border-radius:13px;
    color:#b45309;
    background:#fef3c7;
    font-size:18px;
}
.pj-result-modal-info h4{
    margin:0;color:var(--pjmc-ink);
    font-size:14.5px;font-weight:800;letter-spacing:-.01em;
}
.pj-result-modal-info p{
    margin:3px 0 0;color:var(--pjmc-ink-muted);
    font-size:11.5px;font-weight:600;
}
.pj-results-modal-footer{
    display:flex;align-items:center;justify-content:center;gap:8px;
    margin-top:22px;padding-top:18px;
    border-top:1px solid var(--pjmc-line);
    color:var(--pjmc-ink-muted);
    font-size:12px;font-weight:700;
}
.pj-results-modal-footer i{color:var(--pjmc-amber-500)}

/* =========================================================
   GALLERY — premium
   ========================================================= */
#gallery{padding-top:34px !important;padding-bottom:34px !important;background:var(--pjmc-bg)}
#gallery .section-title{margin-bottom:18px !important}

.pj-gallery-master{
    position:relative;
    width:100%;
    max-width:1040px;
    min-height:158px;
    margin:0 auto;
    padding:4px;
    display:grid;
    grid-template-columns:88px 1fr auto;
    align-items:center;
    gap:26px;
    text-align:left;
    border:0;
    border-radius:var(--pjmc-radius-2xl);
    overflow:hidden;
    cursor:pointer;
    color:#fff;
    background:linear-gradient(120deg,#059669,#0891b2,#10b981,#059669);
    background-size:320% 320%;
    animation:pjmcGradientFlow 6s ease infinite, pjmcEmeraldGlow 2.6s ease-in-out infinite alternate;
    font-family:inherit;
    transition:transform .35s var(--pjmc-ease), box-shadow .35s var(--pjmc-ease);
}
@keyframes pjmcEmeraldGlow{
    from{box-shadow:0 24px 60px -22px rgba(16,185,129,.42)}
    to{box-shadow:0 32px 80px -22px rgba(16,185,129,.75)}
}
.pj-gallery-master:hover{transform:translateY(-6px)}
.pj-gallery-master:focus-visible{outline:3px solid #6ee7b7;outline-offset:4px}
.pj-gallery-master::before{
    content:"";position:absolute;inset:4px;
    border-radius:calc(var(--pjmc-radius-2xl) - 4px);
    background:linear-gradient(135deg,#064e3b 0%,#059669 55%,#0f766e 100%);
}
.pj-gallery-shine{
    position:absolute;z-index:3;top:-100%;left:-120%;
    width:55%;height:300%;
    transform:rotate(25deg);
    background:linear-gradient(90deg,transparent,rgba(255,255,255,.08),rgba(255,255,255,.6),rgba(255,255,255,.08),transparent);
    pointer-events:none;
    animation:pjmcShine 3.6s linear infinite;
}
.pj-gallery-master-icon{
    position:relative;z-index:4;
    width:88px;height:88px;
    display:grid;place-items:center;
    border-radius:26px;
    font-size:36px;
    color:#fff;
    background:linear-gradient(145deg,rgba(255,255,255,.22),rgba(255,255,255,.06));
    border:1px solid rgba(255,255,255,.20);
    box-shadow:0 14px 32px rgba(0,0,0,.22), inset 0 1px 0 rgba(255,255,255,.30);
}
.pj-gallery-master-copy{position:relative;z-index:4;min-width:0}
.pj-gallery-master-badge{
    display:inline-flex;align-items:center;gap:7px;
    padding:7px 13px;margin-bottom:10px;
    border-radius:var(--pjmc-radius-pill);
    background:rgba(255,255,255,.10);
    border:1px solid rgba(255,255,255,.18);
    font-size:10px;font-weight:800;letter-spacing:.14em;
    color:#a7f3d0;
}
.pj-gallery-master-badge i{color:#fde047}
.pj-gallery-master-copy strong{
    display:block;font-size:clamp(24px,2.6vw,32px);
    line-height:1.12;font-weight:900;color:#fff;letter-spacing:-.025em;
}
.pj-gallery-master-copy small{
    display:block;margin-top:8px;color:#a7f3d0;
    font-size:12.5px;font-weight:600;
}
.pj-gallery-master-action{
    position:relative;z-index:4;
    display:inline-flex;align-items:center;gap:10px;
    white-space:nowrap;min-width:190px;min-height:54px;
    padding:14px 22px;border-radius:var(--pjmc-radius-md);
    color:#064e3b;background:#fff;
    font-size:13px;font-weight:800;
    box-shadow:0 14px 30px rgba(0,0,0,.24), inset 0 1px 0 #fff;
    transition:all .3s var(--pjmc-ease);
}
.pj-gallery-master:hover .pj-gallery-master-action{
    transform:translateX(6px);color:#059669;
}
.pj-gallery-source{
    position:absolute;width:1px;height:1px;
    overflow:hidden;opacity:0;pointer-events:none;
}

/* Gallery modal */
.pj-gallery-modal{
    position:fixed;inset:0;z-index:99999;
    display:flex;align-items:center;justify-content:center;
    padding:20px;
    opacity:0;visibility:hidden;pointer-events:none;
    transition:.3s var(--pjmc-ease);
}
.pj-gallery-modal.pj-open{opacity:1;visibility:visible;pointer-events:auto}
.pj-gallery-backdrop{
    position:absolute;inset:0;
    background:rgba(10,15,30,.86);
    backdrop-filter:blur(14px);
    -webkit-backdrop-filter:blur(14px);
}
.pj-gallery-dialog{
    position:relative;z-index:2;
    width:min(100%,1160px);max-height:94vh;
    overflow:hidden;padding:30px;
    border-radius:var(--pjmc-radius-xl);
    background:linear-gradient(180deg,#fff,#f0fdf4);
    box-shadow:var(--pjmc-shadow-xl);
    transform:translateY(24px) scale(.97);
    transition:transform .35s var(--pjmc-ease-spring);
}
.pj-gallery-modal.pj-open .pj-gallery-dialog{transform:none}
.pj-gallery-close{
    position:absolute;top:20px;right:20px;z-index:6;
    width:44px;height:44px;
    border:1px solid var(--pjmc-line-2);
    border-radius:var(--pjmc-radius-sm);
    background:#fff;color:var(--pjmc-slate-700);
    cursor:pointer;font-size:16px;
    transition:all .22s var(--pjmc-ease);
}
.pj-gallery-close:hover{background:var(--pjmc-rose-500);color:#fff;border-color:var(--pjmc-rose-500);transform:rotate(90deg)}
.pj-gallery-head{
    display:flex;align-items:center;gap:16px;
    padding-right:60px;margin-bottom:18px;
}
.pj-gallery-head-icon{
    width:64px;height:64px;
    flex:0 0 64px;
    display:grid;place-items:center;
    border-radius:20px;
    background:var(--pjmc-grad-emerald);
    color:#fff;font-size:26px;
    box-shadow:var(--pjmc-shadow-glow-emerald);
}
.pj-gallery-head span{font-size:10px;font-weight:800;letter-spacing:.16em;color:var(--pjmc-emerald-600)}
.pj-gallery-head h3{margin:4px 0;font-size:clamp(22px,2.6vw,30px);font-weight:900;color:var(--pjmc-ink);letter-spacing:-.02em}
.pj-gallery-head p{margin:0;color:var(--pjmc-ink-muted);font-size:12.5px}

.pj-gallery-viewer{
    position:relative;
    height:min(62vh,620px);
    min-height:320px;
    border-radius:var(--pjmc-radius-md);
    overflow:hidden;
    background:#0a0f1e;
    display:flex;align-items:center;justify-content:center;
}
.pj-gallery-stage{
    width:100%;height:100%;
    display:flex;align-items:center;justify-content:center;
    touch-action:pan-y;cursor:grab;user-select:none;
}
.pj-gallery-stage:active{cursor:grabbing}
.pj-gallery-stage img{
    max-width:100%;max-height:100%;
    width:auto;height:auto;
    object-fit:contain;display:block;
    user-select:none;-webkit-user-drag:none;
}
.pj-gallery-image-in{animation:pjmcImageIn .3s var(--pjmc-ease) both}
@keyframes pjmcImageIn{from{opacity:.4;transform:scale(.985)}to{opacity:1;transform:scale(1)}}

.pj-gallery-nav{
    position:absolute;top:50%;transform:translateY(-50%);z-index:5;
    width:50px;height:50px;
    border:1px solid rgba(255,255,255,.24);
    border-radius:50%;
    background:rgba(10,15,30,.52);
    backdrop-filter:blur(10px);
    color:#fff;cursor:pointer;font-size:16px;
    box-shadow:0 12px 28px rgba(0,0,0,.28);
    transition:all .28s var(--pjmc-ease);
}
.pj-gallery-nav:hover{
    background:var(--pjmc-grad-emerald);
    border-color:transparent;
    transform:translateY(-50%) scale(1.08);
}
.pj-gallery-prev{left:18px}
.pj-gallery-next{right:18px}
.pj-gallery-counter{
    position:absolute;left:50%;bottom:16px;transform:translateX(-50%);
    z-index:4;
    padding:8px 14px;
    border-radius:var(--pjmc-radius-pill);
    color:#fff;
    background:rgba(10,15,30,.68);
    border:1px solid rgba(255,255,255,.16);
    font-size:11.5px;font-weight:800;
    backdrop-filter:blur(8px);
}
.pj-gallery-thumbs-wrap{
    position:relative;
    margin-top:16px;
    padding:0 46px;
}
.pj-gallery-thumbs{
    display:flex;gap:10px;
    overflow-x:auto;scroll-behavior:smooth;
    scrollbar-width:none;
    padding:4px 2px 8px;
    touch-action:pan-x;
}
.pj-gallery-thumbs::-webkit-scrollbar{display:none}
.pj-gallery-thumb{
    width:82px;height:62px;
    flex:0 0 82px;
    padding:2px;
    border:2px solid transparent;
    border-radius:12px;
    background:#fff;
    overflow:hidden;
    cursor:pointer;
    opacity:.62;
    transition:all .24s var(--pjmc-ease);
    box-shadow:0 4px 12px rgba(15,23,42,.08);
}
.pj-gallery-thumb img{width:100%;height:100%;object-fit:cover;border-radius:8px}
.pj-gallery-thumb:hover{opacity:1;transform:translateY(-3px)}
.pj-gallery-thumb.active{
    opacity:1;border-color:var(--pjmc-emerald-500);
    box-shadow:0 0 0 3px rgba(16,185,129,.22), 0 10px 22px -6px rgba(16,185,129,.35);
}
.pj-gallery-thumb-scroll{
    position:absolute;top:50%;transform:translateY(-50%);
    width:34px;height:34px;
    border:1px solid var(--pjmc-line-2);
    border-radius:50%;
    background:#fff;
    color:var(--pjmc-emerald-700);
    cursor:pointer;z-index:2;
    box-shadow:0 6px 16px rgba(15,23,42,.10);
}
.pj-gallery-thumb-left{left:0}
.pj-gallery-thumb-right{right:0}
.pj-gallery-footer{
    display:flex;align-items:center;justify-content:space-between;
    gap:12px;margin-top:12px;padding-top:14px;
    border-top:1px solid var(--pjmc-line);
    color:var(--pjmc-ink-muted);
    font-size:11.5px;font-weight:700;
}
.pj-gallery-footer span{display:inline-flex;align-items:center;gap:7px}
.pj-gallery-footer i{color:var(--pjmc-emerald-500)}

/* =========================================================
   STUDENT ART — premium
   ========================================================= */
.pj-student-art-section{
    position:relative;
    background:var(--pjmc-bg-alt);
    padding:80px 0;
}
.pj-student-art-master{
    position:relative;
    width:100%;max-width:1040px;
    min-height:158px;
    margin:0 auto;padding:4px;
    display:grid;
    grid-template-columns:88px 1fr auto;
    align-items:center;gap:26px;
    text-align:left;border:0;
    border-radius:var(--pjmc-radius-2xl);
    overflow:hidden;cursor:pointer;color:#fff;
    background:linear-gradient(120deg,#7c2d12,#a855f7,#db2777,#f59e0b,#a855f7,#7c2d12);
    background-size:350% 350%;
    animation:pjmcGradientFlow 6s ease infinite, pjmcVioletGlow 2.6s ease-in-out infinite alternate;
    font-family:inherit;
    transition:transform .35s var(--pjmc-ease), box-shadow .35s var(--pjmc-ease);
}
@keyframes pjmcVioletGlow{
    from{box-shadow:0 24px 60px -22px rgba(168,85,247,.5)}
    to{box-shadow:0 32px 80px -22px rgba(168,85,247,.85)}
}
.pj-student-art-master:hover{transform:translateY(-6px)}
.pj-student-art-master:focus-visible{outline:3px solid rgba(255,255,255,.8);outline-offset:4px}
.pj-student-art-master::before{
    content:"";position:absolute;inset:4px;
    border-radius:calc(var(--pjmc-radius-2xl) - 4px);
    background:linear-gradient(135deg,#581c87 0%,#7e22ce 32%,#be185d 68%,#9a3412 100%);
}
.pj-student-art-shine{
    position:absolute;z-index:3;top:-100%;left:-120%;
    width:55%;height:300%;transform:rotate(25deg);
    background:linear-gradient(90deg,transparent,rgba(255,255,255,.10),rgba(255,255,255,.7),rgba(255,255,255,.10),transparent);
    pointer-events:none;
    animation:pjmcShine 3.4s linear infinite;
}
.pj-student-art-glow-one,
.pj-student-art-glow-two{
    position:absolute;border-radius:50%;filter:blur(2px);pointer-events:none;
}
.pj-student-art-glow-one{
    width:260px;height:260px;right:-90px;top:-140px;
    background:radial-gradient(circle,rgba(253,224,71,.35),transparent 65%);
}
.pj-student-art-glow-two{
    width:220px;height:220px;left:42%;bottom:-160px;
    background:radial-gradient(circle,rgba(244,114,182,.30),transparent 65%);
}
.pj-student-art-master-icon{
    position:relative;z-index:4;
    width:88px;height:88px;
    display:grid;place-items:center;
    border-radius:26px;
    font-size:38px;
    color:#9a3412;
    background:linear-gradient(145deg,#fff,#fef3c7,#fde047);
    border:1px solid rgba(255,255,255,.85);
    box-shadow:0 0 24px rgba(255,255,255,.6), 0 20px 42px -12px rgba(0,0,0,.30), inset 0 1px 0 #fff;
    animation:pjmcTrophy 1.8s ease-in-out infinite alternate;
}
.pj-student-art-master-copy{position:relative;z-index:4;min-width:0}
.pj-student-art-badge{
    display:inline-flex;align-items:center;gap:7px;
    padding:7px 13px;margin-bottom:10px;
    border-radius:var(--pjmc-radius-pill);
    color:#fff7ed;
    background:rgba(255,255,255,.12);
    border:1px solid rgba(255,255,255,.22);
    font-size:10px;font-weight:800;letter-spacing:.14em;
}
.pj-student-art-badge i{color:#fde047;animation:pjmcStar .8s ease-in-out infinite alternate}
.pj-student-art-master-copy strong{
    display:block;
    font-size:clamp(24px,2.6vw,32px);
    line-height:1.12;font-weight:900;color:#fff;letter-spacing:-.025em;
}
.pj-student-art-master-copy small{
    display:block;margin-top:8px;color:#fce7f3;
    font-size:12.5px;font-weight:600;
}
.pj-student-art-master-action{
    position:relative;z-index:4;
    display:inline-flex;align-items:center;gap:10px;
    white-space:nowrap;min-width:190px;min-height:54px;
    padding:14px 22px;border-radius:var(--pjmc-radius-md);
    color:#7c2d12;background:#fff;
    font-size:13px;font-weight:800;
    box-shadow:0 14px 30px rgba(0,0,0,.24), inset 0 1px 0 #fff;
    transition:all .3s var(--pjmc-ease);
}
.pj-student-art-master:hover .pj-student-art-master-action{
    transform:translateX(6px);color:#a855f7;
}
.pj-student-art-source{
    position:absolute;width:1px;height:1px;
    overflow:hidden;opacity:0;pointer-events:none;
}

/* Student art modal */
.pj-student-art-modal{
    position:fixed;inset:0;z-index:99999;
    display:flex;align-items:center;justify-content:center;
    padding:20px;
    opacity:0;visibility:hidden;pointer-events:none;
    transition:.3s var(--pjmc-ease);
}
.pj-student-art-modal.pj-open{opacity:1;visibility:visible;pointer-events:auto}
.pj-student-art-backdrop{
    position:absolute;inset:0;
    background:rgba(10,15,30,.86);
    backdrop-filter:blur(14px);
    -webkit-backdrop-filter:blur(14px);
}
.pj-student-art-dialog{
    position:relative;z-index:2;
    width:min(100%,1100px);max-height:94vh;
    overflow:auto;padding:30px;
    border-radius:var(--pjmc-radius-xl);
    background:linear-gradient(180deg,#fff,#fdf4ff);
    border:1px solid rgba(255,255,255,.85);
    box-shadow:var(--pjmc-shadow-xl);
    transform:translateY(24px) scale(.97);
    transition:transform .35s var(--pjmc-ease-spring);
}
.pj-student-art-modal.pj-open .pj-student-art-dialog{transform:none}
.pj-student-art-dialog::-webkit-scrollbar{width:6px}
.pj-student-art-dialog::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:99px}
.pj-student-art-close{
    position:absolute;top:20px;right:20px;z-index:8;
    width:44px;height:44px;
    border:1px solid var(--pjmc-line-2);
    border-radius:var(--pjmc-radius-sm);
    background:#fff;color:var(--pjmc-slate-700);
    cursor:pointer;font-size:16px;
    box-shadow:var(--pjmc-shadow-sm);
    transition:all .22s var(--pjmc-ease);
}
.pj-student-art-close:hover{
    background:var(--pjmc-rose-500);color:#fff;
    border-color:var(--pjmc-rose-500);transform:rotate(90deg);
}
.pj-student-art-head{
    display:flex;align-items:center;gap:16px;
    padding-right:60px;margin-bottom:20px;
}
.pj-student-art-head-icon{
    width:64px;height:64px;
    flex:0 0 64px;
    display:grid;place-items:center;
    border-radius:20px;
    color:#7c2d12;
    background:linear-gradient(135deg,#fef3c7,#fde047,#f59e0b);
    font-size:26px;
    box-shadow:var(--pjmc-shadow-glow-amber);
}
.pj-student-art-head span{
    display:block;color:#b45309;
    font-size:10px;font-weight:800;letter-spacing:.16em;
}
.pj-student-art-head h3{
    margin:4px 0;color:var(--pjmc-ink);
    font-size:clamp(22px,2.6vw,30px);font-weight:900;letter-spacing:-.02em;
}
.pj-student-art-head p{margin:0;color:var(--pjmc-ink-muted);font-size:12.5px}

.pj-student-art-viewer{
    position:relative;
    height:min(58vh,600px);
    min-height:320px;
    border-radius:var(--pjmc-radius-md);
    overflow:hidden;
    background:#0a0f1e;
    display:flex;align-items:center;justify-content:center;
}
.pj-student-art-image-button{
    position:relative;
    width:100%;height:100%;
    display:flex;align-items:center;justify-content:center;
    border:0;background:transparent;padding:0;
    cursor:zoom-in;
    touch-action:pan-y;user-select:none;
}
.pj-student-art-image-button img{
    max-width:100%;max-height:100%;
    width:auto;height:auto;
    object-fit:contain;display:block;
    user-select:none;-webkit-user-drag:none;
    transition:opacity .28s var(--pjmc-ease), transform .28s var(--pjmc-ease);
}
.pj-student-art-image-button.pj-slide-in img{animation:pjmcImageIn .38s var(--pjmc-ease) both}
.pj-student-art-full-badge{
    position:absolute;left:50%;bottom:16px;transform:translateX(-50%);
    padding:8px 14px;
    border-radius:var(--pjmc-radius-pill);
    color:#fff;
    background:rgba(10,15,30,.72);
    border:1px solid rgba(255,255,255,.20);
    font-size:10px;font-weight:800;
    backdrop-filter:blur(8px);
    white-space:nowrap;
}
.pj-student-art-nav{
    position:absolute;top:50%;transform:translateY(-50%);z-index:5;
    width:50px;height:50px;
    border:1px solid rgba(255,255,255,.24);
    border-radius:50%;
    background:rgba(10,15,30,.52);
    backdrop-filter:blur(10px);
    color:#fff;cursor:pointer;font-size:16px;
    box-shadow:0 12px 28px rgba(0,0,0,.28);
    transition:all .28s var(--pjmc-ease);
}
.pj-student-art-nav:hover{
    background:var(--pjmc-grad-indigo);
    border-color:transparent;
    transform:translateY(-50%) scale(1.08);
}
.pj-student-art-prev{left:18px}
.pj-student-art-next{right:18px}
.pj-student-art-counter{
    position:absolute;left:50%;bottom:16px;transform:translateX(-50%);
    z-index:6;
    padding:8px 14px;
    border-radius:var(--pjmc-radius-pill);
    color:#fff;background:rgba(10,15,30,.72);
    border:1px solid rgba(255,255,255,.16);
    font-size:11.5px;font-weight:800;
    backdrop-filter:blur(8px);
}
.pj-student-art-profile{
    display:flex;align-items:center;gap:13px;
    margin-top:16px;padding:14px 16px;
    border-radius:var(--pjmc-radius-md);
    background:linear-gradient(135deg,#faf5ff,#fff1f2);
    border:1px solid #f3e8ff;
}
.pj-student-art-profile img{
    width:56px;height:56px;
    flex:0 0 56px;
    border-radius:16px;
    object-fit:cover;
    border:2px solid #fff;
    box-shadow:0 10px 22px -6px rgba(15,23,42,.18);
    background:#eef2f7;
}
.pj-student-art-profile-copy strong{
    display:block;color:var(--pjmc-ink);
    font-size:14.5px;font-weight:800;
}
.pj-student-art-profile-copy small{
    display:block;margin-top:4px;color:var(--pjmc-ink-muted);
    font-size:11.5px;font-weight:600;
}
.pj-student-art-info-grid{
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:12px;margin-top:14px;
}
.pj-student-art-info-card{
    padding:16px;
    border-radius:var(--pjmc-radius-sm);
    background:#fff;
    border:1px solid #f3e8ff;
    box-shadow:var(--pjmc-shadow-xs);
}
.pj-student-art-info-card span{
    display:block;color:#a21caf;
    font-size:9px;font-weight:800;letter-spacing:.10em;
    text-transform:uppercase;margin-bottom:6px;
}
.pj-student-art-info-card h4{
    margin:0;color:var(--pjmc-ink);
    font-size:14px;font-weight:800;
}
.pj-student-art-info-card p{
    margin:0;color:var(--pjmc-ink-muted);
    font-size:11.5px;line-height:1.7;white-space:pre-wrap;
}
.pj-student-art-note-card{
    grid-column:1/-1;
    background:linear-gradient(135deg,#fffbeb,#fff7ed);
    border-color:#fde68a;
}
.pj-student-art-note-card span{color:#b45309}

.pj-student-art-dots{
    display:flex;justify-content:center;align-items:center;
    gap:6px;margin-top:16px;min-height:8px;
}
.pj-student-art-dot{
    width:8px;height:8px;
    border:0;border-radius:50%;padding:0;
    background:#d8b4fe;
    cursor:pointer;
    transition:all .22s var(--pjmc-ease);
}
.pj-student-art-dot.active{
    width:24px;border-radius:var(--pjmc-radius-pill);
    background:linear-gradient(90deg,#a855f7,#ec4899);
    box-shadow:0 0 12px rgba(168,85,247,.55);
}
.pj-student-art-footer{
    display:flex;align-items:center;justify-content:space-between;
    gap:12px;margin-top:14px;padding-top:14px;
    border-top:1px solid #f1e8f5;
    color:var(--pjmc-ink-muted);
    font-size:11.5px;font-weight:700;
}
.pj-student-art-footer span{display:inline-flex;align-items:center;gap:7px}
.pj-student-art-footer i{color:#a855f7}

.pj-student-art-full{
    position:fixed;inset:0;z-index:100000;
    display:flex;align-items:center;justify-content:center;
    padding:20px;
    opacity:0;visibility:hidden;pointer-events:none;
    transition:.25s var(--pjmc-ease);
}
.pj-student-art-full.pj-open{opacity:1;visibility:visible;pointer-events:auto}
.pj-student-art-full-backdrop{
    position:absolute;inset:0;
    background:rgba(0,0,0,.94);
    backdrop-filter:blur(10px);
}
.pj-student-art-full-box{
    position:relative;z-index:2;
    display:flex;align-items:center;justify-content:center;
    width:min(96vw,1500px);height:min(94vh,1000px);
}
.pj-student-art-full-box img{
    max-width:100%;max-height:100%;
    width:auto;height:auto;
    object-fit:contain;display:block;
    user-select:none;-webkit-user-drag:none;
}
.pj-student-art-full-close{
    position:absolute;right:0;top:0;z-index:4;
    width:48px;height:48px;
    border:1px solid rgba(255,255,255,.25);
    border-radius:var(--pjmc-radius-sm);
    background:rgba(10,15,30,.72);
    color:#fff;cursor:pointer;font-size:18px;
    backdrop-filter:blur(8px);
    transition:all .25s var(--pjmc-ease);
}
.pj-student-art-full-close:hover{background:var(--pjmc-rose-500);transform:rotate(90deg)}

/* =========================================================
   STUDENT PORTAL
   ========================================================= */
.student-portal{
    padding:96px 0;
    background:var(--pjmc-grad-mesh-1), var(--pjmc-bg);
    position:relative;
    overflow:hidden;
}
.portal-shell{
    position:relative;
    overflow:hidden;
    padding:56px;
    border-radius:var(--pjmc-radius-2xl);
    background:linear-gradient(135deg,#0a0f1e 0%,#1e1b4b 45%,#4f46e5 100%);
    box-shadow:var(--pjmc-shadow-xl);
}
.portal-shell::before{
    content:"";position:absolute;
    width:400px;height:400px;
    right:-140px;bottom:-180px;
    border-radius:50%;
    background:radial-gradient(circle,rgba(124,58,237,.45),transparent 65%);
    pointer-events:none;
}
.portal-shell::after{
    content:"";position:absolute;
    width:360px;height:360px;
    left:-140px;top:-180px;
    border-radius:50%;
    background:radial-gradient(circle,rgba(6,182,212,.35),transparent 65%);
    pointer-events:none;
}
.portal-heading{position:relative;z-index:2;color:#fff;margin-bottom:32px}
.portal-heading .section-kicker{background:rgba(255,255,255,.14);color:#e0e7ff;border-color:rgba(255,255,255,.20)}
.portal-heading h2{
    margin:14px 0 12px;
    font-size:clamp(26px,3.4vw,42px);
    color:#fff;
    font-weight:900;
    letter-spacing:-.03em;
    line-height:1.10;
}
.portal-heading p{margin:0;color:#c7d2fe;font-size:14.5px;line-height:1.7;max-width:680px}

.portal-grid{
    position:relative;z-index:2;
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:18px;
}
.portal-card{
    display:flex;align-items:center;gap:16px;
    min-height:108px;
    padding:22px;
    color:#fff;
    text-decoration:none;
    border:1px solid rgba(255,255,255,.14);
    border-radius:var(--pjmc-radius-md);
    background:rgba(255,255,255,.06);
    backdrop-filter:blur(14px);
    -webkit-backdrop-filter:blur(14px);
    transition:all .28s var(--pjmc-ease);
}
.portal-card:hover{
    color:#fff;
    transform:translateY(-6px);
    background:rgba(255,255,255,.12);
    border-color:rgba(255,255,255,.28);
    box-shadow:0 24px 48px -14px rgba(0,0,0,.35);
}
.portal-icon{
    flex:0 0 56px;
    width:56px;height:56px;
    display:grid;place-items:center;
    border-radius:18px;
    background:linear-gradient(145deg,rgba(255,255,255,.22),rgba(255,255,255,.06));
    border:1px solid rgba(255,255,255,.20);
    font-size:22px;
    box-shadow:inset 0 1px 0 rgba(255,255,255,.28);
}
.portal-card strong{display:block;font-size:15px;font-weight:800}
.portal-card small{display:block;margin-top:5px;color:#c7d2fe;font-size:11.5px;font-weight:600;line-height:1.5}

/* =========================================================
   WHY US
   ========================================================= */
.why-us{padding:88px 0;background:var(--pjmc-bg)}
.why-grid{
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:20px;
}
.why-card{
    position:relative;
    overflow:hidden;
    padding:30px 26px;
    border:1px solid var(--pjmc-line-2);
    border-radius:var(--pjmc-radius-md);
    background:#fff;
    box-shadow:var(--pjmc-shadow-sm);
    transition:all .32s var(--pjmc-ease);
}
.why-card::before{
    content:"";
    position:absolute;
    inset:0;
    background:linear-gradient(135deg,rgba(79,70,229,.03),transparent 55%);
    opacity:0;
    transition:opacity .32s var(--pjmc-ease);
    pointer-events:none;
}
.why-card:hover{
    transform:translateY(-8px);
    border-color:transparent;
    box-shadow:var(--pjmc-shadow-xl), 0 0 0 1px rgba(79,70,229,.10);
}
.why-card:hover::before{opacity:1}
.why-card i{
    display:inline-grid;place-items:center;
    width:64px;height:64px;
    border-radius:20px;
    color:#fff;
    background:var(--pjmc-grad-indigo);
    font-size:24px;
    box-shadow:var(--pjmc-shadow-glow-indigo);
    margin-bottom:20px;
    transition:transform .4s var(--pjmc-ease-spring);
}
.why-card:hover i{transform:scale(1.08) rotate(-6deg)}
.why-card:nth-child(2) i{background:var(--pjmc-grad-warm);box-shadow:var(--pjmc-shadow-glow-amber)}
.why-card:nth-child(3) i{background:var(--pjmc-grad-emerald);box-shadow:var(--pjmc-shadow-glow-emerald)}
.why-card:nth-child(4) i{background:linear-gradient(135deg,#f43f5e,#ec4899);box-shadow:0 24px 60px -20px rgba(244,63,94,.45)}
.why-card:nth-child(5) i{background:linear-gradient(135deg,#f59e0b,#d97706);box-shadow:var(--pjmc-shadow-glow-amber)}
.why-card:nth-child(6) i{background:linear-gradient(135deg,#06b6d4,#0891b2);box-shadow:0 24px 60px -20px rgba(6,182,212,.42)}
.why-card h3{
    margin:0 0 10px;
    font-size:18px;
    font-weight:800;
    color:var(--pjmc-ink);
    letter-spacing:-.015em;
}
.why-card p{
    margin:0;
    color:var(--pjmc-ink-muted);
    font-size:13px;
    line-height:1.7;
}

/* =========================================================
   REVIEWS
   ========================================================= */
.reviews{padding:88px 0;background:var(--pjmc-bg-alt)}
.review-grid{
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:20px;
    align-items:stretch;
}
.review-card{
    position:relative;
    overflow:hidden;
    padding:26px;
    border:1px solid var(--pjmc-line-2);
    border-radius:var(--pjmc-radius-md);
    background:#fff;
    box-shadow:var(--pjmc-shadow-sm);
    transition:all .3s var(--pjmc-ease);
}
.review-card::before{
    content:"\201C";
    position:absolute;
    top:-20px;right:20px;
    font-family:Georgia,serif;
    font-size:100px;
    color:rgba(79,70,229,.06);
    font-weight:900;
    line-height:1;
    pointer-events:none;
}
.review-card:hover{
    transform:translateY(-6px);
    box-shadow:var(--pjmc-shadow-lg);
    border-color:rgba(79,70,229,.18);
}
.review-card.review-extra{display:none}
.review-grid.reviews-expanded .review-card.review-extra{
    display:block;
    animation:pjmcReviewIn .35s var(--pjmc-ease) both;
}
@keyframes pjmcReviewIn{
    from{opacity:0;transform:translateY(14px)}
    to{opacity:1;transform:translateY(0)}
}
.review-person{display:flex;align-items:center;gap:14px;margin-bottom:16px}
.review-avatar{
    width:60px;height:60px;
    flex:0 0 60px;
    border-radius:50%;
    object-fit:cover;display:block;
    background:#eef4ff;
    border:3px solid #fff;
    box-shadow:0 10px 24px -6px rgba(15,23,42,.18), 0 0 0 1px rgba(79,70,229,.08);
}
.review-person-info h4{
    margin:0;
    font-size:15.5px;
    font-weight:800;
    color:var(--pjmc-ink);
    line-height:1.25;
    letter-spacing:-.01em;
}
.review-person-info span{
    display:block;
    margin-top:4px;
    color:var(--pjmc-ink-muted);
    font-size:11.5px;
    font-weight:700;
}
.review-card .stars{
    letter-spacing:3px;
    margin-bottom:12px;
    color:var(--pjmc-amber-500);
    font-size:15px;
}
.review-card p{
    margin:0;
    color:var(--pjmc-ink-soft);
    font-size:13px;
    line-height:1.75;
    position:relative;
    z-index:1;
}

.reviews-actions{
    display:flex;justify-content:center;align-items:center;
    flex-wrap:wrap;gap:12px;margin-top:32px;
}
.reviews-view-more,
.review-write-btn{
    min-height:48px;
    display:inline-flex;align-items:center;justify-content:center;
    gap:10px;padding:12px 22px;
    border-radius:var(--pjmc-radius-md);
    font-weight:800;font-size:13px;
    text-decoration:none;cursor:pointer;
    transition:all .26s var(--pjmc-ease);
}
.reviews-view-more{
    border:1px solid var(--pjmc-line-2);
    background:#fff;
    color:var(--pjmc-indigo-700);
    box-shadow:var(--pjmc-shadow-xs);
}
.reviews-view-more:hover{
    transform:translateY(-3px);
    color:var(--pjmc-indigo-700);
    box-shadow:var(--pjmc-shadow-md), 0 0 0 3px rgba(79,70,229,.08);
}
.review-write-btn{
    color:#fff;
    background:var(--pjmc-grad-indigo);
    border:1px solid transparent;
    box-shadow:var(--pjmc-shadow-glow-indigo);
}
.review-write-btn:hover{
    color:#fff;
    transform:translateY(-3px);
    box-shadow:0 32px 60px -14px rgba(79,70,229,.55);
}

/* =========================================================
   CONTACT — premium
   ========================================================= */
#contact{
    position:relative;
    padding:88px 0 !important;
    overflow:hidden;
    background:var(--pjmc-grad-mesh-1), var(--pjmc-bg);
}
#contact .section-title{margin-bottom:44px !important}
.contact-grid{
    position:relative;z-index:2;
    display:grid;
    grid-template-columns:minmax(0,1fr) minmax(0,1.1fr);
    gap:26px;
    align-items:stretch;
}
.contact-info{
    position:relative;
    overflow:hidden;
    padding:38px;
    border:1px solid rgba(147,197,253,.24);
    border-radius:var(--pjmc-radius-2xl);
    color:#fff;
    background:linear-gradient(155deg,#0a0f1e 0%,#1e1b4b 45%,#4f46e5 100%);
    box-shadow:var(--pjmc-shadow-xl), 0 0 0 1px rgba(255,255,255,.05) inset;
}
.contact-info::before{
    content:"";position:absolute;
    width:280px;height:280px;
    right:-120px;top:-140px;
    border-radius:50%;
    background:radial-gradient(circle,rgba(124,58,237,.45),transparent 65%);
    pointer-events:none;
}
.contact-info::after{
    content:"";position:absolute;
    width:240px;height:240px;
    left:-100px;bottom:-140px;
    border-radius:50%;
    background:radial-gradient(circle,rgba(6,182,212,.35),transparent 65%);
    pointer-events:none;
}
.contact-info > *{position:relative;z-index:1}
.contact-label{
    display:inline-flex;align-items:center;
    min-height:32px;padding:8px 14px;
    border-radius:var(--pjmc-radius-pill);
    color:#c7d2fe;
    background:rgba(255,255,255,.10);
    border:1px solid rgba(255,255,255,.18);
    font-size:10.5px;font-weight:800;letter-spacing:.14em;
    backdrop-filter:blur(10px);
}
.contact-info h3{
    margin:18px 0 26px;
    color:#fff;
    font-size:clamp(22px,2.6vw,30px);
    font-weight:900;
    letter-spacing:-.025em;
    line-height:1.15;
}
.contact-row{
    position:relative;
    display:flex;align-items:center;gap:14px;
    min-height:74px;
    margin-top:12px;
    padding:13px 16px;
    border:1px solid rgba(255,255,255,.10);
    border-radius:var(--pjmc-radius-md);
    color:#fff;
    background:rgba(255,255,255,.05);
    backdrop-filter:blur(10px);
    -webkit-backdrop-filter:blur(10px);
    text-decoration:none;
    transition:all .26s var(--pjmc-ease);
}
.contact-row:hover{
    color:#fff;
    transform:translateX(5px);
    border-color:rgba(255,255,255,.24);
    background:rgba(255,255,255,.10);
    box-shadow:0 16px 36px -12px rgba(0,0,0,.30);
}
.contact-row-icon{
    flex:0 0 48px;
    width:48px;height:48px;
    display:grid;place-items:center;
    border-radius:15px;
    color:#fff;
    background:linear-gradient(145deg,rgba(255,255,255,.22),rgba(255,255,255,.06));
    border:1px solid rgba(255,255,255,.18);
    font-size:18px;
    box-shadow:inset 0 1px 0 rgba(255,255,255,.26);
}
.contact-row strong{
    display:block;
    color:#fff;
    font-size:12.5px;
    font-weight:800;
    letter-spacing:.02em;
}
.contact-row small{
    display:block;
    margin-top:5px;
    color:#c7d2fe;
    font-size:12px;
    line-height:1.55;
    overflow-wrap:anywhere;
}
.contact-actions{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:12px;
    margin-top:20px;
}
.contact-call,
.contact-whatsapp{
    min-height:56px;
    display:inline-flex;align-items:center;justify-content:center;
    gap:10px;padding:14px 16px;
    border-radius:var(--pjmc-radius-md);
    text-decoration:none;
    font-size:13px;font-weight:800;
    transition:all .26s var(--pjmc-ease);
}
.contact-call{
    color:#1e1b4b;
    background:#fff;
    box-shadow:0 14px 30px -8px rgba(0,0,0,.28), inset 0 1px 0 #fff;
}
.contact-call:hover{
    color:#4f46e5;
    transform:translateY(-3px);
    box-shadow:0 22px 42px -10px rgba(0,0,0,.32);
}
.contact-whatsapp{
    color:#fff;
    background:linear-gradient(135deg,#25d366,#128c7e);
    box-shadow:0 14px 30px -8px rgba(37,211,102,.45), inset 0 1px 0 rgba(255,255,255,.22);
}
.contact-whatsapp:hover{
    color:#fff;
    transform:translateY(-3px);
    box-shadow:0 22px 46px -10px rgba(37,211,102,.55);
}

.contact-map{
    position:relative;
    display:flex;
    flex-direction:column;
    gap:14px;
    padding:10px;
    border-radius:var(--pjmc-radius-2xl);
    background:linear-gradient(135deg,rgba(79,70,229,.92),rgba(6,182,212,.65),rgba(139,92,246,.90));
    box-shadow:var(--pjmc-shadow-xl), 0 0 0 1px rgba(255,255,255,.30) inset;
    min-height:100%;
}
.contact-map iframe{
    position:relative;
    z-index:1;
    display:block;
    width:100%;
    height:100%;
    flex:1 1 auto;
    min-height:380px;
    border:0;
    border-radius:var(--pjmc-radius-lg) !important;
    box-shadow:0 16px 40px -14px rgba(0,0,0,.28) !important;
    background:#e5e7eb;
}
.map-open-btn{
    position:relative;
    z-index:2;
    display:inline-flex;align-items:center;justify-content:center;
    gap:10px;
    width:100%;
    min-height:52px;
    padding:13px 18px;
    border-radius:var(--pjmc-radius-md);
    color:#fff;
    background:linear-gradient(135deg,#0a0f1e,#1e1b4b,#4f46e5);
    border:1px solid rgba(255,255,255,.20);
    text-decoration:none;
    font-size:12.5px;font-weight:800;
    box-shadow:0 14px 32px -10px rgba(15,47,117,.45), inset 0 1px 0 rgba(255,255,255,.12);
    transition:all .28s var(--pjmc-ease);
}
.map-open-btn:hover{
    color:#fff;
    transform:translateY(-3px);
    box-shadow:0 22px 46px -12px rgba(15,47,117,.55), inset 0 1px 0 rgba(255,255,255,.16);
}

/* =========================================================
   FOOTER
   ========================================================= */
.footer{
    position:relative;
    padding:66px 0 30px;
    color:#cbd5e1;
    background:linear-gradient(180deg,#0a0f1e 0%,#1e1b4b 100%);
    overflow:hidden;
}
.footer::before{
    content:"";position:absolute;
    inset:0;
    background:var(--pjmc-grad-mesh-2);
    pointer-events:none;
    opacity:.6;
}
.footer .container{position:relative;z-index:1;text-align:center}
.footer h2{
    margin:0 0 10px;
    color:#fff;
    font-size:clamp(20px,2.4vw,28px);
    font-weight:900;
    letter-spacing:-.02em;
}
.footer > .container > p{
    max-width:620px;
    margin:0 auto 26px;
    color:#94a3b8;
    font-size:13.5px;
    line-height:1.7;
}
.footer-social{
    display:flex;flex-wrap:wrap;justify-content:center;
    align-items:center;gap:12px;
    margin:0 auto 26px;
}
.footer-social a{
    display:grid;place-items:center;
    width:48px;height:48px;
    border-radius:15px;
    color:#cbd5e1;
    background:rgba(255,255,255,.06);
    border:1px solid rgba(255,255,255,.10);
    font-size:17px;
    transition:all .28s var(--pjmc-ease);
}
.footer-social a:hover{
    color:#fff;
    background:var(--pjmc-grad-indigo);
    border-color:transparent;
    transform:translateY(-4px);
    box-shadow:var(--pjmc-shadow-glow-indigo);
}
.footer .copyright{
    margin:0;
    padding-top:22px;
    border-top:1px solid rgba(255,255,255,.08);
    color:#64748b;
    font-size:11.5px;
    font-weight:600;
}

/* =========================================================
   FLOATING WHATSAPP
   ========================================================= */
.pj-whatsapp-float{
    position:fixed;
    right:20px;bottom:88px;
    z-index:9990;
    width:60px;height:60px;
    display:grid;place-items:center;
    border-radius:50%;
    color:#fff;
    background:linear-gradient(135deg,#25d366,#128c7e);
    box-shadow:0 16px 34px -10px rgba(37,211,102,.55), inset 0 1px 0 rgba(255,255,255,.22);
    text-decoration:none;
    font-size:26px;
    transition:all .28s var(--pjmc-ease-spring);
    animation:pjmcWhatsappPulse 2.4s ease-in-out infinite;
}
@keyframes pjmcWhatsappPulse{
    0%,100%{box-shadow:0 16px 34px -10px rgba(37,211,102,.55), 0 0 0 0 rgba(37,211,102,.35)}
    50%{box-shadow:0 16px 34px -10px rgba(37,211,102,.55), 0 0 0 14px rgba(37,211,102,0)}
}
.pj-whatsapp-float:hover{
    color:#fff;
    transform:translateY(-5px) scale(1.05);
}
.pj-whatsapp-float span{
    position:absolute;
    right:74px;
    white-space:nowrap;
    padding:9px 14px;
    border-radius:var(--pjmc-radius-sm);
    color:#fff;
    background:#0a0f1e;
    font-size:12px;font-weight:700;
    opacity:0;pointer-events:none;
    transform:translateX(10px);
    transition:all .24s var(--pjmc-ease);
    box-shadow:var(--pjmc-shadow-md);
}
.pj-whatsapp-float:hover span{
    opacity:1;
    transform:translateX(0);
}

/* =========================================================
   BACK TO TOP
   ========================================================= */
.back-to-top{
    position:fixed;
    right:20px;bottom:22px;
    z-index:9989;
    width:52px;height:52px;
    display:grid;place-items:center;
    border-radius:15px;
    color:#fff;
    background:var(--pjmc-grad-indigo);
    box-shadow:var(--pjmc-shadow-glow-indigo);
    font-size:17px;
    opacity:0;visibility:hidden;
    transform:translateY(20px);
    transition:all .3s var(--pjmc-ease);
}
.back-to-top.show{
    opacity:1;visibility:visible;
    transform:translateY(0);
}
.back-to-top:hover{
    color:#fff;
    transform:translateY(-4px);
    box-shadow:0 28px 58px -14px rgba(79,70,229,.6);
}

/* =========================================================
   ADMISSION POPUP
   ========================================================= */
.popup{
    position:fixed;inset:0;
    z-index:9998;
    display:none;
    align-items:center;justify-content:center;
    padding:20px;
    background:rgba(10,15,30,.72);
    backdrop-filter:blur(14px);
    -webkit-backdrop-filter:blur(14px);
}
.popup-content{
    position:relative;
    width:min(560px,100%);
    padding:42px 34px 34px;
    border-radius:var(--pjmc-radius-xl);
    background:linear-gradient(160deg,#fff,#faf5ff);
    box-shadow:var(--pjmc-shadow-xl);
    text-align:center;
    animation:pjmcPopupIn .4s var(--pjmc-ease-spring) both;
}
@keyframes pjmcPopupIn{
    from{opacity:0;transform:translateY(28px) scale(.94)}
    to{opacity:1;transform:none}
}
.popup-content::before{
    content:"";position:absolute;
    inset:0;
    border-radius:var(--pjmc-radius-xl);
    padding:2px;
    background:linear-gradient(135deg,#4f46e5,#ec4899,#f59e0b);
    -webkit-mask:linear-gradient(#fff 0 0) content-box, linear-gradient(#fff 0 0);
    -webkit-mask-composite:xor;
    mask-composite:exclude;
    pointer-events:none;
}
.popup-close{
    position:absolute;
    top:14px;right:16px;
    width:40px;height:40px;
    display:grid;place-items:center;
    border:1px solid var(--pjmc-line-2);
    border-radius:var(--pjmc-radius-sm);
    background:#fff;
    color:var(--pjmc-slate-700);
    font-size:22px;line-height:1;
    cursor:pointer;
    transition:all .22s var(--pjmc-ease);
}
.popup-close:hover{
    background:var(--pjmc-rose-500);
    color:#fff;
    border-color:var(--pjmc-rose-500);
    transform:rotate(90deg);
}
.popup-icon{
    font-size:52px;
    line-height:1;
    margin-bottom:14px;
    animation:pjmcFloat 2.4s ease-in-out infinite alternate;
}
.popup-badge{
    display:inline-flex;align-items:center;gap:7px;
    padding:7px 13px;
    border-radius:var(--pjmc-radius-pill);
    color:#b45309;
    background:#fef3c7;
    border:1px solid #fde68a;
    font-size:10.5px;font-weight:800;letter-spacing:.10em;
}
.popup-badge i{color:#dc2626}
.popup-content h2{
    margin:18px 0 12px;
    font-size:clamp(22px,3vw,30px);
    font-weight:900;
    color:var(--pjmc-ink);
    letter-spacing:-.025em;
    line-height:1.18;
}
.popup-content p{
    margin:0 0 24px;
    color:var(--pjmc-ink-muted);
    font-size:14px;
    line-height:1.7;
}
.popup-btn{
    display:inline-flex;align-items:center;justify-content:center;
    gap:10px;
    min-height:52px;
    padding:14px 28px;
    border-radius:var(--pjmc-radius-md);
    color:#fff;
    background:var(--pjmc-grad-indigo);
    font-size:13.5px;font-weight:800;
    box-shadow:var(--pjmc-shadow-glow-indigo);
    transition:all .28s var(--pjmc-ease);
}
.popup-btn:hover{
    color:#fff;
    transform:translateY(-3px);
    box-shadow:0 32px 62px -16px rgba(79,70,229,.6);
}

/* =========================================================
   LANGUAGE SELECTOR
   ========================================================= */
.pj-language-overlay{
    position:fixed;inset:0;
    z-index:100000;
    display:none;
    align-items:center;justify-content:center;
    padding:16px;
    background:rgba(10,15,30,.75);
    backdrop-filter:blur(14px);
    -webkit-backdrop-filter:blur(14px);
}
.pj-language-overlay.show{display:flex;animation:pjmcFadeIn .24s var(--pjmc-ease)}
@keyframes pjmcFadeIn{from{opacity:0}to{opacity:1}}
.pj-language-modal{
    width:min(480px,100%);
    padding:28px;
    border-radius:var(--pjmc-radius-xl);
    background:#fff;
    box-shadow:var(--pjmc-shadow-xl);
    animation:pjmcPopupIn .32s var(--pjmc-ease-spring) both;
}
.pj-language-top{display:flex;align-items:center;gap:14px}
.pj-language-badge{
    width:58px;height:58px;
    display:grid;place-items:center;
    border-radius:18px;
    color:#4f46e5;
    background:var(--pjmc-indigo-50);
    font-size:25px;
    box-shadow:0 12px 28px -8px rgba(79,70,229,.22);
}
.pj-language-modal h2{
    margin:18px 0 6px;
    color:var(--pjmc-ink);
    font-size:26px;
    font-weight:900;
    letter-spacing:-.02em;
}
.pj-language-modal > p{
    margin:0 0 20px;
    color:var(--pjmc-ink-muted);
    font-size:13px;
    line-height:1.65;
}
.pj-language-options{display:grid;gap:10px}
.pj-language-option{
    width:100%;
    min-height:70px;
    display:flex;align-items:center;gap:14px;
    padding:13px 16px;
    border:1.5px solid var(--pjmc-line-2);
    border-radius:var(--pjmc-radius-md);
    background:#fff;
    cursor:pointer;
    text-align:left;
    transition:all .24s var(--pjmc-ease);
}
.pj-language-option:hover{
    transform:translateY(-2px);
    border-color:var(--pjmc-indigo-300);
    box-shadow:var(--pjmc-shadow-md);
}
.pj-language-option.selected{
    border-color:var(--pjmc-indigo-600);
    background:var(--pjmc-indigo-50);
    box-shadow:0 0 0 4px rgba(79,70,229,.10);
}
.pj-language-flag{
    width:46px;height:46px;
    display:grid;place-items:center;
    flex:0 0 46px;
    border-radius:14px;
    background:#f8fafc;
    font-size:24px;
}
.pj-language-name{min-width:0;flex:1}
.pj-language-name strong{
    display:block;
    color:var(--pjmc-ink);
    font-size:14px;
    font-weight:800;
}
.pj-language-name small{
    display:block;
    margin-top:3px;
    color:var(--pjmc-ink-muted);
    font-size:11px;
    font-weight:600;
}
.pj-language-check{
    width:28px;height:28px;
    display:grid;place-items:center;
    border:2px solid var(--pjmc-line-3);
    border-radius:9px;
    color:transparent;
    font-size:12px;
    transition:all .22s var(--pjmc-ease);
}
.pj-language-option.selected .pj-language-check{
    border-color:var(--pjmc-indigo-600);
    color:#fff;
    background:var(--pjmc-grad-indigo);
}
.pj-language-default{
    display:flex;align-items:flex-start;gap:12px;
    margin-top:20px;
    padding:14px 16px;
    border-radius:var(--pjmc-radius-md);
    color:var(--pjmc-ink-soft);
    background:#f8fafc;
    font-size:11.5px;
    line-height:1.55;
}
.pj-language-default input{
    width:20px;height:20px;
    margin:1px 0 0;
    flex:0 0 20px;
    accent-color:var(--pjmc-indigo-600);
    cursor:pointer;
}
.pj-language-continue{
    width:100%;
    min-height:52px;
    margin-top:16px;
    border:0;
    border-radius:var(--pjmc-radius-md);
    color:#fff;
    background:var(--pjmc-grad-indigo);
    font-family:inherit;
    font-size:13.5px;
    font-weight:800;
    cursor:pointer;
    box-shadow:var(--pjmc-shadow-glow-indigo);
    transition:all .26s var(--pjmc-ease);
}
.pj-language-continue:hover{
    transform:translateY(-2px);
    box-shadow:0 32px 62px -16px rgba(79,70,229,.6);
}
body.pj-language-open{overflow:hidden}

/* =========================================================
   AUTH MODAL
   ========================================================= */
.pj-auth-modal{
    position:fixed;inset:0;
    z-index:100000;
    display:flex;align-items:center;justify-content:center;
    padding:20px;
    opacity:0;visibility:hidden;pointer-events:none;
    transition:opacity .3s var(--pjmc-ease), visibility .3s var(--pjmc-ease);
}
.pj-auth-modal.show{opacity:1;visibility:visible;pointer-events:auto}
.pj-auth-backdrop{
    position:absolute;inset:0;
    background:rgba(10,15,30,.72);
    backdrop-filter:blur(14px);
    -webkit-backdrop-filter:blur(14px);
}
.pj-auth-card{
    position:relative;
    width:min(500px,100%);
    max-height:min(760px,calc(100vh - 40px));
    overflow:auto;
    padding:34px;
    border:1px solid rgba(255,255,255,.18);
    border-radius:var(--pjmc-radius-xl);
    background:linear-gradient(155deg,rgba(255,255,255,.99),rgba(250,245,255,.97));
    box-shadow:var(--pjmc-shadow-xl);
    transform:translateY(28px) scale(.96);
    transition:transform .38s var(--pjmc-ease-spring);
}
.pj-auth-modal.show .pj-auth-card{transform:none}
.pj-auth-card::-webkit-scrollbar{width:5px}
.pj-auth-card::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:99px}
.pj-auth-close{
    position:absolute;top:18px;right:18px;
    width:44px;height:44px;
    display:grid;place-items:center;
    border:1px solid var(--pjmc-line-2);
    border-radius:var(--pjmc-radius-sm);
    background:#fff;
    color:var(--pjmc-slate-700);
    cursor:pointer;font-size:17px;
    transition:all .24s var(--pjmc-ease);
    z-index:3;
}
.pj-auth-close:hover{
    background:var(--pjmc-slate-900);color:#fff;
    transform:rotate(90deg);
}
.pj-auth-glow{
    position:absolute;
    border-radius:50%;
    pointer-events:none;
    filter:blur(2px);
}
.pj-auth-glow-one{
    width:200px;height:200px;
    right:-90px;top:-90px;
    background:radial-gradient(circle,rgba(79,70,229,.22),transparent 65%);
}
.pj-auth-glow-two{
    width:160px;height:160px;
    left:-70px;bottom:-80px;
    background:radial-gradient(circle,rgba(236,72,153,.16),transparent 65%);
}
.pj-auth-brand{
    position:relative;z-index:1;
    display:flex;align-items:center;gap:14px;
    padding-right:50px;
}
.pj-auth-brand-icon{
    width:58px;height:58px;
    display:grid;place-items:center;
    border-radius:19px;
    color:#fff;
    background:var(--pjmc-grad-indigo);
    box-shadow:var(--pjmc-shadow-glow-indigo);
    font-size:23px;
}
.pj-auth-brand span{
    display:block;margin-bottom:4px;
    color:var(--pjmc-indigo-600);
    font-size:10px;font-weight:800;letter-spacing:.14em;
}
.pj-auth-brand strong{
    display:block;color:var(--pjmc-ink);
    font-size:24px;font-weight:900;letter-spacing:-.02em;
}
.pj-auth-subtitle{
    position:relative;z-index:1;
    margin:12px 0 22px 72px;
    color:var(--pjmc-ink-muted);
    font-size:13px;
}
.pj-auth-options{
    position:relative;z-index:1;
    display:grid;gap:11px;
}
.pj-auth-option{
    display:flex;align-items:center;gap:14px;
    min-height:78px;
    padding:14px 16px;
    border:1px solid var(--pjmc-line-2);
    border-radius:var(--pjmc-radius-md);
    color:var(--pjmc-ink);
    background:rgba(255,255,255,.9);
    text-decoration:none;
    box-shadow:var(--pjmc-shadow-xs);
    transition:all .26s var(--pjmc-ease);
}
.pj-auth-option:hover{
    color:var(--pjmc-ink);
    transform:translateX(5px);
    border-color:var(--pjmc-indigo-300);
    background:#fff;
    box-shadow:var(--pjmc-shadow-md);
}
.pj-auth-option-icon{
    flex:0 0 50px;
    width:50px;height:50px;
    display:grid;place-items:center;
    border-radius:15px;
    color:#4f46e5;
    background:var(--pjmc-indigo-50);
    font-size:19px;
}
.pj-auth-admin .pj-auth-option-icon{color:#7c3aed;background:#f5f3ff}
.pj-auth-signup .pj-auth-option-icon{color:#059669;background:#ecfdf5}
.pj-auth-app .pj-auth-option-icon{color:#ea580c;background:#fff7ed}
.pj-auth-option-text{min-width:0;flex:1}
.pj-auth-option-text strong{
    display:block;
    font-size:14px;font-weight:800;
}
.pj-auth-option-text small{
    display:block;
    margin-top:4px;
    color:var(--pjmc-ink-muted);
    font-size:11.5px;
}
.pj-auth-arrow{
    color:var(--pjmc-ink-light);
    font-size:13px;
    transition:all .22s var(--pjmc-ease);
}
.pj-auth-option:hover .pj-auth-arrow{
    color:var(--pjmc-indigo-600);
    transform:translateX(3px);
}
.pj-auth-footer{
    position:relative;z-index:1;
    display:flex;align-items:center;justify-content:center;
    gap:8px;
    margin-top:22px;
    color:var(--pjmc-ink-light);
    font-size:11px;
    font-weight:700;
}
.pj-auth-footer i{color:var(--pjmc-emerald-500)}

/* =========================================================
   RESPONSIVE
   ========================================================= */
@media (max-width:991px){
    section{padding:64px 0}
    .portal-grid{grid-template-columns:repeat(2,1fr)}
    .why-grid{grid-template-columns:repeat(2,1fr)}
    .review-grid{grid-template-columns:repeat(2,1fr)}
    .contact-grid{grid-template-columns:1fr}
    .pj-app-card{grid-template-columns:1fr;padding:32px}
    .pj-app-visual{order:-1;min-height:220px}
    .pj-courses-head, .pj-results-modal-header, .pj-gallery-head, .pj-student-art-head{padding-right:60px}
    .pj-course-list{grid-template-columns:1fr}
    .pj-results-modal-grid{grid-template-columns:repeat(2,1fr)}
    .portal-shell{padding:36px 24px}
    .navbar{
        position:fixed;top:0;right:-340px;
        width:320px;height:100vh;
        background:#fff;
        box-shadow:-20px 0 60px -20px rgba(0,0,0,.20);
        padding:96px 22px 22px;
        transition:right .32s var(--pjmc-ease);
        z-index:99;
        overflow-y:auto;
    }
    .navbar.active{right:0}
    .navbar ul{
        flex-direction:column;
        align-items:stretch;
        gap:6px;
    }
    .navbar ul a{
        padding:14px 18px;
        font-size:14px;
        border-radius:var(--pjmc-radius-md);
    }
    .menu-btn{display:inline-flex}
    .pj-header-auth span{display:none}
    .pj-header-auth{
        width:44px;min-width:44px;height:44px;
        padding:0;border-radius:var(--pjmc-radius-sm);
    }
    .pj-language-trigger span{display:none}
    .pj-language-trigger{
        width:44px;min-width:44px;height:44px;
        padding:0;border-radius:var(--pjmc-radius-sm);
        justify-content:center;
    }
}

@media (max-width:767px){
    html{scroll-padding-top:70px}
    section{padding:52px 0}
    .container{width:94%}
    .top-bar{padding:7px 0;font-size:11px}
    .top-bar .container{gap:8px}
    .top-left,.top-right{gap:14px}
    .top-right span:nth-child(2){display:none}

    .header .container{min-height:66px;gap:8px}
    .logo img{width:44px;height:44px;border-radius:11px}
    .logo h2{font-size:13.5px;line-height:1.12;
        display:-webkit-box;-webkit-line-clamp:2;
        -webkit-box-orient:vertical;overflow:hidden;}
    .logo p{display:none}
    .pj-header-auth{width:42px;min-width:42px;height:42px;flex:0 0 42px}
    .pj-header-auth i{font-size:15px}
    .menu-btn{width:42px;height:42px;flex:0 0 42px}
    .pj-language-trigger{width:42px;min-width:42px;height:42px}

    .section-title{margin-bottom:32px}
    .section-title h2{font-size:26px}
    .section-title p{font-size:13.5px}

    .pj-clean-hero .hero-slider{
        height:56.25vw !important;
        min-height:0 !important;
        max-height:none !important;
        aspect-ratio:16/9;
    }
    .pj-clean-hero .pj-hero-dots{bottom:10px;padding:6px 11px;gap:6px}
    .pj-hero-dot{width:6px;height:6px}
    .pj-hero-dot.active{width:20px}
    .pj-hero-nav{width:40px !important;height:40px !important;font-size:13px !important}
    .pj-hero-prev{left:10px !important}
    .pj-hero-next{right:10px !important}

    .admission-strip{padding:12px 0}
    .admission-btn{padding:10px 20px;font-size:11.5px}

    .notice-bar marquee{font-size:12.5px}

    .pj-app-download{padding:52px 0}
    .pj-app-card{padding:24px;border-radius:26px;gap:22px}
    .pj-app-copy h2{font-size:24px}
    .pj-app-copy p{font-size:12.5px}
    .pj-app-points{gap:8px}
    .pj-app-point{font-size:10px;padding:7px 11px}
    .pj-app-phone{width:135px;height:228px}

    #courses,#results,#gallery{padding-top:26px !important;padding-bottom:26px !important}
    .pj-course-master,
    .pj-gallery-master,
    .pj-student-art-master{
        grid-template-columns:64px 1fr;gap:14px;
        min-height:0;padding:22px 18px;
        border-radius:24px;
    }
    .pj-course-master::before,
    .pj-gallery-master::before,
    .pj-student-art-master::before{border-radius:20px}
    .pj-course-master-icon,
    .pj-gallery-master-icon,
    .pj-student-art-master-icon{
        width:64px;height:64px;border-radius:19px;font-size:26px;
    }
    .pj-course-master-copy strong,
    .pj-gallery-master-copy strong,
    .pj-student-art-master-copy strong{font-size:20px}
    .pj-course-master-copy small,
    .pj-gallery-master-copy small,
    .pj-student-art-master-copy small{font-size:10.5px}
    .pj-course-master-action,
    .pj-gallery-master-action,
    .pj-student-art-master-action{
        grid-column:1/-1;width:100%;
        justify-content:center;
        min-width:0;min-height:48px;padding:12px;
        font-size:12px;
    }

    .pj-results-master-inner{
        grid-template-columns:1fr;gap:14px;
        padding:22px 18px;border-radius:20px;
    }
    .pj-results-trophy{width:64px;height:64px;border-radius:19px;font-size:27px}
    .pj-results-master-copy h3{font-size:22px}
    .pj-results-master-copy p{font-size:12px}
    .pj-results-points{gap:8px 14px}
    .pj-results-points span{font-size:10.5px}
    .pj-results-view-btn{grid-column:1/-1;width:100%;min-height:48px}

    .pj-courses-modal, .pj-results-modal, .pj-gallery-modal,
    .pj-student-art-modal, .pj-auth-modal{padding:8px;align-items:flex-end}
    .pj-courses-dialog, .pj-results-modal-box, .pj-gallery-dialog,
    .pj-student-art-dialog, .pj-auth-card{
        width:100%;max-height:94vh;
        padding:22px 14px 16px;
        border-radius:26px 26px 16px 16px;
    }
    .pj-courses-head, .pj-results-modal-header,
    .pj-gallery-head, .pj-student-art-head{gap:11px;margin-bottom:16px}
    .pj-courses-head-icon, .pj-results-modal-icon,
    .pj-gallery-head-icon, .pj-student-art-head-icon{
        width:52px;height:52px;flex-basis:52px;border-radius:16px;font-size:22px;
    }
    .pj-courses-head h3, .pj-results-modal-header h3,
    .pj-gallery-head h3, .pj-student-art-head h3{font-size:20px}
    .pj-courses-close, .pj-results-modal-close,
    .pj-gallery-close, .pj-student-art-close,
    .pj-auth-close{width:40px;height:40px;top:12px;right:12px}
    .pj-course-list{grid-template-columns:1fr}
    .pj-results-modal-grid{grid-template-columns:repeat(2,1fr);gap:11px}
    .pj-result-modal-info{padding:11px;gap:9px}
    .pj-result-medal{width:34px;height:34px;flex-basis:34px;border-radius:10px;font-size:14px}
    .pj-result-modal-info h4{font-size:12.5px}
    .pj-result-modal-info p{font-size:10px}
    .pj-result-percent{padding:6px 10px;font-size:11px}

    .pj-gallery-viewer, .pj-student-art-viewer{
        height:56vh;min-height:300px;border-radius:18px;
    }
    .pj-gallery-nav, .pj-student-art-nav{width:42px;height:42px;font-size:14px}
    .pj-gallery-prev, .pj-student-art-prev{left:10px}
    .pj-gallery-next, .pj-student-art-next{right:10px}
    .pj-gallery-thumbs-wrap{padding:0 38px}
    .pj-gallery-thumb{width:66px;height:50px;flex:0 0 66px}
    .pj-gallery-thumb-scroll{width:30px;height:30px}

    .pj-student-art-info-grid{grid-template-columns:1fr}
    .pj-student-art-note-card{grid-column:auto}
    .pj-student-art-profile img{width:46px;height:46px;flex-basis:46px;border-radius:13px}

    .student-portal{padding:52px 0}
    .portal-shell{padding:26px 18px;border-radius:26px}
    .portal-heading h2{font-size:22px}
    .portal-heading p{font-size:12.5px}
    .portal-grid{grid-template-columns:1fr;gap:12px}
    .portal-card{min-height:82px;padding:16px;border-radius:18px}
    .portal-icon{width:48px;height:48px;flex-basis:48px;border-radius:14px;font-size:19px}
    .portal-card strong{font-size:14px}
    .portal-card small{font-size:10.5px}

    .why-us{padding:52px 0}
    .why-grid{grid-template-columns:1fr;gap:12px}
    .why-card{padding:22px 18px;border-radius:20px}
    .why-card i{width:54px;height:54px;border-radius:17px;font-size:21px;margin-bottom:14px}
    .why-card h3{font-size:16px}
    .why-card p{font-size:12.5px}

    .reviews{padding:52px 0}
    .review-grid{grid-template-columns:1fr;gap:12px}
    .review-card{padding:20px}
    .review-avatar{width:52px;height:52px;flex-basis:52px}
    .reviews-actions{flex-direction:column;width:100%;gap:10px}
    .reviews-view-more, .review-write-btn{width:100%}

    #contact{padding:52px 0 !important}
    .contact-grid{gap:16px}
    .contact-info{padding:26px 18px;border-radius:26px}
    .contact-info h3{font-size:22px;margin:14px 0 20px}
    .contact-row{min-height:64px;padding:11px 12px;border-radius:16px;gap:11px}
    .contact-row-icon{width:42px;height:42px;flex-basis:42px;border-radius:13px;font-size:16px}
    .contact-row strong{font-size:11.5px}
    .contact-row small{font-size:10.5px}
    .contact-actions{grid-template-columns:1fr;gap:10px;margin-top:16px}
    .contact-call, .contact-whatsapp{min-height:48px;font-size:12px}
    .contact-map iframe{min-height:280px;border-radius:20px !important}
    .map-open-btn{min-height:46px;font-size:11.5px}

    .footer{padding:52px 0 24px}
    .footer-social{gap:10px;flex-wrap:wrap}
    .footer-social a{width:44px;height:44px;border-radius:13px;font-size:16px}

    .pj-whatsapp-float{right:14px;bottom:78px;width:54px;height:54px;font-size:24px}
    .pj-whatsapp-float span{display:none}
    .back-to-top{right:14px;bottom:14px;width:46px;height:46px;font-size:15px}

    .popup-content{padding:30px 20px 22px;border-radius:24px}
    .popup-content h2{font-size:22px}
    .popup-content p{font-size:13px}

    .pj-language-modal{padding:22px;border-radius:24px}
    .pj-language-modal h2{font-size:22px}

    .pj-auth-card{padding:26px 18px 20px}
    .pj-auth-brand strong{font-size:21px}
    .pj-auth-subtitle{margin-left:72px;margin-bottom:18px;font-size:12px}
    .pj-auth-option{min-height:72px;padding:12px 13px;border-radius:18px}
    .pj-auth-option-icon{width:44px;height:44px;flex-basis:44px;border-radius:13px;font-size:17px}
    .pj-auth-option-text strong{font-size:13px}
    .pj-auth-option-text small{font-size:10.5px}
}

@media (max-width:400px){
    .pj-results-modal-grid{grid-template-columns:1fr}
    .logo h2{font-size:12.5px}
    .pj-course-master-copy strong,
    .pj-gallery-master-copy strong,
    .pj-student-art-master-copy strong{font-size:18px}
    .pj-results-master-copy h3{font-size:20px}
}

@media (prefers-reduced-motion:reduce){
    *,
    *::before,
    *::after{
        animation-duration:.001ms !important;
        animation-iteration-count:1 !important;
        transition-duration:.001ms !important;
    }
    html{scroll-behavior:auto}
}
</style>

</head>
<body>

<!-- =========================================================
     LANGUAGE SELECTOR
========================================================= -->
<div class="pj-language-overlay" id="pjLanguageOverlay" aria-hidden="true">
    <div class="pj-language-modal" role="dialog" aria-modal="true" aria-labelledby="pjLanguageTitle">
        <div class="pj-language-top">
            <span class="pj-language-badge"><i class="fa-solid fa-language"></i></span>
        </div>
        <h2 id="pjLanguageTitle">अपनी भाषा चुनें</h2>
        <p id="pjLanguageSubtitle">अपनी पसंद की भाषा चुनकर PJMC website देखें।</p>

        <div class="pj-language-options" id="pjLanguageOptions">
            <button type="button" class="pj-language-option" data-language="hi">
                <span class="pj-language-flag">🇮🇳</span>
                <span class="pj-language-name">
                    <strong>हिन्दी</strong>
                    <small>हिन्दी में वेबसाइट देखें</small>
                </span>
                <span class="pj-language-check"><i class="fa-solid fa-check"></i></span>
            </button>
            <button type="button" class="pj-language-option" data-language="en">
                <span class="pj-language-flag">🇬🇧</span>
                <span class="pj-language-name">
                    <strong>English</strong>
                    <small>View the website in English</small>
                </span>
                <span class="pj-language-check"><i class="fa-solid fa-check"></i></span>
            </button>
            <button type="button" class="pj-language-option" data-language="mai">
                <span class="pj-language-flag">🌿</span>
                <span class="pj-language-name">
                    <strong>मैथिली</strong>
                    <small>अपन मिठास संग वेबसाइट देखू 😄</small>
                </span>
                <span class="pj-language-check"><i class="fa-solid fa-check"></i></span>
            </button>
        </div>

        <label class="pj-language-default">
            <input type="checkbox" id="pjLanguageRemember">
            <span id="pjLanguageRememberText">
                <strong>इस भाषा को default बनाएं</strong><br>
                Tick नहीं करेंगे तो अगली बार website खुलने पर भाषा फिर पूछी जाएगी।
            </span>
        </label>

        <button type="button" class="pj-language-continue" id="pjLanguageContinue">Continue</button>
    </div>
</div>

<!-- =====================================================
     TOP BAR
     ===================================================== -->
<div class="top-bar">
    <div class="container">
        <div class="top-left">
            <a href="<?php echo $phoneLink; ?>">
                <i class="fa-solid fa-phone"></i> +91 9117921793
            </a>
            <a href="<?php echo $whatsappLink; ?>" target="_blank" rel="noopener">
                <i class="fab fa-whatsapp"></i> WhatsApp
            </a>
        </div>
        <div class="top-right">
            <span><i class="fa-solid fa-location-dot"></i> Sukhpur, Supaul, Bihar</span>
            <span><i class="fa-regular fa-clock"></i> 06:00 AM - 08:00 PM</span>
        </div>
    </div>
</div>

<!-- =====================================================
     HEADER
     ===================================================== -->
<header class="header">
    <div class="container">
        <a href="index.php" class="logo">
            <img src="assets/images/logo.png" alt="Pawan Jha Mathematics Classes Logo">
            <div>
                <h2><?php echo htmlspecialchars($homepageTitle, ENT_QUOTES, 'UTF-8'); ?></h2>
                <p><?php echo htmlspecialchars($homepageSubtitle, ENT_QUOTES, 'UTF-8'); ?></p>
            </div>
        </a>

        <nav class="navbar" id="mainNavbar">
            <ul>
                <li><a href="#home" data-i18n="nav_home">Home</a></li>
                <li><a href="#about" data-i18n="nav_about">About</a></li>
                <li><a href="#courses" data-i18n="nav_courses">Courses</a></li>
                <li><a href="#results" data-i18n="nav_results">Results</a></li>
                <li><a href="#gallery" data-i18n="nav_gallery">Gallery</a></li>
                <li><a href="#contact" data-i18n="nav_contact">Contact</a></li>
            </ul>
        </nav>

        <button class="pj-header-auth" id="pjHeaderAuth" type="button" aria-haspopup="dialog" aria-controls="pjAuthModal">
            <i class="fa-solid fa-user-lock"></i>
            <span>Login / Signup</span>
        </button>

        <div class="pj-language-bar pj-header-language">
            <button type="button" class="pj-language-trigger" id="pjLanguageTrigger" aria-label="Change language">
                <i class="fa-solid fa-language"></i>
                <span id="pjLanguageTriggerText">Language</span>
            </button>
        </div>

        <button class="menu-btn" id="menuBtn" type="button" aria-label="Open Menu" aria-expanded="false">
            <i class="fa-solid fa-bars"></i>
        </button>
    </div>
</header>

<!-- =====================================================
     ADMISSION STRIP
     ===================================================== -->
<section class="admission-strip">
    <button class="admission-btn" id="admissionBtn" type="button">
        <i class="fa-solid fa-fire"></i>
        <?php echo htmlspecialchars(strtoupper($admissionTitle), ENT_QUOTES, 'UTF-8'); ?>
    </button>
</section>

<!-- =====================================================
     NOTICE
     ===================================================== -->
<div class="notice-bar">
    <marquee scrollamount="5">
        <?php if (!empty($homepageNotices)): ?>
            <?php foreach ($homepageNotices as $noticeIndex => $notice): ?>
                <span class="homepage-notice-item"><?php echo htmlspecialchars($notice['notice_text'], ENT_QUOTES, 'UTF-8'); ?></span>
                <?php if ($noticeIndex < count($homepageNotices) - 1): ?>
                    <span class="homepage-notice-separator">&nbsp;&nbsp; • &nbsp;&nbsp;</span>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php else: ?>
            <span class="homepage-notice-item"><?php echo htmlspecialchars($noticeText, ENT_QUOTES, 'UTF-8'); ?></span>
        <?php endif; ?>
    </marquee>
</div>

<!-- =====================================================
     HERO SLIDER
     ===================================================== -->
<section class="hero pj-clean-hero" id="home">
    <div class="hero-slider" aria-label="PJMC Promotional Slides">
        <?php if (count($heroSlides) > 1): ?>
            <button type="button" class="pj-hero-nav pj-hero-prev" aria-label="Previous slide" title="Previous slide">
                <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
            </button>
            <button type="button" class="pj-hero-nav pj-hero-next" aria-label="Next slide" title="Next slide">
                <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
            </button>
        <?php endif; ?>

        <?php if (!empty($heroSlides)): ?>
            <?php foreach ($heroSlides as $index => $slide): ?>
                <?php
                $slideImage = trim((string)($slide['image'] ?? ''));
                if ($slideImage === '') continue;
                $slideImageUrl = ltrim($slideImage, '/');
                ?>
                <div class="slide <?php echo $index === 0 ? 'active' : ''; ?>"
                     style="background-image:url('<?php echo htmlspecialchars($slideImageUrl, ENT_QUOTES, 'UTF-8'); ?>');"
                     role="img"
                     aria-label="<?php echo htmlspecialchars((string)($slide['title'] ?? 'PJMC'), ENT_QUOTES, 'UTF-8'); ?>"></div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="slide active"></div>
        <?php endif; ?>
    </div>

    <?php if (count($heroSlides) > 1): ?>
        <div class="pj-hero-dots" aria-label="Hero slide navigation">
            <?php foreach ($heroSlides as $index => $slide): ?>
                <button type="button"
                        class="pj-hero-dot <?php echo $index === 0 ? 'active' : ''; ?>"
                        data-slide="<?php echo (int)$index; ?>"
                        aria-label="Go to slide <?php echo (int)($index + 1); ?>"
                        aria-current="<?php echo $index === 0 ? 'true' : 'false'; ?>"></button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- =====================================================
     PJMC APP DOWNLOAD
     ===================================================== -->
<section id="pjmc-app-download" class="pj-app-download">
    <div class="container">
        <div class="pj-app-card">
            <div class="pj-app-copy">
                <span class="pj-app-badge">
                    <i class="fa-solid fa-sparkles"></i>
                    <span data-i18n="app_badge">NEW • PJMC STUDENT APP</span>
                </span>
                <h2>
                    <span data-i18n="app_download_title">Download PJMC Student App</span>
                </h2>
                <p>
                    <span data-i18n="app_download_desc">
                        पढ़ाई, टेस्ट, होमवर्क, फीस, नोटिस और रिजल्ट — सब कुछ आपके मोबाइल में।
                    </span>
                </p>

                <div class="pj-app-points">
                    <span class="pj-app-point"><i class="fa-solid fa-file-pen"></i><span data-i18n="app_point_tests">Online Tests</span></span>
                    <span class="pj-app-point"><i class="fa-solid fa-book-open"></i><span data-i18n="app_point_homework">Homework</span></span>
                    <span class="pj-app-point"><i class="fa-solid fa-wallet"></i><span data-i18n="app_point_fees">Fees</span></span>
                    <span class="pj-app-point"><i class="fa-solid fa-trophy"></i><span data-i18n="app_point_results">Results</span></span>
                </div>

                <?php if (trim($appDownloadLink) !== ''): ?>
                    <a href="<?php echo htmlspecialchars($appDownloadLink, ENT_QUOTES, 'UTF-8'); ?>"
                       class="pj-app-download-btn" target="_blank" rel="noopener">
                        <i class="fa-brands fa-android"></i>
                        <span data-i18n="app_download_button">DOWNLOAD APP</span>
                        <i class="fa-solid fa-arrow-down"></i>
                    </a>
                <?php else: ?>
                    <span class="pj-app-download-btn" style="cursor:default;opacity:.8;">
                        <i class="fa-brands fa-android"></i>
                        <span data-i18n="app_download_soon">APP DOWNLOAD SOON</span>
                    </span>
                <?php endif; ?>
            </div>

            <div class="pj-app-visual">
                <div class="pj-app-phone">
                    <div class="pj-app-screen">
                        <div class="pj-app-logo"><i class="fa-solid fa-graduation-cap"></i></div>
                        <strong data-i18n="app_brand">PJMC Student</strong>
                        <small>Learn • Practice • Grow</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- =====================================================
     COURSES
     ===================================================== -->
<section id="courses" class="courses">
    <div class="container">
        <div class="section-title">
            <span class="section-kicker"><span data-i18n="courses_kicker">OUR PROGRAMS</span></span>
            <h2><span data-i18n="courses_heading">📚 Courses Designed For Success</span></h2>
            <p data-i18n="courses_desc">सही Concept, नियमित Practice और बेहतर Result के लिए structured learning.</p>
        </div>

        <button type="button" class="pj-course-master" id="pjOpenCourses" aria-haspopup="dialog" aria-controls="pjCoursesModal">
            <span class="pj-course-shine"></span>
            <span class="pj-course-master-icon"><i class="fa-solid fa-graduation-cap"></i></span>
            <span class="pj-course-master-copy">
                <span class="pj-course-master-badge"><i class="fa-solid fa-sparkles"></i> <span data-i18n="courses_badge">PREMIUM LEARNING PROGRAMS</span></span>
                <strong data-i18n="explore_courses">Explore Our Courses</strong>
                <small data-i18n="courses_subtitle">Class 6–10 • NMMS • Navodaya • Concept Based Learning</small>
            </span>
            <span class="pj-course-master-action"><span data-i18n="view_all_courses">View All Courses</span> <i class="fa-solid fa-arrow-right"></i></span>
        </button>
    </div>
</section>

<!-- COURSES MODAL -->
<div class="pj-courses-modal" id="pjCoursesModal" aria-hidden="true">
    <div class="pj-courses-backdrop" data-pj-course-close></div>
    <div class="pj-courses-dialog" role="dialog" aria-modal="true" aria-labelledby="pjCoursesTitle">
        <button type="button" class="pj-courses-close" id="pjCloseCourses" aria-label="Close courses"><i class="fa-solid fa-xmark"></i></button>
        <div class="pj-courses-head">
            <div class="pj-courses-head-icon"><i class="fa-solid fa-graduation-cap"></i></div>
            <div>
                <span data-i18n="brand_upper">PAWAN JHA MATHEMATICS CLASSES</span>
                <h3 id="pjCoursesTitle">Explore Our Courses</h3>
                <p data-i18n="course_modal_desc">अपने लक्ष्य के अनुसार सही course चुनें।</p>
            </div>
        </div>
        <div class="pj-course-list">
<?php if (!empty($homepageCourses)): ?>
<?php foreach ($homepageCourses as $course): ?>
<?php
$courseIcon = trim((string)($course['icon'] ?? '')) ?: 'fa-solid fa-book-open';
$courseTag = trim((string)($course['course_tag'] ?? ''));
$courseTitle = trim((string)($course['title'] ?? '')) ?: 'Course';
$courseDescription = trim((string)($course['description'] ?? ''));
$courseButtonText = trim((string)($course['button_text'] ?? '')) ?: 'Learn More';
$courseButtonLink = trim((string)($course['button_link'] ?? '')) ?: 'student/signup.php';
$isFeatured = (int)($course['is_featured'] ?? 0) === 1;
?>
            <article class="pj-course-item<?php echo $isFeatured ? ' pj-course-featured' : ''; ?>">
                <?php if ($isFeatured): ?><div class="pj-featured-badge"><i class="fa-solid fa-star"></i> <span data-i18n="featured">Featured</span></div><?php endif; ?>
                <div class="pj-course-item-top">
                    <div class="pj-course-item-icon"><i class="<?php echo htmlspecialchars($courseIcon, ENT_QUOTES, 'UTF-8'); ?>"></i></div>
                    <?php if ($courseTag !== ''): ?><span class="pj-course-tag"><?php echo htmlspecialchars($courseTag, ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
                </div>
                <h4><?php echo nl2br(htmlspecialchars($courseTitle, ENT_QUOTES, 'UTF-8')); ?></h4>
                <?php if ($courseDescription !== ''): ?><p><?php echo nl2br(htmlspecialchars($courseDescription, ENT_QUOTES, 'UTF-8')); ?></p><?php endif; ?>
                <a href="<?php echo htmlspecialchars($courseButtonLink, ENT_QUOTES, 'UTF-8'); ?>" class="pj-course-btn">
                    <?php echo htmlspecialchars($courseButtonText, ENT_QUOTES, 'UTF-8'); ?> <i class="fa-solid fa-arrow-right"></i>
                </a>
            </article>
<?php endforeach; ?>
<?php else: ?>
            <div class="pj-course-empty">
                <i class="fa-solid fa-book-open"></i>
                <strong>Courses जल्द उपलब्ध होंगे</strong>
                <span>कृपया कुछ समय बाद फिर देखें।</span>
            </div>
<?php endif; ?>
        </div>
    </div>
</div>

<!-- =====================================================
     RESULTS
     ===================================================== -->
<section id="results" class="results pj-results-section">
    <div class="container">
        <div class="section-title">
            <span class="section-kicker"><span data-i18n="results_kicker">OUR ACHIEVEMENTS</span></span>
            <h2><span data-i18n="results_heading">🏆 Top Results</span></h2>
            <p data-i18n="brilliant_students">Brilliant Students Of Pawan Jha Mathematics Classes</p>
        </div>

        <div class="pj-results-master-card">
            <div class="pj-results-shine"></div>
            <div class="pj-results-glow pj-results-glow-one"></div>
            <div class="pj-results-glow pj-results-glow-two"></div>

            <div class="pj-results-master-inner">
                <div class="pj-results-trophy"><i class="fa-solid fa-trophy"></i></div>

                <div class="pj-results-master-copy">
                    <span class="pj-results-badge">
                        <i class="fa-solid fa-star"></i>
                        PROUD ACHIEVEMENTS
                    </span>
                    <h3 data-i18n="top_results_title">Our Students&#039; Top Results</h3>
                    <p>शानदार प्रदर्शन, मेहनत और लगातार बेहतर परिणाम — हमारे विद्यार्थियों की उपलब्धियाँ देखें।</p>
                    <div class="pj-results-points">
                        <span><i class="fa-solid fa-circle-check"></i> <span data-i18n="excellent_performance">Excellent Performance</span></span>
                        <span><i class="fa-solid fa-circle-check"></i> <span data-i18n="dedicated_students">Dedicated Students</span></span>
                        <span><i class="fa-solid fa-circle-check"></i> <span data-i18n="proud_achievements">Proud Achievements</span></span>
                    </div>
                </div>

                <button type="button" class="pj-results-view-btn" id="openResultsModal">
                    <span data-i18n="view_all_results">View All Results</span>
                    <i class="fa-solid fa-arrow-right"></i>
                </button>
            </div>
        </div>
    </div>
</section>

<!-- RESULTS MODAL -->
<div class="pj-results-modal" id="resultsModal" aria-hidden="true">
    <div class="pj-results-modal-overlay" id="resultsModalOverlay"></div>
    <div class="pj-results-modal-box" role="dialog" aria-modal="true" aria-labelledby="resultsModalTitle">
        <button type="button" class="pj-results-modal-close" id="closeResultsModal" aria-label="Close results">
            <i class="fa-solid fa-xmark"></i>
        </button>
        <div class="pj-results-modal-header">
            <div class="pj-results-modal-icon"><i class="fa-solid fa-trophy"></i></div>
            <div>
                <span>OUR ACHIEVEMENTS</span>
                <h3 id="resultsModalTitle">🏆 Top Results</h3>
                <p data-i18n="brilliant_students">Brilliant Students Of Pawan Jha Mathematics Classes</p>
            </div>
        </div>

        <div class="pj-results-modal-grid">
            <?php if (!empty($homepageResults)): ?>
                <?php foreach ($homepageResults as $result): ?>
                    <?php
                    $resultPhoto = trim((string)($result['photo'] ?? ''));
                    if ($resultPhoto === '') {
                        $resultPhoto = 'assets/images/default-student.png';
                    } elseif (strpos($resultPhoto, 'http://') !== 0 && strpos($resultPhoto, 'https://') !== 0) {
                        $resultPhoto = ltrim($resultPhoto, '/');
                    }
                    $resultFeatured = ((int)($result['is_featured'] ?? 0) === 1);
                    ?>
                    <article class="pj-result-modal-card <?php echo $resultFeatured ? 'is-featured' : ''; ?>">
                        <?php if ($resultFeatured): ?>
                            <span class="pj-result-featured-badge"><i class="fa-solid fa-star"></i> Featured</span>
                        <?php endif; ?>
                        <div class="pj-result-modal-image">
                            <img src="<?php echo htmlspecialchars($resultPhoto, ENT_QUOTES, 'UTF-8'); ?>"
                                 alt="<?php echo htmlspecialchars($result['student_name'] ?? 'Student', ENT_QUOTES, 'UTF-8'); ?>"
                                 loading="lazy"
                                 onerror="this.onerror=null;this.src='assets/images/default-student.png';">
                            <?php if ($result['percentage'] !== null && $result['percentage'] !== ''): ?>
                                <span class="pj-result-percent">
                                    <?php echo rtrim(rtrim(number_format((float)$result['percentage'], 2, '.', ''), '0'), '.'); ?>%
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="pj-result-modal-info">
                            <div class="pj-result-medal"><i class="fa-solid fa-medal"></i></div>
                            <div>
                                <h4><?php echo htmlspecialchars($result['student_name'] ?? 'Student', ENT_QUOTES, 'UTF-8'); ?></h4>
                                <p><?php echo htmlspecialchars($result['class_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?></p>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <article class="pj-result-modal-card">
                    <div class="pj-result-modal-image">
                        <img src="assets/images/student1.jpg" alt="Rajan Kumar">
                        <span class="pj-result-percent">93%</span>
                    </div>
                    <div class="pj-result-modal-info">
                        <div class="pj-result-medal"><i class="fa-solid fa-medal"></i></div>
                        <div><h4>Rajan Kumar</h4><p>Class 10</p></div>
                    </div>
                </article>
                <article class="pj-result-modal-card">
                    <div class="pj-result-modal-image">
                        <img src="assets/images/student2.jpg" alt="Bihari Vivek">
                        <span class="pj-result-percent">92%</span>
                    </div>
                    <div class="pj-result-modal-info">
                        <div class="pj-result-medal"><i class="fa-solid fa-medal"></i></div>
                        <div><h4>Bihari Vivek</h4><p>Class 9</p></div>
                    </div>
                </article>
                <article class="pj-result-modal-card">
                    <div class="pj-result-modal-image">
                        <img src="assets/images/student3.jpg" alt="Riya Bharti">
                        <span class="pj-result-percent">84%</span>
                    </div>
                    <div class="pj-result-modal-info">
                        <div class="pj-result-medal"><i class="fa-solid fa-medal"></i></div>
                        <div><h4>Riya Bharti</h4><p>Class 8</p></div>
                    </div>
                </article>
            <?php endif; ?>
        </div>

        <div class="pj-results-modal-footer">
            <i class="fa-solid fa-award"></i>
            मेहनत • परिणाम • सफलता
        </div>
    </div>
</div>

<!-- =====================================================
     GALLERY
     ===================================================== -->
<section id="gallery" class="gallery pj-gallery-section">
    <div class="container">
        <div class="section-title">
            <span class="section-kicker"><span data-i18n="gallery_kicker">OUR MOMENTS</span></span>
            <h2><span data-i18n="gallery_heading">📸 Gallery</span></h2>
            <p data-i18n="gallery_desc">Moments From Our Classes</p>
        </div>

        <div class="pj-gallery-source" aria-hidden="true">
<?php if (!empty($homepageGallery)): ?>
<?php foreach ($homepageGallery as $galleryItem): ?>
<?php
$galleryFile = trim((string)($galleryItem['image_name'] ?? ''));
if ($galleryFile === '') continue;
$galleryUrl = 'uploads/website-gallery/' . basename($galleryFile);
?>
            <img class="gallery-source-image" src="<?php echo htmlspecialchars($galleryUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="PJMC Website Gallery" loading="lazy">
<?php endforeach; ?>
<?php else: ?>
            <img class="gallery-source-image" src="assets/images/gallery1.jpg" alt="PJMC Gallery 1">
            <img class="gallery-source-image" src="assets/images/gallery2.jpg" alt="PJMC Gallery 2">
            <img class="gallery-source-image" src="assets/images/gallery3.jpg" alt="PJMC Gallery 3">
            <img class="gallery-source-image" src="assets/images/gallery4.jpg" alt="PJMC Gallery 4">
            <img class="gallery-source-image" src="assets/images/gallery5.jpg" alt="PJMC Gallery 5">
            <img class="gallery-source-image" src="assets/images/gallery6.jpg" alt="PJMC Gallery 6">
<?php endif; ?>
        </div>

        <button type="button" class="pj-gallery-master" id="pjOpenGallery" aria-haspopup="dialog" aria-controls="pjGalleryModal">
            <span class="pj-gallery-shine"></span>
            <span class="pj-gallery-master-icon"><i class="fa-solid fa-images"></i></span>
            <span class="pj-gallery-master-copy">
                <span class="pj-gallery-master-badge"><i class="fa-solid fa-camera"></i> <span data-i18n="gallery_badge">PJMC MEMORIES</span></span>
                <strong data-i18n="explore_gallery">Explore Our Gallery</strong>
                <small data-i18n="gallery_subtitle">Classes • Activities • Learning Moments • Memories</small>
            </span>
            <span class="pj-gallery-master-action">View Gallery <i class="fa-solid fa-arrow-right"></i></span>
        </button>
    </div>
</section>

<!-- GALLERY MODAL -->
<div class="pj-gallery-modal" id="pjGalleryModal" aria-hidden="true">
    <div class="pj-gallery-backdrop" data-pj-gallery-close></div>
    <div class="pj-gallery-dialog" role="dialog" aria-modal="true" aria-labelledby="pjGalleryTitle">
        <button type="button" class="pj-gallery-close" id="pjCloseGallery" aria-label="Close gallery"><i class="fa-solid fa-xmark"></i></button>
        <div class="pj-gallery-head">
            <div class="pj-gallery-head-icon"><i class="fa-solid fa-images"></i></div>
            <div>
                <span>PJMC MEMORIES</span>
                <h3 id="pjGalleryTitle" data-i18n="our_gallery">Our Gallery</h3>
                <p data-i18n="gallery_modal_desc">PJMC Student's</p>
            </div>
        </div>

        <div class="pj-gallery-viewer">
            <button type="button" class="pj-gallery-nav pj-gallery-prev" id="pjGalleryPrev" aria-label="Previous photo"><i class="fa-solid fa-chevron-left"></i></button>
            <div class="pj-gallery-stage" id="pjGalleryStage">
                <img id="pjGalleryMainImage" src="" alt="PJMC Gallery" draggable="false">
            </div>
            <button type="button" class="pj-gallery-nav pj-gallery-next" id="pjGalleryNext" aria-label="Next photo"><i class="fa-solid fa-chevron-right"></i></button>
            <div class="pj-gallery-counter" id="pjGalleryCounter">0 / 0</div>
        </div>

        <div class="pj-gallery-thumbs-wrap">
            <button type="button" class="pj-gallery-thumb-scroll pj-gallery-thumb-left" id="pjGalleryThumbLeft" aria-label="Scroll thumbnails left"><i class="fa-solid fa-chevron-left"></i></button>
            <div class="pj-gallery-thumbs" id="pjGalleryThumbs"></div>
            <button type="button" class="pj-gallery-thumb-scroll pj-gallery-thumb-right" id="pjGalleryThumbRight" aria-label="Scroll thumbnails right"><i class="fa-solid fa-chevron-right"></i></button>
        </div>

        <div class="pj-gallery-footer">
            <span><i class="fa-solid fa-hand-pointer"></i> Swipe to browse</span>
            <span><i class="fa-solid fa-images"></i> <b id="pjGalleryTotal">0</b> Photos</span>
        </div>
    </div>
</div>

<!-- =====================================================
     STUDENT ART
     ===================================================== -->
<section id="studentArt" class="pj-student-art-section">
    <div class="container">
        <div class="section-title">
            <span class="section-kicker"><span data-i18n="student_art_kicker">STUDENT CREATIVITY</span></span>
            <h2><span data-i18n="student_art_heading">Our Students' Art</span></h2>
            <p data-i18n="student_art_desc">Creativity, imagination and beautiful work by our students.</p>
        </div>

        <div class="pj-student-art-source" aria-hidden="true">
            <?php if (!empty($homepageStudentArt)): ?>
                <?php foreach ($homepageStudentArt as $art): ?>
                    <?php
                    $artFile = trim((string)($art['image_name'] ?? ''));
                    if ($artFile === '') continue;
                    $artUrl = 'uploads/student-art/' . basename($artFile);
                    $studentPhoto = trim((string)($art['photo'] ?? ''));
                    if ($studentPhoto === '') {
                        $studentPhotoUrl = 'assets/images/default-student.png';
                    } else {
                        $studentPhotoUrl = 'uploads/students/' . basename($studentPhoto);
                    }
                    ?>
                    <button type="button" class="pj-student-art-source-item"
                        data-image="<?php echo htmlspecialchars($artUrl, ENT_QUOTES, 'UTF-8'); ?>"
                        data-student-photo="<?php echo htmlspecialchars($studentPhotoUrl, ENT_QUOTES, 'UTF-8'); ?>"
                        data-student-name="<?php echo htmlspecialchars($art['student_name'] ?? 'Student', ENT_QUOTES, 'UTF-8'); ?>"
                        data-student-class="<?php echo htmlspecialchars(trim(($art['class'] ?? '') . (($art['section'] ?? '') !== '' ? ' • ' . $art['section'] : '')), ENT_QUOTES, 'UTF-8'); ?>"
                        data-title="<?php echo htmlspecialchars($art['title'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                        data-about="<?php echo htmlspecialchars($art['about_art'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                        data-inspiration="<?php echo htmlspecialchars($art['inspiration'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                        data-dream="<?php echo htmlspecialchars($art['dream'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                        data-note="<?php echo htmlspecialchars($art['student_note'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    </button>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <button type="button" class="pj-student-art-master" id="pjOpenStudentArt" aria-haspopup="dialog" aria-controls="pjStudentArtModal">
            <span class="pj-student-art-shine"></span>
            <span class="pj-student-art-glow-one"></span>
            <span class="pj-student-art-glow-two"></span>
            <span class="pj-student-art-master-icon"><i class="fa-solid fa-palette"></i></span>
            <span class="pj-student-art-master-copy">
                <span class="pj-student-art-badge"><i class="fa-solid fa-star"></i> <span data-i18n="student_art_badge">PJMC CREATIVE CORNER</span></span>
                <strong data-i18n="student_art_explore">Explore Our Students' Art</strong>
                <small data-i18n="student_art_subtitle">Drawings • Paintings • Ideas • Dreams • Creativity</small>
            </span>
            <span class="pj-student-art-master-action"><span data-i18n="student_art_view">View Art</span> <i class="fa-solid fa-arrow-right"></i></span>
        </button>
    </div>
</section>

<!-- STUDENT ART MODAL -->
<div class="pj-student-art-modal" id="pjStudentArtModal" aria-hidden="true">
    <div class="pj-student-art-backdrop" data-pj-student-art-close></div>
    <div class="pj-student-art-dialog" role="dialog" aria-modal="true" aria-labelledby="pjStudentArtTitle">
        <button type="button" class="pj-student-art-close" id="pjCloseStudentArt" aria-label="Close student art"><i class="fa-solid fa-xmark"></i></button>

        <div class="pj-student-art-head">
            <div class="pj-student-art-head-icon"><i class="fa-solid fa-palette"></i></div>
            <div>
                <span data-i18n="student_art_badge">PJMC CREATIVE CORNER</span>
                <h3 id="pjStudentArtTitle" data-i18n="student_art_modal_title">Students' Art</h3>
                <p data-i18n="student_art_modal_desc">PJMC Student's</p>
            </div>
        </div>

        <div class="pj-student-art-viewer" id="pjStudentArtViewer">
            <button type="button" class="pj-student-art-nav pj-student-art-prev" id="pjStudentArtPrev" aria-label="Previous artwork"><i class="fa-solid fa-chevron-left"></i></button>
            <button type="button" class="pj-student-art-image-button" id="pjStudentArtImageButton" aria-label="View full artwork">
                <img id="pjStudentArtMainImage" src="" alt="Student artwork" draggable="false">
                <span class="pj-student-art-full-badge"><i class="fa-solid fa-expand"></i> <span data-i18n="student_art_full_view">Tap to view full image</span></span>
            </button>
            <button type="button" class="pj-student-art-nav pj-student-art-next" id="pjStudentArtNext" aria-label="Next artwork"><i class="fa-solid fa-chevron-right"></i></button>
            <div class="pj-student-art-counter" id="pjStudentArtCounter">0 / 0</div>
        </div>

        <div class="pj-student-art-profile">
            <img id="pjStudentArtStudentPhoto" src="assets/images/default-student.png" alt="Student">
            <div class="pj-student-art-profile-copy">
                <strong id="pjStudentArtStudentName">Student</strong>
                <small id="pjStudentArtStudentClass"></small>
            </div>
        </div>

        <div class="pj-student-art-info-grid">
            <div class="pj-student-art-info-card">
                <span data-i18n="student_art_title_label">Artwork</span>
                <h4 id="pjStudentArtArtworkTitle">—</h4>
            </div>
            <div class="pj-student-art-info-card">
                <span data-i18n="student_art_about_label">About My Art</span>
                <p id="pjStudentArtAbout">—</p>
            </div>
            <div class="pj-student-art-info-card">
                <span data-i18n="student_art_inspiration_label">My Inspiration</span>
                <p id="pjStudentArtInspiration">—</p>
            </div>
            <div class="pj-student-art-info-card">
                <span data-i18n="student_art_dream_label">My Dream</span>
                <p id="pjStudentArtDream">—</p>
            </div>
            <div class="pj-student-art-info-card pj-student-art-note-card">
                <span data-i18n="student_art_note_label">A Little Note</span>
                <p id="pjStudentArtNote">—</p>
            </div>
        </div>

        <div class="pj-student-art-dots" id="pjStudentArtDots"></div>

        <div class="pj-student-art-footer">
            <span><i class="fa-solid fa-hand-pointer"></i> <b data-i18n="student_art_swipe">Swipe to browse</b></span>
            <span><i class="fa-solid fa-image"></i> <b id="pjStudentArtTotal">0</b> <span data-i18n="student_art_arts">Artworks</span></span>
        </div>
    </div>
</div>

<!-- FULL ART IMAGE -->
<div class="pj-student-art-full" id="pjStudentArtFull" aria-hidden="true">
    <div class="pj-student-art-full-backdrop" data-pj-student-art-full-close></div>
    <div class="pj-student-art-full-box">
        <button type="button" class="pj-student-art-full-close" id="pjStudentArtFullClose" aria-label="Close full image"><i class="fa-solid fa-xmark"></i></button>
        <img id="pjStudentArtFullImage" src="" alt="Full student artwork" draggable="false">
    </div>
</div>

<!-- =====================================================
     STUDENT PORTAL
     ===================================================== -->
<section class="student-portal">
    <div class="container">
        <div class="portal-shell">
            <div class="portal-heading">
                <span class="section-kicker light"><span data-i18n="student_portal">STUDENT PORTAL</span></span>
                <h2><span data-i18n="portal_heading">Everything Your Child Needs, In One Place</span></h2>
                <p data-i18n="portal_desc">Login करके Homework, Tests, Fees, Notices और Study Material आसानी से access करें।</p>
            </div>

            <div class="portal-grid">
                <a href="admin/students/studentwebsitedashboard.php" class="portal-card">
                    <span class="portal-icon"><i class="fa-solid fa-book-open"></i></span>
                    <span>
                        <strong><span data-i18n="portal_homework">Homework</span></strong>
                        <small data-i18n="portal_homework_desc">Daily homework & assignments</small>
                    </span>
                </a>
                <a href="test.php" class="portal-card">
                    <span class="portal-icon"><i class="fa-solid fa-pen-to-square"></i></span>
                    <span>
                        <strong><span data-i18n="why_online_test">Online Test</span></strong>
                        <small data-i18n="portal_test_desc">Practice & instant results</small>
                    </span>
                </a>
                <a href="admin/students/studentwebsitedashboard.php" class="portal-card">
                    <span class="portal-icon"><i class="fa-solid fa-wallet"></i></span>
                    <span>
                        <strong><span data-i18n="portal_fees">Fees</span></strong>
                        <small data-i18n="portal_fees_desc">Fee details & payment</small>
                    </span>
                </a>
                <a href="admin/students/studentwebsitedashboard.php" class="portal-card">
                    <span class="portal-icon"><i class="fa-solid fa-bell"></i></span>
                    <span>
                        <strong><span data-i18n="portal_notices">Notices</span></strong>
                        <small data-i18n="portal_notices_desc">Important class updates</small>
                    </span>
                </a>
                <a href="admin/students/studentwebsitedashboard.php" class="portal-card">
                    <span class="portal-icon"><i class="fa-solid fa-file-lines"></i></span>
                    <span>
                        <strong><span data-i18n="why_material">Study Material</span></strong>
                        <small data-i18n="portal_material_desc">Notes & practice resources</small>
                    </span>
                </a>
                <a href="admin/students/studentwebsitedashboard.php" class="portal-card">
                    <span class="portal-icon"><i class="fa-solid fa-trophy"></i></span>
                    <span>
                        <strong>Results</strong>
                        <small data-i18n="portal_results_desc">Performance & progress</small>
                    </span>
                </a>
            </div>
        </div>
    </div>
</section>

<!-- =====================================================
     WHY CHOOSE US
     ===================================================== -->
<section class="why-us">
    <div class="container">
        <div class="section-title">
            <span class="section-kicker"><span data-i18n="why_kicker">WHY PJMC</span></span>
            <h2><span data-i18n="why_heading">⭐ Why Students Trust Us</span></h2>
            <p>पढ़ाई के साथ discipline, practice और personal attention.</p>
        </div>

        <div class="why-grid">
            <div class="why-card">
                <i class="fa-solid fa-user-graduate"></i>
                <h3><span data-i18n="why_teacher">Experienced Teacher</span></h3>
                <p>Easy teaching methods with concept clarity.</p>
            </div>
            <div class="why-card">
                <i class="fa-solid fa-book"></i>
                <h3>Study Material</h3>
                <p>Printed Notes, Worksheets & Practice Sets.</p>
            </div>
            <div class="why-card">
                <i class="fa-solid fa-laptop"></i>
                <h3>Online Test</h3>
                <p>Regular Online & Offline Test System.</p>
            </div>
            <div class="why-card">
                <i class="fa-solid fa-users"></i>
                <h3><span data-i18n="why_small_batch">Small Batch</span></h3>
                <p>Individual Attention for Every Student.</p>
            </div>
            <div class="why-card">
                <i class="fa-solid fa-trophy"></i>
                <h3><span data-i18n="why_results">Best Results</span></h3>
                <p>Outstanding Board & Scholarship Results.</p>
            </div>
            <div class="why-card">
                <i class="fa-solid fa-headset"></i>
                <h3><span data-i18n="why_parent_support">Parent Support</span></h3>
                <p>Regular Progress Report & Parent Meeting.</p>
            </div>
        </div>
    </div>
</section>

<!-- =====================================================
     REVIEWS
     ===================================================== -->
<section class="reviews" id="reviews">
    <div class="container">
        <div class="section-title">
            <span class="section-kicker"><span data-i18n="reviews_kicker">STUDENT VOICE</span></span>
            <h2><span data-i18n="reviews_heading">💬 Student Reviews</span></h2>
            <p>हमारे students और visitors के अनुभव</p>
        </div>

        <div class="review-grid" id="reviewGrid">
            <?php if (!empty($reviews)): ?>
                <?php foreach ($reviews as $index => $review): ?>
                    <?php
                    $reviewPhoto = trim((string)($review['photo'] ?? ''));
                    if ($reviewPhoto === '') {
                        $reviewPhoto = 'assets/images/default-student.png';
                    } elseif (strpos($reviewPhoto, 'http://') === 0 || strpos($reviewPhoto, 'https://') === 0) {
                        // absolute URL kept
                    } else {
                        $reviewPhoto = ltrim($reviewPhoto, '/');
                    }
                    $rating = max(1, min(5, (int)($review['rating'] ?? 5)));
                    ?>
                    <article class="review-card <?php echo $index >= 6 ? 'review-extra' : ''; ?>">
                        <div class="review-person">
                            <img src="<?php echo htmlspecialchars($reviewPhoto, ENT_QUOTES, 'UTF-8'); ?>"
                                 alt="<?php echo htmlspecialchars($review['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                 class="review-avatar"
                                 loading="lazy"
                                 onerror="this.onerror=null;this.src='assets/images/default-student.png';">
                            <div class="review-person-info">
                                <h4><?php echo htmlspecialchars($review['name'], ENT_QUOTES, 'UTF-8'); ?></h4>
                                <span>
                                    <?php echo htmlspecialchars(trim((string)($review['class_name'] ?? '')) !== '' ? $review['class_name'] : 'Student', ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>
                        </div>
                        <div class="stars" aria-label="<?php echo $rating; ?> out of 5 stars">
                            <?php echo str_repeat('★', $rating); ?>
                            <?php echo str_repeat('☆', 5 - $rating); ?>
                        </div>
                        <p><?php echo nl2br(htmlspecialchars($review['review_text'], ENT_QUOTES, 'UTF-8')); ?></p>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <article class="review-card">
                    <div class="review-person">
                        <img src="assets/images/default-student.png" alt="PJMC Student" class="review-avatar">
                        <div class="review-person-info">
                            <h4>PJMC Student</h4>
                            <span>Student</span>
                        </div>
                    </div>
                    <div class="stars">★★★★★</div>
                    <p>अपना review देने के लिए नीचे "Write a Review" पर क्लिक करें।</p>
                </article>
            <?php endif; ?>
        </div>

        <div class="reviews-actions">
            <?php if (count($reviews) > 6): ?>
                <button type="button" class="reviews-view-more" id="reviewsViewMore" onclick="toggleMoreReviews()">
                    <span data-i18n="view_more_reviews">View More Reviews</span>
                    <i class="fa-solid fa-chevron-down"></i>
                </button>
            <?php endif; ?>
            <a href="review.php" class="review-write-btn">
                <i class="fa-solid fa-pen"></i>
                <span data-i18n="review_write">Write a Review</span>
            </a>
        </div>
    </div>
</section>

<!-- =====================================================
     CONTACT
     ===================================================== -->
<section id="contact" class="contact">
    <div class="container">
        <div class="section-title">
            <span class="section-kicker"><span data-i18n="contact_kicker">GET IN TOUCH</span></span>
            <h2><span data-i18n="contact_heading">📞 Contact Us</span></h2>
            <p>हमसे जुड़ें और अपने बच्चे की बेहतर पढ़ाई की शुरुआत करें।</p>
        </div>

        <div class="contact-grid">
            <div class="contact-info">
                <span class="contact-label"><span data-i18n="contact_label">PJMC CONTACT</span></span>
                <h3>Pawan Jha Mathematics Classes</h3>

                <a href="#" class="contact-row">
                    <span class="contact-row-icon"><i class="fa-solid fa-location-dot"></i></span>
                    <span>
                        <strong data-i18n="address">Address</strong>
                        <small><?php echo htmlspecialchars($contactAddress, ENT_QUOTES, "UTF-8"); ?></small>
                    </span>
                </a>

                <a href="<?php echo $phoneLink; ?>" class="contact-row">
                    <span class="contact-row-icon"><i class="fa-solid fa-phone"></i></span>
                    <span>
                        <strong data-i18n="phone">Phone</strong>
                        <small><?php echo htmlspecialchars($displayPhone, ENT_QUOTES, "UTF-8"); ?></small>
                    </span>
                </a>

                <a href="mailto:<?php echo htmlspecialchars($contactEmail, ENT_QUOTES, "UTF-8"); ?>" class="contact-row">
                    <span class="contact-row-icon"><i class="fa-solid fa-envelope"></i></span>
                    <span>
                        <strong data-i18n="email">Email</strong>
                        <small>info@pawanjhamaths.in</small>
                    </span>
                </a>

                <div class="contact-row">
                    <span class="contact-row-icon"><i class="fa-solid fa-clock"></i></span>
                    <span>
                        <strong data-i18n="class_timing">Class Timing</strong>
                        <small><?php echo htmlspecialchars($contactTiming, ENT_QUOTES, "UTF-8"); ?></small>
                    </span>
                </div>

                <div class="contact-actions">
                    <a href="<?php echo $phoneLink; ?>" class="contact-call">
                        <i class="fa-solid fa-phone"></i> Call Now
                    </a>
                    <a href="<?php echo $whatsappLink; ?>" target="_blank" rel="noopener" class="contact-whatsapp">
                        <i class="fab fa-whatsapp"></i> WhatsApp
                    </a>
                </div>
            </div>

            <div class="contact-map">
                <iframe src="https://www.google.com/maps?q=<?php echo rawurlencode($contactAddress); ?>&output=embed"
                    width="100%" height="350" style="border:0;"
                    allowfullscreen="" loading="lazy"
                    referrerpolicy="no-referrer-when-downgrade"></iframe>
                <a href="<?php echo htmlspecialchars($contactMapLink, ENT_QUOTES, "UTF-8"); ?>"
                   target="_blank" rel="noopener" class="map-open-btn">
                    <i class="fa-solid fa-location-arrow"></i>
                    <span data-i18n="open_exact_location">Open Exact Location in Google Maps</span>
                </a>
            </div>
        </div>
    </div>
</section>

<!-- =====================================================
     FOOTER
     ===================================================== -->
<footer class="footer">
    <div class="container">
        <h2>Pawan Jha Mathematics Classes</h2>
        <p><?php echo htmlspecialchars($homepageSubtitle, ENT_QUOTES, 'UTF-8'); ?></p>

        <div class="footer-social">
            <?php if ($whatsappDigits !== ''): ?>
                <a href="<?php echo htmlspecialchars($whatsappLink, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" aria-label="WhatsApp">
                    <i class="fab fa-whatsapp"></i>
                </a>
            <?php endif; ?>
            <?php if ($socialFacebook !== ''): ?>
                <a href="<?php echo htmlspecialchars($socialFacebook, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" aria-label="Facebook">
                    <i class="fab fa-facebook-f"></i>
                </a>
            <?php endif; ?>
            <?php if ($socialInstagram !== ''): ?>
                <a href="<?php echo htmlspecialchars($socialInstagram, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" aria-label="Instagram">
                    <i class="fab fa-instagram"></i>
                </a>
            <?php endif; ?>
            <?php if ($socialYoutube !== ''): ?>
                <a href="<?php echo htmlspecialchars($socialYoutube, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" aria-label="YouTube">
                    <i class="fab fa-youtube"></i>
                </a>
            <?php endif; ?>
            <?php if ($socialTelegram !== ''): ?>
                <a href="<?php echo htmlspecialchars($socialTelegram, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" aria-label="Telegram">
                    <i class="fab fa-telegram"></i>
                </a>
            <?php endif; ?>
            <a href="<?php echo $phoneLink; ?>" aria-label="Call"><i class="fa-solid fa-phone"></i></a>
            <a href="#contact" aria-label="Contact"><i class="fa-solid fa-location-dot"></i></a>
        </div>

        <p class="copyright">© <?php echo $year; ?> Pawan Jha Mathematics Classes. All Rights Reserved.</p>
    </div>
</footer>

<!-- =====================================================
     PREMIUM LOGIN / SIGNUP MODAL
     ===================================================== -->
<div class="pj-auth-modal" id="pjAuthModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="pjAuthTitle">
    <div class="pj-auth-backdrop" data-pj-auth-close></div>
    <div class="pj-auth-card" role="document">
        <button class="pj-auth-close" id="pjAuthClose" type="button" aria-label="Close Login / Signup">
            <i class="fa-solid fa-xmark"></i>
        </button>

        <div class="pj-auth-glow pj-auth-glow-one"></div>
        <div class="pj-auth-glow pj-auth-glow-two"></div>

        <div class="pj-auth-brand">
            <div class="pj-auth-brand-icon"><i class="fa-solid fa-graduation-cap"></i></div>
            <div>
                <span data-i18n="welcome_pjmc">WELCOME TO PJMC</span>
                <strong id="pjAuthTitle">Login / Signup</strong>
            </div>
        </div>

        <p class="pj-auth-subtitle" data-i18n="auth_subtitle">अपनी जरूरत के अनुसार विकल्प चुनें</p>

        <div class="pj-auth-options">
            <a href="admin/students/studentwebsitedashboard.php" class="pj-auth-option pj-auth-student">
                <span class="pj-auth-option-icon"><i class="fa-solid fa-user-graduate"></i></span>
                <span class="pj-auth-option-text">
                    <strong data-i18n="student_login">Student Login</strong>
                    <small data-i18n="student_login_desc">Student Portal में प्रवेश करें</small>
                </span>
                <i class="fa-solid fa-arrow-right pj-auth-arrow"></i>
            </a>

            <a href="admin/login.php" class="pj-auth-option pj-auth-admin">
                <span class="pj-auth-option-icon"><i class="fa-solid fa-user-shield"></i></span>
                <span class="pj-auth-option-text">
                    <strong data-i18n="admin_login">Admin Login</strong>
                    <small data-i18n="admin_login_desc">🔐Only For Admin</small>
                </span>
                <i class="fa-solid fa-arrow-right pj-auth-arrow"></i>
            </a>

            <a href="student/signup.php" class="pj-auth-option pj-auth-signup">
                <span class="pj-auth-option-icon"><i class="fa-solid fa-user-plus"></i></span>
                <span class="pj-auth-option-text">
                    <strong data-i18n="signup">Signup</strong>
                    <small data-i18n="signup_desc">नया student account बनाएँ</small>
                </span>
                <i class="fa-solid fa-arrow-right pj-auth-arrow"></i>
            </a>

            <?php if (trim($appDownloadLink) !== ''): ?>
                <a href="<?php echo htmlspecialchars($appDownloadLink, ENT_QUOTES, 'UTF-8'); ?>"
                   class="pj-auth-option pj-auth-app" target="_blank" rel="noopener">
                    <span class="pj-auth-option-icon"><i class="fa-solid fa-mobile-screen-button"></i></span>
                    <span class="pj-auth-option-text">
                        <strong data-i18n="download_app">Download App</strong>
                        <small data-i18n="download_app_desc">PJMC Student App डाउनलोड करें</small>
                    </span>
                    <i class="fa-solid fa-download pj-auth-arrow"></i>
                </a>
            <?php endif; ?>
        </div>

        <div class="pj-auth-footer">
            <i class="fa-solid fa-shield-halved"></i>
            <span data-i18n="secure_access">Secure access • PJMC Student Portal</span>
        </div>
    </div>
</div>

<!-- =====================================================
     ADMISSION POPUP
     ===================================================== -->
<div id="admissionPopup" class="popup" aria-hidden="true">
    <div class="popup-content">
        <button class="popup-close" id="popupClose" type="button" aria-label="Close">&times;</button>

        <div class="popup-icon">🎓</div>

        <span class="popup-badge">
            <i class="fa-solid fa-fire"></i>
            2026–27 BATCH
        </span>

        <h2><?php echo nl2br(htmlspecialchars($admissionTitle, ENT_QUOTES, 'UTF-8')); ?></h2>
        <p><?php echo nl2br(htmlspecialchars($admissionText, ENT_QUOTES, 'UTF-8')); ?></p>

        <a href="<?php echo htmlspecialchars($admissionButtonLink, ENT_QUOTES, "UTF-8"); ?>" class="popup-btn">
            <i class="fa-solid fa-arrow-right"></i>
            <?php echo htmlspecialchars($admissionButtonText, ENT_QUOTES, "UTF-8"); ?>
        </a>
    </div>
</div>

<!-- =====================================================
     FLOATING WHATSAPP
     ===================================================== -->
<a href="<?php echo $whatsappLink; ?>" class="pj-whatsapp-float" target="_blank" rel="noopener" aria-label="Chat on WhatsApp">
    <i class="fab fa-whatsapp"></i>
    <span data-i18n="chat_whatsapp">Chat on WhatsApp</span>
</a>

<!-- =====================================================
     BACK TO TOP
     ===================================================== -->
<a href="#home" class="back-to-top" aria-label="Back to Top">
    <i class="fa-solid fa-arrow-up"></i>
</a>

<!-- =====================================================
     JAVASCRIPT  (identical — no functional changes)
     ===================================================== -->
<script>
document.addEventListener("DOMContentLoaded", function () {

    /* ================= MOBILE MENU ================= */
    const menuBtn = document.getElementById("menuBtn");
    const navbar = document.getElementById("mainNavbar");
    if (menuBtn && navbar) {
        menuBtn.addEventListener("click", function () {
            navbar.classList.toggle("active");
            const opened = navbar.classList.contains("active");
            menuBtn.setAttribute("aria-expanded", opened ? "true" : "false");
            const icon = menuBtn.querySelector("i");
            if (icon) icon.className = opened ? "fa-solid fa-xmark" : "fa-solid fa-bars";
        });
        navbar.querySelectorAll("a").forEach(function (link) {
            link.addEventListener("click", function () {
                navbar.classList.remove("active");
                menuBtn.setAttribute("aria-expanded", "false");
                const icon = menuBtn.querySelector("i");
                if (icon) icon.className = "fa-solid fa-bars";
            });
        });
    }

    /* ================= ADMISSION POPUP ================= */
    const admissionBtn = document.getElementById("admissionBtn");
    const popup = document.getElementById("admissionPopup");
    const popupClose = document.getElementById("popupClose");

    function openPopup() {
        if (!popup) return;
        popup.style.display = "flex";
        popup.setAttribute("aria-hidden", "false");
        document.body.style.overflow = "hidden";
    }
    function closePopup() {
        if (!popup) return;
        popup.style.display = "none";
        popup.setAttribute("aria-hidden", "true");
        document.body.style.overflow = "";
    }
    if (admissionBtn) admissionBtn.addEventListener("click", openPopup);
    if (popupClose) popupClose.addEventListener("click", closePopup);
    if (popup) {
        popup.addEventListener("click", function (event) {
            if (event.target === popup) closePopup();
        });
    }
    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") closePopup();
    });

    /* ================= HERO SLIDER ================= */
    const heroSlider=document.querySelector(".hero-slider");
    const slides=document.querySelectorAll(".hero-slider .slide");
    const heroDots=document.querySelectorAll(".pj-hero-dot");
    const heroPrev=document.querySelector(".pj-hero-prev");
    const heroNext=document.querySelector(".pj-hero-next");
    let currentSlide=0;
    let heroTimer=null;
    const HERO_DURATION=550;

    function showHeroSlide(index,direction){
        if(!heroSlider||!slides.length)return;
        const total=slides.length;
        const target=(index+total)%total;
        if(target===currentSlide)return;
        direction=direction==="prev"?"prev":"next";
        const oldSlide=slides[currentSlide];
        const newSlide=slides[target];

        slides.forEach(function(slide,i){
            slide.classList.remove("active","pj-old","pj-new");
            slide.style.transition="none";
            slide.style.zIndex=i===currentSlide?"3":"1";
            slide.style.transform="translate3d(100%,0,0)";
        });

        oldSlide.classList.add("active","pj-old");
        oldSlide.style.transform="translate3d(0,0,0)";
        oldSlide.style.zIndex="3";

        newSlide.classList.add("active","pj-new");
        newSlide.style.transform=direction==="next"?"translate3d(100%,0,0)":"translate3d(-100%,0,0)";
        newSlide.style.zIndex="4";

        void heroSlider.offsetWidth;
        heroSlider.classList.remove("pj-anim-next","pj-anim-prev");
        void heroSlider.offsetWidth;
        heroSlider.classList.add(direction==="next"?"pj-anim-next":"pj-anim-prev");

        oldSlide.style.transition="transform "+HERO_DURATION+"ms cubic-bezier(.65,0,.35,1)";
        newSlide.style.transition="transform "+HERO_DURATION+"ms cubic-bezier(.65,0,.35,1)";
        oldSlide.style.transform=direction==="next"?"translate3d(-100%,0,0)":"translate3d(100%,0,0)";
        newSlide.style.transform="translate3d(0,0,0)";
        currentSlide=target;

        heroDots.forEach(function(dot,i){
            const active=i===currentSlide;
            dot.classList.toggle("active",active);
            dot.setAttribute("aria-current",active?"true":"false");
        });

        window.setTimeout(function(){
            slides.forEach(function(slide,i){
                slide.classList.remove("pj-old","pj-new");
                slide.style.transition="none";
                slide.style.transform=i===currentSlide?"translate3d(0,0,0)":"translate3d(100%,0,0)";
                slide.style.zIndex=i===currentSlide?"2":"1";
                slide.classList.toggle("active",i===currentSlide);
            });
            heroSlider.classList.remove("pj-anim-next","pj-anim-prev");
        },HERO_DURATION+30);
    }

    function startHeroTimer(){
        if(slides.length<=1)return;
        clearInterval(heroTimer);
        heroTimer=setInterval(function(){showHeroSlide(currentSlide+1,"next")},5000);
    }
    function heroGoNext(){if(slides.length<=1)return;showHeroSlide(currentSlide+1,"next");startHeroTimer()}
    function heroGoPrev(){if(slides.length<=1)return;showHeroSlide(currentSlide-1,"prev");startHeroTimer()}
    if(heroNext)heroNext.addEventListener("click",heroGoNext);
    if(heroPrev)heroPrev.addEventListener("click",heroGoPrev);
    heroDots.forEach(function(dot){dot.addEventListener("click",function(){const target=parseInt(dot.dataset.slide||"0",10);if(target===currentSlide)return;const total=slides.length;const forward=(target-currentSlide+total)%total;showHeroSlide(target,forward<=total/2?"next":"prev");startHeroTimer()})});
    if(heroSlider)heroSlider.addEventListener("keydown",function(event){if(event.key==="ArrowLeft")heroGoPrev();if(event.key==="ArrowRight")heroGoNext()});
    if(slides.length){slides.forEach(function(slide,i){slide.classList.toggle("active",i===0);slide.style.transition="none";slide.style.transform=i===0?"translate3d(0,0,0)":"translate3d(100%,0,0)";slide.style.zIndex=i===0?"2":"1"});startHeroTimer()}

    /* ================= PREMIUM LOGIN / SIGNUP ================= */
    const authModal = document.getElementById("pjAuthModal");
    const authOpen = document.getElementById("pjHeaderAuth");
    const authClose = document.getElementById("pjAuthClose");

    function openAuthModal() {
        if (!authModal) return;
        authModal.classList.add("show");
        authModal.setAttribute("aria-hidden", "false");
        document.body.style.overflow = "hidden";
        if (authClose) authClose.focus();
    }
    function closeAuthModal() {
        if (!authModal) return;
        authModal.classList.remove("show");
        authModal.setAttribute("aria-hidden", "true");
        document.body.style.overflow = "";
    }
    if (authOpen) authOpen.addEventListener("click", openAuthModal);
    if (authClose) authClose.addEventListener("click", closeAuthModal);
    if (authModal) {
        authModal.addEventListener("click", function (event) {
            if (event.target === authModal || event.target.hasAttribute("data-pj-auth-close")) {
                closeAuthModal();
            }
        });
    }
    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape" && authModal && authModal.classList.contains("show")) {
            closeAuthModal();
        }
    });

    /* ================= PREMIUM GALLERY ================= */
    const galleryImages = Array.from(document.querySelectorAll(".gallery-source-image"));
    const galleryModal = document.getElementById("pjGalleryModal");
    const galleryMainImage = document.getElementById("pjGalleryMainImage");
    const galleryStage = document.getElementById("pjGalleryStage");
    const galleryThumbs = document.getElementById("pjGalleryThumbs");
    const galleryCounter = document.getElementById("pjGalleryCounter");
    const galleryTotal = document.getElementById("pjGalleryTotal");
    const galleryOpen = document.getElementById("pjOpenGallery");
    const galleryClose = document.getElementById("pjCloseGallery");
    const galleryPrev = document.getElementById("pjGalleryPrev");
    const galleryNext = document.getElementById("pjGalleryNext");
    const galleryThumbLeft = document.getElementById("pjGalleryThumbLeft");
    const galleryThumbRight = document.getElementById("pjGalleryThumbRight");

    let galleryIndex = 0;
    let galleryStartX = 0;
    let galleryStartY = 0;
    let galleryDragging = false;

    function buildGalleryThumbs(){
        if(!galleryThumbs) return;
        galleryThumbs.innerHTML = "";
        galleryImages.forEach(function(image,index){
            const thumb = document.createElement("button");
            thumb.type = "button";
            thumb.className = "pj-gallery-thumb";
            thumb.setAttribute("aria-label","Open photo " + (index + 1));
            const img = document.createElement("img");
            img.src = image.src;
            img.alt = "PJMC Gallery thumbnail " + (index + 1);
            img.loading = "lazy";
            thumb.appendChild(img);
            thumb.addEventListener("click",function(){ showGallerySlide(index); });
            galleryThumbs.appendChild(thumb);
        });
        if(galleryTotal) galleryTotal.textContent = galleryImages.length;
    }

    function showGallerySlide(index){
        if(!galleryImages.length || !galleryMainImage) return;
        galleryIndex = (index + galleryImages.length) % galleryImages.length;
        const image = galleryImages[galleryIndex];
        galleryMainImage.classList.remove("pj-gallery-image-in");
        void galleryMainImage.offsetWidth;
        galleryMainImage.src = image.src;
        galleryMainImage.alt = image.alt || "PJMC Gallery";
        galleryMainImage.classList.add("pj-gallery-image-in");
        if(galleryCounter) galleryCounter.textContent = (galleryIndex + 1) + " / " + galleryImages.length;
        if(galleryThumbs){
            galleryThumbs.querySelectorAll(".pj-gallery-thumb").forEach(function(t,i){
                t.classList.toggle("active", i === galleryIndex);
            });
            const active = galleryThumbs.children[galleryIndex];
            if(active) active.scrollIntoView({behavior:"smooth",block:"nearest",inline:"center"});
        }
    }

    function openGallery(){
        if(!galleryModal || !galleryImages.length) return;
        buildGalleryThumbs();
        showGallerySlide(galleryIndex);
        galleryModal.classList.add("pj-open");
        galleryModal.setAttribute("aria-hidden","false");
        document.body.style.overflow = "hidden";
    }
    function closeGallery(){
        if(!galleryModal) return;
        galleryModal.classList.remove("pj-open");
        galleryModal.setAttribute("aria-hidden","true");
        document.body.style.overflow = "";
    }

    if(galleryOpen) galleryOpen.addEventListener("click",openGallery);
    if(galleryClose) galleryClose.addEventListener("click",closeGallery);
    if(galleryPrev) galleryPrev.addEventListener("click",function(){showGallerySlide(galleryIndex - 1);});
    if(galleryNext) galleryNext.addEventListener("click",function(){showGallerySlide(galleryIndex + 1);});

    if(galleryModal){
        galleryModal.addEventListener("click",function(event){
            if(event.target.hasAttribute("data-pj-gallery-close")) closeGallery();
        });
    }
    if(galleryThumbLeft && galleryThumbs){
        galleryThumbLeft.addEventListener("click",function(){galleryThumbs.scrollBy({left:-260,behavior:"smooth"});});
    }
    if(galleryThumbRight && galleryThumbs){
        galleryThumbRight.addEventListener("click",function(){galleryThumbs.scrollBy({left:260,behavior:"smooth"});});
    }

    if(galleryStage){
        galleryStage.addEventListener("touchstart",function(event){
            if(!event.touches.length) return;
            galleryDragging = true;
            galleryStartX = event.touches[0].clientX;
            galleryStartY = event.touches[0].clientY;
        },{passive:true});
        galleryStage.addEventListener("touchend",function(event){
            if(!galleryDragging || !event.changedTouches.length) return;
            galleryDragging = false;
            const endX = event.changedTouches[0].clientX;
            const endY = event.changedTouches[0].clientY;
            const dx = endX - galleryStartX;
            const dy = endY - galleryStartY;
            if(Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy)){
                if(dx < 0) showGallerySlide(galleryIndex + 1);
                else showGallerySlide(galleryIndex - 1);
            }
        },{passive:true});
        galleryStage.addEventListener("mousedown",function(event){
            galleryDragging = true;
            galleryStartX = event.clientX;
            galleryStartY = event.clientY;
        });
        window.addEventListener("mouseup",function(event){
            if(!galleryDragging) return;
            galleryDragging = false;
            const dx = event.clientX - galleryStartX;
            const dy = event.clientY - galleryStartY;
            if(Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy)){
                if(dx < 0) showGallerySlide(galleryIndex + 1);
                else showGallerySlide(galleryIndex - 1);
            }
        });
    }
    document.addEventListener("keydown",function(event){
        if(!galleryModal || !galleryModal.classList.contains("pj-open")) return;
        if(event.key === "Escape") closeGallery();
        if(event.key === "ArrowLeft") showGallerySlide(galleryIndex - 1);
        if(event.key === "ArrowRight") showGallerySlide(galleryIndex + 1);
    });

    /* ================= BACK TO TOP ================= */
    const backTop = document.querySelector(".back-to-top");
    if (backTop) {
        window.addEventListener("scroll", function () {
            if (window.scrollY > 450) backTop.classList.add("show");
            else backTop.classList.remove("show");
        }, { passive: true });
    }
});
</script>

<script>
function toggleMoreReviews(){
    const grid = document.getElementById("reviewGrid");
    const button = document.getElementById("reviewsViewMore");
    if(!grid || !button) return;
    grid.classList.toggle("reviews-expanded");
    const expanded = grid.classList.contains("reviews-expanded");
    button.querySelector("span").textContent = expanded ? "Show Less Reviews" : "View More Reviews";
    const icon = button.querySelector("i");
    if(icon){
        icon.className = expanded ? "fa-solid fa-chevron-up" : "fa-solid fa-chevron-down";
    }
}
</script>

<script>
(function(){
    "use strict";
    const overlay = document.getElementById("pjLanguageOverlay");
    const trigger = document.getElementById("pjLanguageTrigger");
    const continueBtn = document.getElementById("pjLanguageContinue");
    const remember = document.getElementById("pjLanguageRemember");
    const options = document.querySelectorAll(".pj-language-option");
    if(!overlay || !continueBtn || !remember || !options.length){ return; }

    const LANGUAGE_KEY = "pjmc_language";
    const REMEMBER_KEY = "pjmc_language_remember";
    let selectedLanguage = localStorage.getItem(LANGUAGE_KEY) || "hi";

    const translations = {
        hi: {
            student_art_kicker:"छात्र रचनात्मकता",
            student_art_heading:"हमारे छात्रों की कला",
            student_art_desc:"हमारे छात्रों के चित्र, पेंटिंग, विचार और सपने।",
            student_art_badge:"PJMC रचनात्मक कोना",
            student_art_explore:"छात्रों की कला देखें",
            student_art_subtitle:"चित्र • पेंटिंग • विचार • सपने • रचनात्मकता",
            student_art_view:"कला देखें",
            student_art_modal_title:"छात्रों की कला",
            student_art_modal_desc:"पवन झा मैथमैटिक्स क्लासेस के स्टूडेंट्स",
            student_art_full_view:"पूरी तस्वीर देखने के लिए टैप करें",
            student_art_title_label:"कला का नाम",
            student_art_about_label:"मेरी कला के बारे में",
            student_art_inspiration_label:"मेरी प्रेरणा",
            student_art_dream_label:"मेरा सपना",
            student_art_note_label:"मेरी छोटी-सी बात",
            student_art_swipe:"Swipe करके देखें",
            student_art_arts:"कलाकृतियाँ",
            app_download_title:"PJMC Student App डाउनलोड करें",
            app_download_desc:"पढ़ाई, टेस्ट, होमवर्क, फीस, नोटिस और रिजल्ट — सब कुछ आपके मोबाइल में।",
            app_point_tests:"ऑनलाइन टेस्ट",
            app_point_homework:"होमवर्क",
            app_point_fees:"फीस",
            app_point_results:"रिजल्ट",
            app_download_button:"ऐप डाउनलोड करें",
            app_download_soon:"ऐप जल्द उपलब्ध होगा",
            app_badge:"NEW • PJMC STUDENT APP",
            app_brand:"PJMC Student",
            app_brand_tag:"Learn • Practice • Grow",
            language:"भाषा",
            popupTitle:"अपनी भाषा चुनें",
            popupSubtitle:"अपनी पसंद की भाषा चुनकर PJMC वेबसाइट देखें।",
            rememberTitle:"इस भाषा को default बनाएं",
            rememberText:"Tick नहीं करेंगे तो अगली बार वेबसाइट खुलने पर भाषा फिर पूछी जाएगी।",
            continue:"जारी रखें",
            nav_home:"होम",
            nav_about:"हमारे बारे में",
            nav_courses:"कोर्स",
            nav_results:"रिजल्ट",
            nav_gallery:"गैलरी",
            nav_contact:"संपर्क",
            hero_welcome:"PJMC में आपका स्वागत है",
            student_login:"स्टूडेंट लॉगिन",
            admin_login:"एडमिन लॉगिन",
            explore_courses:"हमारे कोर्स देखें",
            trust_concept:"अवधारणा आधारित पढ़ाई",
            trust_tests:"नियमित टेस्ट",
            trust_attention:"व्यक्तिगत ध्यान",
            student_portal:"STUDENT PORTAL",
            portal_heading:"आपके बच्चे की पढ़ाई की हर ज़रूरी चीज़ एक ही जगह",
            portal_desc:"लॉगिन करके Homework, Tests, Fees, Notices और Study Material आसानी से एक्सेस करें।",
            portal_homework:"होमवर्क",
            portal_homework_desc:"दैनिक होमवर्क और असाइनमेंट",
            portal_test:"ऑनलाइन टेस्ट",
            portal_test_desc:"अभ्यास और तुरंत परिणाम",
            portal_fees:"फीस",
            portal_fees_desc:"फीस की जानकारी और भुगतान",
            portal_notices:"सूचनाएँ",
            portal_notices_desc:"कक्षा की महत्वपूर्ण अपडेट",
            portal_material:"स्टडी मटेरियल",
            portal_material_desc:"नोट्स और अभ्यास सामग्री",
            portal_results:"रिजल्ट",
            portal_results_desc:"प्रदर्शन और प्रगति",
            about_kicker:"हमारे बारे में",
            about_heading_1:"ऐसी पढ़ाई",
            about_heading_2:"जो मजबूत Concept बनाए",
            about_experienced:"अनुभवी शिक्षक",
            about_daily:"दैनिक अभ्यास शीट",
            about_weekly:"साप्ताहिक टेस्ट",
            about_small_batch:"छोटा बैच",
            about_nmms:"NMMS और Navodaya की तैयारी",
            courses_kicker:"हमारे कार्यक्रम",
            courses_heading:"📚 सफलता के लिए तैयार कोर्स",
            courses_desc:"सही Concept, नियमित Practice और बेहतर Result के लिए structured learning.",
            courses_badge:"प्रीमियम लर्निंग प्रोग्राम्स",
            courses_subtitle:"कक्षा 6–10 • NMMS • Navodaya • Concept Based Learning",
            view_all_courses:"सभी कोर्स देखें",
            brand_upper:"PAWAN JHA MATHEMATICS CLASSES",
            course_modal_desc:"अपने लक्ष्य के अनुसार सही कोर्स चुनें।",
            featured:"विशेष",
            view_all_results:"सभी रिजल्ट देखें",
            results_kicker:"हमारी उपलब्धियाँ",
            results_heading:"🏆 टॉप रिजल्ट",
            brilliant_students:"Pawan Jha Mathematics Classes के शानदार विद्यार्थी",
            proud_achievements:"गौरवपूर्ण उपलब्धियाँ",
            top_results_title:"हमारे विद्यार्थियों के टॉप रिजल्ट",
            excellent_performance:"उत्कृष्ट प्रदर्शन",
            dedicated_students:"मेहनती विद्यार्थी",
            results_footer:"मेहनत • परिणाम • सफलता",
            gallery_kicker:"हमारी यादें",
            gallery_heading:"📸 गैलरी",
            gallery_desc:"हमारी कक्षाओं के यादगार पल",
            gallery_badge:"PJMC की यादें",
            explore_gallery:"हमारी गैलरी देखें",
            gallery_subtitle:"कक्षाएँ • गतिविधियाँ • सीखने के पल • यादें",
            view_gallery:"गैलरी देखें",
            our_gallery:"हमारी गैलरी",
            gallery_modal_desc:"स्वाइप करें, स्लाइड करें या तीरों से तस्वीरें देखें।",
            swipe_browse:"स्वाइप करके देखें",
            photos:"तस्वीरें",
            why_kicker:"WHY PJMC",
            why_heading:"⭐ विद्यार्थी हम पर भरोसा क्यों करते हैं",
            why_desc:"पढ़ाई के साथ discipline, practice और personal attention.",
            why_teacher:"अनुभवी शिक्षक",
            why_teacher_desc:"Concept clarity के साथ आसान पढ़ाने का तरीका।",
            why_material:"स्टडी मटेरियल",
            why_material_desc:"Printed Notes, Worksheets और Practice Sets।",
            why_online_test:"ऑनलाइन टेस्ट",
            why_test_desc:"नियमित Online और Offline Test System।",
            why_small_batch:"छोटा बैच",
            why_small_desc:"हर विद्यार्थी पर व्यक्तिगत ध्यान।",
            why_results:"बेहतरीन रिजल्ट",
            why_results_desc:"Outstanding Board और Scholarship Results।",
            why_parent_support:"अभिभावक सहयोग",
            why_parent_desc:"नियमित Progress Report और Parent Meeting।",
            reviews_kicker:"विद्यार्थियों की आवाज़",
            reviews_heading:"💬 विद्यार्थी समीक्षा",
            reviews_desc:"हमारे students और visitors के अनुभव",
            view_more_reviews:"और Reviews देखें",
            review_hint:"Review देने के लिए नीचे \"Write a Review\" पर क्लिक करें।",
            review_write:"Review लिखें",
            contact_kicker:"संपर्क करें",
            contact_heading:"📞 संपर्क करें",
            contact_desc:"हमसे जुड़ें और अपने बच्चे की बेहतर पढ़ाई की शुरुआत करें।",
            contact_label:"PJMC संपर्क",
            address:"पता",
            phone:"फोन",
            email:"ईमेल",
            class_timing:"कक्षा का समय",
            call_now:"अभी कॉल करें",
            whatsapp:"WhatsApp",
            open_exact_location:"Google Maps में सही स्थान खोलें",
            header_login:"लॉगिन / साइनअप",
            location_short:"Sukhpur, Supaul, Bihar",
            timing_short:"06:00 AM - 08:00 PM",
            welcome_pjmc:"PJMC में आपका स्वागत है",
            auth_subtitle:"अपनी जरूरत के अनुसार विकल्प चुनें",
            student_login_desc:"Student Portal में प्रवेश करें",
            admin_login_desc:"🔐 केवल Admin के लिए",
            signup:"साइनअप",
            signup_desc:"नया student account बनाएं",
            download_app:"ऐप डाउनलोड करें",
            download_app_desc:"PJMC Student App डाउनलोड करें",
            secure_access:"सुरक्षित एक्सेस • PJMC Student Portal",
            batch_2026_27:"2026–27 बैच",
            chat_whatsapp:"WhatsApp पर चैट करें",
            call:"कॉल",
            admission:"एडमिशन"
        },
        en: {
            student_art_kicker:"STUDENT CREATIVITY",
            student_art_heading:"Our Students' Art",
            student_art_desc:"Drawings, paintings, ideas and dreams created by our students.",
            student_art_badge:"PJMC CREATIVE CORNER",
            student_art_explore:"Explore Our Students' Art",
            student_art_subtitle:"Drawings • Paintings • Ideas • Dreams • Creativity",
            student_art_view:"View Art",
            student_art_modal_title:"Students' Art",
            student_art_modal_desc:"PJMC Student's",
            student_art_full_view:"Tap to view full image",
            student_art_title_label:"Artwork",
            student_art_about_label:"About My Art",
            student_art_inspiration_label:"My Inspiration",
            student_art_dream_label:"My Dream",
            student_art_note_label:"A Little Note",
            student_art_swipe:"Swipe to browse",
            student_art_arts:"Artworks",
            app_download_title:"Download the PJMC Student App",
            app_download_desc:"Study, tests, homework, fees, notices and results — everything in one mobile app.",
            app_point_tests:"Online Tests",
            app_point_homework:"Homework",
            app_point_fees:"Fees",
            app_point_results:"Results",
            app_download_button:"DOWNLOAD APP",
            app_download_soon:"APP DOWNLOAD SOON",
            app_badge:"NEW • PJMC STUDENT APP",
            app_brand:"PJMC Student",
            app_brand_tag:"Learn • Practice • Grow",
            language:"Language",
            popupTitle:"Choose Your Language",
            popupSubtitle:"Choose your preferred language to view the PJMC website.",
            rememberTitle:"Make this my default language",
            rememberText:"If you do not tick this, the language will be asked again next time.",
            continue:"Continue",
            nav_home:"Home",
            nav_about:"About",
            nav_courses:"Courses",
            nav_results:"Results",
            nav_gallery:"Gallery",
            nav_contact:"Contact",
            hero_welcome:"WELCOME TO PJMC",
            student_login:"Student Login",
            admin_login:"Admin Login",
            explore_courses:"Explore Our Courses",
            trust_concept:"Concept Based Learning",
            trust_tests:"Regular Tests",
            trust_attention:"Personal Attention",
            student_portal:"STUDENT PORTAL",
            portal_heading:"Everything Your Child Needs, In One Place",
            portal_desc:"Login to access Homework, Tests, Fees, Notices and Study Material easily.",
            portal_homework:"Homework",
            portal_homework_desc:"Daily homework & assignments",
            portal_test:"Online Test",
            portal_test_desc:"Practice & instant results",
            portal_fees:"Fees",
            portal_fees_desc:"Fee details & payment",
            portal_notices:"Notices",
            portal_notices_desc:"Important class updates",
            portal_material:"Study Material",
            portal_material_desc:"Notes & practice resources",
            portal_results:"Results",
            portal_results_desc:"Performance & progress",
            about_kicker:"ABOUT US",
            about_heading_1:"Learning That Builds",
            about_heading_2:"Strong Concepts",
            about_experienced:"Experienced Faculty",
            about_daily:"Daily Practice Sheet",
            about_weekly:"Weekly Test",
            about_small_batch:"Small Batch Size",
            about_nmms:"NMMS & Navodaya Preparation",
            courses_kicker:"OUR PROGRAMS",
            courses_heading:"📚 Courses Designed For Success",
            courses_desc:"Structured learning for strong concepts, regular practice and better results.",
            courses_badge:"PREMIUM LEARNING PROGRAMS",
            courses_subtitle:"Class 6–10 • NMMS • Navodaya • Concept Based Learning",
            view_all_courses:"View All Courses",
            brand_upper:"PAWAN JHA MATHEMATICS CLASSES",
            course_modal_desc:"Choose the right course according to your goal.",
            featured:"Featured",
            view_all_results:"View All Results",
            results_kicker:"OUR ACHIEVEMENTS",
            results_heading:"🏆 Top Results",
            brilliant_students:"Brilliant Students of Pawan Jha Mathematics Classes",
            proud_achievements:"PROUD ACHIEVEMENTS",
            top_results_title:"Our Students' Top Results",
            excellent_performance:"Excellent Performance",
            dedicated_students:"Dedicated Students",
            results_footer:"Hard Work • Results • Success",
            gallery_kicker:"OUR MOMENTS",
            gallery_heading:"📸 Gallery",
            gallery_desc:"Moments From Our Classes",
            gallery_badge:"PJMC MEMORIES",
            explore_gallery:"Explore Our Gallery",
            gallery_subtitle:"Classes • Activities • Learning Moments • Memories",
            view_gallery:"View Gallery",
            our_gallery:"Our Gallery",
            gallery_modal_desc:"PJMC Student's",
            swipe_browse:"Swipe to browse",
            photos:"Photos",
            why_kicker:"WHY PJMC",
            why_heading:"⭐ Why Students Trust Us",
            why_desc:"Discipline, practice and personal attention along with learning.",
            why_teacher:"Experienced Teacher",
            why_teacher_desc:"Easy teaching methods with concept clarity.",
            why_material:"Study Material",
            why_material_desc:"Printed Notes, Worksheets & Practice Sets.",
            why_online_test:"Online Test",
            why_test_desc:"Regular Online & Offline Test System.",
            why_small_batch:"Small Batch",
            why_small_desc:"Individual Attention for Every Student.",
            why_results:"Best Results",
            why_results_desc:"Outstanding Board & Scholarship Results.",
            why_parent_support:"Parent Support",
            why_parent_desc:"Regular Progress Report & Parent Meeting.",
            reviews_kicker:"STUDENT VOICE",
            reviews_heading:"💬 Student Reviews",
            reviews_desc:"Experiences shared by our students and visitors",
            view_more_reviews:"View More Reviews",
            review_hint:"Click \"Write a Review\" below to share your review.",
            review_write:"Write a Review",
            contact_kicker:"GET IN TOUCH",
            contact_heading:"📞 Contact Us",
            contact_desc:"Connect with us and start your child's better learning journey.",
            contact_label:"PJMC CONTACT",
            address:"Address",
            phone:"Phone",
            email:"Email",
            class_timing:"Class Timing",
            call_now:"Call Now",
            whatsapp:"WhatsApp",
            open_exact_location:"Open Exact Location in Google Maps",
            header_login:"Login / Signup",
            location_short:"Sukhpur, Supaul, Bihar",
            timing_short:"06:00 AM - 08:00 PM",
            welcome_pjmc:"WELCOME TO PJMC",
            auth_subtitle:"Choose an option that suits your needs",
            student_login_desc:"Enter the Student Portal",
            admin_login_desc:"🔐 Only For Admin",
            signup:"Signup",
            signup_desc:"Create a new student account",
            download_app:"Download App",
            download_app_desc:"Download the PJMC Student App",
            secure_access:"Secure access • PJMC Student Portal",
            batch_2026_27:"2026–27 BATCH",
            chat_whatsapp:"Chat on WhatsApp",
            call:"Call",
            admission:"Admission"
        },
        mai: {
            student_art_kicker:"छात्र रचनात्मकता",
            student_art_heading:"हमर छात्र सभक कला",
            student_art_desc:"हमर छात्र सभक चित्र, पेंटिंग, विचार आ सपना।",
            student_art_badge:"PJMC रचनात्मक कोना",
            student_art_explore:"छात्र सभक कला देखू",
            student_art_subtitle:"चित्र • पेंटिंग • विचार • सपना • रचनात्मकता",
            student_art_view:"कला देखू",
            student_art_modal_title:"छात्र सभक कला",
            student_art_modal_desc:"PJMC विद्यार्थी सभक कला देखू।",
            student_art_full_view:"पूरा तस्वीर देखबाक लेल टैप करू",
            student_art_title_label:"कलाक नाम",
            student_art_about_label:"हमर कलाक बारेमे",
            student_art_inspiration_label:"हमर प्रेरणा",
            student_art_dream_label:"हमर सपना",
            student_art_note_label:"हमर छोट बात",
            student_art_swipe:"Swipe कऽ कऽ देखू",
            student_art_arts:"कलाकृति",
            app_download_title:"PJMC Student App डाउनलोड करू",
            app_download_desc:"पढ़ाई, टेस्ट, होमवर्क, फीस आ नतीजा — आब सभ मोबाइल पर, एक्के ठाम!",
            app_point_tests:"ऑनलाइन टेस्ट",
            app_point_homework:"घरक काज",
            app_point_fees:"फीस",
            app_point_results:"नतीजा",
            app_download_button:"ऐप डाउनलोड करू",
            app_download_soon:"ऐप जल्द आबि रहल छै",
            app_badge:"नव • PJMC STUDENT APP",
            app_brand:"PJMC Student",
            app_brand_tag:"सीखू • अभ्यास करू • आगाँ बढ़ू",
            language:"भाषा",
            popupTitle:"अपन भाषा चुनू",
            popupSubtitle:"अपन मनपसंद भाषा चुनू आ PJMC के वेबसाइट अपन अंदाज में देखू।",
            rememberTitle:"एहि भाषा के default बना दी",
            rememberText:"टिक नहि करब तऽ अगिला बेर वेबसाइट खोलला पर भाषा फेर पूछल जायत।",
            continue:"चली, आगाँ बढ़ी",
            nav_home:"घर",
            nav_about:"हमरा बारेमे",
            nav_courses:"पढ़ाई के कोर्स",
            nav_results:"नतीजा",
            nav_gallery:"फोटो झलक",
            nav_contact:"सम्पर्क करू",
            hero_welcome:"PJMC में अहाँक स्वागत छै",
            student_login:"विद्यार्थी प्रवेश",
            admin_login:"एडमिन प्रवेश",
            explore_courses:"हमर कोर्स देखू",
            trust_concept:"बुझि कऽ पढ़ाई",
            trust_tests:"नियमित टेस्ट",
            trust_attention:"हर बच्चा पर खास ध्यान",
            student_portal:"विद्यार्थी सभक अपन ठाम",
            portal_heading:"बच्चा के पढ़ाई के जरूरी सभ चीज एके ठाम",
            portal_desc:"लॉगिन करू आ Homework, Test, Fees, Notice आ Study Material आसानी सँ पाउ।",
            portal_homework:"घरक काज",
            portal_homework_desc:"रोजक होमवर्क आ असाइनमेंट",
            portal_test:"ऑनलाइन टेस्ट",
            portal_test_desc:"अभ्यास करू आ तुरन्त नतीजा पाउ",
            portal_fees:"फीस",
            portal_fees_desc:"फीसक जानकारी आ भुगतान",
            portal_notices:"जरूरी खबर",
            portal_notices_desc:"कक्षा के जरूरी अपडेट",
            portal_material:"पढ़ाई के सामान",
            portal_material_desc:"नोट्स आ अभ्यास सामग्री",
            portal_results:"अपन नतीजा",
            portal_results_desc:"प्रगति आ प्रदर्शन",
            about_kicker:"हमरा बारेमे",
            about_heading_1:"एहन पढ़ाई",
            about_heading_2:"जे Concept पक्का करै",
            about_experienced:"अनुभवी गुरुजी",
            about_daily:"रोजक अभ्यास शीट",
            about_weekly:"हफ्तेवार टेस्ट",
            about_small_batch:"छोट बैच, बेसी ध्यान",
            about_nmms:"NMMS आ Navodaya तैयारी",
            courses_kicker:"हमर पढ़ाई के कार्यक्रम",
            courses_heading:"📚 पढ़ू, बुझू आ आगाँ बढ़ू 😄",
            courses_desc:"Concept मजबूत, Practice नियमित आ Result बेसी बढ़िया — पढ़ाई के मजेदार तरीका।",
            courses_badge:"PREMIUM पढ़ाई PROGRAMS",
            courses_subtitle:"कक्षा 6–10 • NMMS • Navodaya • Concept Based Learning",
            view_all_courses:"सभ कोर्स देखू",
            brand_upper:"PAWAN JHA MATHEMATICS CLASSES",
            course_modal_desc:"अपन लक्ष्य के हिसाब सँ सही कोर्स चुनू।",
            featured:"खास कोर्स",
            view_all_results:"सभ नतीजा देखू",
            results_kicker:"हमर उपलब्धि",
            results_heading:"🏆 हमर होनहार सभक नतीजा",
            brilliant_students:"Pawan Jha Mathematics Classes के चमकैत विद्यार्थी",
            proud_achievements:"गर्वक उपलब्धि",
            top_results_title:"हमर विद्यार्थी सभक टॉप नतीजा",
            excellent_performance:"जबरदस्त प्रदर्शन",
            dedicated_students:"मेहनती विद्यार्थी",
            results_footer:"मेहनत • नतीजा • सफलता",
            gallery_kicker:"हमर यादगार पल",
            gallery_heading:"📸 फोटो झलक",
            gallery_desc:"हमर कक्षा के यादगार पल",
            gallery_badge:"PJMC के मीठ याद",
            explore_gallery:"हमर गैलरी देखू",
            gallery_subtitle:"कक्षा • गतिविधि • सीखबाक पल • याद",
            view_gallery:"गैलरी देखू",
            our_gallery:"हमर गैलरी",
            gallery_modal_desc:"स्वाइप करू, स्लाइड करू अथवा तीर सँ फोटो सभ देखू।",
            swipe_browse:"स्वाइप कऽ देखू",
            photos:"फोटो",
            why_kicker:"किएक PJMC",
            why_heading:"⭐ विद्यार्थी सभ हमरा पर किएक भरोसा करै छै",
            why_desc:"पढ़ाई संग discipline, practice आ personal attention — सभक ध्यान।",
            why_teacher:"अनुभवी गुरुजी",
            why_teacher_desc:"Concept बुझाबय वाला आसान पढ़ेबाक तरीका।",
            why_material:"बढ़िया पढ़ाई सामग्री",
            why_material_desc:"Printed Notes, Worksheets आ Practice Sets।",
            why_online_test:"ऑनलाइन टेस्ट",
            why_test_desc:"नियमित Online आ Offline Test System।",
            why_small_batch:"छोट बैच",
            why_small_desc:"हर विद्यार्थी पर अलग सँ ध्यान।",
            why_results:"दमदार नतीजा",
            why_results_desc:"Board आ Scholarship में शानदार Result।",
            why_parent_support:"अभिभावक सहयोग",
            why_parent_desc:"नियमित Progress Report आ Parent Meeting।",
            reviews_kicker:"विद्यार्थी सभक बात",
            reviews_heading:"💬 विद्यार्थी सभ की कहैत छथि?",
            reviews_desc:"हमर students आ visitors के अनुभव",
            view_more_reviews:"आर Review देखू",
            review_hint:"अपन Review देबाक लेल नीचा \"Review लिखू\" पर क्लिक करू।",
            review_write:"अपन Review लिखू",
            contact_kicker:"हमरा सँ गप्प करू",
            contact_heading:"📞 सम्पर्क करू",
            contact_desc:"हमरा सँ जुड़ू आ अपन बच्चा के बेहतर पढ़ाई के शुरुआत करू।",
            contact_label:"PJMC के सम्पर्क",
            address:"ठिकाना",
            phone:"फोन",
            email:"ईमेल",
            class_timing:"कक्षा के समय",
            call_now:"अखन कॉल करू",
            whatsapp:"WhatsApp",
            open_exact_location:"Google Maps में सही ठाम खोलू",
            header_login:"लॉगिन / साइनअप",
            location_short:"Sukhpur, Supaul, Bihar",
            timing_short:"06:00 AM - 08:00 PM",
            welcome_pjmc:"PJMC में अहाँक स्वागत छै",
            auth_subtitle:"अपन जरूरत के हिसाब सँ विकल्प चुनू",
            student_login_desc:"Student Portal में प्रवेश करू",
            admin_login_desc:"🔐 खाली Admin लेल",
            signup:"साइनअप",
            signup_desc:"नव student account बनाउ",
            download_app:"ऐप डाउनलोड करू",
            download_app_desc:"PJMC Student App डाउनलोड करू",
            secure_access:"सुरक्षित प्रवेश • PJMC Student Portal",
            batch_2026_27:"2026–27 बैच",
            chat_whatsapp:"WhatsApp पर गप्प करू",
            call:"कॉल",
            admission:"एडमिशन"
        }
    };

    function setTextByKey(key, value){
        document.querySelectorAll('[data-i18n="' + key + '"]').forEach(function(node){
            node.textContent = value;
        });
    }

    function applyLanguage(lang){
        const t = translations[lang] || translations.hi;
        document.documentElement.setAttribute("lang", lang === "mai" ? "mai" : lang);

        document.getElementById("pjLanguageTitle").textContent = t.popupTitle;
        document.getElementById("pjLanguageSubtitle").textContent = t.popupSubtitle;

        const rememberText = document.getElementById("pjLanguageRememberText");
        rememberText.innerHTML = "<strong>" + t.rememberTitle + "</strong><br>" + t.rememberText;

        continueBtn.textContent = t.continue;

        const triggerText = document.getElementById("pjLanguageTriggerText");
        triggerText.textContent = t.language;

        Object.keys(t).forEach(function(key){ setTextByKey(key, t[key]); });

        selectedLanguage = lang;

        options.forEach(function(option){
            option.classList.toggle("selected", option.dataset.language === lang);
        });
    }

    function openModal(){
        applyLanguage(selectedLanguage);
        remember.checked = localStorage.getItem(REMEMBER_KEY) === "1";
        overlay.classList.add("show");
        overlay.setAttribute("aria-hidden", "false");
        document.body.classList.add("pj-language-open");
    }
    function closeModal(){
        overlay.classList.remove("show");
        overlay.setAttribute("aria-hidden", "true");
        document.body.classList.remove("pj-language-open");
    }

    options.forEach(function(option){
        option.addEventListener("click", function(){
            selectedLanguage = this.dataset.language;
            applyLanguage(selectedLanguage);
        });
    });

    continueBtn.addEventListener("click", function(){
        applyLanguage(selectedLanguage);
        if(remember.checked){
            localStorage.setItem(LANGUAGE_KEY, selectedLanguage);
            localStorage.setItem(REMEMBER_KEY, "1");
        } else {
            localStorage.removeItem(REMEMBER_KEY);
        }
        closeModal();
    });

    if(trigger) trigger.addEventListener("click", openModal);

    const remembered = localStorage.getItem(REMEMBER_KEY) === "1";
    if(remembered){
        selectedLanguage = localStorage.getItem(LANGUAGE_KEY) || "hi";
        applyLanguage(selectedLanguage);
    } else {
        applyLanguage(selectedLanguage);
        window.setTimeout(openModal, 260);
    }
})();
</script>

<script>
(function(){
    const modal=document.getElementById('pjCoursesModal');
    const open=document.getElementById('pjOpenCourses');
    const close=document.getElementById('pjCloseCourses');
    if(!modal||!open)return;
    function show(){modal.classList.add('pj-open');modal.setAttribute('aria-hidden','false');document.body.style.overflow='hidden';}
    function hide(){modal.classList.remove('pj-open');modal.setAttribute('aria-hidden','true');document.body.style.overflow='';open.focus();}
    open.addEventListener('click',show);
    if(close)close.addEventListener('click',hide);
    modal.addEventListener('click',function(e){if(e.target.hasAttribute('data-pj-course-close'))hide();});
    document.addEventListener('keydown',function(e){if(e.key==='Escape'&&modal.classList.contains('pj-open'))hide();});
})();
</script>

<script>
(function(){
    const openBtn=document.getElementById('openResultsModal');
    const modal=document.getElementById('resultsModal');
    const closeBtn=document.getElementById('closeResultsModal');
    const overlay=document.getElementById('resultsModalOverlay');
    if(!openBtn||!modal)return;
    function openResults(){modal.classList.add('active');modal.setAttribute('aria-hidden','false');document.body.style.overflow='hidden';}
    function closeResults(){modal.classList.remove('active');modal.setAttribute('aria-hidden','true');document.body.style.overflow='';}
    openBtn.addEventListener('click',openResults);
    if(closeBtn)closeBtn.addEventListener('click',closeResults);
    if(overlay)overlay.addEventListener('click',closeResults);
    document.addEventListener('keydown',function(e){if(e.key==='Escape'&&modal.classList.contains('active'))closeResults();});
})();
</script>

<script>
/* =========================================================
   PREMIUM STUDENT ART
   ========================================================= */
(function(){
    const sourceItems = Array.from(document.querySelectorAll('.pj-student-art-source-item'));
    const modal = document.getElementById('pjStudentArtModal');
    const openBtn = document.getElementById('pjOpenStudentArt');
    const closeBtn = document.getElementById('pjCloseStudentArt');
    const viewer = document.getElementById('pjStudentArtViewer');
    const imageButton = document.getElementById('pjStudentArtImageButton');
    const mainImage = document.getElementById('pjStudentArtMainImage');
    const prevBtn = document.getElementById('pjStudentArtPrev');
    const nextBtn = document.getElementById('pjStudentArtNext');
    const counter = document.getElementById('pjStudentArtCounter');
    const total = document.getElementById('pjStudentArtTotal');
    const dots = document.getElementById('pjStudentArtDots');
    const studentPhoto = document.getElementById('pjStudentArtStudentPhoto');
    const studentName = document.getElementById('pjStudentArtStudentName');
    const studentClass = document.getElementById('pjStudentArtStudentClass');
    const artworkTitle = document.getElementById('pjStudentArtArtworkTitle');
    const about = document.getElementById('pjStudentArtAbout');
    const inspiration = document.getElementById('pjStudentArtInspiration');
    const dream = document.getElementById('pjStudentArtDream');
    const note = document.getElementById('pjStudentArtNote');
    const full = document.getElementById('pjStudentArtFull');
    const fullImage = document.getElementById('pjStudentArtFullImage');
    const fullClose = document.getElementById('pjStudentArtFullClose');

    let index = 0;
    let timer = null;
    let touchStartX = 0;
    let touchStartY = 0;
    let dragging = false;

    function data(i){
        if(!sourceItems.length) return null;
        const el = sourceItems[(i + sourceItems.length) % sourceItems.length];
        return el.dataset;
    }

    function renderDots(){
        if(!dots) return;
        dots.innerHTML = '';
        sourceItems.forEach(function(_, i){
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'pj-student-art-dot' + (i === index ? ' active' : '');
            b.setAttribute('aria-label','Open artwork ' + (i + 1));
            b.addEventListener('click',function(){ show(i); resetTimer(); });
            dots.appendChild(b);
        });
    }

    function show(i){
        if(!sourceItems.length) return;
        index = (i + sourceItems.length) % sourceItems.length;
        const d = data(index);
        if(!d) return;
        if(mainImage){
            imageButton.classList.remove('pj-slide-in');
            void imageButton.offsetWidth;
            mainImage.src = d.image || '';
            mainImage.alt = d.title || 'Student artwork';
            imageButton.classList.add('pj-slide-in');
        }
        if(studentPhoto){
            studentPhoto.src = d.studentPhoto || 'assets/images/default-student.png';
            studentPhoto.onerror = function(){this.onerror=null;this.src='assets/images/default-student.png';};
        }
        if(studentName) studentName.textContent = d.studentName || 'Student';
        if(studentClass) studentClass.textContent = d.studentClass || '';
        if(artworkTitle) artworkTitle.textContent = d.title || '—';
        if(about) about.textContent = d.about || '—';
        if(inspiration) inspiration.textContent = d.inspiration || '—';
        if(dream) dream.textContent = d.dream || '—';
        if(note) note.textContent = d.note || '—';
        if(counter) counter.textContent = (index + 1) + ' / ' + sourceItems.length;
        if(total) total.textContent = sourceItems.length;
        renderDots();
    }

    function resetTimer(){
        clearInterval(timer);
        if(sourceItems.length > 1){
            timer = setInterval(function(){
                if(modal && modal.classList.contains('pj-open')) show(index + 1);
            },4500);
        }
    }

    function pushArtHistory(){
        if(window.history.state && window.history.state.pjStudentArt) return;
        window.history.pushState({pjStudentArt:true},'',window.location.href);
    }
    function pushFullHistory(){
        if(window.history.state && window.history.state.pjStudentArtFull) return;
        window.history.pushState({pjStudentArt:true,pjStudentArtFull:true},'',window.location.href);
    }

    function openArt(fromUser){
        if(!modal || !sourceItems.length) return;
        if(fromUser) pushArtHistory();
        show(index);
        modal.classList.add('pj-open');
        modal.setAttribute('aria-hidden','false');
        document.body.style.overflow = 'hidden';
        resetTimer();
    }
    function closeArt(removeHistory){
        if(!modal) return;
        modal.classList.remove('pj-open');
        modal.setAttribute('aria-hidden','true');
        document.body.style.overflow = '';
        clearInterval(timer);
        if(removeHistory && window.history.state && window.history.state.pjStudentArt && !window.history.state.pjStudentArtFull){
            window.history.back();
        }
    }
    function openFull(fromUser){
        if(!full || !mainImage || !mainImage.src) return;
        if(fromUser) pushFullHistory();
        fullImage.src = mainImage.src;
        fullImage.alt = mainImage.alt || 'Full student artwork';
        full.classList.add('pj-open');
        full.setAttribute('aria-hidden','false');
        clearInterval(timer);
    }
    function closeFull(removeHistory){
        if(!full) return;
        full.classList.remove('pj-open');
        full.setAttribute('aria-hidden','true');
        if(removeHistory && window.history.state && window.history.state.pjStudentArtFull){
            window.history.back();
        }
        resetTimer();
    }

    if(openBtn) openBtn.addEventListener('click',function(){openArt(true);});
    if(closeBtn) closeBtn.addEventListener('click',function(){
        if(window.history.state && window.history.state.pjStudentArt) window.history.back();
        else closeArt(false);
    });
    if(prevBtn) prevBtn.addEventListener('click',function(){show(index - 1);resetTimer();});
    if(nextBtn) nextBtn.addEventListener('click',function(){show(index + 1);resetTimer();});
    if(imageButton) imageButton.addEventListener('click',function(){openFull(true);});
    if(fullClose) fullClose.addEventListener('click',function(){
        if(window.history.state && window.history.state.pjStudentArtFull) window.history.back();
        else closeFull(false);
    });

    if(modal) modal.addEventListener('click',function(e){
        if(e.target.hasAttribute('data-pj-student-art-close')){
            if(window.history.state && window.history.state.pjStudentArt) window.history.back();
            else closeArt(false);
        }
    });
    if(full) full.addEventListener('click',function(e){
        if(e.target.hasAttribute('data-pj-student-art-full-close')){
            if(window.history.state && window.history.state.pjStudentArtFull) window.history.back();
            else closeFull(false);
        }
    });

    if(viewer){
        viewer.addEventListener('touchstart',function(e){
            if(!e.touches.length) return;
            dragging = true;
            touchStartX = e.touches[0].clientX;
            touchStartY = e.touches[0].clientY;
        },{passive:true});
        viewer.addEventListener('touchend',function(e){
            if(!dragging || !e.changedTouches.length) return;
            dragging = false;
            const dx = e.changedTouches[0].clientX - touchStartX;
            const dy = e.changedTouches[0].clientY - touchStartY;
            if(Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy)){
                if(dx < 0) show(index + 1); else show(index - 1);
                resetTimer();
            }
        },{passive:true});
    }

    document.addEventListener('keydown',function(e){
        if(full && full.classList.contains('pj-open')){
            if(e.key === 'Escape'){
                e.preventDefault();
                if(window.history.state && window.history.state.pjStudentArtFull) window.history.back(); else closeFull(false);
            }
            return;
        }
        if(!modal || !modal.classList.contains('pj-open')) return;
        if(e.key === 'Escape'){
            e.preventDefault();
            if(window.history.state && window.history.state.pjStudentArt) window.history.back(); else closeArt(false);
        }
        if(e.key === 'ArrowLeft'){show(index - 1);resetTimer();}
        if(e.key === 'ArrowRight'){show(index + 1);resetTimer();}
    });

    window.addEventListener('popstate',function(e){
        if(e.state && e.state.pjStudentArtFull){
            openArt(false);
            openFull(false);
            return;
        }
        if(e.state && e.state.pjStudentArt){
            closeFull(false);
            openArt(false);
            return;
        }
        if(full && full.classList.contains('pj-open')) closeFull(false);
        if(modal && modal.classList.contains('pj-open')) closeArt(false);
    });

    if(sourceItems.length) show(0);
})();
</script>

<script>
/* =========================================================
   MODAL BACK BUTTON FIX
   ========================================================= */
(function(){
    const modalMap = {
        courses: {open:'pjOpenCourses', modal:'pjCoursesModal'},
        gallery: {open:'pjOpenGallery', modal:'pjGalleryModal'},
        results: {open:'openResultsModal', modal:'resultsModal'},
        login: {open:'pjHeaderAuth', modal:'pjAuthModal'},
        admission: {open:'admissionBtn', modal:'admissionPopup'}
    };

    function closeModal(type){
        const item = modalMap[type];
        if(!item) return;
        const modal = document.getElementById(item.modal);
        if(!modal) return;
        if(type === 'courses' || type === 'gallery') {
            modal.classList.remove('pj-open');
            modal.setAttribute('aria-hidden','true');
        } else if(type === 'results'){
            modal.classList.remove('active');
            modal.setAttribute('aria-hidden','true');
        } else if(type === 'login'){
            modal.classList.remove('show');
            modal.setAttribute('aria-hidden','true');
        } else if(type === 'admission'){
            modal.style.display = 'none';
            modal.setAttribute('aria-hidden','true');
        }
        document.body.style.overflow = '';
    }
    function closeAll(){
        closeModal('courses');
        closeModal('gallery');
        closeModal('results');
    }

    Object.keys(modalMap).forEach(function(type){
        const btn = document.getElementById(modalMap[type].open);
        if(!btn) return;
        btn.addEventListener('click', function(){
            const modal = document.getElementById(modalMap[type].modal);
            if(!modal) return;
            window.history.pushState({ pjModal: type }, '', window.location.href);
        }, true);
    });

    function leaveModalHistory(){
        if(window.history.state && window.history.state.pjModal){
            window.history.back();
        }
    }

    ['pjCloseCourses','pjCloseGallery','closeResultsModal','pjAuthClose','popupClose'].forEach(function(id){
        const btn = document.getElementById(id);
        if(btn) btn.addEventListener('click', leaveModalHistory, true);
    });

    ['pjCoursesModal','pjGalleryModal','pjAuthModal','admissionPopup'].forEach(function(id){
        const modal = document.getElementById(id);
        if(!modal) return;
        modal.addEventListener('click', function(e){
            if(e.target.hasAttribute('data-pj-course-close') ||
               e.target.hasAttribute('data-pj-gallery-close') ||
               e.target.hasAttribute('data-pj-auth-close')){
                leaveModalHistory();
            }
        }, true);
    });

    const resultsOverlay = document.getElementById('resultsModalOverlay');
    if(resultsOverlay) resultsOverlay.addEventListener('click', leaveModalHistory, true);

    document.addEventListener('keydown', function(e){
        if(e.key !== 'Escape') return;
        if(window.history.state && window.history.state.pjModal){
            e.preventDefault();
            window.history.back();
        }
    }, true);

    window.addEventListener('popstate', function(e){
        closeAll();
    });
})();
</script>

</body>
</html>