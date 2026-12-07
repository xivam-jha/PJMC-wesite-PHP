<?php
/*
===========================================================
 PJMC GAMES — PREMIUM RESULT DASHBOARD
===========================================================
 Reads result data created by play.php from sessionStorage.
 Creates a stylish JPG result card and opens native sharing
 when the device/browser supports Web Share API.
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
if (is_file($config)) {
    require_once $config;
}

function pjmc_rank_json($data, $status = 200){
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function pjmc_norm($v){
    $v = strtolower(trim((string)$v));
    $v = str_replace(['-', ' '], '_', $v);
    return preg_replace('/_+/', '_', $v);
}

function pjmc_class_num($v){
    if (preg_match('/(10|[6-9])/', strtolower((string)$v), $m)) {
        return (int)$m[1];
    }
    return 0;
}

/* Same-page JSON endpoint for exact Board + Class + Subject rank + photo. */
if (($_GET['action'] ?? '') === 'rank') {
    if (!isset($conn) || !($conn instanceof PDO)) {
        pjmc_rank_json(['success'=>false,'message'=>'Database connection not available.'],500);
    }

    try {
        $columns = [];
        $q = $conn->query("SHOW COLUMNS FROM game_results");
        while($row = $q->fetch(PDO::FETCH_ASSOC)){
            $columns[$row['Field']] = true;
        }

        $studentId = (int)($_GET['student_id'] ?? 0);
        $board = trim((string)($_GET['board'] ?? ''));
        $className = trim((string)($_GET['class'] ?? ''));
        $subject = trim((string)($_GET['subject'] ?? ''));
        $percentage = (float)($_GET['percentage'] ?? 0);
        $score = (float)($_GET['score'] ?? 0);
        $correct = (int)($_GET['correct'] ?? 0);

        $classNo = pjmc_class_num($className);
        $boardNorm = pjmc_norm($board);
        $subjectNorm = pjmc_norm($subject);

        if ($studentId <= 0 || $boardNorm === '' || $classNo <= 0 || $subjectNorm === '') {
            pjmc_rank_json(['success'=>false,'message'=>'Incomplete ranking data.'],400);
        }

        $boardAliases = ($boardNorm === 'bihar_board')
            ? ['bihar_board','bseb','bihar']
            : (($boardNorm === 'cbse') ? ['cbse'] : [$boardNorm]);

        $subjectAliases = [$subjectNorm];
        if ($subjectNorm === 'mathematics') $subjectAliases = ['mathematics','math','maths'];
        if ($subjectNorm === 'science') $subjectAliases = ['science','sci'];
        if ($subjectNorm === 'social_science') $subjectAliases = ['social_science','socialscience','sst','social'];

        $whereParts = [];
        $params = [];

        $bParts = [];
        foreach($boardAliases as $b){
            $bParts[] = "LOWER(REPLACE(REPLACE(TRIM(gr.board),' ','_'),'-','_')) = ?";
            $params[] = $b;
        }
        $whereParts[] = '(' . implode(' OR ', $bParts) . ')';

        $whereParts[] = "REGEXP_REPLACE(LOWER(TRIM(gr.class_name)),'[^0-9]','') = ?";
        $params[] = (string)$classNo;

        $sParts = [];
        foreach($subjectAliases as $sub){
            $sParts[] = "LOWER(REPLACE(REPLACE(TRIM(gr.subject),' ','_'),'-','_')) = ?";
            $params[] = $sub;
        }
        $whereParts[] = '(' . implode(' OR ', $sParts) . ')';

        $where = implode(' AND ', $whereParts);

        $correctCol = isset($columns['correct_answers']) ? 'gr.correct_answers'
            : (isset($columns['correct']) ? 'gr.correct' : '0');

        /*
         * RANKING RULE
         * -------------------------------------------------------
         * Every student contributes only ONE position.
         * For each student, only their BEST result for the same
         * Board + Class + Subject is considered.
         *
         * Higher:
         *   1. Percentage
         *   2. Score
         *   3. Correct answers
         *
         * Tie:
         *   4. Earlier played_at
         *   5. Lower result id
         */

        $betterSql = "
            SELECT COUNT(*) AS better_count
            FROM (
                SELECT
                    best.student_id,
                    best.percentage,
                    best.score,
                    best.correct_answers,
                    best.played_at,
                    best.result_id
                FROM (
                    SELECT
                        gr2.student_id,
                        gr2.id AS result_id,
                        gr2.percentage,
                        gr2.score,
                        $correctCol AS correct_answers,
                        gr2.played_at
                    FROM game_results gr2
                    WHERE $where
                      AND NOT EXISTS (
                        SELECT 1
                        FROM game_results same_student
                        WHERE
                            same_student.student_id = gr2.student_id
                            AND " . str_replace('gr.', 'same_student.', $where) . "
                            AND (
                                CAST(same_student.percentage AS DECIMAL(10,2))
                                    > CAST(gr2.percentage AS DECIMAL(10,2))
                                OR (
                                    CAST(same_student.percentage AS DECIMAL(10,2))
                                        = CAST(gr2.percentage AS DECIMAL(10,2))
                                    AND CAST(same_student.score AS DECIMAL(10,2))
                                        > CAST(gr2.score AS DECIMAL(10,2))
                                )
                                OR (
                                    CAST(same_student.percentage AS DECIMAL(10,2))
                                        = CAST(gr2.percentage AS DECIMAL(10,2))
                                    AND CAST(same_student.score AS DECIMAL(10,2))
                                        = CAST(gr2.score AS DECIMAL(10,2))
                                    AND COALESCE($correctCol,0)
                                        > COALESCE($correctCol,0)
                                )
                            )
                      )
                ) best
                WHERE best.student_id <> ?
            ) ranked_students
            WHERE
                CAST(ranked_students.percentage AS DECIMAL(10,2))
                    > ?
                OR (
                    CAST(ranked_students.percentage AS DECIMAL(10,2))
                        = ?
                    AND CAST(ranked_students.score AS DECIMAL(10,2))
                        > ?
                )
                OR (
                    CAST(ranked_students.percentage AS DECIMAL(10,2))
                        = ?
                    AND CAST(ranked_students.score AS DECIMAL(10,2))
                        = ?
                    AND COALESCE(ranked_students.correct_answers,0)
                        > ?
                )
        ";

        /*
         * NOTE:
         * To avoid complex parameter duplication in the nested
         * query, build a clean candidate query below with the
         * same Board/Class/Subject conditions and select the
         * strongest attempt per student.
         */
        $candidateSql = "
            SELECT
                gr.student_id,
                gr.percentage,
                gr.score,
                $correctCol AS correct_answers,
                gr.played_at,
                gr.id AS result_id
            FROM game_results gr
            WHERE $where
              AND NOT EXISTS (
                SELECT 1
                FROM game_results b
                WHERE
                    b.student_id = gr.student_id
                    AND " . str_replace('gr.', 'b.', $where) . "
                    AND (
                        CAST(b.percentage AS DECIMAL(10,2))
                            > CAST(gr.percentage AS DECIMAL(10,2))
                        OR (
                            CAST(b.percentage AS DECIMAL(10,2))
                                = CAST(gr.percentage AS DECIMAL(10,2))
                            AND CAST(b.score AS DECIMAL(10,2))
                                = CAST(gr.score AS DECIMAL(10,2))
                            AND b.played_at < gr.played_at
                        )
                        OR (
                            CAST(b.percentage AS DECIMAL(10,2))
                                = CAST(gr.percentage AS DECIMAL(10,2))
                            AND CAST(b.score AS DECIMAL(10,2))
                                = CAST(gr.score AS DECIMAL(10,2))
                            AND COALESCE($correctColumn,0)
                                = COALESCE($correctColumn,0)
                            AND b.played_at = gr.played_at
                            AND b.id < gr.id
                        )
                    )
              )
        ";

        /*
         * The SQL above needs the duplicated WHERE placeholders.
         * Construct parameters in exactly the same order.
         */
        $candidateParams = array_merge($params, $params);

        $betterSql = "
            SELECT COUNT(*) AS better_count
            FROM ($candidateSql) AS best
            WHERE best.student_id <> ?
              AND (
                CAST(best.percentage AS DECIMAL(10,2)) > ?
                OR (
                    CAST(best.percentage AS DECIMAL(10,2)) = ?
                    AND CAST(best.score AS DECIMAL(10,2)) > ?
                )
                OR (
                    CAST(best.percentage AS DECIMAL(10,2)) = ?
                    AND CAST(best.score AS DECIMAL(10,2)) = ?
                    AND COALESCE(best.correct_answers,0) > ?
                )
            )
        ";

        $betterParams = $candidateParams;
        array_push(
            $betterParams,
            $studentId,
            $percentage,
            $percentage,
            $score,
            $percentage,
            $score,
            $correct
        );

        $st = $conn->prepare($betterSql);
        $st->execute($betterParams);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        $rank = (int)($row['better_count'] ?? 0) + 1;

        $photo = '';
        $stp = $conn->prepare("SELECT student_name, photo, class FROM students WHERE id = ? LIMIT 1");
        $stp->execute([$studentId]);
        $student = $stp->fetch(PDO::FETCH_ASSOC);

        if ($student && !empty($student['photo'])) {
            $rawPhoto = trim((string)$student['photo']);

            if (preg_match('/^https?:\/\//i', $rawPhoto)) {
                $photo = $rawPhoto;
            } else {
                $file = basename(str_replace('\\','/',$rawPhoto));
                $diskCandidates = [
                    [__DIR__ . '/../../uploads/students/' . $file, '/uploads/students/'],
                    [__DIR__ . '/../uploads/students/' . $file, '/student/games/../uploads/students/'],
                    [__DIR__ . '/../../uploads/' . $file, '/uploads/'],
                    [__DIR__ . '/../uploads/' . $file, '/student/uploads/']
                ];

                foreach($diskCandidates as $cand){
                    if(is_file($cand[0])){
                        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                        $host = $_SERVER['HTTP_HOST'] ?? '';
                        $urlPath = $cand[1] . rawurlencode($file);
                        $photo = $host ? $scheme . '://' . $host . $urlPath : $urlPath;
                        break;
                    }
                }

                if($photo === ''){
                    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                    $host = $_SERVER['HTTP_HOST'] ?? '';
                    if($host !== ''){
                        $photo = $scheme . '://' . $host . '/uploads/students/' . rawurlencode($file);
                    }
                }
            }
        }

        pjmc_rank_json([
            'success'=>true,
            'rank'=>$rank,
            'class_number'=>$classNo,
            'class_title'=>'Class '.$classNo,
            'student_photo'=>$photo,
            'student_name'=>$student['student_name'] ?? ''
        ]);
    } catch(Throwable $e){
        error_log('PJMC RESULT RANK ERROR: '.$e->getMessage());
        pjmc_rank_json([
            'success'=>false,
            'message'=>'Rank calculation failed.',
            'error'=>$e->getMessage()
        ],500);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>Result • PJMC Games</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
:root{--blue:#147d9b;--blue2:#07546c;--green:#16a765;--red:#d84b43;--bg:#f3f6f9;--line:#dce4e9;--text:#17212b;--muted:#667784}
body{background:var(--bg);color:var(--text);font-family:Inter,"Segoe UI",Arial,sans-serif;min-height:100vh}
.page{max-width:1050px;margin:auto;padding:18px 14px 45px}
.top{background:#fff;border:1px solid var(--line);border-radius:18px;padding:13px 16px;display:flex;align-items:center;gap:12px;box-shadow:0 8px 28px rgba(15,23,42,.06)}
.logo{width:44px;height:44px;border-radius:13px;background:linear-gradient(135deg,#1683a1,#07546c);color:#fff;display:grid;place-items:center;font-weight:950}
.brand{font-weight:950;font-size:17px}.sub{font-size:12px;color:var(--muted);margin-top:2px}
.card{margin-top:16px;background:#fff;border:1px solid var(--line);border-radius:22px;padding:25px;box-shadow:0 15px 45px rgba(15,23,42,.08)}
.profile{display:flex;align-items:center;gap:14px}
.avatar,.initial{width:64px;height:64px;border-radius:50%;object-fit:cover;border:3px solid #d7edf3}
.initial{display:grid;place-items:center;background:linear-gradient(135deg,#1683a1,#07546c);color:#fff;font-size:24px;font-weight:950}
.name{font-size:20px;font-weight:950}.meta{color:var(--muted);font-size:13px;margin-top:4px}
.hero{text-align:center;margin:28px 0 20px}
.hero small{font-size:12px;color:var(--muted);font-weight:800;letter-spacing:1px}
.hero h1{font-size:clamp(27px,5vw,45px);margin-top:5px}
.score{font-size:clamp(42px,8vw,70px);font-weight:950;color:var(--blue);line-height:1.1;margin-top:8px}
.percent{font-size:20px;font-weight:900;color:var(--green);margin-top:4px}
.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-top:22px}
.stat{border:1px solid var(--line);border-radius:13px;padding:15px;text-align:center;background:#fbfcfd}
.stat b{display:block;font-size:24px}.stat span{font-size:11px;color:var(--muted);font-weight:800}
.correct b{color:var(--green)}.wrong b{color:var(--red)}
.actions{display:flex;justify-content:center;gap:10px;flex-wrap:wrap;margin-top:24px}
button,a{border:0;text-decoration:none;padding:13px 20px;border-radius:10px;font-weight:900;cursor:pointer;font-size:14px}
.share{background:var(--blue);color:#fff}.download{background:#eef5f7;color:var(--blue2)}.games{background:#17212b;color:#fff}
.message{text-align:center;color:var(--muted);font-size:13px;margin-top:17px;line-height:1.5}
@media(max-width:600px){
 .page{padding:9px 9px 28px}.card{padding:16px;border-radius:18px}.stats{grid-template-columns:repeat(2,1fr)}
 .profile .avatar,.profile .initial{width:54px;height:54px}.name{font-size:17px}
}

/* =========================================================
   RANK 1 / TOPPER PREMIUM RESULT
   ========================================================= */
.rankBadge{
    display:none;
    width:max-content;
    max-width:100%;
    margin:12px auto 0;
    padding:8px 15px;
    border-radius:999px;
    color:#4a2d00;
    background:linear-gradient(135deg,#fff7bd,#f7c948 48%,#fff0a0);
    border:1px solid rgba(236,185,38,.58);
    box-shadow:
        0 10px 26px rgba(173,119,13,.20),
        0 0 26px rgba(255,206,66,.28),
        inset 0 1px 0 rgba(255,255,255,.92);
    font-size:10px;
    font-weight:950;
    letter-spacing:.9px;
    text-transform:uppercase;
    animation:rankGlow 1.5s ease-in-out infinite alternate;
}
.rankBadge.show{display:block}
.rankBadge.normal{
    color:#07546c;
    background:linear-gradient(135deg,#e9f9fc,#d9f2f7);
    border-color:rgba(20,168,197,.25);
    box-shadow:0 8px 18px rgba(20,168,197,.08);
    animation:none;
}
.rankTitle{
    display:none;
    margin-top:8px;
    color:#9a6900;
    font-size:11px;
    font-weight:950;
    letter-spacing:1.25px;
    text-transform:uppercase;
}
.rankTitle.show{display:block}
#resultView.rankOne{
    border-color:rgba(244,199,72,.38);
    box-shadow:
        0 30px 85px rgba(143,96,8,.11),
        0 0 40px rgba(255,213,82,.08),
        inset 0 1px 0 rgba(255,255,255,.96);
}
#resultView.rankOne::after{
    content:"";
    position:absolute;
    inset:0;
    pointer-events:none;
    border-radius:inherit;
    box-shadow:
        inset 0 0 0 1px rgba(255,210,75,.10),
        0 0 28px rgba(255,210,75,.07);
    animation:rankFrame 1.7s ease-in-out infinite alternate;
}
#resultView.rankOne .score{
    text-shadow:
        0 0 28px rgba(241,191,42,.22),
        0 2px 2px rgba(255,255,255,.82);
}
#resultView.rankOne .score::after{
    content:"";
    position:absolute;
    width:190px;
    height:90px;
    left:50%;
    top:50%;
    transform:translate(-50%,-50%);
    border-radius:50%;
    background:radial-gradient(circle,rgba(255,207,62,.21),transparent 68%);
    z-index:-1;
    animation:rankHalo 1.45s ease-in-out infinite alternate;
}
@keyframes rankGlow{
    from{box-shadow:0 8px 20px rgba(173,119,13,.16),0 0 13px rgba(255,206,66,.14),inset 0 1px 0 rgba(255,255,255,.84)}
    to{box-shadow:0 12px 31px rgba(173,119,13,.25),0 0 34px rgba(255,206,66,.34),inset 0 1px 0 rgba(255,255,255,.96)}
}
@keyframes rankFrame{
    from{opacity:.55}
    to{opacity:1}
}
@keyframes rankHalo{
    from{opacity:.45;transform:translate(-50%,-50%) scale(.88)}
    to{opacity:1;transform:translate(-50%,-50%) scale(1.08)}
}
@media(max-width:600px){
    .rankBadge{font-size:8px;padding:7px 11px}
    .rankTitle{font-size:9px}
}

</style>
</head>
<body>
<div class="page">
  <div class="top">
    <div class="logo">PJ</div>
    <div><div class="brand">PJMC GAMES</div><div class="sub">Your Performance Result</div></div>
  </div>

  <section class="card" id="resultView">
    <div class="profile">
      <div id="photoBox"></div>
      <div><div class="name" id="studentName">Student</div><div class="meta" id="studentMeta"></div></div>
    </div>

    <div class="hero">
      <small>TEST COMPLETED</small>
      <h1 id="subject">Quiz</h1>
      <div class="score" id="score">0</div>
      <div class="percent" id="percentage">0%</div>
      <div class="rankTitle" id="rankTitle"></div>
      <div class="rankBadge" id="rankBadge"></div>
    </div>

    <div class="stats">
      <div class="stat"><b id="total">0</b><span>TOTAL QUESTIONS</span></div>
      <div class="stat"><b id="attempted">0</b><span>ATTEMPTED</span></div>
      <div class="stat correct"><b id="correct">0</b><span>CORRECT</span></div>
      <div class="stat wrong"><b id="wrong">0</b><span>WRONG</span></div>
    </div>

    <div class="actions">
      <button class="share" onclick="shareResult()">Share Result</button>
      <button class="download" onclick="downloadJPG()">Save JPG</button>
      <a class="games" href="index.php" onclick="return pjmcGoToGames(event)">Back to Games</a>
    </div>
    <div class="message" id="message">Your result card will be prepared as a stylish JPG when you share it.</div>
  </section>
</div>

<script>
/* =========================================================
   SUBMITTED TEST BACK PROTECTION
   ---------------------------------------------------------
   After Submit, Browser Back must NOT reopen the question page.
   The normal stack is roughly:
     Games -> Play -> Play Guard -> Result
   We add one Result guard. Back first lands on the Result page
   itself, then we skip the Play + Play Guard entries together
   and return to Games.
========================================================= */
(function(){
  try{
    const submitted = sessionStorage.getItem('pjmc_test_submitted') === '1';

    if(submitted){
      history.pushState(
        {pjmcResult:true, guard:true},
        '',
        window.location.href
      );

      window.addEventListener('popstate', function(){
        try{
          /* Remove the submitted-test marker only after leaving Result. */
          sessionStorage.removeItem('pjmc_test_submitted');
          sessionStorage.removeItem('pjmc_game_result');

          /*
           * Skip:
           *   Result(original) -> Play(guard) -> Play(original)
           * and land on Games/Home.
           */
          history.go(-2);

          /* Safe fallback if the expected history depth is unavailable. */
          setTimeout(function(){
            if(document.visibilityState === 'visible'){
              window.location.replace('index.php');
            }
          }, 500);
        }catch(e){
          window.location.replace('index.php');
        }
      });
    }
  }catch(e){}
})();

/*
 * "Back to Games" button — used instead of a plain link so that
 * tapping it behaves exactly like a clean Exit: it clears this
 * test's markers and REPLACES (not pushes) the current entry.
 * A plain link would push a fresh index.php entry on top while
 * leaving Play/Result still reachable a few Back-presses later —
 * that stale, already-submitted Play page is exactly what must
 * never reopen.
 */
function pjmcGoToGames(event){
    if (event) event.preventDefault();
    try{
        sessionStorage.removeItem('pjmc_test_submitted');
        sessionStorage.removeItem('pjmc_game_result');
    }catch(e){}
    window.location.replace('index.php');
    return false;
}

const result = JSON.parse(sessionStorage.getItem('pjmc_game_result') || 'null');

if(!result){
  document.getElementById('message').textContent='Result data नहीं मिला। कृपया test दोबारा शुरू करें।';
}else{
  document.getElementById('studentName').textContent=result.student_name || 'Student';
  document.getElementById('studentMeta').textContent=
    (result.board || 'Board')+' • '+(result.class || 'Class');
  document.getElementById('subject').textContent=result.subject || result.game_name || 'Quiz';
  document.getElementById('score').textContent=result.score ?? 0;
  document.getElementById('percentage').textContent=(result.percentage ?? 0)+'%';
  document.getElementById('total').textContent=result.total ?? 0;
  document.getElementById('correct').textContent=result.correct ?? 0;
  document.getElementById('wrong').textContent=result.wrong ?? 0;
  document.getElementById('attempted').textContent=
    (result.total ?? 0)-(result.unanswered ?? 0);
  loadPhoto();
  loadRankAndChampion();
}

let studentPhoto='';

async function loadPhoto(){
  let candidates = [];

  if(result){
    candidates.push(result.student_photo || '');
    candidates.push(result.photo || '');
  }

  try{
    const url =
      'result.php?action=rank' +
      '&student_id=' + encodeURIComponent(result?.student_id || 0) +
      '&board=' + encodeURIComponent(result?.board || '') +
      '&class=' + encodeURIComponent(result?.class || '') +
      '&subject=' + encodeURIComponent(result?.subject || result?.game_name || '') +
      '&percentage=' + encodeURIComponent(result?.percentage || 0) +
      '&score=' + encodeURIComponent(result?.score || 0) +
      '&correct=' + encodeURIComponent(result?.correct || 0);

    const r = await fetch(url,{credentials:'same-origin',cache:'no-store'});
    if(r.ok){
      const d = await r.json();
      if(d && d.student_photo) candidates.push(d.student_photo);
    }
  }catch(e){}

  try{
    const r = await fetch('student_photo.php?ts=' + Date.now(), {
      credentials:'same-origin',
      cache:'no-store'
    });
    if(r.ok){
      const d = await r.json();
      if(d && d.photo) candidates.push(d.photo);
    }
  }catch(e){}

  const unique = [...new Set(
    candidates.map(v=>String(v||'').trim()).filter(Boolean)
  )];

  if(!unique.length){
    setInitial();
    return;
  }

  tryPhotoCandidates(unique,0);
}

function tryPhotoCandidates(candidates,index){
  if(index >= candidates.length){
    setInitial();
    return;
  }

  const url = candidates[index];
  const img = new Image();

  img.onload = function(){
    const box = document.getElementById('photoBox');
    if(!box) return;

    box.innerHTML =
      '<img class="avatar" id="studentImg" src="' +
      escapeAttr(url) +
      '" alt="">';

    studentPhoto = url;
  };

  img.onerror = function(){
    tryPhotoCandidates(candidates,index + 1);
  };

  img.src = url;
}

function setInitial(){
  const name=result?.student_name || 'S';
  const initial=name.trim().charAt(0).toUpperCase() || 'S';
  document.getElementById('photoBox').innerHTML='<div class="initial">'+escapeHtml(initial)+'</div>';
}
function escapeHtml(v){
  const d=document.createElement('div');d.textContent=v??'';return d.innerHTML;
}
function escapeAttr(v){
  return String(v).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

/* ---------- RANK / CLASS TOPPER ---------- */

let currentRank = null;
let currentRankClass = null;

async function loadRankAndChampion(){
  if(!result) return;

  try{
    const url =
      'result.php?action=rank' +
      '&student_id=' + encodeURIComponent(result.student_id || 0) +
      '&board=' + encodeURIComponent(result.board || '') +
      '&class=' + encodeURIComponent(result.class || '') +
      '&subject=' + encodeURIComponent(result.subject || result.game_name || '') +
      '&percentage=' + encodeURIComponent(result.percentage || 0) +
      '&score=' + encodeURIComponent(result.score || 0) +
      '&correct=' + encodeURIComponent(result.correct || 0);

    const r = await fetch(url,{credentials:'same-origin',cache:'no-store'});
    if(!r.ok) return;

    const d = await r.json();
    if(!d || d.success !== true) return;

    currentRank = Number(d.rank || 0);
    currentRankClass = Number(d.class_number || 0);

    const view = document.getElementById('resultView');
    const badge = document.getElementById('rankBadge');
    const title = document.getElementById('rankTitle');

    if(!view || !badge || !title) return;

    if(currentRank === 1){
      view.classList.add('rankOne');

      badge.className = 'rankBadge show';
      badge.textContent =
        '★ RANK 1 • CLASS ' + currentRankClass + ' TOPPER ★';

      title.className = 'rankTitle show';
      title.textContent =
        'CLASS ' + currentRankClass + ' CHAMPION';

    }else{
      badge.className = 'rankBadge normal show';
      badge.textContent =
        'RANK ' + currentRank + ' • CLASS ' + currentRankClass;

      title.className = 'rankTitle show';
      title.textContent =
        'CLASS ' + currentRankClass + ' PERFORMANCE';
    }
  }catch(e){
    console.error('PJMC rank error:',e);
  }
}

/* ---------- JPG CANVAS ---------- */
function createResultCanvas(){
  const W=1080,H=1350;
  const c=document.createElement('canvas');
  c.width=W;c.height=H;
  const x=c.getContext('2d');

  /* premium background */
  const bg=x.createLinearGradient(0,0,W,H);
  bg.addColorStop(0,'#f8fcfd');bg.addColorStop(1,'#dceff5');
  x.fillStyle=bg;x.fillRect(0,0,W,H);

  /* header */
  const hg=x.createLinearGradient(0,0,W,0);
  hg.addColorStop(0,'#147d9b');hg.addColorStop(1,'#07546c');
  x.fillStyle=hg;x.fillRect(0,0,W,245);

  x.fillStyle='#fff';x.font='900 42px Arial';
  x.fillText('PJMC GAMES',70,75);
  x.font='700 22px Arial';x.fillText('PREMIUM PERFORMANCE CARD',70,113);

  /* circle photo */
  const cx=540,cy=245,r=100;
  x.save();x.beginPath();x.arc(cx,cy,r,0,Math.PI*2);x.clip();
  if(studentPhoto){
    const img=document.getElementById('studentImg');
    if(img && img.complete && img.naturalWidth) x.drawImage(img,cx-r,cy-r,r*2,r*2);
    else {x.fillStyle='#eaf3f6';x.fillRect(cx-r,cy-r,r*2,r*2);}
  }else{
    x.fillStyle='#eaf3f6';x.fillRect(cx-r,cy-r,r*2,r*2);
    x.fillStyle='#07546c';x.font='900 70px Arial';x.textAlign='center';
    x.fillText((result.student_name||'S').charAt(0).toUpperCase(),cx,cy+24);x.textAlign='left';
  }
  x.restore();
  x.strokeStyle='#fff';x.lineWidth=8;x.beginPath();x.arc(cx,cy,r,0,Math.PI*2);x.stroke();

  x.fillStyle='#17212b';x.textAlign='center';
  x.font='900 42px Arial';x.fillText(result.student_name||'Student',cx,390);
  x.font='700 23px Arial';x.fillStyle='#667784';
  x.fillText((result.board||'Board')+' • '+(result.class||'Class'),cx,430);

  x.fillStyle='#fff';roundRect(x,55,475,970,510,28,true,false);
  x.fillStyle='#667784';x.font='800 20px Arial';x.fillText('TEST RESULT',cx,530);
  x.fillStyle='#147d9b';x.font='900 42px Arial';x.fillText(result.subject||result.game_name||'Quiz',cx,580);
  x.fillStyle='#147d9b';x.font='900 92px Arial';x.fillText(String(result.score??0),cx,700);
  x.fillStyle='#16a765';x.font='900 34px Arial';x.fillText((result.percentage??0)+'%',cx,755);

  /* rank */
  if(currentRank){
    if(currentRank === 1){
      x.fillStyle='#fff4b4';
      roundRect(x,330,780,420,68,32,true,false);
      x.fillStyle='#8b5a00';
      x.font='900 25px Arial';
      x.textAlign='center';
      x.fillText(
        '★ RANK 1 • CLASS ' + (currentRankClass || '') + ' TOPPER ★',
        cx,823
      );
      x.font='900 20px Arial';
      x.fillText(
        'CLASS ' + (currentRankClass || '') + ' CHAMPION',
        cx,855
      );
      x.textAlign='left';
    }else{
      x.fillStyle='#e9f9fc';
      roundRect(x,390,785,300,52,26,true,false);
      x.fillStyle='#07546c';
      x.font='900 20px Arial';
      x.textAlign='center';
      x.fillText(
        'RANK ' + currentRank + ' • CLASS ' + (currentRankClass || ''),
        cx,818
      );
      x.textAlign='left';
    }
  }

  /* stats */
  const boxes=[
    ['TOTAL',result.total??0,'#17212b'],
    ['ATTEMPTED',(result.total??0)-(result.unanswered??0),'#147d9b'],
    ['CORRECT',result.correct??0,'#16a765'],
    ['WRONG',result.wrong??0,'#d84b43']
  ];
  boxes.forEach((b,i)=>{
    const bx=85+i*240;
    roundRect(x,bx,900,210,105,18,true,false);
    x.fillStyle=b[2];x.font='900 34px Arial';x.fillText(String(b[1]),bx+105,945);
    x.fillStyle='#667784';x.font='800 15px Arial';x.fillText(b[0],bx+105,975);
  });

  x.fillStyle='#07546c';x.font='900 27px Arial';
  x.fillText('KEEP LEARNING • KEEP GROWING',cx,1090);

  x.fillStyle='#667784';x.font='700 18px Arial';
  x.fillText('PJMC Games',cx,1260);
  x.textAlign='left';
  return c;
}

function roundRect(ctx,x,y,w,h,r,fill,stroke){
  ctx.beginPath();ctx.roundRect(x,y,w,h,r);
  if(fill)ctx.fill();if(stroke)ctx.stroke();
}

function jpgBlob(){
  return new Promise(resolve=>{
    createResultCanvas().toBlob(resolve,'image/jpeg',0.94);
  });
}

async function downloadJPG(){
  const blob=await jpgBlob();
  const a=document.createElement('a');
  a.href=URL.createObjectURL(blob);
  a.download='PJMC-Result-'+safeName(result?.student_name||'Student')+'.jpg';
  a.click();
  setTimeout(()=>URL.revokeObjectURL(a.href),1000);
  document.getElementById('message').textContent='Stylish JPG तैयार हो गया है।';
}

async function shareResult(){
  const blob=await jpgBlob();
  const file=new File(
    [blob],
    'PJMC-Result-'+safeName(result?.student_name||'Student')+'.jpg',
    {type:'image/jpeg'}
  );

  try{
    if(navigator.share && (!navigator.canShare || navigator.canShare({files:[file]}))){
      await navigator.share({
        title:'My PJMC Games Result',
        text:'My PJMC Games result — '+(result?.percentage??0)+'%',
        files:[file]
      });
      document.getElementById('message').textContent='Result shared successfully.';
      return;
    }
  }catch(e){
    if(e && e.name==='AbortError') return;
  }

  /* Desktop / unsupported browser fallback */
  await downloadJPG();
  document.getElementById('message').textContent=
    'इस browser में direct app sharing उपलब्ध नहीं है, इसलिए JPG save कर दिया गया है।';
}

function safeName(v){
  return String(v).replace(/[^a-z0-9_-]+/gi,'-').replace(/^-+|-+$/g,'') || 'Student';
}
</script>
</body>
</html>
