<?php
/* PJMC Smart Clock — standalone student utility, no new database tables. */
error_reporting(E_ALL);
ini_set('display_errors', '0');
if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}
if ((int)($_SESSION['student_id'] ?? 0) <= 0) {
    header('Location: login.php'); exit;
}
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/restrictions.php';
date_default_timezone_set('Asia/Kolkata');
header('Cache-Control: no-store, private');
try {
    $conn->exec("SET time_zone = '+05:30'");
    $pjmcClockStudent = $conn->prepare('SELECT id, student_name FROM students WHERE id=? LIMIT 1');
    $pjmcClockStudent->execute([(int)$_SESSION['student_id']]);
    $pjmcClockStudentRow = $pjmcClockStudent->fetch(PDO::FETCH_ASSOC);
    if (!$pjmcClockStudentRow) { header('Location: login.php'); exit; }
    $pjmcClockName = trim((string)($pjmcClockStudentRow['student_name'] ?? ''));
    if ($pjmcClockName === '') $pjmcClockName = 'Student';
    $pjmcClockSafeName = htmlspecialchars($pjmcClockName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $pjmcClockRestrictions = pjmcGetStudentRestrictions($conn, (int)$_SESSION['student_id']);
    if (pjmcStudentActionBlockType($pjmcClockRestrictions, 'general') !== null) {
        header('Location: dashboard.php'); exit;
    }
} catch (Throwable $e) {
    error_log('PJMC Smart Clock: '.$e->getMessage());
    http_response_code(503);
    echo '<!doctype html><meta charset="utf-8"><p>Clock is temporarily unavailable.</p><a href="dashboard.php">Back to dashboard</a>'; exit;
}
$pjmcClockEpoch = (int)round(microtime(true) * 1000);
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#e8ecf1">
<title>PJMC Smart Clock</title>
<style>
*{box-sizing:border-box}html,body{margin:0;min-height:100%;font-family:'Segoe UI',Roboto,Arial,sans-serif}body{--base:#e8ecf1;--face:#e8ecf1;--dark:#aeb9c9;--light:#fff;--ink:#35465f;--muted:#576b86;--accent:#4a6db7;--sec:#de5357;--edge:#d4dce7;background:var(--base);color:var(--ink);transition:background .25s,color .25s}body[data-theme=dark]{--base:#202735;--face:#252e40;--dark:#101620;--light:#354158;--ink:#e1eafa;--muted:#b4c3da;--accent:#9bbcff;--sec:#ff8087;--edge:#354158}body[data-theme=gold]{--base:#eae0cf;--face:#f5ead6;--dark:#b5a384;--light:#fff8ea;--ink:#594328;--muted:#725b3c;--accent:#996827;--sec:#b54442;--edge:#dfcbaa}body[data-theme=classic]{--base:#e7e9eb;--face:#fff;--dark:#a5abb3;--light:#fff;--ink:#252c34;--muted:#56616c;--accent:#263c54;--sec:#c93338;--edge:#d0d5dc}
button,a,input,select{font:inherit}button,a{ -webkit-tap-highlight-color:transparent}button:focus-visible,a:focus-visible,input:focus-visible,select:focus-visible{outline:3px solid var(--accent);outline-offset:3px}button{cursor:pointer;color:var(--ink)}.shell{max-width:1100px;margin:auto;min-height:100vh;min-height:100dvh;display:flex;flex-direction:column;padding:max(14px,env(safe-area-inset-top)) max(16px,env(safe-area-inset-right)) max(14px,env(safe-area-inset-bottom)) max(16px,env(safe-area-inset-left));gap:14px}.top{display:flex;align-items:center;justify-content:space-between;gap:10px}.brand{text-align:center;font-weight:800;letter-spacing:.14em;font-size:12px;color:var(--muted)}.brand small{display:block;font-size:10px;letter-spacing:.05em;margin-top:3px}.soft{border:1px solid var(--edge);border-radius:14px;background:var(--base);box-shadow:4px 4px 9px var(--dark),-4px -4px 9px var(--light);min-height:42px;padding:10px 13px;text-decoration:none;color:var(--ink);font-weight:700;font-size:13px;display:inline-flex;align-items:center;justify-content:center;gap:6px}.soft:active,.soft[aria-pressed=true]{box-shadow:inset 3px 3px 7px var(--dark),inset -3px -3px 7px var(--light);color:var(--accent)}.stage{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:17px;min-width:0}.clock{width:min(82vw,48vh,470px);aspect-ratio:1;border-radius:50%;padding:clamp(10px,2.4vw,20px);background:var(--base);box-shadow:inset 8px 8px 18px var(--dark),inset -8px -8px 18px var(--light),0 1px 0 var(--light);flex:none}.dial{width:100%;height:100%;border-radius:50%;background:var(--face);box-shadow:inset 5px 6px 13px var(--dark),inset -5px -5px 13px var(--light);display:block}.dial .tick{stroke:var(--muted)}.dial .major{stroke:var(--ink)}.dial .number{fill:var(--ink);font-size:23px;font-weight:750}.dial .mark{fill:var(--muted);letter-spacing:3px;font-size:12px;font-weight:800}.dial .submark{fill:var(--muted);letter-spacing:1.8px;font-size:9px}.dial .hour{stroke:var(--ink)}.dial .minute{stroke:var(--accent)}.dial .second{stroke:var(--sec)}.readout{text-align:center;min-width:0}.digital{font-size:clamp(28px,7vw,46px);font-weight:800;letter-spacing:.025em;font-variant-numeric:tabular-nums;color:var(--accent);white-space:nowrap}.date{font-size:14px;color:var(--muted);margin:3px 0}.zone{font-size:11px;color:var(--muted)}.tools{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:9px;max-width:620px;width:100%;margin:auto}.tools .soft{flex-direction:column;gap:4px;padding:9px 4px;min-height:58px;font-size:11px}.tools svg{width:20px;height:20px;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}.notice{margin:0;min-height:16px;text-align:center;font-size:11px;color:var(--muted)}.panel{max-width:540px;width:100%;margin:0 auto;padding:15px;border:1px solid var(--edge);border-radius:20px;box-shadow:inset 4px 4px 10px var(--dark),inset -4px -4px 10px var(--light)}.panel[hidden]{display:none}.panel h2{font-size:16px;margin:0 0 12px}.fields{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.fields input,.fields select{min-height:42px;max-width:100%;min-width:0;padding:8px;border:1px solid var(--edge);border-radius:10px;color:var(--ink);background:var(--face)}.fields input[type=number]{width:75px}.panel p{font-size:12px;color:var(--muted);margin:9px 0}.counter{font-size:30px;font-weight:800;font-variant-numeric:tabular-nums;margin:8px 0 12px;color:var(--accent)}.panel .soft{min-height:38px;padding:8px 12px}.ringing{position:fixed;inset:0;z-index:5;background:#1119;display:grid;place-items:center;padding:20px}.ringing[hidden]{display:none}.ring-card{background:var(--base);border-radius:22px;padding:24px;width:min(100%,340px);text-align:center;box-shadow:0 18px 60px #0006}.ring-card h2{margin:0 0 18px}.ring-card .soft{width:100%}.sr{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}
@media(orientation:landscape) and (min-width:600px){.stage{flex-direction:row;gap:clamp(20px,6vw,80px)}.clock{width:min(51vw,56vh,470px)}.tools{grid-template-columns:repeat(6,minmax(0,1fr))}.tools .soft{min-height:48px}.shell{gap:9px}}
@media(max-width:340px){.shell{padding:12px;gap:12px}.brand{font-size:10px}.soft{padding:8px;font-size:12px}.tools{gap:6px}.tools .soft{font-size:10px}}@media(prefers-reduced-motion:reduce){*{transition:none!important}}
/* PJMC — centered header, perfectly round deep-inset mathematical dial. */
.top{
  display:grid;grid-template-columns:minmax(54px,72px) minmax(0,1fr) minmax(54px,72px);
  align-items:center;gap:6px;
}
.top .soft{min-width:0;padding:8px 5px;white-space:nowrap;font-size:12px;}
.brand{min-width:0;font-size:clamp(11px,3.4vw,18px);letter-spacing:.065em;line-height:1.3;overflow-wrap:anywhere;color:var(--ink)}
.brand small{font-size:clamp(10px,2.9vw,13px);letter-spacing:0;font-weight:650;line-height:1.35;color:var(--muted);overflow-wrap:anywhere}
.clock{
  --clock-size:min(90vw,52vh,470px);
  width:var(--clock-size);height:var(--clock-size);aspect-ratio:1 / 1;
  max-width:none;flex:0 0 auto;display:grid;grid-template-columns:minmax(0,1fr);grid-template-rows:minmax(0,1fr);
  padding:clamp(12px,4vw,25px);border-radius:50%;
  background:var(--base);
  box-shadow:inset 15px 16px 30px var(--dark),inset -13px -14px 27px var(--light),0 2px 2px var(--light);
  overflow:hidden;
}
.dial{
  width:100%;height:100%;min-width:0;min-height:0;aspect-ratio:1 / 1;border-radius:50%;
  background:var(--face);box-shadow:inset 11px 12px 24px var(--dark),inset -10px -11px 22px var(--light),0 1px 3px var(--dark);
  overflow:hidden;
}
.dial .submark{font-size:11px;font-weight:650;letter-spacing:.65px;fill:var(--muted)}
.dial .mark{font-size:15px;letter-spacing:4px;fill:var(--muted)}
.dial .geometry-ring{stroke:var(--muted);opacity:.30;fill:none;stroke-dasharray:2 5;stroke-width:.8}
.credit{margin:0;text-align:center;font-size:11px;color:var(--muted)}
.notice:empty{display:none}
@media(orientation:landscape) and (min-width:600px){.clock{--clock-size:min(51vw,56vh,470px);padding:clamp(10px,2.6vh,22px)}}
@media(max-width:340px){.top{grid-template-columns:54px minmax(0,1fr) 54px;gap:4px}.top .soft{font-size:11px}.brand{font-size:11px;letter-spacing:.025em}.brand small{font-size:10px}.clock{--clock-size:min(calc(100vw - 30px),52vh,470px)}}
</style>
</head>
<body data-theme="light" data-server-epoch="<?= $pjmcClockEpoch ?>">
<main class="shell">
<header class="top">
  <a class="soft" href="dashboard.php" aria-label="Back to dashboard">← Back</a>
  <div class="brand">PJMC SMART CLOCK<small>Dear, <?= $pjmcClockSafeName ?></small></div>
  <button class="soft" id="fullscreen" type="button" aria-pressed="false" aria-label="Toggle full screen">⛶ Full</button>
</header>
<section class="stage" aria-label="Indian Standard Time">
<div class="clock">
  <svg class="dial" viewBox="0 0 320 320" preserveAspectRatio="xMidYMid meet" aria-hidden="true">
    <defs>
      <linearGradient id="pjmcSteel" x1="0%" y1="0%" x2="100%" y2="0%">
        <stop offset="0%" stop-color="#46576c"/><stop offset="25%" stop-color="#b5c0cd"/>
        <stop offset="50%" stop-color="#f5f8fc"/><stop offset="70%" stop-color="#8999ae"/><stop offset="100%" stop-color="#43556b"/>
      </linearGradient>
      <linearGradient id="pjmcCompass" x1="0%" y1="0%" x2="100%" y2="0%">
        <stop offset="0%" stop-color="#2c4b91"/><stop offset="40%" stop-color="#86a8ec"/>
        <stop offset="65%" stop-color="#597bc4"/><stop offset="100%" stop-color="#28467e"/>
      </linearGradient>
      <radialGradient id="pjmcJoint" cx="35%" cy="25%" r="85%">
        <stop offset="0%" stop-color="#fff"/><stop offset="45%" stop-color="#bdc8d7"/><stop offset="100%" stop-color="#68788d"/>
      </radialGradient>
    </defs>
    <circle cx="160" cy="160" r="79" class="geometry-ring"/>
    <g id="ticks"></g><g id="numbers"></g>
    <text x="160" y="112" text-anchor="middle" class="mark">PJMC</text>
    <text id="pjmcDialName" x="160" y="217" text-anchor="middle" class="submark"><?= $pjmcClockSafeName ?></text>
    <!-- Short steel geometry-divider arm: hours. -->
    <g id="hourHand">
      <path d="M153 169 L151 139 L154 96 L157 85 L163 85 L166 96 L169 139 L167 169 Z" fill="url(#pjmcSteel)" stroke="#536579" stroke-width=".9"/>
      <path d="M156 88 L160 75 L164 88 Z" fill="#46576b"/>
      <rect x="156" y="105" width="8" height="29" rx="3" fill="#72849a"/>
      <circle cx="160" cy="143" r="3.5" fill="url(#pjmcJoint)" stroke="#596c80"/>
    </g>
    <!-- Long pencil-compass arm: minutes. -->
    <g id="minuteHand">
      <path d="M153 169 L151 139 L154 91 L155 61 L165 61 L166 91 L169 139 L167 169 Z" fill="url(#pjmcCompass)" stroke="#345b98"/>
      <rect x="155" y="72" width="10" height="21" rx="2" fill="url(#pjmcSteel)"/>
      <path d="M157 75 V43 H163 V75 Z" fill="#d9b575" stroke="#977342" stroke-width=".7"/>
      <path d="M157 43 L160 32 L163 43 Z" fill="#354158"/>
      <circle cx="160" cy="137" r="3.5" fill="url(#pjmcJoint)"/>
      <path d="M154 111 H166 M154 115 H166 M154 119 H166" stroke="#a7c1f0" stroke-width=".9"/>
    </g>
    <!-- Red precision needle: seconds. -->
    <g id="secondHand">
      <path d="M158 183 V49 H162 V183 Z" fill="var(--sec)"/>
      <path d="M158 49 L160 26 L162 49 Z" fill="var(--sec)"/>
      <circle cx="160" cy="184" r="4" fill="var(--sec)"/>
    </g>
    <circle cx="160" cy="160" r="11" fill="#506277"/>
    <circle cx="160" cy="160" r="8.5" fill="url(#pjmcJoint)" stroke="#e1e7ef"/>
    <path d="M155 160 H165 M160 155 V165" stroke="#596b80" stroke-width="2" stroke-linecap="round"/>
  </svg>
</div>
<div class="readout"><div class="digital" id="digital">--:--:-- --</div><div class="date" id="date"></div><div class="zone"> </div></div>
</section>
<nav class="tools" aria-label="Clock tools">
<button class="soft" data-panel="themes" type="button" aria-expanded="false"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2"/></svg>Theme</button>
<button class="soft" id="tickToggle" type="button" aria-pressed="false"><svg viewBox="0 0 24 24"><path d="M3 9v6h4l5 4V5L7 9H3m13 0a4 4 0 0 1 0 6m3-9a8 8 0 0 1 0 12"/></svg><span>Tick: Off</span></button>
<button class="soft" data-panel="alarm" type="button" aria-expanded="false"><svg viewBox="0 0 24 24"><circle cx="12" cy="13" r="8"/><path d="m12 8 0 5 3 2M3 6l4-4m10 0 4 4M6 20l-1 2m13-2 1 2"/></svg>Alarm</button>
<button class="soft" data-panel="timer" type="button" aria-expanded="false"><svg viewBox="0 0 24 24"><circle cx="12" cy="14" r="8"/><path d="M9 2h6m-3 4V2m0 8v5l3 2"/></svg>Study Timer</button>
<button class="soft" data-panel="stopwatch" type="button" aria-expanded="false"><svg viewBox="0 0 24 24"><circle cx="12" cy="14" r="8"/><path d="M9 2h6m-3 4V2m0 8v5m6-8 2-2"/></svg>Stopwatch</button>
<button class="soft" id="wakeToggle" type="button" aria-pressed="false"><svg viewBox="0 0 24 24"><rect x="5" y="3" width="14" height="18" rx="3"/><path d="M10 17h4m-2-10v5m-2-3h4"/></svg><span>Keep Awake</span></button>
</nav>
<section class="panel" id="themes" hidden><h2>Clock theme</h2><div class="fields"><button class="soft" data-theme-choice="light" aria-pressed="true">Silver</button><button class="soft" data-theme-choice="dark" aria-pressed="false">Dark</button><button class="soft" data-theme-choice="gold" aria-pressed="false">Royal Gold</button><button class="soft" data-theme-choice="classic" aria-pressed="false">Classic</button></div></section>
<section class="panel" id="alarm" hidden><h2>Alarm (IST)</h2><div class="fields"><label for="alarmTime" class="sr">Alarm time</label><input id="alarmTime" type="time" value="07:00"><button class="soft" id="alarmSet">Set alarm</button><button class="soft" id="alarmCancel">Cancel</button></div><p id="alarmInfo">No alarm set.</p><p>Keep this page open and the app active for the alarm to sound.</p></section>
<section class="panel" id="timer" hidden><h2>Study Timer</h2><div class="fields"><label for="minutes">Minutes</label><input id="minutes" type="number" min="1" max="180" value="25"><button class="soft" data-preset="25">25 min</button><button class="soft" data-preset="5">5 min break</button></div><div class="counter" id="timerValue">25:00</div><div class="fields"><button class="soft" id="timerStart">Start</button><button class="soft" id="timerReset">Reset</button></div><p>Keep the page open for the timer alert.</p></section>
<section class="panel" id="stopwatch" hidden><h2>Stopwatch</h2><div class="counter" id="swValue">00:00:00.0</div><div class="fields"><button class="soft" id="swStart">Start</button><button class="soft" id="swReset">Reset</button></div></section>
<p class="notice" id="notice" role="status"></p>
<p class="credit">Made With Shivam❤️</p>
</main>
<div class="ringing" id="ringing" hidden><div class="ring-card" role="alertdialog" aria-modal="true" aria-labelledby="ringTitle"><h2 id="ringTitle">Time is up!</h2><button class="soft" id="dismissRing">Stop alert</button></div></div>
<script>
(()=>{'use strict';
const $=id=>document.getElementById(id), ns='http://www.w3.org/2000/svg', pad=n=>String(n).padStart(2,'0');
const offset=Number(document.body.dataset.serverEpoch)-Date.now(), now=()=>Date.now()+offset, ist=()=>new Date(now()+19800000);
const days=['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'],months=['January','February','March','April','May','June','July','August','September','October','November','December'];
function svg(tag,attrs,parent){const e=document.createElementNS(ns,tag);Object.entries(attrs).forEach(([k,v])=>e.setAttribute(k,v));parent.appendChild(e);return e;}
for(let i=0;i<60;i++){const a=i*Math.PI/30,r=i%5===0?121:130;svg('line',{x1:160+138*Math.sin(a),y1:160-138*Math.cos(a),x2:160+r*Math.sin(a),y2:160-r*Math.cos(a),class:i%5===0?'major':'tick','stroke-width':i%5===0?3:1.2,'stroke-linecap':'round'},$('ticks'));}
for(let i=1;i<=12;i++){const a=i*Math.PI/6;svg('text',{x:160+103*Math.sin(a),y:160-103*Math.cos(a)+8,'text-anchor':'middle',class:'number'},$('numbers')).textContent=i;}
// Keep even long student names inside the circular dial without clipping.
function fitDialName(){
  const label=$('pjmcDialName');
  label.removeAttribute('textLength');label.removeAttribute('lengthAdjust');
  try{if(label.getComputedTextLength()>140){label.setAttribute('textLength','140');label.setAttribute('lengthAdjust','spacingAndGlyphs');}}catch(e){}
}
fitDialName();if(document.fonts&&document.fonts.ready)document.fonts.ready.then(fitDialName).catch(()=>{});
let tickOn=false,audio=null,lastSecond=-1,frame=0,alarmAt=null,alarmInterval=null,ringPrior=null,ringing=false, wake=null,wakeWanted=false,aliveBusy=false;
let timerEnd=null,timerLeft=25*60000,swStartAt=null,swElapsed=0;
const note=t=>{$('notice').textContent=t;};
function soundReady(){try{const AC=window.AudioContext||window.webkitAudioContext;if(!AC)return false;if(!audio)audio=new AC();if(audio.state==='suspended')audio.resume().catch(()=>{});return true;}catch(e){return false;}}
function beep(freq,duration,volume){if(!audio||audio.state!=='running')return;try{const o=audio.createOscillator(),g=audio.createGain(),t=audio.currentTime;o.type='sine';o.frequency.value=freq;g.gain.setValueAtTime(volume,t);g.gain.exponentialRampToValueAtTime(.0001,t+duration);o.connect(g);g.connect(audio.destination);o.start(t);o.stop(t+duration);}catch(e){}}
function ring(label){$('ringTitle').textContent=label;if(!ringing){ringPrior=document.activeElement;ringing=true;$('ringing').hidden=false;$('dismissRing').focus();beep(800,.38,.15);alarmInterval=setInterval(()=>beep(800,.38,.15),850);}}
$('dismissRing').onclick=()=>{ringing=false;clearInterval(alarmInterval);$('ringing').hidden=true;if(ringPrior&&ringPrior.focus)ringPrior.focus();};
function duration(ms,decimal=false){const v=Math.max(0,ms),s=Math.floor(v/1000);return pad(Math.floor(s/3600))+':'+pad(Math.floor(s/60)%60)+':'+pad(s%60)+(decimal?'.'+Math.floor(v%1000/100):'');}
function timerText(ms){const s=Math.ceil(Math.max(0,ms)/1000);return pad(Math.floor(s/60))+':'+pad(s%60);}
function render(){const d=ist(),h=d.getUTCHours(),m=d.getUTCMinutes(),s=d.getUTCSeconds(),smooth=s+d.getUTCMilliseconds()/1000;const reduced=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches;const sec=reduced?s:smooth; $('hourHand').setAttribute('transform',`rotate(${(h%12)*30+m*.5+sec/120} 160 160)`);$('minuteHand').setAttribute('transform',`rotate(${m*6+sec*.1} 160 160)`);$('secondHand').setAttribute('transform',`rotate(${sec*6} 160 160)`);
if(s!==lastSecond){if(tickOn&&lastSecond!==-1)beep(950,.035,.025);lastSecond=s;$('digital').textContent=pad(h%12||12)+':'+pad(m)+':'+pad(s)+(h>=12?' PM':' AM');$('date').textContent=days[d.getUTCDay()]+', '+d.getUTCDate()+' '+months[d.getUTCMonth()]+' '+d.getUTCFullYear();}
const t=now();if(alarmAt!==null&&t>=alarmAt){alarmAt=null;$('alarmInfo').textContent='Alarm completed.';ring('Study alarm');}if(timerEnd!==null){timerLeft=Math.max(0,timerEnd-t);if(!timerLeft){timerEnd=null;$('timerStart').textContent='Start';ring('Study timer complete');}}$('timerValue').textContent=timerText(timerLeft);$('swValue').textContent=duration(swElapsed+(swStartAt===null?0:performance.now()-swStartAt),true);}
function loop(){render();frame=requestAnimationFrame(loop);}function resume(){cancelAnimationFrame(frame);lastSecond=-1;if(!document.hidden)loop();else render();}document.addEventListener('visibilitychange',resume);resume();
function theme(v){if(!['light','dark','gold','classic'].includes(v))v='light';document.body.dataset.theme=v;document.querySelectorAll('[data-theme-choice]').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.themeChoice===v)));try{localStorage.setItem('pjmc_smart_clock_theme',v);}catch(e){}}
try{theme(localStorage.getItem('pjmc_smart_clock_theme')||'light');}catch(e){theme('light');}document.querySelectorAll('[data-theme-choice]').forEach(b=>b.onclick=()=>theme(b.dataset.themeChoice));
document.querySelectorAll('[data-panel]').forEach(b=>b.onclick=()=>{const p=$(b.dataset.panel),open=p.hidden;document.querySelectorAll('.panel').forEach(x=>x.hidden=true);document.querySelectorAll('[data-panel]').forEach(x=>x.setAttribute('aria-expanded','false'));p.hidden=!open;b.setAttribute('aria-expanded',String(open));});
$('tickToggle').onclick=()=>{if(!tickOn&&!soundReady()){note('Sound is not supported in this browser.');return;}tickOn=!tickOn;$('tickToggle').setAttribute('aria-pressed',String(tickOn));$('tickToggle').querySelector('span').textContent=tickOn?'Tick: On':'Tick: Off';};
$('alarmSet').onclick=()=>{const val=$('alarmTime').value;if(!/^\d{2}:\d{2}$/.test(val))return;const [h,m]=val.split(':').map(Number),d=ist();let next=Date.UTC(d.getUTCFullYear(),d.getUTCMonth(),d.getUTCDate(),h,m)-19800000;if(next<=now())next+=86400000;alarmAt=next;const enabled=soundReady();$('alarmInfo').textContent='Alarm set for '+val+' IST'+(enabled?'':' (visual alert only)');};$('alarmCancel').onclick=()=>{alarmAt=null;$('alarmInfo').textContent='No alarm set.';};
function resetTimer(){timerEnd=null;const n=Math.min(180,Math.max(1,Math.floor(Number($('minutes').value)||25)));$('minutes').value=n;timerLeft=n*60000;$('timerStart').textContent='Start';render();} $('minutes').onchange=resetTimer;document.querySelectorAll('[data-preset]').forEach(b=>b.onclick=()=>{$('minutes').value=b.dataset.preset;resetTimer();});$('timerStart').onclick=()=>{if(timerEnd!==null){timerLeft=Math.max(0,timerEnd-now());timerEnd=null;$('timerStart').textContent='Resume';}else{if(!timerLeft)resetTimer();soundReady();timerEnd=now()+timerLeft;$('timerStart').textContent='Pause';}};$('timerReset').onclick=resetTimer;
$('swStart').onclick=()=>{if(swStartAt===null){swStartAt=performance.now();$('swStart').textContent='Pause';}else{swElapsed+=performance.now()-swStartAt;swStartAt=null;$('swStart').textContent='Resume';}};$('swReset').onclick=()=>{swStartAt=null;swElapsed=0;$('swStart').textContent='Start';render();};
function fullState(){if(!$('fullscreen'))return;const on=!!document.fullscreenElement;$('fullscreen').setAttribute('aria-pressed',String(on));$('fullscreen').textContent=on?'⛶ Exit':'⛶ Full';}document.addEventListener('fullscreenchange',fullState);$('fullscreen').onclick=async()=>{try{if(document.fullscreenElement)await document.exitFullscreen();else if(document.documentElement.requestFullscreen)await document.documentElement.requestFullscreen();else note('Full-screen is unavailable in this WebView; the clock already fills the page.');}catch(e){note('Full-screen is not available here.');}};
function wakeState(){const on=!!wake&&!wake.released;$('wakeToggle').setAttribute('aria-pressed',String(on));$('wakeToggle').querySelector('span').textContent=on?'Awake: On':'Keep Awake';}async function acquireWake(){if(!wakeWanted||document.hidden||wake&&!wake.released)return;try{if(!navigator.wakeLock)throw Error();wake=await navigator.wakeLock.request('screen');wake.addEventListener('release',wakeState);wakeState();}catch(e){wakeWanted=false;wakeState();note('Keep Awake needs a supported secure browser.');}}$('wakeToggle').onclick=async()=>{wakeWanted=!wakeWanted;if(!wakeWanted){if(wake&&!wake.released)await wake.release().catch(()=>{});wake=null;wakeState();}else await acquireWake();};document.addEventListener('visibilitychange',()=>{if(!document.hidden)acquireWake();});
// Reuse existing session heartbeat and restriction status; no new endpoint or DB write.
async function checkAccess(){if(aliveBusy)return;aliveBusy=true;try{const r=await fetch('heartbeat.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'X-Requested-With':'XMLHttpRequest','Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:'heartbeat=1'});if(r.status===401){location.replace('login.php');return;}if(!r.ok)throw Error();const d=await r.json();if(!d||d.status!=='online'){location.replace('login.php');return;}const q=await fetch('dashboard.php?pjmc_restrictions_status=1',{credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}});if(q.redirected){location.replace('login.php');return;}if(!q.ok)throw Error();const data=await q.json();if(!data.success||!data.restrictions)throw Error();if(data.restrictions.account&&data.restrictions.account.blocked)location.replace('dashboard.php');}catch(e){note('Connection unavailable; access will be checked again.');}finally{aliveBusy=false;}}
checkAccess();setInterval(checkAccess,60000);document.addEventListener('visibilitychange',()=>{if(!document.hidden)checkAccess();});
})();
</script>
</body></html>
