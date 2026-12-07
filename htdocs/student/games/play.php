<?php
/*
===========================================================
 PJMC GAMES — PREMIUM QUESTION DASHBOARD
===========================================================
 Flow:
 Bihar Board / CBSE -> Class -> Subject -> this page
 Other Games -> Direct -> this page

 Questions are loaded ONLY from separate JSON files.
 No Level Selection.
===========================================================
*/

if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
    session_start();
}

if (empty($_SESSION['student_id'])) {
    header("Location: ../login.php");
    exit;
}

$config = __DIR__ . '/../../config.php';
if (file_exists($config)) {
    require_once $config;
}

function h($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function slug($v) {
    $v = strtolower(trim((string)$v));
    $v = str_replace([' ', '-', '/', '\\'], '_', $v);
    $v = preg_replace('/[^a-z0-9_]/', '', $v);
    $v = preg_replace('/_+/', '_', $v);
    return trim($v, '_');
}

/* =========================================================
   STUDENT
========================================================= */

$studentId = (int)($_SESSION['student_id'] ?? 0);

$studentName = trim((string)(
    $_SESSION['student_name'] ?? 'Student'
));

$studentPhoto = trim((string)(
    $_SESSION['student_photo'] ?? ''
));

$studentBoard = trim((string)(
    $_SESSION['board'] ??
    $_SESSION['student_board'] ??
    ''
));

$studentClass = trim((string)(
    $_SESSION['class'] ??
    $_SESSION['student_class'] ??
    $_SESSION['class_name'] ??
    ''
));

/*
 * Existing student panel stores photo in:
 * uploads/students/<filename>
 */
if (
    $studentId > 0 &&
    isset($conn) &&
    $conn instanceof PDO
) {
    try {
        $st = $conn->prepare("
            SELECT id, student_name, photo, class
            FROM students
            WHERE id = ?
            LIMIT 1
        ");
        $st->execute([$studentId]);
        $student = $st->fetch(PDO::FETCH_ASSOC);

        if ($student) {
            if (!empty($student['student_name'])) {
                $studentName = $student['student_name'];
            }

            if (!empty($student['photo'])) {
                $studentPhoto = $student['photo'];
            }

            if ($studentClass === '' && !empty($student['class'])) {
                $studentClass = $student['class'];
            }
        }
    } catch (Throwable $e) {
        /* Do not break the game if DB fallback fails. */
    }
}

/* =========================================================
   PHOTO URL
========================================================= */

$photoUrl = '';

if ($studentPhoto !== '') {
    $photoFile = basename(str_replace('\\', '/', $studentPhoto));

    $diskCandidates = [
        __DIR__ . '/../uploads/students/' . $photoFile,
        __DIR__ . '/../../uploads/students/' . $photoFile,
        __DIR__ . '/../uploads/' . $photoFile,
        __DIR__ . '/../../uploads/' . $photoFile
    ];

    foreach ($diskCandidates as $disk) {
        if (is_file($disk)) {
            if (strpos($disk, __DIR__ . '/../uploads/students/') === 0) {
                $photoUrl = '../uploads/students/' . rawurlencode($photoFile);
            } elseif (strpos($disk, __DIR__ . '/../../uploads/students/') === 0) {
                $photoUrl = '../../uploads/students/' . rawurlencode($photoFile);
            } elseif (strpos($disk, __DIR__ . '/../uploads/') === 0) {
                $photoUrl = '../uploads/' . rawurlencode($photoFile);
            } else {
                $photoUrl = '../../uploads/' . rawurlencode($photoFile);
            }
            break;
        }
    }

    if ($photoUrl === '' && preg_match('/^https?:\/\//i', $studentPhoto)) {
        $photoUrl = $studentPhoto;
    }
}

$initial = 'S';
if ($studentName !== '') {
    $initial = mb_strtoupper(
        mb_substr($studentName, 0, 1, 'UTF-8'),
        'UTF-8'
    );
}

/* =========================================================
   GAME PARAMETERS
========================================================= */

$board    = trim((string)($_GET['board'] ?? ''));
$class    = trim((string)($_GET['class'] ?? ''));
$subject  = trim((string)($_GET['subject'] ?? ''));
$category = trim((string)($_GET['category'] ?? ''));
$game     = trim((string)($_GET['game'] ?? ''));

/*
 * If board/class are not sent by index.php,
 * use logged-in student's values.
 */
if ($board === '') {
    $board = $studentBoard;
}
if ($class === '') {
    $class = $studentClass;
}

/* =========================================================
   CATEGORY / FOLDER MAP
========================================================= */

$folders = [
    'bihar_board'       => 'bihar_board',
    'bseb'              => 'bihar_board',
    'cbse'              => 'cbse',
    'kv'                => 'kv',
    'navodaya'          => 'navodaya',
    'sainik'            => 'sainik_school',
    'sainik_school'     => 'sainik_school',
    'nmms'              => 'nmms',
    'bihar_gk'          => 'bihar_gk',
    'general'           => 'general',
    'speed_math'        => 'speed_math',
    'science'           => 'science_challenge',
    'science_challenge' => 'science_challenge',
    'mind_games'        => 'mind_games'
];

$boardSlug    = slug($board);
$categorySlug = slug($category);
$subjectSlug  = slug($subject);

$folder = '';

if (isset($folders[$boardSlug])) {
    $folder = $folders[$boardSlug];
} elseif (isset($folders[$categorySlug])) {
    $folder = $folders[$categorySlug];
}

/* =========================================================
   QUESTION FILE
========================================================= */

$questionFile = '';

if ($folder !== '') {

    preg_match('/\d+/', $class, $cm);
    $classNo = !empty($cm[0]) ? (int)$cm[0] : 0;

    if (
        in_array($folder, ['bihar_board', 'cbse'], true) &&
        $classNo >= 6 &&
        $classNo <= 10 &&
        $subjectSlug !== ''
    ) {
        $questionFile =
            __DIR__ .
            '/questions/' .
            $folder .
            '/class_' .
            $classNo .
            '/' .
            $subjectSlug .
            '.json';
    } else {
        /*
         * Other categories:
         * questions/speed_math/questions.json
         * OR questions/speed_math/speed_math.json
         */
        if ($subjectSlug !== '') {
            $questionFile =
                __DIR__ .
                '/questions/' .
                $folder .
                '/' .
                $subjectSlug .
                '.json';
        } else {
            $questionFile =
                __DIR__ .
                '/questions/' .
                $folder .
                '/questions.json';
        }
    }
}

/* =========================================================
   LOAD JSON
========================================================= */

$questions = [];
$error = '';

if ($questionFile === '') {
    $error = 'Game या Subject की जानकारी नहीं मिली।';
} elseif (!is_file($questionFile)) {
    $error =
        'यह गेम अभी उपलब्ध नहीं है हम इसपर कार्य कर रहे हैं और यह शीघ्र आपके लिए उपलब्ध होगा। ❤️Shivam Kashyap';
} else {
    $raw = file_get_contents($questionFile);
    $data = json_decode($raw, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        $error =
            'JSON file में error है: ' .
            json_last_error_msg();
    } elseif (
        !isset($data['questions']) ||
        !is_array($data['questions'])
    ) {
        $error = 'JSON में questions array नहीं मिला।';
    } else {
        $questions = $data['questions'];
    }
}

/*
 * If the JSON exists but contains no questions, show the same
 * student-friendly "Coming Soon" screen instead of a blank test.
 */
if (!$error && count($questions) === 0) {
    $error = 'इस गेम के लिए प्रश्न अभी तैयार किए जा रहे हैं।';
}

if (!$error && count($questions) > 1) {
    shuffle($questions);
}

/*
 * PJMC Maths Test:
 * Maximum 30 questions.
 * If the JSON has fewer than 30 valid questions,
 * all available questions will be used.
 */
if (!$error && count($questions) > 30) {
    $questions = array_slice($questions, 0, 30);
}

$total = count($questions);

/* =========================================================
   DISPLAY
========================================================= */

$testTitle = $subject !== ''
    ? $subject
    : ($game !== '' ? $game : 'Quiz');

$boardText = $board !== '' ? $board : 'PJMC Games';
$classText = $class !== '' ? 'Class ' . $class : 'Student';

$questionJson = json_encode(
    $questions,
    JSON_UNESCAPED_UNICODE |
    JSON_UNESCAPED_SLASHES
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title><?= h($testTitle) ?> • PJMC Games</title>

<style>
*{box-sizing:border-box;margin:0;padding:0}

:root{
    --blue:#147d9b;
    --blue2:#0e6178;
    --green:#18a765;
    --red:#d84b43;
    --purple:#8e54b7;
    --bg:#f3f6f9;
    --line:#d9e1e7;
    --text:#17212b;
    --muted:#667784;
    --card:#fff;
}

html,body{
    width:100%;
    min-height:100%;
    background:var(--bg);
    color:var(--text);
    font-family:Inter,"Segoe UI",Arial,sans-serif;
}

body{
    overflow-x:hidden;
}

/* TOP */
.top{
    height:64px;
    background:#fff;
    border-bottom:1px solid var(--line);
    display:grid;
    grid-template-columns:1fr auto 1fr;
    align-items:center;
    gap:14px;
    padding:0 18px;
    position:sticky;
    top:0;
    z-index:1000;
    box-shadow:0 2px 12px rgba(15,23,42,.05);
}

.title{
    min-width:0;
    font-size:15px;
    font-weight:800;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
}

.timerBox{
    background:#f7f8fa;
    padding:8px 16px;
    border-radius:8px;
    font-weight:800;
    white-space:nowrap;
}

.timer{
    font-variant-numeric:tabular-nums;
    letter-spacing:1px;
}

.fullBtn{
    justify-self:end;
    border:1px solid var(--blue);
    background:#fff;
    color:var(--blue2);
    border-radius:6px;
    padding:9px 15px;
    font-weight:700;
    cursor:pointer;
}

/* PROFILE */
.profileBar{
    background:#fff;
    border-bottom:1px solid var(--line);
    padding:9px 18px;
    display:flex;
    align-items:center;
    gap:12px;
}

.avatar{
    width:44px;
    height:44px;
    border-radius:50%;
    object-fit:cover;
    border:2px solid #d9edf4;
    background:#e9f1f5;
}

.initial{
    width:44px;
    height:44px;
    border-radius:50%;
    background:linear-gradient(135deg,#1683a1,#07546c);
    color:#fff;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:18px;
    font-weight:900;
}

.studentName{
    font-size:15px;
    font-weight:900;
}

.studentMeta{
    margin-top:2px;
    color:var(--muted);
    font-size:12px;
}

/* MAIN */
.layout{
    display:grid;
    grid-template-columns:minmax(0,1fr) 330px;
    min-height:calc(100vh - 117px);
}

.main{
    min-width:0;
    padding:18px 18px 86px;
}

.sectionBar{
    height:46px;
    background:#fff;
    border:1px solid var(--line);
    border-radius:10px;
    display:flex;
    align-items:center;
    gap:16px;
    padding:0 14px;
    margin-bottom:14px;
}

.sectionLabel{
    font-size:12px;
    color:var(--muted);
    font-weight:800;
}

.testTab{
    background:var(--blue);
    color:#fff;
    padding:8px 32px;
    border-radius:5px;
    font-weight:800;
    font-size:13px;
}

/* QUESTION */
.questionCard{
    background:#fff;
    border:1px solid var(--line);
    border-radius:14px;
    overflow:hidden;
    box-shadow:0 12px 30px rgba(15,23,42,.05);
}

.qHead{
    padding:15px 18px;
    border-bottom:1px solid var(--line);
    display:flex;
    justify-content:space-between;
    gap:10px;
    align-items:center;
}

.qNo{
    font-size:15px;
    font-weight:900;
}

.marks{
    display:flex;
    align-items:center;
    gap:7px;
    font-size:12px;
    color:var(--muted);
}

.markPlus,.markMinus{
    color:#fff;
    padding:4px 8px;
    border-radius:12px;
    font-weight:900;
}

.markPlus{background:var(--green)}
.markMinus{background:var(--red)}

.qBody{
    padding:24px 20px 28px;
}

.questionText{
    font-size:clamp(19px,2.2vw,25px);
    line-height:1.65;
    font-weight:700;
    margin-bottom:25px;
}

.options{
    display:grid;
    gap:10px;
}

.option{
    width:100%;
    min-height:54px;
    background:#fff;
    border:1px solid #dce2e7;
    border-radius:9px;
    padding:12px 14px;
    display:flex;
    align-items:flex-start;
    gap:12px;
    text-align:left;
    cursor:pointer;
    font-size:16px;
    line-height:1.5;
    transition:.18s ease;
}

.option:hover{
    border-color:#8ebdcc;
    background:#f8fcfd;
}

.option.selected{
    border:2px solid var(--blue);
    background:#edf8fb;
}

.optLetter{
    flex:0 0 30px;
    height:30px;
    border-radius:8px;
    background:#edf1f4;
    display:flex;
    align-items:center;
    justify-content:center;
    font-weight:900;
}

.option.selected .optLetter{
    background:var(--blue);
    color:#fff;
}

/* BOTTOM */
.bottomBar{
    position:fixed;
    left:0;
    right:330px;
    bottom:0;
    z-index:900;
    min-height:62px;
    background:#fff;
    border-top:1px solid var(--line);
    padding:9px 17px;
    display:flex;
    gap:8px;
    align-items:center;
}

.action{
    border:1px solid #cdd7de;
    background:#fff;
    color:#23313d;
    border-radius:7px;
    padding:11px 14px;
    font-weight:800;
    cursor:pointer;
}

.action.primary{
    margin-left:auto;
    border-color:#14a8c5;
    background:#14a8c5;
    color:#fff;
}

.action.review{
    background:#fff8e8;
    border-color:#e7bd58;
}

/* SIDE */
.side{
    background:#dff3fb;
    border-left:1px solid #c8e4ee;
    position:sticky;
    top:117px;
    height:calc(100vh - 117px);
    overflow:auto;
}

.sideStats{
    padding:14px 12px;
    display:flex;
    flex-wrap:wrap;
    gap:9px 13px;
    border-bottom:1px solid #c8e4ee;
}

.stat{
    font-size:12px;
    display:flex;
    align-items:center;
    gap:5px;
}

.dot{
    width:22px;
    height:22px;
    border-radius:50%;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    color:#fff;
    font-size:11px;
    font-weight:900;
}

.dAnswered{background:#16a765}
.dMarked{background:#9052b8}
.dNot{background:#cf463e}
.dVisited{background:#7d8790}

.sideTitle{
    padding:14px 12px;
    background:#b9dfec;
    font-weight:900;
    font-size:14px;
}

.palette{
    padding:16px 12px;
    display:grid;
    grid-template-columns:repeat(5,1fr);
    gap:10px;
}

.pal{
    height:31px;
    background:#fff;
    border:1px solid #7f8c94;
    border-radius:4px;
    cursor:pointer;
    font-weight:800;
}

.pal.current{
    outline:3px solid rgba(20,125,155,.25);
    border-color:var(--blue);
}

.pal.answered{
    background:#16a765;
    border-color:#16a765;
    color:#fff;
}

.pal.marked{
    background:#9052b8;
    border-color:#9052b8;
    color:#fff;
}

.pal.markedAnswered{
    background:linear-gradient(135deg,#16a765 50%,#9052b8 50%);
    color:#fff;
}

.sideBottom{
    position:absolute;
    left:0;
    right:0;
    bottom:0;
    background:#dff3fb;
    padding:10px 12px;
    border-top:1px solid #c8e4ee;
}

.sideBtn{
    width:100%;
    margin-top:7px;
    min-height:42px;
    border:1px solid #8cc4da;
    background:#d8ebf7;
    border-radius:5px;
    font-weight:800;
    cursor:pointer;
}

.sideBtn.submit{
    background:#17b1c9;
    border-color:#17b1c9;
    color:#fff;
}

/* =========================================================
   PREMIUM QUESTIONS COMING SOON / UNAVAILABLE SCREEN
   ---------------------------------------------------------
   Self-contained: no external image/file required.
   The illustration is an inline SVG + CSS glow animation.
   Mobile-first and lightweight.
   ========================================================= */

.errorPage{
    min-height:100dvh;
    position:relative;
    overflow:hidden;
    display:flex;
    align-items:center;
    justify-content:center;
    padding:28px 18px 34px;
    background:
        radial-gradient(circle at 18% 14%, rgba(19,168,197,.18), transparent 28%),
        radial-gradient(circle at 84% 16%, rgba(142,84,183,.18), transparent 30%),
        radial-gradient(circle at 50% 100%, rgba(20,125,155,.13), transparent 38%),
        linear-gradient(145deg,#eef8fb 0%,#f6f8fc 50%,#f3effb 100%);
}

.errorPage::before,
.errorPage::after{
    content:"";
    position:absolute;
    border-radius:50%;
    pointer-events:none;
    filter:blur(2px);
}

.errorPage::before{
    width:360px;
    height:360px;
    left:-190px;
    top:-160px;
    background:radial-gradient(circle,rgba(20,168,197,.14),transparent 68%);
    animation:pjmcOrbitGlow 7s ease-in-out infinite;
}

.errorPage::after{
    width:310px;
    height:310px;
    right:-160px;
    bottom:-145px;
    background:radial-gradient(circle,rgba(112,72,166,.13),transparent 70%);
    animation:pjmcOrbitGlow 9s ease-in-out infinite reverse;
}

.errorParticle{
    position:absolute;
    width:5px;
    height:5px;
    border-radius:50%;
    background:rgba(14,112,135,.28);
    box-shadow:0 0 14px rgba(20,168,197,.30);
    animation:pjmcTwinkle 3.2s ease-in-out infinite;
}

.errorParticle.p1{left:14%;top:23%;animation-delay:.2s}
.errorParticle.p2{left:78%;top:29%;animation-delay:1.1s}
.errorParticle.p3{left:23%;bottom:22%;animation-delay:1.8s}
.errorParticle.p4{right:17%;bottom:28%;animation-delay:.7s}
.errorParticle.p5{left:51%;top:11%;animation-delay:2.2s}

.errorCard{
    width:min(690px,100%);
    position:relative;
    z-index:2;
    padding:34px 30px 30px;
    text-align:center;
    border:1px solid rgba(255,255,255,.78);
    border-radius:30px;
    background:
        linear-gradient(145deg,rgba(255,255,255,.90),rgba(245,250,252,.78));
    box-shadow:
        0 35px 90px rgba(15,23,42,.15),
        0 10px 35px rgba(20,168,197,.10),
        inset 0 1px 0 rgba(255,255,255,.98);
    backdrop-filter:blur(18px) saturate(125%);
    -webkit-backdrop-filter:blur(18px) saturate(125%);
}

.errorCard::before{
    content:"";
    position:absolute;
    inset:1px;
    border-radius:29px;
    padding:1px;
    background:
        linear-gradient(
            120deg,
            rgba(255,255,255,.95),
            rgba(19,168,197,.18),
            rgba(142,84,183,.16),
            rgba(255,255,255,.72)
        );
    -webkit-mask:
        linear-gradient(#000 0 0) content-box,
        linear-gradient(#000 0 0);
    -webkit-mask-composite:xor;
            mask-composite:exclude;
    pointer-events:none;
}

.errorBadge{
    display:inline-flex;
    align-items:center;
    gap:8px;
    min-height:30px;
    padding:7px 12px;
    border-radius:999px;
    border:1px solid rgba(20,125,155,.14);
    background:rgba(255,255,255,.62);
    color:#0c7188;
    font-size:10px;
    font-weight:950;
    letter-spacing:1.2px;
    box-shadow:
        0 7px 18px rgba(15,23,42,.05),
        inset 0 1px 0 rgba(255,255,255,.95);
}

.errorBadgeDot{
    width:7px;
    height:7px;
    border-radius:50%;
    background:#16a8c5;
    box-shadow:0 0 0 4px rgba(22,168,197,.11),0 0 12px rgba(22,168,197,.44);
    animation:pjmcPulseDot 1.8s ease-in-out infinite;
}

.errorArt{
    width:min(270px,72vw);
    margin:14px auto 4px;
    position:relative;
}

.errorArtGlow{
    position:absolute;
    inset:12% 9%;
    border-radius:50%;
    background:radial-gradient(circle,rgba(20,168,197,.24),rgba(112,72,166,.10) 45%,transparent 72%);
    filter:blur(16px);
    animation:pjmcArtGlow 3.5s ease-in-out infinite;
}

.errorArtSvg{
    display:block;
    width:100%;
    height:auto;
    position:relative;
    z-index:1;
    filter:drop-shadow(0 18px 28px rgba(15,23,42,.10));
}

.errorSpark{
    transform-origin:center;
    animation:pjmcSpark 2.8s ease-in-out infinite;
}

.errorSpark.s2{animation-delay:.45s}
.errorSpark.s3{animation-delay:.9s}
.errorSpark.s4{animation-delay:1.35s}
.errorSpark.s5{animation-delay:1.8s}

.errorTitle{
    margin-top:4px;
    font-size:clamp(30px,5vw,50px);
    line-height:1.02;
    font-weight:950;
    letter-spacing:-1.7px;
    background:linear-gradient(110deg,#0a6e87 0%,#13a8c5 45%,#7048a6 100%);
    -webkit-background-clip:text;
    background-clip:text;
    color:transparent;
    text-wrap:balance;
}

.errorLead{
    max-width:520px;
    margin:13px auto 0;
    color:#405361;
    font-size:clamp(14px,2vw,16px);
    line-height:1.65;
    font-weight:650;
}

.errorLead strong{
    color:#1e3340;
    font-weight:900;
}

.errorMessage{
    max-width:500px;
    margin:16px auto 0;
    padding:12px 15px;
    border-radius:16px;
    border:1px solid rgba(20,125,155,.12);
    background:rgba(238,249,252,.72);
    color:#536875;
    font-size:11px;
    line-height:1.55;
    font-weight:700;
}

.errorActions{
    display:flex;
    justify-content:center;
    gap:10px;
    flex-wrap:wrap;
    margin-top:22px;
}

.errorBtn{
    min-height:46px;
    min-width:170px;
    padding:11px 20px;
    border-radius:14px;
    border:1px solid rgba(148,163,184,.22);
    background:rgba(255,255,255,.82);
    color:#2d4350;
    text-decoration:none;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:8px;
    font-size:12px;
    font-weight:900;
    box-shadow:
        0 10px 24px rgba(15,23,42,.07),
        inset 0 1px 0 rgba(255,255,255,.98);
    transition:transform .18s ease,box-shadow .18s ease,background .18s ease;
}

.errorBtn:hover{
    transform:translateY(-2px);
    box-shadow:
        0 14px 30px rgba(15,23,42,.10),
        inset 0 1px 0 rgba(255,255,255,.98);
}

.errorBtn:active{
    transform:translateY(0) scale(.985);
}

.errorBtn.primary{
    color:#fff;
    border-color:rgba(34,211,238,.38);
    background:
        linear-gradient(135deg,#0b7b94 0%,#13a8c5 54%,#0d6d87 100%);
    box-shadow:
        0 13px 28px rgba(13,126,152,.23),
        inset 0 1px 0 rgba(255,255,255,.18);
}

.errorFooter{
    margin-top:19px;
    color:#84939c;
    font-size:9px;
    font-weight:800;
    letter-spacing:.6px;
}

@keyframes pjmcOrbitGlow{
    0%,100%{transform:translate3d(0,0,0) scale(1)}
    50%{transform:translate3d(0,14px,0) scale(1.06)}
}

@keyframes pjmcTwinkle{
    0%,100%{opacity:.22;transform:scale(.7)}
    50%{opacity:.95;transform:scale(1.35)}
}

@keyframes pjmcPulseDot{
    0%,100%{transform:scale(.9);opacity:.75}
    50%{transform:scale(1.18);opacity:1}
}

@keyframes pjmcArtGlow{
    0%,100%{transform:scale(.95);opacity:.72}
    50%{transform:scale(1.08);opacity:1}
}

@keyframes pjmcSpark{
    0%,100%{opacity:.55;transform:scale(.9) rotate(0deg)}
    50%{opacity:1;transform:scale(1.18) rotate(8deg)}
}


@media(max-width:520px){

    .errorPage{
        padding:16px 12px 22px;
        align-items:center;
    }

    .errorCard{
        padding:24px 16px 21px;
        border-radius:24px;
    }

    .errorCard::before{
        border-radius:23px;
    }

    .errorBadge{
        min-height:28px;
        padding:6px 10px;
        font-size:9px;
        letter-spacing:1px;
    }

    .errorArt{
        width:min(235px,72vw);
        margin-top:11px;
    }

    .errorTitle{
        margin-top:2px;
        font-size:clamp(29px,9vw,40px);
        letter-spacing:-1.2px;
    }

    .errorLead{
        margin-top:11px;
        font-size:13px;
        line-height:1.58;
    }

    .errorMessage{
        margin-top:13px;
        padding:10px 11px;
        font-size:10px;
        line-height:1.5;
    }

    .errorActions{
        margin-top:17px;
        gap:8px;
        flex-direction:column;
    }

    .errorBtn{
        width:100%;
        min-width:0;
        min-height:44px;
        font-size:11px;
        border-radius:13px;
    }

    .errorFooter{
        margin-top:15px;
        font-size:8px;
        letter-spacing:.45px;
    }
}

@media(prefers-reduced-motion:reduce){
    .errorPage::before,
    .errorPage::after,
    .errorParticle,
    .errorBadgeDot,
    .errorArtGlow,
    .errorSpark{
        animation:none !important;
    }

    .errorBtn{
        transition:none;
    }
}

/* MOBILE */
@media(max-width:900px){

    .top{
        grid-template-columns:1fr auto;
        height:auto;
        min-height:58px;
        padding:8px 10px;
    }

    .title{
        grid-column:1/2;
    }

    .timerBox{
        grid-column:2;
        grid-row:1;
        padding:7px 9px;
        font-size:13px;
    }

    .fullBtn{
        display:none;
    }

    .profileBar{
        padding:8px 11px;
    }

    .layout{
        display:block;
        min-height:0;
    }

    .main{
        padding:10px 10px 84px;
    }

    .sectionBar{
        margin-bottom:10px;
        height:40px;
    }

    .testTab{
        padding:7px 20px;
    }

    .qHead{
        padding:12px;
    }

    .qBody{
        padding:18px 13px 20px;
    }

    .questionText{
        font-size:18px;
        line-height:1.55;
        margin-bottom:18px;
    }

    .option{
        font-size:15px;
        min-height:52px;
        padding:11px;
    }

    .side{
        position:fixed;
        top:0;
        right:-100%;
        width:min(340px,92vw);
        height:100vh;
        z-index:2000;
        transition:right .25s ease;
        box-shadow:-15px 0 45px rgba(15,23,42,.2);
    }

    .side.open{
        right:0;
    }

    .sideBottom{
        position:absolute;
    }

    .bottomBar{
        right:0;
        min-height:62px;
        padding:7px;
        gap:6px;
    }

    .action{
        padding:10px 8px;
        font-size:11px;
        flex:1;
    }

    .action.primary{
        margin-left:0;
    }

    .mobilePalette{
        display:block !important;
    }
}

.mobilePalette{
    display:none;
}

/* =========================================================
   PJMC PREMIUM GLASS POPUPS
   Instructions + Submit Confirmation
   ========================================================= */

.pjmcPopupOverlay{
    position:fixed;
    inset:0;
    z-index:5000;
    display:none;
    align-items:center;
    justify-content:center;
    padding:16px;
    background:rgba(2,8,23,.62);
    backdrop-filter:blur(12px) saturate(125%);
    -webkit-backdrop-filter:blur(12px) saturate(125%);
}

.pjmcPopupOverlay.show{
    display:flex;
    animation:pjmcOverlayIn .18s ease both;
}

.pjmcPopup{
    width:min(470px,100%);
    max-height:min(82vh,640px);
    overflow:auto;
    position:relative;
    border-radius:26px;
    border:1px solid rgba(255,255,255,.60);
    background:
        linear-gradient(
            145deg,
            rgba(255,255,255,.95),
            rgba(241,248,251,.90)
        );
    box-shadow:
        0 35px 100px rgba(0,0,0,.30),
        0 8px 28px rgba(20,168,197,.10),
        inset 0 1px 0 rgba(255,255,255,.95);
    padding:22px;
    transform:translateY(12px) scale(.97);
    animation:pjmcPopupIn .24s cubic-bezier(.2,.8,.2,1) forwards;
}

.pjmcPopup::before{
    content:"";
    position:absolute;
    width:190px;
    height:190px;
    right:-90px;
    top:-100px;
    border-radius:50%;
    background:radial-gradient(
        circle,
        rgba(20,168,197,.18),
        transparent 68%
    );
    pointer-events:none;
}

.pjmcPopup::after{
    content:"";
    position:absolute;
    width:150px;
    height:150px;
    left:-80px;
    bottom:-85px;
    border-radius:50%;
    background:radial-gradient(
        circle,
        rgba(142,84,183,.13),
        transparent 70%
    );
    pointer-events:none;
}

.pjmcPopupHead{
    display:flex;
    align-items:center;
    gap:12px;
    position:relative;
    z-index:1;
}

.pjmcPopupIcon{
    width:48px;
    height:48px;
    flex:none;
    border-radius:15px;
    display:flex;
    align-items:center;
    justify-content:center;
    color:#fff;
    font-size:20px;
    font-weight:950;
    background:
        linear-gradient(
            135deg,
            #0f879f,
            #13a8c5 55%,
            #7048a6
        );
    box-shadow:
        0 10px 24px rgba(20,168,197,.20),
        inset 0 1px 0 rgba(255,255,255,.22);
}

.pjmcPopupTitle{
    font-size:20px;
    line-height:1.1;
    font-weight:950;
    color:#12202a;
}

.pjmcPopupSub{
    margin-top:4px;
    color:#6b7b87;
    font-size:10px;
    font-weight:700;
}

.pjmcPopupClose{
    position:absolute;
    right:18px;
    top:18px;
    width:34px;
    height:34px;
    border:1px solid rgba(148,163,184,.22);
    border-radius:50%;
    background:rgba(255,255,255,.72);
    color:#334155;
    font-size:19px;
    cursor:pointer;
    box-shadow:
        0 6px 15px rgba(15,23,42,.07),
        inset 0 1px 0 rgba(255,255,255,.9);
    transition:.18s ease;
    z-index:2;
}

.pjmcPopupClose:hover{
    transform:rotate(6deg) scale(1.04);
    background:#fff;
}

.pjmcPopupBody{
    position:relative;
    z-index:1;
    margin-top:18px;
}

.pjmcInfoItem{
    display:flex;
    align-items:flex-start;
    gap:10px;
    padding:12px 13px;
    margin-top:9px;
    border-radius:15px;
    border:1px solid rgba(148,163,184,.18);
    background:rgba(255,255,255,.62);
    box-shadow:
        0 6px 17px rgba(15,23,42,.04),
        inset 0 1px 0 rgba(255,255,255,.85);
}

.pjmcInfoNo{
    width:26px;
    height:26px;
    flex:none;
    border-radius:9px;
    display:flex;
    align-items:center;
    justify-content:center;
    background:linear-gradient(135deg,#e9f9fc,#d8f1f7);
    color:#0e7087;
    font-size:10px;
    font-weight:950;
}

.pjmcInfoText{
    color:#334155;
    font-size:12px;
    line-height:1.55;
    font-weight:650;
}

.pjmcPopupActions{
    position:relative;
    z-index:1;
    display:flex;
    gap:9px;
    margin-top:18px;
}

.pjmcPopupBtn{
    flex:1;
    min-height:44px;
    border-radius:13px;
    padding:10px 13px;
    border:1px solid rgba(148,163,184,.24);
    background:rgba(255,255,255,.78);
    color:#334155;
    font-weight:850;
    font-size:11px;
    cursor:pointer;
    box-shadow:
        0 8px 20px rgba(15,23,42,.06),
        inset 0 1px 0 rgba(255,255,255,.92);
    transition:.18s ease;
}

.pjmcPopupBtn:hover{
    transform:translateY(-2px);
    box-shadow:
        0 12px 26px rgba(15,23,42,.09),
        inset 0 1px 0 rgba(255,255,255,.95);
}

.pjmcPopupBtn:active{
    transform:translateY(0) scale(.985);
}

.pjmcPopupBtn.primary{
    color:#fff;
    border-color:rgba(34,211,238,.42);
    background:
        linear-gradient(
            135deg,
            #0b7b94,
            #13a8c5 55%,
            #0d6d87
        );
    box-shadow:
        0 12px 28px rgba(13,126,152,.22),
        inset 0 1px 0 rgba(255,255,255,.18);
}

.pjmcPopupBtn.danger{
    color:#fff;
    border-color:rgba(248,113,113,.40);
    background:
        linear-gradient(
            135deg,
            #dc4b43,
            #ef675e 55%,
            #bd3932
        );
    box-shadow:
        0 12px 28px rgba(184,54,48,.18),
        inset 0 1px 0 rgba(255,255,255,.16);
}

.pjmcSubmitSummary{
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:9px;
    margin-top:15px;
}

.pjmcSummaryBox{
    padding:11px 9px;
    border-radius:14px;
    background:rgba(255,255,255,.68);
    border:1px solid rgba(148,163,184,.18);
    text-align:center;
}

.pjmcSummaryValue{
    font-size:18px;
    font-weight:950;
    color:#12202a;
}

.pjmcSummaryLabel{
    margin-top:3px;
    font-size:8px;
    color:#71818c;
    font-weight:850;
    text-transform:uppercase;
    letter-spacing:.6px;
}

@keyframes pjmcOverlayIn{
    from{opacity:0}
    to{opacity:1}
}

@keyframes pjmcPopupIn{
    to{
        opacity:1;
        transform:translateY(0) scale(1);
    }
}

@media(max-width:520px){
    .pjmcPopupOverlay{
        padding:10px;
    }

    .pjmcPopup{
        width:100%;
        max-height:88vh;
        padding:18px;
        border-radius:22px;
    }

    .pjmcPopupTitle{
        font-size:18px;
    }

    .pjmcPopupSub{
        font-size:9px;
    }

    .pjmcInfoText{
        font-size:11px;
    }

    .pjmcPopupActions{
        gap:7px;
    }

    .pjmcPopupBtn{
        min-height:46px;
        font-size:10px;
    }
}


/* =========================================================
   SWIPE NAVIGATION + PREMIUM EXIT LAYER
   No visible left/right question buttons.
   ========================================================= */

.questionCard{
    touch-action:pan-y;
    -webkit-user-select:none;
    user-select:none;
}

.qBody{
    position:relative;
}

.swipeHint{
    display:none;
    text-align:center;
    margin:8px auto 0;
    color:#7b8a95;
    font-size:9px;
    font-weight:800;
    letter-spacing:.65px;
    opacity:.72;
}

.swipeHint.show{
    display:block;
}

.swipeFlash{
    position:absolute;
    inset:0;
    pointer-events:none;
    border-radius:inherit;
    opacity:0;
    z-index:5;
}

.swipeFlash.next{
    animation:swipeFlashNext .24s ease;
}

.swipeFlash.prev{
    animation:swipeFlashPrev .24s ease;
}

@keyframes swipeFlashNext{
    0%{opacity:0;transform:translateX(-14px)}
    40%{opacity:.16}
    100%{opacity:0;transform:translateX(0)}
}

@keyframes swipeFlashPrev{
    0%{opacity:0;transform:translateX(14px)}
    40%{opacity:.16}
    100%{opacity:0;transform:translateX(0)}
}

/* Premium exit popup */
#pjmcExitPopup .pjmcPopupIcon{
    background:linear-gradient(135deg,#dc4b43,#ef675e 55%,#8d3e86);
}

#pjmcExitPopup .pjmcPopup{
    box-shadow:
        0 38px 110px rgba(0,0,0,.34),
        0 10px 30px rgba(220,75,67,.10),
        inset 0 1px 0 rgba(255,255,255,.96);
}

#pjmcExitPopup .pjmcInfoItem{
    background:rgba(255,248,248,.64);
    border-color:rgba(248,113,113,.13);
}

@media(max-width:520px){
    .swipeHint{
        display:block;
    }
}

</style>
</head>

<body>

<?php if ($error): ?>

<div class="errorPage">

    <span class="errorParticle p1"></span>
    <span class="errorParticle p2"></span>
    <span class="errorParticle p3"></span>
    <span class="errorParticle p4"></span>
    <span class="errorParticle p5"></span>

    <section class="errorCard" aria-labelledby="questionsComingTitle">

        <div class="errorBadge">
            <span class="errorBadgeDot"></span>
            PJMC GAMES
            <span class="errorBadgeDot"></span>
        </div>

        <div class="errorArt" aria-hidden="true">
            <div class="errorArtGlow"></div>

            <svg class="errorArtSvg"
                 viewBox="0 0 420 270"
                 role="img"
                 aria-label="Questions coming soon">
                <defs>
                    <linearGradient id="pjmcBook" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0%" stop-color="#0b7b94"/>
                        <stop offset="58%" stop-color="#13a8c5"/>
                        <stop offset="100%" stop-color="#7048a6"/>
                    </linearGradient>

                    <linearGradient id="pjmcPage" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="#ffffff"/>
                        <stop offset="100%" stop-color="#e8f4f8"/>
                    </linearGradient>

                    <linearGradient id="pjmcStar" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0%" stop-color="#13a8c5"/>
                        <stop offset="100%" stop-color="#7048a6"/>
                    </linearGradient>

                    <filter id="pjmcSoftShadow"
                            x="-30%" y="-30%" width="160%" height="170%">
                        <feDropShadow dx="0" dy="16" stdDeviation="12"
                                      flood-color="#163746" flood-opacity=".16"/>
                    </filter>
                </defs>

                <!-- soft orbit -->
                <ellipse cx="210" cy="205" rx="138" ry="24"
                         fill="none"
                         stroke="rgba(20,168,197,.22)"
                         stroke-width="2"
                         stroke-dasharray="5 8"/>

                <!-- floating sparkle -->
                <g class="errorSpark s1">
                    <path d="M66 67 L71 81 L85 86 L71 91 L66 106 L61 91 L47 86 L61 81 Z"
                          fill="url(#pjmcStar)"/>
                </g>

                <g class="errorSpark s2">
                    <path d="M342 66 L346 77 L357 81 L346 85 L342 96 L338 85 L327 81 L338 77 Z"
                          fill="#13a8c5"/>
                </g>

                <g class="errorSpark s3">
                    <path d="M310 167 L313 175 L321 178 L313 181 L310 189 L307 181 L299 178 L307 175 Z"
                          fill="#7048a6"/>
                </g>

                <g class="errorSpark s4">
                    <circle cx="91" cy="166" r="5" fill="#13a8c5"/>
                </g>

                <g class="errorSpark s5">
                    <circle cx="339" cy="128" r="4" fill="#7048a6"/>
                </g>

                <!-- glow ring -->
                <circle cx="210" cy="132" r="78"
                        fill="rgba(19,168,197,.07)"
                        stroke="rgba(19,168,197,.11)"
                        stroke-width="2"/>

                <!-- open book -->
                <g filter="url(#pjmcSoftShadow)">
                    <path d="M98 126
                             C125 110 161 108 193 124
                             L210 134
                             L227 124
                             C259 108 295 110 322 126
                             L314 198
                             C285 184 255 184 227 198
                             L210 207
                             L193 198
                             C165 184 135 184 106 198
                             Z"
                          fill="url(#pjmcPage)"
                          stroke="#cfe5ec"
                          stroke-width="3"/>

                    <path d="M210 134 L210 207"
                          stroke="#8ec7d5"
                          stroke-width="3"
                          stroke-linecap="round"/>

                    <path d="M119 136 C143 127 168 128 191 140"
                          fill="none"
                          stroke="#b7dfe8"
                          stroke-width="5"
                          stroke-linecap="round"/>

                    <path d="M301 136 C277 127 252 128 229 140"
                          fill="none"
                          stroke="#b7dfe8"
                          stroke-width="5"
                          stroke-linecap="round"/>

                    <path d="M117 151 C143 143 168 145 191 156"
                          fill="none"
                          stroke="#d3e9ef"
                          stroke-width="5"
                          stroke-linecap="round"/>

                    <path d="M303 151 C277 143 252 145 229 156"
                          fill="none"
                          stroke="#d3e9ef"
                          stroke-width="5"
                          stroke-linecap="round"/>

                    <path d="M113 171 C140 164 166 166 190 177"
                          fill="none"
                          stroke="#d3e9ef"
                          stroke-width="5"
                          stroke-linecap="round"/>

                    <path d="M307 171 C280 164 254 166 230 177"
                          fill="none"
                          stroke="#d3e9ef"
                          stroke-width="5"
                          stroke-linecap="round"/>
                </g>

                <!-- floating question bubble -->
                <g filter="url(#pjmcSoftShadow)">
                    <rect x="158" y="55" width="104" height="66" rx="22"
                          fill="url(#pjmcBook)"/>
                    <path d="M188 118 L176 137 L204 120"
                          fill="url(#pjmcBook)"/>

                    <text x="210"
                          y="101"
                          text-anchor="middle"
                          font-size="42"
                          font-family="Inter,Segoe UI,Arial,sans-serif"
                          font-weight="900"
                          fill="#fff">?</text>
                </g>

                <!-- tiny light points -->
                <circle cx="137" cy="79" r="3" fill="#fff" opacity=".9"/>
                <circle cx="281" cy="93" r="3" fill="#fff" opacity=".86"/>
                <circle cx="175" cy="208" r="2.8" fill="#13a8c5" opacity=".7"/>
                <circle cx="252" cy="218" r="2.8" fill="#7048a6" opacity=".7"/>
            </svg>
        </div>

        <h1 class="errorTitle" id="questionsComingTitle">
            Questions Coming Soon
        </h1>

        <p class="errorLead">
            <strong><?= h($testTitle) ?></strong> के लिए नए questions तैयार किए जा रहे हैं।
            बहुत जल्द यह section आपके लिए उपलब्ध होगा।
        </p>

        <div class="errorMessage">
            अभी इस game में attempt करने के लिए कोई question उपलब्ध नहीं है।
            कृपया थोड़ी देर बाद दोबारा check करें।
        </div>

        <div class="errorActions">
            <a class="errorBtn primary" href="index.php">
                <span aria-hidden="true">←</span>
                Back to Games
            </a>
            <a class="errorBtn" href="">
                <span aria-hidden="true">↻</span>
                Refresh
            </a>
        </div>

        <div class="errorFooter">
            LEARN • PRACTICE • GROW &nbsp;•&nbsp; Shivam Kashyap❤️
        </div>

    </section>
</div>

<?php else: ?>

<header class="top">

    <div class="title">
        <?= h($testTitle) ?>
        •
        <?= h($boardText) ?>
        •
        <?= h($classText) ?>
    </div>

    <div class="timerBox">
        Time Left
        <span class="timer" id="timer">30:00</span>
    </div>

    <button class="fullBtn" type="button" onclick="toggleFullscreen()">
        Switch Full Screen
    </button>

</header>


<!-- STUDENT PROFILE -->
<div class="profileBar">

    <?php if ($photoUrl !== ''): ?>

        <img
            src="<?= h($photoUrl) ?>"
            class="avatar"
            alt="<?= h($studentName) ?>"
            onerror="this.style.display='none';this.nextElementSibling.style.display='flex';"
        >

        <div class="initial" style="display:none">
            <?= h($initial) ?>
        </div>

    <?php else: ?>

        <div class="initial">
            <?= h($initial) ?>
        </div>

    <?php endif; ?>

    <div>
        <div class="studentName">
            <?= h($studentName) ?>
        </div>

        <div class="studentMeta">
            <?= h($boardText) ?>
            •
            <?= h($classText) ?>
            •
            <?= h($testTitle) ?>
        </div>
    </div>

</div>


<div class="layout">

    <main class="main">

        <div class="sectionBar">
            <span class="sectionLabel">SECTIONS</span>
            <span class="testTab">Test</span>
        </div>


        <section class="questionCard" id="questionCard">

            <div class="qHead">

                <div class="qNo" id="qNo">
                    Question No. 1
                </div>

                <div class="marks">
                    Marks
                    <span class="markPlus">+2</span>
                    <span class="markMinus">-0.5</span>
                </div>

            </div>


            <div class="qBody">

                <div
                    class="questionText"
                    id="questionText"
                ></div>

                <div class="swipeFlash" id="swipeFlash"></div>

                <div
                    class="options"
                    id="options"
                ></div>

                <div class="swipeHint">
                    Swipe left / right to change question
                </div>

            </div>

        </section>

    </main>


    <!-- QUESTION PALETTE -->
    <aside class="side" id="side">

        <div class="sideStats">

            <div class="stat">
                <span class="dot dAnswered" id="answeredCount">0</span>
                Answered
            </div>

            <div class="stat">
                <span class="dot dMarked" id="markedCount">0</span>
                Marked
            </div>

            <div class="stat">
                <span class="dot dVisited" id="visitedCount">0</span>
                Not Visited
            </div>

            <div class="stat">
                <span class="dot dNot" id="notAnsweredCount"><?= $total ?></span>
                Not Answered
            </div>

        </div>


        <div class="sideTitle">
            SECTION : <?= h($testTitle) ?>
        </div>


        <div
            class="palette"
            id="palette"
        ></div>


        <div class="sideBottom">

            <button
                type="button"
                class="sideBtn"
                onclick="closePalette()"
            >
                Question Paper
            </button>

            <button
                type="button"
                class="sideBtn"
                onclick="showInstructions()"
            >
                Instructions
            </button>

            <button
                type="button"
                class="sideBtn submit"
                onclick="submitTest()"
            >
                Submit Test
            </button>

        </div>

    </aside>

</div>


<!-- BOTTOM ACTIONS -->
<div class="bottomBar">

    <button
        type="button"
        class="action review"
        onclick="markAndNext()"
    >
        Mark for Review & Next
    </button>

    <button
        type="button"
        class="action"
        onclick="clearResponse()"
    >
        Clear Response
    </button>

    <button
        type="button"
        class="action primary"
        onclick="saveAndNext()"
    >
        Save & Next
    </button>

    <button
        type="button"
        class="action mobilePalette"
        onclick="openPalette()"
    >
        Questions
    </button>

</div>



<!-- =========================================================
     PREMIUM EXIT TEST POPUP
     ========================================================= -->
<div class="pjmcPopupOverlay" id="pjmcExitPopup" onclick="pjmcOverlayClose(event,'pjmcExitPopup')">
    <div class="pjmcPopup">
        <button class="pjmcPopupClose" type="button"
                onclick="pjmcClosePopup('pjmcExitPopup')">×</button>

        <div class="pjmcPopupHead">
            <div class="pjmcPopupIcon">!</div>
            <div>
                <div class="pjmcPopupTitle">Leave Test?</div>
                <div class="pjmcPopupSub">Your test is still in progress</div>
            </div>
        </div>

        <div class="pjmcPopupBody">
            <div class="pjmcInfoItem">
                <div class="pjmcInfoNo">01</div>
                <div class="pjmcInfoText">
                    आपका current question और दिए हुए answers अभी सुरक्षित हैं।
                </div>
            </div>

            <div class="pjmcInfoItem">
                <div class="pjmcInfoNo">02</div>
                <div class="pjmcInfoText">
                    <strong>Exit Test</strong> करने पर current test बंद हो जाएगा।
                </div>
            </div>

            <div class="pjmcInfoItem">
                <div class="pjmcInfoNo">03</div>
                <div class="pjmcInfoText">
                    <strong>Submit Test</strong> चुनने पर आपका result save होकर result page खुलेगा।
                </div>
            </div>
        </div>

        <div class="pjmcPopupActions">
            <button class="pjmcPopupBtn"
                    type="button"
                    onclick="pjmcClosePopup('pjmcExitPopup')">
                CANCEL
            </button>

            <button class="pjmcPopupBtn danger"
                    type="button"
                    onclick="pjmcExitTest()">
                EXIT TEST
            </button>

            <button class="pjmcPopupBtn primary"
                    type="button"
                    onclick="pjmcClosePopup('pjmcExitPopup'); submitTest();">
                SUBMIT TEST
            </button>
        </div>
    </div>
</div>

<!-- =========================================================
     PREMIUM INSTRUCTIONS POPUP
     ========================================================= -->
<div class="pjmcPopupOverlay" id="pjmcInstructionsPopup" onclick="pjmcOverlayClose(event,'pjmcInstructionsPopup')">
    <div class="pjmcPopup">
        <button class="pjmcPopupClose" type="button" onclick="pjmcClosePopup('pjmcInstructionsPopup')">×</button>

        <div class="pjmcPopupHead">
            <div class="pjmcPopupIcon">i</div>
            <div>
                <div class="pjmcPopupTitle">Test Instructions</div>
                <div class="pjmcPopupSub">Read carefully before continuing</div>
            </div>
        </div>

        <div class="pjmcPopupBody">
            <div class="pjmcInfoItem">
                <div class="pjmcInfoNo">01</div>
                <div class="pjmcInfoText">हर question को ध्यान से पढ़कर सही option select करें।</div>
            </div>

            <div class="pjmcInfoItem">
                <div class="pjmcInfoNo">02</div>
                <div class="pjmcInfoText">Save &amp; Next से answer save करके अगले question पर जाएँ।</div>
            </div>

            <div class="pjmcInfoItem">
                <div class="pjmcInfoNo">03</div>
                <div class="pjmcInfoText">Mark for Review &amp; Next से question को बाद में देखने के लिए mark करें।</div>
            </div>

            <div class="pjmcInfoItem">
                <div class="pjmcInfoNo">04</div>
                <div class="pjmcInfoText">Clear Response selected answer को हटा देता है।</div>
            </div>

            <div class="pjmcInfoItem">
                <div class="pjmcInfoNo">05</div>
                <div class="pjmcInfoText"><strong>Time Left</strong> 30 minutes है। समय समाप्त होने पर test automatically submit होगा।</div>
            </div>
        </div>

        <div class="pjmcPopupActions">
            <button class="pjmcPopupBtn primary" type="button" onclick="pjmcClosePopup('pjmcInstructionsPopup')">
                GOT IT
            </button>
        </div>
    </div>
</div>

<!-- =========================================================
     PREMIUM SUBMIT CONFIRMATION POPUP
     ========================================================= -->
<div class="pjmcPopupOverlay" id="pjmcSubmitPopup" onclick="pjmcOverlayClose(event,'pjmcSubmitPopup')">
    <div class="pjmcPopup">
        <button class="pjmcPopupClose" type="button" onclick="pjmcClosePopup('pjmcSubmitPopup')">×</button>

        <div class="pjmcPopupHead">
            <div class="pjmcPopupIcon">✓</div>
            <div>
                <div class="pjmcPopupTitle">Submit Test?</div>
                <div class="pjmcPopupSub">Please confirm your final submission</div>
            </div>
        </div>

        <div class="pjmcSubmitSummary">
            <div class="pjmcSummaryBox">
                <div class="pjmcSummaryValue" id="pjmcSubmitTotal">0</div>
                <div class="pjmcSummaryLabel">Questions</div>
            </div>
            <div class="pjmcSummaryBox">
                <div class="pjmcSummaryValue" id="pjmcSubmitAnswered">0</div>
                <div class="pjmcSummaryLabel">Answered</div>
            </div>
            <div class="pjmcSummaryBox">
                <div class="pjmcSummaryValue" id="pjmcSubmitUnanswered">0</div>
                <div class="pjmcSummaryLabel">Unanswered</div>
            </div>
        </div>

        <div class="pjmcInfoItem" style="margin-top:13px">
            <div class="pjmcInfoNo">!</div>
            <div class="pjmcInfoText">Submit करने के बाद test दोबारा edit नहीं किया जा सकेगा।</div>
        </div>

        <div class="pjmcPopupActions">
            <button class="pjmcPopupBtn" type="button" onclick="pjmcClosePopup('pjmcSubmitPopup')">
                CONTINUE TEST
            </button>
            <button class="pjmcPopupBtn danger" type="button" onclick="pjmcConfirmSubmit()">
                SUBMIT TEST
            </button>
        </div>
    </div>
</div>

<script>
/* =========================================================
   STALE / SUBMITTED TEST GUARD
   ---------------------------------------------------------
   Once a test is submitted, this exact play.php page must
   never be answerable again — not by pressing Back, not by
   the mobile app's back/forward cache silently restoring the
   frozen page (this happens WITHOUT re-running the scripts
   below, which is why history.go() tricks alone are not
   enough on their own).

   Rule:
   - Every FRESH load of play.php clears any leftover
     "submitted" marker from a PREVIOUS test (line below,
     runs top-to-bottom on every real load/reload).
   - If THIS SAME frozen page is ever shown again after its
     own submit already set the marker to '1' (via bfcache
     restore, or any other path back to this exact history
     entry), the pageshow listener catches it and sends the
     student to the result screen instead of a blank/replayable
     question page.
========================================================= */

sessionStorage.removeItem('pjmc_test_submitted');
sessionStorage.removeItem('pjmc_game_result');

window.addEventListener('pageshow', function(event){
    if (event.persisted && sessionStorage.getItem('pjmc_test_submitted') === '1') {
        window.location.replace('result.php');
    }
});


/* =========================================================
   DATA
========================================================= */

const questions = <?= $questionJson ?: '[]' ?>;

const GAME = {
    studentId: <?= (int)$studentId ?>,
    studentName: <?= json_encode($studentName, JSON_UNESCAPED_UNICODE) ?>,
    board: <?= json_encode($boardText, JSON_UNESCAPED_UNICODE) ?>,
    className: <?= json_encode($classText, JSON_UNESCAPED_UNICODE) ?>,
    subject: <?= json_encode($testTitle, JSON_UNESCAPED_UNICODE) ?>
};


/* =========================================================
   STATE
========================================================= */

let current = 0;

let answers = new Array(questions.length).fill(null);

let marked = new Array(questions.length).fill(false);

let visited = new Array(questions.length).fill(false);

const TEST_TIME_SECONDS = 30 * 60;
let timeLeft = TEST_TIME_SECONDS;

let timerInterval = null;
let suppressBrowserBack = false;
let exitPopupOpen = false;
let touchStartX = null;
let touchStartY = null;
let touchStartTime = 0;
let internalNavigation = false;



/* =========================================================
   HELPERS
========================================================= */

function esc(value){

    const div = document.createElement('div');

    div.textContent = value ?? '';

    return div.innerHTML;
}


function normalizeAnswer(value){

    if (typeof value === 'number') {
        return value;
    }

    if (value === null || value === undefined) {
        return null;
    }

    const v = String(value).trim().toUpperCase();

    if (/^[ABCD]$/.test(v)) {
        return ['A','B','C','D'].indexOf(v);
    }

    const n = Number(v);

    return Number.isNaN(n) ? null : n;
}


/* =========================================================
   RENDER PALETTE
========================================================= */

function renderPalette(){

    const box = document.getElementById('palette');

    box.innerHTML = '';

    questions.forEach((q, i) => {

        const btn = document.createElement('button');

        btn.type = 'button';

        btn.className = 'pal';

        if (i === current) {
            btn.classList.add('current');
        }

        const hasAnswer = answers[i] !== null;

        if (marked[i] && hasAnswer) {
            btn.classList.add('markedAnswered');
        } else if (marked[i]) {
            btn.classList.add('marked');
        } else if (hasAnswer) {
            btn.classList.add('answered');
        }

        btn.textContent = i + 1;

        btn.onclick = () => {
            current = i;
            render();
            closePalette();
        };

        box.appendChild(btn);
    });

    updateStats();
}


/* =========================================================
   RENDER QUESTION
========================================================= */

function render(){

    if (!questions.length) return;

    visited[current] = true;

    const q = questions[current];

    document.getElementById('qNo').textContent =
        'Question No. ' + (current + 1);

    document.getElementById('questionText').innerHTML =
        esc(q.question ?? q.text ?? '');

    const optionsBox = document.getElementById('options');

    optionsBox.innerHTML = '';

    const options = Array.isArray(q.options)
        ? q.options
        : [];

    const letters = ['A','B','C','D'];

    options.forEach((option, i) => {

        const button = document.createElement('button');

        button.type = 'button';

        button.className = 'option';

        if (answers[current] === i) {
            button.classList.add('selected');
        }

        button.innerHTML =
            '<span class="optLetter">' +
            letters[i] +
            '</span>' +
            '<span>' +
            esc(option) +
            '</span>';

        button.onclick = () => selectAnswer(i);

        optionsBox.appendChild(button);
    });

    renderPalette();
}


/* =========================================================
   ANSWER
========================================================= */

function selectAnswer(index){

    answers[current] = index;

    render();

}


/* =========================================================
   NEXT
========================================================= */

function saveAndNext(){

    if (current < questions.length - 1) {
        current++;
        render();
        window.scrollTo({top:0, behavior:'smooth'});
    } else {
        submitTest();
    }
}


/* =========================================================
   MARK + NEXT
========================================================= */

function markAndNext(){

    marked[current] = true;

    if (current < questions.length - 1) {
        current++;
        render();
        window.scrollTo({top:0, behavior:'smooth'});
    } else {
        render();
    }
}


/* =========================================================
   CLEAR
========================================================= */

function clearResponse(){

    answers[current] = null;

    if(current < questions.length - 1){
        current++;
    }

    render();

    window.scrollTo({
        top:0,
        behavior:'smooth'
    });
}


/* =========================================================
   STATS
========================================================= */

function updateStats(){

    const answered =
        answers.filter(v => v !== null).length;

    const markedCount =
        marked.filter(Boolean).length;

    const visitedCount =
        visited.filter(Boolean).length;

    const notAnswered =
        questions.length - answered;

    document.getElementById('answeredCount').textContent =
        answered;

    document.getElementById('markedCount').textContent =
        markedCount;

    document.getElementById('visitedCount').textContent =
        Math.max(0, questions.length - visitedCount);

    document.getElementById('notAnsweredCount').textContent =
        notAnswered;
}


/* =========================================================
   TIMER
========================================================= */

function updateTimer(){

    const min = Math.floor(timeLeft / 60);

    const sec = timeLeft % 60;

    document.getElementById('timer').textContent =
        String(min).padStart(2,'0') +
        ':' +
        String(sec).padStart(2,'0');

}


function startTimer(){

    updateTimer();

    timerInterval = setInterval(() => {

        timeLeft--;

        updateTimer();

        if (timeLeft <= 0) {

            clearInterval(timerInterval);

            finishGame(true);

        }

    },1000);

}


/* =========================================================
   RESULT
========================================================= */

function getResult(){

    let correct = 0;
    let wrong = 0;

    questions.forEach((q, i) => {

        if (answers[i] === null) return;

        const right = normalizeAnswer(
            q.answer ?? q.correct_answer
        );

        if (
            right !== null &&
            answers[i] === right
        ) {
            correct++;
        } else {
            wrong++;
        }

    });

    const unanswered =
        questions.length - correct - wrong;

    const score =
        (correct * 2) -
        (wrong * 0.5);

    const percentage =
        questions.length
            ? Math.round(
                (correct / questions.length) * 100
              )
            : 0;

    return {
        student_id: GAME.studentId,
        student_name: GAME.studentName,
        game_name: GAME.subject,
        board: GAME.board,
        class: GAME.className,
        subject: GAME.subject,
        total: questions.length,
        score: Number(score.toFixed(2)),
        correct: correct,
        wrong: wrong,
        unanswered: unanswered,
        percentage: percentage,
        time_used: TEST_TIME_SECONDS - timeLeft,
        time_up: false,
        answers: answers
    };
}


/* =========================================================
   SUBMIT
========================================================= */

function submitTest(){

    const unanswered =
        answers.filter(v => v === null).length;

    const total =
        questions.length;

    const answered =
        total - unanswered;

    document.getElementById('pjmcSubmitTotal').textContent = total;
    document.getElementById('pjmcSubmitAnswered').textContent = answered;
    document.getElementById('pjmcSubmitUnanswered').textContent = unanswered;

    pjmcOpenPopup('pjmcSubmitPopup');
}


function pjmcConfirmSubmit(){
    pjmcClosePopup('pjmcSubmitPopup');
    finishGame(false);
}


function pjmcOpenPopup(id){
    const popup = document.getElementById(id);
    if(!popup) return;

    popup.classList.add('show');

    if(id === 'pjmcExitPopup'){
        exitPopupOpen = true;
    }

    document.body.style.overflow = 'hidden';
}


function pjmcClosePopup(id){
    const popup = document.getElementById(id);
    if(!popup) return;

    popup.classList.remove('show');

    if(id === 'pjmcExitPopup'){
        exitPopupOpen = false;
    }

    document.body.style.overflow = '';
}


function pjmcOverlayClose(event,id){
    if(event.target && event.target.id === id){
        pjmcClosePopup(id);
    }
}


function finishGame(timeUp){

    if (timerInterval) {
        clearInterval(timerInterval);
    }

    const result = getResult();

    result.time_up = !!timeUp;

    sessionStorage.setItem(
        'pjmc_game_result',
        JSON.stringify(result)
    );

    /*
     * IMPORTANT: permanently save the result before opening result.php.
     * This is what feeds Leaderboard / Topper / Rankings.
     */
    fetch('save_result.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        },
        body: JSON.stringify(result)
    })
    .then(function(response){
        return response.json().catch(function(){
            return {success:false, message:'Invalid save response'};
        });
    })
    .then(function(data){
        if (!data || !data.success) {
            console.error('PJMC result save failed:', data);
        }

        /*
         * Mark this result navigation as a completed submission.
         * result.php uses this flag to prevent Browser Back from
         * returning to the submitted question screen.
         */
        sessionStorage.setItem('pjmc_test_submitted', '1');
        window.location.replace('result.php');
    })
    .catch(function(error){
        console.error('PJMC result save error:', error);

        /* Even when saving reports an error, the test is finished. */
        sessionStorage.setItem('pjmc_test_submitted', '1');
        window.location.replace('result.php');
    });

}


/* =========================================================
   FULL SCREEN
========================================================= */

function toggleFullscreen(){

    if (!document.fullscreenElement) {

        document.documentElement.requestFullscreen?.();

    } else {

        document.exitFullscreen?.();

    }

}


/* =========================================================
   MOBILE PALETTE
========================================================= */

function openPalette(){

    document.getElementById('side')
        .classList.add('open');

}


function closePalette(){

    document.getElementById('side')
        .classList.remove('open');

}


/* =========================================================
   SWIPE QUESTION NAVIGATION
   ========================================================= */

function goNextQuestion(fromSwipe = false){
    if(!questions.length) return;

    if(current < questions.length - 1){
        current++;

        render();

        if(fromSwipe){
            flashSwipe('next');
        }

        window.scrollTo({
            top:0,
            behavior:'smooth'
        });
    }else{
        /*
         * At the last question, a left swipe does not submit.
         * The student must use the explicit Submit Test action.
         */
    }
}

function goPreviousQuestion(fromSwipe = false){
    if(!questions.length) return;

    if(current > 0){
        current--;

        render();

        if(fromSwipe){
            flashSwipe('prev');
        }

        window.scrollTo({
            top:0,
            behavior:'smooth'
        });
    }
}

function flashSwipe(direction){
    const el = document.getElementById('swipeFlash');
    if(!el) return;

    el.className = 'swipeFlash';

    /*
     * Force reflow so the animation can play on every swipe.
     */
    void el.offsetWidth;

    el.classList.add(direction === 'next' ? 'next' : 'prev');
}

/* Touch only: no visible left/right buttons. */
const swipeArea = document.getElementById('questionCard') ||
                  document.querySelector('.questionCard');

if(swipeArea){

    swipeArea.addEventListener('touchstart',function(event){
        if(!event.changedTouches || !event.changedTouches.length) return;

        const t = event.changedTouches[0];

        touchStartX = t.clientX;
        touchStartY = t.clientY;
        touchStartTime = Date.now();
    },{
        passive:true
    });

    swipeArea.addEventListener('touchend',function(event){
        if(
            touchStartX === null ||
            !event.changedTouches ||
            !event.changedTouches.length
        ){
            return;
        }

        const t = event.changedTouches[0];

        const dx = t.clientX - touchStartX;
        const dy = t.clientY - touchStartY;
        const dt = Date.now() - touchStartTime;

        touchStartX = null;
        touchStartY = null;
        touchStartTime = 0;

        /*
         * Ignore normal vertical page scrolling.
         * Minimum horizontal distance: 70px.
         */
        if(
            Math.abs(dx) < 70 ||
            Math.abs(dx) < Math.abs(dy) * 1.2 ||
            dt > 900
        ){
            return;
        }

        if(dx < 0){
            goNextQuestion(true);
        }else{
            goPreviousQuestion(true);
        }
    },{
        passive:true
    });
}

/* =========================================================
   BROWSER BACK PROTECTION
   ========================================================= */

function showExitPopup(){
    exitPopupOpen = true;
    pjmcOpenPopup('pjmcExitPopup');
}

function pjmcExitTest(){
    suppressBrowserBack = true;
    exitPopupOpen = false;

    /*
     * The game creates TWO history entries:
     *   1) the normal play.php entry
     *   2) the same-page guard entry created by installBackProtection()
     *
     * Going directly to index.php would leave the old game entries behind,
     * so Browser Back from the dashboard could reopen the game.
     *
     * Move back over both game entries instead. This returns to the game
     * dashboard without adding another history entry.
     */
    try{
        history.go(-2);

        /* Fallback for a page opened without the expected history depth. */
        setTimeout(function(){
            if(document.visibilityState === 'visible'){
                window.location.replace('index.php');
            }
        }, 450);
    }catch(e){
        window.location.replace('index.php');
    }
}

function installBackProtection(){
    /*
     * Put a same-page history entry behind the current game.
     * Browser Back lands here instead of immediately leaving.
     */
    try{
        history.pushState(
            {pjmcGame:true, guard:true},
            '',
            window.location.href
        );

        window.addEventListener('popstate',function(){
            if(suppressBrowserBack) return;

            /*
             * Restore the guard immediately.
             */
            history.pushState(
                {pjmcGame:true, guard:true},
                '',
                window.location.href
            );

            if(exitPopupOpen){
                pjmcClosePopup('pjmcExitPopup');
                exitPopupOpen = false;
            }else{
                showExitPopup();
            }
        });
    }catch(e){
        console.error('PJMC back protection error:',e);
    }
}

/* =========================================================
   INSTRUCTIONS
========================================================= */

function showInstructions(){
    pjmcOpenPopup('pjmcInstructionsPopup');
}



document.addEventListener('keydown',function(event){
    if(event.key === 'Escape'){
        if(exitPopupOpen){
            pjmcClosePopup('pjmcExitPopup');
        }else{
            pjmcClosePopup('pjmcInstructionsPopup');
            pjmcClosePopup('pjmcSubmitPopup');
        }
        return;
    }
});

/* =========================================================
   START
========================================================= */

render();

if (questions.length > 0) {
    startTimer();
}

installBackProtection();

</script>

<?php endif; ?>

</body>
</html>
